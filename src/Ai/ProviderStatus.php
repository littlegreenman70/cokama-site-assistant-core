<?php
/**
 * Reads which AI providers are configured in Settings > Connectors.
 *
 * @package Cokama\SiteAssistant\Core\Ai
 */

namespace Cokama\SiteAssistant\Core\Ai;

use Cokama\SiteAssistant\Core\Config;

/**
 * Detects connected providers without storing or reading API key values.
 */
final class ProviderStatus {

	/**
	 * Names of configured AI providers. Never returns key values.
	 *
	 * @return array<int,string>
	 */
	public static function connected_names() {
		if ( ! function_exists( 'wp_get_connectors' ) ) {
			return array();
		}
		$connectors = wp_get_connectors();
		if ( ! is_array( $connectors ) ) {
			return array();
		}
		$names = array();
		foreach ( $connectors as $id => $data ) {
			if ( ! is_array( $data ) || ! isset( $data['type'] ) || 'ai_provider' !== $data['type'] ) {
				continue;
			}
			$name = isset( $data['name'] ) && '' !== (string) $data['name'] ? (string) $data['name'] : ucfirst( (string) $id );
			if ( ! self::is_configured( $data ) ) {
				continue;
			}
			$names[] = $name;
		}
		return array_values( array_unique( $names ) );
	}

	/**
	 * Whether a connector has credentials available.
	 *
	 * @param array<string,mixed> $connector Connector data.
	 * @return bool
	 */
	public static function is_configured( array $connector ) {
		$auth   = isset( $connector['authentication'] ) && is_array( $connector['authentication'] ) ? $connector['authentication'] : array();
		$method = isset( $auth['method'] ) ? (string) $auth['method'] : 'none';
		if ( 'none' === $method ) {
			return true;
		}
		if ( ! empty( $auth['constant_name'] ) && defined( (string) $auth['constant_name'] ) ) {
			$value = constant( (string) $auth['constant_name'] );
			if ( is_string( $value ) && '' !== trim( $value ) ) {
				return true;
			}
		}
		if ( ! empty( $auth['env_var_name'] ) ) {
			$value = getenv( (string) $auth['env_var_name'] );
			if ( false !== $value && '' !== trim( (string) $value ) ) {
				return true;
			}
		}
		if ( ! empty( $auth['setting_name'] ) ) {
			$value = get_option( (string) $auth['setting_name'], '' );
			if ( is_string( $value ) && '' !== trim( $value ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Human status line.
	 *
	 * @param Config $config Config for translations.
	 * @return string
	 */
	public static function label( Config $config ) {
		$names = self::connected_names();
		if ( empty( $names ) ) {
			return $config->i18n()->text( 'No AI provider connected' );
		}
		return sprintf(
			/* translators: %s: provider names */
			$config->i18n()->text( 'Connected: %s ✓' ),
			implode( ', ', $names )
		);
	}
}
