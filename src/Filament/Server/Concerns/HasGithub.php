<?php

namespace Kindaw\Modboard\Filament\Server\Concerns;

use Illuminate\Support\Facades\File;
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

    /** Result of the push just made (the full bar and message stay on the page), empty otherwise. */
    public string $ghDone = '';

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
        if ($row->github_repo !== $repo || $row->github_branch !== $branch) {
            $row->github_manifest = null; // the change tags compare with the last push to this place
        }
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
        $this->ghDone = '';
        $row = $this->row();
        if (! $row->github_repo || ! $row->github_token) {
            $this->notify(__('modboard::ui.github.err_unset'), 'danger');

            return;
        }
        ['pack' => $pack, 'jars' => $jars] = $this->githubPack($row);
        ignore_user_abort(true); // a closed tab must not stop the push between the jar uploads and the commit
        // Wrapped in an array so null (attempt() failed, already shown) differs from "nothing changed".
        $res = $this->ghAttempt(fn () => ['sha' => app(GitHubPusher::class)->push(
            (string) $row->github_repo,
            (string) ($row->github_branch ?: 'main'),
            (string) $row->github_token,
            $pack['files'],
            __('modboard::ui.github.commit_message', ['count' => $pack['count']]),
            $jars,
            function (int $percent, string $stage, string $file = ''): void {
                $this->stream($this->progressHtml($percent, (string) __('modboard::ui.github.'.$stage, ['file' => $file])), true, 'push-progress');
            },
        )]);
        if ($res === null) {
            return;
        }
        $sha = $res['sha'];
        $titles = Mod::query()->where('server_id', $row->server_id)->pluck('title', 'key');
        $row->github_manifest = collect($pack['mods'])->map(fn ($hash, $key) => [(string) ($titles[$key] ?? $key), $hash])->all();
        if ($sha === null) {
            $row->save();
            $this->ghDone = (string) __('modboard::ui.github.unchanged');
            $this->notify($this->ghDone, 'warning');

            return;
        }
        $row->github_pushed_at = now();
        $row->github_pushed_sha = $sha;
        $row->save();
        $this->ghDone = (string) __('modboard::ui.sync.done', ['sha' => substr($sha, 0, 7)]);
        $this->notify(__('modboard::ui.github.pushed', ['count' => $pack['count']]));
    }

    /** The inside of the progress block, streamed to the browser while the push request runs. */
    private function progressHtml(int $percent, string $label): string
    {
        return '<div class="mb-row mb-between"><span role="status">'.e($label).'</span><span class="mb-pct">'.$percent.'%</span></div>'
            .'<div class="mb-track"><div class="mb-track-fill mb-live" style="width:'.$percent.'%"></div></div>';
    }

    /** @return array<string, mixed> */
    protected function githubData(): array
    {
        $row = $this->row();
        ['pack' => $pack, 'jars' => $jars, 'published' => $published] = $this->githubPack($row);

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
            'ghRepoName' => (string) $row->github_repo,
            'ghBranchName' => (string) ($row->github_branch ?: 'main'),
            'ghJarSize' => array_sum(array_map(fn ($p) => (int) File::size($p), $jars)),
            'packMods' => $pack['mods'],
            'baseline' => $row->github_manifest,
        ];
    }

    /**
     * The pack the push sends: own jars without a saved link are hosted as files on a release in the repo, and their
     * .pw.toml points there. Server-only and disabled jars stay out; jars missing from the cache are reported.
     *
     * @return array{pack: array{files: array<string, string>, count: int, skipped: list<string>, own: list<string>}, jars: array<string, string>, published: list<string>}
     */
    private function githubPack(ServerSettings $row): array
    {
        $mods = Mod::query()->where('server_id', $row->server_id)->get();
        $cache = app(JarCache::class);
        $urls = $assets = [];
        foreach ($mods as $m) {
            if ($row->github_repo && $m->src === 'local' && ! $m->file_url && preg_match('/\.jar$/i', (string) $m->filename) === 1 && $cache->has((string) $m->sha1)) {
                $assets[$m->key] = GitHubPusher::jarAsset((string) $m->sha1, (string) $m->filename);
                $urls[$m->key] = GitHubPusher::jarUrl((string) $row->github_repo, (string) ($row->github_branch ?: 'main'), $assets[$m->key]);
            }
        }
        $pack = app(PackwizExporter::class)->build($row, (string) $this->server()->name, $mods, clientOnly: true, jarUrls: $urls);
        $jars = $published = [];
        foreach ($pack['own'] as $key) {
            $m = $mods->firstWhere('key', $key);
            $jars[$assets[$key]] = $cache->path((string) $m->sha1);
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
