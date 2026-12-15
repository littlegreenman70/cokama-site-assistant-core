<?php
/**
 * Default database table prefix (info only).
 *
 * New check for Cokama Site Assistant.
 *
 * @package Cokama\SiteAssistant\Core\Checks\Security
 */

namespace Cokama\SiteAssistant\Core\Checks\Security;

/**
 * Reports the default wp_ table prefix as information only.
 */
final class DatabasePrefixCheck extends SecurityBaseCheck {

	/** @return string */
	public function id() {
		return 'database_prefix';
	}

	/** @return string */
	public function label() {
		return $this->config->i18n()->text( 'Database table prefix' );
	}

	/** @return array<int,\Cokama\SiteAssistant\Core\Finding> */
	public function run() {
		global $wpdb;
		$i18n   = $this->config->i18n();
		$prefix = is_object( $wpdb ) && isset( $wpdb->prefix ) ? (string) $wpdb->prefix : '';
		if ( 'wp_' !== $prefix ) {
			return array();
		}
		return $this->finding(
			'info',
			$i18n->text( 'The database tables use the default prefix wp_.' ),
			$i18n->text( 'The default prefix is the first thing automated attacks try when guessing table names. Many plugins still work with a changed prefix, but some assume wp_.' ),
			$i18n->text( 'Changing the prefix on a live site needs a developer and a backup. It is optional, not urgent.' ),
			array( 'evidence' => 'Default table prefix in use' )
		);
	}
}
