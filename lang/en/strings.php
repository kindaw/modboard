<?php

// Every user-facing string of Modboard. Used as __('modboard::strings.…').

return [

    'name' => 'Modboard',

    'source' => [
        'mr' => 'Modrinth',
        'cf' => 'CurseForge',
        'local' => 'your own jars',
    ],

    'side_auto' => 'automatic',

    'errors' => [
        'provider_unreachable' => 'Can\'t reach :site. Try again in a moment.',
        'provider_error' => ':site answered with error :status.',
        'curseforge_no_key' => 'No CurseForge API key. An admin can add one in Admin > Plugins > Modboard settings.',
        'unknown_source' => 'Unknown mod source ":src".',
        'jar_invalid' => ':name is not a valid jar.',
        'jar_unreadable' => ':name could not be read.',
        'link_invalid' => 'That link is not allowed. Use a public https link.',
        'link_failed' => 'The download failed or the file is too big.',
        'link_html' => 'The link gave a web page, not a file. For Google Drive, share it with anyone who has the link.',
        'link_mismatch' => 'The link gives a different file than this jar. Upload the same jar there, or upload the new one here.',
        'not_own_jar' => 'Only your own jars take a download link.',
        'server_not_set_up' => 'Set the loader and Minecraft version for this server first.',
        'not_in_list' => 'That mod is not in this server\'s list.',
        'mod_not_found' => ':key was not found.',
        'no_file' => 'No :loader :mc file for :title.',
        'no_file_dep' => 'No :loader :mc file for :title (needed as a dependency).',
        'version_not_found' => 'That version was not found.',
        'version_wrong_target' => 'Version :version is not for :loader :mc.',
        'already_in_list' => ':title is already in the list as :other (from :where).',
        'no_sha1' => ':title: the mod site gives no sha1 for this file.',
        'local_version' => 'Your own jars change by uploading a new jar.',
        'already_newest' => ':title is already the newest :type for :loader :mc.',
        'bad_target' => 'That is not a loader and Minecraft version Modboard can use.',
        'bad_side' => 'The side must be server, both or client.',
        'snapshot_not_found' => 'That history entry was not found.',
        'csv_too_large' => 'The CSV is too large (at most :max KB).',
        'csv_not_utf8' => 'The CSV is not valid UTF-8 text.',
        'csv_binary' => 'The CSV contains binary or control characters.',
        'csv_bad_comment' => 'The first line starts with # but is not a Modboard header ("# modboard v1 loader=… mc=…").',
        'csv_wrong_loader' => 'This CSV is for :file_loader, but this server runs :loader.',
        'csv_wrong_mc' => 'This CSV is for Minecraft :file_mc, but this server runs :mc.',
        'csv_wrong_both' => 'This CSV is for :file_loader :file_mc, but this server runs :loader :mc.',
        'csv_empty' => 'The CSV is empty.',
        'csv_bad_header' => 'The CSV header is not valid. It needs a "key" column and no column twice.',
        'csv_too_many_rows' => 'The CSV has too many rows (at most :max).',
    ],

    // Why a CSV row was not used.
    'csv_row' => [
        'too_many_fields' => 'more fields than the header',
        'bad_key' => 'the key is not valid',
        'bad_source' => 'the source does not match the key',
        'bad_version_id' => 'the version id is not valid',
        'bad_version' => 'the version is too long',
        'bad_title' => 'the title is too long',
        'bad_side' => 'the side must be server, both or client',
        'bad_bool' => 'pinned and disabled must be true or false',
        'bad_notes' => 'the notes are too long',
        'duplicate' => 'the same key is in the file twice',
    ],

    // Evidence shown next to a detected side.
    'side_ev' => [
        'modrinth' => 'Modrinth: client :client, server :server',
        'curseforge' => 'CurseForge tags: :tags',
        'env' => ':file: environment = ":env"',
        'client_only' => 'mods.toml: clientSideOnly = true',
        'ignore_all' => 'mods.toml: displayTest = "IGNORE_ALL_VERSION" (usually client-only)',
        'ignore_server' => 'mods.toml: displayTest = "IGNORE_SERVER_VERSION" (server-only)',
        'display_test' => 'mods.toml: displayTest = :value (assumes both sides)',
    ],

    // History (snapshot) messages.
    'history' => [
        'add' => 'Add :title',
        'add_with_deps' => 'Add :title (+:count dependencies)',
        'remove' => 'Remove :title',
        'remove_with_libs' => 'Remove :title (+:count unused libraries)',
        'version' => ':title: :from → :to',
        'version_pinned' => ':title: :from → :to (pinned)',
        'switch' => 'Switch to :loader :mc',
        'pin' => 'Pin :title :version',
        'unpin' => 'Unpin :title :version',
        'disable' => 'Disable :title',
        'enable' => 'Enable :title',
        'side' => ':title: side :side',
        'note' => ':title: note',
        'link' => ':title: download link',
        'rollback' => 'Roll back to: :message',
        'before_import' => 'Before CSV import',
        'import' => 'Import CSV (:added new, :changed version changes)',
    ],

    // ⚠ notes after a version change.
    'dep_note' => [
        'added' => 'added :list',
        'nofile' => 'no file for :list',
        'removed' => 'no longer needs :list',
    ],
];
