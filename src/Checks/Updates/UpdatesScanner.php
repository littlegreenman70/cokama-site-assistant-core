<?php
/**
 * Updates report checks: core, plugins, themes, closed and abandoned plugins.
 *
 * @package Cokama\SiteAssistant\Core\Checks\Updates
 */

namespace Cokama\SiteAssistant\Core\Checks\Updates;

use Cokama\SiteAssistant\Core\Config;
use Cokama\SiteAssistant\Core\Finding;

/**
 * Read-only update report built from WordPress update transients and the
 * wordpress.org plugins API (cached for 24 hours). No third-party
 * vulnerability database in v1.
 */
final class UpdatesScanner {

	/**
	 * Cache lifetime for API responses (24 hours).
	 */
	const CACHE_TTL = 86400;

	/**
	 * Cache lifetime after a failed API response.
	 */
	const FAILURE_TTL = 300;

	/**
	 * Abandoned after this many seconds without an update (2 years).
	 */
	const ABANDONED_AFTER = 63072000;

	/**
	 * Max age of update data before refreshing it (12 hours).
	 */
	const REFRESH_AFTER = 43200;

	/**
	 * Config.
	 *
	 * @var Config
	 */
	private $config;

	/**
	 * Test overrides.
	 *
	 * @var array<string,mixed>
	 */
	private $overrides;

	/**
	 * @param Config              $config    Config.
	 * @param array<string,mixed> $overrides Optional providers for tests.
	 */
	public function __construct( Config $config, array $overrides = array() ) {
		$this->config    = $config;
		$this->overrides = $overrides;
	}

	/**
	 * Run the whole report (fast: transients plus small cached API payloads).
	 *
	 * @return array<int,Finding>
	 */
	public function run() {
		$findings = array();
		$findings = array_merge( $findings, $this->core_findings() );
		$findings = array_merge( $findings, $this->plugin_findings() );
		$findings = array_merge( $findings, $this->theme_findings() );
		return $findings;
	}

	/**
	 * Core update availability.
	 *
	 * @return array<int,Finding>
	 */
	public function core_findings() {
		$i18n = $this->config->i18n();
		$data = $this->core_update_data();
		if ( ! is_object( $data ) || empty( $data->updates ) || ! is_array( $data->updates ) ) {
			return array();
		}
		$installed = $this->installed_core_version();
		$findings  = array();
		foreach ( $data->updates as $update ) {
			$update = (array) $update;
			if ( empty( $update['current'] ) ) {
				continue;
			}
			$version = isset( $update['version'] ) ? (string) $update['version'] : (string) $update['current'];
			if ( '' === $version || ( '' !== $installed && version_compare( $version, $installed, '<=' ) ) ) {
				continue;
			}
			$severity = 'medium';
			$title    = $i18n->text( 'WordPress core update available' );
			$is_sec   = ! empty( $update['security'] ) || ( isset( $update['response'] ) && 'autoupdate' === $update['response'] && $this->major_jump( $installed, $version ) );
			if ( $is_sec ) {
				$severity = 'high';
				$title    = $i18n->text( 'WordPress core security update available' );
			} elseif ( $this->major_jump( $installed, $version ) ) {
				$severity = 'high';
				$title    = $i18n->text( 'WordPress core major version update available' );
			}
			$findings[] = new Finding(
				array(
					'id'        => 'updates_core_' . $version,
					'prompt'    => 'updates',
					'severity'  => $severity,
					'title'     => $title,
					/* translators: 1: installed version, 2: available version */
					'detail'    => sprintf( $i18n->text( 'WordPress %1$s is installed and %2$s is available.' ), '' !== $installed ? $installed : '?', $version ),
					'evidence'  => 'core: ' . ( '' !== $installed ? $installed : '?' ) . ' -> ' . $version,
					'fix_steps' => $i18n->text( 'Take a backup, then update WordPress under Dashboard > Updates. This report only reports updates; it does not run them.' ),
				)
			);
		}
		return $findings;
	}

	/**
	 * Plugin updates, closed, abandoned and non-wordpress.org notices.
	 *
	 * @return array<int,Finding>
	 */
	public function plugin_findings() {
		$i18n    = $this->config->i18n();
		$plugins = $this->installed_plugins();
		$updates = $this->update_data( 'update_plugins' );
		$map     = is_object( $updates ) && isset( $updates->response ) && is_array( $updates->response ) ? $updates->response : array();
		$finding = array();
		$now     = isset( $this->overrides['now'] ) ? (int) $this->overrides['now'] : time();

		foreach ( $plugins as $file => $data ) {
			$file    = (string) $file;
			$slug    = $this->plugin_slug( $file );
			$name    = isset( $data['Name'] ) ? (string) $data['Name'] : $slug;
			$version = isset( $data['Version'] ) ? (string) $data['Version'] : '';
			$uri     = isset( $data['PluginURI'] ) ? (string) $data['PluginURI'] : '';
			$info    = $this->plugin_info( $slug );

			if ( isset( $map[ $file ] ) ) {
				$u        = (array) $map[ $file ];
				$new      = isset( $u['new_version'] ) ? (string) $u['new_version'] : '';
				$severity = 'medium';
				$title    = $i18n->text( 'Plugin update available' );
				if ( '' !== $new && $this->major_jump( $version, $new ) ) {
					$severity = 'high';
					$title    = $i18n->text( 'Plugin major version update available' );
				}
				if ( ( isset( $u['package'] ) && '' === (string) $u['package'] ) || ! empty( $u['no_autoupdate'] ) ) {
					$severity = 'high';
				}
				$finding[] = new Finding(
					array(
						'id'        => 'updates_plugin_' . md5( $file ),
						'prompt'    => 'updates',
						'severity'  => $severity,
						'title'     => $title,
						/* translators: 1: plugin name, 2: installed version, 3: available version */
						'detail'    => sprintf( $i18n->text( '%1$s %2$s is installed and %3$s is available.' ), $name, $version, '' !== $new ? $new : '?' ),
						'evidence'  => $slug . ': ' . $version . ' -> ' . ( '' !== $new ? $new : '?' ),
						'fix_steps' => $i18n->text( 'Take a backup, then update the plugin under Dashboard > Updates or Plugins. This report only reports updates; it does not run them.' ),
					)
				);
			}

			if ( is_array( $info ) ) {
				if ( ! empty( $info['closed'] ) ) {
					$finding[] = new Finding(
						array(
							'id'        => 'updates_plugin_closed_' . md5( $file ),
							'prompt'    => 'updates',
							'severity'  => 'high',
							'title'     => $i18n->text( 'Plugin closed on wordpress.org' ),
							/* translators: %s: plugin name */
							'detail'    => sprintf( $i18n->text( '%s was closed on wordpress.org. Closed plugins are no longer updated from the directory and may have unfixed security problems.' ), $name ),
							'evidence'  => $slug . ' (closed on wordpress.org)',
							'fix_steps' => $i18n->text( 'Find out why this plugin was closed on wordpress.org and look for a replacement from another author.' ),
						)
					);
				} elseif ( ! empty( $info['last_updated'] ) ) {
					$updated = strtotime( (string) $info['last_updated'] . ' UTC' );
					if ( false !== $updated && $updated > 0 && ( $now - $updated ) > self::ABANDONED_AFTER ) {
						$years     = (int) floor( ( $now - $updated ) / 31536000 );
						$finding[] = new Finding(
							array(
								'id'        => 'updates_plugin_abandoned_' . md5( $file ),
								'prompt'    => 'updates',
								'severity'  => 'medium',
								'title'     => $i18n->text( 'Plugin looks abandoned' ),
								/* translators: 1: plugin name, 2: number of years */
								'detail'    => sprintf( $i18n->text( '%1$s has not been updated on wordpress.org for %2$d years.' ), $name, $years ),
								'evidence'  => $slug . ' (last updated ' . (string) $info['last_updated'] . ')',
								'fix_steps' => $i18n->text( 'Plan to replace this plugin with one that is still maintained, before it stops working with a future WordPress or PHP version.' ),
							)
						);
					}
				}
			}

			if ( empty( $info['confirmed_wporg'] ) ) {
				$finding[] = new Finding(
					array(
						'id'        => 'updates_plugin_thirdparty_' . md5( $file ),
						'prompt'    => 'updates',
						'severity'  => 'info',
						'title'     => $i18n->text( 'Plugin not from wordpress.org' ),
						/* translators: %s: plugin name */
						'detail'    => sprintf( $i18n->text( '%s is not hosted on wordpress.org. Updates come from the author; check them yourself.' ), $name ),
						'evidence'  => $slug . ' (not on wordpress.org)',
						'fix_steps' => $i18n->text( 'Check the author\'s website or your purchase email for updates.' ),
					)
				);
			}
		}
		return $finding;
	}

	/**
	 * Theme updates.
	 *
	 * @return array<int,Finding>
	 */
	public function theme_findings() {
		$i18n    = $this->config->i18n();
		$updates = $this->update_data( 'update_themes' );
		$map     = is_object( $updates ) && isset( $updates->response ) && is_array( $updates->response ) ? $updates->response : array();
		$themes  = wp_get_themes();
		$finding = array();
		foreach ( $map as $slug => $u ) {
			$slug      = (string) $slug;
			$u         = (array) $u;
			$name      = isset( $themes[ $slug ] ) && is_object( $themes[ $slug ] ) ? (string) $themes[ $slug ]->get( 'Name' ) : $slug;
			$old       = isset( $u['new_version'] ) ? (string) $u['new_version'] : '';
			$cur       = isset( $themes[ $slug ] ) && is_object( $themes[ $slug ] ) ? (string) $themes[ $slug ]->get( 'Version' ) : '';
			$major     = '' !== $cur && '' !== $old && $this->major_jump( $cur, $old );
			$finding[] = new Finding(
				array(
					'id'        => 'updates_theme_' . md5( $slug ),
					'prompt'    => 'updates',
					'severity'  => $major ? 'high' : 'medium',
					'title'     => $major ? $i18n->text( 'Theme major version update available' ) : $i18n->text( 'Theme update available' ),
					/* translators: 1: theme name, 2: installed version, 3: available version */
					'detail'    => sprintf( $i18n->text( '%1$s %2$s is installed and %3$s is available.' ), $name, $cur, $old ),
					'evidence'  => $slug . ': ' . $cur . ' -> ' . $old,
					'fix_steps' => $i18n->text( 'Take a backup, then update the theme under Dashboard > Updates or Appearance > Themes. This report only reports updates; it does not run them.' ),
				)
			);
		}
		return $finding;
	}

	/**
	 * Whether moving between versions crosses a major version.
	 *
	 * @param string $from Installed.
	 * @param string $to   Available.
	 * @return bool
	 */
	public function major_jump( $from, $to ) {
		$from = (string) $from;
		$to   = (string) $to;
		if ( '' === $from || '' === $to ) {
			return false;
		}
		$fa = explode( '.', $from );
		$ta = explode( '.', $to );
		return (int) $fa[0] < (int) $ta[0];
	}

	/**
	 * Installed WordPress version.
	 *
	 * @return string
	 */
	private function installed_core_version() {
		if ( isset( $this->overrides['core_version'] ) ) {
			return (string) $this->overrides['core_version'];
		}
		$version = function_exists( 'get_bloginfo' ) ? (string) get_bloginfo( 'version' ) : '';
		if ( '' === $version && isset( $GLOBALS['wp_version'] ) ) {
			$version = (string) $GLOBALS['wp_version'];
		}
		return $version;
	}

	/**
	 * Core update transient, refreshed only when older than 12 hours.
	 *
	 * @return mixed
	 */
	private function core_update_data() {
		if ( isset( $this->overrides['core_updates'] ) ) {
			return $this->overrides['core_updates'];
		}
		$data = get_site_transient( 'update_core' );
		if ( is_object( $data ) && ! empty( $data->last_checked ) && ( time() - (int) $data->last_checked ) < self::REFRESH_AFTER ) {
			return $data;
		}
		if ( function_exists( 'wp_version_check' ) ) {
			wp_version_check();
			$data = get_site_transient( 'update_core' );
		}
		return $data;
	}

	/**
	 * Plugin or theme update transient, refreshed only when older than 12 hours.
	 *
	 * @param string $name update_plugins|update_themes.
	 * @return mixed
	 */
	private function update_data( $name ) {
		$override = 'update_plugins' === $name ? 'plugin_updates' : 'theme_updates';
		if ( isset( $this->overrides[ $override ] ) ) {
			return $this->overrides[ $override ];
		}
		$data = get_site_transient( $name );
		if ( is_object( $data ) && ! empty( $data->last_checked ) && ( time() - (int) $data->last_checked ) < self::REFRESH_AFTER ) {
			return $data;
		}
		if ( 'update_plugins' === $name && function_exists( 'wp_update_plugins' ) ) {
			wp_update_plugins();
			$data = get_site_transient( $name );
		} elseif ( 'update_themes' === $name && function_exists( 'wp_update_themes' ) ) {
			wp_update_themes();
			$data = get_site_transient( $name );
		}
		return $data;
	}

	/**
	 * Installed plugins.
	 *
	 * @return array<string,array<string,mixed>>
	 */
	private function installed_plugins() {
		if ( isset( $this->overrides['plugins'] ) && is_callable( $this->overrides['plugins'] ) ) {
			$raw = call_user_func( $this->overrides['plugins'] );
			return is_array( $raw ) ? $raw : array();
		}
		if ( ! function_exists( 'get_plugins' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}
		$raw = function_exists( 'get_plugins' ) ? get_plugins() : array();
		return is_array( $raw ) ? $raw : array();
	}

	/**
	 * Plugin slug from plugin file.
	 *
	 * @param string $file Folder/file.php or file.php.
	 * @return string
	 */
	private function plugin_slug( $file ) {
		$file = str_replace( '\\', '/', (string) $file );
		$dir  = dirname( $file );
		return '.' === $dir ? basename( $file, '.php' ) : $dir;
	}

	/**
	 * wordpress.org plugin info (cached 24 hours). Falls back to local plugin
	 * data when the API is unreachable.
	 *
	 * @param string $slug Slug.
	 * @return array<string,mixed>
	 */
	public function plugin_info( $slug ) {
		$key    = $this->config->option_name( 'plugin_info_' . md5( (string) $slug ) );
		$cached = get_transient( $key );
		if ( is_array( $cached ) ) {
			$cached['confirmed_wporg'] = ! empty( $cached['confirmed_wporg'] );
			return $cached;
		}
		if ( isset( $this->overrides['plugin_info'] ) && is_callable( $this->overrides['plugin_info'] ) ) {
			$result = call_user_func( $this->overrides['plugin_info'], $slug );
			if ( is_array( $result ) ) {
				$result['confirmed_wporg'] = ! empty( $result['confirmed_wporg'] );
				return $result;
			}
			return array( 'confirmed_wporg' => false );
		}
		$url      = add_query_arg(
			array(
				'action'  => 'plugin_information',
				'request' => rawurlencode(
					http_build_query(
						array(
							'slug'   => (string) $slug,
							'fields' => array( 'last_updated' => true ),
						)
					)
				),
			),
			'https://api.wordpress.org/plugins/info/1.2/'
		);
		$response = wp_safe_remote_get(
			$url,
			array(
				'timeout'    => 15,
				'user-agent' => 'WordPress/' . $this->installed_core_version() . '; Cokama Site Assistant/' . $this->config->version(),
			)
		);
		if ( is_wp_error( $response ) || 200 !== (int) wp_remote_retrieve_response_code( $response ) ) {
			set_transient( $key, array( 'confirmed_wporg' => false ), self::FAILURE_TTL );
			return array( 'confirmed_wporg' => false );
		}
		$decoded = json_decode( (string) wp_remote_retrieve_body( $response ), true );
		if ( ! is_array( $decoded ) ) {
			set_transient( $key, array( 'confirmed_wporg' => false ), self::FAILURE_TTL );
			return array( 'confirmed_wporg' => false );
		}
		if ( isset( $decoded['error'] ) && ! empty( $decoded['error'] ) && ! isset( $decoded['slug'] ) ) {
			if ( false !== stripos( (string) $decoded['error'], 'closed' ) ) {
				$info = array(
					'confirmed_wporg' => true,
					'closed'          => true,
					'last_updated'    => '',
				);
				set_transient( $key, $info, self::CACHE_TTL );
				return $info;
			}
			set_transient( $key, array( 'confirmed_wporg' => false ), self::FAILURE_TTL );
			return array( 'confirmed_wporg' => false );
		}
		$info = array(
			'confirmed_wporg' => true,
			'closed'          => ! empty( $decoded['closed'] ) || ( isset( $decoded['error'] ) && ! empty( $decoded['error'] ) && false !== stripos( (string) $decoded['error'], 'closed' ) ),
			'last_updated'    => isset( $decoded['last_updated'] ) ? (string) $decoded['last_updated'] : '',
		);
		set_transient( $key, $info, self::CACHE_TTL );
		return $info;
	}
}
