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
}
