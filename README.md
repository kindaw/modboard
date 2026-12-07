# Modboard

A [Pelican Panel](https://pelican.dev) plugin for managing Minecraft mods per server.

## Features

**Modboard page** (on each server)
- Browse and add mods from Modrinth and CurseForge, with dependencies resolved for you.
- Mods are sorted into Server, Both and Client columns, based on the jar's side.
- Before anything changes, Apply shows the diff: added, changed and removed mods, and files added by hand. You can also force apply, which stops the server, applies the changes and starts it again.
- Upload your own jars. You can give one a public download link so the player pack includes it.
- Rescan the server's `mods/` folder and adopt the jars already there.
- Every apply is saved, and History lets you roll back.
- Export the list as CSV, or import one (merge only).
- When the egg switches loader or Minecraft version, Modboard shows which mods have a file for the new one.

**Modsync page** (on each server)
- A private pack link (packwiz `pack.toml` and a `.zip`) that players' launchers sync from.
- Copy-paste pre-launch commands for Prism Launcher and ATLauncher on Windows and Linux/macOS. They download the packwiz bootstrap when it is missing.
- Push the pack to a GitHub repo.

**Admin**
- Choose which servers get Modboard, and override their loader and Minecraft version.
- A CurseForge API key. Each install brings its own; none ships with the plugin.

## Permissions

These are subuser permissions under **Mods (Modboard)**:

| Permission | Allows |
|---|---|
| `mods.view` | See the list and the pending changes, export CSV |
| `mods.manage` | Add, remove, update, pin and disable mods, roll back, import CSV |
| `mods.sync` | Set the GitHub repo and token, push the pack |
| `mods.apply` | Apply the list to the server files |

Force apply needs `mods.apply`, `control.stop` and `control.start`.

## Install

From the [Hub](https://pelican.dev/plugins) soon, or by hand:

1. Download `modboard.zip` from the [latest release](https://github.com/kindaw/modboard/releases/latest).
2. Extract it into the panel's `plugins/` folder, so you get `plugins/modboard/plugin.json`.
3. In the admin area, open Plugins, install and enable **Modboard**.

It needs Pelican `1.0.0-rc.4` or later. All file and power actions go through Wings, so it works with several nodes.

## Notes

- CurseForge is optional. Without a key, only Modrinth is searched.
- The pack link holds a secret token. Anyone who has it can download the pack. You can make a new link at any time.

## Licence

MIT
