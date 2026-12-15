<?php
/**
 * The "Use at your own peril" disclaimer and acceptance gate.
 *
 * @package Cokama\SiteAssistant\Core
 */

namespace Cokama\SiteAssistant\Core;

/**
 * Disclaimer text and per-user acceptance. There are deliberately no filters
 * or settings here: the text cannot be hidden, shortened or switched off.
 */
final class Disclaimer {

	/**
	 * Short always-visible text.
	 *
	 * @param Config $config Config.
	 * @return string
	 */
	public static function short_text( Config $config ) {
		return $config->i18n()->text( '⚠ Use at your own peril. AI can be wrong. Check every finding yourself. Keep your own backups.' );
	}

	/**
	 * Full disclaimer text.
	 *
	 * @param Config $config Config.
	 * @return string
	 */
	public static function full_text( Config $config ) {
		$text  = $config->i18n()->text( 'Use at your own peril. Cokama Site Assistant uses AI to explain the results of automatic checks. AI can be wrong, and automatic checks can\'t find every problem. Nothing in a report is a guarantee that your site is safe. Check every finding yourself, keep your own backups, and ask a developer before acting on anything you\'re unsure about. You use this plugin and its reports at your own risk.' );
		$extra = (string) $config->disclaimer_extra();
		return '' === $extra ? $text : $text . ' ' . $extra;
	}

	/**
	 * User meta key.
	 *
	 * @param Config $config Config.
	 * @return string
	 */
	public static function meta_key( Config $config ) {
		return $config->prefix() . '_disclaimer';
	}

	/**
	 * Whether the user accepted the current disclaimer version.
	 *
	 * @param int    $user_id User ID.
	 * @param Config $config  Config.
	 * @return bool
	 */
	public static function is_accepted( $user_id, Config $config ) {
		$user_id = (int) $user_id;
		if ( $user_id <= 0 ) {
			return false;
		}
		$stored = get_user_meta( $user_id, self::meta_key( $config ), true );
		if ( ! is_array( $stored ) ) {
			return false;
		}
		return isset( $stored['version'], $stored['time'] )
			&& (string) $stored['version'] === $config->disclaimer_version()
			&& (int) $stored['time'] > 0;
	}

	/**
	 * Record acceptance for a user.
	 *
	 * @param int    $user_id User ID.
	 * @param Config $config  Config.
	 * @param int    $time    Optional timestamp for tests.
	 * @return void
	 */
	public static function accept( $user_id, Config $config, $time = null ) {
		$time = null === $time ? time() : (int) $time;
		update_user_meta(
			(int) $user_id,
			self::meta_key( $config ),
			array(
				'version' => $config->disclaimer_version(),
				'time'    => $time,
			)
		);
	}
}
