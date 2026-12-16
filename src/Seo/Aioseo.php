<?php
/**
 * All in One SEO adapter.
 *
 * @package Cokama\SiteAssistant\Core\Seo
 */

namespace Cokama\SiteAssistant\Core\Seo;

/**
 * Writes `_aioseo_title` and `_aioseo_description`.
 */
final class Aioseo extends AbstractSeoAdapter {

	/**
	 * @return string
	 */
	public function slug() {
		return 'aioseo';
	}

	/**
	 * @return string
	 */
	public function label() {
		return 'All in One SEO';
	}

	/**
	 * @return bool
	 */
	public function is_active() {
		return defined( 'AIOSEO_VERSION' ) || class_exists( 'AIOSEO' );
	}

	/**
	 * @return string
	 */
	public function title_key() {
		return '_aioseo_title';
	}

	/**
	 * @return string
	 */
	public function description_key() {
		return '_aioseo_description';
	}
}
