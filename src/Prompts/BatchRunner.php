<?php
/**
 * Batch runner for prompts 5 (whole-site SEO fix) and 8 (bulk image resize).
 *
 * @package Cokama\SiteAssistant\Core\Prompts
 */

namespace Cokama\SiteAssistant\Core\Prompts;

use Cokama\SiteAssistant\Core\Config;

/**
 * Splits the site's content or media into batches of 20 and runs a prompt on
 * each batch. Proposals still wait for a person to approve.
 */
final class BatchRunner {

	/**
	 * Default batch size.
	 */
	const BATCH_SIZE = 20;

	/**
	 * Safety cap on batches per run.
	 */
	const MAX_BATCHES = 50;

	/**
	 * Config.
	 *
	 * @var Config
	 */
	private $config;

	/**
	 * Overrides forwarded to PromptExecutor.
	 *
	 * @var array<string,mixed>
	 */
	private $overrides;

	/**
	 * @param Config              $config    Config.
	 * @param array<string,mixed> $overrides Optional gateway overrides.
	 */
	public function __construct( Config $config, array $overrides = array() ) {
		$this->config    = $config;
		$this->overrides = $overrides;
	}

	/**
	 * Whether a prompt runs in batches.
	 *
	 * @param string $prompt_id Prompt id.
	 * @return bool
	 */
	public function is_batched( $prompt_id ) {
		$def = Library::get( $this->config, $prompt_id );
		return null !== $def && ! empty( $def['batch'] );
	}

	/**
	 * Item IDs for a batch type.
	 *
	 * @param string $type content or media.
	 * @return array<int,int>
	 */
	public function items( $type ) {
		$args  = array(
			'post_type'      => 'media' === (string) $type ? 'attachment' : array( 'post', 'page' ),
			'post_status'    => 'media' === (string) $type ? 'inherit' : 'publish',
			'posts_per_page' => self::BATCH_SIZE * self::MAX_BATCHES,
			'orderby'        => 'ID',
			'order'          => 'ASC',
			'fields'         => 'ids',
			'no_found_rows'  => true,
		);
		$query = new \WP_Query( $args );
		return array_map( 'intval', (array) $query->posts );
	}

	/**
	 * Item IDs split into batches of 20 (maximum 50 batches).
	 *
	 * @param string $type content or media.
	 * @return array<int,array<int,int>>
	 */
	public function chunks( $type ) {
		$chunks = array_chunk( $this->items( $type ), self::BATCH_SIZE );
		return array_slice( $chunks, 0, self::MAX_BATCHES );
	}

	/**
	 * Run every batch.
	 *
	 * @param string              $prompt_id Prompt id.
	 * @param array<string,mixed> $inputs    Raw form input.
	 * @param int                 $user_id   Owner user ID.
	 * @return array<string,mixed>|\WP_Error
	 */
	public function run( $prompt_id, array $inputs, $user_id ) {
		$def = Library::get( $this->config, $prompt_id );
		if ( null === $def || empty( $def['batch'] ) ) {
			return new \WP_Error( 'not_batched', $this->config->i18n()->text( 'That prompt does not run in batches.' ) );
		}
		$batch        = (array) $def['batch'];
		$size         = max( 1, min( self::BATCH_SIZE, isset( $batch['size'] ) ? (int) $batch['size'] : self::BATCH_SIZE ) );
		$ids          = $this->items( isset( $batch['type'] ) ? (string) $batch['type'] : 'content' );
		$chunks       = array_slice( array_chunk( $ids, $size ), 0, self::MAX_BATCHES );
		$executor     = isset( $this->overrides['executor'] ) && is_callable( $this->overrides['executor'] ) ? $this->overrides['executor'] : array( new PromptExecutor( $this->config, $this->overrides ), 'run' );
		$reports      = array();
		$proposal_ids = array();
		$errors       = array();
		foreach ( $chunks as $index => $chunk ) {
			$result = call_user_func(
				$executor,
				$prompt_id,
				$inputs,
				$user_id,
				array(
					'batch'     => (int) $index + 1,
					'batch_ids' => array_values( array_map( 'intval', $chunk ) ),
				)
			);
			if ( is_wp_error( $result ) ) {
				$errors[] = $result->get_error_message();
				continue;
			}
			if ( ! empty( $result['report_id'] ) ) {
				$reports[] = (int) $result['report_id'];
			}
			if ( ! empty( $result['proposals'] ) && is_array( $result['proposals'] ) ) {
				foreach ( $result['proposals'] as $proposal ) {
					if ( isset( $proposal['id'] ) ) {
						$proposal_ids[] = (int) $proposal['id'];
					}
				}
			}
		}
		$total = 0;
		foreach ( $chunks as $chunk ) {
			$total += count( $chunk );
		}
		return array(
			'prompt'       => (string) $prompt_id,
			'total_items'  => $total,
			'batches'      => count( $chunks ),
			'report_ids'   => $reports,
			'proposal_ids' => $proposal_ids,
			'errors'       => $errors,
		);
	}
}
