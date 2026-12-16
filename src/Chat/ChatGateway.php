<?php
/**
 * Chat gateway interface.
 *
 * @package Cokama\SiteAssistant\Core\Chat
 */

namespace Cokama\SiteAssistant\Core\Chat;

/**
 * One round of the chat: send the transcript and tool declarations, get back
 * text and/or function calls. The gateway never executes a function itself.
 */
interface ChatGateway {

	/**
	 * Whether a provider is available.
	 *
	 * @return bool
	 */
	public function is_available();

	/**
	 * Provider label.
	 *
	 * @return string
	 */
	public function provider_name();

	/**
	 * Send one round.
	 *
	 * @param string                          $system   Fixed system instruction.
	 * @param array<int,array<string,string>> $turns    Conversation turns (role user, assistant or tool).
	 * @param array<int,string>               $abilities Allow-listed ability short names.
	 * @param string                          $mode     auto, functions or json.
	 * @return ChatResult
	 */
	public function send( $system, array $turns, array $abilities, $mode = 'auto' );
}
