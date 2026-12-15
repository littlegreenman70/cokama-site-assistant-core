<?php
/**
 * Redaction applied before anything is sent to the AI.
 *
 * @package Cokama\SiteAssistant\Core
 */

namespace Cokama\SiteAssistant\Core;

/**
 * Removes usernames, emails, IP addresses, keys, database details and raw
 * file contents from text before it leaves the site.
 */
final class Redactor {

	/**
	 * Maximum length of an evidence string sent to the AI.
	 */
	const EVIDENCE_LIMIT = 300;

	/**
	 * Redact free text.
	 *
	 * @param string            $text    Input text.
	 * @param array<int,string> $secrets Extra literal secrets to remove.
	 * @param string            $abspath Site root for relative paths.
	 * @return string
	 */
	public static function text( $text, array $secrets = array(), $abspath = '' ) {
		$out = (string) $text;

		// Explicit secret values (keys, salts, database passwords).
		foreach ( $secrets as $secret ) {
			$secret = (string) $secret;
			if ( '' !== $secret && strlen( $secret ) >= 4 ) {
				$out = str_replace( $secret, '[redacted]', $out );
			}
		}

		// Absolute site paths become relative to ABSPATH.
		if ( '' !== $abspath ) {
			$base = rtrim( str_replace( '\\', '/', $abspath ), '/' ) . '/';
			$out  = str_replace( array( $base, str_replace( '/', '\\', $base ) ), '', $out );
		}

		// Email addresses.
		$out = (string) preg_replace( '/[A-Z0-9._%+\-]+@[A-Z0-9.\-]+\.[A-Z]{2,}/i', '[email]', $out );

		// IPv4 and IPv6 addresses (not inside version numbers).
		$out = (string) preg_replace( '/\b(?:\d{1,3}\.){3}\d{1,3}\b/', '[ip]', $out );
		$out = (string) preg_replace( '/\b(?:[0-9a-f]{1,4}:){2,7}[0-9a-f]{1,4}\b/i', '[ip]', $out );

		// Pattern like define( 'AUTH_KEY', 'value' ).
		$out = (string) preg_replace( '/define\s*\(\s*([\'"][A-Z0-9_]*(?:KEY|SALT)[\'"]\s*,\s*)[\'"][^\'"]*[\'"]\s*\)/i', 'define( $1\'[redacted]\' )', $out );

		// Password / DB name style assignments.
		$out = (string) preg_replace( '/\b(DB_PASSWORD|DB_NAME|DB_USER|password|passwd|pwd|secret|api[_-]?key)\b(\s*[=:]\s*)([^\s,;]+)/i', '$1$2[redacted]', $out );

		// Long random-looking tokens.
		$out = (string) preg_replace( '/\b[A-Za-z0-9+\/]{40,}={0,2}\b/', '[redacted]', $out );

		// Script/style and control characters.
		$out = wp_strip_all_tags( $out );
		$out = (string) preg_replace( '/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]+/', ' ', $out );
		$out = (string) preg_replace( '/\s+/', ' ', $out );
		return trim( $out );
	}

	/**
	 * Relative path from ABSPATH. Absolute paths never reach the AI.
	 *
	 * @param string $path    Absolute path.
	 * @param string $abspath Site root.
	 * @return string
	 */
	public static function relative_path( $path, $abspath ) {
		$path = str_replace( '\\', '/', (string) $path );
		$base = rtrim( str_replace( '\\', '/', (string) $abspath ), '/' ) . '/';
		if ( '' !== $base && 0 === strpos( $path, $base ) ) {
			return substr( $path, strlen( $base ) );
		}
		$path = ltrim( $path, '/' );
		$pos  = strpos( $path, 'wp-content/' );
		if ( false !== $pos ) {
			return substr( $path, $pos );
		}
		return basename( $path );
	}

	/**
	 * Admin account label with no username or email.
	 *
	 * @param int      $user_id  User ID.
	 * @param int      $created  Registration timestamp.
	 * @param int|null $now      Current timestamp.
	 * @param Config   $config   Config for translations.
	 * @return string
	 */
	public static function admin_label( $user_id, $created, $now, Config $config ) {
		$now  = null === $now ? time() : (int) $now;
		$days = (int) floor( max( 0, $now - (int) $created ) / 86400 );
		$i18n = $config->i18n();
		if ( $days <= 0 ) {
			$when = $i18n->text( 'today' );
		} elseif ( 1 === $days ) {
			$when = $i18n->text( '1 day ago' );
		} else {
			$when = sprintf(
				/* translators: %d: number of days */
				$i18n->text( '%d days ago' ),
				$days
			);
		}
		return sprintf(
			/* translators: 1: account number, 2: created time, e.g. "2 days ago" */
			$i18n->text( 'Administrator #%1$d (created %2$s)' ),
			(int) $user_id,
			$when
		);
	}

	/**
	 * Limit and clean an evidence string for the AI.
	 *
	 * @param string $text    Evidence.
	 * @param Config $config  Config.
	 * @param string $abspath Site root.
	 * @return string
	 */
	public static function evidence( $text, Config $config, $abspath = '' ) {
		$clean = self::text( $text, array(), $abspath );
		if ( strlen( $clean ) <= self::EVIDENCE_LIMIT ) {
			return $clean;
		}
		return rtrim( substr( $clean, 0, self::EVIDENCE_LIMIT - 1 ) ) . '…';
	}
}
