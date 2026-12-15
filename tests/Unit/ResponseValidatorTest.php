<?php
/**
 * AI response schema validation tests.
 *
 * @package Cokama\SiteAssistant\Core\Tests\Unit
 */

namespace Cokama\SiteAssistant\Core\Tests\Unit;

use Cokama\SiteAssistant\Core\Ai\ResponseValidator;
use Cokama\SiteAssistant\Core\Finding;
use Cokama\SiteAssistant\Core\Reports\ReportBuilder;

final class ResponseValidatorTest extends UnitTestCase {

	public function test_valid_json_is_accepted_and_sanitised() {
		$raw = json_encode(
			array(
				'summary'  => '<b>One</b> sentence. Two sentences. Three sentences.',
				'overall'  => 'needs attention',
				'findings' => array(
					array(
						'id'                => 'f1',
						'plain_explanation' => '<script>x</script>Plain.',
						'what_to_do'        => 'Do this.',
					),
				),
			)
		);
		$out = ResponseValidator::from_text( $raw );
		$this->assertIsArray( $out );
		$this->assertStringNotContainsString( '<b>', $out['summary'] );
		$this->assertSame( 'Plain.', $out['findings']['f1']['plain_explanation'] );
		$this->assertSame( 'needs attention', $out['overall'] );
	}

	public function test_fenced_json_is_parsed() {
		$raw = "```json\n" . json_encode(
			array(
				'summary'  => 'Summary.',
				'overall'  => 'good',
				'findings' => array(
					array( 'id' => 'f1', 'plain_explanation' => 'E', 'what_to_do' => 'A' ),
				),
			)
		) . "\n```";
		$this->assertIsArray( ResponseValidator::from_text( $raw ) );
	}

	public function test_invalid_json_returns_null() {
		$this->assertNull( ResponseValidator::from_text( 'not json' ) );
		$this->assertNull( ResponseValidator::from_text( json_encode( array( 'summary' => 'x' ) ) ) );
		$this->assertNull( ResponseValidator::from_text( json_encode( array( 'summary' => 'x', 'overall' => 'bad', 'findings' => array() ) ) ) );
		$this->assertNull( ResponseValidator::from_text( json_encode( array( 'summary' => 'x', 'overall' => 'good', 'findings' => array( array( 'id' => 'f1' ) ) ) ) ) );
	}

	public function test_word_limits_are_enforced() {
		$words = implode( ' ', array_fill( 0, 150, 'word' ) );
		$out   = ResponseValidator::from_text(
			json_encode(
				array(
					'summary'  => 'Summary.',
					'overall'  => 'good',
					'findings' => array(
						array( 'id' => 'f1', 'plain_explanation' => $words, 'what_to_do' => $words ),
					),
				)
			)
		);
		$parts = preg_split( '/\s+/', trim( str_replace( '…', '', $out['findings']['f1']['plain_explanation'] ) ) );
		$this->assertLessThanOrEqual( ResponseValidator::MAX_WORDS, count( $parts ) );
	}

	public function test_fallback_builder_uses_code_written_text() {
		$findings = array( new Finding( array( 'id' => 'f1', 'prompt' => 'malware', 'severity' => 'high', 'title' => 'Title', 'detail' => 'Detail', 'fix_steps' => 'Fix', 'evidence' => 'ev' ) ) );
		$report   = ReportBuilder::build( $this->config(), 'malware', $findings, null, array( 'status' => 'unavailable', 'message' => 'AI explanation not available.' ) );
		$this->assertSame( 'unavailable', $report['ai']['status'] );
		$this->assertSame( 'AI explanation not available.', $report['ai']['message'] );
		$this->assertSame( 'Title', $report['findings'][0]['title'] );
		$this->assertSame( 'Detail', $report['findings'][0]['plain_explanation'] );
		$this->assertSame( 'Fix', $report['findings'][0]['what_to_do'] );
		$this->assertFalse( $report['findings'][0]['ai'] );
		$this->assertSame( 'needs attention', $report['overall'] );
	}
}
