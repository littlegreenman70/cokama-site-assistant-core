<?php
/**
 * Exposed backup archives and SQL dumps.
 *
 * Ported from cokama-security-audit Checks/Exposure/* at commit 0622577.
 *
 * @package Cokama\SiteAssistant\Core\Checks\Security
 */

namespace Cokama\SiteAssistant\Core\Checks\Security;

use Cokama\SiteAssistant\Core\Checks\Security\Support\FileExposure;

/**
 * Backup archives and database dumps.
 */
final class BackupFilesCheck extends ExposureBaseCheck {

	/** @return string */
	public function id() {
		return 'backup_files';
	}

	/** @return string */
	public function label() {
		return $this->config->i18n()->text( 'Backups and database dumps' );
	}

	/** @return string */
	protected function category() {
		return FileExposure::CATEGORY_BACKUPS;
	}

	/** @return string */
	protected function why() {
		return $this->config->i18n()->text( 'Bots constantly try names like backup.zip and database.sql. A downloadable backup contains your whole site: customer details, password hashes and the database password.' );
	}

	/** @return string */
	protected function fix() {
		return $this->config->i18n()->text( 'Move these files off the web server, or at least out of the website folder. If a backup plugin made them, change its settings so it stores backups in cloud storage or a protected folder.' );
	}
}
