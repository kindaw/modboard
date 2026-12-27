<?php

namespace Kindaw\Modboard\Services;

use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;
use Kindaw\Modboard\Exceptions\ModboardException;

/**
 * Commits packwiz files to a GitHub repo through the Git Data API (no git binary on the panel host).
 * One tree with inline file contents, one commit, one ref update, so the repo changes all or nothing.
 * Own jars are release assets, uploaded before the commit that points at them.
 * The token goes only into the Authorization header; it is never put in a message or a log.
 */
class GitHubPusher
{
    public const REPO_RE = '/^[A-Za-z0-9_.-]{1,100}\/[A-Za-z0-9_.-]{1,100}$/D';

    public const BRANCH_RE = '/^[A-Za-z0-9._\/-]{1,100}$/D';

    /**
     * Is this a repo ("owner/name") or branch GitHub can mean: the pattern, no "." or ".." or empty segment (they would
     * walk out of the API path the token is sent to). The one check for typed and for saved values.
     */
    public static function valid(string $pattern, string $value): bool
    {
        return preg_match($pattern, $value) === 1 && ! array_intersect(explode('/', $value), ['', '.', '..']);
    }

    /** "owner/name" from what the user pasted: a github.com URL (https, with .git, /tree/…) or git@github.com:owner/name.git. */
    public static function repoFromInput(string $input): string
    {
        $input = trim($input);
        $re = '~^(?:https?://(?:www\.)?github\.com/|git@github\.com:|ssh://git@github\.com/)([A-Za-z0-9_.-]+)/([A-Za-z0-9_.-]+?)(?:\.git)?(?:[/?#].*)?$~i';

        return preg_match($re, $input, $m) ? $m[1].'/'.$m[2] : $input;
    }

    /** What the token can do on the repo; throws ModboardException when it can't push. */
    public function test(string $repo, string $token): void
    {
        $this->assertValid($repo);
        $r = $this->http($token)->get("repos/$repo");
        $this->check($r);
        // Fine-grained tokens may send no permissions field; then the push itself will say.
        if ($r->json('permissions') !== null && ! $r->json('permissions.push')) {
            throw new ModboardException('modboard::ui.github.err_no_push');
        }
    }

    /** Folder earlier versions committed own jars to; the push removes it. */
    private const OLD_JAR_DIR = 'jars/';

    /** Own jars are files on a GitHub Release, one release per branch: the blob API refuses large files. */
    private static function releaseTag(string $branch): string
    {
        return 'modsync-jars-'.str_replace('/', '-', $branch);
    }

    /** Asset name carries the content hash, so an asset that exists is already the right file. */
    public static function jarAsset(string $sha1, string $filename): string
    {
        return substr($sha1, 0, 8).'-'.preg_replace('/[^A-Za-z0-9._-]/', '_', $filename);
    }

    public static function jarUrl(string $repo, string $branch, string $asset): string
    {
        return "https://github.com/$repo/releases/download/".rawurlencode(self::releaseTag($branch)).'/'.$asset;
    }

    /**
     * @param  array<string, string>  $files  path => content (text)
     * @param  array<string, string>  $jars  release asset name (jarAsset) => local file
     * @return ?string the new commit sha, or null when nothing changed
     */
    public function push(string $repo, string $branch, string $token, array $files, string $message, array $jars = [], ?\Closure $progress = null): ?string
    {
        $this->assertValid($repo, $branch);
        $progress ??= static fn () => null;
        $progress(5, 'stage_read');
        $http = $this->http($token);
        $ref = $http->get("repos/$repo/git/ref/heads/".$this->path($branch));
        if ($ref->status() === 409) {
            // Empty repo: the Git Data API refuses it, the Contents API accepts a first file and creates the branch.
            $first = $http->put("repos/$repo/contents/pack.toml", [
                'message' => $message, 'content' => base64_encode($files['pack.toml'] ?? ''), 'branch' => $branch,
            ]);
            $this->check($first, $branch);
            $ref = $http->get("repos/$repo/git/ref/heads/".$this->path($branch));
        }
        $this->check($ref, $branch);
        $head = (string) $ref->json('object.sha');
        $commit = $http->get("repos/$repo/git/commits/$head");
        $this->check($commit);
        $baseTree = (string) $commit->json('tree.sha');

        $old = $http->get("repos/$repo/git/trees/$baseTree", ['recursive' => 1]);
        $this->check($old);
        $oldPaths = [];
        foreach ($old->json('tree') ?? [] as $e) {
            if (($e['type'] ?? '') === 'blob') {
                $oldPaths[] = (string) $e['path'];
            }
        }

        // Jars go up first: if one fails, the repo is untouched.
        $stale = $this->pushJars($repo, $branch, $token, $jars, $progress);

        $tree = [];
        foreach ($files as $path => $content) {
            $tree[] = ['path' => $path, 'mode' => '100644', 'type' => 'blob', 'content' => $content];
        }
        // Mods removed from the list must go from the repo too.
        foreach ($oldPaths as $path) {
            $ours = (str_starts_with($path, 'mods/') && str_ends_with($path, '.pw.toml')) || str_starts_with($path, self::OLD_JAR_DIR);
            if ($ours && ! isset($files[$path])) {
                $tree[] = ['path' => $path, 'mode' => '100644', 'type' => 'blob', 'sha' => null];
            }
        }

        $progress(85, 'stage_write');
        $new = $http->post("repos/$repo/git/trees", ['base_tree' => $baseTree, 'tree' => $tree]);
        $this->check($new);
        if ($new->json('sha') === $baseTree) {
            $this->deleteAssets($repo, $token, $stale);

            return null;
        }
        $made = $http->post("repos/$repo/git/commits", ['message' => $message, 'tree' => $new->json('sha'), 'parents' => [$head]]);
        $this->check($made);
        $sha = (string) $made->json('sha');
        $this->check($http->patch("repos/$repo/git/refs/heads/".$this->path($branch), ['sha' => $sha]));
        $this->deleteAssets($repo, $token, $stale);

        return $sha;
    }

    /**
     * Upload the jars the branch's release doesn't have yet.
     *
     * @param  array<string, string>  $jars
     * @return list<int> ids of assets no longer wanted, to delete once the commit is in
     */
    private function pushJars(string $repo, string $branch, string $token, array $jars, \Closure $progress): array
    {
        $http = $this->http($token);
        $tag = self::releaseTag($branch);
        $release = $http->get("repos/$repo/releases/tags/".rawurlencode($tag));
        if ($release->status() === 404) {
            if (! $jars) {
                return [];
            }
            $release = $http->post("repos/$repo/releases", [
                'tag_name' => $tag, 'name' => $tag, 'target_commitish' => $branch, 'make_latest' => 'false',
                'body' => 'Jars for the Modsync pack. Managed by Modboard.',
            ]);
        }
        $this->check($release);
        $id = (int) $release->json('id');

        $have = $stale = [];
        $page = 1;
        do {
            $r = $http->get("repos/$repo/releases/$id/assets", ['per_page' => 100, 'page' => $page++]);
            $this->check($r);
            foreach ($r->json() as $a) {
                // Anything not "uploaded" is left over from a failed upload and blocks the name.
                if (($a['state'] ?? '') !== 'uploaded') {
                    $this->deleteAssets($repo, $token, [(int) $a['id']]);
                } elseif (isset($jars[$a['name']])) {
                    $have[$a['name']] = true;
                } else {
                    $stale[] = (int) $a['id'];
                }
            }
        } while (count($r->json()) === 100);

        $todo = array_diff_key($jars, $have);
        $done = 0;
        foreach ($todo as $name => $local) {
            $progress(10 + intdiv(70 * $done++, count($todo)), 'stage_jar', $name);
            // Streamed from disk, so a big jar never sits in memory.
            $this->check($this->http($token)->timeout(600)
                ->withBody(new \GuzzleHttp\Psr7\LazyOpenStream($local, 'rb'), 'application/java-archive')
                ->post("https://uploads.github.com/repos/$repo/releases/$id/assets?name=".rawurlencode($name)));
        }

        return $stale;
    }

    /** @param  list<int>  $ids */
    private function deleteAssets(string $repo, string $token, array $ids): void
    {
        foreach ($ids as $id) {
            $this->check($this->http($token)->delete("repos/$repo/releases/assets/$id"));
        }
    }

    private function http(string $token): PendingRequest
    {
        return Http::baseUrl('https://api.github.com/')->withToken($token)->timeout(20)
            ->withHeaders(['Accept' => 'application/vnd.github+json', 'X-GitHub-Api-Version' => '2022-11-28', 'User-Agent' => 'modboard']);
    }

    private function assertValid(string $repo, string $branch = 'main'): void
    {
        if (! self::valid(self::REPO_RE, $repo) || ! self::valid(self::BRANCH_RE, $branch)) {
            throw new ModboardException('modboard::ui.github.err_format');
        }
    }

    private function path(string $branch): string
    {
        return implode('/', array_map('rawurlencode', explode('/', $branch)));
    }

    private function check(\Illuminate\Http\Client\Response $r, string $branch = ''): void
    {
        if ($r->successful()) {
            return;
        }
        $key = match (true) {
            $r->status() === 401 => 'err_token',
            $r->status() === 403 => 'err_forbidden',
            $r->status() === 404 && $branch !== '' => 'err_branch',
            $r->status() === 404 => 'err_repo',
            $r->status() === 409 => 'err_empty',
            default => 'err_github',
        };
        // GitHub's own message (e.g. "Resource not accessible by personal access token") says which permission is missing.
        $detail = mb_substr(trim((string) preg_replace('/\s+/', ' ', (string) $r->json('message'))), 0, 200);

        throw new ModboardException('modboard::ui.github.'.$key, ['status' => $r->status(), 'detail' => $detail]);
    }
}
