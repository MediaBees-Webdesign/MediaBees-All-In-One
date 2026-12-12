<?php
/**
 * jQuery Migrate im Frontend weglassen. Migrate ist eine Übergangshilfe für jQuery-Code
 * von vor Version 3 – moderne Themes, Elementor und Elementor Pro brauchen sie nicht.
 *
 * Entfernt wird Migrate nur als Abhängigkeit von „jquery“. Fordert ein Plugin Migrate
 * ausdrücklich an, bleibt es geladen. Backend, Anmeldeseite, Elementor-Editor und
 * Customizer bleiben unberührt.
 *
 * Notausgang für einzelne Seiten: add_filter( 'mbaio_remove_jquery_migrate', '__return_false' );
 *
 * @package MediaBees\AIO
 */

namespace MediaBees\AIO\Modules\Enhancements;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * jQuery Migrate aus.
 */
final class Remove_Jquery_Migrate {

	/**
	 * Hooks registrieren. wp_enqueue_scripts gibt es nur im Frontend.
	 */
	public function register(): void {
		add_action( 'wp_enqueue_scripts', array( $this, 'remove' ), 1 );
	}

	/**
	 * Migrate aus den Abhängigkeiten von „jquery“ entfernen.
	 */
	public function remove(): void {
		if ( is_admin() || wp_doing_ajax() || is_customize_preview() || self::is_elementor_preview() ) {
			return;
		}
		if ( ! apply_filters( 'mbaio_remove_jquery_migrate', true ) ) {
			return;
		}
		$scripts = wp_scripts();
		if ( ! isset( $scripts->registered['jquery'] ) ) {
			return;
		}
		$jquery       = $scripts->registered['jquery'];
		$jquery->deps = array_values( array_diff( (array) $jquery->deps, array( 'jquery-migrate' ) ) );
	}

	/**
	 * Lädt die Seite gerade in der Vorschau des Elementor-Editors?
	 */
	private static function is_elementor_preview(): bool {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Nur Lesen, keine Aktion.
		if ( isset( $_GET['elementor-preview'] ) ) {
			return true;
		}
		if ( class_exists( '\Elementor\Plugin' ) && isset( \Elementor\Plugin::$instance->preview ) && is_object( \Elementor\Plugin::$instance->preview ) && method_exists( \Elementor\Plugin::$instance->preview, 'is_preview_mode' ) ) {
			return (bool) \Elementor\Plugin::$instance->preview->is_preview_mode();
		}
		return false;
	}
}
