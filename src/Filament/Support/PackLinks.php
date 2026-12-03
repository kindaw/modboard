<?php

namespace Kindaw\Modboard\Filament\Support;

use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Kindaw\Modboard\Models\ServerSettings;

/**
 * The player pack links. The routes are step 5; until they exist the URL falls back to
 * /modboard/p/{token}/pack.toml on the panel's own host (named routes: modboard.pack, modboard.pack.zip).
 */
class PackLinks
{
    public static function newToken(): string
    {
        return Str::random(40);
    }

    /** The settings row of a server; created on first use (with a pack token). */
    public static function row(int $serverId): ServerSettings
    {
        $row = ServerSettings::query()->firstOrCreate(['server_id' => $serverId]);
        if (! $row->pack_token) {
            $row->pack_token = self::newToken();
            $row->save();
        }

        return $row;
    }

    public static function regenerate(int $serverId): ServerSettings
    {
        $row = self::row($serverId);
        $row->pack_token = self::newToken();
        $row->save();

        return $row;
    }

    public static function packUrl(string $token): string
    {
        return Route::has('modboard.pack')
            ? route('modboard.pack', ['token' => $token])
            : url('/modboard/p/'.rawurlencode($token).'/pack.toml');
    }

    public static function zipUrl(string $token): string
    {
        return Route::has('modboard.pack.zip')
            ? route('modboard.pack.zip', ['token' => $token])
            : url('/modboard/p/'.rawurlencode($token).'/pack.zip');
    }

    public const BOOTSTRAP = 'packwiz-installer-bootstrap.jar';

    /** Where players get the installer; they put it in the instance's .minecraft folder. */
    public const BOOTSTRAP_PAGE = 'https://github.com/packwiz/packwiz-installer-bootstrap/releases/latest';

    /** Safe URLs go bare so the same text works in sh and in cmd (cmd does not know single quotes). */
    private static function arg(string $url): string
    {
        return preg_match('~^[A-Za-z0-9:/._?=&%-]+$~', $url) ? $url : escapeshellarg($url);
    }

    public const BOOTSTRAP_URL = 'https://github.com/packwiz/packwiz-installer-bootstrap/releases/latest/download/packwiz-installer-bootstrap.jar';

    /**
     * Prism Launcher pre-launch command (it runs without a shell, so each OS gets its own shell call).
     * Downloads the bootstrap jar into the instance's .minecraft folder when it is missing, then syncs.
     * Windows: PowerShell. Only single quotes inside, so Prism's double-quote splitting keeps it as one argument.
     */
    public static function prismCommand(string $url): string
    {
        $jar = self::BOOTSTRAP;

        return 'powershell -NoProfile -Command "if(!(Test-Path '.$jar.')){iwr -UseBasicParsing -OutFile '.$jar.' '.self::BOOTSTRAP_URL.'}; & $env:INST_JAVA -jar '.$jar.' '.self::arg($url).'"';
    }

    /** Linux and macOS twin of prismCommand(). */
    public static function prismCommandUnix(string $url): string
    {
        $jar = self::BOOTSTRAP;

        return 'sh -c "test -f '.$jar.' || curl -fsSL -o '.$jar.' '.self::BOOTSTRAP_URL.'; $INST_JAVA -jar '.$jar.' '.self::arg($url).'"';
    }

    public static function atLauncherCommand(string $url): string
    {
        return 'java -jar '.self::BOOTSTRAP.' -g -s client '.self::arg($url);
    }
}
