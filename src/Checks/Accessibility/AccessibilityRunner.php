<?php
/**
 * Server-side accessibility checks ported from
 * iworksie-accessibility-checker (read-only copy).
 *
 * Extends the WCAG issue set with checks that can run on saved content:
 * missing image alt text, heading order, vague link text, table headers and
 * iframe titles.
 *
 * @package Cokama\SiteAssistant\Core\Checks\Accessibility
 */

namespace Cokama\SiteAssistant\Core\Checks\Accessibility;

/**
 * Content accessibility checker. Proposals are only ever created through the
 * normal proposal abilities.
 */
final class AccessibilityRunner {

	/**
	 * Run the check for one post or up to 20 published posts.
	 *
	 * @param array<string,mixed> $input Optional post_id.
	 * @return array<string,mixed>
	 */
	public function run( array $input = array() ) {
		$post_id  = isset( $input['post_id'] ) ? (int) $input['post_id'] : 0;
		$posts    = $this->posts( $post_id );
		$items    = array();
		$findings = array();
		foreach ( $posts as $post ) {
			$issues = $this->check_html( (string) $post->post_content );
			if ( empty( $issues ) ) {
				continue;
			}
			$post_id = (int) $post->ID;
			$items[] = array(
				'post_id' => $post_id,
				'title'   => wp_strip_all_tags( (string) $post->post_title ),
				'issues'  => $issues,
			);
			foreach ( $issues as $issue ) {
				$findings[] = array(
					'id'        => 'a11y_' . $issue['code'] . '_' . $post_id,
					'severity'  => $issue['severity'],
					'title'     => $issue['title'],
					'detail'    => sprintf( 'Post %d (%s): %s', $post_id, wp_strip_all_tags( (string) $post->post_title ), $issue['detail'] ),
					'fix_steps' => $issue['fix'],
					'evidence'  => substr( (string) $issue['sample'], 0, 200 ),
				);
			}
		}
		$counts = array(
			'critical' => 0,
			'high'     => 0,
			'medium'   => 0,
			'low'      => 0,
			'info'     => 0,
		);
		foreach ( $findings as $finding ) {
			$severity = (string) $finding['severity'];
			if ( isset( $counts[ $severity ] ) ) {
				++$counts[ $severity ];
			}
		}
		return array(
			'prompt'   => 'accessibility-check',
			'checked'  => count( $posts ),
			'counts'   => $counts,
			'items'    => $items,
			'findings' => $findings,
		);
	}

	/**
	 * Posts to check.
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
				'post_type'      => array( 'post', 'page' ),
				'post_status'    => 'publish',
				'posts_per_page' => 20,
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
	 * WCAG-oriented checks on one post's HTML.
	 *
	 * @param string $html Post content.
	 * @return array<int,array<string,string>>
	 */
	public function check_html( $html ) {
		$html   = (string) $html;
		$issues = array();
		if ( trim( $html ) === '' ) {
			return $issues;
		}

		if ( preg_match_all( '/<img\b[^>]*>/i', $html, $images ) ) {
			$missing = 0;
			$sample  = '';
			foreach ( $images[0] as $tag ) {
				if ( ! preg_match( '/\balt\s*=\s*(["\'])\s*(\S.*?)\1/i', $tag ) ) {
					++$missing;
					if ( '' === $sample ) {
						$sample = $tag;
					}
				}
			}
			if ( $missing > 0 ) {
				$issues[] = array(
					'code'     => 'missing_alt',
					'severity' => 'high',
					'title'    => 'Images missing alt text',
					'detail'   => (string) $missing . ' images have no alt text.',
					'fix'      => 'Add short, descriptive alt text to each image (or empty alt for decoration).',
					'sample'   => $sample,
				);
			}
		}

		$headings = array();
		if ( preg_match_all( '/<h([1-6])\b/i', $html, $found ) ) {
			foreach ( $found[1] as $level ) {
				$headings[] = (int) $level;
			}
		}
		if ( ! empty( $headings ) ) {
			$h1 = count(
				array_filter(
					$headings,
					static function ( $l ) {
						return 1 === $l;
					}
				)
			);
			if ( 0 === $h1 ) {
				$issues[] = array(
					'code'     => 'no_h1',
					'severity' => 'medium',
					'title'    => 'No level-one heading',
					'detail'   => 'Content has no H1 heading.',
					'fix'      => 'Add one clear H1 heading that describes the page.',
					'sample'   => '',
				);
			} elseif ( $h1 > 1 ) {
				$issues[] = array(
					'code'     => 'multiple_h1',
					'severity' => 'medium',
					'title'    => 'Several level-one headings',
					'detail'   => (string) $h1 . ' H1 headings found.',
					'fix'      => 'Keep one H1 and use H2/H3 for sections.',
					'sample'   => '',
				);
			}
			$previous = 0;
			foreach ( $headings as $level ) {
				if ( $previous > 0 && $level > $previous + 1 ) {
					$issues[] = array(
						'code'     => 'heading_skip',
						'severity' => 'medium',
						'title'    => 'Heading levels skip a step',
						'detail'   => 'Heading level jumps from H' . $previous . ' to H' . $level . '.',
						'fix'      => 'Use heading levels in order (H2 then H3).',
						'sample'   => 'H' . $previous . ' -> H' . $level,
					);
					break;
				}
				$previous = $level;
			}
		}

		$vague = array( 'click here', 'here', 'read more', 'more', 'this link', 'link' );
		if ( preg_match_all( '/<a\b[^>]*href\s*=\s*(["\'])(.*?)\1[^>]*>(.*?)<\/a>/is', $html, $anchors, PREG_SET_ORDER ) ) {
			$bad   = 0;
			$first = '';
			foreach ( $anchors as $anchor ) {
				$text = strtolower( trim( preg_replace( '/\s+/', ' ', wp_strip_all_tags( (string) $anchor[3] ) ) ) );
				if ( in_array( $text, $vague, true ) ) {
					++$bad;
					if ( '' === $first ) {
						$first = (string) $anchor[3];
					}
				}
			}
			if ( $bad > 0 ) {
				$issues[] = array(
					'code'     => 'vague_link_text',
					'severity' => 'low',
					'title'    => 'Vague link text',
					'detail'   => (string) $bad . ' links use text that does not say where they go.',
					'fix'      => 'Describe the destination in the link text.',
					'sample'   => $first,
				);
			}
		}

		if ( preg_match_all( '/<table\b[^>]*>/i', $html, $tables ) ) {
			$bad_tables = 0;
			foreach ( $tables[0] as $table ) {
				if ( false === stripos( $html, '<th' ) ) {
					++$bad_tables;
				}
			}
			if ( $bad_tables > 0 ) {
				$issues[] = array(
					'code'     => 'table_no_headers',
					'severity' => 'medium',
					'title'    => 'Tables without header cells',
					'detail'   => 'A table has no <th> header cells.',
					'fix'      => 'Add header cells with scope to the first row.',
					'sample'   => '<table>',
				);
			}
		}

		if ( preg_match_all( '/<iframe\b[^>]*>/i', $html, $frames ) ) {
			$bad_frames = 0;
			foreach ( $frames[0] as $frame ) {
				if ( ! preg_match( '/\btitle\s*=\s*(["\'])\s*\S/i', $frame ) ) {
					++$bad_frames;
				}
			}
			if ( $bad_frames > 0 ) {
				$issues[] = array(
					'code'     => 'iframe_no_title',
					'severity' => 'medium',
					'title'    => 'Iframes without a title',
					'detail'   => (string) $bad_frames . ' iframes have no title attribute.',
					'fix'      => 'Give each iframe a short title.',
					'sample'   => '<iframe>',
				);
			}
		}

		return $issues;
	}
}
