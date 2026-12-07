<?php
/**
 * Barrierefreiheit: Widget im Frontend.
 *
 * - Im <head> ein winziges Inline-Skript: übernimmt gespeicherte Einstellungen des Besuchers
 *   (localStorage, keine Cookies) sofort, damit die Seite nicht erst normal aufblitzt.
 *   Nur wenn etwas eingestellt ist, wird das CSS für die Anpassungen geladen.
 * - Am Seitenende das Widget-Skript (defer). Das Widget selbst steckt in einem Shadow DOM,
 *   damit Theme- und Elementor-Styles es nicht verändern – und umgekehrt.
 *
 * @package MediaBees\AIO
 */

namespace MediaBees\AIO\Modules\Accessibility;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Frontend.
 */
final class Frontend {

	/**
	 * Schlüssel im localStorage des Besuchers.
	 */
	public const STORAGE_KEY = 'mbaio_a11y';

	/**
	 * Wird das Widget auf dieser Seite ausgegeben?
	 *
	 * @var bool|null
	 */
	private ?bool $run = null;

	/**
	 * Hooks registrieren.
	 */
	public function register(): void {
		add_action( 'wp_head', array( $this, 'head_script' ), 1 );
		add_action( 'wp_enqueue_scripts', array( $this, 'enqueue' ), 20 );
		add_filter( 'script_loader_tag', array( $this, 'no_optimize' ), 10, 2 );
		// WP Rocket „JavaScript verzögern“: Widget sofort laden, sonst erscheint der Button erst nach der ersten Interaktion.
		add_filter( 'rocket_delay_js_exclusions', array( $this, 'rocket_exclusions' ) );
		add_filter( 'rocket_exclude_defer_js', array( $this, 'rocket_exclusions' ) );
	}

	/**
	 * Speicher-Schlüssel je Funktion (wie im Widget-Skript).
	 */
	public const STATE_KEYS = array(
		'font_size'       => 'fs',
		'line_height'     => 'lh',
		'letter_spacing'  => 'ls',
		'readable_font'   => 'font',
		'align_left'      => 'align',
		'contrast'        => 'contrast',
		'links'           => 'links',
		'headings'        => 'headings',
		'reading_guide'   => 'guide',
		'reading_mask'    => 'mask',
		'big_cursor'      => 'cursor',
		'stop_animations' => 'calm',
		'hide_images'     => 'noimg',
	);

	/**
	 * Optimierungs-Plugins (LiteSpeed, Autoptimize, Cloudflare Rocket Loader …) sollen das
	 * Widget-Skript nicht verzögern oder zusammenfassen.
	 *
	 * @param string $tag    Script-Tag.
	 * @param string $handle Handle.
	 */
	public function no_optimize( $tag, $handle ) {
		if ( 'mbaio-a11y' === $handle && is_string( $tag ) && false === strpos( $tag, 'data-no-optimize' ) ) {
			$tag = str_replace( '<script ', '<script data-no-optimize="1" data-no-defer="1" data-cfasync="false" ', $tag );
		}
		return $tag;
	}

	/**
	 * Ausnahmen für WP Rocket.
	 *
	 * @param mixed $list Bisherige Liste.
	 * @return array<int, string>
	 */
	public function rocket_exclusions( $list ): array {
		$list   = is_array( $list ) ? $list : array();
		$list[] = 'mbaio-a11y';
		$list[] = 'mbaioA11y';
		$list[] = 'mbaio_a11y';
		return $list;
	}

	/**
	 * Soll das Widget erscheinen?
	 */
	private function should_run(): bool {
		if ( null !== $this->run ) {
			return $this->run;
		}
		$run = ! ( is_admin() || is_feed() || is_embed() || wp_doing_ajax() || is_customize_preview() || isset( $_GET['elementor-preview'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Nur Lesen.
		if ( $run && class_exists( '\Elementor\Plugin' ) && isset( \Elementor\Plugin::$instance->preview ) && method_exists( \Elementor\Plugin::$instance->preview, 'is_preview_mode' ) && \Elementor\Plugin::$instance->preview->is_preview_mode() ) {
			$run = false;
		}
		if ( $run && ! Accessibility_Module::settings()['features'] ) {
			$run = false;
		}

		/**
		 * Barrierefreiheits-Widget auf der aktuellen Seite erlauben oder verhindern.
		 *
		 * @param bool $run Widget anzeigen?
		 */
		$this->run = (bool) apply_filters( 'mbaio_accessibility_enabled', $run );
		return $this->run;
	}

	/**
	 * URL des CSS für die Anpassungen der Seite.
	 */
	private static function page_css_url(): string {
		return add_query_arg( 'ver', MBAIO_VERSION, MBAIO_URL . 'modules/accessibility/assets/a11y-page.css' );
	}

	/**
	 * Gespeicherte Einstellungen sofort anwenden (vor dem ersten Zeichnen der Seite).
	 */
	public function head_script(): void {
		if ( ! $this->should_run() ) {
			return;
		}
		// Nur Funktionen, die eingeschaltet sind (alte gespeicherte Werte sonst ignorieren).
		$allowed = array();
		foreach ( Accessibility_Module::settings()['features'] as $feature ) {
			if ( isset( self::STATE_KEYS[ $feature ] ) ) {
				$allowed[ self::STATE_KEYS[ $feature ] ] = 1;
			}
		}
		$js = '(function(d){try{var a=' . wp_json_encode( (object) $allowed ) . ',s=JSON.parse(localStorage.getItem(' . wp_json_encode( self::STORAGE_KEY ) . ')||"{}"),c=[],k,v;'
			. 'for(k in s){if(!/^[a-z]{2,12}$/.test(k)||!a.hasOwnProperty(k))continue;v=s[k];'
			. 'if(v===true)c.push("mbaio-a11y-"+k);'
			. 'else if(typeof v==="number"&&v>0&&v<10)c.push("mbaio-a11y-"+k+"-"+(v|0));'
			. 'else if(typeof v==="string"&&/^[a-z]{2,12}$/.test(v))c.push("mbaio-a11y-"+k+"-"+v);}'
			. 'if(c.length){var h=d.documentElement;h.className+=" mbaio-a11y-on "+c.join(" ");'
			. 'var l=d.createElement("link");l.rel="stylesheet";l.id="mbaio-a11y-page-css";l.href=' . wp_json_encode( esc_url_raw( self::page_css_url() ), JSON_UNESCAPED_SLASHES ) . ';d.head.appendChild(l);}}catch(e){}})(document);';
		wp_print_inline_script_tag(
			$js,
			array(
				'id'               => 'mbaio-a11y-init',
				'data-no-optimize' => '1',
				'data-no-defer'    => '1',
				'data-cfasync'     => 'false',
			)
		);
	}

	/**
	 * Widget-Skript und Einstellungen einbinden.
	 */
	public function enqueue(): void {
		if ( ! $this->should_run() ) {
			return;
		}
		$s  = Accessibility_Module::settings();
		$bp = Accessibility_Module::mobile_breakpoint();

		// Ein-/Ausblenden je Gerät (feste Zahlen, kein freier Text).
		$css = '@media print{#mbaio-a11y{display:none!important}}';
		if ( $s['hide_mobile'] ) {
			$css .= '@media (max-width:' . (int) $bp . 'px){#mbaio-a11y{display:none!important}}';
		}
		if ( $s['hide_desktop'] ) {
			$css .= '@media (min-width:' . ( (int) $bp + 1 ) . 'px){#mbaio-a11y{display:none!important}}';
		}
		wp_register_style( 'mbaio-a11y', false, array(), MBAIO_VERSION );
		wp_enqueue_style( 'mbaio-a11y' );
		wp_add_inline_style( 'mbaio-a11y', $css );

		wp_enqueue_script(
			'mbaio-a11y',
			MBAIO_URL . 'modules/accessibility/assets/a11y-widget.js',
			array(),
			MBAIO_VERSION,
			array(
				'in_footer' => true,
				'strategy'  => 'defer',
			)
		);
		wp_add_inline_script( 'mbaio-a11y', 'window.mbaioA11y = ' . wp_json_encode( self::config( $s ), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_SLASHES ) . ';', 'before' );
	}

	/**
	 * Konfiguration für das Widget-Skript.
	 *
	 * @param array<string, mixed> $s Einstellungen.
	 * @return array<string, mixed>
	 */
	private static function config( array $s ): array {
		return array(
			'key'      => self::STORAGE_KEY,
			'css'      => esc_url_raw( add_query_arg( 'ver', MBAIO_VERSION, MBAIO_URL . 'modules/accessibility/assets/a11y-widget.css' ) ),
			'pageCss'  => esc_url_raw( self::page_css_url() ),
			'position' => $s['position'],
			'vars'     => Accessibility_Module::css_vars( $s ),
			'icon'     => Accessibility_Module::icon_svg(),
			'features' => array_values( $s['features'] ),
			'i18n'     => self::strings(),
		);
	}

	/**
	 * Texte des Widgets.
	 *
	 * @return array<string, string>
	 */
	private static function strings(): array {
		return array(
			'open'         => __( 'Barrierefreiheit: Einstellungen öffnen', 'mediabees-all-in-one' ),
			'title'        => __( 'Barrierefreiheit', 'mediabees-all-in-one' ),
			'intro'        => __( 'Passen Sie die Darstellung an. Ihre Auswahl gilt auf allen Seiten und wird nur in Ihrem Browser gespeichert.', 'mediabees-all-in-one' ),
			'close'        => __( 'Schließen', 'mediabees-all-in-one' ),
			'reset'        => __( 'Alles zurücksetzen', 'mediabees-all-in-one' ),
			'resetDone'    => __( 'Alle Einstellungen wurden zurückgesetzt.', 'mediabees-all-in-one' ),
			'groupRead'    => __( 'Lesbarkeit', 'mediabees-all-in-one' ),
			'groupContr'   => __( 'Kontrast & Farben', 'mediabees-all-in-one' ),
			'groupOrient'  => __( 'Orientierung', 'mediabees-all-in-one' ),
			'groupCalm'    => __( 'Ruhe', 'mediabees-all-in-one' ),
			'fontSize'     => __( 'Schriftgröße', 'mediabees-all-in-one' ),
			'lineHeight'   => __( 'Zeilenabstand', 'mediabees-all-in-one' ),
			'spacing'      => __( 'Zeichenabstand', 'mediabees-all-in-one' ),
			'smaller'      => __( 'Verkleinern', 'mediabees-all-in-one' ),
			'larger'       => __( 'Vergrößern', 'mediabees-all-in-one' ),
			'less'         => __( 'Verringern', 'mediabees-all-in-one' ),
			'more'         => __( 'Erhöhen', 'mediabees-all-in-one' ),
			'standard'     => __( 'Standard', 'mediabees-all-in-one' ),
			'level1'       => __( 'Mittel', 'mediabees-all-in-one' ),
			'level2'       => __( 'Groß', 'mediabees-all-in-one' ),
			'level3'       => __( 'Sehr groß', 'mediabees-all-in-one' ),
			'readable'     => __( 'Lesbare Schrift', 'mediabees-all-in-one' ),
			'alignLeft'    => __( 'Text linksbündig', 'mediabees-all-in-one' ),
			'cStandard'    => __( 'Standard', 'mediabees-all-in-one' ),
			'cHigh'        => __( 'Hoher Kontrast', 'mediabees-all-in-one' ),
			'cDark'        => __( 'Dunkel', 'mediabees-all-in-one' ),
			'cLight'       => __( 'Hell', 'mediabees-all-in-one' ),
			'cGray'        => __( 'Graustufen', 'mediabees-all-in-one' ),
			'cInvert'      => __( 'Farben umkehren', 'mediabees-all-in-one' ),
			'links'        => __( 'Links hervorheben', 'mediabees-all-in-one' ),
			'headings'     => __( 'Überschriften hervorheben', 'mediabees-all-in-one' ),
			'guide'        => __( 'Lesehilfe-Linie', 'mediabees-all-in-one' ),
			'mask'         => __( 'Lesemaske', 'mediabees-all-in-one' ),
			'cursor'       => __( 'Großer Mauszeiger', 'mediabees-all-in-one' ),
			'structure'    => __( 'Seitenübersicht', 'mediabees-all-in-one' ),
			'structIntro'  => __( 'Springen Sie direkt zu einem Abschnitt dieser Seite.', 'mediabees-all-in-one' ),
			'structEmpty'  => __( 'Auf dieser Seite wurden keine Überschriften gefunden.', 'mediabees-all-in-one' ),
			'mainContent'  => __( 'Zum Hauptinhalt', 'mediabees-all-in-one' ),
			'back'         => __( 'Zurück', 'mediabees-all-in-one' ),
			'calm'         => __( 'Animationen stoppen', 'mediabees-all-in-one' ),
			'noImages'     => __( 'Bilder ausblenden', 'mediabees-all-in-one' ),
			'on'           => __( 'an', 'mediabees-all-in-one' ),
			'off'          => __( 'aus', 'mediabees-all-in-one' ),
			/* translators: 1: Einstellung, 2: Wert */
			'changed'      => __( '%1$s: %2$s', 'mediabees-all-in-one' ),
		);
	}
}
