<?php
/**
 * Public readme.html file.
 *
 * Ported pattern from cokama-security-audit exposure checks, with the
 * readme.html probe added for this plugin.
 *
 * @package Cokama\SiteAssistant\Core\Checks\Security
 */

namespace Cokama\SiteAssistant\Core\Checks\Security;

use Cokama\SiteAssistant\Core\Checks\Security\Support\Probe;

/**
 * Checks whether /readme.html is publicly reachable.
 */
final class ReadmeFileCheck extends SecurityBaseCheck {

	/** @return string */
	public function id() {
		return 'readme_html';
	}

	/** @return string */
	public function label() {
		return $this->config->i18n()->text( 'WordPress readme.html file' );
	}

	/** @return array<int,\Cokama\SiteAssistant\Core\Finding> */
	public function run() {
		$i18n     = $this->config->i18n();
		$why      = $i18n->text( 'readme.html is harmless on its own, but it shows the WordPress version to bots and invites them to look for old versions.' );
		$fix      = $i18n->text( 'Delete readme.html from the website folder after each update, or block it in your web server configuration.' );
		$response = Probe::fetch( home_url( '/readme.html' ) );
		if ( empty( $response['reachable'] ) ) {
			return $this->finding(
				'info',
				sprintf(
					/* translators: %s: error message */
					$i18n->text( 'Could not test: the site could not request its own pages (%s).' ),
					(string) $response['error']
				),
				$why,
				$fix
			);
		}
		if ( Probe::is_ok( $response ) && false !== stripos( (string) $response['body'], 'WordPress' ) && strlen( trim( (string) $response['body'] ) ) > 200 ) {
			return $this->finding(
				'low',
				$i18n->text( 'readme.html is reachable at the site address. It shows the WordPress version.' ),
				$why,
				$fix,
				array( 'evidence' => 'readme.html reachable' )
			);
		}
		return array();
	}
}
