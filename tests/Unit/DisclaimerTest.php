<?php
/**
 * Disclaimer acceptance gate tests.
 *
 * @package Cokama\SiteAssistant\Core\Tests\Unit
 */

namespace Cokama\SiteAssistant\Core\Tests\Unit;

use Cokama\SiteAssistant\Core\Disclaimer;
use Cokama\SiteAssistant\Core\Runner;

final class DisclaimerTest extends UnitTestCase {

	public function test_acceptance_is_per_user_versioned_and_requires_acceptance_after_bump() {
		$config = $this->config();
		$this->assertFalse( Disclaimer::is_accepted( 7, $config ) );
		Disclaimer::accept( 7, $config, 1700000000 );
		$this->assertTrue( Disclaimer::is_accepted( 7, $config ) );
		$this->assertFalse( Disclaimer::is_accepted( 8, $config ) );

		$bumped = $this->config( array( 'disclaimer_version' => '2.0' ) );
		$this->assertFalse( Disclaimer::is_accepted( 7, $bumped ) );
		Disclaimer::accept( 7, $bumped );
		$this->assertTrue( Disclaimer::is_accepted( 7, $bumped ) );
	}

	public function test_runs_are_blocked_until_disclaimer_accepted() {
		$config = $this->config();
		$runner = new Runner( $config );
		$result = $runner->start( 'security', 7 );
		$this->assertInstanceOf( \WP_Error::class, $result );
		$this->assertSame( 'disclaimer', $result->get_error_code() );
	}

	public function test_full_and_short_disclaimer_text_are_present() {
		$config = $this->config();
		$this->assertStringContainsString( 'Use at your own peril', Disclaimer::short_text( $config ) );
		$this->assertStringContainsString( 'at your own risk', Disclaimer::full_text( $config ) );
	}
}
