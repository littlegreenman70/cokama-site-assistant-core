<?php
/**
 * Custom log table ({prefix}cokama_sai_log).
 *
 * @package Cokama\SiteAssistant\Core\Storage
 */

namespace Cokama\SiteAssistant\Core\Storage;

use Cokama\SiteAssistant\Core\Config;

/**
 * Append-only run log with 90-day cleanup. No per-row edit or delete UI.
 */
final class Log {

	/**
	 * Config.
	 *
	 * @var Config
	 */
	private $config;

	/**
	 * @param Config $config Config.
	 */
	public function __construct( Config $config ) {
		$this->config = $config;
	}

	/**
	 * Table name.
	 *
	 * @return string
	 */
	public function table() {
		return $this->config->table_name( 'log' );
	}

	/**
	 * Create or update the table.
	 *
	 * @return void
	 */
	public function install() {
		global $wpdb;
		if ( ! function_exists( 'dbDelta' ) ) {
			require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		}
		$table   = $this->table();
		$charset = $wpdb->get_charset_collate();
		$sql     = "CREATE TABLE {$table} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			time datetime NOT NULL,
			user_id bigint(20) unsigned NOT NULL DEFAULT 0,
			prompt varchar(32) NOT NULL DEFAULT '',
			status varchar(32) NOT NULL DEFAULT '',
			count_critical int(10) unsigned NOT NULL DEFAULT 0,
			count_high int(10) unsigned NOT NULL DEFAULT 0,
			count_medium int(10) unsigned NOT NULL DEFAULT 0,
			count_low int(10) unsigned NOT NULL DEFAULT 0,
			count_info int(10) unsigned NOT NULL DEFAULT 0,
			tokens_in int(10) unsigned NOT NULL DEFAULT 0,
			tokens_out int(10) unsigned NOT NULL DEFAULT 0,
			tokens_estimated tinyint(1) NOT NULL DEFAULT 0,
			provider varchar(100) NOT NULL DEFAULT '',
			model varchar(100) NOT NULL DEFAULT '',
			duration_ms int(10) unsigned NOT NULL DEFAULT 0,
			disclaimer_version varchar(20) NOT NULL DEFAULT '',
			detail varchar(255) NOT NULL DEFAULT '',
			PRIMARY KEY  (id),
			KEY time (time),
			KEY prompt (prompt)
		) {$charset};";
		dbDelta( $sql );
	}

	/**
	 * Insert one row.
	 *
	 * @param array<string,mixed> $row Row fields.
	 * @return int Insert id.
	 */
	public function insert( array $row ) {
		global $wpdb;
		$data = array(
			'time'               => isset( $row['time'] ) ? (string) $row['time'] : gmdate( 'Y-m-d H:i:s' ),
			'user_id'            => isset( $row['user_id'] ) ? (int) $row['user_id'] : 0,
			'prompt'             => isset( $row['prompt'] ) ? substr( (string) $row['prompt'], 0, 32 ) : '',
			'status'             => isset( $row['status'] ) ? substr( (string) $row['status'], 0, 32 ) : '',
			'count_critical'     => isset( $row['count_critical'] ) ? max( 0, (int) $row['count_critical'] ) : 0,
			'count_high'         => isset( $row['count_high'] ) ? max( 0, (int) $row['count_high'] ) : 0,
			'count_medium'       => isset( $row['count_medium'] ) ? max( 0, (int) $row['count_medium'] ) : 0,
			'count_low'          => isset( $row['count_low'] ) ? max( 0, (int) $row['count_low'] ) : 0,
			'count_info'         => isset( $row['count_info'] ) ? max( 0, (int) $row['count_info'] ) : 0,
			'tokens_in'          => isset( $row['tokens_in'] ) ? max( 0, (int) $row['tokens_in'] ) : 0,
			'tokens_out'         => isset( $row['tokens_out'] ) ? max( 0, (int) $row['tokens_out'] ) : 0,
			'tokens_estimated'   => ! empty( $row['tokens_estimated'] ) ? 1 : 0,
			'provider'           => isset( $row['provider'] ) ? substr( (string) $row['provider'], 0, 100 ) : '',
			'model'              => isset( $row['model'] ) ? substr( (string) $row['model'], 0, 100 ) : '',
			'duration_ms'        => isset( $row['duration_ms'] ) ? max( 0, (int) $row['duration_ms'] ) : 0,
			'disclaimer_version' => isset( $row['disclaimer_version'] ) ? substr( (string) $row['disclaimer_version'], 0, 20 ) : '',
			'detail'             => isset( $row['detail'] ) ? substr( (string) $row['detail'], 0, 255 ) : '',
		);
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- Inserts one row into this plugin's own log table.
		$inserted = $wpdb->insert( $this->table(), $data );
		return false === $inserted ? 0 : (int) $wpdb->insert_id;
	}

	/**
	 * Delete rows older than the retention window.
	 *
	 * @param int      $days Retention days.
	 * @param int|null $now  Timestamp for tests.
	 * @return int Rows deleted.
	 */
	public function cleanup( $days = 90, $now = null ) {
		global $wpdb;
		$now    = null === $now ? time() : (int) $now;
		$cutoff = gmdate( 'Y-m-d H:i:s', $now - ( max( 1, (int) $days ) * 86400 ) );
		$table  = $this->table();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- custom plugin table cleanup on the daily cron.
		$deleted = $wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE time < %s', $table, $cutoff ) );
		return false === $deleted ? 0 : (int) $deleted;
	}

	/**
	 * Count rows.
	 *
	 * @return int
	 */
	public function count() {
		global $wpdb;
		$table = $this->table();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- custom plugin table paging.
		return (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i', $table ) );
	}

	/**
	 * Newest-first page.
	 *
	 * @param int $per_page Rows per page.
	 * @param int $page     Page number (1-based).
	 * @return array<int,array<string,mixed>>
	 */
	public function page( $per_page = 20, $page = 1 ) {
		global $wpdb;
		$per_page = max( 1, (int) $per_page );
		$offset   = ( max( 1, (int) $page ) - 1 ) * $per_page;
		$table    = $this->table();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- custom plugin table page on the Log tab.
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				'SELECT * FROM %i ORDER BY id DESC LIMIT %d OFFSET %d',
				$table,
				$per_page,
				$offset
			),
			ARRAY_A
		);
		return is_array( $rows ) ? $rows : array();
	}
}
