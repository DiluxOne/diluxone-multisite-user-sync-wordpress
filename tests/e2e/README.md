# End-to-end tests

A real browser (Playwright, Chromium) against a real WordPress network. The
plugin is a network plugin, so the suite runs where it lives: the wp-env
**dev site is a subdirectory network** (`.wp-env.json`, `"multisite": true`,
<http://localhost:8898>). One check needs the opposite, a WordPress that is
*not* a network, and runs on the Plugin Check environment's tests site
(<http://localhost:8901>), with the built plugin mounted.

## What has to be up

```bash
make install     # composer, npm, and Playwright's Chromium (once)
make env         # the dev network (8898) and the tests network (8899)
make test-e2e    # the network suite, then the single-site check
```

`make test-e2e-single` starts the Plugin Check environment itself (`make
dist` first) and runs only the single-site check.

`make pre-pr` needs none of this up: it starts a network of its own in
`build/pre-pr-own` (<http://localhost:8902>, the tests network on 8903), runs
the network suite there with `CI=1` (CI's retries and reporter),
`WPMUS_ENV=build/pre-pr-own` and `WP_BASE_URL=http://localhost:8902`, then the
single-site check, and stops both environments at the end. `WPMUS_ENV` names
the wp-env project of the dev network for the suite: its `.wp-env.json` gives
the URL, and WP-CLI runs in that project's containers.

## How it is built

| Piece | What it does |
| --- | --- |
| [`playwright.config.ts`](../../playwright.config.ts) | Projects: `setup`, `chromium` and `teardown` always; `single`, `visual` and `listing` only when their variable is set. |
| [`global.setup.ts`](global.setup.ts) / [`global.teardown.ts`](global.teardown.ts) | Write down the three toggles and the queue, turn the toggles off, sweep what an interrupted run left, sign in as the super admin; the teardown deletes everything the run made and puts the rest back. The dev network is somebody's: nothing else is touched. |
| [`support/env.ts`](support/env.ts) | The URLs, read from `.wp-env.json` (never a hardcoded port; `WPMUS_ENV`'s when it names another project) and the environment. |
| [`support/cli.ts`](support/cli.ts) | WP-CLI in the wp-env container: `docker exec` into the project's own container when it can find it (matched by the hash wp-env names the project after, since `make env` and `make pre-pr` both mount this checkout), `npx wp-env run` otherwise. Its WP-CLI never spawns WP-Cron (`DISABLE_WP_CRON` for that process only): a spawn from the cli container cannot reach the site, and the lock it leaves would keep visits from spawning WP-Cron for a minute. |
| [`support/network.ts`](support/network.ts) | Builds the cases (sites with a default role, archived or spam sites, users with memberships, super admins) and reads what the plugin did (memberships, the queue, the removal record). Everything is named `e2e-…`. |
| [`support/ui.ts`](support/ui.ts) | The plugin's screens by page slug, their forms, signing in as somebody else. |
| [`support/screens.ts`](support/screens.ts) | The registry of every screen and tab. The layout spec fails when the menu or a tab strip has one that is not listed. |
| [`support/layout.ts`](support/layout.ts) | The layout invariants: overlap, overflow, blank boxes, hidden elements still drawn, sideways scroll, at 1600/1280/960/782 px. |
| [`mu-plugin/wpmus-e2e.php`](mu-plugin/wpmus-e2e.php) | Test-only; its folder is mapped as mu-plugins by `.wp-env.json` and the Plugin Check environment: turns the plugin's public filters from the network option `wpmus_e2e_knobs` (inline limit, batch size, time limit, excluded sites, replicating administrator), can hold WP-Cron for web requests so a queued sync can be looked at before it moves, and can pause the first background batch so a test changes the queue while a run works on it. |
| [`mu-plugin/wpmus-coverage.php`](mu-plugin/wpmus-coverage.php) | Test-only: while `make coverage` runs, records the plugin lines each request executes into `build/coverage/e2e/`. Does nothing otherwise. |
| [`mu-plugin/dx-offline.php`](mu-plugin/dx-offline.php) | Does nothing: the mount point CI's offline step bind-mounts the organisation's offline must-use plugin over. Committed so Docker never creates it in the shared folder while wp-env's containers start together, a race that made `wp-env start` fail. Do not remove it. |

Tests act as a person does: the forms, the menus, the buttons. WP-CLI only
sets a case up and reads the result, and runs WP-Cron's event when a test
moves a background sync on one run at a time.

## The pictures

- `make test-visual` compares every screen with the baseline in
  [`snapshots/`](snapshots/); `make test-visual-update` retakes them. A
  baseline belongs to the machine that took it (fonts, smoothing), so neither
  `make test-e2e` nor CI compares them. Read the diff before committing it.
- `make screenshots` retakes the wordpress.org listing screenshots,
  `.wordpress-org/screenshot-1..6.png`, from the real screens; the captions
  under `== Screenshots ==` in `readme.txt` are what they answer to.

## Which test covers what

[`COVERAGE.md`](COVERAGE.md).
