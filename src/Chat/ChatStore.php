<?php
/**
 * Chats and messages tables, always per user.
 *
 * @package Cokama\SiteAssistant\Core\Chat
 */

namespace Cokama\SiteAssistant\Core\Chat;

use Cokama\SiteAssistant\Core\Config;

/**
 * Users only ever see and delete their own chats.
 */
final class ChatStore {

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
	 * Chats table name.
	 *
	 * @return string
	 */
	public function chats_table() {
		return $this->config->table_name( 'chats' );
	}

	/**
	 * Messages table name.
	 *
	 * @return string
	 */
	public function messages_table() {
		return $this->config->table_name( 'messages' );
	}

	/**
	 * Create both tables.
	 *
	 * @return void
	 */
	public function install() {
		global $wpdb;
		if ( ! function_exists( 'dbDelta' ) ) {
			require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		}
		$charset  = $wpdb->get_charset_collate();
		$chats    = $this->chats_table();
		$messages = $this->messages_table();
		$sql1     = "CREATE TABLE {$chats} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			user_id bigint(20) unsigned NOT NULL DEFAULT 0,
			title varchar(200) NOT NULL DEFAULT '',
			created_at datetime NOT NULL,
			updated_at datetime NOT NULL,
			PRIMARY KEY  (id),
			KEY user_id (user_id)
		) {$charset};";
		$sql2     = "CREATE TABLE {$messages} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			chat_id bigint(20) unsigned NOT NULL DEFAULT 0,
			user_id bigint(20) unsigned NOT NULL DEFAULT 0,
			role varchar(16) NOT NULL DEFAULT 'user',
			content longtext NULL,
			tokens_in int(10) unsigned NOT NULL DEFAULT 0,
			tokens_out int(10) unsigned NOT NULL DEFAULT 0,
			tokens_estimated tinyint(1) NOT NULL DEFAULT 0,
			provider varchar(100) NOT NULL DEFAULT '',
			model varchar(100) NOT NULL DEFAULT '',
			disclaimer_version varchar(20) NOT NULL DEFAULT '',
			created_at datetime NOT NULL,
			PRIMARY KEY  (id),
			KEY chat_id (chat_id),
			KEY user_id (user_id)
		) {$charset};";
		dbDelta( $sql1 );
		dbDelta( $sql2 );
	}

	/**
	 * Create a chat for a user.
	 *
	 * @param int    $user_id User ID.
	 * @param string $title   Title.
	 * @return int Chat ID, or 0 on failure.
	 */
	public function create_chat( $user_id, $title ) {
		global $wpdb;
		$now = gmdate( 'Y-m-d H:i:s' );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- Inserts one row into this plugin's own chats table.
		$inserted = $wpdb->insert(
			$this->chats_table(),
			array(
				'user_id'    => (int) $user_id,
				'title'      => substr( (string) $title, 0, 200 ),
				'created_at' => $now,
				'updated_at' => $now,
			)
		);
		return false === $inserted ? 0 : (int) $wpdb->insert_id;
	}

	/**
	 * Fetch one chat only when it belongs to the user.
	 *
	 * @param int $chat_id Chat ID.
	 * @param int $user_id User ID.
	 * @return array<string,mixed>|null
	 */
	public function get_chat( $chat_id, $user_id ) {
		global $wpdb;
		$table = $this->chats_table();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Reads one of this user's own chats.
		$row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id = %d AND user_id = %d', $table, (int) $chat_id, (int) $user_id ), ARRAY_A );
		return is_array( $row ) ? $row : null;
	}

	/**
	 * List a user's chats, newest first.
	 *
	 * @param int $user_id User ID.
	 * @param int $limit   Limit.
	 * @return array<int,array<string,mixed>>
	 */
	public function list_chats( $user_id, $limit = 50 ) {
		global $wpdb;
		$table = $this->chats_table();
		$limit = max( 1, min( 100, (int) $limit ) );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Lists this user's own chats.
		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i WHERE user_id = %d ORDER BY updated_at DESC, id DESC LIMIT %d', $table, (int) $user_id, $limit ), ARRAY_A );
		return is_array( $rows ) ? $rows : array();
	}

	/**
	 * Touch updated_at after a message.
	 *
	 * @param int $chat_id Chat ID.
	 * @return void
	 */
	public function touch_chat( $chat_id ) {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Updates the timestamp of this plugin's own chat row.
		$wpdb->update( $this->chats_table(), array( 'updated_at' => gmdate( 'Y-m-d H:i:s' ) ), array( 'id' => (int) $chat_id ) );
	}

	/**
	 * Delete a chat and its messages, only when it belongs to the user.
	 *
	 * @param int $chat_id Chat ID.
	 * @param int $user_id User ID.
	 * @return bool
	 */
	public function delete_chat( $chat_id, $user_id ) {
		global $wpdb;
		$chat = $this->get_chat( $chat_id, $user_id );
		if ( null === $chat ) {
			return false;
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Deletes rows from this plugin's own messages table for the user's chat.
		$wpdb->delete(
			$this->messages_table(),
			array(
				'chat_id' => (int) $chat_id,
				'user_id' => (int) $user_id,
			),
			array( '%d', '%d' )
		);
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Deletes this user's own chat row.
		$deleted = $wpdb->delete(
			$this->chats_table(),
			array(
				'id'      => (int) $chat_id,
				'user_id' => (int) $user_id,
			),
			array( '%d', '%d' )
		);
		return false !== $deleted;
	}

	/**
	 * Add one message.
	 *
	 * @param array<string,mixed> $row Row.
	 * @return int Message ID, or 0 on failure.
	 */
	public function add_message( array $row ) {
		global $wpdb;
		$data = array(
			'chat_id'            => isset( $row['chat_id'] ) ? (int) $row['chat_id'] : 0,
			'user_id'            => isset( $row['user_id'] ) ? (int) $row['user_id'] : 0,
			'role'               => 'assistant' === ( isset( $row['role'] ) ? (string) $row['role'] : '' ) ? 'assistant' : 'user',
			'content'            => isset( $row['content'] ) ? (string) $row['content'] : '',
			'tokens_in'          => isset( $row['tokens_in'] ) ? max( 0, (int) $row['tokens_in'] ) : 0,
			'tokens_out'         => isset( $row['tokens_out'] ) ? max( 0, (int) $row['tokens_out'] ) : 0,
			'tokens_estimated'   => ! empty( $row['tokens_estimated'] ) ? 1 : 0,
			'provider'           => substr( (string) ( isset( $row['provider'] ) ? $row['provider'] : '' ), 0, 100 ),
			'model'              => substr( (string) ( isset( $row['model'] ) ? $row['model'] : '' ), 0, 100 ),
			'disclaimer_version' => substr( (string) ( isset( $row['disclaimer_version'] ) ? $row['disclaimer_version'] : '' ), 0, 20 ),
			'created_at'         => gmdate( 'Y-m-d H:i:s' ),
		);
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- Inserts one row into this plugin's own messages table.
		$inserted = $wpdb->insert( $this->messages_table(), $data );
		return false === $inserted ? 0 : (int) $wpdb->insert_id;
	}

	/**
	 * Recent messages of a user's chat, oldest first.
	 *
	 * @param int $chat_id Chat ID.
	 * @param int $user_id User ID.
	 * @param int $limit   Maximum messages.
	 * @return array<int,array<string,mixed>>
	 */
	public function messages( $chat_id, $user_id, $limit = 20 ) {
		global $wpdb;
		$table = $this->messages_table();
		$limit = max( 1, min( 200, (int) $limit ) );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Reads this user's own chat messages.
		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i WHERE chat_id = %d AND user_id = %d ORDER BY id DESC LIMIT %d', $table, (int) $chat_id, (int) $user_id, $limit ), ARRAY_A );
		if ( ! is_array( $rows ) ) {
			return array();
		}
		return array_reverse( $rows );
	}
}
