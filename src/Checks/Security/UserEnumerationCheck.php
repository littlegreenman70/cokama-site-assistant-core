<?php
/**
 * Usernames revealed to logged-out visitors.
 *
 * Ported from cokama-security-audit Checks/Access/UserEnumerationCheck.php.
 *
 * @package Cokama\SiteAssistant\Core\Checks\Security
 */

namespace Cokama\SiteAssistant\Core\Checks\Security;

use Cokama\SiteAssistant\Core\Checks\Security\Support\Probe;

/**
 * REST users endpoint and ?author=N redirects.
 */
final class UserEnumerationCheck extends SecurityBaseCheck {

	/** @return string */
	public function id() {
		return 'user_enumeration';
	}

	/** @return string */
	public function label() {
		return $this->config->i18n()->text( 'Usernames visible to visitors' );
	}

	/** @return array<int,\Cokama\SiteAssistant\Core\Finding> */
	public function run() {
		$i18n    = $this->config->i18n();
		$why     = $i18n->text( 'Bots collect usernames first, then try passwords against them. WordPress shows the login name of anyone who has published a post unless something hides it.' );
		$found   = array();
		$errors  = array();
		$checked = 0;

		$rest = Probe::fetch( add_query_arg( 'per_page', '5', rest_url( 'wp/v2/users' ) ) );
		if ( ! empty( $rest['reachable'] ) ) {
			++$checked;
			foreach ( self::slugs_from_rest( $rest['code'], $rest['body'] ) as $slug ) {
				$found[ $slug ] = $i18n->text( 'REST API' );
			}
		} else {
			$errors[] = (string) $rest['error'];
		}

		$author = Probe::fetch( add_query_arg( 'author', '1', home_url( '/' ) ) );
		if ( ! empty( $author['reachable'] ) ) {
			++$checked;
			$location = isset( $author['headers']['location'] ) ? (string) $author['headers']['location'] : '';
			$slug     = self::slug_from_author_redirect( $author['code'], $location );
			if ( '' !== $slug && ! isset( $found[ $slug ] ) ) {
				$found[ $slug ] = $i18n->text( 'Author archive link' );
			}
		} else {
			$errors[] = (string) $author['error'];
		}

		if ( 0 === $checked ) {
			return $this->finding(
				'info',
				sprintf(
					/* translators: %s: error message */
					$i18n->text( 'Could not test: the site could not request its own pages (%s).' ),
					implode( '; ', array_unique( $errors ) )
				),
				$why,
				$i18n->text( 'In a private browser window, open /wp-json/wp/v2/users on your site. If you see usernames ("slug"), follow the advice below.' )
			);
		}

		if ( ! empty( $found ) ) {
			// Never put usernames in the finding or evidence sent to the AI.
			$sources = array_values( array_unique( array_values( $found ) ) );
			return $this->finding(
				'recommended',
				$i18n->text( 'Logged-out visitors can see usernames on this site.' ),
				$why,
				$i18n->text( 'This is not a hole on its own, but it makes password guessing easier. Use strong passwords and two-factor login (see "Login protection"), and make sure each user\'s "Display name publicly as" is not their username. Many security plugins can also hide the users list from logged-out visitors.' ),
				array( 'evidence' => sprintf( '%d ' . $i18n->text( 'username(s) visible via: %s' ), count( $found ), implode( ', ', $sources ) ) )
			);
		}
		return array();
	}

	/**
	 * Usernames (slugs) in a /wp/v2/users response. Pure function.
	 *
	 * @param int    $code HTTP status.
	 * @param string $body Body prefix.
	 * @return array<int,string>
	 */
	public static function slugs_from_rest( $code, $body ) {
		if ( 200 !== (int) $code ) {
			return array();
		}
		$out  = array();
		$json = json_decode( (string) $body, true );
		if ( is_array( $json ) ) {
			foreach ( $json as $user ) {
				if ( is_array( $user ) && ! empty( $user['slug'] ) && is_string( $user['slug'] ) ) {
					$out[] = $user['slug'];
				}
			}
			return $out;
		}
		if ( preg_match_all( '/"slug"\s*:\s*"([^"\\\\]{1,60})"/', (string) $body, $m ) ) {
			$out = array_values( array_unique( $m[1] ) );
		}
		return $out;
	}

	/**
	 * Username revealed by a ?author=1 redirect. Pure function.
	 *
	 * @param int    $code     HTTP status.
	 * @param string $location Location header.
	 * @return string
	 */
	public static function slug_from_author_redirect( $code, $location ) {
		if ( (int) $code < 300 || (int) $code > 399 ) {
			return '';
		}
		if ( preg_match( '#/author/([^/?\#]+)#', (string) $location, $m ) ) {
			return rawurldecode( $m[1] );
		}
		return '';
	}
}
