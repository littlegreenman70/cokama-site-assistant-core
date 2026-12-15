<?php
/**
 * The Pro prompt library (prompts 4 to 18).
 *
 * Each prompt fixes its text and the subset of abilities it may call. The
 * dispatcher enforces the subset; a prompt can never call an ability outside
 * its row in this table.
 *
 * @package Cokama\SiteAssistant\Core\Prompts
 */

namespace Cokama\SiteAssistant\Core\Prompts;

use Cokama\SiteAssistant\Core\Abilities\AllowList;
use Cokama\SiteAssistant\Core\Config;

/**
 * Read-only catalogue of the library prompts. Library prompts are never stored
 * in the jobs table, so they cannot be edited or deleted.
 */
final class Library {

	/**
	 * Definition map keyed by prompt id.
	 *
	 * @param Config $config Config for translations.
	 * @return array<string,array<string,mixed>>
	 */
	public static function definitions( Config $config ) {
		$i18n = $config->i18n();
		return array(
			'seo-check'                => array(
				'number'      => 4,
				'title'       => $i18n->text( 'SEO check' ),
				'description' => $i18n->text( 'Check titles, meta descriptions, headings and alt text, and propose SEO field fixes.' ),
				'prompt'      => $i18n->text( 'Check the SEO of the post or page the user chooses. Use seo-scan and read-content. Explain the main issues in plain English and create propose-seo-fields proposals for each post that needs them. Never change anything directly.' ),
				'abilities'   => array( 'list-content', 'search-content', 'read-content', 'seo-scan', 'propose-seo-fields' ),
				'inputs'      => array( self::field( 'post_id', $i18n->text( 'Post or page' ), 'post', true ) ),
			),
			'whole-site-seo-fix'       => array(
				'number'      => 5,
				'title'       => $i18n->text( 'Whole-site SEO fix' ),
				'description' => $i18n->text( 'Run the SEO check across the whole site in batches of 20 posts and propose fixes.' ),
				'prompt'      => $i18n->text( 'Check the SEO of each post in this batch using seo-scan and read-content, then create propose-seo-fields proposals for missing or weak SEO titles and meta descriptions. Group your answer by post.' ),
				'abilities'   => array( 'list-content', 'search-content', 'read-content', 'seo-scan', 'propose-seo-fields' ),
				'inputs'      => array(),
				'batch'       => array(
					'type'  => 'content',
					'size'  => 20,
					'label' => $i18n->text( 'Posts and pages' ),
				),
			),
			'duplicate-page'           => array(
				'number'      => 6,
				'title'       => $i18n->text( 'Duplicate a page' ),
				'description' => $i18n->text( 'Create a draft copy of a post or page, with its template, featured image, terms and SEO fields.' ),
				'prompt'      => $i18n->text( 'Duplicate the chosen post or page as a new draft using propose-duplicate. Read it first if you need context. Say clearly that the copy is a draft proposal waiting for approval.' ),
				'abilities'   => array( 'list-content', 'search-content', 'read-content', 'propose-duplicate' ),
				'inputs'      => array( self::field( 'post_id', $i18n->text( 'Post or page to duplicate' ), 'post', true ) ),
			),
			'resize-image'             => array(
				'number'      => 7,
				'title'       => $i18n->text( 'Resize an image' ),
				'description' => $i18n->text( 'Create a new resized copy of an image at a chosen width and optionally swap it into a post.' ),
				'prompt'      => $i18n->text( 'Create a resized copy of the chosen image with propose-image-resize at the width the user chose. The original file is never changed. If the user also chose a post, include that post. Explain that this is a proposal.' ),
				'abilities'   => array( 'list-media', 'read-media', 'propose-image-resize' ),
				'inputs'      => array(
					self::field( 'attachment_id', $i18n->text( 'Image' ), 'media', true ),
					self::field( 'width', $i18n->text( 'New width in pixels' ), 'integer', true ),
					self::field( 'post_id', $i18n->text( 'Post to use the copy in (optional)' ), 'post', false ),
				),
			),
			'large-images'             => array(
				'number'      => 8,
				'title'       => $i18n->text( 'Find large images / bulk resize' ),
				'description' => $i18n->text( 'Find images wider than a chosen width in batches of 20 and propose resized copies.' ),
				'prompt'      => $i18n->text( 'Review each image in this batch with read-media. For images wider than the maximum width, create propose-image-resize proposals at that width. The originals are never changed.' ),
				'abilities'   => array( 'list-media', 'read-media', 'propose-image-resize' ),
				'inputs'      => array( self::field( 'width', $i18n->text( 'Maximum width in pixels' ), 'integer', true ) ),
				'batch'       => array(
					'type'  => 'media',
					'size'  => 20,
					'label' => $i18n->text( 'Images' ),
				),
			),
			'missing-alt-text'         => array(
				'number'      => 9,
				'title'       => $i18n->text( 'Fix missing alt text' ),
				'description' => $i18n->text( 'Find media without alt text and propose plain-English alt text.' ),
				'prompt'      => $i18n->text( 'Find media with missing or empty alt text using list-media and read-media, then create propose-alt-text proposals with short, accurate alt text. Describe what the file name and metadata show; do not invent details.' ),
				'abilities'   => array( 'list-media', 'read-media', 'propose-alt-text' ),
				'inputs'      => array(),
			),
			'improve-page'             => array(
				'number'      => 10,
				'title'       => $i18n->text( 'Improve a page' ),
				'description' => $i18n->text( 'Read one page and propose clearer title, content and excerpt.' ),
				'prompt'      => $i18n->text( 'Read the chosen page with read-content, then create one propose-content-update proposal that improves clarity, structure and calls to action. Keep facts, links and existing meaning. Explain your changes briefly.' ),
				'abilities'   => array( 'read-content', 'propose-content-update' ),
				'inputs'      => array( self::field( 'post_id', $i18n->text( 'Post or page' ), 'post', true ) ),
			),
			'write-draft-post'         => array(
				'number'      => 11,
				'title'       => $i18n->text( 'Write a draft post' ),
				'description' => $i18n->text( 'Write a new draft post or page from a topic, using existing content for context.' ),
				'prompt'      => $i18n->text( 'Look at existing content for context if useful, then create one propose-new-draft proposal on the topic the user gives. It is always a draft. Never claim it is published.' ),
				'abilities'   => array( 'list-content', 'search-content', 'read-content', 'propose-new-draft' ),
				'inputs'      => array(
					self::field( 'topic', $i18n->text( 'Topic' ), 'text', true ),
					self::field(
						'post_type',
						$i18n->text( 'Type' ),
						'select',
						false,
						array(
							'post' => 'Post',
							'page' => 'Page',
						)
					),
				),
			),
			'health-check'             => array(
				'number'      => 12,
				'title'       => $i18n->text( 'Site health check' ),
				'description' => $i18n->text( 'Check server, WordPress and database health with plain-English fixes.' ),
				'prompt'      => $i18n->text( 'Run the site health check and site-info. Summarise the findings by severity in plain English with clear next steps.' ),
				'abilities'   => array( 'site-info', 'health-check' ),
				'inputs'      => array(),
			),
			'broken-links'             => array(
				'number'      => 13,
				'title'       => $i18n->text( 'Broken links' ),
				'description' => $i18n->text( 'Check up to 200 links in your content and report broken or redirected ones.' ),
				'prompt'      => $i18n->text( 'Run the link check. Report broken links, which post they are in and the status found, in plain English. You cannot change links; suggest where a person should edit.' ),
				'abilities'   => array( 'list-content', 'read-content', 'link-check' ),
				'inputs'      => array(),
			),
			'weekly-care-report'       => array(
				'number'      => 14,
				'title'       => $i18n->text( 'Weekly care report' ),
				'description' => $i18n->text( 'One report combining health, malware, security, updates and broken links.' ),
				'prompt'      => $i18n->text( 'Run the weekly care report and summarise every section in plain English: health, malware, security, updates and broken links. Keep it short and give the owner one list of next steps.' ),
				'abilities'   => array( 'health-check', 'run-security-prompt', 'link-check', 'site-info' ),
				'inputs'      => array(),
				'composite'   => true,
			),
			'internal-links'           => array(
				'number'      => 15,
				'title'       => $i18n->text( 'Internal links' ),
				'description' => $i18n->text( 'Find pages that should link to each other and propose content updates.' ),
				'prompt'      => $i18n->text( 'Read the content and propose internal links between related posts and pages using propose-content-update. Only link to real pages on this site. Explain each proposal.' ),
				'abilities'   => array( 'list-content', 'search-content', 'read-content', 'propose-content-update' ),
				'inputs'      => array(),
			),
			'content-audit'            => array(
				'number'      => 16,
				'title'       => $i18n->text( 'Content audit' ),
				'description' => $i18n->text( 'Review content for thin pages, duplicates and outdated copy, with content proposals.' ),
				'prompt'      => $i18n->text( 'Audit a sample of content with list-content and read-content. Report thin or outdated pages and propose improvements with propose-content-update.' ),
				'abilities'   => array( 'list-content', 'search-content', 'read-content', 'propose-content-update' ),
				'inputs'      => array(),
			),
			'accessibility-check'      => array(
				'number'      => 17,
				'title'       => $i18n->text( 'Accessibility check' ),
				'description' => $i18n->text( 'Check content for missing alt text, heading order, link text and table headers, with alt-text and content proposals.' ),
				'prompt'      => $i18n->text( 'Run the accessibility check on the content. Explain the issues in plain English. Create propose-alt-text proposals for images missing alt text and propose-content-update proposals where content structure can be fixed.' ),
				'abilities'   => array( 'read-content', 'accessibility-check', 'list-media', 'read-media', 'propose-alt-text', 'propose-content-update' ),
				'inputs'      => array( self::field( 'post_id', $i18n->text( 'Post or page' ), 'post', false ) ),
			),
			'woocommerce-product-text' => array(
				'number'      => 18,
				'title'       => $i18n->text( 'WooCommerce product text' ),
				'description' => $i18n->text( 'Improve product titles, descriptions, SEO titles and meta descriptions.' ),
				'prompt'      => $i18n->text( 'Read the chosen product, then propose clearer product copy with propose-content-update and SEO fields with propose-seo-fields. Do not invent prices, stock or specifications.' ),
				'abilities'   => array( 'list-content', 'search-content', 'read-content', 'seo-scan', 'propose-content-update', 'propose-seo-fields' ),
				'inputs'      => array( self::field( 'post_id', $i18n->text( 'Product' ), 'post', true ) ),
				'requires'    => 'woocommerce',
			),
		);
	}

	/**
	 * One input field definition.
	 *
	 * @param string               $name     Field key.
	 * @param string               $label    Label.
	 * @param string               $type     post, media, integer, text or select.
	 * @param bool                 $required Required flag.
	 * @param array<string,string> $options Select options.
	 * @return array<string,mixed>
	 */
	private static function field( $name, $label, $type, $required, array $options = array() ) {
		return array(
			'name'     => (string) $name,
			'label'    => (string) $label,
			'type'     => (string) $type,
			'required' => (bool) $required,
			'options'  => $options,
		);
	}

	/**
	 * Whether a prompt is visible on this site.
	 *
	 * @param Config $config Config.
	 * @param string $id     Prompt id.
	 * @return bool
	 */
	public static function visible( Config $config, $id ) {
		if ( ! $config->has_feature( 'prompts' ) ) {
			return false;
		}
		$defs = self::definitions( $config );
		if ( ! isset( $defs[ $id ] ) ) {
			return false;
		}
		$requires = isset( $defs[ $id ]['requires'] ) ? (string) $defs[ $id ]['requires'] : '';
		if ( 'woocommerce' === $requires && ! self::woocommerce_active() ) {
			return false;
		}
		return true;
	}

	/**
	 * Whether WooCommerce is active.
	 *
	 * @return bool
	 */
	public static function woocommerce_active() {
		return class_exists( 'WooCommerce' ) || defined( 'WC_VERSION' ) || defined( 'WOOCOMMERCE_VERSION' );
	}

	/**
	 * All visible prompts keyed by id.
	 *
	 * @param Config $config Config.
	 * @return array<string,array<string,mixed>>
	 */
	public static function all( Config $config ) {
		$out = array();
		foreach ( self::definitions( $config ) as $id => $def ) {
			if ( self::visible( $config, $id ) ) {
				$out[ $id ] = $def;
			}
		}
		return $out;
	}

	/**
	 * One prompt definition, or null.
	 *
	 * @param Config $config Config.
	 * @param string $id     Prompt id.
	 * @return array<string,mixed>|null
	 */
	public static function get( Config $config, $id ) {
		$all = self::all( $config );
		return isset( $all[ $id ] ) ? $all[ $id ] : null;
	}

	/**
	 * Ability subset for a prompt (definitions are trusted code, but filter to
	 * the global allow-list so a typo can never widen the subset).
	 *
	 * @param Config $config Config.
	 * @param string $id     Prompt id.
	 * @return array<int,string>
	 */
	public static function abilities_for( Config $config, $id ) {
		$def = self::get( $config, $id );
		if ( null === $def || empty( $def['abilities'] ) ) {
			return array();
		}
		return array_values(
			array_filter(
				(array) $def['abilities'],
				static function ( $short ) {
					return AllowList::is_allowed( $short );
				}
			)
		);
	}

	/**
	 * Validate and sanitise structured input for a prompt. Values become typed
	 * structured data, never concatenated into the prompt text.
	 *
	 * @param Config              $config Config.
	 * @param string              $id     Prompt id.
	 * @param array<string,mixed> $raw    Raw input.
	 * @return array<string,mixed>|\WP_Error
	 */
	public static function validate_input( Config $config, $id, array $raw ) {
		$def = self::get( $config, $id );
		if ( null === $def ) {
			return new \WP_Error( 'prompt_not_found', $config->i18n()->text( 'That prompt is not available.' ) );
		}
		$clean = array();
		foreach ( isset( $def['inputs'] ) ? (array) $def['inputs'] : array() as $field ) {
			$name = (string) $field['name'];
			$type = (string) $field['type'];
			$has  = array_key_exists( $name, $raw ) && '' !== trim( (string) $raw[ $name ] );
			if ( ! $has ) {
				if ( ! empty( $field['required'] ) ) {
					return new \WP_Error( 'missing_input', sprintf( $config->i18n()->text( 'Please fill in: %s' ), (string) $field['label'] ) );
				}
				continue;
			}
			switch ( $type ) {
				case 'post':
					$post = get_post( absint( $raw[ $name ] ) );
					if ( ! $post || ! is_object( $post ) || 'attachment' === (string) $post->post_type ) {
						return new \WP_Error( 'invalid_input', $config->i18n()->text( 'That post or page could not be found.' ) );
					}
					$clean[ $name ] = (int) $post->ID;
					break;
				case 'media':
					$post = get_post( absint( $raw[ $name ] ) );
					if ( ! $post || ! is_object( $post ) || 'attachment' !== (string) $post->post_type ) {
						return new \WP_Error( 'invalid_input', $config->i18n()->text( 'That image could not be found.' ) );
					}
					$clean[ $name ] = (int) $post->ID;
					break;
				case 'integer':
					$value = absint( $raw[ $name ] );
					if ( $value <= 0 || $value > 8000 ) {
						return new \WP_Error( 'invalid_input', $config->i18n()->text( 'That number is out of range.' ) );
					}
					$clean[ $name ] = (int) $value;
					break;
				case 'select':
					$value = sanitize_key( (string) $raw[ $name ] );
					$opts  = isset( $field['options'] ) ? (array) $field['options'] : array();
					if ( ! array_key_exists( $value, $opts ) ) {
						return new \WP_Error( 'invalid_input', $config->i18n()->text( 'Please choose one of the listed options.' ) );
					}
					$clean[ $name ] = $value;
					break;
				default:
					$value = sanitize_text_field( (string) $raw[ $name ] );
					if ( mb_strlen( $value, 'UTF-8' ) > 500 ) {
						$value = mb_substr( $value, 0, 500, 'UTF-8' );
					}
					$clean[ $name ] = $value;
					break;
			}
		}
		return $clean;
	}
}
