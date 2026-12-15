<?php
/**
 * Redaction unit tests.
 *
 * @package Cokama\SiteAssistant\Core\Tests\Unit
 */

namespace Cokama\SiteAssistant\Core\Tests\Unit;

use Cokama\SiteAssistant\Core\Redactor;

final class RedactorTest extends UnitTestCase {

	public function test_text_redacts_email_ip_and_secrets() {
		$input = "Contact admin@example.com at 203.0.113.9 define( 'AUTH_KEY', 'super-secret-value' ); DB_PASSWORD=hunter2";
		$out   = Redactor::text( $input, array( 'hunter2' ), '/var/www/site/' );
		$this->assertStringNotContainsString( 'admin@example.com', $out );
		$this->assertStringNotContainsString( '203.0.113.9', $out );
		$this->assertStringNotContainsString( 'super-secret-value', $out );
		$this->assertStringNotContainsString( 'hunter2', $out );
		$this->assertStringContainsString( '[email]', $out );
		$this->assertStringContainsString( '[ip]', $out );
		$this->assertStringContainsString( '[redacted]', $out );
	}

	public function test_relative_path_strips_abspath_and_falls_back_to_wp_content() {
		$this->assertSame( 'wp-content/plugins/x/a.php', Redactor::relative_path( '/var/www/site/wp-content/plugins/x/a.php', '/var/www/site/' ) );
		$this->assertSame( 'wp-content/uploads/a.php', Redactor::relative_path( '/other/root/wp-content/uploads/a.php', '/var/www/site/' ) );
		$this->assertSame( 'a.php', Redactor::relative_path( '/somewhere/else/a.php', '/var/www/site/' ) );
	}

	public function test_admin_label_hides_username_and_formats_days() {
		$config = $this->config();
		$now    = 2000000000;
		$label  = Redactor::admin_label( 3, $now - ( 2 * 86400 ), $now, $config );
		$this->assertSame( 'Administrator #3 (created 2 days ago)', $label );
		$this->assertSame( 'Administrator #4 (created today)', Redactor::admin_label( 4, $now, $now, $config ) );
		$this->assertStringNotContainsString( 'adminuser', $label );
	}

	public function test_evidence_is_length_limited() {
		$out = Redactor::evidence( str_repeat( 'a', 500 ), $this->config() );
		$this->assertLessThanOrEqual( Redactor::EVIDENCE_LIMIT, strlen( $out ) );
	}

	public function test_text_redacts_long_blob_and_strips_tags() {
		$out = Redactor::text( '<script>alert(1)</script>' . str_repeat( 'A', 60 ) );
		$this->assertStringNotContainsString( '<script>', $out );
		$this->assertStringContainsString( '[redacted]', $out );
	}
}
