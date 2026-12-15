<?php
/**
 * The eight read-only abilities.
 *
 * @package Cokama\SiteAssistant\Core\Abilities
 */

namespace Cokama\SiteAssistant\Core\Abilities;

use Cokama\SiteAssistant\Core\Config;
use Cokama\SiteAssistant\Core\Redactor;
use Cokama\SiteAssistant\Core\Runner;
use Cokama\SiteAssistant\Core\Seo\SeoAdapters;
use Cokama\SiteAssistant\Core\Settings;

/**
 * Read abilities run straight away, always checked against the user's
 * capabilities and the privacy settings. All text returned is treated as
 * untrusted data by the caller.
 */
final class ReadAbilities {

	/**
	 * Maximum characters of post content returned by read-content.
	 */
	const READ_CONTENT_LIMIT = 30000;

	/**
	 * Config.
	 *
	 * @var Config
	 */
	private $config;

	/**
	 * SEO adapters.
	 *
	 * @var SeoAdapters
	 */
	private $seo;

	/**
	 * Optional Runner overrides (tests and smoke).
	 *
	 * @var array<string,mixed>
	 */
	private $overrides;

	/**
	 * @param Config              $config    Config.
	 * @param array<string,mixed> $overrides Optional seo, runner.
	 */
	public function __construct( Config $config, array $overrides = array() ) {
		$this->config    = $config;
		$this->seo       = isset( $overrides['seo'] ) && $overrides['seo'] instanceof SeoAdapters ? $overrides['seo'] : new SeoAdapters();
		$this->overrides = $overrides;
	}

	/**
	 * Execute one read ability.
	 *
	 * @param string              $short Short ability name.
	 * @param array<string,mixed> $input Validated input.
	 * @param int                 $user_id User ID.
	 * @return array<string,mixed>|\WP_Error
	 */
	public function execute( $short, array $input, $user_id ) {
		unset( $user_id );
		switch ( (string) $short ) {
			case 'site-info':
				return $this->site_info();
			case 'run-security-prompt':
				return $this->run_security_prompt( isset( $input['prompt'] ) ? (string) $input['prompt'] : '' );
			case 'list-content':
				return $this->list_content( $input, '' );
			case 'search-content':
				return $this->list_content( $input, isset( $input['query'] ) ? (string) $input['query'] : '' );
			case 'read-content':
				return $this->read_content( isset( $input['post_id'] ) ? (int) $input['post_id'] : 0 );
			case 'seo-scan':
				return $this->seo_scan( $input );
			case 'list-media':
				return $this->list_media( $input );
			case 'read-media':
				return $this->read_media( isset( $input['attachment_id'] ) ? (int) $input['attachment_id'] : 0 );
			case 'health-check':
				return ( new \Cokama\SiteAssistant\Core\Checks\Health\HealthRunner() )->run();
			case 'link-check':
				return ( new \Cokama\SiteAssistant\Core\Checks\Links\LinkRunner( $this->config ) )->run( $input );
			case 'accessibility-check':
				return ( new \Cokama\SiteAssistant\Core\Checks\Accessibility\AccessibilityRunner() )->run( $input );
		}
		return new \WP_Error( 'not_allowed', $this->config->i18n()->text( 'Not allowed.' ) );
	}

	/**
	 * WordPress, PHP, theme and plugin information.
	 *
	 * @return array<string,mixed>
	 */
	private function site_info() {
		if ( ! function_exists( 'get_plugins' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}
		$plugins = function_exists( 'get_plugins' ) ? get_plugins() : array();
		$active  = (array) get_option( 'active_plugins', array() );
		$updates = get_site_transient( 'update_plugins' );
		$list    = array();
		foreach ( $plugins as $file => $plugin ) {
			$file   = (string) $file;
			$slug   = dirname( $file );
			$list[] = array(
				'name'             => isset( $plugin['Name'] ) ? (string) $plugin['Name'] : $file,
				'slug'             => '.' === $slug ? basename( $file, '.php' ) : $slug,
				'version'          => isset( $plugin['Version'] ) ? (string) $plugin['Version'] : '',
				'active'           => in_array( $file, $active, true ),
				'update_available' => is_object( $updates ) && isset( $updates->response ) && is_array( $updates->response ) && isset( $updates->response[ $file ] ),
			);
		}
		$theme = wp_get_theme();
		return array(
			'wordpress_version' => function_exists( 'get_bloginfo' ) ? (string) get_bloginfo( 'version' ) : '',
			'php_version'       => PHP_VERSION,
			'theme'             => array(
				'name'    => is_object( $theme ) ? (string) $theme->get( 'Name' ) : '',
				'version' => is_object( $theme ) ? (string) $theme->get( 'Version' ) : '',
			),
			'plugins'           => $list,
		);
	}

	/**
	 * Run one security prompt without the AI step and return redacted findings.
	 *
	 * @param string $prompt Prompt id.
	 * @return array<string,mixed>|\WP_Error
	 */
	private function run_security_prompt( $prompt ) {
		$overrides = isset( $this->overrides['runner'] ) && is_array( $this->overrides['runner'] ) ? $this->overrides['runner'] : array();
		$runner    = new Runner( $this->config, $overrides );
		$findings  = $runner->collect( $prompt );
		if ( is_wp_error( $findings ) ) {
			return $findings;
		}
		$abspath = defined( 'ABSPATH' ) ? (string) ABSPATH : '';
		$clean   = array();
		$counts  = array(
			'critical' => 0,
			'high'     => 0,
			'medium'   => 0,
			'low'      => 0,
			'info'     => 0,
		);
		foreach ( $findings as $finding ) {
			$severity = isset( $finding['severity'] ) ? (string) $finding['severity'] : 'info';
			if ( isset( $counts[ $severity ] ) ) {
				++$counts[ $severity ];
			}
			$clean[] = array(
				'id'        => isset( $finding['id'] ) ? (string) $finding['id'] : '',
				'severity'  => $severity,
				'title'     => Redactor::text( isset( $finding['title'] ) ? (string) $finding['title'] : '', array(), $abspath ),
				'detail'    => Redactor::text( isset( $finding['detail'] ) ? (string) $finding['detail'] : '', array(), $abspath ),
				'evidence'  => Redactor::evidence( isset( $finding['evidence'] ) ? (string) $finding['evidence'] : '', $this->config, $abspath ),
				'fix_steps' => Redactor::text( isset( $finding['fix_steps'] ) ? (string) $finding['fix_steps'] : '', array(), $abspath ),
			);
		}
		return array(
			'prompt'   => (string) $prompt,
			'counts'   => $counts,
			'findings' => $clean,
		);
	}

	/**
	 * List or search content.
	 *
	 * @param array<string,mixed> $input Input.
	 * @param string              $query Search query, or empty.
	 * @return array<string,mixed>|\WP_Error
	 */
	private function list_content( array $input, $query ) {
		$settings  = Settings::get( $this->config );
		$post_type = isset( $input['post_type'] ) && '' !== (string) $input['post_type'] ? (string) $input['post_type'] : 'post';
		$allowed   = Capabilities::allowed_post_types( $this->config );
		if ( ! in_array( $post_type, $allowed, true ) ) {
			return new \WP_Error( 'post_type', $this->config->i18n()->text( 'That post type is not available.' ) );
		}
		$status = isset( $input['status'] ) ? (string) $input['status'] : 'publish';
		if ( ! empty( $settings['exclude_private'] ) && 'private' === $status ) {
			return new \WP_Error( 'privacy', $this->config->i18n()->text( 'Private content is excluded by the privacy settings.' ) );
		}
		if ( ! empty( $settings['exclude_private'] ) && 'any' === $status ) {
			$statuses = array( 'publish', 'draft', 'pending' );
		} elseif ( 'any' === $status ) {
			$statuses = array( 'publish', 'draft', 'pending', 'private' );
		} else {
			$statuses = array( $status );
		}
		$page     = isset( $input['page'] ) ? max( 1, (int) $input['page'] ) : 1;
		$per_page = isset( $input['per_page'] ) ? max( 1, min( 50, (int) $input['per_page'] ) ) : 20;
		$args     = array(
			'post_type'           => $post_type,
			'post_status'         => $statuses,
			'posts_per_page'      => $per_page,
			'paged'               => $page,
			'orderby'             => 'modified',
			'order'               => 'DESC',
			'ignore_sticky_posts' => true,
		);
		if ( '' !== $query ) {
			$args['s'] = $query;
		}
		$query_obj = new \WP_Query( $args );
		$items     = array();
		foreach ( (array) $query_obj->posts as $post ) {
			if ( ! is_object( $post ) || ! Capabilities::post_visible( $post, $this->config ) ) {
				continue;
			}
			$items[] = $this->content_row( $post );
		}
		return array(
			'items'     => $items,
			'page'      => $page,
			'per_page'  => $per_page,
			'total'     => (int) $query_obj->found_posts,
			'has_more'  => $page < (int) $query_obj->max_num_pages,
			'post_type' => $post_type,
			'query'     => $query,
		);
	}

	/**
	 * Summary row for a post.
	 *
	 * @param object $post Post.
	 * @return array<string,mixed>
	 */
	private function content_row( $post ) {
		return array(
			'id'         => (int) $post->ID,
			'title'      => $this->plain( (string) $post->post_title ),
			'type'       => (string) $post->post_type,
			'status'     => (string) $post->post_status,
			'modified'   => (string) get_post_modified_time( 'c', true, $post ),
			'word_count' => $this->word_count( (string) $post->post_content ),
		);
	}

	/**
	 * Read one post or page as text.
	 *
	 * @param int $post_id Post ID.
	 * @return array<string,mixed>|\WP_Error
	 */
	private function read_content( $post_id ) {
		$post = get_post( (int) $post_id );
		if ( ! $post || ! is_object( $post ) ) {
			return new \WP_Error( 'not_found', $this->config->i18n()->text( 'That post could not be found.' ) );
		}
		if ( ! Capabilities::post_visible( $post, $this->config ) ) {
			return new \WP_Error( 'privacy', $this->config->i18n()->text( 'That post is excluded by the privacy settings.' ) );
		}
		$text      = $this->content_text( (string) $post->post_content );
		$truncated = false;
		if ( mb_strlen( $text, 'UTF-8' ) > self::READ_CONTENT_LIMIT ) {
			$text      = mb_substr( $text, 0, self::READ_CONTENT_LIMIT, 'UTF-8' );
			$truncated = true;
		}
		$adapter = $this->seo->active();
		$seo     = null === $adapter ? array(
			'seo_title'        => '',
			'meta_description' => '',
		) : $adapter->get_fields( (int) $post_id );
		$cats    = wp_get_object_terms( (int) $post_id, 'category', array( 'fields' => 'names' ) );
		$tags    = wp_get_object_terms( (int) $post_id, 'post_tag', array( 'fields' => 'names' ) );
		return array(
			'id'               => (int) $post->ID,
			'title'            => $this->plain( (string) $post->post_title ),
			'type'             => (string) $post->post_type,
			'status'           => (string) $post->post_status,
			'content'          => $text,
			'truncated'        => $truncated,
			'note'             => $truncated ? $this->config->i18n()->text( 'Content was cut at 30,000 characters.' ) : '',
			'excerpt'          => $this->plain( (string) $post->post_excerpt ),
			'seo_title'        => (string) $seo['seo_title'],
			'meta_description' => (string) $seo['meta_description'],
			'seo_plugin'       => null === $adapter ? '' : $adapter->slug(),
			'categories'       => is_array( $cats ) ? array_values( array_map( 'strval', $cats ) ) : array(),
			'tags'             => is_array( $tags ) ? array_values( array_map( 'strval', $tags ) ) : array(),
			'word_count'       => $this->word_count( (string) $post->post_content ),
		);
	}

	/**
	 * SEO scan for one post or a page of posts.
	 *
	 * @param array<string,mixed> $input Input.
	 * @return array<string,mixed>|\WP_Error
	 */
	private function seo_scan( array $input ) {
		$adapter = $this->seo->active();
		if ( ! empty( $input['post_id'] ) ) {
			$post = get_post( (int) $input['post_id'] );
			if ( ! $post || ! is_object( $post ) ) {
				return new \WP_Error( 'not_found', $this->config->i18n()->text( 'That post could not be found.' ) );
			}
			if ( ! Capabilities::post_visible( $post, $this->config ) ) {
				return new \WP_Error( 'privacy', $this->config->i18n()->text( 'That post is excluded by the privacy settings.' ) );
			}
			return array(
				'seo_plugin' => null === $adapter ? '' : $adapter->slug(),
				'items'      => array( $this->scan_post( $post, $adapter ) ),
				'note'       => null === $adapter ? $this->config->i18n()->text( 'No supported SEO plugin is active; the post title and excerpt were used.' ) : '',
			);
		}
		$settings = Settings::get( $this->config );
		$types    = isset( $input['post_type'] ) && '' !== (string) $input['post_type'] ? array( (string) $input['post_type'] ) : Capabilities::allowed_post_types( $this->config );
		$types    = array_values( array_intersect( $types, Capabilities::allowed_post_types( $this->config ) ) );
		if ( empty( $types ) ) {
			return new \WP_Error( 'post_type', $this->config->i18n()->text( 'That post type is not available.' ) );
		}
		$page     = isset( $input['page'] ) ? max( 1, (int) $input['page'] ) : 1;
		$per_page = isset( $input['per_page'] ) ? max( 1, min( 50, (int) $input['per_page'] ) ) : 20;
		$statuses = array( 'publish' );
		if ( empty( $settings['exclude_private'] ) ) {
			$statuses[] = 'private';
		}
		$query = new \WP_Query(
			array(
				'post_type'           => $types,
				'post_status'         => $statuses,
				'posts_per_page'      => $per_page,
				'paged'               => $page,
				'orderby'             => 'modified',
				'order'               => 'DESC',
				'ignore_sticky_posts' => true,
			)
		);
		$items = array();
		foreach ( (array) $query->posts as $post ) {
			if ( is_object( $post ) && Capabilities::post_visible( $post, $this->config ) ) {
				$items[] = $this->scan_post( $post, $adapter );
			}
		}
		return array(
			'seo_plugin' => null === $adapter ? '' : $adapter->slug(),
			'items'      => $items,
			'page'       => $page,
			'per_page'   => $per_page,
			'total'      => (int) $query->found_posts,
			'has_more'   => $page < (int) $query->max_num_pages,
			'note'       => null === $adapter ? $this->config->i18n()->text( 'No supported SEO plugin is active; the post title and excerpt were used.' ) : '',
		);
	}

	/**
	 * SEO checks for one post.
	 *
	 * @param object                                         $post    Post.
	 * @param \Cokama\SiteAssistant\Core\Seo\SeoAdapter|null $adapter Adapter.
	 * @return array<string,mixed>
	 */
	private function scan_post( $post, $adapter ) {
		$post_id   = (int) $post->ID;
		$title     = (string) $post->post_title;
		$seo       = null === $adapter ? array(
			'seo_title'        => '',
			'meta_description' => '',
		) : $adapter->get_fields( $post_id );
		$seo_title = (string) $seo['seo_title'];
		$desc      = (string) $seo['meta_description'];
		if ( '' === $seo_title ) {
			$seo_title = $title;
		}
		if ( '' === $desc ) {
			$desc = (string) $post->post_excerpt;
		}
		$title_length = mb_strlen( $seo_title, 'UTF-8' );
		$desc_length  = mb_strlen( $desc, 'UTF-8' );
		$content      = (string) $post->post_content;
		$issues       = array();
		if ( $title_length < 30 ) {
			$issues[] = 'title_too_short';
		}
		if ( $title_length > 60 ) {
			$issues[] = 'title_too_long';
		}
		if ( $desc_length < 50 ) {
			$issues[] = $desc_length > 0 ? 'meta_description_too_short' : 'missing_meta_description';
		}
		if ( $desc_length > 160 ) {
			$issues[] = 'meta_description_too_long';
		}
		$missing_alt = 0;
		if ( preg_match_all( '/<img\b[^>]*>/i', $content, $images ) ) {
			foreach ( $images[0] as $tag ) {
				if ( ! preg_match( '/\balt\s*=\s*(["\'])\s*\1/i', $tag ) ) {
					++$missing_alt;
				}
			}
		}
		if ( $missing_alt > 0 ) {
			$issues[] = 'missing_alt_text';
		}
		$headings = array();
		if ( preg_match_all( '/<h([1-6])\b/i', $content, $matches ) ) {
			foreach ( $matches[1] as $level ) {
				$headings[] = (int) $level;
			}
		}
		$h1_count      = count(
			array_filter(
				$headings,
				static function ( $level ) {
					return 1 === $level;
				}
			)
		);
		$heading_issue = '';
		if ( count( $headings ) > 0 ) {
			if ( 0 === $h1_count ) {
				$heading_issue = 'no_h1';
			} elseif ( $h1_count > 1 ) {
				$heading_issue = 'multiple_h1';
			} else {
				$previous = 0;
				foreach ( $headings as $level ) {
					if ( $previous > 0 && $level > $previous + 1 ) {
						$heading_issue = 'skipped_heading_level';
						break;
					}
					$previous = $level;
				}
			}
		}
		if ( '' !== $heading_issue ) {
			$issues[] = $heading_issue;
		}
		$words = $this->word_count( $content );
		if ( $words < 300 ) {
			$issues[] = 'thin_content';
		}
		return array(
			'id'                      => $post_id,
			'title'                   => $this->plain( $title ),
			'type'                    => (string) $post->post_type,
			'status'                  => (string) $post->post_status,
			'title_length'            => $title_length,
			'meta_description_length' => $desc_length,
			'missing_alt_count'       => $missing_alt,
			'h1_count'                => $h1_count,
			'heading_issue'           => $heading_issue,
			'word_count'              => $words,
			'issues'                  => $issues,
		);
	}

	/**
	 * List images in the media library.
	 *
	 * @param array<string,mixed> $input Input.
	 * @return array<string,mixed>
	 */
	private function list_media( array $input ) {
		$page     = isset( $input['page'] ) ? max( 1, (int) $input['page'] ) : 1;
		$per_page = isset( $input['per_page'] ) ? max( 1, min( 50, (int) $input['per_page'] ) ) : 20;
		$query    = new \WP_Query(
			array(
				'post_type'      => 'attachment',
				'post_status'    => 'inherit',
				'post_mime_type' => 'image',
				'posts_per_page' => $per_page,
				'paged'          => $page,
				'orderby'        => 'date',
				'order'          => 'DESC',
			)
		);
		$items    = array();
		foreach ( (array) $query->posts as $post ) {
			if ( is_object( $post ) ) {
				$items[] = $this->media_row( $post );
			}
		}
		return array(
			'items'    => $items,
			'page'     => $page,
			'per_page' => $per_page,
			'total'    => (int) $query->found_posts,
			'has_more' => $page < (int) $query->max_num_pages,
		);
	}

	/**
	 * Read one media item.
	 *
	 * @param int $attachment_id Attachment ID.
	 * @return array<string,mixed>|\WP_Error
	 */
	private function read_media( $attachment_id ) {
		$post = get_post( (int) $attachment_id );
		if ( ! $post || ! is_object( $post ) || 'attachment' !== (string) $post->post_type ) {
			return new \WP_Error( 'not_found', $this->config->i18n()->text( 'That image could not be found.' ) );
		}
		return $this->media_row( $post );
	}

	/**
	 * Media row.
	 *
	 * @param object $post Attachment post.
	 * @return array<string,mixed>
	 */
	private function media_row( $post ) {
		$id       = (int) $post->ID;
		$file     = get_attached_file( $id );
		$metadata = wp_get_attachment_metadata( $id );
		$used     = $this->media_usage( $id, (string) $file );
		return array(
			'id'        => $id,
			'file_name' => '' !== (string) $file ? basename( (string) $file ) : '',
			'size'      => ( '' !== (string) $file && is_readable( (string) $file ) ) ? (int) filesize( (string) $file ) : 0,
			'width'     => is_array( $metadata ) && isset( $metadata['width'] ) ? (int) $metadata['width'] : 0,
			'height'    => is_array( $metadata ) && isset( $metadata['height'] ) ? (int) $metadata['height'] : 0,
			'alt_text'  => (string) get_post_meta( $id, '_wp_attachment_image_alt', true ),
			'mime_type' => (string) get_post_mime_type( $id ),
			'parent_id' => (int) $post->post_parent,
			'used_in'   => $used,
		);
	}

	/**
	 * Where an image is used: parent post and posts whose content mentions it.
	 *
	 * @param int    $attachment_id Attachment ID.
	 * @param string $file          File path.
	 * @return array<int,array{id:int,title:string}>
	 */
	private function media_usage( $attachment_id, $file ) {
		$found = array();
		$post  = get_post( (int) $attachment_id );
		if ( $post && is_object( $post ) && (int) $post->post_parent > 0 ) {
			$parent = get_post( (int) $post->post_parent );
			if ( $parent && is_object( $parent ) ) {
				$found[ (int) $parent->ID ] = array(
					'id'    => (int) $parent->ID,
					'title' => $this->plain( (string) $parent->post_title ),
				);
			}
		}
		$types   = Capabilities::allowed_post_types( $this->config );
		$posts   = get_posts(
			array(
				'post_type'      => $types,
				'post_status'    => 'publish',
				'posts_per_page' => 100,
				'orderby'        => 'modified',
				'order'          => 'DESC',
			)
		);
		$needles = array( 'wp-image-' . (int) $attachment_id );
		if ( '' !== $file ) {
			$needles[] = basename( $file );
		}
		foreach ( $posts as $candidate ) {
			if ( ! is_object( $candidate ) || ! Capabilities::post_visible( $candidate, $this->config ) ) {
				continue;
			}
			$content = (string) $candidate->post_content;
			foreach ( $needles as $needle ) {
				if ( '' !== $needle && false !== strpos( $content, $needle ) ) {
					$found[ (int) $candidate->ID ] = array(
						'id'    => (int) $candidate->ID,
						'title' => $this->plain( (string) $candidate->post_title ),
					);
					break;
				}
			}
			if ( count( $found ) >= 10 ) {
				break;
			}
		}
		return array_values( $found );
	}

	/**
	 * Plain text content from post HTML, with emails and IPs redacted.
	 *
	 * @param string $html Post content.
	 * @return string
	 */
	private function content_text( $html ) {
		$text = wp_strip_all_tags( strip_shortcodes( (string) $html ) );
		$text = html_entity_decode( $text, ENT_QUOTES, 'UTF-8' );
		$base = defined( 'ABSPATH' ) ? (string) ABSPATH : '';
		$text = Redactor::text( $text, array(), $base );
		return $text;
	}

	/**
	 * Plain text for titles/excerpts with emails and IPs redacted.
	 *
	 * @param string $text Text.
	 * @return string
	 */
	private function plain( $text ) {
		$base = defined( 'ABSPATH' ) ? (string) ABSPATH : '';
		return Redactor::text( wp_strip_all_tags( html_entity_decode( (string) $text, ENT_QUOTES, 'UTF-8' ) ), array(), $base );
	}

	/**
	 * Word count of post HTML.
	 *
	 * @param string $html Content.
	 * @return int
	 */
	private function word_count( $html ) {
		$text = trim( wp_strip_all_tags( strip_shortcodes( (string) $html ) ) );
		if ( '' === $text ) {
			return 0;
		}
		return (int) preg_match_all( '/\S+/u', $text );
	}
}
