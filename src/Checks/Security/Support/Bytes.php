<?php
/**
 * Human-readable byte sizes.
 *
 * Ported from cokama-security-audit support/Bytes.php at commit 0622577.
 *
 * @package Cokama\SiteAssistant\Core\Checks\Security\Support
 */

namespace Cokama\SiteAssistant\Core\Checks\Security\Support;

/**
 * Size formatting helper.
 */
final class Bytes {

	/**
	 * Format bytes for display.
	 *
	 * @param int $bytes Bytes.
	 * @return string
	 */
	public static function format( $bytes ) {
		$bytes = max( 0, (int) $bytes );
		if ( $bytes < 1024 ) {
			return $bytes . ' B';
		}
		if ( $bytes < 1048576 ) {
			return round( $bytes / 1024, 1 ) . ' KB';
		}
		if ( $bytes < 1073741824 ) {
			return round( $bytes / 1048576, 1 ) . ' MB';
		}
		return round( $bytes / 1073741824, 1 ) . ' GB';
	}
}
