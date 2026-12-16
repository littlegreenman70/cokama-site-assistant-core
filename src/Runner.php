<?php
/**
 * Engine orchestrator: batched checks, AI explanation, usage metering, log and reports.
 *
 * @package Cokama\SiteAssistant\Core
 */

namespace Cokama\SiteAssistant\Core;

use Cokama\SiteAssistant\Core\Ai\AiGateway;
use Cokama\SiteAssistant\Core\Ai\PromptPayload;
use Cokama\SiteAssistant\Core\Ai\ResponseValidator;
use Cokama\SiteAssistant\Core\Ai\UsageMeter;
use Cokama\SiteAssistant\Core\Ai\WpAiClientGateway;
use Cokama\SiteAssistant\Core\Checks\Malware\MalwareScanner;
use Cokama\SiteAssistant\Core\Checks\Security\SecurityScanner;
use Cokama\SiteAssistant\Core\Checks\Updates\UpdatesScanner;
use Cokama\SiteAssistant\Core\Prompts\Catalog;
use Cokama\SiteAssistant\Core\Reports\ReportBuilder;
use Cokama\SiteAssistant\Core\Storage\Log;
use Cokama\SiteAssistant\Core\Storage\Reports;

/**
 * Runs one prompt in small steps so large sites never time out.
 */
final class Runner {

	/**
	 * Run state transient lifetime in seconds.
	 */
	const RUN_TTL = 3600;

	/**
	 * Config.
	 *
	 * @var Config
	 */
	private $config;

	/**
	 * Overrides for tests and the smoke mode.
	 *
	 * @var array<string,mixed>
	 */
	private $overrides;

	/**
	 * @param Config              $config    Config.
	 * @param array<string,mixed> $overrides Optional providers (gateway, scanners, abspath).
	 */
	public function __construct( Config $config, array $overrides = array() ) {
		$this->config    = $config;
		$this->overrides = $overrides;
	}

	/**
	 * Kill switch and disclaimer gate.
	 *
	 * @param int $user_id Current user.
	 * @return array{ok:bool,code:string,message:string}
	 */
	public function preflight( $user_id ) {
		$i18n = $this->config->i18n();
		if ( $this->config->is_constant_disabled() ) {
			return array(
				'ok'      => false,
				'code'    => 'disabled',
				'message' => $i18n->text( 'The assistant is switched off by the COKAMA_SA_DISABLED setting in wp-config.php.' ),
			);
		}
		if ( Settings::is_paused( $this->config ) ) {
			return array(
				'ok'      => false,
				'code'    => 'paused',
				'message' => $i18n->text( 'The assistant is paused. Turn it back on under Cokama Tools > Site Assistant > Settings.' ),
			);
		}
		if ( ! Disclaimer::is_accepted( $user_id, $this->config ) ) {
			return array(
				'ok'      => false,
				'code'    => 'disclaimer',
				'message' => $i18n->text( 'Please read and accept the disclaimer before running a check.' ),
			);
		}
		return array(
			'ok'      => true,
			'code'    => '',
			'message' => '',
		);
	}

	/**
	 * Gateway used for AI explanations.
	 *
	 * @return AiGateway
	 */
	public function gateway() {
		if ( isset( $this->overrides['gateway'] ) && $this->overrides['gateway'] instanceof AiGateway ) {
			return $this->overrides['gateway'];
		}
		$smoke_fake = defined( 'COKAMA_SA_FAKE_AI' ) && COKAMA_SA_FAKE_AI && defined( 'WP_DEBUG' ) && WP_DEBUG && getenv( 'COKAMA_SA_SMOKE' );
		if ( $smoke_fake && isset( $this->overrides['fake_gateway'] ) && $this->overrides['fake_gateway'] instanceof AiGateway ) {
			return $this->overrides['fake_gateway'];
		}
		if ( $smoke_fake ) {
			return new \Cokama\SiteAssistant\Core\Ai\FakeAiGateway( true );
		}
		return new WpAiClientGateway( $this->config );
	}

	/**
	 * Malware scanner.
	 *
	 * @return MalwareScanner
	 */
	private function malware() {
		if ( isset( $this->overrides['malware'] ) && is_object( $this->overrides['malware'] ) ) {
			return $this->overrides['malware'];
		}
		return new MalwareScanner( $this->config, $this->overrides );
	}

	/**
	 * Security scanner.
	 *
	 * @return SecurityScanner
	 */
	private function security() {
		if ( isset( $this->overrides['security'] ) && is_object( $this->overrides['security'] ) ) {
			return $this->overrides['security'];
		}
		return new SecurityScanner( $this->config );
	}

	/**
	 * Updates scanner.
	 *
	 * @return UpdatesScanner
	 */
	private function updates() {
		if ( isset( $this->overrides['updates'] ) && is_object( $this->overrides['updates'] ) ) {
			return $this->overrides['updates'];
		}
		return new UpdatesScanner( $this->config, $this->overrides );
	}

	/**
	 * Ordered malware steps.
	 *
	 * @return array<int,array{id:string,method:string,label:string}>
	 */
	private function malware_steps() {
		$i18n = $this->config->i18n();
		return array(
			array(
				'id'     => 'core_checksum',
				'method' => 'core_checksum_batch',
				'label'  => $i18n->text( 'Checking core files' ),
			),
			array(
				'id'     => 'core_extra',
				'method' => 'core_extra_batch',
				'label'  => $i18n->text( 'Checking for extra files in core folders' ),
			),
			array(
				'id'     => 'plugin_checksum',
				'method' => 'plugin_checksum_batch',
				'label'  => $i18n->text( 'Checking plugin files' ),
			),
			array(
				'id'     => 'uploads_php',
				'method' => 'uploads_php_batch',
				'label'  => $i18n->text( 'Checking for PHP files in uploads' ),
			),
			array(
				'id'     => 'pattern',
				'method' => 'pattern_batch',
				'label'  => $i18n->text( 'Checking PHP files for suspicious patterns' ),
			),
			array(
				'id'     => 'admins',
				'method' => 'admins_batch',
				'label'  => $i18n->text( 'Checking administrator accounts' ),
			),
			array(
				'id'     => 'recent_core',
				'method' => 'recent_core_batch',
				'label'  => $i18n->text( 'Checking recently changed core files' ),
			),
		);
	}

	/**
	 * Start a run. Returns token to pass to step().
	 *
	 * @param string $prompt  Prompt id.
	 * @param int    $user_id Current user.
	 * @return array<string,mixed>|\WP_Error
	 */
	public function start( $prompt, $user_id ) {
		$gate = $this->preflight( $user_id );
		if ( ! $gate['ok'] ) {
			return new \WP_Error( $gate['code'], $gate['message'], array( 'status' => 403 ) );
		}
		if ( ! Catalog::exists( $prompt ) ) {
			return new \WP_Error( 'unknown_prompt', $this->config->i18n()->text( 'Unknown check.' ), array( 'status' => 400 ) );
		}
		$token = isset( $this->overrides['token'] ) ? (string) $this->overrides['token'] : bin2hex( random_bytes( 12 ) );
		$state = array(
			'prompt'     => (string) $prompt,
			'user_id'    => (int) $user_id,
			'token'      => $token,
			'step'       => 0,
			'step_state' => array(),
			'findings'   => array(),
			'started'    => time(),
		);
		$this->save_state( $token, $state );
		return array(
			'token' => $token,
			'state' => $this->public_progress( $state ),
		);
	}

	/**
	 * Advance a run by one batch.
	 *
	 * @param string $token   Run token.
	 * @param int    $user_id Current user (must own the run).
	 * @return array<string,mixed>|\WP_Error
	 */
	public function step( $token, $user_id ) {
		$gate = $this->preflight( $user_id );
		if ( ! $gate['ok'] ) {
			return new \WP_Error( $gate['code'], $gate['message'], array( 'status' => 403 ) );
		}
		$state = $this->load_state( $token );
		if ( ! is_array( $state ) || (int) $state['user_id'] !== (int) $user_id ) {
			return new \WP_Error( 'run_expired', $this->config->i18n()->text( 'This run has expired. Please run the check again.' ), array( 'status' => 410 ) );
		}
		$prompt     = (string) $state['prompt'];
		$findings   = array();
		$step       = (int) $state['step'];
		$step_state = isset( $state['step_state'] ) && is_array( $state['step_state'] ) ? $state['step_state'] : array();
		$done       = false;
		$checked    = 0;
		$total      = 0;
		$label      = '';

		if ( 'updates' === $prompt ) {
			$label    = $this->config->i18n()->text( 'Collecting update information' );
			$findings = $this->updates()->run();
			$done     = true;
			$checked  = 1;
			$total    = 1;
		} elseif ( 'security' === $prompt ) {
			$batch      = $this->security()->batch( $step_state );
			$findings   = $batch['findings'];
			$step_state = $batch['state'];
			$done       = (bool) $batch['done'];
			$checked    = (int) $batch['checked'];
			$total      = (int) $batch['total'];
			$label      = (string) $batch['step'];
		} else {
			$steps        = $this->malware_steps();
			$scanner      = $this->malware();
			$total_steps  = count( $steps );
			$overall_done = $step >= $total_steps;
			if ( ! $overall_done ) {
				$current = $steps[ $step ];
				$key     = (string) $current['id'];
				$method  = (string) $current['method'];
				$sub     = isset( $step_state[ $key ] ) && is_array( $step_state[ $key ] ) ? $step_state[ $key ] : array();
				$label   = (string) $current['label'];
				if ( 'admins_batch' === $method || 'recent_core_batch' === $method ) {
					$batch = $scanner->$method();
				} else {
					$batch = $scanner->$method( $sub );
				}
				$findings = $batch['findings'];
				$checked  = (int) $batch['checked'];
				$total    = (int) $batch['total'];
				if ( ! empty( $batch['done'] ) ) {
					++$step;
					unset( $step_state[ $key ] );
					$overall_done = $step >= $total_steps;
				} else {
					$step_state[ $key ] = $batch['state'];
				}
			}
			$done = $overall_done;
		}

		foreach ( $findings as $finding ) {
			$state['findings'][] = $finding instanceof Finding ? $finding->to_array() : (array) $finding;
		}
		$state['step']       = $step;
		$state['step_state'] = $step_state;

		if ( ! $done ) {
			$this->save_state( $token, $state );
			return array(
				'done'           => false,
				'progress'       => $this->public_progress( $state, $label, $checked, $total ),
				'findings_count' => count( $state['findings'] ),
			);
		}

		$this->delete_state( $token );
		$report = $this->finalise( $prompt, $state['findings'], $user_id, time() - (int) $state['started'] );
		return array(
			'done'   => true,
			'report' => $report,
		);
	}

	/**
	 * Collect findings for a prompt without the AI step, report or log.
	 *
	 * Used by the Pro run-security-prompt ability.
	 *
	 * @param string $prompt Prompt id.
	 * @return array<int,array<string,mixed>>|\WP_Error
	 */
	public function collect( $prompt ) {
		if ( ! Catalog::exists( $prompt ) ) {
			return new \WP_Error( 'unknown_prompt', $this->config->i18n()->text( 'Unknown check.' ), array( 'status' => 400 ) );
		}
		$findings = array();
		if ( 'updates' === $prompt ) {
			$found = $this->updates()->run();
		} elseif ( 'security' === $prompt ) {
			$state = array();
			$found = array();
			for ( $i = 0; $i < 500; $i++ ) {
				$batch = $this->security()->batch( $state );
				foreach ( $batch['findings'] as $finding ) {
					$found[] = $finding;
				}
				$state = $batch['state'];
				if ( ! empty( $batch['done'] ) ) {
					break;
				}
			}
		} else {
			$steps       = $this->malware_steps();
			$scanner     = $this->malware();
			$step_state  = array();
			$total_steps = count( $steps );
			$found       = array();
			$step        = 0;
			$safety      = 0;
			while ( $step < $total_steps && $safety < 10000 ) {
				++$safety;
				$current = $steps[ $step ];
				$key     = (string) $current['id'];
				$method  = (string) $current['method'];
				$sub     = isset( $step_state[ $key ] ) && is_array( $step_state[ $key ] ) ? $step_state[ $key ] : array();
				$batch   = ( 'admins_batch' === $method || 'recent_core_batch' === $method ) ? $scanner->$method() : $scanner->$method( $sub );
				foreach ( $batch['findings'] as $finding ) {
					$found[] = $finding;
				}
				if ( ! empty( $batch['done'] ) ) {
					++$step;
					unset( $step_state[ $key ] );
				} else {
					$step_state[ $key ] = $batch['state'];
				}
			}
		}
		foreach ( (array) $found as $finding ) {
			$findings[] = $finding instanceof Finding ? $finding->to_array() : (array) $finding;
		}
		return $findings;
	}

	/**
	 * Run a whole prompt to completion (used by tests and smoke mode).
	 *
	 * @param string $prompt  Prompt id.
	 * @param int    $user_id Current user.
	 * @return array<string,mixed>|\WP_Error
	 */
	public function run( $prompt, $user_id ) {
		$start = $this->start( $prompt, $user_id );
		if ( is_wp_error( $start ) ) {
			return $start;
		}
		$token = (string) $start['token'];
		for ( $i = 0; $i < 10000; $i++ ) {
			$result = $this->step( $token, $user_id );
			if ( is_wp_error( $result ) ) {
				return $result;
			}
			if ( ! empty( $result['done'] ) ) {
				return $result['report'];
			}
		}
		return new \WP_Error( 'run_too_long', $this->config->i18n()->text( 'The check did not finish. Please try again.' ) );
	}

	/**
	 * AI explanation, report storage and logging.
	 *
	 * @param string                         $prompt     Prompt id.
	 * @param array<int,array<string,mixed>> $findings   Findings.
	 * @param int                            $user_id    User id.
	 * @param int                            $duration_s Duration in seconds.
	 * @return array<string,mixed>
	 */
	public function finalise( $prompt, array $findings, $user_id, $duration_s = 0 ) {
		$started  = microtime( true );
		$i18n     = $this->config->i18n();
		$findings = ReportBuilder::add_no_issue_finding( $this->config, $prompt, $findings );
		$counts   = ReportBuilder::counts( $findings );

		$gateway    = $this->gateway();
		$meter      = new UsageMeter( $this->config );
		$ai         = null;
		$status     = 'ok';
		$message    = '';
		$tokens_in  = 0;
		$tokens_out = 0;
		$estimated  = false;
		$provider   = $gateway->provider_name();
		$model      = '';

		if ( Settings::is_disabled( $this->config ) ) {
			$status  = 'disabled';
			$message = $i18n->text( 'The assistant is paused or switched off.' );
		} elseif ( $meter->cap_reached() ) {
			$status  = 'capped';
			$message = $i18n->text( 'The monthly AI token cap has been reached. AI explanations will work again next month, or raise the cap in Settings. The checks still ran.' );
		} elseif ( ! $gateway->is_available() ) {
			$status  = 'no_provider';
			$message = $i18n->text( 'AI explanation not available: connect a provider in Settings > Connectors.' );
		} else {
			$payload_built = PromptPayload::build( $this->config, $prompt, $findings, $this->abspath() );
			$attempts      = 0;
			$last_error    = '';
			while ( $attempts < 2 ) {
				++$attempts;
				$result = $gateway->generate( PromptPayload::system_instruction(), $payload_built['payload'], PromptPayload::schema() );
				if ( $result->ok ) {
					$tokens_in  += (int) $result->tokens_in;
					$tokens_out += (int) $result->tokens_out;
					$estimated   = $estimated || (bool) $result->estimated;
					if ( '' !== (string) $result->provider ) {
						$provider = (string) $result->provider;
					}
					if ( '' !== (string) $result->model ) {
						$model = (string) $result->model;
					}
					$ai = ResponseValidator::from_text( $result->text );
					if ( is_array( $ai ) ) {
						break;
					}
					$last_error = $i18n->text( 'the AI provider returned an answer that did not match the expected format' );
				} else {
					$last_error = '' !== (string) $result->error ? (string) $result->error : $i18n->text( 'the AI provider did not reply' );
					$ai         = null;
					break;
				}
			}
			if ( ! is_array( $ai ) ) {
				$ai      = null;
				$status  = 'failed';
				$message = '' !== $last_error
					? sprintf(
						/* translators: %s: reason */
						$i18n->text( 'AI explanation not available: %s. The checks still ran, with the built-in explanations below.' ),
						$last_error
					)
					: $i18n->text( 'AI explanation not available. The checks still ran, with the built-in explanations below.' );
				if ( $tokens_in > 0 || $tokens_out > 0 ) {
					$meter->record( $tokens_in, $tokens_out, $estimated );
				}
			} else {
				$meter->record( $tokens_in, $tokens_out, $estimated );
			}
		}

		$ai_meta = array(
			'status'     => $status,
			'message'    => $message,
			'provider'   => $provider,
			'model'      => $model,
			'tokens_in'  => $tokens_in,
			'tokens_out' => $tokens_out,
			'estimated'  => $estimated,
		);
		$report  = ReportBuilder::build( $this->config, $prompt, $findings, $ai, $ai_meta );

		$reports           = new Reports( $this->config );
		$report_id         = $reports->save( $report, $user_id );
		$report['id']      = $report_id;
		$report['user_id'] = (int) $user_id;
		$report['created'] = time();

		$log = new Log( $this->config );
		$log->insert(
			array(
				'time'               => gmdate( 'Y-m-d H:i:s' ),
				'user_id'            => (int) $user_id,
				'prompt'             => $prompt,
				'status'             => $status,
				'count_critical'     => $counts['critical'],
				'count_high'         => $counts['high'],
				'count_medium'       => $counts['medium'],
				'count_low'          => $counts['low'],
				'count_info'         => $counts['info'],
				'tokens_in'          => $tokens_in,
				'tokens_out'         => $tokens_out,
				'tokens_estimated'   => $estimated,
				'provider'           => $provider,
				'model'              => $model,
				'duration_ms'        => (int) round( (float) $duration_s * 1000 ) + (int) round( ( microtime( true ) - $started ) * 1000 ),
				'disclaimer_version' => $this->config->disclaimer_version(),
			)
		);

		return $report;
	}

	/**
	 * Public progress payload for the UI.
	 *
	 * @param array<string,mixed> $state   State.
	 * @param string              $label   Step label.
	 * @param int                 $checked Done.
	 * @param int                 $total   Total.
	 * @return array<string,mixed>
	 */
	private function public_progress( array $state, $label = '', $checked = 0, $total = 0 ) {
		$prompt = (string) $state['prompt'];
		if ( '' === $label ) {
			if ( 'malware' === $prompt ) {
				$steps = $this->malware_steps();
				$index = isset( $state['step'] ) ? (int) $state['step'] : 0;
				$label = isset( $steps[ $index ] ) ? (string) $steps[ $index ]['label'] : $this->config->i18n()->text( 'Finishing' );
			} elseif ( 'security' === $prompt ) {
				$label = $this->config->i18n()->text( 'Running security checks' );
			} else {
				$label = $this->config->i18n()->text( 'Collecting update information' );
			}
		}
		return array(
			'prompt'  => $prompt,
			'label'   => $label,
			'checked' => (int) $checked,
			'total'   => (int) $total,
		);
	}

	/**
	 * Site root for path redaction.
	 *
	 * @return string
	 */
	private function abspath() {
		return isset( $this->overrides['abspath'] ) ? (string) $this->overrides['abspath'] : ( defined( 'ABSPATH' ) ? (string) ABSPATH : '' );
	}

	/**
	 * Transient key for a run token.
	 *
	 * @param string $token Run token.
	 * @return string
	 */
	private function transient_key( $token ) {
		return $this->config->option_name( 'run_' . md5( (string) $token ) );
	}

	/**
	 * Store run state.
	 *
	 * @param string              $token Token.
	 * @param array<string,mixed> $state State.
	 * @return void
	 */
	private function save_state( $token, array $state ) {
		set_transient( $this->transient_key( $token ), $state, self::RUN_TTL );
	}

	/**
	 * Load run state.
	 *
	 * @param string $token Token.
	 * @return array<string,mixed>|false
	 */
	private function load_state( $token ) {
		return get_transient( $this->transient_key( $token ) );
	}

	/**
	 * Remove run state when finished.
	 *
	 * @param string $token Token.
	 * @return void
	 */
	private function delete_state( $token ) {
		delete_transient( $this->transient_key( $token ) );
	}
}
