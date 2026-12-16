<?php
/**
 * Chat gateway using WordPress 7.0+ core AI Client.
 *
 * @package Cokama\SiteAssistant\Core\Chat
 */

namespace Cokama\SiteAssistant\Core\Chat;

use Cokama\SiteAssistant\Core\Abilities\AllowList;
use Cokama\SiteAssistant\Core\Abilities\Dispatcher;
use Cokama\SiteAssistant\Core\Ai\ProviderStatus;
use Cokama\SiteAssistant\Core\Ai\WpAiClientGateway;
use Cokama\SiteAssistant\Core\Config;

/**
 * Confirmed against WordPress 7.2 (wp-includes/ai-client):
 * - `using_abilities()` converts each registered WP_Ability into a
 *   FunctionDeclaration and forwards it to `using_function_declarations()`.
 * - `as_json_response()` requests structured JSON when the provider cannot
 *   do function calling.
 * - `generate_result()` returns the model message; function calls are
 *   MessageParts whose type `isFunctionCall()` is true.
 *
 * The provider never executes a function: this class only returns the
 * requested calls, and our Dispatcher decides what to run.
 */
final class WpChatGateway implements ChatGateway {

	/**
	 * Config.
	 *
	 * @var Config
	 */
	private $config;

	/**
	 * @param Config $config Config.
	 */
	public function __construct( Config $config ) {
		$this->config = $config;
	}

	/**
	 * Whether a connected provider can generate text.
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
	 * One chat round.
	 *
	 * @param string                          $system    Fixed system instruction.
	 * @param array<int,array<string,string>> $turns     Transcript turns.
	 * @param array<int,string>               $abilities Allow-listed ability short names.
	 * @param string                          $mode      auto, functions or json.
	 * @return ChatResult
	 */
	public function send( $system, array $turns, array $abilities, $mode = 'auto' ) {
		if ( ! function_exists( 'wp_ai_client_prompt' ) ) {
			return ChatResult::failure( 'the WordPress AI Client is not available on this site' );
		}
		$provider = $this->provider_name();
		if ( '' === $provider ) {
			return ChatResult::failure( '' );
		}
		$prompt = ChatTranscript::render( $turns );

		if ( 'json' !== $mode ) {
			$result = $this->send_functions( $prompt, $system, $abilities );
			if ( null !== $result ) {
				return $result;
			}
			if ( 'functions' === $mode ) {
				return ChatResult::failure( 'The AI provider could not use function calling.', $provider );
			}
		}
		return $this->send_json( $prompt, $system, $abilities );
	}

	/**
	 * Function declaration mode. Returns null when the provider rejected the
	 * request because function calling is unsupported, so the caller can fall
	 * back to JSON mode.
	 *
	 * @param string            $prompt    Prompt text.
	 * @param string            $system    System instruction.
	 * @param array<int,string> $abilities Abilities.
	 * @return ChatResult|null
	 */
	private function send_functions( $prompt, $system, array $abilities ) {
		$names = array();
		foreach ( $abilities as $short ) {
			$short = (string) $short;
			if ( ! AllowList::is_allowed( $short ) ) {
				continue;
			}
			$full = AllowList::full_name( $short );
			if ( function_exists( 'wp_has_ability' ) && ! wp_has_ability( $full ) ) {
				continue;
			}
			$names[] = $full;
		}
		try {
			$builder = wp_ai_client_prompt( $prompt );
			if ( ! $builder->is_supported_for_text_generation() ) {
				return ChatResult::failure( 'the connected AI provider cannot generate text' );
			}
			$builder->using_system_instruction( $system );
			if ( ! empty( $names ) ) {
				$builder->using_abilities( ...$names );
			}
			$result = $builder->generate_result();
		} catch ( \Throwable $e ) {
			return $this->maybe_unsupported( $e->getMessage() );
		}
		if ( function_exists( 'is_wp_error' ) && is_wp_error( $result ) ) {
			return $this->maybe_unsupported( $result->get_error_message() );
		}
		if ( ! is_object( $result ) ) {
			return ChatResult::failure( 'the AI provider returned an unexpected result' );
		}
		$parsed = $this->parse_result( $result, 'functions' );
		if ( ! $parsed->ok && '' === $parsed->text && empty( $parsed->function_calls ) && preg_match( '/function|tool|declaration|unsupported/i', $parsed->error ) ) {
			return null;
		}
		if ( $parsed->ok && '' === trim( $parsed->text ) && empty( $parsed->function_calls ) ) {
			return ChatResult::failure( 'the AI provider returned an empty reply', $parsed->provider, $parsed->model );
		}
		return $parsed;
	}

	/**
	 * Return null when the error says function calling is unsupported.
	 *
	 * @param string $message Error message.
	 * @return ChatResult|null
	 */
	private function maybe_unsupported( $message ) {
		$message = (string) $message;
		if ( preg_match( '/function|tool|declaration|unsupported|not supported/i', $message ) ) {
			return null;
		}
		return ChatResult::failure( $message, $this->provider_name() );
	}

	/**
	 * JSON fallback mode: no declarations, model returns reply + actions JSON.
	 *
	 * @param string            $prompt    Prompt text.
	 * @param string            $system    System instruction.
	 * @param array<int,string> $abilities Abilities.
	 * @return ChatResult
	 */
	private function send_json( $prompt, $system, array $abilities ) {
		$schemas = AllowList::schemas( $this->config );
		$list    = '';
		foreach ( $abilities as $short ) {
			$short = (string) $short;
			if ( ! AllowList::is_allowed( $short ) || ! isset( $schemas[ $short ] ) ) {
				continue;
			}
			$list .= '- ' . $short . ': ' . AllowList::description( $this->config, $short ) . ' Input schema: ' . wp_json_encode( $schemas[ $short ] ) . "\n";
		}
		$instruction = $system . "\n\nAvailable abilities (only these may be used):\n" . $list . "\nReturn JSON with a plain-English reply and an actions array. Each action has an ability name and an input object. Never claim a change was made; changes only become proposals.";
		$dispatcher  = new Dispatcher( $this->config );
		try {
			$builder = wp_ai_client_prompt( $prompt );
			if ( ! $builder->is_supported_for_text_generation() ) {
				return ChatResult::failure( 'the connected AI provider cannot generate text' );
			}
			$builder->using_system_instruction( $instruction );
			$builder->as_json_response( $dispatcher->json_response_schema() );
			$result = $builder->generate_result();
		} catch ( \Throwable $e ) {
			return ChatResult::failure( $e->getMessage(), $this->provider_name() );
		}
		if ( function_exists( 'is_wp_error' ) && is_wp_error( $result ) ) {
			return ChatResult::failure( $result->get_error_message(), $this->provider_name() );
		}
		if ( ! is_object( $result ) || ! method_exists( $result, 'toText' ) ) {
			return ChatResult::failure( 'the AI provider returned an unexpected result' );
		}
		$parsed = self::parse_json_reply( (string) $result->toText() );
		if ( null === $parsed ) {
			return ChatResult::failure( 'the AI provider returned an answer that was not the expected JSON' );
		}
		$data = $this->parse_metadata( $result );
		return ChatResult::success(
			array_merge(
				$data,
				array(
					'text'           => $parsed['reply'],
					'function_calls' => $parsed['function_calls'],
					'mode'           => 'json',
				)
			)
		);
	}

	/**
	 * Turn a GenerativeAiResult into a ChatResult.
	 *
	 * @param object $result Result.
	 * @param string $mode   Mode name.
	 * @return ChatResult
	 */
	private function parse_result( $result, $mode ) {
		$text  = '';
		$calls = array();
		if ( method_exists( $result, 'toMessage' ) ) {
			$message = $result->toMessage();
			if ( is_object( $message ) && method_exists( $message, 'getParts' ) ) {
				foreach ( (array) $message->getParts() as $part ) {
					if ( ! is_object( $part ) ) {
						continue;
					}
					if ( method_exists( $part, 'getType' ) && method_exists( $part, 'getFunctionCall' ) && $part->getType()->isFunctionCall() ) {
						$call = $part->getFunctionCall();
						if ( is_object( $call ) ) {
							$args = $call->getArgs();
							if ( is_string( $args ) ) {
								$decoded = json_decode( $args, true );
								$args    = is_array( $decoded ) ? $decoded : array();
							}
							if ( ! is_array( $args ) ) {
								$args = array();
							}
							$calls[] = array(
								'id'   => null !== $call->getId() ? (string) $call->getId() : 'call-' . (string) count( $calls ),
								'name' => null !== $call->getName() ? (string) $call->getName() : '',
								'args' => $args,
							);
						}
						continue;
					}
					if ( method_exists( $part, 'getText' ) ) {
						$part_text = $part->getText();
						if ( is_string( $part_text ) && '' !== $part_text ) {
							$text .= ( '' === $text ? '' : "\n" ) . $part_text;
						}
					}
				}
			}
		}
		if ( '' === $text && method_exists( $result, 'toText' ) ) {
			$text = (string) $result->toText();
		}
		$data = $this->parse_metadata( $result );
		return ChatResult::success(
			array_merge(
				$data,
				array(
					'text'           => $text,
					'function_calls' => $calls,
					'mode'           => $mode,
				)
			)
		);
	}

	/**
	 * Provider, model and token metadata of a result.
	 *
	 * @param object $result Result.
	 * @return array<string,mixed>
	 */
	private function parse_metadata( $result ) {
		$provider   = $this->provider_name();
		$model      = '';
		$tokens_in  = 0;
		$tokens_out = 0;
		$estimated  = true;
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
		if ( $estimated && method_exists( $result, 'toText' ) ) {
			$tokens_out = WpAiClientGateway::estimate_tokens( (string) $result->toText() );
		}
		return array(
			'tokens_in'  => $tokens_in,
			'tokens_out' => $tokens_out,
			'estimated'  => $estimated,
			'provider'   => $provider,
			'model'      => $model,
		);
	}

	/**
	 * Parse the JSON fallback reply text.
	 *
	 * @param string $text Raw JSON text.
	 * @return array{reply:string,function_calls:array<int,array{id:string,name:string,args:array<string,mixed>}>}|null
	 */
	public static function parse_json_reply( $text ) {
		$data = json_decode( (string) $text, true );
		if ( ! is_array( $data ) || ! isset( $data['reply'] ) || ! is_string( $data['reply'] ) ) {
			return null;
		}
		$calls = array();
		if ( isset( $data['actions'] ) && is_array( $data['actions'] ) ) {
			foreach ( $data['actions'] as $index => $action ) {
				if ( ! is_array( $action ) || ! isset( $action['ability'] ) || ! is_string( $action['ability'] ) ) {
					continue;
				}
				$input   = isset( $action['input'] ) && is_array( $action['input'] ) ? $action['input'] : array();
				$calls[] = array(
					'id'   => 'json-' . (string) $index,
					'name' => (string) $action['ability'],
					'args' => $input,
				);
			}
		}
		return array(
			'reply'          => (string) $data['reply'],
			'function_calls' => $calls,
		);
	}
}
