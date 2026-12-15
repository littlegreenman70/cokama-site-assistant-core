<?php
/**
 * Proves the engine source is read-only by grepping for forbidden calls.
 *
 * @package Cokama\SiteAssistant\Core\Tests\Unit
 */

namespace Cokama\SiteAssistant\Core\Tests\Unit;

final class ReadOnlyGrepTest extends UnitTestCase {

	/** @return array<int,string> */
	private function php_files() {
		$root  = dirname( __DIR__, 2 );
		$files = array( $root . '/cokama-site-assistant.php' );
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

	public function test_no_forbidden_write_or_update_calls_in_source() {
		$forbidden = array(
			'wp_update_post',
			'wp_insert_post',
			'wp_delete_post',
			'wp_delete_user',
			'wp_update_user',
			'wp_insert_user',
			'wp_create_user',
			'Plugin_Upgrader',
			'Theme_Upgrader',
			'WP_Upgrader',
			'file_put_contents',
			'move_uploaded_file',
			'wp_safe_remote_post',
			'wp_remote_post',
			'install_plugin',
			'delete_plugin',
			'activate_plugin',
			'deactivate_plugin',
			'unlink',
			'rename(',
			'copy(',
		);
		$hits = array();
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

	public function test_user_meta_writes_are_only_our_own_keys() {
		$allowed_files = array( 'Disclaimer.php', 'Admin.php' );
		foreach ( $this->php_files() as $file ) {
			$contents = (string) file_get_contents( $file );
			if ( ! preg_match_all( '/\b(?:update|delete)_user_meta\b/', $contents, $matches ) ) {
				continue;
			}
			$this->assertContains( basename( $file ), $allowed_files );
			if ( 'Disclaimer.php' === basename( $file ) ) {
				$this->assertStringContainsString( 'self::meta_key( $config )', $contents );
			}
			if ( 'Admin.php' === basename( $file ) ) {
				$this->assertStringContainsString( 'cokama_sai_pro_dismissed', $contents );
			}
		}
	}

	public function test_database_writes_are_only_to_own_tables() {
		foreach ( $this->php_files() as $file ) {
			$contents = (string) file_get_contents( $file );
			$base     = basename( $file );
			if ( preg_match( '/\$wpdb->(?:insert|update|delete)\s*\(/', $contents ) ) {
				$this->assertContains( $base, array( 'Log.php', 'Reports.php' ) );
			}
			if ( preg_match( '/\$wpdb->query\s*\(/', $contents ) ) {
				if ( false === strpos( $contents, '$wpdb->prepare(' ) ) {
					$this->fail( $base . ' runs an unprepared query.' );
				}
			}
		}
	}

	public function test_no_shell_or_eval_calls_in_engine_source() {
		foreach ( $this->php_files() as $file ) {
			if ( 'patterns.php' === basename( $file ) ) {
				continue;
			}
			$contents = (string) file_get_contents( $file );
			foreach ( array( 'shell_exec(', 'passthru(', 'proc_open(', 'popen(', 'eval(', 'create_function(' ) as $needle ) {
				$this->assertFalse( false !== strpos( $contents, $needle ), basename( $file ) . ' contains ' . $needle );
			}
		}
	}
}
