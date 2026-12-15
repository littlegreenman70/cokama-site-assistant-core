<?php
/**
 * Deterministic fake AI gateway for unit, integration and smoke tests.
 *
 * @package Cokama\SiteAssistant\Core\Ai
 */

namespace Cokama\SiteAssistant\Core\Ai;

/**
 * Never contacts a network. Records every call so tests can inspect the payload.
 */
final class FakeAiGateway implements AiGateway {

	/**
	 * Queued results; when empty the default valid reply is generated.
	 *
	 * @var array<int,AiResult>
	 */
	private $queue = array();

	/**
	 * Whether the gateway reports a connected provider.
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
	 * Default failure/error result when not using generated replies.
	 *
	 * @var AiResult|null
	 */
	private $fixed = null;

	/**
	 * @param bool $available Whether the gateway is available.
	 */
	public function __construct( $available = true ) {
		$this->available = (bool) $available;
	}

	/**
	 * Gateway whose next reply is an error.
	 *
	 * @param string $message Error.
	 * @return FakeAiGateway
	 */
	public static function failing( $message = 'Fake provider failure' ) {
		$fake          = new self( true );
		$fake->queue[] = AiResult::failure( $message );
		$fake->fixed   = AiResult::failure( $message );
		return $fake;
	}

	/**
	 * Gateway returning an invalid JSON reply (for fallback tests).
	 *
	 * @return FakeAiGateway
	 */
	public static function invalid() {
		$fake          = new self( true );
		$fake->queue[] = AiResult::success( '{"not":"valid"}', 10, 5, false, 'Fake', 'fake-model' );
		$fake->queue[] = AiResult::success( '{"not":"valid"}', 10, 5, false, 'Fake', 'fake-model' );
		$fake->fixed   = AiResult::success( '{"not":"valid"}', 10, 5, false, 'Fake', 'fake-model' );
		return $fake;
	}

	/**
	 * Gateway with no provider connected.
	 *
	 * @return FakeAiGateway
	 */
	public static function unavailable() {
		return new self( false );
	}

	/**
	 * Queue a reply.
	 *
	 * @param AiResult $result Result.
	 * @return void
	 */
	public function enqueue( AiResult $result ) {
		$this->queue[] = $result;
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
	 * @param string              $system_instruction System instruction.
	 * @param string              $payload            Payload.
	 * @param array<string,mixed> $schema             Schema.
	 * @return AiResult
	 */
	public function generate( $system_instruction, $payload, array $schema ) {
		$this->calls[] = array(
			'system'  => $system_instruction,
			'payload' => $payload,
			'schema'  => $schema,
		);

		if ( ! empty( $this->queue ) ) {
			$next = array_shift( $this->queue );
			if ( null !== $next ) {
				return $next;
			}
		}
		if ( null !== $this->fixed ) {
			return $this->fixed;
		}
		if ( ! $this->available ) {
			return AiResult::failure( '' );
		}

		$decoded  = null;
		$findings = array();
		if ( preg_match( '/<findings_data>\s*(.*?)\s*<\/findings_data>/s', (string) $payload, $match ) ) {
			$decoded = json_decode( $match[1], true );
		}
		if ( is_array( $decoded ) ) {
			$findings = isset( $decoded['findings'] ) && is_array( $decoded['findings'] ) ? $decoded['findings'] : array();
		}
		$items = array();
		foreach ( $findings as $finding ) {
			if ( ! is_array( $finding ) || empty( $finding['id'] ) ) {
				continue;
			}
			$id      = (string) $finding['id'];
			$items[] = array(
				'id'                => $id,
				'plain_explanation' => 'Plain explanation for ' . $id . '.',
				'what_to_do'        => 'What to do for ' . $id . '.',
			);
		}
		$reply = array(
			'summary'  => 'This is a test summary of the check results.',
			'overall'  => 'needs attention',
			'findings' => $items,
		);
		return AiResult::success(
			(string) wp_json_encode( $reply ),
			(int) ceil( strlen( $system_instruction . $payload ) / 4 ),
			(int) ceil( strlen( (string) wp_json_encode( $reply ) ) / 4 ),
			true,
			'Fake AI',
			'fake-model'
		);
	}
}
