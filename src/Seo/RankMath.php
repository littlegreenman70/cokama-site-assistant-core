<?php
/**
 * Rank Math adapter.
 *
 * @package Cokama\SiteAssistant\Core\Seo
 */

namespace Cokama\SiteAssistant\Core\Seo;

/**
 * Writes `rank_math_title` and `rank_math_description`.
 */
final class RankMath extends AbstractSeoAdapter {

	/**
	 * @return string
	 */
	public function slug() {
		return 'rank-math';
	}

	/**
	 * @return string
	 */
	public function label() {
		return 'Rank Math';
	}

	/**
	 * @return bool
	 */
	public function is_active() {
		return defined( 'RANK_MATH_VERSION' ) || class_exists( 'RankMath' );
	}

	/**
	 * @return string
	 */
	public function title_key() {
		return 'rank_math_title';
	}

	/**
	 * @return string
	 */
	public function description_key() {
		return 'rank_math_description';
	}
}
