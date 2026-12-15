<?php
/**
 * Shared helpers for security checks.
 *
 * Ported checks from cokama-security-audit (commit 0622577) are adapted to the
 * Core finding model and receive Config instead of plugin constants.
 *
 * @package Cokama\SiteAssistant\Core\Checks\Security
 */

namespace Cokama\SiteAssistant\Core\Checks\Security;

use Cokama\SiteAssistant\Core\Config;
use Cokama\SiteAssistant\Core\Finding;
use Cokama\SiteAssistant\Core\Redactor;

/**
 * Every security check is read-only.
 */
abstract class SecurityBaseCheck {

	/**
	 * Config.
	 *
	 * @var Config
	 */
	protected $config;

	/**
	 * @param Config $config Config.
	 */
	public function __construct( Config $config ) {
		$this->config = $config;
	}

	/**
	 * Stable id.
	 *
	 * @return string
	 */
	abstract public function id();

	/**
	 * Human label.
	 *
	 * @return string
	 */
	abstract public function label();

	/**
	 * Run the check. Returns zero or more findings.
	 *
	 * @return array<int,Finding>
	 */
	abstract public function run();

	/**
	 * Build zero or one finding from a security-audit style status.
	 *
	 * Good -> no finding; critical -> critical; recommended -> medium;
	 * low -> low; info -> info.
	 *
	 * @param string              $status      good|recommended|critical|info|low.
	 * @param string              $description What was found.
	 * @param string              $why         Why it matters.
	 * @param string              $fix         How to fix.
	 * @param array<string,mixed> $data        Extra evidence data.
	 * @return array<int,Finding>
	 */
	protected function finding( $status, $description, $why = '', $fix = '', array $data = array() ) {
		if ( 'good' === $status ) {
			return array();
		}
		$map      = array(
			'critical'    => 'critical',
			'high'        => 'high',
			'recommended' => 'medium',
			'medium'      => 'medium',
			'low'         => 'low',
			'info'        => 'info',
		);
		$severity = isset( $map[ $status ] ) ? $map[ $status ] : 'info';
		$steps    = trim( $fix );
		if ( '' !== trim( $why ) ) {
			$steps = trim( $steps . ' ' . $why );
		}
		if ( '' === $steps ) {
			$steps = $this->no_action();
		}
		return array(
			new Finding(
				array(
					'id'        => 'security_' . $this->id(),
					'prompt'    => 'security',
					'severity'  => $severity,
					'title'     => $this->label(),
					'detail'    => (string) $description,
					'evidence'  => $this->evidence( $data ),
					'fix_steps' => $steps,
				)
			),
		);
	}

	/**
	 * Safe evidence string from result data.
	 *
	 * @param array<string,mixed> $data Data.
	 * @return string
	 */
	protected function evidence( array $data ) {
		if ( isset( $data['evidence'] ) && is_string( $data['evidence'] ) ) {
			return Redactor::evidence( $data['evidence'], $this->config );
		}
		if ( ! empty( $data['matches'] ) && is_array( $data['matches'] ) ) {
			$parts = array();
			foreach ( array_slice( $data['matches'], 0, 5 ) as $match ) {
				if ( is_string( $match ) ) {
					$parts[] = $match;
				} elseif ( is_array( $match ) ) {
					$path = isset( $match['relative'] ) ? (string) $match['relative'] : ( isset( $match['path'] ) ? (string) $match['path'] : '' );
					$kind = isset( $match['kind'] ) ? (string) $match['kind'] : '';
					if ( '' !== $path ) {
						$parts[] = '' !== $kind ? $path . ' (' . $kind . ')' : $path;
					}
				}
			}
			if ( ! empty( $parts ) ) {
				return Redactor::evidence( implode( ', ', $parts ), $this->config );
			}
		}
		return '';
	}

	/**
	 * "No action needed."
	 *
	 * @return string
	 */
	protected function no_action() {
		return $this->config->i18n()->text( 'No action needed.' );
	}

	/**
	 * Whether this looks like a local or development copy.
	 *
	 * @return bool
	 */
	protected function is_dev_environment() {
		return function_exists( 'wp_get_environment_type' ) && in_array( wp_get_environment_type(), array( 'local', 'development' ), true );
	}
}
