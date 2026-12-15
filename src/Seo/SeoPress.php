<?php
/**
 * SEOPress adapter.
 *
 * @package Cokama\SiteAssistant\Core\Seo
 */

namespace Cokama\SiteAssistant\Core\Seo;

/**
 * Writes `_seopress_titles_title` and `_seopress_titles_desc`.
 */
final class SeoPress extends AbstractSeoAdapter {

	/**
	 * @return string
	 */
	public function slug() {
		return 'seopress';
	}

	/**
	 * @return string
	 */
	public function label() {
		return 'SEOPress';
	}

	/**
	 * @return bool
	 */
	public function is_active() {
		return defined( 'SEOPRESS_VERSION' ) || class_exists( 'SEOPress' );
	}

	/**
	 * @return string
	 */
	public function title_key() {
		return '_seopress_titles_title';
	}

	/**
	 * @return string
	 */
	public function description_key() {
		return '_seopress_titles_desc';
	}
}
