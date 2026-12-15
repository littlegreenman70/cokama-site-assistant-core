<?php
/**
 * Structured finding produced by PHP checks.
 *
 * @package Cokama\SiteAssistant\Core
 */

namespace Cokama\SiteAssistant\Core;

/**
 * One issue (or informational item) found by a check. The AI only ever
 * explains these; it never creates them or decides whether they are true.
 */
final class Finding {

	/**
	 * Allowed severities, highest first.
	 *
	 * @var array<int,string>
	 */
	const SEVERITIES = array( 'critical', 'high', 'medium', 'low', 'info' );

	/**
	 * @var string
	 */
	public $id;

	/**
	 * @var string
	 */
	public $prompt;

	/**
	 * @var string
	 */
	public $severity;

	/**
	 * @var string
	 */
	public $title;

	/**
	 * @var string
	 */
	public $detail;

	/**
	 * @var string
	 */
	public $evidence;

	/**
	 * @var string
	 */
	public $fix_steps;

	/**
	 * @param array<string,mixed> $args Finding fields.
	 */
	public function __construct( array $args ) {
		$this->id        = isset( $args['id'] ) ? (string) $args['id'] : '';
		$this->prompt    = isset( $args['prompt'] ) ? (string) $args['prompt'] : '';
		$severity        = isset( $args['severity'] ) ? (string) $args['severity'] : 'info';
		$this->severity  = in_array( $severity, self::SEVERITIES, true ) ? $severity : 'info';
		$this->title     = isset( $args['title'] ) ? (string) $args['title'] : '';
		$this->detail    = isset( $args['detail'] ) ? (string) $args['detail'] : '';
		$this->evidence  = isset( $args['evidence'] ) ? (string) $args['evidence'] : '';
		$this->fix_steps = isset( $args['fix_steps'] ) ? (string) $args['fix_steps'] : '';
	}

	/**
	 * Rank a severity (higher is more serious).
	 *
	 * @param string $severity Severity.
	 * @return int
	 */
	public static function rank( $severity ) {
		$index = array_search( (string) $severity, self::SEVERITIES, true );
		return false === $index ? 0 : count( self::SEVERITIES ) - (int) $index;
	}

	/**
	 * Array shape for storage and AI payloads.
	 *
	 * @return array<string,string>
	 */
	public function to_array() {
		return array(
			'id'        => $this->id,
			'prompt'    => $this->prompt,
			'severity'  => $this->severity,
			'title'     => $this->title,
			'detail'    => $this->detail,
			'evidence'  => $this->evidence,
			'fix_steps' => $this->fix_steps,
		);
	}

	/**
	 * Rebuild from array.
	 *
	 * @param array<string,mixed> $data Stored fields.
	 * @return Finding
	 */
	public static function from_array( array $data ) {
		return new self( $data );
	}
}
