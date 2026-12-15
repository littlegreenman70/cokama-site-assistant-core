<?php
/**
 * PHP version still getting security fixes.
 *
 * Ported from cokama-security-audit Checks/Software/PhpVersionCheck.php.
 *
 * @package Cokama\SiteAssistant\Core\Checks\Security
 */

namespace Cokama\SiteAssistant\Core\Checks\Security;

use Cokama\SiteAssistant\Core\Checks\Security\Support\PhpEol;

/**
 * PHP end-of-life.
 */
final class PhpVersionCheck extends SecurityBaseCheck {

	/** @return string */
	public function id() {
		return 'php_version';
	}

	/** @return string */
	public function label() {
		return $this->config->i18n()->text( 'PHP version' );
	}

	/** @return array<int,\Cokama\SiteAssistant\Core\Finding> */
	public function run() {
		$i18n    = $this->config->i18n();
		$version = PHP_VERSION;
		$status  = PhpEol::classify( $version );
		$why     = $i18n->text( 'PHP is the language WordPress runs on. Once a PHP version reaches end of life, newly found security holes in it are never fixed.' );
		$fix     = $i18n->text( 'Ask your host to move the site to a supported PHP version (8.3 or newer is a good target). Most hosts have a PHP switch in their control panel. Take a backup first.' );

		if ( 'critical' === $status ) {
			return $this->finding(
				'critical',
				/* translators: %s: PHP version */
				sprintf( $i18n->text( 'PHP %s no longer gets security fixes.' ), $version ),
				$why,
				$fix,
				array( 'evidence' => 'PHP ' . $version )
			);
		}
		if ( 'recommended' === $status ) {
			return $this->finding(
				'recommended',
				/* translators: %s: PHP version */
				sprintf( $i18n->text( 'PHP %s only gets security fixes now and will reach end of life soon.' ), $version ),
				$why,
				$fix,
				array( 'evidence' => 'PHP ' . $version )
			);
		}
		return array();
	}
}
