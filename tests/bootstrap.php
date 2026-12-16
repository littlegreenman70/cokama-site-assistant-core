<?php
/**
 * PHPUnit bootstrap for unit and integration runs.
 *
 * @package Cokama\SiteAssistant\Core\Tests
 */

require_once dirname( __DIR__ ) . '/vendor/autoload.php';

$cokama_sac_suite = getenv( 'COKAMA_SAC_TESTSUITE' );
if ( ! $cokama_sac_suite ) {
	$cokama_sac_suite = 'unit';
}

if ( 'integration' !== $cokama_sac_suite && ! class_exists( 'WP_Error' ) ) {
	class WP_Error {
		private $code;
		private $message;
		private $data;
		public function __construct( $code = '', $message = '', $data = '' ) {
			$this->code    = $code;
			$this->message = $message;
			$this->data    = $data;
		}
		public function get_error_code() {
			return $this->code;
		}
		public function get_error_message() {
			return $this->message;
		}
		public function get_error_data() {
			return $this->data;
		}
	}
}
if ( 'integration' !== $cokama_sac_suite && ! function_exists( 'is_wp_error' ) ) {
	function is_wp_error( $thing ) {
		return $thing instanceof WP_Error;
	}
}

if ( 'integration' !== $cokama_sac_suite ) {
	defined( 'ABSPATH' ) || define( 'ABSPATH', dirname( __DIR__ ) . '/tests/wordpress/wordpress/' );
	if ( ! class_exists( 'WP_Query' ) ) {
		class WP_Query {
			/** @var array<int,mixed> */
			public $posts = array();
			/** @var array<int,mixed> */
			public static $next_posts = array();
			/** @param array<string,mixed> $args Query args. */
			public function __construct( $args = array() ) {
				$this->posts = self::$next_posts;
			}
		}
	}
}

if ( 'integration' === $cokama_sac_suite ) {
	$cokama_sac_wp_tests = getenv( 'WP_TESTS_DIR' );
	if ( ! $cokama_sac_wp_tests ) {
		$cokama_sac_wp_tests = dirname( __DIR__ ) . '/tests/wordpress/wordpress-tests-lib';
	}
	if ( ! is_readable( $cokama_sac_wp_tests . '/includes/functions.php' ) ) {
		fwrite( STDERR, "WP test suite not found at {$cokama_sac_wp_tests}.\n" );
		exit( 1 );
	}
	require_once $cokama_sac_wp_tests . '/includes/functions.php';
	require_once $cokama_sac_wp_tests . '/includes/bootstrap.php';
}
