<?php
/**
 * XML-RPC password guessing endpoint.
 *
 * Ported from cokama-security-audit Checks/Access/XmlRpcCheck.php.
 *
 * @package Cokama\SiteAssistant\Core\Checks\Security
 */

namespace Cokama\SiteAssistant\Core\Checks\Security;

use Cokama\SiteAssistant\Core\Checks\Security\Support\Probe;

/**
 * xmlrpc_enabled filter + a harmless system.listMethods request.
 */
final class XmlRpcCheck extends SecurityBaseCheck {

	/** @return string */
	public function id() {
		return 'xmlrpc';
	}

	/** @return string */
	public function label() {
		return $this->config->i18n()->text( 'XML-RPC' );
	}

	/** @return array<int,\Cokama\SiteAssistant\Core\Finding> */
	public function run() {
		$i18n = $this->config->i18n();
		$why  = $i18n->text( 'xmlrpc.php is an old remote-publishing interface. Bots use it to try hundreds of passwords in a single request, which gets past many login limiters. Most sites no longer need it (the Jetpack plugin and some mobile apps are the main exceptions).' );
		$fix  = $i18n->text( 'If you do not use Jetpack or a desktop/mobile publishing app, block xmlrpc.php. Most security plugins have a "Disable XML-RPC" switch, or your host can block it at the server.' );

		if ( ! apply_filters( 'xmlrpc_enabled', true ) ) { // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- reading core's own setting.
			return array();
		}

		$body     = '<?xml version="1.0"?><methodCall><methodName>system.listMethods</methodName><params></params></methodCall>';
		$response = Probe::fetch(
			site_url( 'xmlrpc.php' ),
			'POST',
			array(
				'body'    => $body,
				'headers' => array( 'Content-Type' => 'text/xml' ),
			)
		);

		if ( empty( $response['reachable'] ) ) {
			return $this->finding(
				'info',
				sprintf(
					/* translators: %s: error message */
					$i18n->text( 'XML-RPC is switched on in WordPress, but we could not test whether the server blocks it (%s).' ),
					(string) $response['error']
				),
				$why,
				$fix
			);
		}
		if ( 200 === (int) $response['code'] && false !== strpos( (string) $response['body'], 'methodResponse' ) ) {
			$multicall = false !== strpos( (string) $response['body'], 'system.multicall' );
			return $this->finding(
				'recommended',
				$multicall
					? $i18n->text( 'xmlrpc.php is open and accepts many login attempts in one request (system.multicall).' )
					: $i18n->text( 'xmlrpc.php is open to the public.' ),
				$why,
				$fix,
				array( 'evidence' => $multicall ? 'xmlrpc.php reachable (system.multicall present)' : 'xmlrpc.php reachable' )
			);
		}
		return array();
	}
}
