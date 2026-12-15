<?php
/**
 * Where wp-config.php lives.
 *
 * New check for Cokama Site Assistant; the permission check is ported from
 * cokama-security-audit.
 *
 * @package Cokama\SiteAssistant\Core\Checks\Security
 */

namespace Cokama\SiteAssistant\Core\Checks\Security;

/**
 * wp-config.php above the web root is a little better than inside it.
 */
final class WpConfigLocationCheck extends SecurityBaseCheck {

	/** @return string */
	public function id() {
		return 'wp_config_location';
	}

	/** @return string */
	public function label() {
		return $this->config->i18n()->text( 'wp-config.php location' );
	}

	/** @return array<int,\Cokama\SiteAssistant\Core\Finding> */
	public function run() {
		$i18n = $this->config->i18n();
		$root = untrailingslashit( wp_normalize_path( ABSPATH ) );
		$why  = $i18n->text( 'wp-config.php holds the database password and security keys. Keeping it one folder above the website means the web server is less likely to serve it as text if PHP stops working.' );
		$fix  = $i18n->text( 'If your host allows it, move wp-config.php one folder above the WordPress folder (WordPress checks there too). Take a backup first and ask your host if unsure.' );

		if ( file_exists( $root . '/wp-config.php' ) ) {
			return $this->finding(
				'info',
				$i18n->text( 'wp-config.php sits inside the website folder. That is normal for WordPress; moving it one level above adds a little protection.' ),
				$why,
				$fix
			);
		}
		$parent = dirname( $root ) . '/wp-config.php';
		if ( @file_exists( $parent ) && ! @file_exists( dirname( $root ) . '/wp-settings.php' ) ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- open_basedir may forbid the parent folder.
			return array();
		}
		return $this->finding(
			'info',
			$i18n->text( 'wp-config.php was not found in the usual places, so its location could not be checked.' ),
			$why,
			$this->no_action()
		);
	}
}
