<?php
/**
 * Restore points and undo.
 *
 * @package Cokama\SiteAssistant\Core\Proposals
 */

namespace Cokama\SiteAssistant\Core\Proposals;

use Cokama\SiteAssistant\Core\Config;

/**
 * Saves restore points before a change and puts the old state back on undo.
 * The only delete in the whole plugin lives here: undoing a proposal that
 * created something deletes that one item, and only when it is unchanged.
 */
final class RestoreEngine {

	/**
	 * Config.
	 *
	 * @var Config
	 */
	private $config;

	/**
	 * @param Config $config Config.
	 */
	public function __construct( Config $config ) {
		$this->config = $config;
	}

	/**
	 * Save a revision (when revisions are on) and the old post fields.
	 *
	 * @param int $post_id Post ID.
	 * @return array<string,mixed>
	 */
	public function save_post_restore_point( $post_id ) {
		$post = get_post( (int) $post_id );
		$old  = array();
		if ( $post && is_object( $post ) ) {
			$old = array(
				'post_title'   => (string) $post->post_title,
				'post_content' => (string) $post->post_content,
				'post_excerpt' => (string) $post->post_excerpt,
				'post_status'  => (string) $post->post_status,
			);
		}
		$revision_id = 0;
		if ( function_exists( 'wp_save_post_revision' ) ) {
			$saved       = wp_save_post_revision( (int) $post_id );
			$revision_id = is_numeric( $saved ) ? (int) $saved : 0;
		}
		return array(
			'revision_id' => $revision_id,
			'old_fields'  => $old,
		);
	}

	/**
	 * Save current values of meta keys (including whether each key existed).
	 *
	 * @param int               $post_id Post ID.
	 * @param array<int,string> $keys    Meta keys.
	 * @return array{meta:array<string,array{exists:bool,value:mixed}>}
	 */
	public function save_meta_restore_point( $post_id, array $keys ) {
		$meta = array();
		foreach ( $keys as $key ) {
			$exists       = metadata_exists( 'post', (int) $post_id, $key );
			$meta[ $key ] = array(
				'exists' => $exists,
				'value'  => $exists ? get_post_meta( (int) $post_id, $key, true ) : '',
			);
		}
		return array( 'meta' => $meta );
	}

	/**
	 * Save current term IDs for taxonomies.
	 *
	 * @param int               $post_id    Post ID.
	 * @param array<int,string> $taxonomies Taxonomies.
	 * @return array{terms:array<string,array<int,int>>}
	 */
	public function save_terms_restore_point( $post_id, array $taxonomies ) {
		$terms = array();
		foreach ( $taxonomies as $taxonomy ) {
			$list               = wp_get_object_terms( (int) $post_id, $taxonomy, array( 'fields' => 'ids' ) );
			$terms[ $taxonomy ] = is_array( $list ) ? array_values( array_map( 'intval', $list ) ) : array();
		}
		return array( 'terms' => $terms );
	}

	/**
	 * Put old post fields back without touching the status.
	 *
	 * @param int                 $post_id Post ID.
	 * @param array<string,mixed> $old     Old fields.
	 * @return true|\WP_Error
	 */
	public function restore_post_fields( $post_id, array $old ) {
		$args = array( 'ID' => (int) $post_id );
		foreach ( array( 'post_title', 'post_content', 'post_excerpt' ) as $field ) {
			if ( array_key_exists( $field, $old ) ) {
				$args[ $field ] = (string) $old[ $field ];
			}
		}
		if ( count( $args ) < 2 ) {
			return true;
		}
		$result = wp_update_post( wp_slash( $args ), true );
		if ( is_wp_error( $result ) ) {
			return $result;
		}
		return true;
	}

	/**
	 * Put old meta values back.
	 *
	 * @param int                               $post_id Post ID.
	 * @param array<string,array<string,mixed>> $meta Meta restore data.
	 * @return void
	 */
	public function restore_meta( $post_id, array $meta ) {
		foreach ( $meta as $key => $entry ) {
			if ( ! is_array( $entry ) ) {
				continue;
			}
			if ( ! empty( $entry['exists'] ) ) {
				update_post_meta( (int) $post_id, (string) $key, wp_slash( $entry['value'] ) );
			} else {
				delete_post_meta( (int) $post_id, (string) $key );
			}
		}
	}

	/**
	 * Put old terms back.
	 *
	 * @param int                          $post_id Post ID.
	 * @param array<string,array<int,int>> $terms Terms by taxonomy.
	 * @return true|\WP_Error
	 */
	public function restore_terms( $post_id, array $terms ) {
		foreach ( $terms as $taxonomy => $ids ) {
			$result = wp_set_object_terms( (int) $post_id, array_values( array_map( 'intval', (array) $ids ) ), (string) $taxonomy );
			if ( is_wp_error( $result ) ) {
				return $result;
			}
		}
		return true;
	}

	/**
	 * Whether a created post is still exactly what we created and still a draft.
	 *
	 * @param int    $created_id   Post ID.
	 * @param string $created_hash Hash recorded after creation.
	 * @return true|\WP_Error
	 */
	public function check_created_post( $created_id, $created_hash ) {
		$post = get_post( (int) $created_id );
		if ( ! $post || ! is_object( $post ) ) {
			return new \WP_Error( 'undo_missing', $this->config->i18n()->text( 'The created item no longer exists.' ) );
		}
		if ( 'draft' !== (string) $post->post_status ) {
			return new \WP_Error( 'undo_changed', $this->config->i18n()->text( 'That item is no longer a draft, so it was not deleted.' ) );
		}
		if ( TargetHasher::post_hash( (int) $created_id ) !== (string) $created_hash ) {
			return new \WP_Error( 'undo_changed', $this->config->i18n()->text( 'That item was edited after it was created, so it was not deleted.' ) );
		}
		return true;
	}

	/**
	 * Discard a post that was created in the same approval request and failed
	 * before the proposal could be marked approved.
	 *
	 * @param int $post_id Post ID.
	 * @return void
	 */
	public function discard_created_post( $post_id ) {
		$id = (int) $post_id;
		if ( $id > 0 ) {
			wp_delete_post( $id, true );
		}
	}

	/**
	 * Discard an attachment created in the same approval request and failed
	 * before the proposal could be marked approved.
	 *
	 * @param int $attachment_id Attachment ID.
	 * @return void
	 */
	public function discard_created_attachment( $attachment_id ) {
		$id = (int) $attachment_id;
		if ( $id > 0 ) {
			wp_delete_attachment( $id, true );
		}
	}

	/**
	 * Undo one applied proposal.
	 *
	 * @param array<string,mixed> $proposal Proposal.
	 * @param array<string,mixed> $undo     Undo data.
	 * @param int                 $user_id  User ID.
	 * @return true|\WP_Error
	 */
	public function undo( array $proposal, array $undo, $user_id ) {
		unset( $user_id );
		$ability   = isset( $proposal['ability'] ) ? (string) $proposal['ability'] : '';
		$target_id = isset( $proposal['target_id'] ) ? (int) $proposal['target_id'] : 0;
		$after     = isset( $proposal['after'] ) && is_array( $proposal['after'] ) ? $proposal['after'] : array();

		switch ( $ability ) {
			case 'propose-content-update':
				$current = TargetHasher::for_proposal( $this->config, $ability, $target_id, $after );
				if ( ( isset( $undo['applied_hash'] ) ? (string) $undo['applied_hash'] : '' ) !== $current ) {
					return new \WP_Error( 'undo_stale', $this->config->i18n()->text( 'The content changed since this proposal was applied, so it was not undone.' ) );
				}
				return $this->restore_post_fields( $target_id, isset( $undo['old_fields'] ) ? (array) $undo['old_fields'] : array() );

			case 'propose-excerpt-terms':
				$current = TargetHasher::for_proposal( $this->config, $ability, $target_id, $after );
				if ( ( isset( $undo['applied_hash'] ) ? (string) $undo['applied_hash'] : '' ) !== $current ) {
					return new \WP_Error( 'undo_stale', $this->config->i18n()->text( 'The post changed since this proposal was applied, so it was not undone.' ) );
				}
				$old_fields = isset( $undo['old_fields'] ) && is_array( $undo['old_fields'] ) ? $undo['old_fields'] : array();
				$excerpt    = array( 'post_excerpt' => isset( $old_fields['post_excerpt'] ) ? (string) $old_fields['post_excerpt'] : '' );
				$restored   = $this->restore_post_fields( $target_id, $excerpt );
				if ( is_wp_error( $restored ) ) {
					return $restored;
				}
				return $this->restore_terms( $target_id, isset( $undo['terms'] ) ? (array) $undo['terms'] : array() );

			case 'propose-seo-fields':
				$current = TargetHasher::for_proposal( $this->config, $ability, $target_id, $after );
				if ( ( isset( $undo['applied_hash'] ) ? (string) $undo['applied_hash'] : '' ) !== $current ) {
					return new \WP_Error( 'undo_stale', $this->config->i18n()->text( 'The SEO fields changed since this proposal was applied, so they were not undone.' ) );
				}
				$this->restore_meta( $target_id, isset( $undo['meta'] ) ? (array) $undo['meta'] : array() );
				return true;

			case 'propose-alt-text':
				$current = TargetHasher::for_proposal( $this->config, $ability, $target_id, $after );
				if ( ( isset( $undo['applied_hash'] ) ? (string) $undo['applied_hash'] : '' ) !== $current ) {
					return new \WP_Error( 'undo_stale', $this->config->i18n()->text( 'The alt text changed since this proposal was applied, so it was not undone.' ) );
				}
				$this->restore_meta( $target_id, isset( $undo['meta'] ) ? (array) $undo['meta'] : array() );
				return true;

			case 'propose-new-draft':
			case 'propose-duplicate':
				$created_id   = isset( $undo['created_id'] ) ? (int) $undo['created_id'] : 0;
				$created_hash = isset( $undo['created_hash'] ) ? (string) $undo['created_hash'] : '';
				$check        = $this->check_created_post( $created_id, $created_hash );
				if ( is_wp_error( $check ) ) {
					return $check;
				}
				$deleted = wp_delete_post( $created_id, true );
				if ( ! $deleted ) {
					return new \WP_Error( 'undo_failed', $this->config->i18n()->text( 'The created draft could not be deleted.' ) );
				}
				return true;

			case 'propose-image-resize':
				$created_id   = isset( $undo['created_id'] ) ? (int) $undo['created_id'] : 0;
				$created_hash = isset( $undo['created_hash'] ) ? (string) $undo['created_hash'] : '';
				$post         = get_post( $created_id );
				if ( ! $post || ! is_object( $post ) || 'attachment' !== (string) $post->post_type ) {
					return new \WP_Error( 'undo_missing', $this->config->i18n()->text( 'The created image no longer exists.' ) );
				}
				if ( TargetHasher::attachment_file_hash( $created_id ) !== $created_hash ) {
					return new \WP_Error( 'undo_changed', $this->config->i18n()->text( 'The created image was changed after it was made, so it was not deleted.' ) );
				}
				$swap_post_id = isset( $undo['swap_post_id'] ) ? (int) $undo['swap_post_id'] : 0;
				if ( $swap_post_id > 0 && (int) get_post_thumbnail_id( $swap_post_id ) === $created_id ) {
					$old_thumbnail = isset( $undo['old_thumbnail'] ) ? (int) $undo['old_thumbnail'] : 0;
					if ( $old_thumbnail > 0 ) {
						set_post_thumbnail( $swap_post_id, $old_thumbnail );
					} else {
						delete_post_thumbnail( $swap_post_id );
					}
				} elseif ( $swap_post_id > 0 && (int) get_post_thumbnail_id( $swap_post_id ) !== $created_id && ! empty( $undo['swapped'] ) ) {
					return new \WP_Error( 'undo_changed', $this->config->i18n()->text( 'The post featured image changed since this proposal was applied, so it was not undone.' ) );
				}
				$deleted = wp_delete_attachment( $created_id, true );
				if ( ! $deleted ) {
					return new \WP_Error( 'undo_failed', $this->config->i18n()->text( 'The created image could not be deleted.' ) );
				}
				return true;
		}
		return new \WP_Error( 'undo_unsupported', $this->config->i18n()->text( 'This proposal cannot be undone.' ) );
	}
}
