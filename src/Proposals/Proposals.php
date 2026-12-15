<?php
/**
 * Custom proposals table ({prefix}cokama_sap_proposals style).
 *
 * @package Cokama\SiteAssistant\Core\Proposals
 */

namespace Cokama\SiteAssistant\Core\Proposals;

use Cokama\SiteAssistant\Core\Config;

/**
 * Storage for proposals. Nothing here applies a change; see ProposalEngine.
 */
final class Proposals {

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
		return $this->config->table_name( 'proposals' );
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
			ability varchar(64) NOT NULL DEFAULT '',
			target_type varchar(32) NOT NULL DEFAULT '',
			target_id bigint(20) unsigned NOT NULL DEFAULT 0,
			before_json longtext NULL,
			after_json longtext NULL,
			target_hash varchar(64) NOT NULL DEFAULT '',
			status varchar(20) NOT NULL DEFAULT 'pending',
			source_chat bigint(20) unsigned NOT NULL DEFAULT 0,
			source_message bigint(20) unsigned NOT NULL DEFAULT 0,
			created_by bigint(20) unsigned NOT NULL DEFAULT 0,
			created_at datetime NOT NULL,
			approved_by bigint(20) unsigned NOT NULL DEFAULT 0,
			approved_at datetime NULL,
			undo_json longtext NULL,
			error varchar(255) NOT NULL DEFAULT '',
			PRIMARY KEY  (id),
			KEY status (status),
			KEY source_chat (source_chat)
		) {$charset};";
		dbDelta( $sql );
	}

	/**
	 * Insert one proposal.
	 *
	 * @param array<string,mixed> $row Row.
	 * @return int Insert ID, or 0 on failure.
	 */
	public function insert( array $row ) {
		global $wpdb;
		$data = array(
			'ability'        => substr( (string) ( isset( $row['ability'] ) ? $row['ability'] : '' ), 0, 64 ),
			'target_type'    => substr( (string) ( isset( $row['target_type'] ) ? $row['target_type'] : '' ), 0, 32 ),
			'target_id'      => isset( $row['target_id'] ) ? max( 0, (int) $row['target_id'] ) : 0,
			'before_json'    => wp_json_encode( isset( $row['before'] ) ? $row['before'] : array(), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ),
			'after_json'     => wp_json_encode( isset( $row['after'] ) ? $row['after'] : array(), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ),
			'target_hash'    => substr( (string) ( isset( $row['target_hash'] ) ? $row['target_hash'] : '' ), 0, 64 ),
			'status'         => 'pending',
			'source_chat'    => isset( $row['source_chat'] ) ? max( 0, (int) $row['source_chat'] ) : 0,
			'source_message' => isset( $row['source_message'] ) ? max( 0, (int) $row['source_message'] ) : 0,
			'created_by'     => isset( $row['created_by'] ) ? max( 0, (int) $row['created_by'] ) : 0,
			'created_at'     => gmdate( 'Y-m-d H:i:s' ),
			'error'          => '',
		);
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- Inserts one row into this plugin's own proposals table.
		$inserted = $wpdb->insert( $this->table(), $data );
		return false === $inserted ? 0 : (int) $wpdb->insert_id;
	}

	/**
	 * Update columns by id.
	 *
	 * @param int                 $id     Proposal ID.
	 * @param array<string,mixed> $fields Fields.
	 * @return bool
	 */
	public function update( $id, array $fields ) {
		global $wpdb;
		$data = array();
		foreach ( array( 'status', 'error', 'approved_by', 'approved_at', 'undo_json', 'after_json', 'target_hash', 'source_message' ) as $column ) {
			if ( ! array_key_exists( $column, $fields ) ) {
				continue;
			}
			if ( 'undo_json' === $column ) {
				$data['undo_json'] = wp_json_encode( $fields[ $column ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE );
			} elseif ( 'after_json' === $column ) {
				$data['after_json'] = wp_json_encode( $fields[ $column ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE );
			} elseif ( 'approved_by' === $column || 'source_message' === $column ) {
				$data[ $column ] = (int) $fields[ $column ];
			} elseif ( 'error' === $column ) {
				$data[ $column ] = substr( (string) $fields[ $column ], 0, 255 );
			} elseif ( 'approved_at' === $column ) {
				$data[ $column ] = null === $fields[ $column ] ? null : (string) $fields[ $column ];
			} else {
				$data[ $column ] = substr( (string) $fields[ $column ], 0, 20 );
			}
		}
		if ( empty( $data ) ) {
			return true;
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Updates this plugin's own proposal row.
		$updated = $wpdb->update( $this->table(), $data, array( 'id' => (int) $id ) );
		return false !== $updated;
	}

	/**
	 * Fetch one proposal.
	 *
	 * @param int $id ID.
	 * @return array<string,mixed>|null
	 */
	public function get( $id ) {
		global $wpdb;
		$table = $this->table();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Reads one of this plugin's proposal rows.
		$row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id = %d', $table, (int) $id ), ARRAY_A );
		return is_array( $row ) ? $this->decode( $row ) : null;
	}

	/**
	 * List proposals, newest first.
	 *
	 * @param string $status   Status filter, or empty for all.
	 * @param int    $limit    Limit.
	 * @param int    $offset   Offset.
	 * @param int    $chat_id  Optional chat filter.
	 * @return array<int,array<string,mixed>>
	 */
	public function listing( $status = '', $limit = 50, $offset = 0, $chat_id = 0 ) {
		global $wpdb;
		$table   = $this->table();
		$limit   = max( 1, min( 200, (int) $limit ) );
		$offset  = max( 0, (int) $offset );
		$status  = (string) $status;
		$chat_id = (int) $chat_id;
		if ( '' !== $status && $chat_id > 0 ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Lists this plugin's own proposals on the Proposals tab.
			$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i WHERE status = %s AND source_chat = %d ORDER BY id DESC LIMIT %d OFFSET %d', $table, $status, $chat_id, $limit, $offset ), ARRAY_A );
		} elseif ( '' !== $status ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Lists this plugin's own proposals on the Proposals tab.
			$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i WHERE status = %s ORDER BY id DESC LIMIT %d OFFSET %d', $table, $status, $limit, $offset ), ARRAY_A );
		} elseif ( $chat_id > 0 ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Lists this plugin's own proposals for one chat.
			$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i WHERE source_chat = %d ORDER BY id DESC LIMIT %d OFFSET %d', $table, $chat_id, $limit, $offset ), ARRAY_A );
		} else {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Lists this plugin's own proposals on the Proposals tab.
			$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i ORDER BY id DESC LIMIT %d OFFSET %d', $table, $limit, $offset ), ARRAY_A );
		}
		$out = array();
		if ( is_array( $rows ) ) {
			foreach ( $rows as $row ) {
				$decoded = $this->decode( $row );
				if ( null !== $decoded ) {
					$out[] = $decoded;
				}
			}
		}
		return $out;
	}

	/**
	 * Count proposals by status.
	 *
	 * @param string $status Status, or empty for all.
	 * @return int
	 */
	public function count( $status = '' ) {
		global $wpdb;
		$table = $this->table();
		if ( '' === (string) $status ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Counts this plugin's own proposals.
			return (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i', $table ) );
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Counts this plugin's own pending proposals for the tab badge.
		return (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE status = %s', $table, (string) $status ) );
	}

	/**
	 * Decode a row.
	 *
	 * @param array<string,mixed> $row Row.
	 * @return array<string,mixed>
	 */
	private function decode( array $row ) {
		$before = json_decode( (string) $row['before_json'], true );
		$after  = json_decode( (string) $row['after_json'], true );
		$undo   = json_decode( (string) $row['undo_json'], true );
		return array(
			'id'             => (int) $row['id'],
			'ability'        => (string) $row['ability'],
			'target_type'    => (string) $row['target_type'],
			'target_id'      => (int) $row['target_id'],
			'before'         => is_array( $before ) ? $before : array(),
			'after'          => is_array( $after ) ? $after : array(),
			'target_hash'    => (string) $row['target_hash'],
			'status'         => (string) $row['status'],
			'source_chat'    => (int) $row['source_chat'],
			'source_message' => (int) $row['source_message'],
			'created_by'     => (int) $row['created_by'],
			'created_at'     => (string) $row['created_at'],
			'approved_by'    => (int) $row['approved_by'],
			'approved_at'    => isset( $row['approved_at'] ) ? (string) $row['approved_at'] : '',
			'undo'           => is_array( $undo ) ? $undo : array(),
			'error'          => (string) $row['error'],
		);
	}
}
