<?php

// Strings of the apply path (Wings files, server state, scan, apply, force apply, adopt).
// Used as __('modboard::apply.…'). Errors are thrown as Kindaw\Modboard\Exceptions\ApplyException('<key>').

return [

    'errors' => [
        'bad_filename' => '":name" is not a jar file name Modboard can use (mods/<name>.jar, no folders).',
        'bad_url' => ':name: the download link is not an https link.',
        'bad_sha1' => 'That is not a sha1 checksum.',
        'bad_mode' => 'Unknown force apply mode.',
        'file_exists' => ':name is already on the server.',
        'local_missing' => ':name: the jar is missing from the panel\'s jar cache. Upload it again.',
        'size_mismatch' => ':name: the file on the server has :got bytes, but :expected were expected. It was removed.',
        'sha1_mismatch' => ':name: the file on the server does not match the mod site\'s checksum (the download may have been an error page). It was removed.',
        'wings_unreachable' => 'Can\'t reach the server\'s node (Wings). Nothing more was changed. Try again in a moment.',
        'wings_error' => 'The server\'s node (Wings) answered with error :status.',
        'pull_failed' => ':name: the server\'s node could not download the file (error :status). Remote downloads may be switched off in the Wings settings (api.disable_remote_download).',
        'write_failed' => ':name: the file could not be written to the server (error :status).',
        'read_failed' => ':name: the file could not be read from the server (error :status).',
        'delete_failed' => 'Could not remove :name from the server (error :status).',
        'temp_failed' => 'Could not create a temporary file on the panel.',
        'cache_write_failed' => 'Could not save the jar in the panel\'s jar cache.',
        'download_failed' => ':title: the download failed (error :status).',
        'download_sha1_mismatch' => ':title: the download does not match the mod site\'s checksum.',
        'power_failed' => 'The server could not be told to :action (error :status).',
        'state_unknown' => 'The server\'s node did not say whether the server is stopped, so nothing was changed. Try again in a moment.',
        'server_missing' => 'The server\'s container is missing on its node.',
        'server_running' => 'The server is :state. Stop it first, or use Force apply.',
        'stop_timeout' => 'The server was still running :seconds seconds after it was told to stop. Nothing was changed.',
        'busy' => 'An apply is already running for this server.',
        'no_source' => 'No file to put on the server for: :list. Upload the jar on the Mods tab.',
        'job_failed' => 'The background job stopped unexpectedly. Check the panel log.',
    ],

    'progress' => [
        'queued' => 'Waiting for the queue worker…',
        'countdown' => 'Stopping in :seconds s. Players were warned.',
        'stopping' => 'Stopping the server…',
        'scanning' => 'Reading the server\'s mods folder…',
        'writing' => 'Writing :title (:n of :total)…',
        'deleting' => 'Removing :count file(s)…',
        'saving' => 'Saving…',
        'starting' => 'Starting the server…',
        'done' => 'Applied: :written jar(s) written, :deleted removed.',
        'restarted' => 'The server was started again.',
        'cancelled' => 'Cancelled. Nothing was changed.',
    ],

    // Sent to the players with the console "say" command.
    'say' => [
        'countdown' => 'The server restarts in :seconds seconds to update its mods.',
        'cancelled' => 'The restart was cancelled.',
    ],

    'adopt' => [
        'wrong_loader' => ':name is a :jar mod, but this server runs :loader.',
        'no_metadata' => 'no loader metadata in the jar',
    ],

    // History (snapshot) messages.
    'history' => [
        'adopt' => 'Adopt :name from the server',
    ],
];
