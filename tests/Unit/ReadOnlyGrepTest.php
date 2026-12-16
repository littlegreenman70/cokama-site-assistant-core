<?php
/**
 * Proves the engine source follows the read-only and own-data rules.
 *
 * @package Cokama\SiteAssistant\Core\Tests\Unit
 */

namespace Cokama\SiteAssistant\Core\Tests\Unit;

final class ReadOnlyGrepTest extends UnitTestCase {

	/** @return array<int,string> */
	private function php_files() {
		$root  = dirname( __DIR__, 2 );
		$files = array();
		try {
			$iterator = new \RecursiveIteratorIterator(
				new \RecursiveDirectoryIterator( $root . '/src', \FilesystemIterator::SKIP_DOTS )
			);
			foreach ( $iterator as $file ) {
				if ( $file->isFile() && '.php' === substr( $file->getFilename(), -4 ) ) {
					$files[] = $file->getPathname();
				}
			}
		} catch ( \Exception $e ) {
			$this->fail( 'Could not list src/: ' . $e->getMessage() );
		}
		return $files;
	}

	public function test_no_forbidden_user_plugin_or_remote_write_calls_in_source() {
		$forbidden = array(
			'wp_update_user',
			'wp_insert_user',
			'wp_create_user',
			'wp_delete_user',
			'wp_set_current_user',
			'activate_plugin',
			'deactivate_plugin',
			'install_plugin',
			'delete_plugin',
			'Plugin_Upgrader',
			'Theme_Upgrader',
			'WP_Upgrader',
			'file_put_contents',
			'move_uploaded_file',
			'wp_safe_remote_post',
			'wp_remote_post',
		);
		$hits      = array();
		foreach ( $this->php_files() as $file ) {
			$contents = (string) file_get_contents( $file );
			foreach ( $forbidden as $needle ) {
				if ( false !== strpos( $contents, $needle ) ) {
					$hits[] = basename( $file ) . ': ' . $needle;
				}
			}
		}
		$this->assertSame( array(), $hits );
	}

	public function test_only_proposal_engine_writes_posts_and_meta() {
		$allowed = array( 'ProposalEngine.php', 'RestoreEngine.php' );
		$calls   = array( 'wp_update_post(', 'wp_insert_post(', 'wp_set_object_terms(', 'update_post_meta(', 'delete_post_meta(', 'set_post_thumbnail(', 'wp_update_attachment_metadata(' );
		foreach ( $this->php_files() as $file ) {
			$base = basename( $file );
			if ( in_array( $base, $allowed, true ) ) {
				continue;
			}
			$contents = (string) file_get_contents( $file );
			foreach ( $calls as $needle ) {
				$this->assertFalse( false !== strpos( $contents, $needle ), $base . ' contains ' . $needle );
			}
		}
	}

	public function test_deletes_only_exist_in_restore_engine() {
		foreach ( $this->php_files() as $file ) {
			$base     = basename( $file );
			$contents = (string) file_get_contents( $file );
			if ( preg_match( '/\bwp_(?:delete_post|delete_attachment|trash_post)\s*\(/', $contents ) ) {
				$this->assertSame( 'RestoreEngine.php', $base );
			}
			if ( 'RestoreEngine.php' === $base ) {
				$this->assertStringContainsString( "'undo_changed'", $contents );
				$this->assertStringContainsString( 'discard_created_post', $contents );
			}
			if ( 'ProposalEngine.php' === $base ) {
				$this->assertStringNotContainsString( 'wp_delete_post(', $contents );
				$this->assertStringNotContainsString( 'wp_delete_attachment(', $contents );
			}
		}
	}

	public function test_user_meta_writes_are_only_our_own_key() {
		foreach ( $this->php_files() as $file ) {
			$contents = (string) file_get_contents( $file );
			if ( ! preg_match_all( '/\b(?:update|delete)_user_meta\b/', $contents, $matches ) ) {
				continue;
			}
			$this->assertSame( 'Disclaimer.php', basename( $file ) );
			$this->assertStringContainsString( 'self::meta_key( $config )', $contents );
		}
	}

	public function test_options_writes_are_prefixed_via_config_only() {
		$allowed = array( 'Settings.php', 'MalwareScanner.php', 'UsageMeter.php' );
		foreach ( $this->php_files() as $file ) {
			$base     = basename( $file );
			$contents = (string) file_get_contents( $file );
			if ( ! preg_match( '/\b(?:update_option|add_option|delete_option)\s*\(/', $contents ) ) {
				continue;
			}
			$this->assertContains( $base, $allowed );
			if ( 'Settings.php' === $base ) {
				$this->assertStringContainsString( '$config->option_name(', $contents );
			}
			if ( 'MalwareScanner.php' === $base ) {
				$this->assertStringContainsString( '$this->config->option_name(', $contents );
			}
			if ( 'UsageMeter.php' === $base ) {
				$this->assertStringContainsString( '$this->month_option(', $contents );
			}
		}
	}

	public function test_database_writes_are_only_to_own_tables() {
		$allowed = array( 'Log.php', 'Reports.php', 'Proposals.php', 'ChatStore.php' );
		foreach ( $this->php_files() as $file ) {
			$contents = (string) file_get_contents( $file );
			$base     = basename( $file );
			if ( preg_match( '/\$wpdb->(?:insert|update|delete)\s*\(/', $contents ) ) {
				$this->assertContains( $base, $allowed );
			}
			if ( preg_match_all( '/\$wpdb->(?:query|get_results|get_row|get_var|get_col)\s*\(/', $contents, $matches ) ) {
				$this->assertStringContainsString( '$wpdb->prepare(', $contents );
			}
		}
	}

	public function test_no_shell_or_eval_calls_in_engine_source() {
		foreach ( $this->php_files() as $file ) {
			if ( 'patterns.php' === basename( $file ) ) {
				continue;
			}
			$contents = (string) file_get_contents( $file );
			foreach ( array( 'shell_exec(', 'passthru(', 'proc_open(', 'popen(', 'eval(', 'create_function(', 'unserialize(' ) as $needle ) {
				$this->assertFalse( false !== strpos( $contents, $needle ), basename( $file ) . ' contains ' . $needle );
			}
		}
	}
}
