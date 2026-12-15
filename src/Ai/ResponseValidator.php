<?php
/**
 * Strict validation of the untrusted AI JSON reply.
 *
 * @package Cokama\SiteAssistant\Core\Ai
 */

namespace Cokama\SiteAssistant\Core\Ai;

/**
 * Validates the AI reply against the schema and limits every string.
 */
final class ResponseValidator {

	/**
	 * Maximum words per explanation or action.
	 */
	const MAX_WORDS = 80;

	/**
	 * Maximum summary characters.
	 */
	const MAX_SUMMARY = 2000;

	/**
	 * Decode and validate the reply text.
	 *
	 * @param string $text Raw AI text.
	 * @return array{summary:string,overall:string,findings:array<string,array{plain_explanation:string,what_to_do:string}>}|null
	 */
	public static function from_text( $text ) {
		$text = trim( (string) $text );
		// Tolerate a single fenced code block around JSON.
		if ( preg_match( '/^```(?:json)?\s*(.*?)\s*```$/is', $text, $match ) ) {
			$text = $match[1];
		}
		$decoded = json_decode( $text, true );
		if ( ! is_array( $decoded ) ) {
			return null;
		}
		return self::validate( $decoded );
	}

	/**
	 * Validate a decoded array against the response schema.
	 *
	 * @param mixed $data Decoded reply.
	 * @return array{summary:string,overall:string,findings:array<string,array{plain_explanation:string,what_to_do:string}>}|null
	 */
	public static function validate( $data ) {
		if ( ! is_array( $data ) ) {
			return null;
		}
		if ( ! isset( $data['summary'], $data['overall'], $data['findings'] ) ) {
			return null;
		}
		if ( ! is_string( $data['summary'] ) || '' === trim( $data['summary'] ) ) {
			return null;
		}
		if ( ! is_string( $data['overall'] ) || ! in_array( $data['overall'], array( 'good', 'needs attention', 'urgent' ), true ) ) {
			return null;
		}
		if ( ! is_array( $data['findings'] ) ) {
			return null;
		}

		$findings = array();
		foreach ( $data['findings'] as $item ) {
			if ( ! is_array( $item ) ) {
				return null;
			}
			if ( ! isset( $item['id'], $item['plain_explanation'], $item['what_to_do'] ) ) {
				return null;
			}
			if ( ! is_string( $item['id'] ) || '' === trim( $item['id'] ) ) {
				return null;
			}
			if ( ! is_string( $item['plain_explanation'] ) || ! is_string( $item['what_to_do'] ) ) {
				return null;
			}
			$id = trim( $item['id'] );
			if ( isset( $findings[ $id ] ) ) {
				continue;
			}
			$findings[ $id ] = array(
				'plain_explanation' => self::clean( $item['plain_explanation'], self::MAX_WORDS ),
				'what_to_do'        => self::clean( $item['what_to_do'], self::MAX_WORDS ),
			);
		}

		return array(
			'summary'  => self::plain( $data['summary'], self::MAX_SUMMARY ),
			'overall'  => $data['overall'],
			'findings' => $findings,
		);
	}

	/**
	 * Plain text field.
	 *
	 * @param string $value Text.
	 * @param int    $max   Max characters.
	 * @return string
	 */
	private static function plain( $value, $max ) {
		$clean = trim( (string) preg_replace( '/\s+/', ' ', wp_strip_all_tags( (string) $value ) ) );
		if ( strlen( $clean ) > $max ) {
			$clean = rtrim( substr( $clean, 0, $max - 1 ) ) . '…';
		}
		return $clean;
	}

	/**
	 * Word-limited text.
	 *
	 * @param string $value Text.
	 * @param int    $words Max words.
	 * @return string
	 */
	private static function clean( $value, $words ) {
		$plain = self::plain( $value, 8000 );
		$parts = preg_split( '/\s+/', $plain );
		if ( ! is_array( $parts ) || count( $parts ) <= $words ) {
			return $plain;
		}
		return implode( ' ', array_slice( $parts, 0, $words ) ) . '…';
	}
}
