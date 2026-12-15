<?php
/**
 * Gateway using WordPress 7.0+ core AI Client (wp_ai_client_prompt).
 *
 * @package Cokama\SiteAssistant\Core\Ai
 */

namespace Cokama\SiteAssistant\Core\Ai;

use Cokama\SiteAssistant\Core\Config;

/**
 * Uses only the provider connected in Settings > Connectors. No API keys are
 * stored, read, logged or sent by this plugin.
 *
 * Confirmed against WordPress 7.2 (wp-includes/ai-client):
 * - wp_ai_client_prompt( $prompt ) returns WP_AI_Client_Prompt_Builder.
 * - $builder->is_supported_for_text_generation() checks availability.
 * - $builder->using_system_instruction( $text ) sets the fixed instruction.
 * - $builder->as_json_response( $schema ) requests structured JSON.
 * - $builder->generate_result() returns GenerativeAiResult or WP_Error.
 * - $result->toText() returns the reply text.
 * - $result->getTokenUsage() returns TokenUsage with getPromptTokens(),
 *   getCompletionTokens() and getTotalTokens().
 * - $result->getProviderMetadata()->getName() and
 *   $result->getModelMetadata()->getName() name the provider and model.
 */
final class WpAiClientGateway implements AiGateway {

	/**
	 * Kept for call-site compatibility with the injected-config pattern.
	 *
	 * @param Config|null $config Config.
	 */
	public function __construct( $config = null ) {
		unset( $config );
	}

	/**
	 * Whether the core AI Client can generate text with a connected provider.
	 *
	 * @return bool
	 */
	public function is_available() {
		if ( ! function_exists( 'wp_ai_client_prompt' ) ) {
			return false;
		}
		if ( empty( ProviderStatus::connected_names() ) ) {
			return false;
		}
		try {
			$builder = wp_ai_client_prompt( 'Availability check' );
			return (bool) $builder->is_supported_for_text_generation();
		} catch ( \Throwable $e ) {
			return false;
		}
	}

	/**
	 * Provider label.
	 *
	 * @return string
	 */
	public function provider_name() {
		$names = ProviderStatus::connected_names();
		return empty( $names ) ? '' : implode( ', ', $names );
	}

	/**
	 * Generate an explanation through the core AI Client.
	 *
	 * @param string              $system_instruction Fixed system instruction.
	 * @param string              $payload            Untrusted findings payload.
	 * @param array<string,mixed> $schema             JSON schema.
	 * @return AiResult
	 */
	public function generate( $system_instruction, $payload, array $schema ) {
		if ( ! function_exists( 'wp_ai_client_prompt' ) ) {
			return AiResult::failure( 'the WordPress AI Client is not available on this site' );
		}
		if ( empty( ProviderStatus::connected_names() ) ) {
			return AiResult::failure( '' );
		}
		try {
			$builder = wp_ai_client_prompt( $payload );
			if ( ! $builder->is_supported_for_text_generation() ) {
				return AiResult::failure( 'the connected AI provider cannot generate text' );
			}
			$builder->using_system_instruction( $system_instruction );
			$builder->as_json_response( $schema );
			$result = $builder->generate_result();
		} catch ( \Throwable $e ) {
			return AiResult::failure( $e->getMessage() );
		}

		if ( function_exists( 'is_wp_error' ) && is_wp_error( $result ) ) {
			return AiResult::failure( $result->get_error_message() );
		}
		if ( ! is_object( $result ) || ! method_exists( $result, 'toText' ) ) {
			return AiResult::failure( 'the AI provider returned an unexpected result' );
		}

		try {
			$text = (string) $result->toText();
		} catch ( \Throwable $e ) {
			return AiResult::failure( $e->getMessage() );
		}

		$provider = $this->provider_name();
		$model    = '';
		if ( method_exists( $result, 'getProviderMetadata' ) ) {
			$meta = $result->getProviderMetadata();
			if ( is_object( $meta ) && method_exists( $meta, 'getName' ) ) {
				$provider = (string) $meta->getName();
			}
		}
		if ( method_exists( $result, 'getModelMetadata' ) ) {
			$meta = $result->getModelMetadata();
			if ( is_object( $meta ) && method_exists( $meta, 'getName' ) ) {
				$model = (string) $meta->getName();
			}
		}

		$tokens_in  = 0;
		$tokens_out = 0;
		$estimated  = true;
		if ( method_exists( $result, 'getTokenUsage' ) ) {
			$usage = $result->getTokenUsage();
			if ( is_object( $usage ) && method_exists( $usage, 'getPromptTokens' ) && method_exists( $usage, 'getCompletionTokens' ) ) {
				$tokens_in  = (int) $usage->getPromptTokens();
				$tokens_out = (int) $usage->getCompletionTokens();
				if ( $tokens_in > 0 || $tokens_out > 0 ) {
					$estimated = false;
				}
			}
		}
		if ( $estimated ) {
			$tokens_in  = self::estimate_tokens( $system_instruction . "\n" . $payload );
			$tokens_out = self::estimate_tokens( $text );
		}

		return AiResult::success( $text, $tokens_in, $tokens_out, $estimated, $provider, $model );
	}

	/**
	 * Estimate tokens as characters / 4.
	 *
	 * @param string $text Text.
	 * @return int
	 */
	public static function estimate_tokens( $text ) {
		return (int) ceil( strlen( (string) $text ) / 4 );
	}
}
