<?php
/**
 * Website-Identität auf der Anmeldeseite: Website-Logo statt WordPress-Logo,
 * Link zur Startseite statt zu wordpress.org.
 *
 * Logo: Website-Logo (Customizer bzw. Elementor „Website-Identität“), sonst das
 * Website-Icon. Gibt es beides nicht, steht der Name der Website als Text da.
 *
 * @package MediaBees\AIO
 */

namespace MediaBees\AIO\Modules\Enhancements;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Anmeldeseite im Look der Website.
 */
final class Login_Branding {

	/**
	 * Größte Fläche des Logos auf der Anmeldeseite (Pixel).
	 */
	private const MAX_WIDTH  = 320;
	private const MAX_HEIGHT = 120;

	/**
	 * Hooks registrieren.
	 */
	public function register(): void {
		add_filter( 'login_headerurl', array( $this, 'header_url' ) );
		add_filter( 'login_headertext', array( $this, 'header_text' ) );
		add_action( 'login_enqueue_scripts', array( $this, 'style' ) );
	}

	/**
	 * Logo führt zur Startseite.
	 *
	 * @return string
	 */
	public function header_url() {
		return home_url( '/' );
	}

	/**
	 * Linktext bzw. Name der Website.
	 *
	 * @return string
	 */
	public function header_text() {
		return html_entity_decode( (string) get_bloginfo( 'name' ), ENT_QUOTES | ENT_HTML5, 'UTF-8' );
	}

	/**
	 * Logo der Website (Adresse und Größe) oder null.
	 *
	 * @return array{id:int, url:string, width:int, height:int, source:string}|null
	 */
	public static function logo(): ?array {
		$candidates = array(
			'logo' => (int) get_theme_mod( 'custom_logo', 0 ),
			'icon' => (int) get_option( 'site_icon', 0 ),
		);
		foreach ( $candidates as $source => $id ) {
			if ( $id <= 0 || ! wp_attachment_is_image( $id ) ) {
				continue;
			}
			$src = wp_get_attachment_image_src( $id, 'full' );
			if ( is_array( $src ) && ! empty( $src[0] ) ) {
				return array(
					'id'     => $id,
					'url'    => (string) $src[0],
					'width'  => (int) $src[1],
					'height' => (int) $src[2],
					'source' => $source,
				);
			}
		}
		return null;
	}

	/**
	 * CSS für die Anmeldeseite.
	 */
	public function style(): void {
		$logo = self::logo();
		$sel  = 'body.login #login h1 a';

		if ( null === $logo ) {
			// Kein Logo: Name der Website als Text zeigen.
			$css = $sel . '{width:auto;height:auto;margin:0 auto 24px;padding:0;background:none;text-indent:0;overflow:visible;color:#1d2327;font-size:24px;font-weight:600;line-height:1.3;text-align:center;text-decoration:none}'
				. $sel . ':hover,' . $sel . ':focus{color:#1d2327;text-decoration:underline}';
			wp_add_inline_style( 'login', $css );
			return;
		}

		// Größe so wählen, dass das Logo in 320 × 120 px passt (SVG ohne Maße: Standardfläche).
		$width  = self::MAX_WIDTH;
		$height = 84;
		if ( $logo['width'] > 1 && $logo['height'] > 1 ) {
			$scale  = min( self::MAX_WIDTH / $logo['width'], self::MAX_HEIGHT / $logo['height'], 1.0 );
			$width  = max( 32, (int) round( $logo['width'] * $scale ) );
			$height = max( 32, (int) round( $logo['height'] * $scale ) );
		}

		// esc_url() entfernt Anführungszeichen, Leerzeichen und spitze Klammern – sicher im CSS-String.
		$url = esc_url( $logo['url'] );
		$css = $sel . '{width:' . $width . 'px;max-width:100%;height:' . $height . 'px;margin:0 auto 24px;background-image:url("' . $url . '");background-size:contain;background-position:center;background-repeat:no-repeat}';
		wp_add_inline_style( 'login', $css );
	}
}
