<?php
/**
 * Word-level diff for the proposal before/after view.
 *
 * @package Cokama\SiteAssistant\Core\Proposals
 */

namespace Cokama\SiteAssistant\Core\Proposals;

/**
 * Produces same/removed/added word segments. Output is plain text and must
 * always be escaped by the caller.
 */
final class Diff {

	/**
	 * Word segments between two texts.
	 *
	 * @param string $old Old text.
	 * @param string $new_text New text.
	 * @return array<int,array{type:string,text:string}>
	 */
	public static function words( $old, $new_text ) {
		$old = trim( (string) $old );
		$new = trim( (string) $new_text );
		if ( $old === $new ) {
			return '' === $old ? array() : array(
				array(
					'type' => 'same',
					'text' => $old,
				),
			);
		}
		$old_words = '' === $old ? array() : preg_split( '/\s+/', $old );
		$new_words = '' === $new ? array() : preg_split( '/\s+/', $new );
		$old_words = is_array( $old_words ) ? $old_words : array();
		$new_words = is_array( $new_words ) ? $new_words : array();

		$old_count = count( $old_words );
		$new_count = count( $new_words );
		$prefix    = 0;
		$max       = min( $old_count, $new_count );
		while ( $prefix < $max && $old_words[ $prefix ] === $new_words[ $prefix ] ) {
			++$prefix;
		}
		$suffix = 0;
		while ( ( $suffix + $prefix ) < $old_count
			&& ( $suffix + $prefix ) < $new_count
			&& $old_words[ $old_count - 1 - $suffix ] === $new_words[ $new_count - 1 - $suffix ] ) {
			++$suffix;
		}

		$out = array();
		if ( $prefix > 0 ) {
			$out[] = array(
				'type' => 'same',
				'text' => implode( ' ', array_slice( $old_words, 0, $prefix ) ),
			);
		}
		$removed = array_slice( $old_words, $prefix, $old_count - $prefix - $suffix );
		if ( ! empty( $removed ) ) {
			$out[] = array(
				'type' => 'removed',
				'text' => implode( ' ', $removed ),
			);
		}
		$added = array_slice( $new_words, $prefix, count( $new_words ) - $prefix - $suffix );
		if ( ! empty( $added ) ) {
			$out[] = array(
				'type' => 'added',
				'text' => implode( ' ', $added ),
			);
		}
		if ( $suffix > 0 ) {
			$out[] = array(
				'type' => 'same',
				'text' => implode( ' ', array_slice( $old_words, count( $old_words ) - $suffix ) ),
			);
		}
		return $out;
	}
}
