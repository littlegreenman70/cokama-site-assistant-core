<?php
/**
 * Configuration passed into the reusable engine.
 *
 * @package Cokama\SiteAssistant\Core
 */

namespace Cokama\SiteAssistant\Core;

/**
 * Immutable engine config. Core reads nothing from the plugin's main file.
 */
final class Config {

	/**
	 * Kill switch constant documented in wp-config.php.
	 */
	const KILL_SWITCH_CONSTANT = 'COKAMA_SA_DISABLED';

	/**
	 * Prefix for options, tables, hooks and meta.
	 *
	 * @var string
	 */
	private $prefix;

	/**
	 * Text domain provided by the bundling plugin.
	 *
	 * @var string
	 */
	private $text_domain;

	/**
	 * Plugin version.
	 *
	 * @var string
	 */
	private $version;

	/**
	 * Capability required to use the assistant.
	 *
	 * @var string
	 */
	private $capability;

	/**
	 * Current disclaimer version.
	 *
	 * @var string
	 */
	private $disclaimer_version;

	/**
	 * Extra sentence appended to the full disclaimer (used by Pro).
	 *
	 * @var string
	 */
	private $disclaimer_extra;

	/**
	 * Constants that act as a server-level kill switch.
	 *
	 * @var array<int,string>
	 */
	private $kill_switch_constants;

	/**
	 * Enabled feature set (security, chat, prompts, jobs).
	 *
	 * @var array<int,string>
	 */
	private $features;

	/**
	 * Existing I18n helper.
	 *
	 * @var I18n|null
	 */
	private $i18n = null;

	/**
	 * @param array<string,mixed> $args Config values.
	 */
	public function __construct( array $args = array() ) {
		$defaults                    = array(
			'prefix'                => 'cokama_sai',
			'text_domain'           => 'cokama-site-assistant',
			'version'               => '1.0.0',
			'capability'            => 'manage_options',
			'disclaimer_version'    => '1',
			'disclaimer_extra'      => '',
			'kill_switch_constants' => array( self::KILL_SWITCH_CONSTANT ),
			'features'              => array( 'security', 'chat', 'prompts', 'jobs' ),
		);
		$args                        = array_merge( $defaults, $args );
		$this->prefix                = (string) $args['prefix'];
		$this->text_domain           = (string) $args['text_domain'];
		$this->version               = (string) $args['version'];
		$this->capability            = (string) $args['capability'];
		$this->disclaimer_version    = (string) $args['disclaimer_version'];
		$this->disclaimer_extra      = (string) $args['disclaimer_extra'];
		$this->kill_switch_constants = array_values( array_filter( array_map( 'strval', (array) $args['kill_switch_constants'] ) ) );
		$this->features              = array_values( array_filter( array_map( 'strval', (array) $args['features'] ) ) );
	}

	/**
	 * Enabled features.
	 *
	 * @return array<int,string>
	 */
	public function features() {
		return $this->features;
	}

	/**
	 * Whether a feature is enabled.
	 *
	 * @param string $feature Feature name.
	 * @return bool
	 */
	public function has_feature( $feature ) {
		return in_array( (string) $feature, $this->features, true );
	}

	/**
	 * Prefix.
	 *
	 * @return string
	 */
	public function prefix() {
		return $this->prefix;
	}

	/**
	 * Text domain.
	 *
	 * @return string
	 */
	public function text_domain() {
		return $this->text_domain;
	}

	/**
	 * Translation helper.
	 *
	 * @return I18n
	 */
	public function i18n() {
		if ( null === $this->i18n ) {
			$this->i18n = new I18n( $this->text_domain );
		}
		return $this->i18n;
	}

	/**
	 * Plugin version.
	 *
	 * @return string
	 */
	public function version() {
		return $this->version;
	}

	/**
	 * Capability.
	 *
	 * @return string
	 */
	public function capability() {
		return $this->capability;
	}

	/**
	 * Disclaimer version.
	 *
	 * @return string
	 */
	public function disclaimer_version() {
		return $this->disclaimer_version;
	}

	/**
	 * Extra sentence appended to the full disclaimer.
	 *
	 * @return string
	 */
	public function disclaimer_extra() {
		return $this->disclaimer_extra;
	}

	/**
	 * Option name with prefix.
	 *
	 * @param string $name Short name.
	 * @return string
	 */
	public function option_name( $name ) {
		return $this->prefix . '_' . (string) $name;
	}

	/**
	 * Custom table name (WordPress table prefix + plugin prefix).
	 *
	 * @param string $name Short name, e.g. log or reports.
	 * @return string
	 */
	public function table_name( $name ) {
		global $wpdb;
		return $wpdb->prefix . $this->prefix . '_' . (string) $name;
	}

	/**
	 * Whether the server-level kill switch is on.
	 *
	 * @return bool
	 */
	public function is_constant_disabled() {
		foreach ( $this->kill_switch_constants as $constant ) {
			if ( defined( $constant ) && (bool) constant( $constant ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Name of the first active kill switch constant, or empty string.
	 *
	 * @return string
	 */
	public function active_kill_switch() {
		foreach ( $this->kill_switch_constants as $constant ) {
			if ( defined( $constant ) && (bool) constant( $constant ) ) {
				return $constant;
			}
		}
		return '';
	}
}
