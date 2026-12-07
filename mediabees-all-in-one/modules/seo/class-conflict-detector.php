<?php
/**
 * Erkennt andere aktive SEO-Plugins, damit keine doppelten Tags entstehen.
 *
 * @package MediaBees\AIO
 */

namespace MediaBees\AIO\Modules\Seo;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Konflikterkennung.
 */
final class Conflict_Detector {

	/**
	 * Zwischenspeicher für den aktuellen Request.
	 *
	 * @var string[]|null
	 */
	private static ?array $cache = null;

	/**
	 * Namen der aktiven SEO-Plugins.
	 *
	 * @return string[]
	 */
	public static function active_plugins(): array {
		if ( null !== self::$cache ) {
			return self::$cache;
		}

		$checks = array(
			'Yoast SEO'         => defined( 'WPSEO_VERSION' ),
			'Rank Math'         => defined( 'RANK_MATH_VERSION' ) || class_exists( 'RankMath', false ),
			'All in One SEO'    => defined( 'AIOSEO_VERSION' ) || function_exists( 'aioseo' ),
			'SEOPress'          => defined( 'SEOPRESS_VERSION' ),
			'The SEO Framework' => defined( 'THE_SEO_FRAMEWORK_VERSION' ),
			'Slim SEO'          => defined( 'SLIM_SEO_VER' ),
			'Squirrly SEO'      => defined( 'SQ_VERSION' ),
		);

		$active = array_keys( array_filter( $checks ) );

		/**
		 * Liste der erkannten SEO-Plugins anpassen.
		 *
		 * @param string[] $active Namen.
		 */
		$active = array_values( array_filter( (array) apply_filters( 'mbaio_seo_conflicting_plugins', $active ), 'is_string' ) );

		// Erst cachen, wenn alle Plugins geladen sind.
		if ( did_action( 'plugins_loaded' ) ) {
			self::$cache = $active;
		}
		return $active;
	}

	/**
	 * Ist ein anderes SEO-Plugin aktiv?
	 */
	public static function has_conflict(): bool {
		return array() !== self::active_plugins();
	}

	/**
	 * Hinweistext oder null.
	 */
	public static function message(): ?string {
		$plugins = self::active_plugins();
		if ( ! $plugins ) {
			return null;
		}
		return sprintf(
			/* translators: %s: Plugin-Namen */
			__( 'Ein anderes SEO-Plugin ist aktiv (%s). Damit keine doppelten Angaben entstehen, gibt das SEO-Modul im Frontend nichts aus und llms.txt ist pausiert. Deaktiviere das andere Plugin, um das SEO-Modul zu nutzen.', 'mediabees-all-in-one' ),
			implode( ', ', $plugins )
		);
	}

	/**
	 * Admin-Hinweis auf Plugin-Seiten und Bearbeitungsseiten.
	 */
	public static function admin_notice(): void {
		$message = self::message();
		if ( null === $message || ! current_user_can( 'edit_posts' ) ) {
			return;
		}
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( ! $screen ) {
			return;
		}
		// Auf den eigenen Seiten und in der Meta-Box erscheint der Hinweis direkt im Inhalt.
		if ( ! in_array( $screen->base, array( 'plugins', 'dashboard' ), true ) ) {
			return;
		}
		echo '<div class="notice notice-warning"><p><strong>' . esc_html__( 'MB All-In-One – SEO:', 'mediabees-all-in-one' ) . '</strong> ' . esc_html( $message ) . '</p></div>';
	}
}
