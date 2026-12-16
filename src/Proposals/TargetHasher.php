<?php
/**
 * Hashes of the target fields used for stale checks.
 *
 * @package Cokama\SiteAssistant\Core\Proposals
 */

namespace Cokama\SiteAssistant\Core\Proposals;

use Cokama\SiteAssistant\Core\Config;
use Cokama\SiteAssistant\Core\Seo\SeoAdapters;

/**
 * A proposal is stale when the target's relevant fields changed since the
 * proposal was created (or since it was applied, for undo).
 */
final class TargetHasher {

	/**
	 * Hash of the editable post fields.
	 *
	 * @param int $post_id Post ID.
	 * @return string
	 */
	public static function post_hash( $post_id ) {
		$post = get_post( (int) $post_id );
		if ( ! $post || ! is_object( $post ) ) {
			return '';
		}
		return self::hash(
			array(
				'title'   => (string) $post->post_title,
				'content' => (string) $post->post_content,
				'excerpt' => (string) $post->post_excerpt,
				'status'  => (string) $post->post_status,
			)
		);
	}

	/**
	 * Hash of a set of post meta values.
	 *
	 * @param int               $post_id Post ID.
	 * @param array<int,string> $keys    Meta keys.
	 * @return string
	 */
	public static function meta_hash( $post_id, array $keys ) {
		$values = array();
		foreach ( $keys as $key ) {
			$values[ $key ] = metadata_exists( 'post', (int) $post_id, $key ) ? get_post_meta( (int) $post_id, $key, true ) : null;
		}
		return self::hash( $values );
	}

	/**
	 * Hash of excerpt and terms.
	 *
	 * @param int $post_id Post ID.
	 * @return string
	 */
	public static function excerpt_terms_hash( $post_id ) {
		$post = get_post( (int) $post_id );
		if ( ! $post || ! is_object( $post ) ) {
			return '';
		}
		$terms = array();
		foreach ( array( 'category', 'post_tag' ) as $taxonomy ) {
			$list = wp_get_object_terms( (int) $post_id, $taxonomy, array( 'fields' => 'ids' ) );
			$ids  = is_array( $list ) ? array_map( 'intval', $list ) : array();
			sort( $ids );
			$terms[ $taxonomy ] = $ids;
		}
		return self::hash(
			array(
				'excerpt' => (string) $post->post_excerpt,
				'title'   => (string) $post->post_title,
				'terms'   => $terms,
			)
		);
	}

	/**
	 * Hash of alt text.
	 *
	 * @param int $attachment_id Attachment ID.
	 * @return string
	 */
	public static function attachment_alt_hash( $attachment_id ) {
		return self::hash( array( 'alt' => (string) get_post_meta( (int) $attachment_id, '_wp_attachment_image_alt', true ) ) );
	}

	/**
	 * Hash of an attachment file (path + content).
	 *
	 * @param int $attachment_id Attachment ID.
	 * @return string
	 */
	public static function attachment_file_hash( $attachment_id ) {
		$file = get_attached_file( (int) $attachment_id );
		if ( ! $file || ! is_readable( $file ) ) {
			return '';
		}
		return self::hash(
			array(
				'id'     => (int) $attachment_id,
				'path'   => (string) $file,
				'md5'    => (string) md5_file( $file ),
				'size'   => (int) filesize( $file ),
				'width'  => (int) get_post_meta( (int) $attachment_id, '_wp_attachment_image_width', true ),
				'height' => (int) get_post_meta( (int) $attachment_id, '_wp_attachment_image_height', true ),
			)
		);
	}

	/**
	 * Current hash for a proposal's target, used before applying and before undo.
	 *
	 * @param Config              $config     Config.
	 * @param string              $ability    Ability short name.
	 * @param int                 $target_id  Target ID.
	 * @param array<string,mixed> $after      Proposal after fields.
	 * @param SeoAdapters|null    $adapters   SEO adapters.
	 * @return string
	 */
	public static function for_proposal( Config $config, $ability, $target_id, array $after = array(), $adapters = null ) {
		switch ( (string) $ability ) {
			case 'propose-content-update':
			case 'propose-duplicate':
				return self::post_hash( (int) $target_id );
			case 'propose-excerpt-terms':
				return self::excerpt_terms_hash( (int) $target_id );
			case 'propose-seo-fields':
				$adapters = $adapters instanceof SeoAdapters ? $adapters : new SeoAdapters();
				$adapter  = null;
				if ( ! empty( $after['adapter'] ) ) {
					foreach ( $adapters->all() as $candidate ) {
						if ( $candidate->slug() === (string) $after['adapter'] ) {
							$adapter = $candidate;
							break;
						}
					}
				}
				if ( null === $adapter ) {
					$adapter = $adapters->active();
				}
				if ( null === $adapter ) {
					return self::hash( array( 'no-seo-plugin' => (int) $target_id ) );
				}
				return self::meta_hash( (int) $target_id, array( $adapter->title_key(), $adapter->description_key() ) );
			case 'propose-alt-text':
				return self::attachment_alt_hash( (int) $target_id );
			case 'propose-image-resize':
				return self::attachment_file_hash( isset( $after['attachment_id'] ) ? (int) $after['attachment_id'] : 0 );
		}
		return '';
	}

	/**
	 * MD5 of a JSON encoding of the given values.
	 *
	 * @param mixed $data Data.
	 * @return string
	 */
	public static function hash( $data ) {
		return md5( (string) wp_json_encode( $data ) );
	}
}
