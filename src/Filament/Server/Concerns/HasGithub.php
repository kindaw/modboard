<?php

namespace Kindaw\Modboard\Filament\Server\Concerns;

use Kindaw\Modboard\Models\Mod;
use Kindaw\Modboard\Models\ServerSettings;
use Kindaw\Modboard\Services\JarCache;
use Kindaw\Modboard\Services\GitHubPusher;
use Kindaw\Modboard\Services\PackwizExporter;

/**
 * GitHub sync tab: one private repo per server, a token saved encrypted, a manual Push.
 * Needs mods.sync (the token can write to the repo, so mods.view is not enough).
 */
trait HasGithub
{
    public string $ghRepo = '';

    public string $ghBranch = '';

    /** Only what the user typed; cleared after saving and never filled back from the database. */
    public string $ghToken = '';

    public function mountGithub(): void
    {
        if (! $this->userCan('mods.sync')) { // mods.view opens the page but must not see the repo
            return;
        }
        $row = $this->row();
        $this->ghRepo = (string) $row->github_repo;
        $this->ghBranch = (string) ($row->github_branch ?: 'main');
    }

    public function saveGithub(): void
    {
        $this->allow('mods.sync');
        $repo = GitHubPusher::repoFromInput($this->ghRepo);
        $this->ghRepo = $repo;
        $branch = trim($this->ghBranch) ?: 'main';
        if (! GitHubPusher::valid(GitHubPusher::REPO_RE, $repo) || ! GitHubPusher::valid(GitHubPusher::BRANCH_RE, $branch)) {
            $this->notify(__('modboard::ui.github.err_format'), 'danger');

            return;
        }
        $row = $this->row();
        $row->github_repo = $repo;
        $row->github_branch = $branch;
        if (trim($this->ghToken) !== '') {
            $row->github_token = trim($this->ghToken);
        }
        $row->save();
        $this->ghToken = '';
        $this->notify(__('modboard::ui.github.saved'));
    }

    public function clearGithubToken(): void
    {
        $this->allow('mods.sync');
        $row = $this->row();
        $row->github_token = null;
        $row->save();
        $this->notify(__('modboard::ui.github.token_cleared'));
    }

    public function testGithub(): void
    {
        $this->allow('mods.sync');
        $row = $this->row();
        if (! $row->github_repo || ! $row->github_token) {
            $this->notify(__('modboard::ui.github.err_unset'), 'danger');

            return;
        }
        $ok = $this->ghAttempt(function () use ($row) {
            app(GitHubPusher::class)->test((string) $row->github_repo, (string) $row->github_token);

            return true;
        });
        if ($ok) {
            $this->notify(__('modboard::ui.github.test_ok'));
        }
    }

    public function pushGithub(): void
    {
        $this->allow('mods.sync');
        $row = $this->row();
        if (! $row->github_repo || ! $row->github_token) {
            $this->notify(__('modboard::ui.github.err_unset'), 'danger');

            return;
        }
        ['pack' => $pack, 'jars' => $jars] = $this->githubPack($row);
        // Wrapped in an array so null (attempt() failed, already shown) differs from "nothing changed".
        $res = $this->ghAttempt(fn () => ['sha' => app(GitHubPusher::class)->push(
            (string) $row->github_repo,
            (string) ($row->github_branch ?: 'main'),
            (string) $row->github_token,
            $pack['files'],
            __('modboard::ui.github.commit_message', ['count' => $pack['count']]),
            $jars,
        )]);
        if ($res === null) {
            return;
        }
        $sha = $res['sha'];
        if ($sha === null) {
            $this->notify(__('modboard::ui.github.unchanged'), 'warning');

            return;
        }
        $row->github_pushed_at = now();
        $row->github_pushed_sha = $sha;
        $row->save();
        $this->notify(__('modboard::ui.github.pushed', ['count' => $pack['count']]));
    }

    /** @return array<string, mixed> */
    protected function githubData(): array
    {
        $row = $this->row();
        ['pack' => $pack, 'published' => $published] = $this->githubPack($row);

        // Repo and branch were checked when saved. Works for players only while the repo is public.
        $url = $row->github_repo ? 'https://raw.githubusercontent.com/'.$row->github_repo.'/'.($row->github_branch ?: 'main').'/pack.toml' : null;

        return [
            'ghPackUrl' => $url,
            'ghAtlUnix' => $url ? \Kindaw\Modboard\Filament\Support\PackLinks::atLauncherCommandUnix($url) : null,
            'ghPrismUnix' => $url ? \Kindaw\Modboard\Filament\Support\PackLinks::prismCommandUnix($url) : null,
            'ghPrism' => $url ? \Kindaw\Modboard\Filament\Support\PackLinks::prismCommand($url) : null,
            'ghAtl' => $url ? \Kindaw\Modboard\Filament\Support\PackLinks::atLauncherCommand($url) : null,
            'ghHasToken' => (bool) $row->github_token,
            'ghPushedAt' => $row->github_pushed_at,
            'ghPushedSha' => $row->github_pushed_sha,
            'ghCount' => $pack['count'],
            'ghSkipped' => $pack['skipped'],
            'ghJars' => $published,
            'ghRepoUrl' => $row->github_repo ? 'https://github.com/'.$row->github_repo : null,
        ];
    }

    /**
     * The pack the push sends: own jars without a saved link are hosted in the repo itself (jars/<file>), and their
     * .pw.toml points at the raw GitHub copy. Server-only and disabled jars stay out; jars over the size cap are reported.
     *
     * @return array{pack: array{files: array<string, string>, count: int, skipped: list<string>, own: list<string>}, jars: array<string, string>, published: list<string>}
     */
    private function githubPack(ServerSettings $row): array
    {
        $mods = Mod::query()->where('server_id', $row->server_id)->get();
        $cache = app(JarCache::class);
        // shortcut: whole jar is read and base64-encoded in PHP memory (128M fpm limit), so cap it; stream the blob if bigger own jars are needed.
        $max = 20 * 1024 * 1024;
        $base = 'https://raw.githubusercontent.com/'.$row->github_repo.'/'.($row->github_branch ?: 'main').'/';
        $urls = $paths = [];
        foreach ($mods as $m) {
            if ($row->github_repo && $m->src === 'local' && ! $m->file_url && preg_match('/^[A-Za-z0-9._+-]+\.jar$/i', (string) $m->filename) === 1 && $cache->has((string) $m->sha1)
                && (int) @filesize($cache->path((string) $m->sha1)) <= $max) {
                $path = GitHubPusher::JAR_DIR.$m->filename;
                $urls[$m->key] = $base.implode('/', array_map('rawurlencode', explode('/', $path)));
                $paths[$m->key] = $path;
            }
        }
        $pack = app(PackwizExporter::class)->build($row, (string) $this->server()->name, $mods, clientOnly: true, jarUrls: $urls);
        $jars = $published = [];
        foreach ($pack['own'] as $key) {
            $m = $mods->firstWhere('key', $key);
            $jars[$paths[$key]] = $cache->path((string) $m->sha1);
            $published[] = (string) $m->filename;
        }

        return ['pack' => $pack, 'jars' => $jars, 'published' => $published];
    }

    /** attempt() plus a network failure (GitHub unreachable, timeout) as a red notice instead of a 500. */
    private function ghAttempt(callable $fn): mixed
    {
        try {
            return $this->attempt($fn);
        } catch (\Illuminate\Http\Client\ConnectionException) {
            $this->notify(__('modboard::ui.github.err_network'), 'danger');

            return null;
        }
    }
}
