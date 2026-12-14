<?php
/**
 * The release job reads the first `= X.Y.Z =` heading of readme.txt as the
 * newest entry, and in this readme that heading is in `== Upgrade Notice ==`,
 * before `== Changelog ==`. 3.0.0 has a notice of its own there (#115).
 *
 * @package WPMUS\Tests\Unit
 */

declare(strict_types=1);

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;

final class ReadmeUpgradeNoticeTest extends TestCase {

	private const VERSION_HEADING = '/^= \d+\.\d+(\.\d+)? =$/m';

	private function readme(): string {
		$path = dirname( __DIR__, 2 ) . '/readme.txt';
		$this->assertFileExists( $path );
		return str_replace( "\r\n", "\n", (string) file_get_contents( $path ) );
	}

	/**
	 * The text of a `== Section ==`, up to the next section or the end.
	 */
	private function section( string $readme, string $name ): string {
		$start = strpos( $readme, "\n== {$name} ==\n" );
		$this->assertNotFalse( $start, "readme.txt has a == {$name} == section." );
		$body = substr( $readme, $start + strlen( "\n== {$name} ==\n" ) );
		$end  = strpos( $body, "\n== " );
		return false === $end ? $body : substr( $body, 0, $end );
	}

	public function test_first_version_heading_is_the_3_0_0_upgrade_notice(): void {
		$readme = $this->readme();

		$this->assertSame( 1, preg_match( self::VERSION_HEADING, $readme, $match, PREG_OFFSET_CAPTURE ) );
		$this->assertSame( '= 3.0.0 =', $match[0][0] );

		$offset  = $match[0][1];
		$notice  = strpos( $readme, "\n== Upgrade Notice ==\n" );
		$changes = strpos( $readme, "\n== Changelog ==\n" );
		$this->assertNotFalse( $notice );
		$this->assertNotFalse( $changes );
		$this->assertGreaterThan( $notice, $offset );
		$this->assertLessThan( $changes, $offset );

		$notices = $this->section( $readme, 'Upgrade Notice' );
		$this->assertSame( 1, preg_match( '/^= 3\.0\.0 =\n(.+?)(?=\n= |\s*$)/s', ltrim( $notices ), $entry ) );
		$this->assertStringContainsString( 'PHP 8.3', $entry[1] );
	}
}
