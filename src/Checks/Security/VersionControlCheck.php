<?php
/**
 * Exposed version control metadata.
 *
 * Ported from cokama-security-audit Checks/Exposure/* at commit 0622577.
 *
 * @package Cokama\SiteAssistant\Core\Checks\Security
 */

namespace Cokama\SiteAssistant\Core\Checks\Security;

use Cokama\SiteAssistant\Core\Checks\Security\Support\FileExposure;

/**
 * .git and .svn folders.
 */
final class VersionControlCheck extends ExposureBaseCheck {

	/** @return string */
	public function id() {
		return 'version_control';
	}

	/** @return string */
	public function label() {
		return $this->config->i18n()->text( 'Git and SVN folders' );
	}

	/** @return string */
	protected function category() {
		return FileExposure::CATEGORY_VCS;
	}

	/** @return string */
	protected function why() {
		return $this->config->i18n()->text( 'Free tools can rebuild your entire code history from a public .git folder, including any passwords or API keys that were ever committed.' );
	}

	/** @return string */
	protected function fix() {
		return $this->config->i18n()->text( 'Ask your developer to deploy without the .git folder, or block it in the server configuration (for Apache: RedirectMatch 404 /\\.git). Change any passwords that were ever stored in the code.' );
	}
}
