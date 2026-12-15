<?php
/**
 * Runs the ported security checks one at a time.
 *
 * @package Cokama\SiteAssistant\Core\Checks\Security
 */

namespace Cokama\SiteAssistant\Core\Checks\Security;

use Cokama\SiteAssistant\Core\Config;

/**
 * Orchestrates the security checks so the admin UI can show steady progress.
 */
final class SecurityScanner {

	/**
	 * Config.
	 *
	 * @var Config
	 */
	private $config;

	/**
	 * Ordered check instances.
	 *
	 * @var array<int,SecurityBaseCheck>|null
	 */
	private $checks = null;

	/**
	 * @param Config $config Config.
	 */
	public function __construct( Config $config ) {
		$this->config = $config;
	}

	/**
	 * Ordered checks.
	 *
	 * @return array<int,SecurityBaseCheck>
	 */
	public function checks() {
		if ( null === $this->checks ) {
			$this->checks = array(
				new FileEditorCheck( $this->config ),
				new DebugDisplayCheck( $this->config ),
				new DirectoryListingCheck( $this->config ),
				new FilePermissionsCheck( $this->config ),
				new WpConfigLocationCheck( $this->config ),
				new AdminUsernameCheck( $this->config ),
				new UserEnumerationCheck( $this->config ),
				new XmlRpcCheck( $this->config ),
				new PhpVersionCheck( $this->config ),
				new HttpsCheck( $this->config ),
				new SecurityKeysCheck( $this->config ),
				new DatabasePrefixCheck( $this->config ),
				new ReadmeFileCheck( $this->config ),
				new LoginProtectionCheck( $this->config ),
				new SecretFilesCheck( $this->config ),
				new LogFilesCheck( $this->config ),
				new BackupFilesCheck( $this->config ),
				new VersionControlCheck( $this->config ),
			);
		}
		return $this->checks;
	}

	/**
	 * Run one check per call.
	 *
	 * @param array<string,mixed> $state Batch state.
	 * @return array<string,mixed>
	 */
	public function batch( array $state ) {
		$checks = $this->checks();
		$total  = count( $checks );
		$index  = isset( $state['index'] ) ? max( 0, (int) $state['index'] ) : 0;
		$found  = array();
		$label  = '';
		if ( $index < $total ) {
			$check = $checks[ $index ];
			$label = isset( $state['label'] ) ? (string) $state['label'] : $check->label();
			$found = $check->run();
			++$index;
		}
		$next = $index < $total ? $checks[ $index ]->label() : '';
		return array(
			'findings' => is_array( $found ) ? $found : array(),
			'state'    => array(
				'index' => $index,
				'label' => $next,
			),
			'done'     => $index >= $total,
			'checked'  => $index,
			'total'    => $total,
			'step'     => $label,
		);
	}
}
