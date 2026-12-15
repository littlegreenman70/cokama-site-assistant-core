<?php
/**
 * Deterministic fake chat gateway for tests and smoke mode.
 *
 * @package Cokama\SiteAssistant\Core\Chat
 */

namespace Cokama\SiteAssistant\Core\Chat;

/**
 * Never contacts a network. Records every call so tests can inspect the turns.
 */
final class FakeChatGateway implements ChatGateway {

	/**
	 * Queued results.
	 *
	 * @var array<int,ChatResult>
	 */
	private $queue = array();

	/**
	 * Whether a provider is available.
	 *
	 * @var bool
	 */
	private $available;

	/**
	 * Recorded calls.
	 *
	 * @var array<int,array<string,mixed>>
	 */
	public $calls = array();

	/**
	 * @param bool $available Whether the gateway is available.
	 */
	public function __construct( $available = true ) {
		$this->available = (bool) $available;
	}

	/**
	 * @return bool
	 */
	public function is_available() {
		return $this->available;
	}

	/**
	 * @return string
	 */
	public function provider_name() {
		return $this->available ? 'Fake AI' : '';
	}

	/**
	 * Queue a plain text reply.
	 *
	 * @param string $text       Reply text.
	 * @param int    $tokens_in  Prompt tokens.
	 * @param int    $tokens_out Output tokens.
	 * @return void
	 */
	public function enqueue_text( $text, $tokens_in = 100, $tokens_out = 20 ) {
		$this->queue[] = ChatResult::success(
			array(
				'text'       => (string) $text,
				'tokens_in'  => (int) $tokens_in,
				'tokens_out' => (int) $tokens_out,
				'estimated'  => false,
				'provider'   => 'Fake AI',
				'model'      => 'fake-model',
				'mode'       => 'functions',
			)
		);
	}

	/**
	 * Queue a reply that asks for one or more function calls.
	 *
	 * @param array<int,array<string,mixed>> $calls Function calls (name, args, optional id).
	 * @param string                         $text  Optional preamble text.
	 * @return void
	 */
	public function enqueue_function_calls( array $calls, $text = '' ) {
		$normalised = array();
		foreach ( $calls as $index => $call ) {
			$normalised[] = array(
				'id'   => isset( $call['id'] ) ? (string) $call['id'] : 'call-' . (string) $index,
				'name' => isset( $call['name'] ) ? (string) $call['name'] : '',
				'args' => isset( $call['args'] ) ? $call['args'] : array(),
			);
		}
		$this->queue[] = ChatResult::success(
			array(
				'text'           => (string) $text,
				'function_calls' => $normalised,
				'tokens_in'      => 100,
				'tokens_out'     => 20,
				'estimated'      => false,
				'provider'       => 'Fake AI',
				'model'          => 'fake-model',
				'mode'           => 'functions',
			)
		);
	}

	/**
	 * Queue a failed reply.
	 *
	 * @param string $error Error.
	 * @return void
	 */
	public function enqueue_failure( $error = 'Fake provider failure' ) {
		$this->queue[] = ChatResult::failure( (string) $error, 'Fake AI', 'fake-model' );
	}

	/**
	 * @param string                          $system    System instruction.
	 * @param array<int,array<string,string>> $turns     Turns.
	 * @param array<int,string>               $abilities Abilities.
	 * @param string                          $mode      Mode.
	 * @return ChatResult
	 */
	public function send( $system, array $turns, array $abilities, $mode = 'auto' ) {
		$this->calls[] = array(
			'system'    => $system,
			'turns'     => $turns,
			'abilities' => $abilities,
			'mode'      => $mode,
		);
		if ( ! empty( $this->queue ) ) {
			$next = array_shift( $this->queue );
			if ( null !== $next ) {
				return $next;
			}
		}
		if ( ! $this->available ) {
			return ChatResult::failure( '' );
		}
		return ChatResult::success(
			array(
				'text'       => 'This is a test reply.',
				'tokens_in'  => 100,
				'tokens_out' => 20,
				'estimated'  => false,
				'provider'   => 'Fake AI',
				'model'      => 'fake-model',
				'mode'       => 'functions',
			)
		);
	}
}
