<?php
/**
 * The complete allow-list of abilities the AI may call.
 *
 * @package Cokama\SiteAssistant\Core\Abilities
 */

namespace Cokama\SiteAssistant\Core\Abilities;

use Cokama\SiteAssistant\Core\Config;

/**
 * There is nothing outside this list. Any other function name is rejected and
 * logged by the dispatcher.
 */
final class AllowList {

	/**
	 * WordPress Abilities API namespace for every ability.
	 */
	const NAMESPACE_NAME = 'cokama-site-assistant-pro';

	/**
	 * Read ability short names.
	 *
	 * @var array<int,string>
	 */
	const READ = array(
		'site-info',
		'run-security-prompt',
		'list-content',
		'search-content',
		'read-content',
		'seo-scan',
		'list-media',
		'read-media',
		'health-check',
		'link-check',
		'accessibility-check',
	);

	/**
	 * Proposal ability short names (never change anything by themselves).
	 *
	 * @var array<int,string>
	 */
	const PROPOSALS = array(
		'propose-content-update',
		'propose-new-draft',
		'propose-duplicate',
		'propose-seo-fields',
		'propose-alt-text',
		'propose-excerpt-terms',
		'propose-image-resize',
	);

	/**
	 * Every short name.
	 *
	 * @return array<int,string>
	 */
	public static function shorts() {
		return array_merge( self::READ, self::PROPOSALS );
	}

	/**
	 * Full ability name.
	 *
	 * @param string $short Short name.
	 * @return string
	 */
	public static function full_name( $short ) {
		return self::NAMESPACE_NAME . '/' . (string) $short;
	}

	/**
	 * Whether a short name is on the allow-list.
	 *
	 * @param string $short Short name.
	 * @return bool
	 */
	public static function is_allowed( $short ) {
		return in_array( (string) $short, self::shorts(), true );
	}

	/**
	 * Whether an ability creates a proposal rather than reading.
	 *
	 * @param string $short Short name.
	 * @return bool
	 */
	public static function is_proposal( $short ) {
		return in_array( (string) $short, self::PROPOSALS, true );
	}

	/**
	 * Resolve a model-supplied function or ability name to a short allow-list name.
	 *
	 * Accepts wpab__namespace__ability, namespace/ability, or the short name.
	 *
	 * @param string $name Name from the model.
	 * @return string Short name, or empty when unknown.
	 */
	public static function resolve( $name ) {
		$name = trim( (string) $name );
		if ( '' === $name ) {
			return '';
		}
		if ( 0 === strpos( $name, 'wpab__' ) ) {
			$name = substr( $name, 6 );
			$name = str_replace( '__', '/', $name );
		}
		$slash = strrpos( $name, '/' );
		if ( false !== $slash ) {
			$name = substr( $name, $slash + 1 );
		}
		return self::is_allowed( $name ) ? $name : '';
	}

	/**
	 * Input JSON schema for every ability.
	 *
	 * @param Config $config Config for translated descriptions.
	 * @return array<string,array<string,mixed>>
	 */
	public static function schemas( Config $config ) {
		$empty = array(
			'type'                 => 'object',
			'properties'           => (object) array(),
			'additionalProperties' => false,
		);

		$post_types = array(
			'type'        => 'string',
			'description' => $config->i18n()->text( 'Post type slug, such as post or page.' ),
		);

		return array(
			'site-info'              => $empty,
			'run-security-prompt'    => array(
				'type'                 => 'object',
				'properties'           => array(
					'prompt' => array(
						'type' => 'string',
						'enum' => array( 'malware', 'security', 'updates' ),
					),
				),
				'required'             => array( 'prompt' ),
				'additionalProperties' => false,
			),
			'list-content'           => array(
				'type'                 => 'object',
				'properties'           => array(
					'post_type' => $post_types,
					'status'    => array(
						'type' => 'string',
						'enum' => array( 'publish', 'draft', 'pending', 'private', 'any' ),
					),
					'page'      => array(
						'type'    => 'integer',
						'minimum' => 1,
						'maximum' => 100,
					),
					'per_page'  => array(
						'type'    => 'integer',
						'minimum' => 1,
						'maximum' => 50,
					),
				),
				'additionalProperties' => false,
			),
			'search-content'         => array(
				'type'                 => 'object',
				'properties'           => array(
					'query'     => array(
						'type'      => 'string',
						'minLength' => 1,
						'maxLength' => 200,
					),
					'post_type' => $post_types,
					'page'      => array(
						'type'    => 'integer',
						'minimum' => 1,
						'maximum' => 100,
					),
					'per_page'  => array(
						'type'    => 'integer',
						'minimum' => 1,
						'maximum' => 50,
					),
				),
				'required'             => array( 'query' ),
				'additionalProperties' => false,
			),
			'read-content'           => array(
				'type'                 => 'object',
				'properties'           => array(
					'post_id' => array(
						'type'    => 'integer',
						'minimum' => 1,
					),
				),
				'required'             => array( 'post_id' ),
				'additionalProperties' => false,
			),
			'seo-scan'               => array(
				'type'                 => 'object',
				'properties'           => array(
					'post_id'   => array(
						'type'    => 'integer',
						'minimum' => 1,
					),
					'post_type' => $post_types,
					'page'      => array(
						'type'    => 'integer',
						'minimum' => 1,
						'maximum' => 100,
					),
					'per_page'  => array(
						'type'    => 'integer',
						'minimum' => 1,
						'maximum' => 50,
					),
				),
				'additionalProperties' => false,
			),
			'list-media'             => array(
				'type'                 => 'object',
				'properties'           => array(
					'page'     => array(
						'type'    => 'integer',
						'minimum' => 1,
						'maximum' => 100,
					),
					'per_page' => array(
						'type'    => 'integer',
						'minimum' => 1,
						'maximum' => 50,
					),
				),
				'additionalProperties' => false,
			),
			'read-media'             => array(
				'type'                 => 'object',
				'properties'           => array(
					'attachment_id' => array(
						'type'    => 'integer',
						'minimum' => 1,
					),
				),
				'required'             => array( 'attachment_id' ),
				'additionalProperties' => false,
			),
			'health-check'           => $empty,
			'link-check'             => array(
				'type'                 => 'object',
				'properties'           => array(
					'post_id'   => array(
						'type'    => 'integer',
						'minimum' => 1,
					),
					'max_links' => array(
						'type'    => 'integer',
						'minimum' => 1,
						'maximum' => 200,
					),
				),
				'additionalProperties' => false,
			),
			'accessibility-check'    => array(
				'type'                 => 'object',
				'properties'           => array(
					'post_id' => array(
						'type'    => 'integer',
						'minimum' => 1,
					),
				),
				'additionalProperties' => false,
			),
			'propose-content-update' => array(
				'type'                 => 'object',
				'properties'           => array(
					'post_id' => array(
						'type'    => 'integer',
						'minimum' => 1,
					),
					'title'   => array(
						'type'      => 'string',
						'maxLength' => 300,
					),
					'content' => array(
						'type'      => 'string',
						'maxLength' => 100000,
					),
					'excerpt' => array(
						'type'      => 'string',
						'maxLength' => 1000,
					),
				),
				'required'             => array( 'post_id' ),
				'additionalProperties' => false,
			),
			'propose-new-draft'      => array(
				'type'                 => 'object',
				'properties'           => array(
					'post_type' => array(
						'type' => 'string',
						'enum' => array( 'post', 'page' ),
					),
					'title'     => array(
						'type'      => 'string',
						'minLength' => 1,
						'maxLength' => 300,
					),
					'content'   => array(
						'type'      => 'string',
						'maxLength' => 100000,
					),
					'excerpt'   => array(
						'type'      => 'string',
						'maxLength' => 1000,
					),
				),
				'required'             => array( 'post_type', 'title', 'content' ),
				'additionalProperties' => false,
			),
			'propose-duplicate'      => array(
				'type'                 => 'object',
				'properties'           => array(
					'post_id' => array(
						'type'    => 'integer',
						'minimum' => 1,
					),
				),
				'required'             => array( 'post_id' ),
				'additionalProperties' => false,
			),
			'propose-seo-fields'     => array(
				'type'                 => 'object',
				'properties'           => array(
					'post_id'          => array(
						'type'    => 'integer',
						'minimum' => 1,
					),
					'seo_title'        => array(
						'type'      => 'string',
						'maxLength' => 200,
					),
					'meta_description' => array(
						'type'      => 'string',
						'maxLength' => 400,
					),
				),
				'required'             => array( 'post_id' ),
				'additionalProperties' => false,
			),
			'propose-alt-text'       => array(
				'type'                 => 'object',
				'properties'           => array(
					'attachment_id' => array(
						'type'    => 'integer',
						'minimum' => 1,
					),
					'alt_text'      => array(
						'type'      => 'string',
						'maxLength' => 500,
					),
				),
				'required'             => array( 'attachment_id', 'alt_text' ),
				'additionalProperties' => false,
			),
			'propose-excerpt-terms'  => array(
				'type'                 => 'object',
				'properties'           => array(
					'post_id'    => array(
						'type'    => 'integer',
						'minimum' => 1,
					),
					'excerpt'    => array(
						'type'      => 'string',
						'maxLength' => 1000,
					),
					'categories' => array(
						'type'     => 'array',
						'maxItems' => 20,
						'items'    => array(
							'type'    => 'integer',
							'minimum' => 1,
						),
					),
					'tags'       => array(
						'type'     => 'array',
						'maxItems' => 20,
						'items'    => array(
							'type'      => 'string',
							'maxLength' => 60,
						),
					),
				),
				'required'             => array( 'post_id' ),
				'additionalProperties' => false,
			),
			'propose-image-resize'   => array(
				'type'                 => 'object',
				'properties'           => array(
					'attachment_id' => array(
						'type'    => 'integer',
						'minimum' => 1,
					),
					'width'         => array(
						'type'    => 'integer',
						'minimum' => 50,
						'maximum' => 8000,
					),
					'height'        => array(
						'type'    => 'integer',
						'minimum' => 50,
						'maximum' => 8000,
					),
					'post_id'       => array(
						'type'    => 'integer',
						'minimum' => 1,
					),
				),
				'required'             => array( 'attachment_id', 'width' ),
				'additionalProperties' => false,
			),
		);
	}

	/**
	 * Human label for UI and ability registration.
	 *
	 * @param Config $config Config.
	 * @param string $short  Short name.
	 * @return string
	 */
	public static function label( Config $config, $short ) {
		$labels = array(
			'site-info'              => 'Site information',
			'run-security-prompt'    => 'Run a security check',
			'list-content'           => 'List content',
			'search-content'         => 'Search content',
			'read-content'           => 'Read content',
			'seo-scan'               => 'SEO scan',
			'list-media'             => 'List media',
			'read-media'             => 'Read media',
			'health-check'           => 'Site health check',
			'link-check'             => 'Broken links check',
			'accessibility-check'    => 'Accessibility check',
			'propose-content-update' => 'Update content',
			'propose-new-draft'      => 'Create a new draft',
			'propose-duplicate'      => 'Duplicate content as a draft',
			'propose-seo-fields'     => 'Change SEO fields',
			'propose-alt-text'       => 'Change image alt text',
			'propose-excerpt-terms'  => 'Change excerpt, categories or tags',
			'propose-image-resize'   => 'Create a resized image',
		);
		$value  = isset( $labels[ $short ] ) ? $labels[ $short ] : $short;
		return $config->i18n()->text( $value );
	}

	/**
	 * Description sent to the model for a function declaration.
	 *
	 * @param Config $config Config.
	 * @param string $short  Short name.
	 * @return string
	 */
	public static function description( Config $config, $short ) {
		$lines = array(
			'site-info'              => 'Read the WordPress version, PHP version, active theme and plugin list with update status. Takes no arguments.',
			'run-security-prompt'    => 'Run one of the built-in read-only security checks (malware, security or updates) and return the findings. Takes prompt: malware, security or updates.',
			'list-content'           => 'List posts or pages with ID, title, type, status, modified date and word count. Paged, at most 50 per page.',
			'search-content'         => 'Search posts or pages by keyword. Returns ID, title, type, status, modified date and word count.',
			'read-content'           => 'Read one post or page: title, text content, excerpt, SEO fields, categories and tags. Content is cut at 30,000 characters.',
			'seo-scan'               => 'Check one post (post_id) or a page of posts for title and meta description length, missing image alt text, heading structure and thin content.',
			'list-media'             => 'List images in the media library with file name, size, dimensions, alt text and where they are used.',
			'read-media'             => 'Read one media item with file name, size, dimensions, alt text and where it is used.',
			'health-check'           => 'Run the read-only site health check (PHP version, pending updates, memory, debug display, file editor, cron, object cache, inactive plugins, autoload and database size). Takes no arguments.',
			'link-check'             => 'Extract links from published content and check up to 200 with safe HEAD requests, reporting broken and redirected links. Takes optional post_id and max_links.',
			'accessibility-check'    => 'Run read-only content accessibility checks (missing alt text, heading order, vague link text, table headers and iframe titles). Takes optional post_id.',
			'propose-content-update' => 'Propose a new title, content or excerpt for an existing post or page. This only creates a proposal a person must approve; it never changes the post.',
			'propose-new-draft'      => 'Propose a new post or page as a draft. This only creates a proposal a person must approve.',
			'propose-duplicate'      => 'Propose a duplicate of a post or page as a new draft, copying content, template, featured image, terms and SEO fields. This only creates a proposal a person must approve.',
			'propose-seo-fields'     => 'Propose a new SEO title and meta description for a post or page. This only creates a proposal a person must approve.',
			'propose-alt-text'       => 'Propose new alt text for an image attachment. This only creates a proposal a person must approve.',
			'propose-excerpt-terms'  => 'Propose a new excerpt, categories or tags for a post. This only creates a proposal a person must approve.',
			'propose-image-resize'   => 'Propose creating a new resized copy of an image at a given width (and optional height), optionally swapping it into a post as the featured image. The original file is never changed. This only creates a proposal a person must approve.',
		);
		$value = isset( $lines[ $short ] ) ? $lines[ $short ] : '';
		return $config->i18n()->text( $value );
	}
}
