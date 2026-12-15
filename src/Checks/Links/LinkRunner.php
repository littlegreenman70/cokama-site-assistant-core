<?php
/**
 * Broken link checker ported from iworksie-link-checker (read-only copy).
 *
 * Limits each run to 200 links, uses wp_safe_remote_head with short timeouts
 * and never requests private or local addresses.
 *
 * @package Cokama\SiteAssistant\Core\Checks\Links
 */

namespace Cokama\SiteAssistant\Core\Checks\Links;

use Cokama\SiteAssistant\Core\Config;

/**
 * Extracts links from post content and checks them with safe HTTP requests.
 */
final class LinkRunner {

	/**
	 * Maximum links checked in one run.
	 */
	const MAX_LINKS = 200;

	/**
	 * Request timeout in seconds.
	 */
	const TIMEOUT = 8;

	/**
	 * Config.
	 *
	 * @var Config
	 */
	private $config;

	/**
	 * @param Config $config Config.
	 */
	public function __construct( Config $config ) {
		$this->config = $config;
	}

	/**
	 * Run the link check.
	 *
	 * @param array<string,mixed> $input Optional post_id and max_links.
	 * @return array<string,mixed>
	 */
	public function run( array $input = array() ) {
		$max   = isset( $input['max_links'] ) ? max( 1, min( self::MAX_LINKS, (int) $input['max_links'] ) ) : self::MAX_LINKS;
		$posts = $this->posts( isset( $input['post_id'] ) ? (int) $input['post_id'] : 0 );
		$links = array();
		$found = 0;
		foreach ( $posts as $post ) {
			$base = function_exists( 'get_permalink' ) ? (string) get_permalink( $post ) : '';
			foreach ( $this->extract( (string) $post->post_content, $base ) as $link ) {
				$key = $link['url'] . "\n" . (int) $post->ID;
				if ( isset( $links[ $key ] ) ) {
					continue;
				}
				$links[ $key ] = array(
					'url'     => $link['url'],
					'anchor'  => $link['anchor'],
					'post_id' => (int) $post->ID,
				);
				++$found;
				if ( $found >= $max ) {
					break 2;
				}
			}
		}

		$broken    = array();
		$redirects = array();
		$checked   = 0;
		$skipped   = 0;
		foreach ( $links as $link ) {
			if ( $this->is_private( $link['url'] ) ) {
				++$skipped;
				continue;
			}
			++$checked;
			$result = $this->check_url( $link['url'] );
			if ( $result['code'] >= 400 || 0 === $result['code'] ) {
				$broken[] = array_merge( $link, $result );
			} elseif ( $result['code'] >= 300 && $result['code'] < 400 && '' !== $result['location'] ) {
				$redirects[] = array_merge( $link, $result );
			}
		}

		$findings = array();
		foreach ( $broken as $item ) {
			$findings[] = array(
				'id'        => 'link_broken_' . (int) $item['post_id'],
				'severity'  => 'high',
				'title'     => 'Broken link: ' . $item['url'],
				'detail'    => sprintf( 'In post %d (%s), link "%s" returned %s.', (int) $item['post_id'], $item['anchor'], $item['url'], (string) $item['code'] ),
				'fix_steps' => 'Edit the post and update or remove that link.',
				'evidence'  => substr( $item['url'], 0, 255 ),
			);
		}
		foreach ( $redirects as $item ) {
			$findings[] = array(
				'id'        => 'link_redirect_' . (int) $item['post_id'],
				'severity'  => 'low',
				'title'     => 'Redirected link: ' . $item['url'],
				'detail'    => sprintf( 'In post %d, link "%s" redirects to %s.', (int) $item['post_id'], $item['anchor'], $item['location'] ),
				'fix_steps' => 'Edit the post and point the link at the final address.',
				'evidence'  => substr( $item['url'], 0, 255 ),
			);
		}
		$counts = array(
			'critical' => 0,
			'high'     => count( $broken ),
			'medium'   => 0,
			'low'      => count( $redirects ),
			'info'     => $skipped,
		);
		return array(
			'prompt'      => 'broken-links',
			'links_found' => count( $links ),
			'checked'     => $checked,
			'skipped'     => $skipped,
			'broken'      => $broken,
			'redirects'   => $redirects,
			'counts'      => $counts,
			'findings'    => $findings,
		);
	}

	/**
	 * Published posts (or one post) to scan.
	 *
	 * @param int $post_id Optional post id.
	 * @return array<int,object>
	 */
	private function posts( $post_id ) {
		if ( $post_id > 0 ) {
			$post = get_post( $post_id );
			return $post && is_object( $post ) ? array( $post ) : array();
		}
		$out   = array();
		$query = new \WP_Query(
			array(
				'post_type'      => 'post',
				'post_status'    => 'publish',
				'posts_per_page' => 50,
				'orderby'        => 'modified',
				'order'          => 'DESC',
				'no_found_rows'  => true,
			)
		);
		foreach ( (array) $query->posts as $post ) {
			if ( is_object( $post ) ) {
				$out[] = $post;
			}
		}
		return $out;
	}

	/**
	 * Extract http(s) links from HTML.
	 *
	 * @param string $html     HTML.
	 * @param string $base_url Base URL for relative links.
	 * @return array<int,array{url:string,anchor:string}>
	 */
	public function extract( $html, $base_url ) {
		$html = (string) $html;
		if ( '' === trim( $html ) || ! preg_match_all( '/<a\b[^>]*href\s*=\s*(["\'])(.*?)\1[^>]*>(.*?)<\/a>/is', $html, $matches, PREG_SET_ORDER ) ) {
			return array();
		}
		$out = array();
		foreach ( $matches as $match ) {
			$url = $this->resolve( trim( html_entity_decode( (string) $match[2], ENT_QUOTES, 'UTF-8' ) ), (string) $base_url );
			if ( '' === $url ) {
				continue;
			}
			$anchor = trim( preg_replace( '/\s+/', ' ', wp_strip_all_tags( (string) $match[3] ) ) );
			$out[]  = array(
				'url'    => $url,
				'anchor' => mb_substr( '' === $anchor ? $url : $anchor, 0, 255, 'UTF-8' ),
			);
		}
		return $out;
	}

	/**
	 * Resolve one href against the post permalink. Skips mailto, tel,
	 * javascript and fragment-only hrefs.
	 *
	 * @param string $href     Raw href.
	 * @param string $base_url Base URL.
	 * @return string
	 */
	private function resolve( $href, $base_url ) {
		$href = trim( (string) $href );
		if ( '' === $href || '#' === $href[0] ) {
			return '';
		}
		if ( preg_match( '/^(mailto|tel|javascript|data):/i', $href ) ) {
			return '';
		}
		if ( preg_match( '/^https?:\/\//i', $href ) ) {
			$parts = wp_parse_url( $href );
			if ( ! is_array( $parts ) || empty( $parts['host'] ) || ! in_array( strtolower( (string) ( $parts['scheme'] ?? '' ) ), array( 'http', 'https' ), true ) ) {
				return '';
			}
			return $this->strip_fragment( $href );
		}
		$base = wp_parse_url( (string) $base_url );
		if ( ! is_array( $base ) || empty( $base['host'] ) ) {
			return '';
		}
		$scheme = (string) ( $base['scheme'] ?? 'https' );
		$host   = (string) $base['host'];
		$port   = isset( $base['port'] ) ? ':' . (int) $base['port'] : '';
		if ( 0 === strpos( $href, '//' ) ) {
			return $this->strip_fragment( $scheme . ':' . $href );
		}
		if ( 0 === strpos( $href, '/' ) ) {
			return $this->strip_fragment( $scheme . '://' . $host . $port . $href );
		}
		return $this->strip_fragment( $scheme . '://' . $host . $port . '/' . ltrim( $href, '/' ) );
	}

	/**
	 * Drop the #fragment.
	 *
	 * @param string $url URL.
	 * @return string
	 */
	private function strip_fragment( $url ) {
		$pos = strpos( (string) $url, '#' );
		return false === $pos ? (string) $url : substr( (string) $url, 0, $pos );
	}

	/**
	 * Refuse local, private or invalid hosts before any request.
	 *
	 * @param string $url URL.
	 * @return bool
	 */
	private function is_private( $url ) {
		$host = strtolower( (string) wp_parse_url( (string) $url, PHP_URL_HOST ) );
		if ( '' === $host || 'localhost' === $host || '.' === substr( $host, -1 ) || false === strpos( $host, '.' ) || '.local' === substr( $host, -6 ) ) {
			return true;
		}
		if ( filter_var( $host, FILTER_VALIDATE_IP ) ) {
			return false === filter_var( $host, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE );
		}
		return false;
	}

	/**
	 * Safe HEAD request with short timeout and no redirects followed.
	 *
	 * @param string $url URL.
	 * @return array{code:int,location:string}
	 */
	private function check_url( $url ) {
		$response = wp_safe_remote_head(
			$url,
			array(
				'timeout'     => self::TIMEOUT,
				'redirection' => 0,
				'cookies'     => array(),
				'user-agent'  => 'Cokama Site Assistant/' . $this->config->version() . ' (+https://cokama.com/)',
				'sslverify'   => true,
			)
		);
		if ( is_wp_error( $response ) ) {
			return array(
				'code'     => 0,
				'location' => '',
			);
		}
		return array(
			'code'     => (int) wp_remote_retrieve_response_code( $response ),
			'location' => (string) wp_remote_retrieve_header( $response, 'location' ),
		);
	}
}
