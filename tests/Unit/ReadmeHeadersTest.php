<?php
/**
 * Unit test for `readme.txt`'s header block: the `Tested up to:` header
 * names the current WordPress, so Plugin Check reports no
 * `outdated_tested_upto_header`.
 *
 * @package WPMUS\Tests\Unit
 */

declare(strict_types=1);

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;

final class ReadmeHeadersTest extends TestCase {

	/**
	 * The `Name: value` lines of the header block: from the title to the
	 * first blank line after it.
	 *
	 * @return array<string, string>
	 */
	private function readme_headers(): array {
		$contents = file_get_contents( dirname( __DIR__, 2 ) . '/readme.txt' );
		$this->assertIsString( $contents );

		$headers = array();
		$started = false;
		foreach ( preg_split( '/\R/', $contents ) as $line ) {
			if ( ! $started ) {
				$started = str_starts_with( $line, '===' );
				continue;
			}
			if ( '' === trim( $line ) ) {
				break;
			}
			if ( preg_match( '/^([^:]+):\s*(.*)$/', $line, $matches ) ) {
				$headers[ trim( $matches[1] ) ] = trim( $matches[2] );
			}
		}

		return $headers;
	}

	public function test_tested_up_to_is_the_current_wordpress(): void {
		$headers = $this->readme_headers();

		$this->assertArrayHasKey( 'Tested up to', $headers );
		$this->assertSame( '7.2', $headers['Tested up to'] );
	}

	/**
	 * Plugin Check's `outdated_tested_upto_header` compares the header's
	 * major.minor with the current WordPress's (7.2) and fails when it is
	 * lower; the same comparison here.
	 */
	public function test_tested_up_to_is_not_outdated_for_plugin_check(): void {
		$current_wordpress = '7.2';
		$tested_up_to      = $this->readme_headers()['Tested up to'] ?? '';

		$this->assertMatchesRegularExpression( '/^\d+\.\d+$/', $tested_up_to );
		$this->assertFalse(
			version_compare( $tested_up_to, $current_wordpress, '<' ),
			"Tested up to: {$tested_up_to} < {$current_wordpress}"
		);
	}
}
