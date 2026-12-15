<?php
/**
 * Administrator accounts with guessable usernames.
 *
 * Ported from cokama-security-audit Checks/Access/AdminUsernameCheck.php.
 *
 * @package Cokama\SiteAssistant\Core\Checks\Security
 */

namespace Cokama\SiteAssistant\Core\Checks\Security;

/**
 * "admin", "administrator", the site name, etc.
 */
final class AdminUsernameCheck extends SecurityBaseCheck {

	const GUESSABLE = array( 'admin', 'administrator', 'root', 'test', 'demo', 'webmaster', 'wpadmin', 'user', 'manager', 'adm' );

	/** @return string */
	public function id() {
		return 'admin_username';
	}

	/** @return string */
	public function label() {
		return $this->config->i18n()->text( 'Administrator usernames' );
	}

	/** @return array<int,\Cokama\SiteAssistant\Core\Finding> */
	public function run() {
		$i18n   = $this->config->i18n();
		$admins = get_users(
			array(
				'role'   => 'administrator',
				'fields' => array( 'user_login' ),
				'number' => 200,
			)
		);
		$logins = array();
		foreach ( $admins as $admin ) {
			$logins[] = (string) $admin->user_login;
		}
		$host  = (string) wp_parse_url( home_url(), PHP_URL_HOST );
		$risky = self::guessable( $logins, $host );
		$count = count( $logins );
		$why   = $i18n->text( 'Bots try thousands of passwords against usernames like "admin" every day. A guessable username means they only have to find the password.' );

		if ( ! empty( $risky ) ) {
			return $this->finding(
				'recommended',
				sprintf(
					/* translators: %d: number of accounts */
					$i18n->text_n( '%d administrator has a username that is easy to guess.', '%d administrators have usernames that are easy to guess.', count( $risky ) ),
					count( $risky )
				),
				$why,
				$i18n->text( 'Create a new administrator with a less obvious username and a strong password, log in as it, then delete the old account and choose "Attribute all content to" the new one. Usernames cannot be changed directly.' ),
				array( 'evidence' => sprintf( '%d ' . $i18n->text( 'administrator account(s) with a guessable username' ), count( $risky ) ) )
			);
		}

		$text = sprintf(
			/* translators: %d: number of administrators */
			$i18n->text_n( 'No guessable administrator usernames. This site has %d administrator.', 'No guessable administrator usernames. This site has %d administrators.', $count ),
			$count
		);
		if ( $count > 5 ) {
			return $this->finding(
				'info',
				$text,
				$why,
				$i18n->text( 'Every administrator is a way in. Check that each one still needs full access, and lower the others to Editor.' )
			);
		}
		return array();
	}

	/**
	 * Logins that are easy to guess. Pure function.
	 *
	 * @param array<int,string> $logins Administrator logins.
	 * @param string            $host   Site host name.
	 * @return array<int,string>
	 */
	public static function guessable( array $logins, $host = '' ) {
		$host_words = array();
		$host       = strtolower( (string) preg_replace( '/^www\./', '', (string) $host ) );
		if ( '' !== $host ) {
			$host_words[] = $host;
			$parts        = explode( '.', $host );
			if ( '' !== $parts[0] ) {
				$host_words[] = $parts[0];
			}
		}
		$out = array();
		foreach ( $logins as $login ) {
			$lower = strtolower( (string) $login );
			if ( in_array( $lower, self::GUESSABLE, true ) || in_array( $lower, $host_words, true ) ) {
				$out[] = (string) $login;
			}
		}
		return $out;
	}
}
