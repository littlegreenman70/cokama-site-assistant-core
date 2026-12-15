<?php
/**
 * Shared unit test helpers (Brain Monkey stubs for WordPress functions).
 *
 * @package Cokama\SiteAssistant\Core\Tests\Unit
 */

namespace Cokama\SiteAssistant\Core\Tests\Unit;

use Brain\Monkey;
use Brain\Monkey\Functions;
use Cokama\SiteAssistant\Core\Config;
use PHPUnit\Framework\TestCase;

abstract class UnitTestCase extends TestCase {

	/** @var array<string,mixed> */
	protected $options = array();

	/** @var array<int,array<string,mixed>> */
	protected $user_meta = array();

	protected function setUp(): void {
		parent::setUp();
		Monkey\setUp();
		$this->options   = array();
		$this->user_meta = array();
		$test            = $this;
		Functions\when( '__' )->returnArg( 1 );
		Functions\when( '_x' )->returnArg( 1 );
		Functions\when( 'translate' )->returnArg( 1 );
		Functions\when( '_n' )->alias(
			static function ( $single, $plural, $number ) {
				return 1 === (int) $number ? $single : $plural;
			}
		);
		Functions\when( 'esc_html' )->returnArg( 1 );
		Functions\when( 'esc_attr' )->returnArg( 1 );
		Functions\when( 'esc_html__' )->returnArg( 1 );
		Functions\when( 'wp_strip_all_tags' )->alias(
			static function ( $text ) {
				$text = preg_replace( '#<(script|style)[^>]*>.*?</\1>#is', '', (string) $text );
				return trim( strip_tags( (string) $text ) );
			}
		);
		Functions\when( 'wp_json_encode' )->alias(
			static function ( $data, $flags = 0 ) {
				return json_encode( $data, $flags );
			}
		);
		Functions\when( 'absint' )->alias(
			static function ( $value ) {
				return abs( (int) $value );
			}
		);
		Functions\when( 'sanitize_key' )->alias(
			static function ( $key ) {
				return strtolower( preg_replace( '/[^a-zA-Z0-9_\-]/', '', (string) $key ) );
			}
		);
		Functions\when( 'get_option' )->alias(
			static function ( $name, $default = false ) use ( $test ) {
				return array_key_exists( $name, $test->options ) ? $test->options[ $name ] : $default;
			}
		);
		Functions\when( 'update_option' )->alias(
			static function ( $name, $value ) use ( $test ) {
				$test->options[ $name ] = $value;
				return true;
			}
		);
		Functions\when( 'get_user_meta' )->alias(
			static function ( $user_id, $key = '', $single = false ) use ( $test ) {
				return isset( $test->user_meta[ $user_id ][ $key ] ) ? $test->user_meta[ $user_id ][ $key ] : '';
			}
		);
		Functions\when( 'update_user_meta' )->alias(
			static function ( $user_id, $key, $value ) use ( $test ) {
				$test->user_meta[ $user_id ][ $key ] = $value;
				return true;
			}
		);
		Functions\when( 'delete_user_meta' )->alias(
			static function ( $user_id, $key ) use ( $test ) {
				unset( $test->user_meta[ $user_id ][ $key ] );
				return true;
			}
		);
		Functions\when( 'set_transient' )->justReturn( true );
		Functions\when( 'get_transient' )->justReturn( false );
		Functions\when( 'delete_transient' )->justReturn( true );
		Functions\when( 'get_site_transient' )->justReturn( false );
		Functions\when( 'set_site_transient' )->justReturn( true );
	}

	protected function tearDown(): void {
		Monkey\tearDown();
		parent::tearDown();
	}

	protected function config( $args = array() ) {
		return new Config(
			array_merge(
				array(
					'prefix'             => 'cokama_sai',
					'text_domain'        => 'cokama-site-assistant',
					'version'            => '1.2.21',
					'capability'         => 'manage_options',
					'disclaimer_version' => '1.0',
				),
				$args
			)
		);
	}
}
