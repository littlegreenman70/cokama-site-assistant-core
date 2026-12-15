<?php
/**
 * Finds the active SEO plugin adapter.
 *
 * @package Cokama\SiteAssistant\Core\Seo
 */

namespace Cokama\SiteAssistant\Core\Seo;

/**
 * Checks Yoast SEO, Rank Math, SEOPress and All in One SEO in that order.
 */
final class SeoAdapters {

	/**
	 * Adapter instances.
	 *
	 * @var array<int,SeoAdapter>
	 */
	private $adapters;

	/**
	 * @param array<int,SeoAdapter>|null $adapters Optional fixed adapter list for tests.
	 */
	public function __construct( $adapters = null ) {
		$this->adapters = is_array( $adapters ) ? $adapters : array(
			new Yoast(),
			new RankMath(),
			new SeoPress(),
			new Aioseo(),
		);
	}

	/**
	 * All known adapters in priority order.
	 *
	 * @return array<int,SeoAdapter>
	 */
	public function all() {
		return $this->adapters;
	}

	/**
	 * First active adapter, or null.
	 *
	 * @return SeoAdapter|null
	 */
	public function active() {
		foreach ( $this->adapters as $adapter ) {
			if ( $adapter->is_active() ) {
				return $adapter;
			}
		}
		return null;
	}
}
