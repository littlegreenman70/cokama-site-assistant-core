<?php
/**
 * PHPStan-only stubs for the WordPress 7.2 AI Client functions and classes.
 *
 * WordPress stubs package does not yet include the AI Client API. This file is
 * listed in phpstan.neon.dist scanFiles and is never loaded at runtime.
 *
 * @package Cokama\SiteAssistant\Core\Tests
 */

/**
 * Stub token usage.
 */
class Cokama_Sac_Stub_Token_Usage {
	/** @return int */
	public function getPromptTokens() {
		return 0;
	}
	/** @return int */
	public function getCompletionTokens() {
		return 0;
	}
	/** @return int */
	public function getTotalTokens() {
		return 0;
	}
}

/**
 * Stub named metadata.
 */
class Cokama_Sac_Stub_Named {
	/** @return string */
	public function getName() {
		return '';
	}
}

/**
 * Stub AI result.
 */
class Cokama_Sac_Stub_Result {
	/** @return string */
	public function toText() {
		return '';
	}
	/** @return string */
	public function get_error_message() {
		return '';
	}
	/** @return Cokama_Sac_Stub_Token_Usage */
	public function getTokenUsage() {
		return new Cokama_Sac_Stub_Token_Usage();
	}
	/** @return Cokama_Sac_Stub_Named */
	public function getProviderMetadata() {
		return new Cokama_Sac_Stub_Named();
	}
	/** @return Cokama_Sac_Stub_Named */
	public function getModelMetadata() {
		return new Cokama_Sac_Stub_Named();
	}
}

/**
 * Stub prompt builder.
 */
class Cokama_Sac_Stub_Builder {
	/** @return bool */
	public function is_supported_for_text_generation() {
		return true;
	}
	/**
	 * @param string $text Instruction.
	 * @return $this
	 */
	public function using_system_instruction( $text ) {
		return $this;
	}
	/**
	 * @param mixed ...$args Args.
	 * @return $this
	 */
	public function using_abilities( ...$args ) {
		return $this;
	}
	/**
	 * @param mixed ...$args Args.
	 * @return $this
	 */
	public function using_function_declarations( ...$args ) {
		return $this;
	}
	/**
	 * @param mixed $schema Schema.
	 * @return $this
	 */
	public function as_json_response( $schema = null ) {
		return $this;
	}
	/** @return Cokama_Sac_Stub_Result|WP_Error */
	public function generate_result() {
		return new Cokama_Sac_Stub_Result();
	}
}

/**
 * Stub wp_ai_client_prompt().
 *
 * @param string $prompt Prompt.
 * @return Cokama_Sac_Stub_Builder
 */
function wp_ai_client_prompt( $prompt = '' ) {
	return new Cokama_Sac_Stub_Builder();
}
