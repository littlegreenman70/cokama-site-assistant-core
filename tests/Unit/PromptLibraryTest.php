<?php
/**
 * Unit tests for the prompt library, input validation, ability subsets,
 * check engines and the batch runner.
 *
 * @package Cokama\SiteAssistant\Core\Tests\Unit
 */

namespace Cokama\SiteAssistant\Core\Tests\Unit;

use Brain\Monkey\Functions;
use Cokama\SiteAssistant\Core\Abilities\AllowList;
use Cokama\SiteAssistant\Core\Abilities\Dispatcher;
use Cokama\SiteAssistant\Core\Checks\Accessibility\AccessibilityRunner;
use Cokama\SiteAssistant\Core\Checks\Health\HealthRunner;
use Cokama\SiteAssistant\Core\Checks\Links\LinkRunner;
use Cokama\SiteAssistant\Core\Prompts\BatchRunner;
use Cokama\SiteAssistant\Core\Prompts\Library;

final class PromptLibraryTest extends UnitTestCase {

	public function test_library_has_prompts_4_to_18_with_title_text_and_abilities() {
		$config = $this->config();
		$all    = Library::all( $config );
		$this->assertCount( 14, $all );
		$this->assertArrayHasKey( 'woocommerce-product-text', Library::definitions( $config ) );
		$this->assertArrayNotHasKey( 'woocommerce-product-text', $all );
		$this->assertArrayHasKey( 'seo-check', $all );
		$this->assertArrayHasKey( 'whole-site-seo-fix', $all );
		$this->assertArrayHasKey( 'duplicate-page', $all );
		$this->assertArrayHasKey( 'resize-image', $all );
		$this->assertArrayHasKey( 'large-images', $all );
		$this->assertArrayHasKey( 'missing-alt-text', $all );
		$this->assertArrayHasKey( 'improve-page', $all );
		$this->assertArrayHasKey( 'write-draft-post', $all );
		$this->assertArrayHasKey( 'health-check', $all );
		$this->assertArrayHasKey( 'broken-links', $all );
		$this->assertArrayHasKey( 'weekly-care-report', $all );
		$this->assertArrayHasKey( 'internal-links', $all );
		$this->assertArrayHasKey( 'content-audit', $all );
		$this->assertArrayHasKey( 'accessibility-check', $all );
		foreach ( $all as $id => $def ) {
			$this->assertNotEmpty( (string) $def['title'], $id );
			$this->assertNotEmpty( (string) $def['description'], $id );
			$this->assertNotEmpty( (string) $def['prompt'], $id );
			$this->assertNotEmpty( (array) $def['abilities'], $id );
			foreach ( (array) $def['abilities'] as $short ) {
				$this->assertTrue( AllowList::is_allowed( (string) $short ), $id . ': ' . $short );
			}
			$this->assertSame( array_values( $def['abilities'] ), Library::abilities_for( $config, $id ) );
		}
	}

	public function test_feature_flag_security_only_hides_library_prompts() {
		$free = $this->config( array( 'features' => array( 'security' ) ) );
		$this->assertSame( array(), Library::all( $free ) );
		$this->assertNull( Library::get( $free, 'seo-check' ) );
	}

	public function test_batch_prompts_are_marked_and_limited_to_twenty() {
		$config = $this->config();
		$this->assertSame( 'content', Library::get( $config, 'whole-site-seo-fix' )['batch']['type'] );
		$this->assertSame( 20, Library::get( $config, 'whole-site-seo-fix' )['batch']['size'] );
		$this->assertSame( 'media', Library::get( $config, 'large-images' )['batch']['type'] );
		$this->assertSame( 20, Library::get( $config, 'large-images' )['batch']['size'] );
		$runner = new BatchRunner( $config );
		$this->assertTrue( $runner->is_batched( 'whole-site-seo-fix' ) );
		$this->assertTrue( $runner->is_batched( 'large-images' ) );
		$this->assertFalse( $runner->is_batched( 'seo-check' ) );
	}

	public function test_batch_runner_splits_items_into_batches_and_collects_proposals() {
		\WP_Query::$next_posts = range( 1, 45 );
		$seen = array();
		$runner = new BatchRunner(
			$this->config(),
			array(
				'executor' => static function ( $prompt_id, $inputs, $user_id, $extra ) use ( &$seen ) {
					$seen[] = array(
						'prompt'  => $prompt_id,
						'inputs'  => $inputs,
						'user_id' => $user_id,
						'extra'   => $extra,
					);
					return array(
						'report_id'  => count( $seen ),
						'proposals'  => array( array( 'id' => count( $seen ) ) ),
					);
				},
			)
		);
		Functions\when( 'wp_json_encode' )->alias( static function ( $d, $f = 0 ) { return json_encode( $d, $f ); } );
		$result = $runner->run( 'whole-site-seo-fix', array(), 7 );
		$this->assertIsArray( $result );
		$this->assertSame( 3, $result['batches'] );
		$this->assertSame( 45, $result['total_items'] );
		$this->assertCount( 3, $result['report_ids'] );
		$this->assertCount( 3, $result['proposal_ids'] );
		$this->assertCount( 3, $seen );
		$this->assertCount( 20, $seen[0]['extra']['batch_ids'] );
		$this->assertCount( 20, $seen[1]['extra']['batch_ids'] );
		$this->assertCount( 5, $seen[2]['extra']['batch_ids'] );
		$this->assertSame( 1, $seen[0]['extra']['batch'] );
		$this->assertSame( 7, $seen[0]['user_id'] );
	}

	public function test_input_validation_returns_structured_values_and_rejects_bad_input() {
		Functions\when( 'sanitize_text_field' )->alias( static function ( $v ) { return trim( strip_tags( (string) $v ) ); } );
		Functions\when( 'get_post' )->alias(
			static function ( $id ) {
				if ( 12 === (int) $id ) {
					return (object) array( 'ID' => 12, 'post_type' => 'post' );
				}
				if ( 30 === (int) $id ) {
					return (object) array( 'ID' => 30, 'post_type' => 'attachment' );
				}
				return null;
			}
		);
		$config = $this->config();
		$this->assertSame( array( 'post_id' => 12 ), Library::validate_input( $config, 'improve-page', array( 'post_id' => '12' ) ) );
		$this->assertSame( array( 'attachment_id' => 30, 'width' => 800 ), Library::validate_input( $config, 'resize-image', array( 'attachment_id' => '30', 'width' => '800' ) ) );
		$draft = Library::validate_input( $config, 'write-draft-post', array( 'topic' => 'Spring tips', 'post_type' => 'post' ) );
		$this->assertSame( array( 'topic' => 'Spring tips', 'post_type' => 'post' ), $draft );
		$this->assertInstanceOf( 'WP_Error', Library::validate_input( $config, 'improve-page', array() ) );
		$this->assertInstanceOf( 'WP_Error', Library::validate_input( $config, 'improve-page', array( 'post_id' => '999' ) ) );
		$this->assertInstanceOf( 'WP_Error', Library::validate_input( $config, 'resize-image', array( 'attachment_id' => '12', 'width' => '800' ) ) );
		$this->assertInstanceOf( 'WP_Error', Library::validate_input( $config, 'resize-image', array( 'attachment_id' => '30', 'width' => '99999' ) ) );
		$this->assertInstanceOf( 'WP_Error', Library::validate_input( $config, 'write-draft-post', array( 'topic' => 'x', 'post_type' => 'product' ) ) );
	}

	public function test_dispatcher_enforces_prompt_ability_subset_and_logs_rejection() {
		global $wpdb;
		$inserted = array();
		$wpdb = new class( $inserted ) {
			public $insert_id = 1;
			public $prefix = 'wp_';
			public $rows;
			public function __construct( &$rows ) {
				$this->rows = &$rows;
			}
			public function insert( $table, $row, $format = null ) {
				$this->rows[] = $row;
				return 1;
			}
		};
		Functions\when( 'sanitize_textarea_field' )->returnArg( 1 );
		Functions\when( 'user_can' )->justReturn( true );
		$config     = $this->config();
		$dispatcher = new Dispatcher( $config );
		$context    = array( 'ability_subset' => array( 'read-content' ) );
		$result     = $dispatcher->dispatch( 'site-info', array(), 1, $context );
		$this->assertFalse( $result['ok'] );
		$this->assertSame( 'Not allowed.', $result['error'] );
		$last = end( $inserted );
		$this->assertSame( 'rejected', $last['status'] );
		$this->assertStringContainsString( 'site-info: outside_prompt', $last['detail'] );
		$content = $last['detail'];
		$this->assertStringContainsString( 'outside_prompt', $content );
	}

	public function test_accessibility_runner_reports_content_issues() {
		$runner = new AccessibilityRunner();
		$html   = '<h2>Title</h2><img src="a.jpg"><a href="/x">click here</a><table><tr><td>1</td></tr></table><iframe src="https://example.com"></iframe>';
		$issues = $runner->check_html( $html );
		$codes  = array_column( $issues, 'code' );
		$this->assertContains( 'missing_alt', $codes );
		$this->assertContains( 'vague_link_text', $codes );
		$this->assertContains( 'table_no_headers', $codes );
		$this->assertContains( 'iframe_no_title', $codes );
		$this->assertSame( array(), $runner->check_html( '<h1>Ok</h1><img src="a.jpg" alt="A cat" /><a href="/x">Contact us</a>' ) );
	}

	public function test_link_runner_extracts_links_and_skips_local_and_non_http() {
		$runner = new LinkRunner( $this->config() );
		Functions\when( 'wp_strip_all_tags' )->alias( static function ( $t ) { return strip_tags( (string) $t ); } );
		Functions\when( 'wp_parse_url' )->alias( static function ( $url, $component = -1 ) { return parse_url( $url, $component ); } );
		$links = $runner->extract( '<a href="https://example.com/a#top">One</a> <a href="/b">Two</a> <a href="mailto:x@y.com">Mail</a> <a href="#frag">Frag</a> <a href="javascript:void(0)">JS</a>', 'https://example.com/post/' );
		$this->assertCount( 2, $links );
		$this->assertSame( 'https://example.com/a', $links[0]['url'] );
		$this->assertSame( 'https://example.com/b', $links[1]['url'] );
	}

	public function test_health_runner_returns_counts_and_findings_shape() {
		Functions\when( 'get_site_transient' )->justReturn( false );
		Functions\when( 'get_option' )->alias(
			static function ( $name, $default = false ) {
				if ( 'cron' === $name ) {
					return array( time() - 7200 => array( 'hook' => array() ) );
				}
				if ( 'active_plugins' === $name ) {
					return array( 'a.php' );
				}
				return $default;
			}
		);
		Functions\when( 'wp_using_ext_object_cache' )->justReturn( true );
		Functions\when( 'get_plugins' )->justReturn( array( 'a.php' => array(), 'b.php' => array() ) );
		global $wpdb;
		$wpdb = new class() {
			public $options  = 'wp_options';
			public $dbname   = 'wp';
			public function prepare( $query, ...$args ) {
				return $query;
			}
			public function get_var( $query ) {
				return 0;
			}
		};
		$result = ( new HealthRunner() )->run();
		$this->assertSame( 'health-check', $result['prompt'] );
		$this->assertArrayHasKey( 'counts', $result );
		$this->assertArrayHasKey( 'findings', $result );
		$this->assertIsArray( $result['findings'] );
		$this->assertGreaterThanOrEqual( 0, count( $result['findings'] ) );
	}
}
