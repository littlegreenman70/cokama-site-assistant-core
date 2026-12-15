<?php
/**
 * Find sensitive files on disk and prove whether the public can download them.
 *
 * Ported from cokama-security-audit support/FileExposure.php at commit 0622577.
 *
 * @package Cokama\SiteAssistant\Core\Checks\Security\Support
 */

namespace Cokama\SiteAssistant\Core\Checks\Security\Support;

/**
 * Two steps, so the check never guesses: list candidate files, then request
 * each one anonymously and only call it exposed when the response matches.
 */
final class FileExposure {

	const CATEGORY_SECRETS = 'secrets';
	const CATEGORY_BACKUPS = 'backups';
	const CATEGORY_VCS     = 'vcs';
	const CATEGORY_LOGS    = 'logs';
	const MAX_PROBES       = 15;
	const TIME_BUDGET      = 15;

	/**
	 * Backup plugin folders, only reported when actually downloadable.
	 *
	 * @var array<int,string>
	 */
	const BACKUP_PLUGIN_DIRS = array(
		'updraft',
		'ai1wm-backups',
		'backups-dup-lite',
		'backups-dup-pro',
		'backup-db',
		'backups',
		'backup',
		'wpvividbackups',
		'backwpup',
	);

	/**
	 * Run the audit for one category.
	 *
	 * @param string $category Category.
	 * @return array{exposed:array<int,array<string,mixed>>,blocked:array<int,array<string,mixed>>,unconfirmed:array<int,array<string,mixed>>,probe_error:string}
	 */
	public static function audit( $category ) {
		$out = array(
			'exposed'     => array(),
			'blocked'     => array(),
			'unconfirmed' => array(),
			'probe_error' => '',
		);

		$started = microtime( true );
		$probed  = 0;
		foreach ( self::candidates( $category ) as $candidate ) {
			$out_of_budget = $probed >= self::MAX_PROBES || ( microtime( true ) - $started ) > self::TIME_BUDGET;
			if ( $out_of_budget ) {
				$out['unconfirmed'][] = $candidate;
				continue;
			}
			++$probed;
			$response = Probe::fetch(
				(string) $candidate['probe_url'],
				'GET',
				array( 'headers' => array( 'Range' => 'bytes=0-' . ( Probe::BODY_LIMIT - 1 ) ) )
			);
			if ( empty( $response['reachable'] ) ) {
				$out['probe_error']   = (string) $response['error'];
				$out['unconfirmed'][] = $candidate;
				continue;
			}
			if ( Probe::is_ok( $response ) && self::matches_signature( (string) $candidate['signature'], $response['body'] ) ) {
				$out['exposed'][] = $candidate;
				continue;
			}
			if ( empty( $candidate['quiet_if_blocked'] ) ) {
				$out['blocked'][] = $candidate;
			}
		}
		return $out;
	}

	/**
	 * Files and folders on disk that belong to a category.
	 *
	 * @param string $category Category.
	 * @return array<int,array<string,mixed>>
	 */
	public static function candidates( $category ) {
		$found = array();
		$seen  = array();
		foreach ( self::scan_dirs() as $dir ) {
			$entries = @scandir( $dir['path'] ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- unreadable folders are skipped.
			if ( ! is_array( $entries ) ) {
				continue;
			}
			foreach ( $entries as $name ) {
				if ( '.' === $name || '..' === $name ) {
					continue;
				}
				$full   = rtrim( (string) $dir['path'], '/' ) . '/' . $name;
				$is_dir = is_dir( $full );
				$rule   = self::classify_name( $name, $is_dir );
				if ( null === $rule || $rule['category'] !== $category ) {
					continue;
				}
				$real = realpath( $full );
				$key  = false !== $real ? $real : $full;
				if ( isset( $seen[ $key ] ) ) {
					continue;
				}
				$seen[ $key ] = true;

				$size    = $is_dir ? 0 : (int) @filesize( $full ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- unreadable files are reported with size 0.
				$url     = rtrim( (string) $dir['url'], '/' ) . '/' . rawurlencode( $name );
				$found[] = array(
					'path'             => wp_normalize_path( $full ),
					'relative'         => self::relative( $full ) . ( $is_dir ? '/' : '' ),
					'url'              => $url,
					'probe_url'        => $url . $rule['probe_suffix'],
					'signature'        => $rule['signature'],
					'is_dir'           => $is_dir,
					'bytes'            => $size,
					'quiet_if_blocked' => ! empty( $dir['quiet'] ),
				);
			}
		}
		usort(
			$found,
			static function ( $a, $b ) {
				return (int) $b['bytes'] <=> (int) $a['bytes'];
			}
		);
		return $found;
	}

	/**
	 * Decide what a file or folder name means. Pure function.
	 *
	 * @param string $name   Base name.
	 * @param bool   $is_dir Whether it is a directory.
	 * @return array{category:string,signature:string,probe_suffix:string}|null
	 */
	public static function classify_name( $name, $is_dir ) {
		$lower = strtolower( (string) $name );
		if ( $is_dir ) {
			$vcs = array(
				'.git' => array( 'git_head', '/HEAD' ),
				'.svn' => array( 'svn_db', '/wc.db' ),
				'.hg'  => array( 'any', '/requires' ),
			);
			if ( isset( $vcs[ $lower ] ) ) {
				return self::rule( self::CATEGORY_VCS, $vcs[ $lower ][0], $vcs[ $lower ][1] );
			}
			return null;
		}
		if ( '.env' === $lower || 0 === strpos( $lower, '.env.' ) ) {
			if ( preg_match( '/\.(example|sample|dist|template)$/', $lower ) ) {
				return null;
			}
			return self::rule( self::CATEGORY_SECRETS, 'env' );
		}
		if ( '.htpasswd' === $lower ) {
			return self::rule( self::CATEGORY_SECRETS, 'htpasswd' );
		}
		if ( preg_match( '/^\.?wp-config/', $lower ) && ! preg_match( '/\.php$/', $lower ) ) {
			return self::rule( self::CATEGORY_SECRETS, 'wpconfig' );
		}
		if ( in_array( $lower, array( 'phpinfo.php', 'info.php', 'php-info.php', 'php_info.php', 'pi.php', 'phpinfo.php5', 'test-phpinfo.php' ), true ) ) {
			return self::rule( self::CATEGORY_SECRETS, 'phpinfo' );
		}
		if ( in_array( $lower, array( 'error_log', 'php_errorlog' ), true ) || preg_match( '/\.log$/', $lower ) ) {
			return self::rule( self::CATEGORY_LOGS, 'log' );
		}
		$archives = array(
			'/\.sql$/'                            => 'sql',
			'/\.dump$/'                           => 'sql',
			'/\.(gz|tgz)$/'                       => 'gzip',
			'/\.zip$/'                            => 'zip',
			'/\.tar$/'                            => 'tar',
			'/\.bz2$/'                            => 'bzip2',
			'/\.7z$/'                             => '7z',
			'/\.rar$/'                            => 'rar',
			'/\.wpress$/'                         => 'any',
			'/\.(bak|backup|old|orig|save|swp)$/' => 'any',
			'/~$/'                                => 'any',
		);
		foreach ( $archives as $pattern => $signature ) {
			if ( preg_match( $pattern, $lower ) ) {
				return self::rule( self::CATEGORY_BACKUPS, $signature );
			}
		}
		return null;
	}

	/**
	 * Whether a downloaded body really is the expected kind of file. Pure.
	 *
	 * @param string $signature Signature key.
	 * @param string $body      First bytes.
	 * @return bool
	 */
	public static function matches_signature( $signature, $body ) {
		$body = (string) $body;
		if ( '' === trim( $body ) ) {
			return false;
		}
		$html = Probe::looks_like_html( $body );
		switch ( $signature ) {
			case 'env':
				return ! $html && 1 === preg_match( '/^\s*(export\s+)?[A-Za-z_][A-Za-z0-9_]*\s*=/m', $body );
			case 'htpasswd':
				return ! $html && 1 === preg_match( '/^[^:\s<>]+:\S{4,}/m', $body );
			case 'wpconfig':
				return false !== strpos( $body, 'DB_NAME' ) || false !== strpos( $body, 'DB_PASSWORD' ) || false !== strpos( $body, '$table_prefix' );
			case 'phpinfo':
				return false !== stripos( $body, 'phpinfo()' ) || ( false !== strpos( $body, 'PHP Version' ) && false !== strpos( $body, 'System' ) );
			case 'git_head':
				return 1 === preg_match( '/^(ref:\s*refs\/|[0-9a-f]{40})/', trim( $body ) );
			case 'svn_db':
				return 0 === strpos( $body, 'SQLite format 3' );
			case 'sql':
				return ! $html && 1 === preg_match( '/(CREATE TABLE|INSERT INTO|DROP TABLE|-- MySQL dump|-- MariaDB dump|-- phpMyAdmin SQL Dump)/i', $body );
			case 'gzip':
				return 0 === strpos( $body, "\x1f\x8b" );
			case 'zip':
				return 0 === strpos( $body, "PK\x03\x04" ) || 0 === strpos( $body, "PK\x05\x06" );
			case 'tar':
				return 'ustar' === substr( $body, 257, 5 );
			case 'bzip2':
				return 0 === strpos( $body, 'BZh' );
			case '7z':
				return 0 === strpos( $body, "7z\xBC\xAF\x27\x1C" );
			case 'rar':
				return 0 === strpos( $body, 'Rar!' );
			case 'log':
			case 'any':
			default:
				return ! $html;
		}
	}

	/**
	 * Folders scanned (one level only) with public URL each maps to.
	 *
	 * @return array<int,array{path:string,url:string,quiet:bool}>
	 */
	public static function scan_dirs() {
		$dirs = array();
		$home = self::home_path();
		if ( '' !== $home ) {
			$dirs[] = array(
				'path'  => $home,
				'url'   => home_url( '/' ),
				'quiet' => false,
			);
		}
		$dirs[]  = array(
			'path'  => wp_normalize_path( ABSPATH ),
			'url'   => site_url( '/' ),
			'quiet' => false,
		);
		$dirs[]  = array(
			'path'  => wp_normalize_path( WP_CONTENT_DIR ),
			'url'   => content_url( '/' ),
			'quiet' => false,
		);
		$uploads = wp_get_upload_dir();
		if ( empty( $uploads['error'] ) && ! empty( $uploads['basedir'] ) ) {
			$dirs[] = array(
				'path'  => wp_normalize_path( (string) $uploads['basedir'] ),
				'url'   => (string) $uploads['baseurl'],
				'quiet' => false,
			);
		}
		foreach ( self::BACKUP_PLUGIN_DIRS as $sub ) {
			$path = wp_normalize_path( WP_CONTENT_DIR ) . '/' . $sub;
			if ( is_dir( $path ) ) {
				$dirs[] = array(
					'path'  => $path,
					'url'   => content_url( '/' . $sub ),
					'quiet' => true,
				);
			}
		}
		$unique = array();
		foreach ( $dirs as $dir ) {
			$real = realpath( $dir['path'] );
			$key  = false !== $real ? $real : $dir['path'];
			if ( ! isset( $unique[ $key ] ) ) {
				$unique[ $key ] = $dir;
			}
		}
		return array_values( $unique );
	}

	/**
	 * Path relative to site root.
	 *
	 * @param string $full Absolute path.
	 * @return string
	 */
	public static function relative( $full ) {
		$full = wp_normalize_path( (string) $full );
		$base = self::home_path();
		if ( '' === $base ) {
			$base = wp_normalize_path( ABSPATH );
		}
		$base = rtrim( $base, '/' ) . '/';
		if ( 0 === strpos( $full, $base ) ) {
			return substr( $full, strlen( $base ) );
		}
		return $full;
	}

	/**
	 * @return string
	 */
	private static function home_path() {
		if ( ! function_exists( 'get_home_path' ) ) {
			require_once ABSPATH . 'wp-admin/includes/file.php';
		}
		$path = (string) get_home_path();
		if ( '' === $path || ! is_dir( $path ) ) {
			return '';
		}
		return wp_normalize_path( $path );
	}

	/**
	 * @param string $category     Category.
	 * @param string $signature    Signature.
	 * @param string $probe_suffix Suffix.
	 * @return array{category:string,signature:string,probe_suffix:string}
	 */
	private static function rule( $category, $signature, $probe_suffix = '' ) {
		return array(
			'category'     => $category,
			'signature'    => $signature,
			'probe_suffix' => $probe_suffix,
		);
	}
}
