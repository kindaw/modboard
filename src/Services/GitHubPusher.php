<?php

namespace Kindaw\Modboard\Services;

use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;
use Kindaw\Modboard\Exceptions\ModboardException;

/**
 * Commits packwiz files to a GitHub repo through the Git Data API (no git binary on the panel host).
 * One tree with inline file contents, one commit, one ref update, so a push is all or nothing.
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

    /** "owner/name" from what the user pasted: a github.com link (https, with .git, /tree/…) or git@github.com:owner/name.git. */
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

    /**
     * @param  array<string, string>  $files  path => content
     * @return ?string the new commit sha, or null when nothing changed
     */
    public function push(string $repo, string $branch, string $token, array $files, string $message): ?string
    {
        $this->assertValid($repo, $branch);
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

        $tree = [];
        foreach ($files as $path => $content) {
            $tree[] = ['path' => $path, 'mode' => '100644', 'type' => 'blob', 'content' => $content];
        }
        // Mods removed from the list must go from the repo too.
        $old = $http->get("repos/$repo/git/trees/$baseTree", ['recursive' => 1]);
        $this->check($old);
        foreach ($old->json('tree') ?? [] as $e) {
            if (($e['type'] ?? '') === 'blob' && str_starts_with($e['path'], 'mods/') && str_ends_with($e['path'], '.pw.toml') && ! isset($files[$e['path']])) {
                $tree[] = ['path' => $e['path'], 'mode' => '100644', 'type' => 'blob', 'sha' => null];
            }
        }

        $new = $http->post("repos/$repo/git/trees", ['base_tree' => $baseTree, 'tree' => $tree]);
        $this->check($new);
        if ($new->json('sha') === $baseTree) {
            return null;
        }
        $made = $http->post("repos/$repo/git/commits", ['message' => $message, 'tree' => $new->json('sha'), 'parents' => [$head]]);
        $this->check($made);
        $sha = (string) $made->json('sha');
        $this->check($http->patch("repos/$repo/git/refs/heads/".$this->path($branch), ['sha' => $sha]));

        return $sha;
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
