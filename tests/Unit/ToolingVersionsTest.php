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
