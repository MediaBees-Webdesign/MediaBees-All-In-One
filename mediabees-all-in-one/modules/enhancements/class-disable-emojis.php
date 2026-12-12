<?php
/**
 * WordPress-Emojis deaktivieren: kein Emoji-Skript, keine Emoji-CSS, keine Anfrage an s.w.org.
 * Emojis werden weiterhin angezeigt – vom Browser bzw. Betriebssystem.
 *
 * @package MediaBees\AIO
 */

namespace MediaBees\AIO\Modules\Enhancements;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Emojis aus.
 */
final class Disable_Emojis {

	/**
	 * Hooks registrieren.
	 */
	public function register(): void {
		// WordPress hat die Emoji-Ausgabe über die Versionen an verschiedene Hooks gehängt
		// (z. B. Kopf- oder Fußbereich, Frontend und Admin). Deshalb werden alle Emoji-Funktionen
		// von WordPress entfernt – egal an welchem Hook und mit welcher Priorität.
		$this->remove_core_callbacks();
		add_action( 'init', array( $this, 'remove_core_callbacks' ), 0 );
		add_action( 'admin_init', array( $this, 'remove_core_callbacks' ), 0 );
		add_action( 'wp', array( $this, 'remove_core_callbacks' ), 0 );

		add_filter( 'emoji_svg_url', '__return_false' );
		add_filter( 'tiny_mce_plugins', array( $this, 'remove_tinymce_plugin' ) );
		add_filter( 'wp_resource_hints', array( $this, 'remove_dns_prefetch' ), 10, 2 );
	}

	/**
	 * Entfernt alle Callbacks von WordPress, deren Funktionsname „emoji“ enthält.
	 * Nur Funktionen aus wp-includes/wp-admin werden entfernt, nie die anderer Plugins.
	 */
	public function remove_core_callbacks(): void {
		global $wp_filter;
		if ( ! is_array( $wp_filter ) ) {
			return;
		}
		foreach ( $wp_filter as $tag => $hook ) {
			if ( ! is_object( $hook ) || ! isset( $hook->callbacks ) || ! is_array( $hook->callbacks ) ) {
				continue;
			}
			foreach ( $hook->callbacks as $priority => $callbacks ) {
				foreach ( $callbacks as $callback ) {
					$function = $callback['function'] ?? null;
					if ( is_string( $function ) && false !== stripos( $function, 'emoji' ) && self::is_core_function( $function ) ) {
						remove_filter( (string) $tag, $function, $priority );
					}
				}
			}
		}
	}

	/**
	 * Stammt die Funktion aus WordPress selbst?
	 *
	 * @param string $function Funktionsname.
	 */
	private static function is_core_function( string $function ): bool {
		if ( ! function_exists( $function ) ) {
			return false;
		}
		try {
			$file = (string) ( new \ReflectionFunction( $function ) )->getFileName();
		} catch ( \ReflectionException $e ) {
			return false;
		}
		$file = wp_normalize_path( $file );
		return 0 === strpos( $file, wp_normalize_path( ABSPATH . WPINC ) ) || 0 === strpos( $file, wp_normalize_path( ABSPATH . 'wp-admin' ) );
	}

	/**
	 * Emoji-Plugin aus dem Classic Editor (TinyMCE) entfernen.
	 *
	 * @param string[] $plugins Plugins.
	 * @return string[]
	 */
	public function remove_tinymce_plugin( $plugins ) {
		return is_array( $plugins ) ? array_values( array_diff( $plugins, array( 'wpemoji' ) ) ) : $plugins;
	}

	/**
	 * DNS-Prefetch auf den Emoji-Server entfernen.
	 *
	 * @param array<int, mixed> $urls          URLs.
	 * @param string            $relation_type Art des Hinweises.
	 * @return array<int, mixed>
	 */
	public function remove_dns_prefetch( $urls, $relation_type ) {
		if ( 'dns-prefetch' !== $relation_type || ! is_array( $urls ) ) {
			return $urls;
		}
		return array_values(
			array_filter(
				$urls,
				static function ( $url ) {
					$href = is_array( $url ) ? (string) ( $url['href'] ?? '' ) : (string) $url;
					return false === strpos( $href, 's.w.org/images/core/emoji' );
				}
			)
		);
	}
}
