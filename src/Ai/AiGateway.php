<?php
/**
 * AI access interface. Unit tests never call a real provider.
 *
 * @package Cokama\SiteAssistant\Core\Ai
 */

namespace Cokama\SiteAssistant\Core\Ai;

/**
 * One fixed interface for AI explanations.
 */
interface AiGateway {

	/**
	 * Whether a provider is available for text generation.
	 *
	 * @return bool
	 */
	public function is_available();

	/**
	 * Human-readable provider label for status screens.
	 *
	 * @return string
	 */
	public function provider_name();

	/**
	 * Ask the AI to explain findings.
	 *
	 * @param string              $system_instruction Fixed system instruction.
	 * @param string              $payload            Untrusted findings payload.
	 * @param array<string,mixed> $schema             JSON schema for the reply.
	 * @return AiResult
	 */
	public function generate( $system_instruction, $payload, array $schema );
}
