<?php
/**
 * Token usage meter and monthly cap.
 *
 * @package Cokama\SiteAssistant\Core\Ai
 */

namespace Cokama\SiteAssistant\Core\Ai;

use Cokama\SiteAssistant\Core\Config;
use Cokama\SiteAssistant\Core\Settings;

/**
 * Records tokens in/out per month and enforces the cap.
 */
final class UsageMeter {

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
	 * Option name for a month.
	 *
	 * @param int|null $time Timestamp.
	 * @return string
	 */
	public function month_option( $time = null ) {
		return $this->config->option_name( 'usage_' . gmdate( 'Y_m', null === $time ? time() : (int) $time ) );
	}

	/**
	 * Totals for the month.
	 *
	 * @param int|null $time Timestamp.
	 * @return array{in:int,out:int,calls:int,estimated:int}
	 */
	public function monthly_totals( $time = null ) {
		$stored = get_option( $this->month_option( $time ), array() );
		$stored = is_array( $stored ) ? $stored : array();
		return array(
			'in'        => isset( $stored['in'] ) ? (int) $stored['in'] : 0,
			'out'       => isset( $stored['out'] ) ? (int) $stored['out'] : 0,
			'calls'     => isset( $stored['calls'] ) ? (int) $stored['calls'] : 0,
			'estimated' => isset( $stored['estimated'] ) ? (int) $stored['estimated'] : 0,
		);
	}

	/**
	 * Record one call.
	 *
	 * @param int      $tokens_in  Prompt tokens.
	 * @param int      $tokens_out Completion tokens.
	 * @param bool     $estimated  Whether the counts were estimated.
	 * @param int|null $time       Timestamp.
	 * @return void
	 */
	public function record( $tokens_in, $tokens_out, $estimated = false, $time = null ) {
		$totals               = $this->monthly_totals( $time );
		$totals['in']        += max( 0, (int) $tokens_in );
		$totals['out']       += max( 0, (int) $tokens_out );
		$totals['calls']     += 1;
		$totals['estimated'] += $estimated ? 1 : 0;
		update_option( $this->month_option( $time ), $totals, false );
	}

	/**
	 * Tokens used this month.
	 *
	 * @param int|null $time Timestamp.
	 * @return int
	 */
	public function used_tokens( $time = null ) {
		$totals = $this->monthly_totals( $time );
		return $totals['in'] + $totals['out'];
	}

	/**
	 * Monthly cap in tokens.
	 *
	 * @return int
	 */
	public function cap() {
		$settings = Settings::get( $this->config );
		return max( 0, (int) $settings['monthly_cap_tokens'] );
	}

	/**
	 * Whether the cap is reached.
	 *
	 * @param int|null $time Timestamp.
	 * @return bool
	 */
	public function cap_reached( $time = null ) {
		return $this->used_tokens( $time ) >= $this->cap();
	}

	/**
	 * Estimated cost in the currency configured on the site, or null when no
	 * prices are filled in.
	 *
	 * @param int $tokens_in  Prompt tokens.
	 * @param int $tokens_out Completion tokens.
	 * @return float|null
	 */
	public function estimate_cost( $tokens_in, $tokens_out ) {
		$settings = Settings::get( $this->config );
		$in       = '' === (string) $settings['price_input_per_million'] ? null : (float) $settings['price_input_per_million'];
		$out      = '' === (string) $settings['price_output_per_million'] ? null : (float) $settings['price_output_per_million'];
		if ( null === $in && null === $out ) {
			return null;
		}
		$cost = 0.0;
		if ( null !== $in ) {
			$cost += ( (int) $tokens_in / 1000000 ) * $in;
		}
		if ( null !== $out ) {
			$cost += ( (int) $tokens_out / 1000000 ) * $out;
		}
		return $cost;
	}
}
