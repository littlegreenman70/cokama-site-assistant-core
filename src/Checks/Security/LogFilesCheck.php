<?php
/**
 * Exposed log files.
 *
 * Ported from cokama-security-audit Checks/Exposure/* at commit 0622577.
 *
 * @package Cokama\SiteAssistant\Core\Checks\Security
 */

namespace Cokama\SiteAssistant\Core\Checks\Security;

use Cokama\SiteAssistant\Core\Checks\Security\Support\FileExposure;

/**
 * Debug and error logs in the web root.
 */
final class LogFilesCheck extends ExposureBaseCheck {

	/** @return string */
	public function id() {
		return 'log_files';
	}

	/** @return string */
	public function label() {
		return $this->config->i18n()->text( 'Log files' );
	}

	/** @return string */
	protected function category() {
		return FileExposure::CATEGORY_LOGS;
	}

	/** @return string */
	protected function why() {
		return $this->config->i18n()->text( 'wp-content/debug.log is public by default. Logs reveal server paths, plugin names and sometimes email addresses or form data, which helps attackers.' );
	}

	/** @return string */
	protected function fix() {
		return $this->config->i18n()->text( 'Delete the log files. If you need debug logging, set WP_DEBUG_LOG in wp-config.php to a path outside the website folder.' );
	}
}
