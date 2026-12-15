<?php
/**
 * Result of one AI gateway call.
 *
 * @package Cokama\SiteAssistant\Core\Ai
 */

namespace Cokama\SiteAssistant\Core\Ai;

/**
 * Plain value object returned by every AiGateway implementation.
 */
final class AiResult {

	/**
	 * @var bool
	 */
	public $ok;

	/**
	 * @var string
	 */
	public $text;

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
	 * @param array<string,mixed> $args Fields.
	 */
	private function __construct( array $args ) {
		$this->ok         = (bool) ( isset( $args['ok'] ) ? $args['ok'] : false );
		$this->text       = isset( $args['text'] ) ? (string) $args['text'] : '';
		$this->tokens_in  = isset( $args['tokens_in'] ) ? max( 0, (int) $args['tokens_in'] ) : 0;
		$this->tokens_out = isset( $args['tokens_out'] ) ? max( 0, (int) $args['tokens_out'] ) : 0;
		$this->estimated  = (bool) ( isset( $args['estimated'] ) ? $args['estimated'] : false );
		$this->provider   = isset( $args['provider'] ) ? (string) $args['provider'] : '';
		$this->model      = isset( $args['model'] ) ? (string) $args['model'] : '';
		$this->error      = isset( $args['error'] ) ? (string) $args['error'] : '';
	}

	/**
	 * Successful generation.
	 *
	 * @param string $text       Reply text.
	 * @param int    $tokens_in  Prompt tokens.
	 * @param int    $tokens_out Completion tokens.
	 * @param bool   $estimated  Whether token counts were estimated.
	 * @param string $provider   Provider name.
	 * @param string $model      Model name.
	 * @return AiResult
	 */
	public static function success( $text, $tokens_in, $tokens_out, $estimated, $provider = '', $model = '' ) {
		return new self(
			array(
				'ok'         => true,
				'text'       => $text,
				'tokens_in'  => $tokens_in,
				'tokens_out' => $tokens_out,
				'estimated'  => $estimated,
				'provider'   => $provider,
				'model'      => $model,
			)
		);
	}

	/**
	 * Failed generation.
	 *
	 * @param string $error Reason.
	 * @param string $provider Provider name if known.
	 * @param string $model Model name if known.
	 * @return AiResult
	 */
	public static function failure( $error, $provider = '', $model = '' ) {
		return new self(
			array(
				'ok'       => false,
				'error'    => $error,
				'provider' => $provider,
				'model'    => $model,
			)
		);
	}
}
