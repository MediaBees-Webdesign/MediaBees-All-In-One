<?php
/**
 * Verfügbare Core-, Plugin- und Theme-Updates.
 *
 * @package MediaBees\AIO
 */

namespace MediaBees\AIO\Modules\Connector;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Updates.
 */
final class Updates {

	/**
	 * Daten sammeln (frischt die Update-Informationen von WordPress vorher auf).
	 *
	 * @return array<string, mixed>
	 */
	public static function collect(): array {
		if ( ! function_exists( 'wp_update_plugins' ) ) {
			require_once ABSPATH . 'wp-includes/update.php';
		}
		if ( function_exists( 'wp_update_plugins' ) ) {
			wp_update_plugins();
		}
		if ( function_exists( 'wp_update_themes' ) ) {
			wp_update_themes();
		}

		return array(
			'core'       => self::core_update(),
			'plugins'    => self::plugin_updates(),
			'themes'     => self::theme_updates(),
			'checked_at' => current_time( 'c' ),
		);
	}

	/**
	 * WordPress-Update.
	 *
	 * @return array<string, string>|null
	 */
	private static function core_update(): ?array {
		$update = get_site_transient( 'update_core' );
		if ( ! is_object( $update ) || empty( $update->updates ) || ! is_array( $update->updates ) ) {
			return null;
		}
		foreach ( $update->updates as $u ) {
			if ( is_object( $u ) && 'upgrade' === ( $u->response ?? '' ) ) {
				return array(
					'current' => (string) get_bloginfo( 'version' ),
					'new'     => (string) $u->version,
				);
			}
		}
		return null;
	}

	/**
	 * Plugin-Updates.
	 *
	 * @return array<int, array<string, string>>
	 */
	private static function plugin_updates(): array {
		$update = get_site_transient( 'update_plugins' );
		$result = array();
		if ( ! is_object( $update ) || empty( $update->response ) || ! is_array( $update->response ) ) {
			return $result;
		}
		// Name und installierte Version stehen nicht in der Update-Liste, nur im Kopf der Plugin-Datei.
		if ( ! function_exists( 'get_plugins' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}
		$installed = get_plugins();
		foreach ( $update->response as $slug => $data ) {
			$header   = $installed[ $slug ] ?? array();
			$result[] = array(
				'slug'    => (string) $slug,
				'current' => (string) ( $header['Version'] ?? '?' ),
				'new'     => (string) ( $data->new_version ?? '' ),
				'name'    => (string) ( isset( $header['Name'] ) && '' !== $header['Name'] ? $header['Name'] : ( $data->slug ?? $slug ) ),
			);
		}
		return $result;
	}

	/**
	 * Theme-Updates.
	 *
	 * @return array<int, array<string, string>>
	 */
	private static function theme_updates(): array {
		$update = get_site_transient( 'update_themes' );
		$result = array();
		if ( ! is_object( $update ) || empty( $update->response ) || ! is_array( $update->response ) ) {
			return $result;
		}
		foreach ( $update->response as $stylesheet => $data ) {
			$theme    = wp_get_theme( (string) $stylesheet );
			$result[] = array(
				'stylesheet' => (string) $stylesheet,
				'name'       => (string) $theme->get( 'Name' ),
				'current'    => (string) $theme->get( 'Version' ),
				'new'        => (string) ( is_array( $data ) ? ( $data['new_version'] ?? '' ) : '' ),
			);
		}
		return $result;
	}
}
