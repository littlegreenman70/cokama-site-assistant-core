<?php
/**
 * Translation helper bound to the text domain passed in by the bundling plugin.
 *
 * @package Cokama\SiteAssistant\Core
 */

namespace Cokama\SiteAssistant\Core;

/**
 * Small wrapper so Core never hard-codes a text domain at runtime.
 */
final class I18n {

	/**
	 * Text domain.
	 *
	 * @var string
	 */
	private $domain;

	/**
	 * @param string $domain Text domain supplied by the plugin config.
	 */
	public function __construct( $domain ) {
		$this->domain = (string) $domain;
	}

	/**
	 * Text domain.
	 *
	 * @return string
	 */
	public function domain() {
		return $this->domain;
	}

	/**
	 * Translate a string.
	 *
	 * @param string $text English source string.
	 * @return string
	 */
	public function text( $text ) {
		// phpcs:ignore WordPress.WP.I18n -- text and domain come from Core callers and the bundling plugin config.
		return translate( (string) $text, $this->domain );
	}

	/**
	 * Translate a plural string.
	 *
	 * @param string $single Singular form.
	 * @param string $plural Plural form.
	 * @param int    $number Count.
	 * @return string
	 */
	public function text_n( $single, $plural, $number ) {
		// phpcs:ignore WordPress.WP.I18n -- strings and domain come from Core callers and the bundling plugin config.
		return _n( (string) $single, (string) $plural, (int) $number, $this->domain );
	}

	/**
	 * Translate a string with context.
	 *
	 * @param string $text    English source string.
	 * @param string $context Disambiguating context.
	 * @return string
	 */
	public function text_x( $text, $context ) {
		// phpcs:ignore WordPress.WP.I18n -- strings and domain come from Core callers and the bundling plugin config.
		return _x( (string) $text, (string) $context, $this->domain );
	}
}
