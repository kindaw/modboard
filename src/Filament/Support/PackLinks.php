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
     * $clean, after a sync that succeeded: move every mods/*.jar that packwiz-installer did not list in packwiz.json
     * to mods-removed/ (moved, not deleted, so a player can get a jar back). Nothing moves if the list has no mod.
     */
    private const CLEAN_WIN = 'if($LASTEXITCODE -eq 0){'
        .'$keep=@((Get-Content -Raw -Encoding UTF8 packwiz.json | ConvertFrom-Json).cachedFiles.PSObject.Properties.Value.cachedLocation); '
        .'if($keep -like \'mods/*\'){New-Item -ItemType Directory -Force mods-removed | Out-Null; '
        .'Get-ChildItem mods -File | Where-Object {$_.Extension -eq \'.jar\' -and $keep -notcontains (\'mods/\'+$_.Name)} | Move-Item -Destination mods-removed -Force}}; '
        .'exit $LASTEXITCODE';

    // No exit code means java never ran: without this the launcher reads it as success and starts the game unsynced.
    private const EXIT_WIN = 'if($null -eq $LASTEXITCODE){exit 1}; ';

    // Only plain file names are moved: packwiz.json escapes some characters and sh would split on spaces.
    private const CLEAN_UNIX = ' && if grep -q mods/ packwiz.json; then mkdir -p mods-removed; for f in mods/*.jar; do n=${f#mods/}; '
        .'case $n in *[!A-Za-z0-9._+-]*) ;; *) test ! -f $f || grep -qF mods/$n packwiz.json || mv -f $f mods-removed/ ;; esac; done; fi';

    /**
     * The download-if-missing + run line. $java is the java to run; $args go between the jar and the pack URL.
     * Out-Host makes PowerShell wait: Prism's INST_JAVA is javaw.exe, which would otherwise run in the background
     * while the game starts.
     */
    private static function win(string $java, string $args, string $url, bool $clean): string
    {
        $jar = self::BOOTSTRAP;

        return 'powershell -NoProfile -Command "if(!(Test-Path '.$jar.')){iwr -UseBasicParsing -OutFile '.$jar.' '.self::BOOTSTRAP_URL.'}; & '.$java.' -jar '.$jar.' '.$args.self::arg($url)
            .' | Out-Host; '.self::EXIT_WIN.($clean ? self::CLEAN_WIN : 'exit $LASTEXITCODE').'"';
    }

    private static function unix(string $java, string $args, string $url, bool $clean): string
    {
        $jar = self::BOOTSTRAP;

        return 'sh -c "test -f '.$jar.' || curl -fsSL -o '.$jar.' '.self::BOOTSTRAP_URL.'; '.$java.' -jar '.$jar.' '.$args.self::arg($url).($clean ? self::CLEAN_UNIX : '').'"';
    }

    /**
     * Pre-launch commands run without a shell, so each OS gets its own shell call. They download the bootstrap jar
     * into the instance folder when it is missing, then sync. Prism sets INST_JAVA; ATLauncher does not, it uses plain java,
     * and the Windows Prism command falls back to it so pasting it into ATLauncher still works.
     * Only single quotes inside the scripts, so double-quote splitting keeps each as one argument.
     */
    public static function prismCommand(string $url, bool $clean = false): string
    {
        return self::win('$(if($env:INST_JAVA){$env:INST_JAVA}else{\'java\'})', '', $url, $clean);
    }

    public static function prismCommandUnix(string $url, bool $clean = false): string
    {
        return self::unix('$INST_JAVA', '', $url, $clean);
    }

    public static function atLauncherCommand(string $url, bool $clean = false): string
    {
        return self::win('java', '-g -s client ', $url, $clean);
    }

    public static function atLauncherCommandUnix(string $url, bool $clean = false): string
    {
        return self::unix('java', '-g -s client ', $url, $clean);
    }
}
