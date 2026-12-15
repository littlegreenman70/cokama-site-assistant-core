<?php
/**
 * Safe internal dispatcher for model function calls.
 *
 * @package Cokama\SiteAssistant\Core\Abilities
 */

namespace Cokama\SiteAssistant\Core\Abilities;

use Cokama\SiteAssistant\Core\Config;
use Cokama\SiteAssistant\Core\Proposals\ProposalEngine;
use Cokama\SiteAssistant\Core\Settings;
use Cokama\SiteAssistant\Core\Storage\Log;

/**
 * The provider never executes a function. Every function call comes here:
 * allow-list, argument schema, role and per-object capability, privacy
 * rules, call and proposal limits. Reads run straight away; proposals only
 * create a pending row for a person to approve.
 */
final class Dispatcher {

	/**
	 * Maximum function calls per chat message.
	 */
	const MAX_CALLS = 8;

	/**
	 * Maximum proposals per chat message.
	 */
	const MAX_PROPOSALS = 25;

	/**
	 * Config.
	 *
	 * @var Config
	 */
	private $config;

	/**
	 * Read abilities.
	 *
	 * @var ReadAbilities
	 */
	private $read;

	/**
	 * Proposal engine.
	 *
	 * @var ProposalEngine
	 */
	private $engine;

	/**
	 * Log.
	 *
	 * @var Log
	 */
	private $log;

	/**
	 * @param Config              $config    Config.
	 * @param array<string,mixed> $overrides Optional read, engine, log.
	 */
	public function __construct( Config $config, array $overrides = array() ) {
		$this->config = $config;
		$this->read   = isset( $overrides['read'] ) && $overrides['read'] instanceof ReadAbilities ? $overrides['read'] : new ReadAbilities( $config );
		$this->engine = isset( $overrides['engine'] ) && $overrides['engine'] instanceof ProposalEngine ? $overrides['engine'] : new ProposalEngine( $config, $overrides );
		$this->log    = isset( $overrides['log'] ) && $overrides['log'] instanceof Log ? $overrides['log'] : new Log( $config );
	}

	/**
	 * Dispatch one function call from the model.
	 *
	 * @param string                          $name    Function or ability name.
	 * @param array<string,mixed>|string|null $args Raw arguments from the model.
	 * @param int                             $user_id User ID.
	 * @param array<string,mixed>             $context Per-message counters and source.
	 * @return array{ok:bool,data?:mixed,error?:string}
	 */
	public function dispatch( $name, $args, $user_id, array &$context ) {
		$user_id = (int) $user_id;
		$context = array_merge(
			array(
				'calls'             => 0,
				'proposals'         => 0,
				'chat_id'           => 0,
				'message_id'        => 0,
				'proposals_created' => array(),
				'ability_subset'    => null,
			),
			$context
		);

		if ( Settings::is_disabled( $this->config ) ) {
			return $this->reject( $user_id, (string) $name, 'disabled', $context );
		}

		if ( (int) $context['calls'] >= self::MAX_CALLS ) {
			$short = AllowList::resolve( (string) $name );
			return $this->reject( $user_id, '' !== $short ? $short : (string) $name, 'call_limit', $context );
		}
		++$context['calls'];

		$short = AllowList::resolve( (string) $name );
		if ( '' === $short ) {
			return $this->reject( $user_id, (string) $name, 'not_allowed', $context );
		}
		if ( is_array( $context['ability_subset'] ) && ! in_array( $short, $context['ability_subset'], true ) ) {
			return $this->reject( $user_id, $short, 'outside_prompt', $context );
		}

		if ( is_string( $args ) ) {
			$decoded = json_decode( $args, true );
			$args    = is_array( $decoded ) ? $decoded : array();
		}
		if ( null === $args ) {
			$args = array();
		}
		if ( ! is_array( $args ) ) {
			return $this->reject( $user_id, $short, 'invalid_arguments', $context );
		}

		$schemas = AllowList::schemas( $this->config );
		$schema  = isset( $schemas[ $short ] ) ? $schemas[ $short ] : null;
		if ( ! is_array( $schema ) ) {
			return $this->reject( $user_id, $short, 'not_allowed', $context );
		}
		$errors = SchemaValidator::validate( $args, $schema );
		if ( ! empty( $errors ) ) {
			return $this->reject( $user_id, $short, 'schema: ' . (string) $errors[0], $context );
		}

		$capability = Capabilities::can_use_ability( $short, $args, $user_id, $this->config );
		if ( true !== $capability ) {
			return $this->reject( $user_id, $short, 'capability: ' . (string) $capability, $context );
		}

		if ( AllowList::is_proposal( $short ) ) {
			if ( (int) $context['proposals'] >= self::MAX_PROPOSALS ) {
				return $this->reject( $user_id, $short, 'proposal_limit', $context );
			}
			$created = $this->engine->create(
				$short,
				$args,
				$user_id,
				array(
					'chat_id'    => (int) $context['chat_id'],
					'message_id' => (int) $context['message_id'],
				)
			);
			if ( is_wp_error( $created ) ) {
				$this->write_log( $user_id, 'rejected', $short . ': create:' . $created->get_error_code() );
				return array(
					'ok'    => false,
					'error' => $created->get_error_message(),
				);
			}
			++$context['proposals'];
			$context['proposals_created'][] = (int) $created['id'];
			return array(
				'ok'   => true,
				'data' => array(
					'proposal_id' => (int) $created['id'],
					'ability'     => $short,
					'status'      => 'pending',
					'note'        => 'A proposal was created. Nothing changes until a person approves it.',
				),
			);
		}

		$result = $this->read->execute( $short, $args, $user_id );
		if ( is_wp_error( $result ) ) {
			$this->write_log( $user_id, 'rejected', $short . ': read:' . $result->get_error_code() );
			return array(
				'ok'    => false,
				'error' => $result->get_error_message(),
			);
		}
		return array(
			'ok'   => true,
			'data' => $result,
		);
	}

	/**
	 * Log a rejected call and return the generic "not allowed" answer.
	 *
	 * @param int                 $user_id User ID.
	 * @param string              $name    Requested name.
	 * @param string              $reason  Short reason code.
	 * @param array<string,mixed> $context Context.
	 * @return array{ok:bool,error:string}
	 */
	private function reject( $user_id, $name, $reason, array &$context ) {
		$clean = preg_replace( '/[^A-Za-z0-9_\-\/\.: #]/', '?', (string) $name );
		$this->write_log( (int) $user_id, 'rejected', substr( $clean . ': ' . (string) $reason, 0, 200 ) );
		return array(
			'ok'    => false,
			'error' => $this->config->i18n()->text( 'Not allowed.' ),
		);
	}

	/**
	 * Append one ability event to the log.
	 *
	 * @param int    $user_id User ID.
	 * @param string $status  Status.
	 * @param string $detail  Detail.
	 * @return void
	 */
	private function write_log( $user_id, $status, $detail ) {
		$this->log->insert(
			array(
				'time'               => gmdate( 'Y-m-d H:i:s' ),
				'user_id'            => (int) $user_id,
				'prompt'             => 'ability',
				'status'             => (string) $status,
				'detail'             => (string) $detail,
				'disclaimer_version' => $this->config->disclaimer_version(),
			)
		);
	}

	/**
	 * JSON schema for the JSON fallback mode.
	 *
	 * @return array<string,mixed>
	 */
	public function json_response_schema() {
		return array(
			'type'                 => 'object',
			'properties'           => array(
				'reply'   => array(
					'type'        => 'string',
					'description' => 'Plain-English answer for the site owner.',
				),
				'actions' => array(
					'type'        => 'array',
					'maxItems'    => self::MAX_CALLS,
					'description' => 'Ability calls to run, if any.',
					'items'       => array(
						'type'                 => 'object',
						'properties'           => array(
							'ability' => array(
								'type' => 'string',
								'enum' => AllowList::shorts(),
							),
							'input'   => array(
								'type' => 'object',
							),
						),
						'required'             => array( 'ability', 'input' ),
						'additionalProperties' => false,
					),
				),
			),
			'required'             => array( 'reply', 'actions' ),
			'additionalProperties' => false,
		);
	}
}
