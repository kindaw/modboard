<?php

namespace Kindaw\Modboard\Services;

use Illuminate\Support\Facades\File;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Kindaw\Modboard\Exceptions\ModboardException;

/**
 * Downloads a jar from a link the user pasted (direct link, GitHub file/release, Google Drive share link) into a temp file.
 * https only. Every hop (redirects are followed by hand) must resolve to public IPv4 addresses, which curl is then
 * pinned to (CURLOPT_RESOLVE, IPv4 only), and the size is capped.
 */
class LinkFetcher
{
    /** A link a download tool can fetch: GitHub blob → raw, Drive share → direct download. */
    public static function direct(string $url): string
    {
        $url = trim($url);
        if (preg_match('~^https://(?:www\.)?github\.com/([^/]+/[^/]+)/blob/(.+)$~i', $url, $m)) {
            return 'https://github.com/'.$m[1].'/raw/'.preg_replace('/[?#].*$/', '', $m[2]);
        }
        if (preg_match('~^https://(?:drive|docs)\.google\.com/(?:file/d/|open\?id=|uc\?(?:[^#]*&)?id=)([A-Za-z0-9_-]{10,})~i', $url, $m)
            || preg_match('~^https://drive\.google\.com/file/d/([A-Za-z0-9_-]{10,})~i', $url, $m)) {
            return 'https://drive.usercontent.google.com/download?id='.$m[1].'&export=download&confirm=t';
        }

        return $url;
    }

    /**
     * @return array{path: string, name: string} a temp file the caller must delete
     *
     * @throws ModboardException
     */
    public function fetch(string $input): array
    {
        $url = self::direct($input);
        $max = (int) config('modboard.jar.max_upload_bytes', 256 * 1024 * 1024);
        $tmp = tempnam(sys_get_temp_dir(), 'mbl');
        try {
            for ($hop = 0; $hop < 6; $hop++) {
                $ips = $this->assertPublic($url);
                $host = strtolower((string) parse_url($url, PHP_URL_HOST));
                try {
                    $r = Http::withOptions([
                        'allow_redirects' => false, 'sink' => $tmp, 'force_ip_resolve' => 'v4',
                        'curl' => [CURLOPT_RESOLVE => [$host.':443:'.implode(',', $ips)]],
                        'progress' => function ($total, $got) use ($max) { // abort a stream that outgrows the cap
                            if ($got > $max) {
                                throw new \RuntimeException('too big');
                            }
                        },
                    ])->timeout(120)->connectTimeout(10)->withHeaders(['User-Agent' => 'modboard'])->get($url);
                } catch (ConnectionException|\RuntimeException) {
                    throw new ModboardException('link_failed');
                }
                if ($r->redirect()) {
                    $url = (string) $this->absolute($url, $r->header('Location'));

                    continue;
                }
                if (! $r->successful()) {
                    throw new ModboardException('link_failed');
                }
                $size = (int) @filesize($tmp);
                if ($size <= 0 || $size > $max) {
                    throw new ModboardException('link_failed');
                }
                if (str_starts_with(strtolower($r->header('Content-Type')), 'text/html')) {
                    throw new ModboardException('link_html'); // a sign-in or "too big to scan" page, not the file
                }

                return ['path' => $tmp, 'name' => $this->name($r->header('Content-Disposition'), $url)];
            }
            throw new ModboardException('link_failed');
        } catch (\Throwable $e) {
            File::delete($tmp);
            throw $e;
        }
    }

    private function name(string $disposition, string $url): string
    {
        if (preg_match('/filename\*=UTF-8\'\'([^;]+)/i', $disposition, $m)) {
            return rawurldecode($m[1]);
        }
        if (preg_match('/filename="?([^";]+)"?/i', $disposition, $m)) {
            return $m[1];
        }

        return rawurldecode(basename((string) parse_url($url, PHP_URL_PATH)));
    }

    private function absolute(string $base, string $location): string
    {
        if (preg_match('~^https?://~i', $location)) {
            return $location;
        }
        $p = parse_url($base);

        return 'https://'.$p['host'].(str_starts_with($location, '/') ? '' : '/').$location;
    }

    /**
     * @return list<string> the IPv4 addresses of the host, all public: curl is pinned to them
     *
     * @throws ModboardException
     */
    private function assertPublic(string $url): array
    {
        $p = parse_url($url);
        if (($p['scheme'] ?? '') !== 'https' || empty($p['host']) || isset($p['user']) || (isset($p['port']) && $p['port'] !== 443)) {
            throw new ModboardException('link_invalid');
        }
        // curl rewrites hosts like 0x7f.1 or 2130706433 itself, past the pin: only a plain IPv4 or a name ending in a letter.
        $host = rtrim($p['host'], '.');
        if (! filter_var($host, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) && ! preg_match('/(?:^|\.)[a-z][^.]*$/i', $host)) {
            throw new ModboardException('link_invalid');
        }
        $ips = gethostbynamel($p['host']) ?: [];
        if ($ips === []) {
            throw new ModboardException('link_failed');
        }
        foreach ($ips as $ip) {
            // The global-range flag leaves multicast open; everything from 0xE0000000 up (224/4 and above) is multicast, reserved or broadcast.
            if (! filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE | FILTER_FLAG_GLOBAL_RANGE) || ip2long($ip) >= 0xE0000000) {
                throw new ModboardException('link_invalid');
            }
        }

        return $ips;
    }
}
