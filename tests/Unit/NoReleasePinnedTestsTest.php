<?php
/**
 * No unit test pins a released version of readme.txt: each release pull
 * request writes a new `= X.Y.Z =` entry in the Changelog and the Upgrade
 * Notice, and a test that reads a specific release's heading or entry would
 * fail on the next release (#117).
 *
 * @package WPMUS\Tests\Unit
 */

declare(strict_types=1);

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use SplFileInfo;

final class NoReleasePinnedTestsTest extends TestCase {

	/**
	 * A readme.txt version heading for a specific release, `= 3.0.0 =`.
	 */
	private const LITERAL_HEADING = '/= \d+\.\d+(\.\d+)? =/';

	/**
	 * The same version written as a regular expression, `3\.0\.0`.
	 */
	private const ESCAPED_VERSION = '/\d+\\\\\.\d+\\\\\.\d+/';

	/**
	 * Every PHP file of the unit suite but this one, by its path from tests/Unit.
	 *
	 * @return array<string, string>
	 */
	private function unit_tests(): array {
		$files = array();
		$items = new RecursiveIteratorIterator( new RecursiveDirectoryIterator( __DIR__, RecursiveDirectoryIterator::SKIP_DOTS ) );
		foreach ( $items as $item ) {
			if ( ! $item instanceof SplFileInfo || 'php' !== $item->getExtension() ) {
				continue;
			}
			if ( realpath( $item->getPathname() ) === realpath( __FILE__ ) ) {
				continue;
			}
			$relative           = substr( $item->getPathname(), strlen( __DIR__ ) + 1 );
			$files[ $relative ] = (string) file_get_contents( $item->getPathname() );
		}
		ksort( $files );
		return $files;
	}

	public function test_the_unit_suite_has_files_to_check(): void {
		$this->assertNotEmpty( $this->unit_tests() );
	}

	public function test_a_test_reading_the_next_release_3_0_1_would_be_caught(): void {
		$this->assertMatchesRegularExpression( self::LITERAL_HEADING, "\$changelog = \"= 3.0.1 =\\n\";" );
		$this->assertMatchesRegularExpression( self::ESCAPED_VERSION, "preg_match( '/^= 3\\.0\\.1 =/m', \$readme );" );
		$this->assertDoesNotMatchRegularExpression( self::ESCAPED_VERSION, "'/^= \\d+\\.\\d+(\\.\\d+)? =\$/m'" );
	}

	public function test_no_unit_test_pins_a_released_version_of_the_readme(): void {
		$pinned = array();
		foreach ( $this->unit_tests() as $relative => $source ) {
			if ( preg_match( self::LITERAL_HEADING, $source, $match ) || preg_match( self::ESCAPED_VERSION, $source, $match ) ) {
				$pinned[] = "{$relative}: {$match[0]}";
			}
		}

		$this->assertSame( array(), $pinned, 'Unit tests must not pin a released version of readme.txt.' );
	}
}
