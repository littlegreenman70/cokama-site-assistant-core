<?php
/**
 * Plugin settings and pause state.
 *
 * @package Cokama\SiteAssistant\Core
 */

namespace Cokama\SiteAssistant\Core;

/**
 * Settings with safe defaults. Writes only happen through the admin-post
 * handler (capability + nonce), never through the AI.
 */
final class Settings {

	/**
	 * Default monthly cap in tokens.
	 */
	const DEFAULT_CAP = 300000;

	/**
	 * Defaults.
	 *
	 * @return array<string,mixed>
	 */
	public static function defaults() {
		return array(
			'monthly_cap_tokens'       => self::DEFAULT_CAP,
			'price_input_per_million'  => '',
			'price_output_per_million' => '',
			'remove_on_uninstall'      => false,
			'allow_editors'            => false,
			'exclude_private'          => true,
			'excluded_post_types'      => array(),
			'business_name'            => '',
			'logo_id'                  => 0,
		);
	}

	/**
	 * Current settings.
	 *
	 * @param Config $config Config.
	 * @return array<string,mixed>
	 */
	public static function get( Config $config ) {
		$stored = get_option( $config->option_name( 'settings' ), array() );
		if ( ! is_array( $stored ) ) {
			$stored = array();
		}
		return array_merge( self::defaults(), $stored );
	}

	/**
	 * Sanitise submitted settings.
	 *
	 * @param array<string,mixed> $input Raw input.
	 * @return array<string,mixed>
	 */
	public static function sanitise( array $input ) {
		$cap = isset( $input['monthly_cap_tokens'] ) ? absint( $input['monthly_cap_tokens'] ) : self::DEFAULT_CAP;
		if ( $cap < 0 ) {
			$cap = self::DEFAULT_CAP;
		}
		$price    = static function ( $value ) {
			if ( null === $value || '' === $value ) {
				return '';
			}
			$value = str_replace( ',', '.', (string) $value );
			if ( ! is_numeric( $value ) ) {
				return '';
			}
			$value = (float) $value;
			return $value < 0 ? '' : (string) round( $value, 4 );
		};
		$excluded = array();
		if ( isset( $input['excluded_post_types'] ) && is_array( $input['excluded_post_types'] ) ) {
			foreach ( $input['excluded_post_types'] as $post_type ) {
				$key = sanitize_key( (string) $post_type );
				if ( '' !== $key ) {
					$excluded[] = $key;
				}
			}
		}
		return array(
			'monthly_cap_tokens'       => $cap,
			'price_input_per_million'  => $price( isset( $input['price_input_per_million'] ) ? $input['price_input_per_million'] : '' ),
			'price_output_per_million' => $price( isset( $input['price_output_per_million'] ) ? $input['price_output_per_million'] : '' ),
			'remove_on_uninstall'      => ! empty( $input['remove_on_uninstall'] ),
			'allow_editors'            => ! empty( $input['allow_editors'] ),
			'exclude_private'          => ! empty( $input['exclude_private'] ),
			'excluded_post_types'      => array_values( array_unique( $excluded ) ),
			'business_name'            => isset( $input['business_name'] ) ? sanitize_text_field( (string) $input['business_name'] ) : '',
			'logo_id'                  => isset( $input['logo_id'] ) ? absint( $input['logo_id'] ) : 0,
		);
	}

	/**
	 * Save settings.
	 *
	 * @param Config              $config Config.
	 * @param array<string,mixed> $input  Raw input.
	 * @return array<string,mixed>
	 */
	public static function save( Config $config, array $input ) {
		$clean = self::sanitise( $input );
		update_option( $config->option_name( 'settings' ), $clean, false );
		return $clean;
	}

	/**
	 * Whether the assistant is paused from the Settings screen.
	 *
	 * @param Config $config Config.
	 * @return bool
	 */
	public static function is_paused( Config $config ) {
		return (bool) get_option( $config->option_name( 'paused' ), false );
	}

	/**
	 * Set pause state.
	 *
	 * @param Config $config Config.
	 * @param bool   $paused Paused.
	 * @return void
	 */
	public static function set_paused( Config $config, $paused ) {
		update_option( $config->option_name( 'paused' ), (bool) $paused, false );
	}

	/**
	 * Whether any kill switch stops all runs (checks and AI).
	 *
	 * @param Config $config Config.
	 * @return bool
	 */
	public static function is_disabled( Config $config ) {
		return $config->is_constant_disabled() || self::is_paused( $config );
	}
}
