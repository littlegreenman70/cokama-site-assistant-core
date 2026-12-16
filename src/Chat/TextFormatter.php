<?php
/**
 * Strict allow-list formatter for AI reply text.
 *
 * @package Cokama\SiteAssistant\Core\Chat
 */

namespace Cokama\SiteAssistant\Core\Chat;

/**
 * Escapes all text first, then turns only paragraphs, bold and simple lists
 * into HTML. Raw HTML from the model can never pass through.
 */
final class TextFormatter {

	/**
	 * Convert model text into safe HTML.
	 *
	 * @param string $text Plain text from the model.
	 * @return string HTML containing only p, br, strong, ul, ol and li.
	 */
	public static function to_html( $text ) {
		$text = str_replace( array( "\r\n", "\r" ), "\n", trim( (string) $text ) );
		if ( '' === $text ) {
			return '';
		}
		$blocks = preg_split( '/\n{2,}/', $text );
		$html   = '';
		foreach ( (array) $blocks as $block ) {
			$lines = array_values(
				array_filter(
					array_map( 'trim', explode( "\n", (string) $block ) ),
					static function ( $line ) {
						return '' !== $line;
					}
				)
			);
			if ( empty( $lines ) ) {
				continue;
			}
			$unordered = true;
			$ordered   = true;
			foreach ( $lines as $line ) {
				if ( 0 !== strpos( $line, '- ' ) && 0 !== strpos( $line, '* ' ) ) {
					$unordered = false;
				}
				if ( ! preg_match( '/^\d+\.\s+/', $line ) ) {
					$ordered = false;
				}
			}
			if ( $unordered || $ordered ) {
				$tag   = $unordered ? 'ul' : 'ol';
				$html .= '<' . $tag . '>';
				foreach ( $lines as $line ) {
					$item  = $unordered ? substr( $line, 2 ) : (string) preg_replace( '/^\d+\.\s+/', '', $line );
					$html .= '<li>' . self::inline( $item ) . '</li>';
				}
				$html .= '</' . $tag . '>';
				continue;
			}
			$html .= '<p>' . implode( '<br />', array_map( array( __CLASS__, 'inline' ), $lines ) ) . '</p>';
		}
		return $html;
	}

	/**
	 * Escape one line and apply bold markers.
	 *
	 * @param string $line Plain text.
	 * @return string
	 */
	private static function inline( $line ) {
		$escaped = htmlspecialchars( (string) $line, ENT_QUOTES, 'UTF-8' );
		return (string) preg_replace( '/\*\*(.+?)\*\*/s', '<strong>$1</strong>', $escaped );
	}
}
