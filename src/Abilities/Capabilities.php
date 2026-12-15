<?php
/**
 * Role, capability and privacy rules for every ability and approval.
 *
 * @package Cokama\SiteAssistant\Core\Abilities
 */

namespace Cokama\SiteAssistant\Core\Abilities;

use Cokama\SiteAssistant\Core\Config;
use Cokama\SiteAssistant\Core\Settings;

/**
 * Administrators can use everything. Editors (when enabled in Settings) get
 * chat and content proposals only: no security prompts, no site info, no
 * media resize and no Settings. Every check is enforced here, not only by
 * hiding controls.
 */
final class Capabilities {

	/**
	 * Abilities an Editor may use when "allow editors" is switched on.
	 *
	 * @var array<int,string>
	 */
	const EDITOR_ABILITIES = array(
		'list-content',
		'search-content',
		'read-content',
		'seo-scan',
		'propose-content-update',
		'propose-new-draft',
		'propose-duplicate',
		'propose-seo-fields',
		'propose-excerpt-terms',
	);

	/**
	 * Whether the user is an administrator.
	 *
	 * @param int $user_id User ID.
	 * @return bool
	 */
	public static function is_admin( $user_id ) {
		return user_can( (int) $user_id, 'manage_options' );
	}

	/**
	 * Whether the user may use the Chat tab at all.
	 *
	 * @param int    $user_id User ID.
	 * @param Config $config  Config.
	 * @return bool
	 */
	public static function can_use_chat( $user_id, Config $config ) {
		if ( self::is_admin( $user_id ) ) {
			return true;
		}
		$settings = Settings::get( $config );
		return ! empty( $settings['allow_editors'] ) && user_can( (int) $user_id, 'edit_posts' );
	}

	/**
	 * Post types the assistant may read and propose changes for.
	 *
	 * @param Config $config Config.
	 * @return array<int,string>
	 */
	public static function allowed_post_types( Config $config ) {
		$settings = Settings::get( $config );
		$excluded = isset( $settings['excluded_post_types'] ) && is_array( $settings['excluded_post_types'] ) ? $settings['excluded_post_types'] : array();
		$public   = get_post_types( array( 'public' => true ), 'names' );
		$allowed  = array();
		foreach ( (array) $public as $type ) {
			$type = (string) $type;
			if ( 'attachment' === $type || in_array( $type, $excluded, true ) ) {
				continue;
			}
			$allowed[] = $type;
		}
		foreach ( array( 'post', 'page' ) as $core ) {
			if ( ! in_array( $core, $excluded, true ) && ! in_array( $core, $allowed, true ) ) {
				$allowed[] = $core;
			}
		}
		return array_values( array_unique( $allowed ) );
	}

	/**
	 * Whether a post target is visible to the assistant under privacy settings.
	 *
	 * @param \WP_Post|object $post   Post.
	 * @param Config          $config Config.
	 * @return bool
	 */
	public static function post_visible( $post, Config $config ) {
		$settings = Settings::get( $config );
		$excluded = isset( $settings['excluded_post_types'] ) && is_array( $settings['excluded_post_types'] ) ? $settings['excluded_post_types'] : array();
		if ( in_array( (string) $post->post_type, $excluded, true ) ) {
			return false;
		}
		if ( ! empty( $settings['exclude_private'] ) ) {
			if ( 'private' === (string) $post->post_status || '' !== (string) $post->post_password ) {
				return false;
			}
		}
		return true;
	}

	/**
	 * Can this user use this ability with this input? Returns true or a short
	 * reason code for the log.
	 *
	 * @param string              $short   Short ability name.
	 * @param array<string,mixed> $input   Validated input.
	 * @param int                 $user_id User ID.
	 * @param Config              $config  Config.
	 * @return true|string
	 */
	public static function can_use_ability( $short, array $input, $user_id, Config $config ) {
		if ( ! AllowList::is_allowed( $short ) ) {
			return 'not_allowed';
		}
		$user_id = (int) $user_id;
		if ( ! self::is_admin( $user_id ) ) {
			$settings = Settings::get( $config );
			if ( empty( $settings['allow_editors'] ) || ! user_can( $user_id, 'edit_posts' ) ) {
				return 'capability';
			}
			if ( ! in_array( $short, self::EDITOR_ABILITIES, true ) ) {
				return 'editor_scope';
			}
		}

		switch ( $short ) {
			case 'site-info':
			case 'run-security-prompt':
			case 'health-check':
			case 'link-check':
			case 'accessibility-check':
				return self::is_admin( $user_id ) ? true : 'editor_scope';

			case 'list-content':
			case 'search-content':
				if ( isset( $input['post_type'] ) && '' !== (string) $input['post_type'] ) {
					return in_array( (string) $input['post_type'], self::allowed_post_types( $config ), true ) ? true : 'post_type';
				}
				return true;

			case 'seo-scan':
				if ( isset( $input['post_id'] ) ) {
					return self::can_use_post( (int) $input['post_id'], $user_id, $config );
				}
				if ( isset( $input['post_type'] ) && '' !== (string) $input['post_type'] ) {
					return in_array( (string) $input['post_type'], self::allowed_post_types( $config ), true ) ? true : 'post_type';
				}
				return true;

			case 'read-content':
			case 'propose-content-update':
			case 'propose-duplicate':
			case 'propose-seo-fields':
			case 'propose-excerpt-terms':
				return self::can_use_post( isset( $input['post_id'] ) ? (int) $input['post_id'] : 0, $user_id, $config );

			case 'propose-new-draft':
				$type = isset( $input['post_type'] ) ? (string) $input['post_type'] : '';
				if ( ! in_array( $type, array( 'post', 'page' ), true ) ) {
					return 'post_type';
				}
				if ( 'page' === $type ) {
					return user_can( $user_id, 'edit_pages' ) ? true : 'capability';
				}
				return user_can( $user_id, 'edit_posts' ) ? true : 'capability';

			case 'list-media':
				return user_can( $user_id, 'upload_files' ) ? true : 'capability';

			case 'read-media':
			case 'propose-alt-text':
				if ( ! user_can( $user_id, 'upload_files' ) ) {
					return 'capability';
				}
				return self::can_use_attachment( isset( $input['attachment_id'] ) ? (int) $input['attachment_id'] : 0, $user_id );

			case 'propose-image-resize':
				if ( ! user_can( $user_id, 'upload_files' ) ) {
					return 'capability';
				}
				$source = self::can_use_attachment( isset( $input['attachment_id'] ) ? (int) $input['attachment_id'] : 0, $user_id );
				if ( true !== $source ) {
					return $source;
				}
				if ( ! empty( $input['post_id'] ) ) {
					return self::can_use_post( (int) $input['post_id'], $user_id, $config );
				}
				return true;
		}
		return 'not_allowed';
	}

	/**
	 * Capability and privacy check for a post/page target.
	 *
	 * @param int    $post_id Post ID.
	 * @param int    $user_id User ID.
	 * @param Config $config  Config.
	 * @return true|string
	 */
	public static function can_use_post( $post_id, $user_id, Config $config ) {
		$post = get_post( (int) $post_id );
		if ( ! $post || ! is_object( $post ) ) {
			return 'not_found';
		}
		if ( 'attachment' === (string) $post->post_type ) {
			return 'post_type';
		}
		if ( ! in_array( (string) $post->post_type, self::allowed_post_types( $config ), true ) ) {
			return 'post_type';
		}
		if ( ! self::post_visible( $post, $config ) ) {
			return 'privacy';
		}
		return user_can( (int) $user_id, 'edit_post', (int) $post_id ) ? true : 'capability';
	}

	/**
	 * Capability check for an attachment target.
	 *
	 * @param int $attachment_id Attachment ID.
	 * @param int $user_id       User ID.
	 * @return true|string
	 */
	public static function can_use_attachment( $attachment_id, $user_id ) {
		$post = get_post( (int) $attachment_id );
		if ( ! $post || ! is_object( $post ) || 'attachment' !== (string) $post->post_type ) {
			return 'not_found';
		}
		if ( ! user_can( (int) $user_id, 'upload_files' ) ) {
			return 'capability';
		}
		return user_can( (int) $user_id, 'edit_post', (int) $attachment_id ) ? true : 'capability';
	}

	/**
	 * Whether a user may act on a proposal target at approval, reject or undo time.
	 *
	 * @param string              $ability   Short ability name.
	 * @param int                 $target_id Target ID.
	 * @param array<string,mixed> $after Proposal after fields.
	 * @param int                 $user_id   User ID.
	 * @param Config              $config    Config.
	 * @return true|string
	 */
	public static function can_approve( $ability, $target_id, array $after, $user_id, Config $config ) {
		$user_id = (int) $user_id;
		if ( in_array( $ability, array( 'propose-alt-text', 'propose-image-resize' ), true ) ) {
			if ( ! user_can( $user_id, 'upload_files' ) ) {
				return 'capability';
			}
			if ( 'propose-image-resize' === $ability ) {
				$source = isset( $after['attachment_id'] ) ? (int) $after['attachment_id'] : 0;
				$check  = self::can_use_attachment( $source, $user_id );
				if ( true !== $check ) {
					return $check;
				}
				if ( ! empty( $after['swap_post_id'] ) ) {
					return self::can_use_post( (int) $after['swap_post_id'], $user_id, $config );
				}
				return true;
			}
			return self::can_use_attachment( (int) $target_id, $user_id );
		}
		if ( 'propose-new-draft' === $ability ) {
			$type = isset( $after['post_type'] ) ? (string) $after['post_type'] : '';
			if ( ! in_array( $type, array( 'post', 'page' ), true ) ) {
				return 'post_type';
			}
			if ( 'page' === $type ) {
				return user_can( $user_id, 'edit_pages' ) ? true : 'capability';
			}
			return user_can( $user_id, 'edit_posts' ) ? true : 'capability';
		}
		return self::can_use_post( (int) $target_id, $user_id, $config );
	}
}
