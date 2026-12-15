<?php
/**
 * Custom reports table ({prefix}cokama_sai_reports).
 *
 * @package Cokama\SiteAssistant\Core\Storage
 */

namespace Cokama\SiteAssistant\Core\Storage;

use Cokama\SiteAssistant\Core\Config;

/**
 * Stores the last 20 runs per prompt with full JSON.
 */
final class Reports {

	/**
	 * Maximum stored reports per prompt.
	 */
	const KEEP_PER_PROMPT = 20;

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
		return $this->config->table_name( 'reports' );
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
			overall varchar(20) NOT NULL DEFAULT '',
			ai_status varchar(20) NOT NULL DEFAULT '',
			summary text NULL,
			report longtext NULL,
			provider varchar(100) NOT NULL DEFAULT '',
			model varchar(100) NOT NULL DEFAULT '',
			PRIMARY KEY  (id),
			KEY prompt (prompt),
			KEY time (time)
		) {$charset};";
		dbDelta( $sql );
	}

	/**
	 * Save a report, then prune beyond the last 20 for that prompt.
	 *
	 * @param array<string,mixed> $report Report data.
	 * @param int                 $user_id User ID.
	 * @param string              $time    GMT datetime.
	 * @return int Insert id.
	 */
	public function save( array $report, $user_id, $time = '' ) {
		global $wpdb;
		$report['id']      = 0;
		$report['user_id'] = (int) $user_id;
		$report['created'] = '' === $time ? time() : (int) strtotime( $time . ' UTC' );
		$row               = array(
			'time'      => '' === $time ? gmdate( 'Y-m-d H:i:s' ) : $time,
			'user_id'   => (int) $user_id,
			'prompt'    => isset( $report['prompt'] ) ? substr( (string) $report['prompt'], 0, 32 ) : '',
			'overall'   => isset( $report['overall'] ) ? substr( (string) $report['overall'], 0, 20 ) : '',
			'ai_status' => isset( $report['ai']['status'] ) ? substr( (string) $report['ai']['status'], 0, 20 ) : '',
			'summary'   => isset( $report['summary'] ) ? (string) $report['summary'] : '',
			'report'    => wp_json_encode( $report, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ),
			'provider'  => isset( $report['ai']['provider'] ) ? substr( (string) $report['ai']['provider'], 0, 100 ) : '',
			'model'     => isset( $report['ai']['model'] ) ? substr( (string) $report['ai']['model'], 0, 100 ) : '',
		);
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- Inserts one row into this plugin's own reports table.
		$inserted = $wpdb->insert( $this->table(), $row );
		if ( false === $inserted ) {
			return 0;
		}
		$id = (int) $wpdb->insert_id;
		$this->prune( (string) $row['prompt'] );
		return $id;
	}

	/**
	 * Keep only the newest N reports for one prompt.
	 *
	 * @param string $prompt Prompt id.
	 * @return void
	 */
	public function prune( $prompt ) {
		global $wpdb;
		$table = $this->table();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- pruning old reports.
		$ids = $wpdb->get_col(
			$wpdb->prepare(
				'SELECT id FROM %i WHERE prompt = %s ORDER BY id DESC',
				$table,
				(string) $prompt
			)
		);
		if ( ! is_array( $ids ) || count( $ids ) <= self::KEEP_PER_PROMPT ) {
			return;
		}
		foreach ( array_slice( $ids, self::KEEP_PER_PROMPT ) as $old_id ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- deleting old report rows beyond the retention count.
			$wpdb->delete( $table, array( 'id' => (int) $old_id ), array( '%d' ) );
		}
	}

	/**
	 * Fetch one report with decoded JSON.
	 *
	 * @param int $id Report id.
	 * @return array<string,mixed>|null
	 */
	public function get( $id ) {
		global $wpdb;
		$table = $this->table();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- reading one stored report.
		$row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id = %d', $table, (int) $id ), ARRAY_A );
		if ( ! is_array( $row ) ) {
			return null;
		}
		return $this->decode_row( $row );
	}

	/**
	 * List reports, newest first, optionally filtered by prompt.
	 *
	 * @param string $prompt Prompt id or empty for all.
	 * @param int    $limit  Limit.
	 * @return array<int,array<string,mixed>>
	 */
	public function list_reports( $prompt = '', $limit = 20 ) {
		global $wpdb;
		$table = $this->table();
		$limit = max( 1, min( 100, (int) $limit ) );
		if ( '' !== (string) $prompt ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- reports list on the Reports tab.
			$rows = $wpdb->get_results(
				$wpdb->prepare(
					'SELECT * FROM %i WHERE prompt = %s ORDER BY id DESC LIMIT %d',
					$table,
					(string) $prompt,
					$limit
				),
				ARRAY_A
			);
		} else {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- reports list on the Reports tab.
			$rows = $wpdb->get_results(
				$wpdb->prepare(
					'SELECT * FROM %i ORDER BY id DESC LIMIT %d',
					$table,
					$limit
				),
				ARRAY_A
			);
		}
		$out = array();
		if ( is_array( $rows ) ) {
			foreach ( $rows as $row ) {
				$decoded = $this->decode_row( $row );
				if ( null !== $decoded ) {
					$out[] = $decoded;
				}
			}
		}
		return $out;
	}

	/**
	 * Latest report for a prompt, or null.
	 *
	 * @param string $prompt Prompt id.
	 * @return array<string,mixed>|null
	 */
	public function latest_for_prompt( $prompt ) {
		$rows = $this->list_reports( (string) $prompt, 1 );
		return empty( $rows ) ? null : $rows[0];
	}

	/**
	 * Decode a DB row.
	 *
	 * @param array<string,mixed> $row Row.
	 * @return array<string,mixed>|null
	 */
	private function decode_row( array $row ) {
		$decoded = json_decode( (string) $row['report'], true );
		if ( ! is_array( $decoded ) ) {
			return null;
		}
		$decoded['id']      = (int) $row['id'];
		$decoded['user_id'] = (int) $row['user_id'];
		return $decoded;
	}
}
