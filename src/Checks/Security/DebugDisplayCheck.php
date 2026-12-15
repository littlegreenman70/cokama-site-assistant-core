<?php
/**
 * Error messages shown to visitors and public debug logs.
 *
 * Ported from cokama-security-audit Checks/Config/DebugDisplayCheck.php.
 *
 * @package Cokama\SiteAssistant\Core\Checks\Security
 */

namespace Cokama\SiteAssistant\Core\Checks\Security;

/**
 * WP_DEBUG / WP_DEBUG_DISPLAY / display_errors / WP_DEBUG_LOG.
 */
final class DebugDisplayCheck extends SecurityBaseCheck {

	/** @return string */
	public function id() {
		return 'debug_display';
	}

	/** @return string */
	public function label() {
		return $this->config->i18n()->text( 'Error messages shown to visitors' );
	}

	/** @return array<int,\Cokama\SiteAssistant\Core\Finding> */
	public function run() {
		$i18n        = $this->config->i18n();
		$debug       = defined( 'WP_DEBUG' ) && WP_DEBUG;
		$wp_display  = $debug && ( ! defined( 'WP_DEBUG_DISPLAY' ) || WP_DEBUG_DISPLAY );
		$ini_display = self::display_errors_on( self::server_display_errors() );
		$log         = $debug && defined( 'WP_DEBUG_LOG' ) ? constant( 'WP_DEBUG_LOG' ) : false;
		$public_log  = true === $log || ( is_string( $log ) && '' !== $log && $this->inside_web_root( $log ) );

		$why = $i18n->text( 'PHP errors show file paths, plugin names and sometimes database details to anyone who triggers them. Attackers use this to find weak spots.' );
		$fix = $i18n->text( 'In wp-config.php set define( \'WP_DEBUG\', false ); or keep debugging on but hidden with define( \'WP_DEBUG_DISPLAY\', false ); and @ini_set( \'display_errors\', 0 );' );

		if ( $wp_display || ( $ini_display && ! ( $debug && defined( 'WP_DEBUG_DISPLAY' ) && ! WP_DEBUG_DISPLAY ) ) ) {
			$status = $this->is_dev_environment() ? 'info' : ( $wp_display ? 'critical' : 'recommended' );
			$text   = $wp_display
				? $i18n->text( 'WP_DEBUG is on and errors are printed on the page for every visitor to see.' )
				: $i18n->text( 'PHP is set to show errors on the page (display_errors is on). Warnings will be visible to visitors.' );
			if ( 'info' === $status ) {
				$text .= ' ' . $i18n->text( 'This site is marked as a local or development copy, so this is fine here. Make sure it is off on the live site.' );
			}
			return $this->finding( $status, $text, $why, $fix );
		}

		if ( $public_log ) {
			return $this->finding(
				$this->is_dev_environment() ? 'info' : 'recommended',
				$i18n->text( 'Errors are hidden from visitors, but the debug log is written inside the website folder (wp-content/debug.log by default), where it can be downloaded.' ),
				$why,
				$i18n->text( 'Point the log outside the website folder, for example define( \'WP_DEBUG_LOG\', \'/home/you/logs/wp-debug.log\' ); or turn it off when you are not debugging.' )
			);
		}
		return array();
	}

	/**
	 * The server's display_errors setting.
	 *
	 * @return string
	 */
	private static function server_display_errors() {
		if ( function_exists( 'ini_get_all' ) ) {
			$all = @ini_get_all( null, true ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- may be disabled by the host.
			if ( is_array( $all ) && isset( $all['display_errors']['global_value'] ) ) {
				return (string) $all['display_errors']['global_value'];
			}
		}
		return (string) ini_get( 'display_errors' );
	}

	/**
	 * Whether a display_errors value means "on". Pure function.
	 *
	 * @param string $value Ini value.
	 * @return bool
	 */
	public static function display_errors_on( $value ) {
		return in_array( strtolower( trim( (string) $value ) ), array( '1', 'on', 'true', 'yes', 'stdout', 'stderr' ), true );
	}

	/**
	 * Whether a path sits inside the public website folder.
	 *
	 * @param string $path Path.
	 * @return bool
	 */
	private function inside_web_root( $path ) {
		$path = wp_normalize_path( (string) $path );
		$root = rtrim( wp_normalize_path( ABSPATH ), '/' ) . '/';
		return 0 === strpos( $path, $root );
	}
}
