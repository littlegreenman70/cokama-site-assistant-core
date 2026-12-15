<?php
/**
 * Plugin and theme file editor enabled.
 *
 * Ported from cokama-security-audit Checks/Config/FileEditorCheck.php.
 *
 * @package Cokama\SiteAssistant\Core\Checks\Security
 */

namespace Cokama\SiteAssistant\Core\Checks\Security;

/**
 * DISALLOW_FILE_EDIT / DISALLOW_FILE_MODS.
 */
final class FileEditorCheck extends SecurityBaseCheck {

	/** @return string */
	public function id() {
		return 'file_editor';
	}

	/** @return string */
	public function label() {
		return $this->config->i18n()->text( 'Plugin and theme code editor' );
	}

	/** @return array<int,\Cokama\SiteAssistant\Core\Finding> */
	public function run() {
		$i18n    = $this->config->i18n();
		$blocked = ( defined( 'DISALLOW_FILE_EDIT' ) && DISALLOW_FILE_EDIT ) || ( defined( 'DISALLOW_FILE_MODS' ) && DISALLOW_FILE_MODS );
		$why     = $i18n->text( 'The built-in editor lets anyone logged in as an administrator change PHP code from the browser. If one admin password is stolen, this is the quickest way to plant malware.' );
		if ( $blocked ) {
			return array();
		}
		return $this->finding(
			'recommended',
			$i18n->text( 'The plugin and theme code editor is switched on.' ),
			$why,
			$i18n->text( 'Add define( \'DISALLOW_FILE_EDIT\', true ); to wp-config.php, above the line that says "That\'s all, stop editing!". Edit code by SFTP or Git instead.' )
		);
	}
}
