<?php
/**
 * Updates report tests (transient data and wordpress.org API responses).
 *
 * @package Cokama\SiteAssistant\Core\Tests\Unit
 */

namespace Cokama\SiteAssistant\Core\Tests\Unit;

use Brain\Monkey\Functions;
use Cokama\SiteAssistant\Core\Checks\Updates\UpdatesScanner;

final class UpdatesScannerTest extends UnitTestCase {

	public function test_major_jump_detection() {
		$scanner = new UpdatesScanner( $this->config() );
		$this->assertTrue( $scanner->major_jump( '1.2.3', '2.0.0' ) );
		$this->assertFalse( $scanner->major_jump( '2.0.0', '2.1.0' ) );
		$this->assertFalse( $scanner->major_jump( '', '2.0.0' ) );
	}

	public function test_closed_abandoned_and_third_party_plugins() {
		$now     = gmmktime( 0, 0, 0, 12, 15, 2026 );
		$updates = new \stdClass();
		$updates->response = array(
			'akismet/akismet.php' => array( 'new_version' => '6.0' ),
		);
		$plugins = array(
			'akismet/akismet.php'    => array( 'Name' => 'Akismet', 'Version' => '5.0', 'PluginURI' => '' ),
			'oldplugin/oldplugin.php' => array( 'Name' => 'Old Plugin', 'Version' => '1.0', 'PluginURI' => '' ),
			'custom/custom.php'      => array( 'Name' => 'Custom', 'Version' => '1.0', 'PluginURI' => 'https://example.com' ),
		);
		$info = static function ( $slug ) {
			if ( 'akismet' === $slug ) {
				return array( 'confirmed_wporg' => true, 'closed' => true, 'last_updated' => '2020-01-01' );
			}
			if ( 'oldplugin' === $slug ) {
				return array( 'confirmed_wporg' => true, 'closed' => false, 'last_updated' => '2020-01-01' );
			}
			return array( 'confirmed_wporg' => false );
		};
		$scanner = new UpdatesScanner(
			$this->config(),
			array(
				'now'          => $now,
				'plugins'      => static function () use ( $plugins ) {
					return $plugins;
				},
				'plugin_updates' => $updates,
				'plugin_info'  => $info,
			)
		);
		$rows = $scanner->plugin_findings();
		$ids  = array();
		foreach ( $rows as $finding ) {
			$ids[ $finding->id ] = $finding;
		}
		$closed_id    = 'updates_plugin_closed_' . md5( 'akismet/akismet.php' );
		$abandoned_id = 'updates_plugin_abandoned_' . md5( 'oldplugin/oldplugin.php' );
		$third_id     = 'updates_plugin_thirdparty_' . md5( 'custom/custom.php' );
		$major_id     = 'updates_plugin_' . md5( 'akismet/akismet.php' );
		$this->assertArrayHasKey( $closed_id, $ids );
		$this->assertSame( 'high', $ids[ $closed_id ]->severity );
		$this->assertArrayHasKey( $abandoned_id, $ids );
		$this->assertSame( 'medium', $ids[ $abandoned_id ]->severity );
		$this->assertArrayHasKey( $third_id, $ids );
		$this->assertSame( 'info', $ids[ $third_id ]->severity );
		$this->assertArrayHasKey( $major_id, $ids );
		$this->assertSame( 'high', $ids[ $major_id ]->severity );
	}

	public function test_plugin_info_parses_closed_and_abandoned_api_responses() {
		Functions\when( 'wp_safe_remote_get' )->alias(
			static function ( $url ) {
				if ( false !== strpos( $url, 'closed-plugin' ) ) {
					return array_merge( array(), array( 'code' => 200, 'body' => json_encode( array( 'error' => 'Closed' ) ) ) );
				}
				return array( 'code' => 200, 'body' => json_encode( array( 'slug' => 'old-plugin', 'closed' => false, 'last_updated' => '2020-01-01 10:00am GMT' ) ) );
			}
		);
		Functions\when( 'wp_remote_retrieve_response_code' )->alias(
			static function ( $response ) {
				return $response['code'];
			}
		);
		Functions\when( 'wp_remote_retrieve_body' )->alias(
			static function ( $response ) {
				return $response['body'];
			}
		);
		Functions\when( 'add_query_arg' )->alias(
			static function ( $args, $url ) {
				return $url . '?' . http_build_query( $args );
			}
		);
		$scanner = new UpdatesScanner( $this->config(), array( 'core_version' => '7.2' ) );
		$closed  = $scanner->plugin_info( 'closed-plugin' );
		$this->assertTrue( $closed['confirmed_wporg'] );
		$this->assertTrue( $closed['closed'] );

		$old = $scanner->plugin_info( 'old-plugin' );
		$this->assertTrue( $old['confirmed_wporg'] );
		$this->assertFalse( $old['closed'] );
		$this->assertSame( '2020-01-01 10:00am GMT', $old['last_updated'] );
	}

	public function test_core_update_security_release_is_highlighted() {
		$updates                = new \stdClass();
		$updates->updates       = array(
			(object) array(
				'response'     => 'upgrade',
				'version'      => '7.3',
				'current'      => '7.2',
				'locale'       => 'en_US',
				'package'      => 'https://downloads.wordpress.org/release/wordpress-7.3.zip',
				'security'     => '1',
			),
		);
		$updates->version_checked = '7.2';
		$scanner                = new UpdatesScanner(
			$this->config(),
			array(
				'core_version' => '7.2',
				'core_updates' => $updates,
			)
		);
		$rows = $scanner->core_findings();
		$this->assertCount( 1, $rows );
		$this->assertSame( 'high', $rows[0]->severity );
		$this->assertStringContainsString( '7.3', $rows[0]->detail );
	}
}
