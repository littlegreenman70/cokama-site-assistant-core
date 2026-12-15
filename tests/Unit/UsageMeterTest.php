<?php
/**
 * Usage meter, monthly cap and cost estimate tests.
 *
 * @package Cokama\SiteAssistant\Core\Tests\Unit
 */

namespace Cokama\SiteAssistant\Core\Tests\Unit;

use Cokama\SiteAssistant\Core\Ai\UsageMeter;

final class UsageMeterTest extends UnitTestCase {

	public function test_records_tokens_per_month_and_marks_estimated() {
		$config = $this->config();
		$meter  = new UsageMeter( $config );
		$jan    = gmmktime( 12, 0, 0, 1, 15, 2026 );
		$feb    = gmmktime( 12, 0, 0, 2, 1, 2026 );
		$meter->record( 1000, 200, false, $jan );
		$meter->record( 500, 100, true, $jan );
		$meter->record( 300, 50, false, $feb );
		$this->assertSame( 1800, $meter->used_tokens( $jan ) );
		$this->assertSame( 350, $meter->used_tokens( $feb ) );
		$totals = $meter->monthly_totals( $jan );
		$this->assertSame( 2, $totals['calls'] );
		$this->assertSame( 1, $totals['estimated'] );
	}

	public function test_cap_is_enforced_at_limit_and_resets_next_month() {
		$config = $this->config();
		$this->options['cokama_sai_settings'] = array(
			'monthly_cap_tokens'       => 1500,
			'price_input_per_million'  => '',
			'price_output_per_million' => '',
			'remove_on_uninstall'      => false,
		);
		$meter = new UsageMeter( $config );
		$jan   = gmmktime( 12, 0, 0, 1, 15, 2026 );
		$feb   = gmmktime( 12, 0, 0, 2, 1, 2026 );
		$this->assertFalse( $meter->cap_reached( $jan ) );
		$meter->record( 1000, 500, false, $jan );
		$this->assertTrue( $meter->cap_reached( $jan ) );
		$this->assertFalse( $meter->cap_reached( $feb ) );
	}

	public function test_cost_estimate_is_null_without_prices_and_calculated_with_prices() {
		$config = $this->config();
		$meter  = new UsageMeter( $config );
		$this->assertNull( $meter->estimate_cost( 1000, 1000 ) );
		$this->options['cokama_sai_settings'] = array(
			'monthly_cap_tokens'       => 300000,
			'price_input_per_million'  => '0.5',
			'price_output_per_million' => '2',
			'remove_on_uninstall'      => false,
		);
		$this->assertEqualsWithDelta( 0.0025, $meter->estimate_cost( 1000, 1000 ), 0.000001 );
	}

	public function test_cap_zero_keeps_ai_off_while_checks_still_run() {
		$this->options['cokama_sai_settings'] = array(
			'monthly_cap_tokens'       => 0,
			'price_input_per_million'  => '',
			'price_output_per_million' => '',
			'remove_on_uninstall'      => false,
		);
		$meter = new UsageMeter( $this->config() );
		$this->assertTrue( $meter->cap_reached() );
	}
}
