<?php
/**
 * Result of one chat gateway round.
 *
 * @package Cokama\SiteAssistant\Core\Chat
 */

namespace Cokama\SiteAssistant\Core\Chat;

/**
 * Plain value object for one model reply, with optional function calls.
 */
final class ChatResult {

	/**
	 * @var bool
	 */
	public $ok;

	/**
	 * @var string
	 */
	public $text;

	/**
	 * Function calls requested by the model.
	 *
	 * @var array<int,array{id:string,name:string,args:mixed}>
	 */
	public $function_calls;

	/**
	 * @var int
	 */
	public $tokens_in;

	/**
	 * @var int
	 */
	public $tokens_out;

	/**
	 * @var bool
	 */
	public $estimated;

	/**
	 * @var string
	 */
	public $provider;

	/**
	 * @var string
	 */
	public $model;

	/**
	 * @var string
	 */
	public $error;

	/**
	 * Mode used: functions, json or none.
	 *
	 * @var string
	 */
	public $mode;

	/**
	 * @param array<string,mixed> $args Fields.
	 */
	private function __construct( array $args ) {
		$this->ok             = ! empty( $args['ok'] );
		$this->text           = isset( $args['text'] ) ? (string) $args['text'] : '';
		$this->function_calls = isset( $args['function_calls'] ) && is_array( $args['function_calls'] ) ? $args['function_calls'] : array();
		$this->tokens_in      = isset( $args['tokens_in'] ) ? max( 0, (int) $args['tokens_in'] ) : 0;
		$this->tokens_out     = isset( $args['tokens_out'] ) ? max( 0, (int) $args['tokens_out'] ) : 0;
		$this->estimated      = ! empty( $args['estimated'] );
		$this->provider       = isset( $args['provider'] ) ? (string) $args['provider'] : '';
		$this->model          = isset( $args['model'] ) ? (string) $args['model'] : '';
		$this->error          = isset( $args['error'] ) ? (string) $args['error'] : '';
		$this->mode           = isset( $args['mode'] ) ? (string) $args['mode'] : '';
	}

	/**
	 * Successful reply.
	 *
	 * @param array<string,mixed> $args Fields.
	 * @return ChatResult
	 */
	public static function success( array $args ) {
		$args['ok'] = true;
		return new self( $args );
	}

	/**
	 * Failed reply.
	 *
	 * @param string $error    Reason.
	 * @param string $provider Provider.
	 * @param string $model    Model.
	 * @return ChatResult
	 */
	public static function failure( $error, $provider = '', $model = '' ) {
		return new self(
			array(
				'ok'       => false,
				'error'    => (string) $error,
				'provider' => (string) $provider,
				'model'    => (string) $model,
			)
		);
	}
}
