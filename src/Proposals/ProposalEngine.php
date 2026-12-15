<?php
/**
 * Proposal creation, approval and bulk approval.
 *
 * @package Cokama\SiteAssistant\Core\Proposals
 */

namespace Cokama\SiteAssistant\Core\Proposals;

use Cokama\SiteAssistant\Core\Abilities\AllowList;
use Cokama\SiteAssistant\Core\Abilities\Capabilities;
use Cokama\SiteAssistant\Core\Config;
use Cokama\SiteAssistant\Core\Seo\SeoAdapter;
use Cokama\SiteAssistant\Core\Seo\SeoAdapters;
use Cokama\SiteAssistant\Core\Settings;
use Cokama\SiteAssistant\Core\Storage\Log;

/**
 * Every content change in the assistant goes through a proposal row and a
 * person approving it. Nothing here can be auto-approved.
 */
final class ProposalEngine {

	/**
	 * Config.
	 *
	 * @var Config
	 */
	private $config;

	/**
	 * Proposals storage.
	 *
	 * @var Proposals
	 */
	private $proposals;

	/**
	 * Restore/undo engine.
	 *
	 * @var RestoreEngine
	 */
	private $restore;

	/**
	 * SEO adapters.
	 *
	 * @var SeoAdapters
	 */
	private $seo;

	/**
	 * Log.
	 *
	 * @var Log
	 */
	private $log;

	/**
	 * @param Config              $config    Config.
	 * @param array<string,mixed> $overrides Optional proposals, restore, seo, log.
	 */
	public function __construct( Config $config, array $overrides = array() ) {
		$this->config    = $config;
		$this->proposals = isset( $overrides['proposals'] ) && $overrides['proposals'] instanceof Proposals ? $overrides['proposals'] : new Proposals( $config );
		$this->restore   = isset( $overrides['restore'] ) && $overrides['restore'] instanceof RestoreEngine ? $overrides['restore'] : new RestoreEngine( $config );
		$this->seo       = isset( $overrides['seo'] ) && $overrides['seo'] instanceof SeoAdapters ? $overrides['seo'] : new SeoAdapters();
		$this->log       = isset( $overrides['log'] ) && $overrides['log'] instanceof Log ? $overrides['log'] : new Log( $config );
	}

	/**
	 * Proposals storage.
	 *
	 * @return Proposals
	 */
	public function proposals() {
		return $this->proposals;
	}

	/**
	 * Create a pending proposal. Never changes content.
	 *
	 * @param string              $ability Ability short name.
	 * @param array<string,mixed> $input   Validated input.
	 * @param int                 $user_id User ID.
	 * @param array<string,mixed> $source  Optional source_chat and source_message.
	 * @return array<string,mixed>|\WP_Error
	 */
	public function create( $ability, array $input, $user_id, array $source = array() ) {
		$ability = (string) $ability;
		$i18n    = $this->config->i18n();
		if ( ! AllowList::is_proposal( $ability ) ) {
			return new \WP_Error( 'not_allowed', $i18n->text( 'Not allowed.' ) );
		}

		$built = $this->build_proposal( $ability, $input );
		if ( is_wp_error( $built ) ) {
			return $built;
		}
		$built['target_hash'] = TargetHasher::for_proposal( $this->config, $ability, (int) $built['target_id'], $built['after'], $this->seo );

		$id = $this->proposals->insert(
			array(
				'ability'        => $ability,
				'target_type'    => $built['target_type'],
				'target_id'      => $built['target_id'],
				'before'         => $built['before'],
				'after'          => $built['after'],
				'target_hash'    => $built['target_hash'],
				'created_by'     => (int) $user_id,
				'source_chat'    => isset( $source['chat_id'] ) ? (int) $source['chat_id'] : 0,
				'source_message' => isset( $source['message_id'] ) ? (int) $source['message_id'] : 0,
			)
		);
		if ( $id <= 0 ) {
			return new \WP_Error( 'proposal_insert_failed', $i18n->text( 'The proposal could not be saved.' ) );
		}
		$this->log( 'created', $ability, $id, $user_id, $built['target_type'] . ' ' . (int) $built['target_id'] );
		$proposal = $this->proposals->get( $id );
		return null === $proposal ? new \WP_Error( 'proposal_insert_failed', $i18n->text( 'The proposal could not be saved.' ) ) : $proposal;
	}

	/**
	 * Build before/after data for an ability.
	 *
	 * @param string              $ability Ability.
	 * @param array<string,mixed> $input   Input.
	 * @return array<string,mixed>|\WP_Error
	 */
	private function build_proposal( $ability, array $input ) {
		$i18n = $this->config->i18n();
		switch ( $ability ) {
			case 'propose-content-update':
				$post_id = isset( $input['post_id'] ) ? (int) $input['post_id'] : 0;
				$post    = get_post( $post_id );
				if ( ! $post || ! is_object( $post ) ) {
					return new \WP_Error( 'not_found', $i18n->text( 'That post could not be found.' ) );
				}
				$before = array(
					'title'   => (string) $post->post_title,
					'content' => (string) $post->post_content,
					'excerpt' => (string) $post->post_excerpt,
				);
				$after  = $before;
				$keys   = array(
					'title'   => 'text',
					'content' => 'content',
					'excerpt' => 'textarea',
				);
				$given  = 0;
				foreach ( $keys as $key => $kind ) {
					if ( array_key_exists( $key, $input ) ) {
						$after[ $key ] = $this->clean( $kind, $input[ $key ] );
						++$given;
					}
				}
				if ( 0 === $given ) {
					return new \WP_Error( 'empty_proposal', $i18n->text( 'Provide a title, content or excerpt to propose.' ) );
				}
				if ( $after === $before ) {
					return new \WP_Error( 'no_change', $i18n->text( 'The proposed content is identical to the current content.' ) );
				}
				return array(
					'target_type' => (string) $post->post_type,
					'target_id'   => $post_id,
					'before'      => $before,
					'after'       => $after,
				);

			case 'propose-new-draft':
				$after = array(
					'post_type' => isset( $input['post_type'] ) ? (string) $input['post_type'] : 'post',
					'title'     => $this->clean( 'text', isset( $input['title'] ) ? $input['title'] : '' ),
					'content'   => $this->clean( 'content', isset( $input['content'] ) ? $input['content'] : '' ),
					'excerpt'   => $this->clean( 'textarea', isset( $input['excerpt'] ) ? $input['excerpt'] : '' ),
					'status'    => 'draft',
				);
				if ( ! in_array( $after['post_type'], array( 'post', 'page' ), true ) ) {
					return new \WP_Error( 'post_type', $i18n->text( 'Only posts and pages can be created.' ) );
				}
				return array(
					'target_type' => $after['post_type'],
					'target_id'   => 0,
					'before'      => array(),
					'after'       => $after,
				);

			case 'propose-duplicate':
				$post_id = isset( $input['post_id'] ) ? (int) $input['post_id'] : 0;
				$post    = get_post( $post_id );
				if ( ! $post || ! is_object( $post ) ) {
					return new \WP_Error( 'not_found', $i18n->text( 'That post could not be found.' ) );
				}
				$terms = array();
				foreach ( array( 'category', 'post_tag' ) as $taxonomy ) {
					$list               = wp_get_object_terms( $post_id, $taxonomy, array( 'fields' => 'ids' ) );
					$terms[ $taxonomy ] = is_array( $list ) ? array_values( array_map( 'intval', $list ) ) : array();
				}
				$meta                      = array();
				$template                  = (string) get_post_meta( $post_id, '_wp_page_template', true );
				$meta['_wp_page_template'] = $template;
				$thumbnail                 = (int) get_post_thumbnail_id( $post_id );
				if ( $thumbnail > 0 ) {
					$meta['_thumbnail_id'] = $thumbnail;
				}
				$adapter = $this->seo->active();
				if ( null !== $adapter ) {
					$fields                              = $adapter->get_fields( $post_id );
					$meta[ $adapter->title_key() ]       = $fields['seo_title'];
					$meta[ $adapter->description_key() ] = $fields['meta_description'];
				}
				$before          = array(
					'post_type' => (string) $post->post_type,
					'title'     => (string) $post->post_title,
					'content'   => (string) $post->post_content,
					'excerpt'   => (string) $post->post_excerpt,
					'status'    => (string) $post->post_status,
					'terms'     => $terms,
					'meta'      => $meta,
				);
				$after           = $before;
				$after['status'] = 'draft';
				return array(
					'target_type' => (string) $post->post_type,
					'target_id'   => $post_id,
					'before'      => $before,
					'after'       => $after,
				);

			case 'propose-seo-fields':
				$post_id = isset( $input['post_id'] ) ? (int) $input['post_id'] : 0;
				$post    = get_post( $post_id );
				if ( ! $post || ! is_object( $post ) ) {
					return new \WP_Error( 'not_found', $i18n->text( 'That post could not be found.' ) );
				}
				$given = 0;
				foreach ( array( 'seo_title', 'meta_description' ) as $key ) {
					if ( array_key_exists( $key, $input ) ) {
						++$given;
					}
				}
				if ( 0 === $given ) {
					return new \WP_Error( 'empty_proposal', $i18n->text( 'Provide an SEO title or meta description to propose.' ) );
				}
				$adapter = $this->seo->active();
				if ( null === $adapter ) {
					$after = array(
						'adapter'          => '',
						'no_seo_plugin'    => true,
						'seo_title'        => isset( $input['seo_title'] ) ? $this->clean( 'text', $input['seo_title'] ) : '',
						'meta_description' => isset( $input['meta_description'] ) ? $this->clean( 'text', $input['meta_description'] ) : '',
					);
					return array(
						'target_type' => (string) $post->post_type,
						'target_id'   => $post_id,
						'before'      => array(
							'seo_title'        => '',
							'meta_description' => '',
						),
						'after'       => $after,
					);
				}
				$before = $adapter->get_fields( $post_id );
				$after  = array(
					'adapter'          => $adapter->slug(),
					'seo_title'        => array_key_exists( 'seo_title', $input ) ? $this->clean( 'text', $input['seo_title'] ) : $before['seo_title'],
					'meta_description' => array_key_exists( 'meta_description', $input ) ? $this->clean( 'text', $input['meta_description'] ) : $before['meta_description'],
				);
				if ( $after['seo_title'] === $before['seo_title'] && $after['meta_description'] === $before['meta_description'] ) {
					return new \WP_Error( 'no_change', $i18n->text( 'The proposed SEO fields are identical to the current fields.' ) );
				}
				return array(
					'target_type' => (string) $post->post_type,
					'target_id'   => $post_id,
					'before'      => $before,
					'after'       => $after,
				);

			case 'propose-alt-text':
				$attachment_id = isset( $input['attachment_id'] ) ? (int) $input['attachment_id'] : 0;
				$post          = get_post( $attachment_id );
				if ( ! $post || ! is_object( $post ) || 'attachment' !== (string) $post->post_type ) {
					return new \WP_Error( 'not_found', $i18n->text( 'That image could not be found.' ) );
				}
				$before = array( 'alt_text' => (string) get_post_meta( $attachment_id, '_wp_attachment_image_alt', true ) );
				$after  = array( 'alt_text' => $this->clean( 'text', isset( $input['alt_text'] ) ? $input['alt_text'] : '' ) );
				if ( $after['alt_text'] === $before['alt_text'] ) {
					return new \WP_Error( 'no_change', $i18n->text( 'The proposed alt text is identical to the current alt text.' ) );
				}
				return array(
					'target_type' => 'attachment',
					'target_id'   => $attachment_id,
					'before'      => $before,
					'after'       => $after,
				);

			case 'propose-excerpt-terms':
				$post_id = isset( $input['post_id'] ) ? (int) $input['post_id'] : 0;
				$post    = get_post( $post_id );
				if ( ! $post || ! is_object( $post ) ) {
					return new \WP_Error( 'not_found', $i18n->text( 'That post could not be found.' ) );
				}
				$categories = wp_get_object_terms( $post_id, 'category', array( 'fields' => 'ids' ) );
				$tags       = wp_get_object_terms( $post_id, 'post_tag', array( 'fields' => 'names' ) );
				$before     = array(
					'excerpt'    => (string) $post->post_excerpt,
					'categories' => is_array( $categories ) ? array_values( array_map( 'intval', $categories ) ) : array(),
					'tags'       => is_array( $tags ) ? array_values( array_map( 'strval', $tags ) ) : array(),
				);
				$after      = $before;
				$given      = 0;
				if ( array_key_exists( 'excerpt', $input ) ) {
					$after['excerpt'] = $this->clean( 'textarea', $input['excerpt'] );
					++$given;
				}
				if ( array_key_exists( 'categories', $input ) ) {
					$clean = array();
					foreach ( (array) $input['categories'] as $term_id ) {
						$term_id = (int) $term_id;
						$term    = term_exists( $term_id, 'category' );
						if ( ! $term ) {
							return new \WP_Error( 'invalid_term', $i18n->text( 'One of the categories does not exist.' ) );
						}
						$clean[] = $term_id;
					}
					$after['categories'] = array_values( array_unique( $clean ) );
					++$given;
				}
				if ( array_key_exists( 'tags', $input ) ) {
					$clean = array();
					foreach ( (array) $input['tags'] as $tag ) {
						$tag = $this->clean( 'text', $tag );
						if ( '' !== $tag ) {
							$clean[] = substr( $tag, 0, 60 );
						}
					}
					$after['tags'] = array_values( array_unique( $clean ) );
					++$given;
				}
				if ( 0 === $given ) {
					return new \WP_Error( 'empty_proposal', $i18n->text( 'Provide an excerpt, categories or tags to propose.' ) );
				}
				if ( $after === $before ) {
					return new \WP_Error( 'no_change', $i18n->text( 'The proposed excerpt and terms are identical to the current ones.' ) );
				}
				return array(
					'target_type' => (string) $post->post_type,
					'target_id'   => $post_id,
					'before'      => $before,
					'after'       => $after,
				);

			case 'propose-image-resize':
				$attachment_id = isset( $input['attachment_id'] ) ? (int) $input['attachment_id'] : 0;
				$post          = get_post( $attachment_id );
				if ( ! $post || ! is_object( $post ) || 'attachment' !== (string) $post->post_type ) {
					return new \WP_Error( 'not_found', $i18n->text( 'That image could not be found.' ) );
				}
				if ( ! wp_attachment_is_image( $attachment_id ) ) {
					return new \WP_Error( 'not_image', $i18n->text( 'That attachment is not an image.' ) );
				}
				$file = get_attached_file( $attachment_id );
				if ( ! $file || ! is_readable( $file ) ) {
					return new \WP_Error( 'missing_file', $i18n->text( 'The original image file could not be read.' ) );
				}
				$width    = isset( $input['width'] ) ? (int) $input['width'] : 0;
				$height   = isset( $input['height'] ) ? (int) $input['height'] : 0;
				$swap     = isset( $input['post_id'] ) ? (int) $input['post_id'] : 0;
				$pathinfo = pathinfo( (string) $file );
				$name     = $pathinfo['filename'] . '-' . $width . 'w.' . ( isset( $pathinfo['extension'] ) ? $pathinfo['extension'] : 'jpg' );
				$before   = array(
					'file'          => (string) $pathinfo['basename'],
					'old_thumbnail' => $swap > 0 ? (int) get_post_thumbnail_id( $swap ) : 0,
				);
				$after    = array(
					'attachment_id' => $attachment_id,
					'width'         => $width,
					'height'        => $height,
					'name'          => $name,
					'swap_post_id'  => $swap,
				);
				if ( $swap > 0 ) {
					$target = get_post( $swap );
					if ( ! $target || ! is_object( $target ) ) {
						return new \WP_Error( 'not_found', $i18n->text( 'That post could not be found.' ) );
					}
				}
				return array(
					'target_type' => 'attachment',
					'target_id'   => 0,
					'before'      => $before,
					'after'       => $after,
				);
		}
		return new \WP_Error( 'not_allowed', $i18n->text( 'Not allowed.' ) );
	}

	/**
	 * Sanitise one proposed field.
	 *
	 * @param string $kind  text, textarea or content.
	 * @param mixed  $value Raw value.
	 * @return string
	 */
	private function clean( $kind, $value ) {
		$value = (string) $value;
		if ( 'content' === $kind ) {
			return (string) wp_kses_post( $value );
		}
		if ( 'textarea' === $kind ) {
			return (string) sanitize_textarea_field( $value );
		}
		return (string) sanitize_text_field( $value );
	}

	/**
	 * Apply a pending proposal for an approver.
	 *
	 * @param int                 $id         Proposal ID.
	 * @param int                 $approver   Approving user ID.
	 * @param array<string,mixed> $overrides  Optional edits before approving.
	 * @return array<string,mixed>|\WP_Error
	 */
	public function apply( $id, $approver, array $overrides = array() ) {
		if ( Settings::is_disabled( $this->config ) ) {
			return new \WP_Error( 'disabled', __( 'Cokama Site Assistant Pro is paused.', 'cokama-site-assistant' ) );
		}
		$i18n     = $this->config->i18n();
		$approver = (int) $approver;
		$proposal = $this->proposals->get( (int) $id );
		if ( null === $proposal ) {
			return new \WP_Error( 'not_found', $i18n->text( 'That proposal could not be found.' ) );
		}
		$ability = (string) $proposal['ability'];
		if ( 'pending' !== $proposal['status'] ) {
			return new \WP_Error( 'not_pending', $i18n->text( 'That proposal is no longer waiting for approval.' ) );
		}

		$capability = Capabilities::can_approve( $ability, (int) $proposal['target_id'], $proposal['after'], $approver, $this->config );
		if ( true !== $capability ) {
			$this->log( 'rejected', $ability, (int) $id, $approver, 'approve:' . $capability );
			return new \WP_Error( 'capability', $i18n->text( 'You are not allowed to approve this proposal.' ) );
		}

		$after = $this->merge_overrides( $ability, $proposal['after'], $overrides );
		if ( $after !== $proposal['after'] ) {
			$proposal['after'] = $after;
			$this->proposals->update( (int) $id, array( 'after_json' => $after ) );
		}

		$current = TargetHasher::for_proposal( $this->config, $ability, (int) $proposal['target_id'], $after, $this->seo );
		if ( $current !== (string) $proposal['target_hash'] ) {
			$this->proposals->update(
				(int) $id,
				array(
					'status' => 'stale',
					'error'  => $i18n->text( 'The target changed since this proposal was created.' ),
				)
			);
			$this->log( 'stale', $ability, (int) $id, $approver, 'target changed' );
			return new \WP_Error( 'stale', $i18n->text( 'The target changed since this proposal was created, so it was not applied.' ) );
		}

		try {
			$result = $this->apply_change( $proposal, $after, $approver );
		} catch ( \Throwable $e ) {
			$result = new \WP_Error( 'apply_failed', $e->getMessage() );
		}
		if ( is_wp_error( $result ) ) {
			$this->proposals->update(
				(int) $id,
				array(
					'status' => 'failed',
					'error'  => $result->get_error_message(),
				)
			);
			$this->log( 'failed', $ability, (int) $id, $approver, $result->get_error_message() );
			return $result;
		}

		$this->proposals->update(
			(int) $id,
			array(
				'status'      => 'approved',
				'approved_by' => $approver,
				'approved_at' => gmdate( 'Y-m-d H:i:s' ),
				'undo_json'   => $result,
				'after_json'  => $after,
				'error'       => '',
			)
		);
		$this->log( 'approved', $ability, (int) $id, $approver, $this->applied_detail( $result ) );
		$updated = $this->proposals->get( (int) $id );
		return null === $updated ? new \WP_Error( 'not_found', $i18n->text( 'That proposal could not be found.' ) ) : $updated;
	}

	/**
	 * Merge "Edit then approve" changes into the proposed fields.
	 *
	 * @param string              $ability   Ability.
	 * @param array<string,mixed> $after     Proposed after fields.
	 * @param array<string,mixed> $overrides Edits.
	 * @return array<string,mixed>
	 */
	private function merge_overrides( $ability, array $after, array $overrides ) {
		if ( empty( $overrides ) ) {
			return $after;
		}
		$allowed = array(
			'propose-content-update' => array(
				'title'   => 'text',
				'content' => 'content',
				'excerpt' => 'textarea',
			),
			'propose-new-draft'      => array(
				'title'   => 'text',
				'content' => 'content',
				'excerpt' => 'textarea',
			),
			'propose-seo-fields'     => array(
				'seo_title'        => 'text',
				'meta_description' => 'text',
			),
			'propose-alt-text'       => array(
				'alt_text' => 'text',
			),
			'propose-excerpt-terms'  => array(
				'excerpt' => 'textarea',
			),
		);
		if ( ! isset( $allowed[ $ability ] ) ) {
			return $after;
		}
		foreach ( $allowed[ $ability ] as $key => $kind ) {
			if ( array_key_exists( $key, $overrides ) && array_key_exists( $key, $after ) ) {
				$after[ $key ] = $this->clean( $kind, $overrides[ $key ] );
			}
		}
		return $after;
	}

	/**
	 * Apply one proposal's change and return its undo data.
	 *
	 * @param array<string,mixed> $proposal Proposal.
	 * @param array<string,mixed> $after    Proposed fields (with edits).
	 * @param int                 $approver Approver ID.
	 * @return array<string,mixed>|\WP_Error Undo data.
	 */
	private function apply_change( array $proposal, array $after, $approver ) {
		$i18n      = $this->config->i18n();
		$ability   = (string) $proposal['ability'];
		$target_id = (int) $proposal['target_id'];

		switch ( $ability ) {
			case 'propose-content-update':
				$undo   = $this->restore->save_post_restore_point( $target_id );
				$update = array( 'ID' => $target_id );
				if ( array_key_exists( 'title', $after ) ) {
					$update['post_title'] = (string) $after['title'];
				}
				if ( array_key_exists( 'content', $after ) ) {
					$update['post_content'] = (string) $after['content'];
				}
				if ( array_key_exists( 'excerpt', $after ) ) {
					$update['post_excerpt'] = (string) $after['excerpt'];
				}
				$result = wp_update_post( wp_slash( $update ), true );
				if ( is_wp_error( $result ) ) {
					return $result;
				}
				$undo['applied_hash'] = TargetHasher::for_proposal( $this->config, $ability, $target_id, $after );
				return $undo;

			case 'propose-new-draft':
				$new_id = wp_insert_post(
					wp_slash(
						array(
							'post_title'   => (string) $after['title'],
							'post_content' => (string) $after['content'],
							'post_excerpt' => isset( $after['excerpt'] ) ? (string) $after['excerpt'] : '',
							'post_status'  => 'draft',
							'post_type'    => (string) $after['post_type'],
							'post_author'  => (int) $approver,
						)
					),
					true
				);
				if ( is_wp_error( $new_id ) ) {
					return $new_id;
				}
				return array(
					'created_id'   => (int) $new_id,
					'created_hash' => TargetHasher::post_hash( (int) $new_id ),
				);

			case 'propose-duplicate':
				$new_id = wp_insert_post(
					wp_slash(
						array(
							'post_title'   => (string) ( isset( $after['title'] ) ? $after['title'] : '' ),
							'post_content' => (string) ( isset( $after['content'] ) ? $after['content'] : '' ),
							'post_excerpt' => (string) ( isset( $after['excerpt'] ) ? $after['excerpt'] : '' ),
							'post_status'  => 'draft',
							'post_type'    => (string) ( isset( $after['post_type'] ) ? $after['post_type'] : 'post' ),
							'post_author'  => (int) $approver,
						)
					),
					true
				);
				if ( is_wp_error( $new_id ) ) {
					return $new_id;
				}
				$terms = isset( $after['terms'] ) && is_array( $after['terms'] ) ? $after['terms'] : array();
				foreach ( $terms as $taxonomy => $ids ) {
					if ( ! taxonomy_exists( (string) $taxonomy ) || empty( $ids ) ) {
						continue;
					}
					$set = wp_set_object_terms( (int) $new_id, array_values( array_map( 'intval', (array) $ids ) ), (string) $taxonomy );
					if ( is_wp_error( $set ) ) {
						$this->restore->discard_created_post( (int) $new_id );
						return $set;
					}
				}
				$meta = isset( $after['meta'] ) && is_array( $after['meta'] ) ? $after['meta'] : array();
				if ( isset( $meta['_thumbnail_id'] ) && (int) $meta['_thumbnail_id'] > 0 ) {
					set_post_thumbnail( (int) $new_id, (int) $meta['_thumbnail_id'] );
				}
				foreach ( $meta as $key => $value ) {
					if ( '_thumbnail_id' === $key ) {
						continue;
					}
					if ( '' === (string) $value ) {
						continue;
					}
					update_post_meta( (int) $new_id, (string) $key, wp_slash( $value ) );
				}
				return array(
					'created_id'   => (int) $new_id,
					'created_hash' => TargetHasher::post_hash( (int) $new_id ),
				);

			case 'propose-seo-fields':
				if ( ! empty( $after['no_seo_plugin'] ) || empty( $after['adapter'] ) ) {
					return new \WP_Error( 'no_seo_plugin', $i18n->text( 'No supported SEO plugin is active, so these SEO fields cannot be saved.' ) );
				}
				$adapter = $this->adapter_by_slug( (string) $after['adapter'] );
				if ( null === $adapter || ! $adapter->is_active() ) {
					return new \WP_Error( 'no_seo_plugin', $i18n->text( 'The SEO plugin for this proposal is not active, so these SEO fields cannot be saved.' ) );
				}
				$keys = array( $adapter->title_key(), $adapter->description_key() );
				$undo = $this->restore->save_meta_restore_point( $target_id, $keys );
				if ( array_key_exists( 'seo_title', $after ) ) {
					update_post_meta( $target_id, $adapter->title_key(), wp_slash( (string) $after['seo_title'] ) );
				}
				if ( array_key_exists( 'meta_description', $after ) ) {
					update_post_meta( $target_id, $adapter->description_key(), wp_slash( (string) $after['meta_description'] ) );
				}
				$undo['applied_hash'] = TargetHasher::for_proposal( $this->config, $ability, $target_id, $after, $this->seo );
				return $undo;

			case 'propose-alt-text':
				$undo = $this->restore->save_meta_restore_point( $target_id, array( '_wp_attachment_image_alt' ) );
				update_post_meta( $target_id, '_wp_attachment_image_alt', wp_slash( (string) $after['alt_text'] ) );
				$undo['applied_hash'] = TargetHasher::for_proposal( $this->config, $ability, $target_id, $after );
				return $undo;

			case 'propose-excerpt-terms':
				$undo = $this->restore->save_post_restore_point( $target_id );
				$undo = array_merge( $undo, $this->restore->save_terms_restore_point( $target_id, array( 'category', 'post_tag' ) ) );
				if ( array_key_exists( 'excerpt', $after ) ) {
					$result = wp_update_post(
						wp_slash(
							array(
								'ID'           => $target_id,
								'post_excerpt' => (string) $after['excerpt'],
							)
						),
						true
					);
					if ( is_wp_error( $result ) ) {
						return $result;
					}
				}
				if ( array_key_exists( 'categories', $after ) ) {
					$set = wp_set_object_terms( $target_id, array_values( array_map( 'intval', (array) $after['categories'] ) ), 'category' );
					if ( is_wp_error( $set ) ) {
						return $set;
					}
				}
				if ( array_key_exists( 'tags', $after ) ) {
					$set = wp_set_object_terms( $target_id, (array) $after['tags'], 'post_tag' );
					if ( is_wp_error( $set ) ) {
						return $set;
					}
				}
				$undo['applied_hash'] = TargetHasher::for_proposal( $this->config, $ability, $target_id, $after );
				return $undo;

			case 'propose-image-resize':
				return $this->apply_image_resize( $after );
		}
		return new \WP_Error( 'not_allowed', $i18n->text( 'Not allowed.' ) );
	}

	/**
	 * Create the resized copy as a new attachment and optionally swap it into a post.
	 *
	 * @param array<string,mixed> $after Proposed fields.
	 * @return array<string,mixed>|\WP_Error
	 */
	private function apply_image_resize( array $after ) {
		$i18n          = $this->config->i18n();
		$attachment_id = isset( $after['attachment_id'] ) ? (int) $after['attachment_id'] : 0;
		$width         = isset( $after['width'] ) ? (int) $after['width'] : 0;
		$height        = isset( $after['height'] ) ? (int) $after['height'] : 0;
		$swap_post_id  = isset( $after['swap_post_id'] ) ? (int) $after['swap_post_id'] : 0;
		$file          = get_attached_file( $attachment_id );
		if ( ! $file || ! is_readable( $file ) ) {
			return new \WP_Error( 'missing_file', $i18n->text( 'The original image file could not be read.' ) );
		}
		if ( ! function_exists( 'wp_generate_attachment_metadata' ) ) {
			require_once ABSPATH . 'wp-admin/includes/image.php';
		}
		$editor = wp_get_image_editor( $file );
		if ( is_wp_error( $editor ) ) {
			return $editor;
		}
		$resized = $editor->resize( $width, $height > 0 ? $height : null );
		if ( is_wp_error( $resized ) ) {
			return $resized;
		}
		$pathinfo = pathinfo( (string) $file );
		$filename = $pathinfo['filename'] . '-' . $width . 'w.' . ( isset( $pathinfo['extension'] ) ? $pathinfo['extension'] : 'jpg' );
		$filename = wp_unique_filename( $pathinfo['dirname'], $filename );
		$dest     = $pathinfo['dirname'] . '/' . $filename;
		$mime     = function_exists( 'wp_get_image_mime' ) ? (string) wp_get_image_mime( $file ) : (string) get_post_mime_type( $attachment_id );
		$saved    = $editor->save( $dest, $mime );
		if ( is_wp_error( $saved ) ) {
			return $saved;
		}
		$new_file = isset( $saved['path'] ) ? (string) $saved['path'] : $dest;
		$new_mime = isset( $saved['mime-type'] ) ? (string) $saved['mime-type'] : $mime;
		$new_id   = wp_insert_attachment(
			wp_slash(
				array(
					'post_mime_type' => $new_mime,
					'post_title'     => $filename,
					'post_content'   => '',
					'post_status'    => 'inherit',
				)
			),
			$new_file,
			0,
			true
		);
		if ( is_wp_error( $new_id ) ) {
			wp_delete_file( $new_file );
			return $new_id;
		}
		$new_id = (int) $new_id;
		$meta   = wp_generate_attachment_metadata( $new_id, $new_file );
		if ( is_array( $meta ) ) {
			wp_update_attachment_metadata( $new_id, $meta );
		}
		$alt = (string) get_post_meta( $attachment_id, '_wp_attachment_image_alt', true );
		if ( '' !== $alt ) {
			update_post_meta( $new_id, '_wp_attachment_image_alt', wp_slash( $alt ) );
		}
		$undo = array(
			'created_id'    => $new_id,
			'created_file'  => $new_file,
			'swap_post_id'  => $swap_post_id,
			'old_thumbnail' => $swap_post_id > 0 ? (int) get_post_thumbnail_id( $swap_post_id ) : 0,
			'swapped'       => false,
			'created_hash'  => TargetHasher::attachment_file_hash( $new_id ),
		);
		if ( $swap_post_id > 0 ) {
			if ( ! set_post_thumbnail( $swap_post_id, $new_id ) ) {
				$this->restore->discard_created_attachment( $new_id );
				return new \WP_Error( 'thumbnail_failed', $i18n->text( 'The resized image could not be set as the post featured image.' ) );
			}
			$undo['swapped'] = true;
		}
		return $undo;
	}

	/**
	 * Find an adapter by slug.
	 *
	 * @param string $slug Slug.
	 * @return SeoAdapter|null
	 */
	private function adapter_by_slug( $slug ) {
		foreach ( $this->seo->all() as $adapter ) {
			if ( $adapter->slug() === (string) $slug ) {
				return $adapter;
			}
		}
		return null;
	}

	/**
	 * Reject a pending proposal.
	 *
	 * @param int $id      Proposal ID.
	 * @param int $user_id User ID.
	 * @return array<string,mixed>|\WP_Error
	 */
	public function reject( $id, $user_id ) {
		if ( Settings::is_disabled( $this->config ) ) {
			return new \WP_Error( 'disabled', __( 'Cokama Site Assistant Pro is paused.', 'cokama-site-assistant' ) );
		}
		$i18n     = $this->config->i18n();
		$proposal = $this->proposals->get( (int) $id );
		if ( null === $proposal ) {
			return new \WP_Error( 'not_found', $i18n->text( 'That proposal could not be found.' ) );
		}
		if ( 'pending' !== $proposal['status'] ) {
			return new \WP_Error( 'not_pending', $i18n->text( 'That proposal is no longer waiting for approval.' ) );
		}
		$capability = Capabilities::can_approve( (string) $proposal['ability'], (int) $proposal['target_id'], $proposal['after'], (int) $user_id, $this->config );
		if ( true !== $capability ) {
			return new \WP_Error( 'capability', $i18n->text( 'You are not allowed to reject this proposal.' ) );
		}
		$this->proposals->update( (int) $id, array( 'status' => 'rejected' ) );
		$this->log( 'rejected', (string) $proposal['ability'], (int) $id, (int) $user_id, 'rejected by user' );
		return (array) $this->proposals->get( (int) $id );
	}

	/**
	 * Approve several proposals independently. One failure does not stop the rest.
	 *
	 * @param array<int,int>      $ids      Proposal IDs.
	 * @param int                 $approver Approver ID.
	 * @param array<string,mixed> $overrides Optional per-proposal edits keyed by ID.
	 * @return array<int,array{ok:bool,proposal?:array<string,mixed>,error?:string,code?:string}>
	 */
	public function bulk_apply( array $ids, $approver, array $overrides = array() ) {
		$results = array();
		foreach ( $ids as $id ) {
			$id    = (int) $id;
			$edits = isset( $overrides[ $id ] ) && is_array( $overrides[ $id ] ) ? $overrides[ $id ] : array();
			$one   = $this->apply( $id, $approver, $edits );
			if ( is_wp_error( $one ) ) {
				$results[ $id ] = array(
					'ok'    => false,
					'code'  => $one->get_error_code(),
					'error' => $one->get_error_message(),
				);
			} else {
				$results[ $id ] = array(
					'ok'       => true,
					'proposal' => $one,
				);
			}
		}
		return $results;
	}

	/**
	 * Undo an applied proposal after a stale check.
	 *
	 * @param int $id      Proposal ID.
	 * @param int $user_id User ID.
	 * @return array<string,mixed>|\WP_Error
	 */
	public function undo( $id, $user_id ) {
		if ( Settings::is_disabled( $this->config ) ) {
			return new \WP_Error( 'disabled', __( 'Cokama Site Assistant Pro is paused.', 'cokama-site-assistant' ) );
		}
		$i18n     = $this->config->i18n();
		$proposal = $this->proposals->get( (int) $id );
		if ( null === $proposal ) {
			return new \WP_Error( 'not_found', $i18n->text( 'That proposal could not be found.' ) );
		}
		if ( 'approved' !== $proposal['status'] ) {
			return new \WP_Error( 'not_applied', $i18n->text( 'Only an applied proposal can be undone.' ) );
		}
		$capability = Capabilities::can_approve( (string) $proposal['ability'], (int) $proposal['target_id'], $proposal['after'], (int) $user_id, $this->config );
		if ( true !== $capability ) {
			$this->log( 'failed', (string) $proposal['ability'], (int) $id, (int) $user_id, 'undo:' . $capability );
			return new \WP_Error( 'capability', $i18n->text( 'You are not allowed to undo this proposal.' ) );
		}
		$result = $this->restore->undo( $proposal, $proposal['undo'], (int) $user_id );
		if ( is_wp_error( $result ) ) {
			$this->log( 'failed', (string) $proposal['ability'], (int) $id, (int) $user_id, 'undo:' . $result->get_error_message() );
			return $result;
		}
		$this->proposals->update( (int) $id, array( 'status' => 'undone' ) );
		$this->log( 'undone', (string) $proposal['ability'], (int) $id, (int) $user_id, 'undone' );
		return (array) $this->proposals->get( (int) $id );
	}

	/**
	 * Short detail text for the log after an apply.
	 *
	 * @param array<string,mixed> $undo Undo data.
	 * @return string
	 */
	private function applied_detail( array $undo ) {
		if ( ! empty( $undo['created_id'] ) ) {
			return 'created ' . (int) $undo['created_id'];
		}
		return 'applied';
	}

	/**
	 * Append a proposal event to the plugin log.
	 *
	 * @param string $status  Log status.
	 * @param string $ability Ability.
	 * @param int    $id      Proposal ID.
	 * @param int    $user_id User ID.
	 * @param string $detail  Detail text.
	 * @return void
	 */
	private function log( $status, $ability, $id, $user_id, $detail ) {
		$this->log->insert(
			array(
				'time'               => gmdate( 'Y-m-d H:i:s' ),
				'user_id'            => (int) $user_id,
				'prompt'             => 'proposal',
				'status'             => (string) $status,
				'detail'             => trim( $ability . ' #' . (int) $id . ' ' . (string) $detail ),
				'disclaimer_version' => $this->config->disclaimer_version(),
			)
		);
	}
}
