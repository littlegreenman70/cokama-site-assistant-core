<?php
/**
 * Unit tests for Diff and TargetHasher helpers.
 *
 * @package Cokama\SiteAssistant\Core\Tests\Unit
 */

namespace Cokama\SiteAssistant\Core\Tests\Unit;

use Brain\Monkey\Functions;
use Cokama\SiteAssistant\Core\Config;
use Cokama\SiteAssistant\Core\Proposals\Diff;
use Cokama\SiteAssistant\Core\Proposals\TargetHasher;

final class ProposalHelpersTest extends UnitTestCase {

	/** @return array<string,string> */
	private function types( array $segments ) {
		$out = array();
		foreach ( $segments as $segment ) {
			$out[] = $segment['type'] . ':' . $segment['text'];
		}
		return $out;
	}

	public function test_diff_returns_empty_for_identical_empty_text() {
		$this->assertSame( array(), Diff::words( '', '' ) );
	}

	public function test_diff_keeps_identical_text_as_same() {
		$segments = Diff::words( 'Hello world', 'Hello world' );
		$this->assertSame( array( 'same:Hello world' ), $this->types( $segments ) );
	}

	public function test_diff_marks_changed_words_as_removed_and_added() {
		$segments = Diff::words( 'The quick brown fox', 'The quick red fox' );
		$this->assertSame(
			array(
				'same:The quick',
				'removed:brown',
				'added:red',
				'same:fox',
			),
			$this->types( $segments )
		);
	}

	public function test_diff_handles_pure_addition_and_pure_removal() {
		$added = $this->types( Diff::words( 'one', 'one two three' ) );
		$this->assertContains( 'added:two three', $added );
		$removed = $this->types( Diff::words( 'one two three', 'one' ) );
		$this->assertContains( 'removed:two three', $removed );
	}

	public function test_diff_output_is_plain_text() {
		$segments = Diff::words( '<script>alert(1)</script>', '<b>safe</b>' );
		foreach ( $segments as $segment ) {
			$this->assertArrayHasKey( 'type', $segment );
			$this->assertArrayHasKey( 'text', $segment );
			$this->assertContains( $segment['type'], array( 'same', 'removed', 'added' ) );
		}
	}

	public function test_hash_is_md5_of_json_encoding() {
		Functions\when( 'wp_json_encode' )->alias(
			static function ( $data ) {
				return json_encode( $data );
			}
		);
		$this->assertSame( md5( '{"a":1}' ), TargetHasher::hash( array( 'a' => 1 ) ) );
		$this->assertNotSame( TargetHasher::hash( array( 'a' => 1 ) ), TargetHasher::hash( array( 'a' => 2 ) ) );
	}

	public function test_post_hash_changes_when_title_content_excerpt_or_status_changes() {
		Functions\when( 'wp_json_encode' )->alias(
			static function ( $data ) {
				return json_encode( $data );
			}
		);
		$post = (object) array(
			'ID'           => 7,
			'post_title'   => 'Title',
			'post_content' => 'Content',
			'post_excerpt' => '',
			'post_status'  => 'publish',
		);
		Functions\when( 'get_post' )->alias(
			static function ( $id ) use ( &$post ) {
				return 7 === (int) $id ? $post : null;
			}
		);
		$base = TargetHasher::post_hash( 7 );
		$this->assertSame( $base, TargetHasher::post_hash( 7 ) );

		$post->post_title = 'New title';
		$this->assertNotSame( $base, TargetHasher::post_hash( 7 ) );

		$post->post_title   = 'Title';
		$post->post_content = 'Changed';
		$this->assertNotSame( $base, TargetHasher::post_hash( 7 ) );

		$post->post_content = 'Content';
		$post->post_excerpt = 'Summary';
		$this->assertNotSame( $base, TargetHasher::post_hash( 7 ) );

		$post->post_excerpt = '';
		$post->post_status  = 'draft';
		$this->assertNotSame( $base, TargetHasher::post_hash( 7 ) );
		$this->assertSame( '', TargetHasher::post_hash( 999 ) );
	}

	public function test_for_proposal_uses_matching_hash_per_ability() {
		$config = new Config( array( 'prefix' => 'cokama_sap' ) );
		Functions\when( 'wp_json_encode' )->alias(
			static function ( $data ) {
				return json_encode( $data );
			}
		);
		Functions\when( 'get_post' )->justReturn(
			(object) array(
				'ID'           => 3,
				'post_title'   => 'T',
				'post_content' => 'C',
				'post_excerpt' => 'E',
				'post_status'  => 'publish',
			)
		);
		Functions\when( 'metadata_exists' )->justReturn( true );
		Functions\when( 'get_post_meta' )->justReturn( 'alt text' );
		Functions\when( 'get_attached_file' )->justReturn( '' );

		$content = TargetHasher::for_proposal( $config, 'propose-content-update', 3 );
		$this->assertSame( TargetHasher::post_hash( 3 ), $content );
		$this->assertSame( TargetHasher::attachment_alt_hash( 3 ), TargetHasher::for_proposal( $config, 'propose-alt-text', 3 ) );
		$this->assertSame( '', TargetHasher::for_proposal( $config, 'not-an-ability', 3 ) );
	}
}
