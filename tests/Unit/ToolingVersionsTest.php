<?php
/**
 * The development tooling runs on PHPUnit 12 and Psalm 7 (#111): the
 * Composer constraints, the PHPUnit configurations in PHPUnit 12's format,
 * Psalm's suppression of the hook stubs' false positive, the coverage
 * sources, Dependabot's ignore of PHPUnit 13 and the docs that name them.
 *
 * @package WPMUS\Tests\Unit
 */

declare(strict_types=1);

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;

final class ToolingVersionsTest extends TestCase {

	private function path( string $relative ): string {
		return dirname( __DIR__, 2 ) . '/' . $relative;
	}

	private function read( string $relative ): string {
		$path = $this->path( $relative );
		$this->assertFileExists( $path );
		return (string) file_get_contents( $path );
	}

	private function xml( string $relative ): \DOMDocument {
		$doc = new \DOMDocument();
		$this->assertTrue( $doc->loadXML( $this->read( $relative ) ), $relative . ' is well-formed XML.' );
		return $doc;
	}

	public function test_psalm_suppresses_hook_invalid_args_as_a_plugin_issue(): void {
		$doc      = $this->xml( 'psalm.xml' );
		$handlers = $doc->getElementsByTagName( 'issueHandlers' )->item( 0 );
		$this->assertNotNull( $handlers, 'psalm.xml has issueHandlers.' );

		$found = null;
		foreach ( $handlers->childNodes as $node ) {
			if ( $node instanceof \DOMElement && 'PluginIssue' === $node->tagName && 'HookInvalidArgs' === $node->getAttribute( 'name' ) ) {
				$found = $node;
			}
		}
		$this->assertNotNull( $found, 'HookInvalidArgs is handled through PluginIssue.' );
		$this->assertSame( 'suppress', $found->getAttribute( 'errorLevel' ) );

		// The comment that explains it sits right before it.
		$comment = $found->previousSibling;
		while ( $comment instanceof \DOMText && '' === trim( $comment->data ) ) {
			$comment = $comment->previousSibling;
		}
		$this->assertInstanceOf( \DOMComment::class, $comment, 'An XML comment sits beside the suppression.' );
		$this->assertStringContainsString( 'https://github.com/humanmade/psalm-plugin-wordpress', $comment->data );
		$this->assertStringContainsString( 'false positive', $comment->data );
	}

	/**
	 * @return array<string, mixed>
	 */
	private function composer(): array {
		$composer = json_decode( $this->read( 'composer.json' ), true );
		$this->assertIsArray( $composer );
		return $composer;
	}

	public function test_composer_requires_psalm_7(): void {
		$constraint = (string) ( $this->composer()['require-dev']['vimeo/psalm'] ?? '' );
		$this->assertMatchesRegularExpression( '/^\^7\.\d+(\.\d+)?$/', $constraint );
	}

	public function test_composer_requires_phpunit_12(): void {
		$constraint = (string) ( $this->composer()['require-dev']['phpunit/phpunit'] ?? '' );
		$this->assertMatchesRegularExpression( '/^\^12\.\d+(\.\d+)?$/', $constraint );
	}

	public function test_phpunit_12_is_the_one_running(): void {
		$this->assertStringStartsWith( '12.', \PHPUnit\Runner\Version::id() );
	}

	public function test_every_phpunit_config_validates_against_the_installed_schema(): void {
		$xsd = $this->path( 'vendor/phpunit/phpunit/phpunit.xsd' );
		$this->assertFileExists( $xsd );
		foreach ( array( 'phpunit.xml.dist', 'phpunit-integration.xml', 'phpunit-load.xml' ) as $config ) {
			$doc      = $this->xml( $config );
			$previous = libxml_use_internal_errors( true );
			libxml_clear_errors();
			$valid  = $doc->schemaValidate( $xsd );
			$errors = array_map( static fn ( \LibXMLError $e ): string => trim( $e->message ), libxml_get_errors() );
			libxml_clear_errors();
			libxml_use_internal_errors( $previous );
			$this->assertTrue( $valid, $config . ' validates against PHPUnit\'s schema: ' . implode( '; ', $errors ) );
			$this->assertSame(
				'vendor/phpunit/phpunit/phpunit.xsd',
				$doc->documentElement->getAttributeNS( 'http://www.w3.org/2001/XMLSchema-instance', 'noNamespaceSchemaLocation' ),
				$config . ' points at the installed schema.'
			);
		}
	}

	public function test_phpunit_configs_keep_their_strictness(): void {
		$expected = array(
			'phpunit.xml.dist'        => array(
				'failOnWarning'                 => 'true',
				'failOnRisky'                   => 'true',
				'beStrictAboutOutputDuringTests' => 'true',
				'executionOrder'                => 'random',
			),
			'phpunit-integration.xml' => array(
				'failOnRisky'                   => 'true',
				'beStrictAboutOutputDuringTests' => 'false',
				'executionOrder'                => 'default',
			),
			'phpunit-load.xml'        => array(
				'failOnRisky'                   => 'true',
				'beStrictAboutOutputDuringTests' => 'false',
				'cacheResult'                   => 'false',
			),
		);
		foreach ( $expected as $config => $attributes ) {
			$root = $this->xml( $config )->documentElement;
			foreach ( $attributes as $name => $value ) {
				$this->assertSame( $value, $root->getAttribute( $name ), $config . ' keeps ' . $name . '.' );
			}
		}
	}

	public function test_unit_and_integration_configs_cover_the_plugins_code(): void {
		foreach ( array( 'phpunit.xml.dist', 'phpunit-integration.xml' ) as $config ) {
			$xpath = new \DOMXPath( $this->xml( $config ) );
			$this->assertSame( 0, $xpath->query( '/phpunit/coverage' )->length, $config . ' has no PHPUnit 9 <coverage>.' );
			$files = array();
			foreach ( $xpath->query( '/phpunit/source/include/file' ) as $node ) {
				$files[] = trim( $node->textContent );
			}
			$dirs = array();
			foreach ( $xpath->query( '/phpunit/source/include/directory' ) as $node ) {
				$dirs[] = trim( $node->textContent );
			}
			sort( $files );
			$this->assertSame( array( 'legacy-deprecated.php', 'uninstall.php', 'wpm-user-sync.php' ), $files, $config . ' covers the three root files.' );
			$this->assertSame( array( 'src' ), $dirs, $config . ' covers src.' );
		}
	}

	public function test_makefile_keeps_the_coverage_floors_and_phpunit_12_flags(): void {
		$makefile = $this->read( 'Makefile' );
		$this->assertMatchesRegularExpression( '/^COVERAGE_MIN\s*\?= 100\s*$/m', $makefile );
		$this->assertMatchesRegularExpression( '/^COVERAGE_LAYER_MIN\s*\?= 90\s*$/m', $makefile );
		$this->assertStringNotContainsString( '--cache-result-file', $makefile );
	}

	public function test_no_doc_or_config_names_phpunit_9_or_psalm_6(): void {
		$files = array(
			'docs/testing-and-quality.md',
			'AGENTS.md',
			'CONTRIBUTING.md',
			'docs/development.md',
			'phpunit.xml.dist',
			'phpunit-integration.xml',
			'phpunit-load.xml',
		);
		foreach ( $files as $file ) {
			$text = $this->read( $file );
			$this->assertDoesNotMatchRegularExpression( '/PHPUnit 9\b/', $text, $file . ' names PHPUnit 9.' );
			$this->assertDoesNotMatchRegularExpression( '/\b9\.6\b/', $text, $file . ' names 9.6.' );
			$this->assertDoesNotMatchRegularExpression( '/Psalm 6\b/', $text, $file . ' names Psalm 6.' );
		}
		$doc = $this->read( 'docs/testing-and-quality.md' );
		$this->assertStringContainsString( 'PHPUnit 12', $doc );
		$this->assertStringContainsString( 'Psalm 7', $doc );
	}

	public function test_dependabot_ignores_phpunit_13(): void {
		$yaml = $this->read( '.github/dependabot.yml' );
		$pos  = strpos( $yaml, 'package-ecosystem: "composer"' );
		$this->assertNotFalse( $pos, 'dependabot.yml has a composer entry.' );
		$entry = substr( $yaml, $pos );
		$next  = strpos( $entry, 'package-ecosystem:', 1 );
		if ( false !== $next ) {
			$entry = substr( $entry, 0, $next );
		}
		$this->assertMatchesRegularExpression(
			'/^\s+ignore:\s*\n\s+- dependency-name: "phpunit\/phpunit"\s*\n\s+versions: \[">=13"\]/m',
			$entry
		);
	}

	public function test_psalm_suppresses_no_taint_issue(): void {
		$doc      = $this->xml( 'psalm.xml' );
		$handlers = $doc->getElementsByTagName( 'issueHandlers' )->item( 0 );
		$this->assertNotNull( $handlers );
		$names = array();
		foreach ( $handlers->childNodes as $node ) {
			if ( $node instanceof \DOMElement ) {
				$names[] = $node->tagName;
				$names[] = $node->getAttribute( 'name' );
			}
		}
		$this->assertNotEmpty( $names );
		foreach ( $names as $name ) {
			$this->assertStringStartsNotWith( 'Tainted', $name );
		}
	}
}
