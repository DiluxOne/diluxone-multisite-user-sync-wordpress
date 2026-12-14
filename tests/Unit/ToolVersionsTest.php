<?php
/**
 * Every tool a check runs has its version in one file, tool-versions.env
 * (#103): the Makefile includes it, the shared workflows read it, and a bump
 * changes it there and nowhere else.
 *
 * @package WPMUS\Tests\Unit
 */

declare(strict_types=1);

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;

final class ToolVersionsTest extends TestCase {

	/** The images the Makefile runs or builds from, each read from tool-versions.env. */
	private const IMAGES = array( 'WP_CLI_IMAGE', 'COMPOSER_IMAGE', 'PHP_IMAGE', 'GETTEXT_BASE', 'LYCHEE_IMAGE' );

	private function read( string $relative ): string {
		$path = dirname( __DIR__, 2 ) . '/' . $relative;
		$this->assertFileExists( $path );
		return (string) file_get_contents( $path );
	}

	/**
	 * The file's values, refusing any line that is not a comment, a blank or
	 * `NAME=value`: make includes it and a workflow appends it to
	 * $GITHUB_ENV, so anything else could inject Make or shell.
	 *
	 * @return array<string, string>
	 */
	private function versions(): array {
		$values = array();
		foreach ( explode( "\n", $this->read( 'tool-versions.env' ) ) as $number => $line ) {
			if ( '' === trim( $line ) || str_starts_with( $line, '#' ) ) {
				continue;
			}
			$this->assertMatchesRegularExpression(
				'/^[A-Z_]+=[A-Za-z0-9._:\/@-]+$/',
				$line,
				'tool-versions.env line ' . ( $number + 1 ) . ' is NAME=value.'
			);
			[ $name, $value ] = explode( '=', $line, 2 );
			$this->assertArrayNotHasKey( $name, $values, $name . ' is set once.' );
			$values[ $name ] = $value;
		}
		return $values;
	}

	/**
	 * The Makefile without its comment lines.
	 */
	private function makefile_code(): string {
		$lines = array_filter(
			explode( "\n", $this->read( 'Makefile' ) ),
			static fn ( string $line ): bool => ! preg_match( '/^\s*#/', $line )
		);
		return implode( "\n", $lines );
	}

	public function test_the_makefile_takes_every_image_from_tool_versions_env(): void {
		$versions = $this->versions();
		$makefile = $this->read( 'Makefile' );

		$this->assertMatchesRegularExpression( '/^include tool-versions\.env$/m', $makefile );
		foreach ( self::IMAGES as $name ) {
			$this->assertArrayHasKey( $name, $versions, 'tool-versions.env sets ' . $name . '.' );
			$this->assertDoesNotMatchRegularExpression(
				'/^\s*' . $name . '\s*[:?+!]?=/m',
				$makefile,
				'The Makefile does not set ' . $name . ' itself.'
			);
			$this->assertStringContainsString( '$(' . $name . ')', $makefile, 'The Makefile runs ' . $name . '.' );
		}
	}

	public function test_no_image_is_an_unpinned_tag(): void {
		$versions = $this->versions();
		foreach ( self::IMAGES as $name ) {
			$image = $versions[ $name ] ?? '';
			$this->assertMatchesRegularExpression(
				'/^[a-z0-9][a-z0-9._\/-]*:[A-Za-z0-9._-]*\d[A-Za-z0-9._-]*$/',
				$image,
				$name . ' (' . $image . ') names a tag with a version, never a floating one such as wordpress:cli or latest.'
			);
		}
	}

	public function test_the_wp_cli_image_carries_wp_cli_version(): void {
		$versions = $this->versions();
		$this->assertArrayHasKey( 'WP_CLI_VERSION', $versions );
		$this->assertMatchesRegularExpression( '/^\d+\.\d+\.\d+$/', $versions['WP_CLI_VERSION'], 'WP_CLI_VERSION is an exact release.' );
		$this->assertMatchesRegularExpression(
			'/^wordpress:cli-' . preg_quote( $versions['WP_CLI_VERSION'], '/' ) . '(-php\d+\.\d+)?$/',
			$versions['WP_CLI_IMAGE'] ?? '',
			'WP_CLI_IMAGE is the image of WP_CLI_VERSION, the version the shared workflow installs.'
		);
	}

	public function test_the_makefile_writes_no_version_or_image_tag_of_its_own(): void {
		$versions = $this->versions();
		$code     = $this->makefile_code();

		// A pulled image written as name:tag, whatever its tag (a version, a
		// variable): the name and its tag come from tool-versions.env.
		$this->assertDoesNotMatchRegularExpression(
			'/(?<![\w.\/-])(php|composer|wordpress|alpine|mysql|node|lycheeverse\/lychee):/',
			$code,
			'The Makefile names an image of its own instead of one from tool-versions.env.'
		);
		$this->assertDoesNotMatchRegularExpression(
			'/(?<![\w.\/$(-])[a-z0-9-]+\/[a-z0-9._-]+:\d/',
			$code,
			'The Makefile pins a namespaced image of its own.'
		);
		foreach ( $versions as $name => $value ) {
			$this->assertStringNotContainsString( $value, $code, $name . '\'s value is written in the Makefile, not only in tool-versions.env.' );
		}
	}
}
