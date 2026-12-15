<?php
/**
 * Folder listings switched on.
 *
 * Ported from cokama-security-audit Checks/Config/DirectoryListingCheck.php.
 *
 * @package Cokama\SiteAssistant\Core\Checks\Security
 */

namespace Cokama\SiteAssistant\Core\Checks\Security;

use Cokama\SiteAssistant\Core\Checks\Security\Support\Probe;

/**
 * Requests the uploads folder and looks for an "Index of" page.
 */
final class DirectoryListingCheck extends SecurityBaseCheck {

	/** @return string */
	public function id() {
		return 'directory_listing';
	}

	/** @return string */
	public function label() {
		return $this->config->i18n()->text( 'Folder listings' );
	}

	/** @return array<int,\Cokama\SiteAssistant\Core\Finding> */
	public function run() {
		$i18n = $this->config->i18n();
		$why  = $i18n->text( 'When folder listings are on, anyone can browse a list of every file in a folder, including private uploads, invoices and forgotten backups.' );
		$fix  = $i18n->text( 'Turn off directory indexes on the server. For Apache add "Options -Indexes" to the .htaccess file in the website folder; on Nginx make sure "autoindex" is off. Your host can do this for you.' );

		$uploads = wp_get_upload_dir();
		$urls    = array();
		if ( empty( $uploads['error'] ) && ! empty( $uploads['baseurl'] ) ) {
			$urls[] = trailingslashit( (string) $uploads['baseurl'] );
		}
		$urls[] = trailingslashit( includes_url() ) . 'css/';

		$listed = array();
		$error  = '';
		foreach ( $urls as $url ) {
			$response = Probe::fetch( $url );
			if ( empty( $response['reachable'] ) ) {
				$error = (string) $response['error'];
				continue;
			}
			if ( Probe::is_ok( $response ) && self::is_listing( $response['body'] ) ) {
				$listed[] = array(
					'relative' => (string) wp_parse_url( $url, PHP_URL_PATH ),
					'kind'     => $i18n->text( 'Listing visible' ),
				);
			}
		}

		if ( ! empty( $listed ) ) {
			return $this->finding(
				'recommended',
				$i18n->text( 'Folder listings are switched on: visiting a folder address shows a list of every file in it.' ),
				$why,
				$fix,
				array( 'matches' => $listed )
			);
		}
		if ( '' !== $error ) {
			return $this->finding(
				'info',
				sprintf(
					/* translators: %s: error message */
					$i18n->text( 'Could not test: the site could not request its own pages (%s).' ),
					$error
				),
				$why,
				$i18n->text( 'Open your uploads folder address (for example /wp-content/uploads/) in a private browser window. If you see a list of files, follow the fix below.' ) . ' ' . $fix
			);
		}
		return array();
	}

	/**
	 * Whether a page body is an auto-generated folder index. Pure function.
	 *
	 * @param string $body Body prefix.
	 * @return bool
	 */
	public static function is_listing( $body ) {
		return 1 === preg_match( '/<title>\s*(Index of|Directory listing for)\s/i', (string) $body )
			|| 1 === preg_match( '/<h1>\s*Index of\s+\//i', (string) $body );
	}
}
