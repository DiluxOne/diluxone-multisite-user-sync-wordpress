<?php
/**
 * The plugin's PHP minimum is 8.3 wherever it is stated: the analysis
 * configs, the Makefile's minimum-PHP unit lane, the plugin headers,
 * Composer's platform and the changelog fragment that announces it
 * (DiluxOne/.github#1108).
 *
 * @package WPMUS\Tests\Unit
 */

declare(strict_types=1);

namespace Tests\Unit;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class PhpMinimumTest extends TestCase {

	private function read( string $relative ): string {
		$path = dirname( __DIR__, 2 ) . '/' . $relative;
		$this->assertFileExists( $path );
		return (string) file_get_contents( $path );
	}

	public function test_phpstan_analyses_for_php_8_3(): void {
		$neon = $this->read( 'phpstan.neon' );
		$this->assertMatchesRegularExpression( '/^\s*phpVersion:\s*80300\s*$/m', $neon );
		$this->assertDoesNotMatchRegularExpression( '/phpVersion:\s*80[0-2]\d\d\b/', $neon );
	}

	public function test_phpcompatibility_tests_from_php_8_3(): void {
		$xml = $this->read( 'phpcs.xml.dist' );
		$this->assertStringContainsString( '<config name="testVersion" value="8.3-"/>', $xml );
		$this->assertDoesNotMatchRegularExpression( '/name="testVersion" value="(7\.\d|8\.[0-2])-/', $xml );
	}

	public function test_makefile_minimum_php_lane_is_8_3(): void {
		$makefile = $this->read( 'Makefile' );
		$this->assertMatchesRegularExpression( '/^MIN_PHP\s*\?=\s*8\.3\s*$/m', $makefile );
		$this->assertMatchesRegularExpression( '/^MIN_PHP_PATCH\s*\?=\s*8\.3\.\d+\s*$/m', $makefile );
		$this->assertDoesNotMatchRegularExpression( '/^MIN_PHP(_PATCH)?\s*\?=\s*(7\.|8\.[0-2])/m', $makefile );
	}

	public function test_readme_requires_php_8_3(): void {
		$this->assertMatchesRegularExpression( '/^Requires PHP:\s*8\.3\s*$/m', $this->read( 'readme.txt' ) );
	}

	public function test_main_plugin_file_requires_php_8_3(): void {
		$this->assertMatchesRegularExpression( '/^\s*\*\s*Requires PHP:\s*8\.3\s*$/m', $this->read( 'wpm-user-sync.php' ) );
	}

	/**
	 * The fragment is a one-off release artifact: the release pull request
	 * writes it into readme.txt and removes it (docs/release.md), so once it
	 * is gone there is nothing left to check here.
	 */
	public function test_changelog_fragment_announces_the_breaking_change(): void {
		if ( ! is_file( dirname( __DIR__, 2 ) . '/changelog.d/106.md' ) ) {
			$this->markTestSkipped( 'changelog.d/106.md has been released into readme.txt.' );
		}
		$lines = array_values(
			array_filter(
				explode( "\n", $this->read( 'changelog.d/106.md' ) ),
				static fn ( string $line ): bool => '' !== trim( $line )
			)
		);
		$this->assertCount( 1, $lines, 'changelog.d/106.md is one bullet.' );
		$this->assertStringStartsWith( '* Breaking changes:', $lines[0] );
		$this->assertStringContainsString( 'PHP 8.3', $lines[0] );
	}

	public function test_smoke_test_checks_the_php_8_3_floor(): void {
		$this->assertStringContainsString( 'PHP_VERSION_ID >= 80300', $this->read( 'tests/Unit/SmokeTest.php' ) );
	}

	/**
	 * @return array<string, array{0: string}>
	 */
	public static function current_docs(): array {
		return array(
			'AGENTS.md'                    => array( 'AGENTS.md' ),
			'CONTRIBUTING.md'              => array( 'CONTRIBUTING.md' ),
			'docs/architecture.md'         => array( 'docs/architecture.md' ),
			'docs/development.md'          => array( 'docs/development.md' ),
			'docs/testing-and-quality.md'  => array( 'docs/testing-and-quality.md' ),
		);
	}

	#[DataProvider( 'current_docs' )]
	public function test_doc_names_php_8_3_as_the_minimum( string $doc ): void {
		$text = $this->read( $doc );
		$this->assertStringContainsString( '8.3', $text );
		$this->assertDoesNotMatchRegularExpression( '/PHP 8\.[0-2]\b|on PHP 8\.[0-2] to|`testVersion` 8\.[0-2]-|`phpVersion` 8\.[0-2]\b/', $text );
	}

	public function test_composer_resolves_for_php_8_3(): void {
		$composer = json_decode( $this->read( 'composer.json' ), true );
		$this->assertIsArray( $composer );
		$this->assertSame( '>=8.3', $composer['require']['php'] ?? null );
		$this->assertMatchesRegularExpression( '/^8\.3\.\d+$/', (string) ( $composer['config']['platform']['php'] ?? '' ) );
	}
}
