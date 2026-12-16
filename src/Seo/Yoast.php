<?php
/**
 * Yoast SEO adapter.
 *
 * @package Cokama\SiteAssistant\Core\Seo
 */

namespace Cokama\SiteAssistant\Core\Seo;

/**
 * Writes `_yoast_wpseo_title` and `_yoast_wpseo_metadesc`.
 */
final class Yoast extends AbstractSeoAdapter {

	/**
	 * @return string
	 */
	public function slug() {
		return 'yoast';
	}

	/**
	 * @return string
	 */
	public function label() {
		return 'Yoast SEO';
	}

	/**
	 * @return bool
	 */
	public function is_active() {
		return defined( 'WPSEO_VERSION' ) || class_exists( 'WPSEO_Options' );
	}

	/**
	 * @return string
	 */
	public function title_key() {
		return '_yoast_wpseo_title';
	}

	/**
	 * @return string
	 */
	public function description_key() {
		return '_yoast_wpseo_metadesc';
	}
}
