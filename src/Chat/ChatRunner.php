<?php
/**
 * Runs one chat message end to end.
 *
 * @package Cokama\SiteAssistant\Core\Chat
 */

namespace Cokama\SiteAssistant\Core\Chat;

use Cokama\SiteAssistant\Core\Abilities\AllowList;
use Cokama\SiteAssistant\Core\Abilities\Capabilities;
use Cokama\SiteAssistant\Core\Abilities\Dispatcher;
use Cokama\SiteAssistant\Core\Ai\PromptPayload;
use Cokama\SiteAssistant\Core\Ai\UsageMeter;
use Cokama\SiteAssistant\Core\Config;
use Cokama\SiteAssistant\Core\Disclaimer;
use Cokama\SiteAssistant\Core\Proposals\Proposals;
use Cokama\SiteAssistant\Core\Settings;
use Cokama\SiteAssistant\Core\Storage\Log;
use Cokama\SiteAssistant\Core\Storage\Reports;

/**
 * Preflight, history trimming, the manual function-call loop, persistence
 * and logging. Never lets WordPress or the provider execute a function.
 */
final class ChatRunner {

	/**
	 * History messages sent with one chat turn.
	 */
	const MAX_HISTORY = 20;

	/**
	 * Maximum input tokens per run.
	 */
	const MAX_INPUT_TOKENS = 20000;

	/**
	 * Maximum characters in one user message.
	 */
	const MAX_MESSAGE_CHARS = 4000;

	/**
	 * Config.
	 *
	 * @var Config
	 */
	private $config;

	/**
	 * Overrides.
	 *
	 * @var array<string,mixed>
	 */
	private $overrides;

	/**
	 * @param Config              $config    Config.
	 * @param array<string,mixed> $overrides Optional gateway, dispatcher, chats, meter, log, proposals.
	 */
	public function __construct( Config $config, array $overrides = array() ) {
		$this->config    = $config;
		$this->overrides = $overrides;
	}

	/**
	 * Chat gateway.
	 *
	 * @return ChatGateway
	 */
	public function gateway() {
		if ( isset( $this->overrides['gateway'] ) && $this->overrides['gateway'] instanceof ChatGateway ) {
			return $this->overrides['gateway'];
		}
		$smoke = defined( 'WP_DEBUG' ) && WP_DEBUG && getenv( 'COKAMA_SAP_SMOKE' )
			&& ( ( defined( 'COKAMA_SAP_FAKE_AI' ) && COKAMA_SAP_FAKE_AI ) || ( defined( 'COKAMA_SA_FAKE_AI' ) && COKAMA_SA_FAKE_AI ) );
		if ( $smoke ) {
			return new FakeChatGateway( true );
		}
		return new WpChatGateway( $this->config );
	}

	/**
	 * Dispatcher.
	 *
	 * @return Dispatcher
	 */
	private function dispatcher() {
		if ( isset( $this->overrides['dispatcher'] ) && $this->overrides['dispatcher'] instanceof Dispatcher ) {
			return $this->overrides['dispatcher'];
		}
		return new Dispatcher( $this->config, $this->overrides );
	}

	/**
	 * Chat store.
	 *
	 * @return ChatStore
	 */
	private function chats() {
		if ( isset( $this->overrides['chats'] ) && $this->overrides['chats'] instanceof ChatStore ) {
			return $this->overrides['chats'];
		}
		return new ChatStore( $this->config );
	}

	/**
	 * Proposals storage.
	 *
	 * @return Proposals
	 */
	private function proposals() {
		if ( isset( $this->overrides['proposals'] ) && $this->overrides['proposals'] instanceof Proposals ) {
			return $this->overrides['proposals'];
		}
		return new Proposals( $this->config );
	}

	/**
	 * Log.
	 *
	 * @return Log
	 */
	private function log() {
		if ( isset( $this->overrides['log'] ) && $this->overrides['log'] instanceof Log ) {
			return $this->overrides['log'];
		}
		return new Log( $this->config );
	}

	/**
	 * Usage meter.
	 *
	 * @return UsageMeter
	 */
	private function meter() {
		if ( isset( $this->overrides['meter'] ) && $this->overrides['meter'] instanceof UsageMeter ) {
			return $this->overrides['meter'];
		}
		return new UsageMeter( $this->config );
	}

	/**
	 * Kill switch, pause, role and disclaimer gate.
	 *
	 * @param int $user_id User ID.
	 * @return array{ok:bool,code:string,message:string}
	 */
	public function preflight( $user_id ) {
		$i18n = $this->config->i18n();
		if ( $this->config->is_constant_disabled() ) {
			$constant = $this->config->active_kill_switch();
			return array(
				'ok'      => false,
				'code'    => 'disabled',
				'message' => sprintf(
					/* translators: %s: constant name */
					$i18n->text( 'The assistant is switched off by the %s setting in wp-config.php.' ),
					'' !== $constant ? $constant : 'COKAMA_SAP_DISABLED'
				),
			);
		}
		if ( Settings::is_paused( $this->config ) ) {
			return array(
				'ok'      => false,
				'code'    => 'paused',
				'message' => $i18n->text( 'The assistant is paused. Turn it back on in Settings.' ),
			);
		}
		if ( ! Capabilities::can_use_chat( $user_id, $this->config ) ) {
			return array(
				'ok'      => false,
				'code'    => 'capability',
				'message' => $i18n->text( 'You are not allowed to use the assistant on this site.' ),
			);
		}
		if ( ! Disclaimer::is_accepted( $user_id, $this->config ) ) {
			return array(
				'ok'      => false,
				'code'    => 'disclaimer',
				'message' => $i18n->text( 'Please read and accept the disclaimer before using the assistant.' ),
			);
		}
		return array(
			'ok'      => true,
			'code'    => '',
			'message' => '',
		);
	}

	/**
	 * Send one user message in a chat.
	 *
	 * @param int                 $chat_id Existing chat ID, or 0 for a new chat.
	 * @param string              $message User message.
	 * @param int                 $user_id User ID.
	 * @param array<string,mixed> $options Optional allowed_abilities, title, report_prompt, report_extra.
	 * @return array<string,mixed>|\WP_Error
	 */
	public function send( $chat_id, $message, $user_id, array $options = array() ) {
		$i18n    = $this->config->i18n();
		$user_id = (int) $user_id;
		$gate    = $this->preflight( $user_id );
		if ( ! $gate['ok'] ) {
			return new \WP_Error( $gate['code'], $gate['message'], array( 'status' => 403 ) );
		}
		$message = trim( (string) sanitize_textarea_field( (string) $message ) );
		if ( '' === $message ) {
			return new \WP_Error( 'empty_message', $i18n->text( 'Please type a message.' ), array( 'status' => 400 ) );
		}
		if ( mb_strlen( $message, 'UTF-8' ) > self::MAX_MESSAGE_CHARS ) {
			return new \WP_Error( 'message_too_long', $i18n->text( 'That message is too long. Please shorten it.' ), array( 'status' => 400 ) );
		}
		if ( $this->meter()->cap_reached() ) {
			return new \WP_Error( 'capped', $i18n->text( 'The monthly AI token cap has been reached. Chat is paused until next month or until an administrator raises the cap in Settings. The security checks still work.' ), array( 'status' => 403 ) );
		}
		$gateway = $this->gateway();
		if ( ! $gateway->is_available() ) {
			return new \WP_Error( 'no_provider', $i18n->text( 'Chat is not available: connect a provider in Settings > Connectors.' ), array( 'status' => 503 ) );
		}

		$chats   = $this->chats();
		$chat_id = (int) $chat_id;
		if ( $chat_id > 0 ) {
			if ( null === $chats->get_chat( $chat_id, $user_id ) ) {
				return new \WP_Error( 'chat_not_found', $i18n->text( 'That chat could not be found.' ), array( 'status' => 404 ) );
			}
		} else {
			$title   = isset( $options['title'] ) && '' !== (string) $options['title'] ? (string) $options['title'] : ( function_exists( 'wp_trim_words' ) ? wp_trim_words( $message, 8, '' ) : mb_substr( $message, 0, 60, 'UTF-8' ) );
			$chat_id = $chats->create_chat( $user_id, $title );
			if ( $chat_id <= 0 ) {
				return new \WP_Error( 'chat_create_failed', $i18n->text( 'A new chat could not be created.' ), array( 'status' => 500 ) );
			}
		}

		$chats->add_message(
			array(
				'chat_id' => $chat_id,
				'user_id' => $user_id,
				'role'    => 'user',
				'content' => $message,
			)
		);

		$history = $this->trim_history( $chats->messages( $chat_id, $user_id, self::MAX_HISTORY ) );
		$turns   = array();
		foreach ( $history as $row ) {
			$turns[] = array(
				'role'    => 'assistant' === (string) $row['role'] ? 'assistant' : 'user',
				'content' => (string) $row['content'],
			);
		}

		$dispatcher = $this->dispatcher();
		$context    = array(
			'calls'             => 0,
			'proposals'         => 0,
			'chat_id'           => $chat_id,
			'message_id'        => 0,
			'proposals_created' => array(),
			'ability_subset'    => isset( $options['allowed_abilities'] ) ? array_values( array_map( 'strval', (array) $options['allowed_abilities'] ) ) : null,
		);
		$system     = SystemInstruction::text( $this->config );
		$meter      = $this->meter();
		$log        = $this->log();
		$started    = microtime( true );
		$tokens_in  = 0;
		$tokens_out = 0;
		$estimated  = false;
		$provider   = $gateway->provider_name();
		$model      = '';
		$reply      = '';
		$stopped    = false;
		$rounds     = 0;

		while ( $rounds < Dispatcher::MAX_CALLS + 1 ) {
			++$rounds;
			$ability_list = is_array( $context['ability_subset'] ) ? $context['ability_subset'] : AllowList::shorts();
			$result       = $gateway->send( $system, $turns, $ability_list, 'auto' );
			$tokens_in   += (int) $result->tokens_in;
			$tokens_out  += (int) $result->tokens_out;
			$estimated    = $estimated || (bool) $result->estimated;
			if ( '' !== (string) $result->provider ) {
				$provider = (string) $result->provider;
			}
			if ( '' !== (string) $result->model ) {
				$model = (string) $result->model;
			}
			if ( (int) $result->tokens_in > 0 || (int) $result->tokens_out > 0 ) {
				$meter->record( (int) $result->tokens_in, (int) $result->tokens_out, (bool) $result->estimated );
			}
			if ( ! $result->ok ) {
				$error = '' !== (string) $result->error ? (string) $result->error : $i18n->text( 'The AI provider did not reply.' );
				$log->insert(
					array(
						'time'               => gmdate( 'Y-m-d H:i:s' ),
						'user_id'            => $user_id,
						'prompt'             => 'chat',
						'status'             => 'failed',
						'tokens_in'          => $tokens_in,
						'tokens_out'         => $tokens_out,
						'tokens_estimated'   => $estimated,
						'provider'           => $provider,
						'model'              => $model,
						'duration_ms'        => (int) round( ( microtime( true ) - $started ) * 1000 ),
						'disclaimer_version' => $this->config->disclaimer_version(),
						'detail'             => substr( $error, 0, 255 ),
					)
				);
				return new \WP_Error( 'ai_error', sprintf( /* translators: %s: reason */ $i18n->text( 'The AI provider failed: %s' ), $error ), array( 'status' => 502 ) );
			}

			$calls = $result->function_calls;
			if ( empty( $calls ) ) {
				$reply = trim( (string) $result->text );
				break;
			}
			if ( '' !== trim( (string) $result->text ) ) {
				$turns[] = array(
					'role'    => 'assistant',
					'content' => (string) $result->text,
				);
			}
			foreach ( $calls as $call ) {
				if ( (int) $context['calls'] >= Dispatcher::MAX_CALLS ) {
					$stopped = true;
					break;
				}
				$name    = isset( $call['name'] ) ? (string) $call['name'] : '';
				$args    = isset( $call['args'] ) ? $call['args'] : array();
				$outcome = $dispatcher->dispatch( $name, $args, $user_id, $context );
				$short   = AllowList::resolve( $name );
				$payload = $outcome['ok']
					? array(
						'ok'     => true,
						'result' => $outcome['data'],
					)
					: array(
						'ok'    => false,
						'error' => isset( $outcome['error'] ) ? (string) $outcome['error'] : 'Not allowed.',
					);
				$turns[] = array(
					'role'    => 'tool',
					'name'    => '' !== $short ? $short : $name,
					'content' => (string) wp_json_encode( $payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ),
				);
				if ( (int) $context['calls'] >= Dispatcher::MAX_CALLS ) {
					$stopped = true;
				}
			}
			if ( $stopped ) {
				break;
			}
		}

		if ( $stopped && '' === $reply ) {
			$reply = $i18n->text( 'I stopped after the maximum of 8 tool calls for one message. Please ask me to continue.' );
		} elseif ( '' === $reply ) {
			$reply = $i18n->text( 'I did not get a reply. Please try again.' );
		}

		$assistant_id = $chats->add_message(
			array(
				'chat_id'            => $chat_id,
				'user_id'            => $user_id,
				'role'               => 'assistant',
				'content'            => $reply,
				'tokens_in'          => $tokens_in,
				'tokens_out'         => $tokens_out,
				'tokens_estimated'   => $estimated,
				'provider'           => $provider,
				'model'              => $model,
				'disclaimer_version' => $this->config->disclaimer_version(),
			)
		);
		$chats->touch_chat( $chat_id );

		$created = array();
		foreach ( $context['proposals_created'] as $proposal_id ) {
			$this->proposals()->update( (int) $proposal_id, array( 'source_message' => (int) $assistant_id ) );
			$proposal = $this->proposals()->get( (int) $proposal_id );
			if ( null !== $proposal ) {
				$created[] = $proposal;
			}
		}

		$log->insert(
			array(
				'time'               => gmdate( 'Y-m-d H:i:s' ),
				'user_id'            => $user_id,
				'prompt'             => 'chat',
				'status'             => 'ok',
				'tokens_in'          => $tokens_in,
				'tokens_out'         => $tokens_out,
				'tokens_estimated'   => $estimated,
				'provider'           => $provider,
				'model'              => $model,
				'duration_ms'        => (int) round( ( microtime( true ) - $started ) * 1000 ),
				'disclaimer_version' => $this->config->disclaimer_version(),
				'detail'             => sprintf( 'calls=%d proposals=%d', (int) $context['calls'], count( $created ) ),
			)
		);

		$report_id = 0;
		if ( isset( $options['report_prompt'] ) && '' !== (string) $options['report_prompt'] ) {
			$report_data = array(
				'prompt'     => (string) $options['report_prompt'],
				'overall'    => 'good',
				'summary'    => $reply,
				'ai'         => array(
					'status'   => 'ok',
					'provider' => $provider,
					'model'    => $model,
				),
				'reply'      => $reply,
				'proposals'  => count( $created ),
				'tool_calls' => (int) $context['calls'],
				'tokens_in'  => $tokens_in,
				'tokens_out' => $tokens_out,
				'inputs'     => isset( $options['inputs'] ) && is_array( $options['inputs'] ) ? $options['inputs'] : array(),
			);
			if ( isset( $options['findings'] ) && is_array( $options['findings'] ) ) {
				$report_data['findings'] = $options['findings'];
				$report_data['counts']   = \Cokama\SiteAssistant\Core\Reports\ReportBuilder::counts( $options['findings'] );
				$report_data['overall']  = \Cokama\SiteAssistant\Core\Reports\ReportBuilder::overall( $options['findings'] );
			}
			$report_id = ( new Reports( $this->config ) )->save( $report_data, $user_id );
		}

		return array(
			'report_id'         => (int) $report_id,
			'chat_id'           => $chat_id,
			'message_id'        => (int) $assistant_id,
			'reply'             => $reply,
			'reply_html'        => TextFormatter::to_html( $reply ),
			'proposals'         => $created,
			'tokens_in'         => $tokens_in,
			'tokens_out'        => $tokens_out,
			'estimated'         => $estimated,
			'provider'          => $provider,
			'model'             => $model,
			'tool_calls'        => (int) $context['calls'],
			'disclaimer_suffix' => $i18n->text( 'AI-generated. Use at your own peril.' ),
		);
	}

	/**
	 * Delete a user's own chat rows.
	 *
	 * @param int $chat_id Chat ID.
	 * @param int $user_id User ID.
	 * @return bool
	 */
	public function delete_chat( $chat_id, $user_id ) {
		return $this->chats()->delete_chat( (int) $chat_id, (int) $user_id );
	}

	/**
	 * Keep the last 20 messages and stay under the input token limit.
	 *
	 * @param array<int,array<string,mixed>> $rows Messages oldest first.
	 * @return array<int,array<string,mixed>>
	 */
	private function trim_history( array $rows ) {
		$rows  = array_slice( array_values( $rows ), -self::MAX_HISTORY );
		$cost  = static function ( array $items ) {
			$total = 200;
			foreach ( $items as $row ) {
				$total += (int) ceil( strlen( (string) $row['content'] ) / 4 ) + 8;
			}
			return $total;
		};
		$limit = min( self::MAX_INPUT_TOKENS, PromptPayload::MAX_INPUT_TOKENS );
		$count = count( $rows );
		while ( $count > 1 ) {
			if ( $cost( $rows ) <= $limit ) {
				break;
			}
			array_shift( $rows );
			--$count;
		}
		return $rows;
	}
}
