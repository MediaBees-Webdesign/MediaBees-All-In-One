<?php
/**
 * Gibt den Back-to-Top-Button im Frontend aus.
 *
 * @package MediaBees\AIO
 */

namespace MediaBees\AIO\Modules\Back_To_Top;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Frontend.
 */
final class Frontend {

	/**
	 * Wird der Button auf dieser Seite ausgegeben?
	 *
	 * @var bool|null
	 */
	private ?bool $run = null;

	/**
	 * Hooks registrieren.
	 */
	public function register(): void {
		add_action( 'wp_enqueue_scripts', array( $this, 'enqueue' ), 20 );
		add_action( 'wp_footer', array( $this, 'render' ), 20 );
	}

	/**
	 * Soll der Button erscheinen?
	 */
	private function should_run(): bool {
		if ( null !== $this->run ) {
			return $this->run;
		}
		$run = ! ( is_admin() || is_feed() || is_embed() || wp_doing_ajax() || is_customize_preview() || isset( $_GET['elementor-preview'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Nur Lesen.

		/**
		 * Back-to-Top-Button auf der aktuellen Seite erlauben oder verhindern.
		 *
		 * @param bool $run Button anzeigen?
		 */
		$this->run = (bool) apply_filters( 'mbaio_back_to_top_enabled', $run );
		return $this->run;
	}

	/**
	 * CSS und Skript einbinden.
	 */
	public function enqueue(): void {
		if ( ! $this->should_run() ) {
			return;
		}
		$settings = Back_To_Top_Module::settings();

		wp_register_style( 'mbaio-back-to-top', false, array(), MBAIO_VERSION );
		wp_enqueue_style( 'mbaio-back-to-top' );
		wp_add_inline_style( 'mbaio-back-to-top', Back_To_Top_Module::base_css() . self::responsive_css( $settings ) );

		wp_enqueue_script(
			'mbaio-back-to-top',
			MBAIO_URL . 'modules/back-to-top/assets/back-to-top.js',
			array(),
			MBAIO_VERSION,
			array(
				'in_footer' => true,
				'strategy'  => 'defer',
			)
		);
	}

	/**
	 * Ausblenden auf Tablet/Smartphone.
	 *
	 * @param array<string, mixed> $settings Einstellungen.
	 */
	private static function responsive_css( array $settings ): string {
		$bp  = Back_To_Top_Module::breakpoints();
		$css = '';
		if ( $settings['hide_mobile'] ) {
			$css .= '@media (max-width:' . (int) $bp['mobile'] . 'px){#mbaio-btt{display:none!important}}';
		}
		if ( $settings['hide_tablet'] ) {
			$css .= '@media (min-width:' . ( (int) $bp['mobile'] + 1 ) . 'px) and (max-width:' . (int) $bp['tablet'] . 'px){#mbaio-btt{display:none!important}}';
		}
		return $css;
	}

	/**
	 * Button ausgeben.
	 */
	public function render(): void {
		if ( ! $this->should_run() ) {
			return;
		}
		$settings = Back_To_Top_Module::settings();
		$html     = Back_To_Top_Module::button_html( $settings );
		// Einblende-Abstand als data-Attribut (nur Zahl).
		$html = str_replace( '<button ', '<button data-show-after="' . (int) $settings['show_after'] . '" ', $html );
		echo $html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- In button_html() escaped, Icons aus fester Liste.
	}
}
