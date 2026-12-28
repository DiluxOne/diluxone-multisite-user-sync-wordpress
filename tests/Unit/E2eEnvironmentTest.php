<?php
/**
 * The end-to-end environment starts and runs WP-Cron as CI needs it (#129).
 *
 * The folder .wp-env.json maps as mu-plugins holds a committed, inert
 * dx-offline.php: CI's offline step bind-mounts its own must-use plugin over
 * that path, and without the file Docker created it in the shared folder
 * while wp-env's containers started together, a race that failed
 * `wp-env start` and then `wp-env stop`. And the suite's WP-CLI never spawns
 * WP-Cron: a spawn from the cli container cannot reach the site and left
 * WP-Cron's lock behind, so no visit could spawn it for a minute.
 *
 * @package WPMUS\Tests\Unit
 */

declare(strict_types=1);

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;

final class E2eEnvironmentTest extends TestCase {

	private function path( string $relative ): string {
		return dirname( __DIR__, 2 ) . '/' . $relative;
	}

	private function read( string $relative ): string {
		$path = $this->path( $relative );
		$this->assertFileExists( $path );
		return (string) file_get_contents( $path );
	}

	public function test_the_offline_mount_point_is_committed_in_the_mapped_mu_plugins_folder(): void {
		$config = json_decode( $this->read( '.wp-env.json' ), true );
		$this->assertIsArray( $config );
		$folder = $config['mappings']['wp-content/mu-plugins'] ?? null;
		$this->assertSame( './tests/e2e/mu-plugin', $folder, 'mu-plugins is mapped as a folder.' );

		$this->assertFileExists(
			$this->path( 'tests/e2e/mu-plugin/dx-offline.php' ),
			'The offline step\'s mount point exists, so Docker never creates it while the containers start.'
		);
	}

	public function test_the_offline_mount_point_does_nothing(): void {
		$code = $this->read( 'tests/e2e/mu-plugin/dx-offline.php' );

		$this->assertStringContainsString( "defined( 'ABSPATH' ) || exit;", $code );
		foreach ( array( 'add_action', 'add_filter', 'function ', 'define(', 'require', 'include' ) as $call ) {
			$this->assertStringNotContainsString( $call, $code, 'The mount point is inert: no ' . $call . '.' );
		}
	}

	public function test_the_suites_wp_cli_never_spawns_wp_cron(): void {
		$cli = $this->read( 'tests/e2e/support/cli.ts' );

		$this->assertMatchesRegularExpression(
			"/const NO_SPAWN = \"--exec=defined\\( 'DISABLE_WP_CRON' \\) \\|\\| define\\( 'DISABLE_WP_CRON', true \\);\";/",
			$cli,
			'WP-CLI defines DISABLE_WP_CRON for its own process before WordPress loads.'
		);
		$this->assertMatchesRegularExpression(
			"/const command = \\['wp', NO_SPAWN, \\.\\.\\.args/",
			$cli,
			'Every WP-CLI command of the suite carries it.'
		);
	}
}
