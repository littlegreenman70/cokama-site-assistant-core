<?php
/**
 * Shared meta key logic for the SEO adapters.
 *
 * @package Cokama\SiteAssistant\Core\Seo
 */

namespace Cokama\SiteAssistant\Core\Seo;

/**
 * Base adapter for a plugin with one title meta key and one description key.
 */
abstract class AbstractSeoAdapter implements SeoAdapter {

	/**
	 * Machine slug.
	 *
	 * @return string
	 */
	abstract public function slug();

	/**
	 * Human label.
	 *
	 * @return string
	 */
	abstract public function label();

	/**
	 * Whether the SEO plugin is active.
	 *
	 * @return bool
	 */
	abstract public function is_active();

	/**
	 * Meta key for the SEO title.
	 *
	 * @return string
	 */
	abstract public function title_key();

	/**
	 * Meta key for the meta description.
	 *
	 * @return string
	 */
	abstract public function description_key();

	/**
	 * Current SEO fields for a post.
	 *
	 * @param int $post_id Post ID.
	 * @return array{seo_title:string,meta_description:string}
	 */
	public function get_fields( $post_id ) {
		return array(
			'seo_title'        => (string) get_post_meta( (int) $post_id, $this->title_key(), true ),
			'meta_description' => (string) get_post_meta( (int) $post_id, $this->description_key(), true ),
		);
	}
}
