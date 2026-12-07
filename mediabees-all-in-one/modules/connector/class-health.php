<?php
/**
 * Zustand der Website: Versionen, Theme, Plugins (mit Update-Verlauf).
 *
 * @package MediaBees\AIO
 */

namespace MediaBees\AIO\Modules\Connector;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Health-Daten.
 */
final class Health {

	/**
	 * Gespeicherte Plugin-Versionen (gleiche Option wie im Einzel-Plugin).
	 */
	public const VERSION_STORE_KEY = 'mbc_plugin_versions';

	/**
	 * Verlauf der Plugin-Updates.
	 */
	public const UPDATE_LOG_KEY = 'mbc_plugin_update_log';

	/**
	 * Höchstzahl der Verlaufseinträge.
	 */
	public const MAX_UPDATE_LOG = 100;

	/**
	 * Daten sammeln.
	 *
	 * @return array<string, mixed>
	 */
	public static function collect(): array {
		global $wpdb;

		$users = count_users();

		return array(
			'site_url'          => get_site_url(),
			'site_title'        => get_bloginfo( 'name' ),
			'wp_version'        => get_bloginfo( 'version' ),
			'php_version'       => PHP_VERSION,
			'mysql_version'     => $wpdb->db_version(),
			'active_theme'      => self::active_theme(),
			'multisite'         => is_multisite(),
			'https'             => is_ssl(),
			'debug_mode'        => defined( 'WP_DEBUG' ) && WP_DEBUG,
			'memory_limit'      => defined( 'WP_MEMORY_LIMIT' ) ? WP_MEMORY_LIMIT : '',
			'max_upload_size'   => size_format( wp_max_upload_size() ),
			'active_plugins'    => self::active_plugins_with_tracking(),
			'user_count'        => (int) ( $users['total_users'] ?? 0 ),
			'search_visibility' => ! (bool) get_option( 'blog_public' ),
			'aio_modules'       => \MediaBees\AIO\Module_Guard::report(),
			'collected_at'      => current_time( 'c' ),
		);
	}

	/**
	 * Aktive Plugins; vergleicht die Versionen mit dem gespeicherten Stand und
	 * schreibt Änderungen in den Update-Verlauf.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private static function active_plugins_with_tracking(): array {
		if ( ! function_exists( 'get_plugins' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}

		$active      = (array) get_option( 'active_plugins', array() );
		$all_plugins = get_plugins();
		$update_data = get_site_transient( 'update_plugins' );
		$stored      = get_option( self::VERSION_STORE_KEY, array() );
		$stored      = is_array( $stored ) ? $stored : array();
		$log         = self::get_update_log();
		$changed     = false;
		$logged      = false;
		$new_stored  = array();
		$result      = array();

		foreach ( $active as $slug ) {
			if ( ! is_string( $slug ) || ! isset( $all_plugins[ $slug ] ) ) {
				continue;
			}
			$p            = $all_plugins[ $slug ];
			$version      = (string) $p['Version'];
			$plugin_file  = WP_PLUGIN_DIR . '/' . $slug;
			$last_updated = file_exists( $plugin_file ) ? (int) filemtime( $plugin_file ) : 0;

			$update_available = is_object( $update_data ) && isset( $update_data->response[ $slug ] );
			$new_version      = $update_available ? ( $update_data->response[ $slug ]->new_version ?? null ) : null;

			$prev_version = isset( $stored[ $slug ] ) ? (string) $stored[ $slug ] : null;
			$was_updated  = false;

			if ( null !== $prev_version && $prev_version !== $version ) {
				$was_updated = true;
				$changed     = true;
				$logged      = true;
				array_unshift(
					$log,
					array(
						'slug'        => $slug,
						'name'        => $p['Name'],
						'old_version' => $prev_version,
						'new_version' => $version,
						'date'        => current_time( 'd.m.Y H:i' ),
						'timestamp'   => time(),
					)
				);
			} elseif ( null === $prev_version ) {
				// Zum ersten Mal gesehen (neu installiert).
				$changed = true;
			}

			$new_stored[ $slug ] = $version;

			$result[] = array(
				'slug'             => $slug,
				'name'             => $p['Name'],
				'version'          => $version,
				'author'           => wp_strip_all_tags( (string) $p['Author'] ),
				'last_updated'     => $last_updated ? gmdate( 'd.m.Y', $last_updated ) : null,
				'last_updated_ts'  => $last_updated ? $last_updated : null,
				'update_available' => $update_available,
				'new_version'      => $new_version,
				'was_just_updated' => $was_updated,
				'prev_version'     => $prev_version,
			);
		}

		if ( $changed ) {
			update_option( self::VERSION_STORE_KEY, $new_stored, false );
		}
		if ( $logged ) {
			update_option( self::UPDATE_LOG_KEY, array_slice( $log, 0, self::MAX_UPDATE_LOG ), false );
		}

		// Updates zuerst, dann alphabetisch.
		usort(
			$result,
			static function ( array $a, array $b ): int {
				return ( $b['update_available'] <=> $a['update_available'] ) ?: strcmp( (string) $a['name'], (string) $b['name'] );
			}
		);

		return $result;
	}

	/**
	 * Gespeicherter Update-Verlauf.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	public static function get_update_log(): array {
		$log = get_option( self::UPDATE_LOG_KEY, array() );
		return is_array( $log ) ? array_values( array_filter( $log, 'is_array' ) ) : array();
	}

	/**
	 * Update-Verlauf und gespeicherte Versionen zurücksetzen.
	 */
	public static function clear_update_log(): void {
		delete_option( self::UPDATE_LOG_KEY );
		delete_option( self::VERSION_STORE_KEY );
	}

	/**
	 * Aktives Theme.
	 *
	 * @return array<string, string>
	 */
	private static function active_theme(): array {
		$theme = wp_get_theme();
		return array(
			'name'       => (string) $theme->get( 'Name' ),
			'version'    => (string) $theme->get( 'Version' ),
			'author'     => wp_strip_all_tags( (string) $theme->get( 'Author' ) ),
			'stylesheet' => (string) $theme->get_stylesheet(),
		);
	}
}
