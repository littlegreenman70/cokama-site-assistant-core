<?php
/**
 * Site served over HTTPS.
 *
 * Ported from cokama-security-audit Checks/Config/HttpsCheck.php.
 *
 * @package Cokama\SiteAssistant\Core\Checks\Security
 */

namespace Cokama\SiteAssistant\Core\Checks\Security;

/**
 * Home / site URL scheme.
 */
final class HttpsCheck extends SecurityBaseCheck {

	/** @return string */
	public function id() {
		return 'https';
	}

	/** @return string */
	public function label() {
		return $this->config->i18n()->text( 'HTTPS' );
	}

	/** @return array<int,\Cokama\SiteAssistant\Core\Finding> */
	public function run() {
		$i18n = $this->config->i18n();
		$home = 'https' === wp_parse_url( home_url(), PHP_URL_SCHEME );
		$site = 'https' === wp_parse_url( site_url(), PHP_URL_SCHEME );
		$why  = $i18n->text( 'Without HTTPS, passwords and login cookies travel unencrypted. Anyone on the same Wi-Fi or network path can read them.' );
		if ( $home && $site ) {
			return array();
		}
		$fix = $i18n->text( 'Ask your host for a free SSL certificate (most offer Let\'s Encrypt), then change both addresses under Settings > General to start with https://. Take a backup first.' );
		if ( $this->is_dev_environment() ) {
			return $this->finding( 'info', $i18n->text( 'This local or development copy does not use HTTPS. That is fine here, but the live site must.' ), $why, $fix );
		}
		return $this->finding(
			'critical',
			$i18n->text( 'The site address does not use HTTPS, so logins are sent unencrypted.' ),
			$why,
			$fix,
			array( 'evidence' => 'Site URL scheme is not https' )
		);
	}
}
