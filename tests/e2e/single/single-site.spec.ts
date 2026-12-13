import { test, expect, Page } from '@playwright/test';
import { wp } from '../support/cli';
import { ADMIN_PASS, ADMIN_USER, SINGLE_ENV, SINGLE_URL } from '../support/env';
import { signIn } from '../support/ui';

/**
 * On a WordPress that is not a network the plugin has nothing to do. Activated
 * there, it says it needs WordPress Multisite, deactivates itself, and leaves
 * nothing behind: no menu, no trigger, no stored option.
 *
 * Runs against a plain single site with the BUILT plugin mounted (the tests
 * site of the Plugin Check environment, `make test-e2e-single`), so what is
 * checked is also what ships.
 */

const SLUG = 'wpm-user-sync';

/**
 * WP-CLI on the site the browser is on. `make test-e2e-single` points the
 * browser at the Plugin Check environment's tests site (WPMUS_SINGLE_URL),
 * whose WP-CLI is `tests-cli`; with no WPMUS_SINGLE_URL (the "Test first"
 * check's single site) the browser is on the dev site, whose WP-CLI is `cli`.
 * A command run on the other site would leave the browser's site as it was.
 */
const SITE_CLI = SINGLE_URL ? 'tests-cli' : 'cli';

const cli = (args: string[]): string => wp(args, { cwd: SINGLE_ENV, container: SITE_CLI });

/** How a command ended: whether it exited with 0, and what it printed (stdout and stderr when it failed). */
interface Outcome {
	ok: boolean;
	out: string;
}

function attempt(run: () => string): Outcome {
	try {
		return { ok: true, out: run() };
	} catch (error) {
		const failed = error as { stdout?: string; stderr?: string };
		return { ok: false, out: `${failed.stdout ?? ''}\n${failed.stderr ?? ''}` };
	}
}

/** A command's output, also when it exits with an error. */
function outputOf(run: () => string): string {
	return attempt(run).out;
}

async function signInAsAdmin(page: Page): Promise<void> {
	await page.goto('/wp-login.php');
	await signIn(page, ADMIN_USER, ADMIN_PASS, /wp-admin/);
}

test.beforeAll(() => {
	expect(cli(['eval', 'echo is_multisite() ? "network" : "single";'])).toBe('single');
	// Wherever an earlier run left it: inactive, so the test activates it the way a person does.
	// Neither command may end the file: with the plugin active, a requirements
	// check that ends WP-CLI commands would end this one too, and that is for a
	// test to say, with an assertion.
	outputOf(() => cli(['plugin', 'deactivate', SLUG]));
	outputOf(() => cli(['option', 'delete', 'wpmus_newSiteSync', 'wpmus_newUserSync', 'wpmus_setUserRoleSync']));
});

test('activating it explains that it needs a network, and deactivates it', async ({ page }) => {
	await signInAsAdmin(page);
	await page.goto('/wp-admin/plugins.php');

	const row = page.locator(`tr[data-slug="${SLUG}"]`);
	await expect(row).toHaveClass(/inactive/);
	await Promise.all([page.waitForLoadState('load'), row.locator('.activate a').click()]);

	// WordPress activates it, and the first admin request after that is the
	// plugin's requirements check: a page that says why, and a way back.
	await expect(page.locator('.wp-die-message')).toContainText('requires WordPress Multisite');
	await expect(page.locator('a[href*="plugins.php"]')).toBeVisible();

	await page.goto('/wp-admin/plugins.php');
	await expect(page.locator(`tr[data-slug="${SLUG}"]`)).toHaveClass(/inactive/);
	expect(cli(['plugin', 'status', SLUG])).toContain('Inactive');
});

test('while it was active it hooked nothing: no menu, no option, and a new user is just a new user', async ({ page }) => {
	// Active, as the moment right after activation: the plugin is loaded on
	// every request until the requirements check turns it off.
	cli(['plugin', 'activate', SLUG]);

	const hooked = cli([
		'eval',
		`$found = array();
		foreach ( array( 'user_register', 'wpmu_new_user', 'wp_initialize_site', 'set_user_role', 'admin_menu', 'network_admin_menu', 'wpmus_process_sync_queue' ) as $hook ) {
			if ( empty( $GLOBALS['wp_filter'][ $hook ] ) ) { continue; }
			foreach ( $GLOBALS['wp_filter'][ $hook ]->callbacks as $callbacks ) {
				foreach ( $callbacks as $callback ) {
					if ( is_array( $callback['function'] ) && is_object( $callback['function'][0] ) && 0 === strpos( get_class( $callback['function'][0] ), 'WPMUS' ) ) { $found[] = $hook; }
				}
			}
		}
		echo $found ? implode( ',', $found ) : 'nothing';`,
	]);
	expect(hooked, 'no menu, no trigger and no queue hooked').toBe('nothing');

	const login = `single-${Date.now().toString(36)}`;
	cli(['user', 'create', login, `${login}@example.com`, '--role=subscriber']);
	expect(cli(['option', 'list', '--search=wpmus*', '--format=count'])).toBe('0');
	cli(['user', 'delete', login, '--yes']);

	await signInAsAdmin(page);
	await expect(page.locator('#toplevel_page_wpmus-sitehome')).toHaveCount(0);
	await expect(page.locator('.wp-die-message')).toContainText('requires WordPress Multisite');
	expect(cli(['plugin', 'status', SLUG])).toContain('Inactive');
});

test('a WP-CLI command that fires admin_init leaves it active and finishes', () => {
	// A command is not an administrator looking at a screen: Plugin Check and
	// `wp eval` fire admin_init, and the requirements check must not end them.
	try {
		const activated = attempt(() => cli(['plugin', 'activate', SLUG]));
		expect(activated.out, 'activating it from WP-CLI is not ended').not.toContain('requires WordPress Multisite');
		expect(activated.ok, `wp plugin activate exits with 0:\n${activated.out}`).toBe(true);

		const after = attempt(() =>
			cli([
				'eval',
				`do_action( 'admin_init' );
				require_once ABSPATH . 'wp-admin/includes/plugin.php';
				echo 'finished:' . ( is_plugin_active( '${SLUG}/${SLUG}.php' ) ? 'active' : 'inactive' );`,
			])
		);
		expect(after.out, 'the command is not ended by the requirements check').not.toContain('requires WordPress Multisite');
		expect(after.ok, `wp eval exits with 0:\n${after.out}`).toBe(true);
		expect(after.out).toContain('finished:active');

		const status = attempt(() => cli(['plugin', 'status', SLUG]));
		expect(status.ok, `wp plugin status exits with 0:\n${status.out}`).toBe(true);
		expect(status.out).toMatch(/Status:\s*Active/);
	} finally {
		// Inactive again whatever happened above, for the next test.
		outputOf(() => cli(['plugin', 'deactivate', SLUG]));
	}
});
