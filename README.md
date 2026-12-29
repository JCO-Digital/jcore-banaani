# JCORE Banaani

Create and edit media library images with Google's Gemini image model.

This file covers the repository and the development workflow. What the plugin does, and how to use it, is in [readme.txt](readme.txt).

## Requirements

- PHP 8.2+
- WordPress 6.7+
- Node 22+ and [pnpm](https://pnpm.io/)
- [Composer](https://getcomposer.org/) and [WP-CLI](https://wp-cli.org/) (WP-CLI is only needed for the translation targets)

## Getting started

```sh
pnpm install
composer install
pnpm build
```

`pnpm playground:mock` needs any non-empty API key in the settings. Open the site as `127.0.0.1`, not `localhost`, or REST requests fail on CORS.

Then run a throwaway WordPress with the plugin mounted:

```sh
pnpm playground
```

That serves [WordPress Playground](https://wordpress.org/playground/) on <http://127.0.0.1:8822> from `.wp/blueprint.json`, logged in as `admin` / `password`. Plugin Check is installed alongside it.

## Scripts

| Command                                  | What it does                                                 |
| ---------------------------------------- | ------------------------------------------------------------ |
| `pnpm build`                             | Build `src/` into `build/`.                                  |
| `pnpm start`                             | Same, in watch mode.                                         |
| `pnpm check`                             | Everything CI lints: ESLint, Stylelint and PHPCS.            |
| `pnpm lint:js` / `lint:css` / `lint:php` | One linter at a time.                                        |
| `pnpm format`                            | Format `src/` with `wp-scripts format`.                      |
| `composer lint:fix`                      | Fix what PHPCBF can fix.                                     |
| `pnpm i18n`                              | Regenerate the POT, the MO files and the JS translation JSON. |
| `pnpm playground`                        | Serve the plugin in WordPress Playground.                    |
| `pnpm playground:mock`                   | The same with a fake Gemini: nothing is sent or billed.      |
| `pnpm test`                              | Integration tests in Playground, against the fake Gemini.    |

A `Makefile` wraps the same scripts (`make ci` is the entry point the shared publish workflow calls); it is a shim, not a second build system.

## Layout

```
jcore-banaani.php    Plugin header, constants, autoloader, bootstrap
uninstall.php   Removes stored data on delete
includes/       Classes; Jcore\Banaani\Foo_Bar lives in includes/class-foo-bar.php
src/admin/      Settings screen
src/editor/     Image editor
tests/          Integration tests and the fake Gemini
languages/      .po sources; .pot, .mo and .json are generated
```

## How it works

- `Drafts` keeps a session per editing round in `uploads/jcore-banaani/<random id>/`. Only its owner can read it, through REST.
- `Gemini` calls the Interactions API with `store: false` and sends the current image each time.
- `Library` saves results. A replacement keeps every file name when the format and ratio stay the same. Originals are copied to `*-original-<random>.*`, listed in `_jcore_banaani_backup`. Files that drop out of the metadata are listed in `_jcore_banaani_files` and deleted with the attachment.

## REST API

All under `jcore-banaani/v1`. `/settings` needs `manage_options`, the rest `upload_files`; opening, replacing and restoring also need `edit_post` on the image.

| Route | Method | What it does |
| --- | --- | --- |
| `/settings` | GET, POST | Read or change settings. The API key is write-only. |
| `/sessions` | POST | Start a session, optionally from an `attachment`. |
| `/sessions/<id>` | GET, DELETE | Read or discard a session. |
| `/sessions/<id>/generate` | POST | Make a new version from a `prompt` or `filter`. |
| `/sessions/<id>/steps/<n>/image` | GET | The image itself. |
| `/sessions/<id>/save` | POST | Save a `step` as a new attachment. |
| `/sessions/<id>/replace` | POST | Replace the original with a `step`. |
| `/attachments/<id>/restore` | POST | Bring the original back. |

## Hooks

- `jcore_banaani_filters` – add, change or remove one-click filters.
- `jcore_banaani_request` – change the request body sent to Gemini.

## Releasing

Pushing to `main` runs `.github/workflows/release.yml`:

1. **check** – lint, build, then run Plugin Check against the tree minus `.distignore`. Also runs on pull requests.
2. **release** – [foonver](https://github.com/foonly/foonver) reads the conventional commits since the last tag, bumps the version, syncs it into `jcore-banaani.php`, `readme.txt` and `package.json`, writes the `== Changelog ==` section of `readme.txt` and pushes the tag.
3. **publish** – the reusable workflow in [jcore-update](https://github.com/JCO-Digital/jcore-update) builds the zip, attaches it to a GitHub release, registers the version with `update.jcore.fi`, pushes to the dist repository when `dist_deploy` is `true` and posts to Slack.

Every commit that reaches `main` produces a release, so work on branches and merge through pull requests. Commit messages must follow [Conventional Commits](https://www.conventionalcommits.org/).

`.distignore` is the single list of what does not ship.

## License

GPL-2.0-or-later. See [LICENSE](LICENSE).
