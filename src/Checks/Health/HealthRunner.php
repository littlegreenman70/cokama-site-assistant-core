<?php
/**
 * Health check engine ported from iworksie-health-check (read-only copy):
 * server, WordPress, database and disk checks with plain-English fixes.
 *
 * @package Cokama\SiteAssistant\Core\Checks\Health
 */

namespace Cokama\SiteAssistant\Core\Checks\Health;

/**
 * Read-only health checks. Never changes settings, content or files and makes
 * no remote requests (updates come from existing transients only).
 */
final class HealthRunner {

	/**
	 * Run every check and return findings plus counts.
	 *
	 * @return array<string,mixed>
	 */
	public function run() {
		$findings = array();
		foreach ( $this->checks() as $check ) {
			$finding = $check();
			if ( is_array( $finding ) ) {
				$findings[] = $finding;
			}
		}
		$counts = array(
			'critical' => 0,
			'high'     => 0,
			'medium'   => 0,
			'low'      => 0,
			'info'     => 0,
		);
		foreach ( $findings as $finding ) {
			$severity = isset( $finding['severity'] ) ? (string) $finding['severity'] : 'info';
			if ( isset( $counts[ $severity ] ) ) {
				++$counts[ $severity ];
			}
		}
		return array(
			'prompt'   => 'health-check',
			'counts'   => $counts,
			'findings' => $findings,
		);
	}

	/**
	 * @return array<int,callable>
	 */
	private function checks() {
		return array(
			array( $this, 'php_version' ),
			array( $this, 'updates' ),
			array( $this, 'memory_limit' ),
			array( $this, 'debug_display' ),
			array( $this, 'file_editor' ),
			array( $this, 'cron' ),
			array( $this, 'object_cache' ),
			array( $this, 'inactive_plugins_themes' ),
			array( $this, 'autoload_size' ),
			array( $this, 'database_size' ),
		);
	}

	/**
	 * Build a finding.
	 *
	 * @param string $id       Id.
	 * @param string $severity critical, high, medium, low or info.
	 * @param string $title    Title.
	 * @param string $detail   Detail.
	 * @param string $fix      Fix steps.
	 * @return array<string,mixed>
	 */
	private function finding( $id, $severity, $title, $detail, $fix ) {
		return array(
			'id'        => 'health_' . (string) $id,
			'severity'  => (string) $severity,
			'title'     => (string) $title,
			'detail'    => (string) $detail,
			'fix_steps' => (string) $fix,
			'evidence'  => '',
		);
	}

	/** @return array<string,mixed>|null */
	private function php_version() {
		$version = PHP_VERSION;
		if ( version_compare( $version, '7.4', '<' ) ) {
			return $this->finding( 'php_version', 'critical', 'PHP version is too old', 'PHP ' . $version . ' no longer receives security fixes.', 'Ask your host to switch to PHP 8.2 or newer.' );
		}
		if ( version_compare( $version, '8.1', '<' ) ) {
			return $this->finding( 'php_version', 'high', 'PHP version is out of support', 'PHP ' . $version . ' no longer receives security fixes.', 'Ask your host to switch to PHP 8.2 or newer and test the site.' );
		}
		return null;
	}

	/** @return array<string,mixed>|null */
	private function updates() {
		$core    = get_site_transient( 'update_core' );
		$plugins = get_site_transient( 'update_plugins' );
		$themes  = get_site_transient( 'update_themes' );
		$count   = 0;
		$major   = false;
		if ( is_object( $core ) && ! empty( $core->updates ) && is_array( $core->updates ) ) {
			foreach ( $core->updates as $update ) {
				if ( ! is_object( $update ) || empty( $update->response ) || 'latest' === $update->response ) {
					continue;
				}
				++$count;
				if ( 'upgrade' === $update->response && ! empty( $update->current ) && ! empty( $update->version ) ) {
					$cur = (int) explode( '.', (string) $update->current )[0];
					$new = (int) explode( '.', (string) $update->version )[0];
					if ( $new > $cur ) {
						$major = true;
					}
				}
			}
		}
		if ( is_object( $plugins ) && ! empty( $plugins->response ) && is_array( $plugins->response ) ) {
			$count += count( $plugins->response );
		}
		if ( is_object( $themes ) && ! empty( $themes->response ) && is_array( $themes->response ) ) {
			$count += count( $themes->response );
		}
		if ( $major ) {
			return $this->finding( 'updates', 'critical', 'WordPress core is a major version behind', 'Core updates include security fixes.', 'Take a backup, then update WordPress and run the database update.' );
		}
		if ( $count > 0 ) {
			return $this->finding( 'updates', 'high', 'Updates are waiting', (string) $count . ' updates are pending.', 'Take a backup, then apply updates and check the site.' );
		}
		return null;
	}

	/** @return array<string,mixed>|null */
	private function memory_limit() {
		$raw   = (string) ini_get( 'memory_limit' );
		$bytes = $this->bytes( $raw );
		if ( $bytes > 0 && $bytes < 128 * 1024 * 1024 ) {
			return $this->finding( 'memory_limit', 'high', 'PHP memory limit is low', 'Memory limit is ' . $raw . '.', 'Ask your host to raise memory_limit to at least 256M.' );
		}
		return null;
	}

	/** @return array<string,mixed>|null */
	private function debug_display() {
		if ( defined( 'WP_DEBUG_DISPLAY' ) && WP_DEBUG_DISPLAY ) {
			return $this->finding( 'debug_display', 'high', 'Error messages are shown to visitors', 'WP_DEBUG_DISPLAY is on.', 'Set WP_DEBUG_DISPLAY to false in wp-config.php.' );
		}
		return null;
	}

	/** @return array<string,mixed>|null */
	private function file_editor() {
		if ( ! defined( 'DISALLOW_FILE_EDIT' ) || ! DISALLOW_FILE_EDIT ) {
			return $this->finding( 'file_editor', 'medium', 'Plugin and theme file editor is enabled', 'The editor lets administrators edit PHP from wp-admin.', 'Add define( \'DISALLOW_FILE_EDIT\', true ); to wp-config.php.' );
		}
		return null;
	}

	/** @return array<string,mixed>|null */
	private function cron() {
		$cron = function_exists( 'get_option' ) ? get_option( 'cron', array() ) : array();
		if ( ! is_array( $cron ) || empty( $cron ) ) {
			return $this->finding( 'cron', 'high', 'WP-Cron has no scheduled events', 'Scheduled tasks are not being recorded.', 'Check that WP-Cron is not disabled, or add a server cron for wp-cron.php.' );
		}
		$due = false;
		foreach ( $cron as $timestamp => $hooks ) {
			if ( ! is_numeric( $timestamp ) ) {
				continue;
			}
			if ( (int) $timestamp < time() - 3600 && is_array( $hooks ) && ! empty( $hooks ) ) {
				$due = true;
				break;
			}
		}
		if ( $due ) {
			return $this->finding( 'cron', 'medium', 'WP-Cron has overdue events', 'Tasks have been waiting more than an hour.', 'Check that traffic reaches the site regularly or add a server cron for wp-cron.php.' );
		}
		return null;
	}

	/** @return array<string,mixed>|null */
	private function object_cache() {
		if ( function_exists( 'wp_using_ext_object_cache' ) && ! wp_using_ext_object_cache() && ! empty( get_option( 'active_plugins' ) ) ) {
			return $this->finding( 'object_cache', 'low', 'No external object cache', 'Caching is database-only on this site.', 'Consider a caching plugin or host page cache if the site feels slow.' );
		}
		return null;
	}

	/** @return array<string,mixed>|null */
	private function inactive_plugins_themes() {
		if ( ! function_exists( 'get_plugins' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}
		$all    = function_exists( 'get_plugins' ) ? get_plugins() : array();
		$active = (array) get_option( 'active_plugins', array() );
		$count  = 0;
		foreach ( array_keys( (array) $all ) as $file ) {
			if ( ! in_array( (string) $file, $active, true ) ) {
				++$count;
			}
		}
		if ( $count > 0 ) {
			return $this->finding( 'inactive_plugins', 'low', 'Inactive plugins installed', (string) $count . ' plugins are installed but not active.', 'Delete plugins you do not use after taking a backup.' );
		}
		return null;
	}

	/** @return array<string,mixed>|null */
	private function autoload_size() {
		global $wpdb;
		if ( ! isset( $wpdb ) || ! is_object( $wpdb ) ) {
			return null;
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Read-only option autoload size on the health check.
		$size = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT SUM(LENGTH(option_value)) FROM %i WHERE autoload = %s', $wpdb->options, 'yes' ) );
		if ( $size > 2 * 1024 * 1024 ) {
			return $this->finding( 'autoload', 'medium', 'Large autoloaded options', 'Autoloaded options total ' . $this->format( $size ) . '.', 'Review autoloaded options and turn off autoload for ones only used in admin.' );
		}
		return null;
	}

	/** @return array<string,mixed>|null */
	private function database_size() {
		global $wpdb;
		if ( ! isset( $wpdb ) || ! is_object( $wpdb ) ) {
			return null;
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Read-only database size on the health check.
		$size = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT SUM(data_length + index_length) FROM information_schema.TABLES WHERE table_schema = %s', $wpdb->dbname ) );
		if ( $size > 1024 * 1024 * 1024 ) {
			return $this->finding( 'database_size', 'medium', 'Database is large', 'The database is ' . $this->format( $size ) . '.', 'Remove old revisions, spam comments and unused tables after a backup.' );
		}
		return null;
	}

	/**
	 * Parse a PHP memory string into bytes.
	 *
	 * @param string $value Raw value.
	 * @return int Bytes, or -1 for unlimited.
	 */
	private function bytes( $value ) {
		$value = trim( (string) $value );
		if ( '' === $value || '-1' === $value ) {
			return -1;
		}
		if ( ! preg_match( '/^(\d+)([KMG]?)$/i', $value, $m ) ) {
			return (int) $value;
		}
		$num = (int) $m[1];
		switch ( strtoupper( $m[2] ) ) {
			case 'G':
				return $num * 1024 * 1024 * 1024;
			case 'M':
				return $num * 1024 * 1024;
			case 'K':
				return $num * 1024;
		}
		return $num;
	}

	/**
	 * Human-readable bytes.
	 *
	 * @param int $bytes Bytes.
	 * @return string
	 */
	private function format( $bytes ) {
		$bytes = (int) $bytes;
		$units = array( 'B', 'KB', 'MB', 'GB', 'TB' );
		$max   = count( $units ) - 1;
		$i     = 0;
		while ( $bytes >= 1024 && $i < $max ) {
			$bytes = $bytes / 1024;
			++$i;
		}
		return round( $bytes, 1 ) . ' ' . $units[ $i ];
	}
}
