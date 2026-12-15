<?php
/**
 * Read-only requests to the site's own URLs, as a logged-out visitor.
 *
 * Ported from cokama-security-audit support/Probe.php at commit 0622577.
 *
 * @package Cokama\SiteAssistant\Core\Checks\Security\Support
 */

namespace Cokama\SiteAssistant\Core\Checks\Security\Support;

/**
 * Small self-probes used by security checks (never sends site data anywhere).
 */
final class Probe {

	const BODY_LIMIT = 8192;
	const TIMEOUT    = 6;

	/**
	 * Fetch a URL on this site.
	 *
	 * @param string              $url    Absolute URL.
	 * @param string              $method GET|POST|HEAD.
	 * @param array<string,mixed> $extra  Extra wp_remote_request args.
	 * @return array{reachable:bool,code:int,body:string,headers:array<string,string>,error:string}
	 */
	public static function fetch( $url, $method = 'GET', array $extra = array() ) {
		$args = array_merge(
			array(
				'method'              => $method,
				'timeout'             => self::TIMEOUT,
				'redirection'         => 0,
				'limit_response_size' => self::BODY_LIMIT,
				'cookies'             => array(),
				'sslverify'           => true,
				'user-agent'          => 'Cokama Site Assistant; ' . home_url( '/' ),
				'headers'             => array(),
			),
			$extra
		);

		// Self-probe of the site's own URL (wp_safe_remote_* would refuse local hosts).
		$response = wp_remote_request( $url, $args );
		if ( is_wp_error( $response ) ) {
			return array(
				'reachable' => false,
				'code'      => 0,
				'body'      => '',
				'headers'   => array(),
				'error'     => $response->get_error_message(),
			);
		}

		$headers = array();
		$raw     = wp_remote_retrieve_headers( $response );
		if ( is_object( $raw ) && method_exists( $raw, 'getAll' ) ) {
			$raw = $raw->getAll();
		}
		if ( is_array( $raw ) ) {
			foreach ( $raw as $name => $value ) {
				$headers[ strtolower( (string) $name ) ] = is_array( $value ) ? implode( ', ', array_map( 'strval', $value ) ) : (string) $value;
			}
		}

		$body = (string) wp_remote_retrieve_body( $response );
		if ( strlen( $body ) > self::BODY_LIMIT ) {
			$body = substr( $body, 0, self::BODY_LIMIT );
		}

		return array(
			'reachable' => true,
			'code'      => (int) wp_remote_retrieve_response_code( $response ),
			'body'      => $body,
			'headers'   => $headers,
			'error'     => '',
		);
	}

	/**
	 * Whether a response is a successful download (200 or partial 206).
	 *
	 * @param array<string,mixed> $response Probe result.
	 * @return bool
	 */
	public static function is_ok( array $response ) {
		return ! empty( $response['reachable'] ) && in_array( (int) $response['code'], array( 200, 206 ), true );
	}

	/**
	 * Whether the body looks like an HTML page (soft 404s, themes).
	 *
	 * @param string $body Body prefix.
	 * @return bool
	 */
	public static function looks_like_html( $body ) {
		$start = strtolower( ltrim( substr( (string) $body, 0, 512 ) ) );
		return 0 === strpos( $start, '<!doctype html' )
			|| 0 === strpos( $start, '<html' )
			|| false !== strpos( $start, '<head' )
			|| false !== strpos( $start, '<body' );
	}
}
