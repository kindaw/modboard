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

    /** The download-if-missing + run line. $java is the java to run; $args go between the jar and the pack URL. */
    private static function win(string $java, string $args, string $url): string
    {
        $jar = self::BOOTSTRAP;

        return 'powershell -NoProfile -Command "if(!(Test-Path '.$jar.')){iwr -UseBasicParsing -OutFile '.$jar.' '.self::BOOTSTRAP_URL.'}; & '.$java.' -jar '.$jar.' '.$args.self::arg($url).'"';
    }

    private static function unix(string $java, string $args, string $url): string
    {
        $jar = self::BOOTSTRAP;

        return 'sh -c "test -f '.$jar.' || curl -fsSL -o '.$jar.' '.self::BOOTSTRAP_URL.'; '.$java.' -jar '.$jar.' '.$args.self::arg($url).'"';
    }

    /**
     * Pre-launch commands run without a shell, so each OS gets its own shell call. They download the bootstrap jar
     * into the instance folder when it is missing, then sync. Prism sets INST_JAVA; ATLauncher does not, it uses plain java.
     * Only single quotes inside the Windows script, so double-quote splitting keeps it as one argument.
     */
    public static function prismCommand(string $url): string
    {
        return self::win('$env:INST_JAVA', '', $url);
    }

    public static function prismCommandUnix(string $url): string
    {
        return self::unix('$INST_JAVA', '', $url);
    }

    public static function atLauncherCommand(string $url): string
    {
        return self::win('java', '-g -s client ', $url);
    }

    public static function atLauncherCommandUnix(string $url): string
    {
        return self::unix('java', '-g -s client ', $url);
    }
}
