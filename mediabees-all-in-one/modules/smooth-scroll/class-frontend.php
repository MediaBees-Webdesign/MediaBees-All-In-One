<?php
/**
 * Lädt Lenis und das eigene Steuerungsskript im Frontend.
 *
 * Nicht geladen wird im Elementor-Editor, im Customizer, in Feeds/Embeds, auf
 * ausgeschlossenen Seiten und – im Browser – bei „Bewegung reduzieren“.
 *
 * @package MediaBees\AIO
 */

namespace MediaBees\AIO\Modules\Smooth_Scroll;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Frontend.
 */
final class Frontend {

	/**
	 * Hooks registrieren.
	 */
	public function register(): void {
		add_action( 'wp_enqueue_scripts', array( $this, 'enqueue' ), 20 );
	}

	/**
	 * Soll auf dieser Seite weich gescrollt werden?
	 *
	 * @param array<string, mixed> $settings Einstellungen.
	 */
	private static function should_run( array $settings ): bool {
		if ( is_admin() || is_feed() || is_embed() || wp_doing_ajax() || is_customize_preview() ) {
			return false;
		}
		// Elementor-Editor und -Vorschau: Scrollen muss dort unverändert bleiben.
		if ( isset( $_GET['elementor-preview'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Nur Lesen.
			return false;
		}
		if ( class_exists( '\Elementor\Plugin' ) && isset( \Elementor\Plugin::$instance->preview ) && method_exists( \Elementor\Plugin::$instance->preview, 'is_preview_mode' ) && \Elementor\Plugin::$instance->preview->is_preview_mode() ) {
			return false;
		}

		$id = (int) get_queried_object_id();
		if ( $id > 0 && ( is_singular() || is_front_page() || is_home() ) && in_array( $id, $settings['exclude_ids'], true ) ) {
			return false;
		}

		/**
		 * Smooth Scroll für die aktuelle Seite erlauben oder verhindern.
		 *
		 * @param bool $run Weich scrollen?
		 */
		return (bool) apply_filters( 'mbaio_smooth_scroll_enabled', true );
	}

	/**
	 * Skripte einbinden.
	 */
	public function enqueue(): void {
		$settings = Smooth_Scroll_Module::settings();
		if ( ! self::should_run( $settings ) ) {
			return;
		}

		$base = MBAIO_URL . 'modules/smooth-scroll/assets/';
		$args = array(
			'in_footer' => true,
			'strategy'  => 'defer',
		);

		wp_enqueue_script( 'mbaio-lenis', $base . 'lenis.min.js', array(), Smooth_Scroll_Module::LENIS_VERSION, $args );
		wp_enqueue_script( 'mbaio-smooth-scroll', $base . 'smooth-scroll.js', array( 'mbaio-lenis' ), MBAIO_VERSION, $args );

		$config = array(
			'mode'            => $settings['mode'],
			'lerp'            => $settings['lerp'],
			'duration'        => $settings['duration'],
			'easing'          => $settings['easing'],
			'wheelMultiplier' => $settings['wheel_multiplier'],
			'keyboard'        => $settings['keyboard'],
			'anchors'         => $settings['anchors'],
		);
		wp_add_inline_script(
			'mbaio-smooth-scroll',
			'window.mbaioSmoothScroll = ' . wp_json_encode( $config, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT ) . ';',
			'before'
		);

		// Basis-CSS von Lenis (klein, daher direkt im Seitenkopf statt als eigene Datei).
		wp_register_style( 'mbaio-smooth-scroll', false, array(), MBAIO_VERSION );
		wp_enqueue_style( 'mbaio-smooth-scroll' );
		wp_add_inline_style( 'mbaio-smooth-scroll', self::css() );
	}

	/**
	 * CSS von Lenis (lenis.css, MIT).
	 */
	private static function css(): string {
		return 'html.lenis,html.lenis body{height:auto}'
			. '.lenis:not(.lenis-autoToggle).lenis-stopped{overflow:clip}'
			. '.lenis [data-lenis-prevent],.lenis [data-lenis-prevent-wheel],.lenis [data-lenis-prevent-touch]{overscroll-behavior:contain}'
			. '.lenis.lenis-smooth iframe{pointer-events:none}'
			. 'html.lenis{scroll-behavior:auto!important}'
			. '.lenis.lenis-autoToggle{transition-property:overflow;transition-duration:1ms;transition-behavior:allow-discrete}';
	}
}
