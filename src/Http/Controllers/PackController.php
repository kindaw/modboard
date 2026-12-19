<?php

namespace Kindaw\Modboard\Http\Controllers;

use Illuminate\Support\Facades\File;
use Illuminate\Http\Response;
use Kindaw\Modboard\Models\Mod;
use Kindaw\Modboard\Models\ServerSettings;
use Kindaw\Modboard\Services\PackwizExporter;
use Symfony\Component\HttpFoundation\HeaderUtils;
use ZipArchive;

/**
 * Serves the packwiz pack of a server at its secret link. Built fresh on every request from the saved mod list,
 * so it is always what Apply last saw. Server-only mods are not in it. Any wrong token or file is the same 404.
 */
class PackController
{
    private const HEADERS = ['X-Content-Type-Options' => 'nosniff', 'Cache-Control' => 'no-cache', 'Referrer-Policy' => 'no-referrer'];

    public function file(string $token, string $path, PackwizExporter $exporter): Response
    {
        $files = $this->files($token, $exporter);

        return response($files[$path] ?? abort(404), 200, ['Content-Type' => 'text/plain; charset=utf-8'] + self::HEADERS);
    }

    public function zip(string $token, PackwizExporter $exporter): Response
    {
        $files = $this->files($token, $exporter);
        $tmp = tempnam(sys_get_temp_dir(), 'mbz');
        try { // read into memory (a pack is small) so no temp file outlives the request, even on HEAD or an aborted client
            $zip = new ZipArchive;
            abort_unless($zip->open($tmp, ZipArchive::OVERWRITE) === true, 500);
            foreach ($files as $name => $body) {
                $zip->addFromString($name, $body);
            }
            $zip->close();
            $zipped = (string) file_get_contents($tmp);
        } finally {
            File::delete($tmp);
        }

        return response($zipped, 200, [
            'Content-Type' => 'application/zip',
            'Content-Disposition' => HeaderUtils::makeDisposition(HeaderUtils::DISPOSITION_ATTACHMENT, 'modboard-pack.zip'),
        ] + self::HEADERS);
    }

    /** @return array<string, string> */
    private function files(string $token, PackwizExporter $exporter): array
    {
        $row = ServerSettings::query()->where('pack_token', $token)->first();
        abort_if($row === null || $row->enabled === false || ! $row->loader || ! $row->mc, 404);
        $name = (string) ($row->server?->name ?? 'Modboard pack');

        return $exporter->build($row, $name, Mod::query()->where('server_id', $row->server_id)->get(), clientOnly: true)['files'];
    }
}
