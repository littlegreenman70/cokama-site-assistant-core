<?php
/**
 * Base for "can the public download this file?" checks.
 *
 * Ported from cokama-security-audit Checks/Exposure/AbstractExposureCheck.php.
 *
 * @package Cokama\SiteAssistant\Core\Checks\Security
 */

namespace Cokama\SiteAssistant\Core\Checks\Security;

use Cokama\SiteAssistant\Core\Checks\Security\Support\Bytes;
use Cokama\SiteAssistant\Core\Checks\Security\Support\FileExposure;

/**
 * Finds files on disk, then requests each one like a visitor would.
 */
abstract class ExposureBaseCheck extends SecurityBaseCheck {

	/**
	 * FileExposure category.
	 *
	 * @return string
	 */
	abstract protected function category();

	/** @return string */
	abstract protected function why();

	/** @return string */
	abstract protected function fix();

	/** @return array<int,\Cokama\SiteAssistant\Core\Finding> */
	public function run() {
		$i18n  = $this->config->i18n();
		$audit = FileExposure::audit( $this->category() );

		if ( ! empty( $audit['exposed'] ) ) {
			return $this->finding(
				'critical',
				sprintf(
					/* translators: %d: number of files */
					$i18n->text_n(
						'%d item can be downloaded by anyone who knows its address. We requested it as a logged-out visitor and got the real content back.',
						'%d items can be downloaded by anyone who knows their address. We requested them as a logged-out visitor and got the real content back.',
						count( $audit['exposed'] )
					),
					count( $audit['exposed'] )
				),
				$this->why(),
				$this->fix(),
				array( 'matches' => $this->matches( $audit['exposed'], $i18n->text( 'Downloadable' ) ) )
			);
		}

		if ( ! empty( $audit['blocked'] ) || ! empty( $audit['unconfirmed'] ) ) {
			$matches     = array_merge(
				$this->matches( $audit['blocked'], $i18n->text( 'On the server, blocked from download' ) ),
				$this->matches( $audit['unconfirmed'], $i18n->text( 'On the server, could not test' ) )
			);
			$description = $i18n->text( 'These files are on the server but could not be downloaded when we tried. They are safe for now, but a server change (new host, lost .htaccess rule) could expose them.' );
			if ( ! empty( $audit['unconfirmed'] ) ) {
				$description = $i18n->text( 'These files are on the server. Some could not be tested because the site could not request its own pages, or the check ran out of time.' );
				if ( '' !== (string) $audit['probe_error'] ) {
					$description .= ' ' . sprintf(
						/* translators: %s: error message */
						$i18n->text( 'Error: %s' ),
						(string) $audit['probe_error']
					);
				}
			}
			return $this->finding(
				'recommended',
				$description,
				$this->why(),
				$i18n->text( 'Move these files out of the website folder (or delete them once you are sure they are not needed). Keep backups somewhere private, such as your computer or cloud storage.' ),
				array( 'matches' => $matches )
			);
		}
		return array();
	}

	/**
	 * Format files for evidence.
	 *
	 * @param array<int,array<string,mixed>> $items Candidates.
	 * @param string                         $kind  Label.
	 * @return array<int,array<string,string>>
	 */
	protected function matches( array $items, $kind ) {
		$out = array();
		foreach ( $items as $item ) {
			$out[] = array(
				'relative' => (string) $item['relative'],
				'kind'     => $kind,
				'size'     => ! empty( $item['is_dir'] ) ? '' : Bytes::format( (int) $item['bytes'] ),
			);
		}
		return $out;
	}
}
