<?php
/**
 * Two-factor login / login attempt limits.
 *
 * Ported from cokama-security-audit Checks/Access/LoginProtectionCheck.php.
 *
 * @package Cokama\SiteAssistant\Core\Checks\Security
 */

namespace Cokama\SiteAssistant\Core\Checks\Security;

/**
 * Looks for well-known plugins that add 2FA or limit login attempts.
 */
final class LoginProtectionCheck extends SecurityBaseCheck {

	const KNOWN = array(
		'two-factor'                          => 'Two Factor',
		'wp-2fa'                              => 'WP 2FA',
		'wordfence'                           => 'Wordfence',
		'wordfence-login-security'            => 'Wordfence Login Security',
		'better-wp-security'                  => 'Solid Security',
		'ithemes-security-pro'                => 'Solid Security Pro',
		'limit-login-attempts-reloaded'       => 'Limit Login Attempts Reloaded',
		'loginizer'                           => 'Loginizer',
		'all-in-one-wp-security-and-firewall' => 'All-In-One Security',
		'wp-cerber'                           => 'WP Cerber',
		'wp-simple-firewall'                  => 'Shield Security',
		'google-authenticator'                => 'Google Authenticator',
		'miniorange-2-factor-authentication'  => 'miniOrange 2FA',
		'two-factor-authentication'           => 'Two Factor Authentication',
		'login-lockdown'                      => 'Login Lockdown',
		'wps-limit-login'                     => 'WPS Limit Login',
		'really-simple-ssl'                   => 'Really Simple Security',
		'sucuri-scanner'                      => 'Sucuri Security',
		'jetpack-protect'                     => 'Jetpack Protect',
		'defender-security'                   => 'Defender Security',
		'cleantalk-spam-protect'              => 'CleanTalk',
		'secupress'                           => 'SecuPress',
		'aios-pro'                            => 'All-In-One Security Premium',
	);

	/** @return string */
	public function id() {
		return 'login_protection';
	}

	/** @return string */
	public function label() {
		return $this->config->i18n()->text( 'Login protection' );
	}

	/** @return array<int,\Cokama\SiteAssistant\Core\Finding> */
	public function run() {
		$i18n  = $this->config->i18n();
		$known = self::KNOWN;
		$found = self::detect( $this->active_plugin_files(), $known );
		$why   = $i18n->text( 'Stolen or guessed passwords are the most common way WordPress sites get taken over. Two-factor login (a code from your phone) or a limit on failed attempts stops almost all of it.' );
		if ( ! empty( $found ) ) {
			return array();
		}
		return $this->finding(
			'recommended',
			$i18n->text( 'No two-factor login or login-limit plugin was found. (Protection set up at your host or in a plugin we do not recognise will not show here.)' ),
			$why,
			$i18n->text( 'Install a free two-factor plugin such as "Two Factor" (maintained by WordPress contributors) and turn it on for every administrator. If you only want a limit on failed logins, "Limit Login Attempts Reloaded" is a popular free choice.' )
		);
	}

	/**
	 * Names of known protection plugins among active plugin files. Pure.
	 *
	 * @param array<int,string>    $active Plugin files (folder/file.php).
	 * @param array<string,string> $known  Folder => name.
	 * @return array<int,string>
	 */
	public static function detect( array $active, array $known ) {
		$out = array();
		foreach ( $active as $file ) {
			$folder = strtolower( (string) strtok( (string) $file, '/' ) );
			if ( isset( $known[ $folder ] ) ) {
				$out[] = (string) $known[ $folder ];
			}
		}
		return array_values( array_unique( $out ) );
	}

	/**
	 * Active plugin files, including network-activated ones.
	 *
	 * @return array<int,string>
	 */
	private function active_plugin_files() {
		$active = (array) get_option( 'active_plugins', array() );
		if ( is_multisite() ) {
			$network = (array) get_site_option( 'active_sitewide_plugins', array() );
			$active  = array_merge( $active, array_keys( $network ) );
		}
		return array_values( array_map( 'strval', $active ) );
	}
}
