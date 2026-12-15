<?php
/**
 * Builds a report from code findings plus an optional validated AI reply.
 *
 * @package Cokama\SiteAssistant\Core\Reports
 */

namespace Cokama\SiteAssistant\Core\Reports;

use Cokama\SiteAssistant\Core\Config;
use Cokama\SiteAssistant\Core\Finding;
use Cokama\SiteAssistant\Core\Prompts\Catalog;

/**
 * Code-written fallback text is always present; AI text only replaces the
 * plain-English sentences, never the findings or the overall status.
 */
final class ReportBuilder {

	/**
	 * Overall status computed from code findings.
	 *
	 * @param array<int,array<string,mixed>> $findings Findings.
	 * @return string good|needs attention|urgent
	 */
	public static function overall( array $findings ) {
		$overall = 'good';
		foreach ( $findings as $finding ) {
			$severity = isset( $finding['severity'] ) ? (string) $finding['severity'] : 'info';
			if ( 'critical' === $severity ) {
				return 'urgent';
			}
			if ( in_array( $severity, array( 'high', 'medium' ), true ) ) {
				$overall = 'needs attention';
			}
		}
		return $overall;
	}

	/**
	 * Counts by severity.
	 *
	 * @param array<int,array<string,mixed>> $findings Findings.
	 * @return array<string,int>
	 */
	public static function counts( array $findings ) {
		$counts = array(
			'critical' => 0,
			'high'     => 0,
			'medium'   => 0,
			'low'      => 0,
			'info'     => 0,
		);
		foreach ( $findings as $finding ) {
			$severity = isset( $finding['severity'] ) ? (string) $finding['severity'] : 'info';
			if ( isset( $counts[ $severity ] ) ) {
				++$counts[ $severity ];
			}
		}
		return $counts;
	}

	/**
	 * Code-written summary when AI is unavailable.
	 *
	 * @param Config                         $config   Config.
	 * @param array<int,array<string,mixed>> $findings Findings.
	 * @param array<string,int>              $counts   Counts.
	 * @return string
	 */
	public static function fallback_summary( Config $config, array $findings, array $counts ) {
		$i18n     = $config->i18n();
		$critical = isset( $counts['critical'] ) ? (int) $counts['critical'] : 0;
		$look     = ( isset( $counts['high'] ) ? (int) $counts['high'] : 0 ) + ( isset( $counts['medium'] ) ? (int) $counts['medium'] : 0 ) + ( isset( $counts['low'] ) ? (int) $counts['low'] : 0 );
		if ( 0 === $critical && 0 === $look ) {
			return $i18n->text( 'This check found no issues to look at. It can\'t catch everything.' );
		}
		return sprintf(
			/* translators: 1: urgent count, 2: other item count */
			$i18n->text( 'This check found %1$d urgent and %2$d other items to look at.' ),
			$critical,
			$look
		);
	}

	/**
	 * Add an informational summary finding when a prompt found nothing.
	 *
	 * @param Config                         $config   Config.
	 * @param string                         $prompt   Prompt id.
	 * @param array<int,array<string,mixed>> $findings Findings.
	 * @return array<int,array<string,mixed>>
	 */
	public static function add_no_issue_finding( Config $config, $prompt, array $findings ) {
		foreach ( $findings as $finding ) {
			$severity = isset( $finding['severity'] ) ? (string) $finding['severity'] : 'info';
			if ( 'info' !== $severity ) {
				return $findings;
			}
		}
		$i18n = $config->i18n();
		if ( 'malware' === $prompt ) {
			$title  = $i18n->text( 'No signs of known malware patterns were found' );
			$detail = $i18n->text( 'No signs of known malware patterns were found. This check can\'t catch everything.' );
		} elseif ( 'security' === $prompt ) {
			$title  = $i18n->text( 'No problems found in the security checks' );
			$detail = $i18n->text( 'No problems were found by these security checks. This check can\'t catch everything.' );
		} else {
			$title  = $i18n->text( 'Everything is up to date' );
			$detail = $i18n->text( 'No core, plugin or theme updates were reported. This check can\'t catch everything.' );
		}
		$findings[] = ( new Finding(
			array(
				'id'        => $prompt . '_no_issues',
				'prompt'    => $prompt,
				'severity'  => 'info',
				'title'     => $title,
				'detail'    => $detail,
				'evidence'  => '',
				'fix_steps' => $i18n->text( 'No action needed.' ),
			)
		) )->to_array();
		return $findings;
	}

	/**
	 * Build the report array stored as JSON.
	 *
	 * @param Config                         $config    Config.
	 * @param string                         $prompt    Prompt id.
	 * @param array<int,array<string,mixed>> $findings  Findings.
	 * @param array<string,mixed>|null       $ai        Normalised AI reply.
	 * @param array<string,mixed>            $ai_meta   Status/message/provider/model/tokens.
	 * @return array<string,mixed>
	 */
	public static function build( Config $config, $prompt, array $findings, $ai, array $ai_meta ) {
		$normalised = array();
		foreach ( $findings as $finding ) {
			$row = $finding instanceof Finding ? $finding->to_array() : (array) $finding;
			if ( empty( $row['prompt'] ) ) {
				$row['prompt'] = (string) $prompt;
			}
			$normalised[] = $row;
		}
		usort(
			$normalised,
			static function ( $a, $b ) {
				$rank = Finding::rank( isset( $b['severity'] ) ? $b['severity'] : 'info' ) <=> Finding::rank( isset( $a['severity'] ) ? $a['severity'] : 'info' );
				return 0 !== $rank ? $rank : strcmp( (string) $a['title'], (string) $b['title'] );
			}
		);
		$counts  = self::counts( $normalised );
		$overall = self::overall( $normalised );
		$map     = is_array( $ai ) && isset( $ai['findings'] ) && is_array( $ai['findings'] ) ? $ai['findings'] : array();

		$out_findings = array();
		foreach ( $normalised as $row ) {
			$id             = isset( $row['id'] ) ? (string) $row['id'] : '';
			$ai_row         = isset( $map[ $id ] ) && is_array( $map[ $id ] ) ? $map[ $id ] : array();
			$out_findings[] = array(
				'id'                => $id,
				'prompt'            => isset( $row['prompt'] ) ? (string) $row['prompt'] : (string) $prompt,
				'severity'          => isset( $row['severity'] ) ? (string) $row['severity'] : 'info',
				'title'             => isset( $row['title'] ) ? (string) $row['title'] : '',
				'detail'            => isset( $row['detail'] ) ? (string) $row['detail'] : '',
				'evidence'          => isset( $row['evidence'] ) ? (string) $row['evidence'] : '',
				'fix_steps'         => isset( $row['fix_steps'] ) ? (string) $row['fix_steps'] : '',
				'plain_explanation' => isset( $ai_row['plain_explanation'] ) ? (string) $ai_row['plain_explanation'] : ( isset( $row['detail'] ) ? (string) $row['detail'] : '' ),
				'what_to_do'        => isset( $ai_row['what_to_do'] ) ? (string) $ai_row['what_to_do'] : ( isset( $row['fix_steps'] ) ? (string) $row['fix_steps'] : '' ),
				'ai'                => ! empty( $ai_row ),
			);
		}

		$summary = is_array( $ai ) && isset( $ai['summary'] ) && '' !== (string) $ai['summary']
			? (string) $ai['summary']
			: self::fallback_summary( $config, $normalised, $counts );

		return array(
			'prompt'       => (string) $prompt,
			'prompt_title' => Catalog::title( $config, $prompt ),
			'created'      => time(),
			'overall'      => $overall,
			'ai_overall'   => is_array( $ai ) && isset( $ai['overall'] ) ? (string) $ai['overall'] : '',
			'summary'      => $summary,
			'counts'       => $counts,
			'findings'     => $out_findings,
			'ai'           => array_merge(
				array(
					'status'     => 'ok',
					'message'    => '',
					'provider'   => '',
					'model'      => '',
					'tokens_in'  => 0,
					'tokens_out' => 0,
					'estimated'  => false,
				),
				$ai_meta
			),
		);
	}
}
