<?php
/**
 * Adapter contract for the SEO plugins we write SEO fields to.
 *
 * @package Cokama\SiteAssistant\Core\Seo
 */

namespace Cokama\SiteAssistant\Core\Seo;

/**
 * Each supported SEO plugin exposes two post meta keys.
 */
interface SeoAdapter {

	/**
	 * Machine slug.
	 *
	 * @return string
	 */
	public function slug();

	/**
	 * Human label.
	 *
	 * @return string
	 */
	public function label();

	/**
	 * Whether the SEO plugin is active.
	 *
	 * @return bool
	 */
	public function is_active();

	/**
	 * Meta key for the SEO title.
	 *
	 * @return string
	 */
	public function title_key();

	/**
	 * Meta key for the meta description.
	 *
	 * @return string
	 */
	public function description_key();

	/**
	 * Current SEO fields for a post.
	 *
	 * @param int $post_id Post ID.
	 * @return array{seo_title:string,meta_description:string}
	 */
	public function get_fields( $post_id );
}
