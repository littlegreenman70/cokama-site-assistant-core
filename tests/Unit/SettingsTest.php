<?php
/**
 * Settings, pause button and kill switch tests.
 *
 * @package Cokama\SiteAssistant\Core\Tests\Unit
 */

namespace Cokama\SiteAssistant\Core\Tests\Unit;

use Cokama\SiteAssistant\Core\Runner;
use Cokama\SiteAssistant\Core\Settings;

final class SettingsTest extends UnitTestCase {

	public function test_defaults_and_sanitise() {
		$defaults = Settings::defaults();
		$this->assertSame( 300000, $defaults['monthly_cap_tokens'] );
		$this->assertSame( '', $defaults['price_input_per_million'] );
		$this->assertFalse( $defaults['remove_on_uninstall'] );

		$clean = Settings::sanitise(
			array(
				'monthly_cap_tokens'       => '-50',
				'price_input_per_million'  => '1,25',
				'price_output_per_million' => 'not-a-number',
				'remove_on_uninstall'      => '1',
			)
		);
		$this->assertSame( 50, $clean['monthly_cap_tokens'] );
		$this->assertSame( '1.25', $clean['price_input_per_million'] );
		$this->assertSame( '', $clean['price_output_per_million'] );
		$this->assertTrue( $clean['remove_on_uninstall'] );
	}

	public function test_save_reads_back_and_pause_stops_runs() {
		$config = $this->config();
		Settings::save( $config, array( 'monthly_cap_tokens' => 12345 ) );
		$this->assertSame( 12345, Settings::get( $config )['monthly_cap_tokens'] );
		$this->assertFalse( Settings::is_disabled( $config ) );
		Settings::set_paused( $config, true );
		$this->assertTrue( Settings::is_disabled( $config ) );

		$runner = new Runner( $config );
		$result = $runner->start( 'security', 1 );
		$this->assertWPErrorCode( $result, 'paused' );
	}

	/**
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_kill_switch_constant_stops_runs() {
		define( 'COKAMA_SA_DISABLED', true );
		$config = $this->config();
		$this->assertTrue( $config->is_constant_disabled() );
		$this->assertTrue( Settings::is_disabled( $config ) );
		$runner = new Runner( $config );
		$result = $runner->start( 'malware', 1 );
		$this->assertWPErrorCode( $result, 'disabled' );
	}

	private function assertWPErrorCode( $result, $code ) {
		$this->assertInstanceOf( \WP_Error::class, $result );
		$this->assertSame( $code, $result->get_error_code() );
	}
}
