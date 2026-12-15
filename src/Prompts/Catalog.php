<?php
/**
 * The three built-in free prompts.
 *
 * @package Cokama\SiteAssistant\Core\Prompts
 */

namespace Cokama\SiteAssistant\Core\Prompts;

use Cokama\SiteAssistant\Core\Config;

/**
 * Fixed catalogue of the three read-only security prompts.
 */
final class Catalog {

	/**
	 * Prompt ids in display order.
	 *
	 * @return array<int,string>
	 */
	public static function ids() {
		return array( 'malware', 'security', 'updates' );
	}

	/**
	 * Whether a prompt id exists.
	 *
	 * @param string $id Prompt id.
	 * @return bool
	 */
	public static function exists( $id ) {
		return in_array( (string) $id, self::ids(), true );
	}

	/**
	 * Prompt title.
	 *
	 * @param Config $config Config.
	 * @param string $id     Prompt id.
	 * @return string
	 */
	public static function title( Config $config, $id ) {
		$i18n = $config->i18n();
		switch ( (string) $id ) {
			case 'malware':
				return $i18n->text( 'Malware check' );
			case 'security':
				return $i18n->text( 'Security check' );
			case 'updates':
				return $i18n->text( 'Updates report' );
		}
		return (string) $id;
	}

	/**
	 * One-line description for cards.
	 *
	 * @param Config $config Config.
	 * @param string $id     Prompt id.
	 * @return string
	 */
	public static function description( Config $config, $id ) {
		$i18n = $config->i18n();
		switch ( (string) $id ) {
			case 'malware':
				return $i18n->text( 'Core and plugin files checked against official checksums, PHP files in uploads, suspicious code patterns and administrator accounts.' );
			case 'security':
				return $i18n->text( 'Risky settings, weak spots, admin accounts, exposed files and your PHP version.' );
			case 'updates':
				return $i18n->text( 'What needs updating in WordPress core, plugins and themes, plus closed or abandoned plugins.' );
		}
		return '';
	}

	/**
	 * All three prompts with titles and descriptions.
	 *
	 * @param Config $config Config.
	 * @return array<string,array{title:string,description:string}>
	 */
	public static function all( Config $config ) {
		$out = array();
		foreach ( self::ids() as $id ) {
			$out[ $id ] = array(
				'title'       => self::title( $config, $id ),
				'description' => self::description( $config, $id ),
			);
		}
		return $out;
	}
}
