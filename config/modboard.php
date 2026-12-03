<?php

// Modboard settings that are not secret. The CurseForge API key is NOT here:
// it is an encrypted plugin setting (see Kindaw\Modboard\Services\PluginSettings).

return [

    // Public mod site APIs. Overridable for mirrors or tests.
    'modrinth' => [
        'base_url' => env('MODBOARD_MODRINTH_URL', 'https://api.modrinth.com/v2'),
        'site_url' => 'https://modrinth.com', // for "open on Modrinth" links
    ],

    'curseforge' => [
        'base_url' => env('MODBOARD_CURSEFORGE_URL', 'https://api.curseforge.com/v1'),
        'game_id' => 432, // Minecraft
    ],

    'http' => [
        'user_agent' => 'Modboard (Pelican panel plugin)',
        'timeout' => 30,
    ],

    // CSV import limits (docs/scope.md section 10).
    'csv' => [
        'max_bytes' => 1024 * 1024,
        'max_rows' => 500,
    ],

    // Jar inspection limits: metadata files bigger than this are not read (zip bomb guard).
    'jar' => [
        'max_meta_bytes' => 1024 * 1024,
    ],

    // Local jar cache, relative to storage/app.
    'cache_path' => 'modboard/cache',

    // Force apply: seconds of warning before the server is stopped.
    'countdown_seconds' => 60,

    // Force apply: how long to wait for the server to stop before giving up (nothing is changed then).
    'stop_wait_seconds' => 120,

    // Apply history entries kept in mm_server_state.history.
    'history_keep' => 50,
];
