<?php
/**
 * Exposed secret and configuration files.
 *
 * Ported from cokama-security-audit Checks/Exposure/* at commit 0622577.
 *
 * @package Cokama\SiteAssistant\Core\Checks\Security
 */

namespace Cokama\SiteAssistant\Core\Checks\Security;

use Cokama\SiteAssistant\Core\Checks\Security\Support\FileExposure;

/**
 * Copies of wp-config, .env and phpinfo pages.
 */
final class SecretFilesCheck extends ExposureBaseCheck {

	/** @return string */
	public function id() {
		return 'secret_files';
	}

	/** @return string */
	public function label() {
		return $this->config->i18n()->text( 'Config and password files' );
	}

	/** @return string */
	protected function category() {
		return FileExposure::CATEGORY_SECRETS;
	}

	/** @return string */
	protected function why() {
		return $this->config->i18n()->text( 'A copy such as wp-config.php.bak is sent as plain text instead of being run, so it hands over your database password and secret keys. A phpinfo page shows server paths and settings attackers use to plan an attack.' );
	}

	/** @return string */
	protected function fix() {
		return $this->config->i18n()->text( 'Delete these files from the server today (download a copy first if you need one). Then change your database password and generate new security keys in wp-config.php, because the old ones may already have been copied.' );
	}
}
