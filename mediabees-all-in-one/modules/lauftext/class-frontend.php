<?php
/**
 * Lauftext im Frontend: Leiste ganz oben (wp_body_open, Fallback im Footer) oder
 * per Shortcode [mediabees_lauftext] – z. B. im klebenden Elementor-Header.
 *
 * Markup, CSS-Klassen und IDs entsprechen dem Einzel-Plugin „MediaBees Lauftext“,
 * damit vorhandene Anpassungen (eigenes CSS) weiter greifen.
 *
 * @package MediaBees\AIO
 */

namespace MediaBees\AIO\Modules\Lauftext;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Ausgabe der Leiste.
 */
final class Frontend {

	/**
	 * Script-/Style-Handle.
	 */
	public const HANDLE = 'mbaio-lauftext';

	/**
	 * Wurde die Leiste auf dieser Seite schon ausgegeben?
	 *
	 * @var bool
	 */
	private static bool $printed = false;

	/**
	 * Hooks registrieren.
	 */
	public function register(): void {
		add_action( 'wp_enqueue_scripts', array( $this, 'assets' ) );
		add_action( 'wp_body_open', array( $this, 'print_bar' ), 5 );
		add_action( 'wp_footer', array( $this, 'print_bar_fallback' ), 1 );
		add_shortcode( 'mediabees_lauftext', array( $this, 'shortcode' ) );
		add_action( 'init', array( $this, 'legacy_shortcode' ), 20 );
	}

	/**
	 * Alter Shortcode der „Hinweisleiste“, falls er noch irgendwo steht.
	 */
	public function legacy_shortcode(): void {
		if ( ! shortcode_exists( 'hinweisleiste' ) ) {
			add_shortcode( 'hinweisleiste', array( $this, 'shortcode' ) );
		}
	}

	/**
	 * Läuft die Seite im Elementor-Editor bzw. dessen Vorschau (nur für Bearbeiter)?
	 */
	public static function in_elementor_editor(): bool {
		// Sonst könnten Besucher per ?elementor-preview ausgeschaltete oder geplante Texte sehen.
		if ( ! is_user_logged_in() || ! current_user_can( Config::capability() ) ) {
			return false;
		}
		if ( isset( $_GET['elementor-preview'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Nur Erkennung.
			return true;
		}
		if ( class_exists( '\Elementor\Plugin' ) && isset( \Elementor\Plugin::$instance ) ) {
			$el = \Elementor\Plugin::$instance;
			if ( isset( $el->editor ) && method_exists( $el->editor, 'is_edit_mode' ) && $el->editor->is_edit_mode() ) {
				return true;
			}
			if ( isset( $el->preview ) && method_exists( $el->preview, 'is_preview_mode' ) && $el->preview->is_preview_mode() ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Soll die Leiste automatisch oben erscheinen?
	 */
	private static function should_render(): bool {
		if ( is_admin() || wp_doing_ajax() || is_feed() || ( defined( 'REST_REQUEST' ) && REST_REQUEST ) ) {
			return false;
		}
		if ( isset( $_GET['elementor-preview'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Nur Erkennung.
			return false;
		}
		$settings = Config::get();
		if ( 'shortcode' === $settings['placement'] ) {
			return false;
		}
		/**
		 * Anzeige der Leiste auf einzelnen Seiten unterdrücken.
		 *
		 * @param bool $show Leiste anzeigen?
		 */
		return (bool) apply_filters( 'mbaio_lauftext_should_render', Config::is_live( $settings ) );
	}

	/**
	 * CSS und JS nur laden, wenn die Leiste erscheint.
	 */
	public function assets(): void {
		$settings = Config::get();
		$needed   = self::should_render() || ( 'shortcode' === $settings['placement'] && Config::is_live( $settings ) ) || self::in_elementor_editor();
		if ( $needed ) {
			self::enqueue();
		}
	}

	/**
	 * CSS und JS einreihen.
	 */
	public static function enqueue(): void {
		$url = MBAIO_URL . 'modules/lauftext/assets/';
		wp_enqueue_style( self::HANDLE, $url . 'lauftext.css', array(), MBAIO_VERSION );
		wp_enqueue_script( self::HANDLE, $url . 'lauftext.js', array(), MBAIO_VERSION, true );
	}

	/**
	 * HTML der Leiste (auch für die Vorschau im Elementor-Editor).
	 *
	 * @param array<string, mixed>             $settings    Einstellungen.
	 * @param array<int, array<string, mixed>> $messages    Texte.
	 * @param string                           $extra_class Zusätzliche Klasse.
	 */
	public static function render_bar( array $settings, array $messages, string $extra_class = '' ): string {
		$speeds = Config::speeds();
		$mode   = 'fest' === $settings['mode'] ? 'fest' : 'laufband';
		$speed  = isset( $speeds[ $settings['speed'] ] ) ? $speeds[ $settings['speed'] ]['px'] : 60;
		$badge  = trim( (string) $settings['badge'] );
		$label  = '' !== $badge ? $badge : __( 'Hinweis', 'mediabees-all-in-one' );

		$key = substr( md5( (string) wp_json_encode( array( $messages, $badge ) ) ), 0, 10 );
		// Ende der Leiste für den Browser: blendet sich selbst aus, falls eine alte Seite im Cache liegt.
		$bar_end = Config::to_ts( $settings['schedule_end'] );

		ob_start();
		?>
<div id="mbl-bar" class="mbl mbl--<?php echo esc_attr( $mode ); ?><?php echo '' !== $extra_class ? ' ' . esc_attr( $extra_class ) : ''; ?>" style="<?php echo esc_attr( Design::style_attr( $settings ) ); ?>" role="region" aria-label="<?php echo esc_attr( $label ); ?>" data-mode="<?php echo esc_attr( $mode ); ?>" data-speed="<?php echo esc_attr( (string) $speed ); ?>" data-key="<?php echo esc_attr( $key ); ?>"<?php echo $bar_end ? ' data-end="' . esc_attr( (string) $bar_end ) . '"' : ''; ?>>
	<?php if ( '' !== $badge ) : ?>
	<span class="mbl__badge"><?php echo esc_html( $badge ); ?></span>
	<?php endif; ?>
	<div class="mbl__viewport">
		<div class="mbl__track">
			<div class="mbl__group">
				<?php
				foreach ( array_values( $messages ) as $i => $m ) :
					$text = force_balance_tags( wp_kses( is_string( $m['text'] ?? null ) ? $m['text'] : '', Config::allowed_html() ) );
					$link = isset( $m['link'] ) && is_string( $m['link'] ) ? esc_url( $m['link'], array( 'http', 'https', 'mailto', 'tel' ) ) : '';
					$iend = Config::to_ts( $m['end'] ?? '' );
					?>
				<span class="mbl__item<?php echo 0 === $i ? ' is-active' : ''; ?>"<?php echo $iend ? ' data-end="' . esc_attr( (string) $iend ) . '"' : ''; ?>><?php echo '' !== $link ? '<a href="' . $link . '">' . $text . '</a>' : $text; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Link per esc_url, Text per wp_kses. ?></span><span class="mbl__sep" aria-hidden="true">•</span>
				<?php endforeach; ?>
			</div>
		</div>
	</div>
	<?php if ( ! empty( $settings['dismissible'] ) ) : ?>
	<button type="button" class="mbl__close" aria-label="<?php esc_attr_e( 'Hinweis schließen', 'mediabees-all-in-one' ); ?>">&times;</button>
	<?php endif; ?>
</div>
		<?php
		return trim( (string) ob_get_clean() );
	}

	/**
	 * Sofort ausblenden, wenn der Besucher die Leiste in dieser Sitzung schon geschlossen hat.
	 *
	 * @param array<string, mixed> $settings Einstellungen.
	 */
	private static function dismiss_script( array $settings ): string {
		if ( empty( $settings['dismissible'] ) ) {
			return '';
		}
		return '<script>(function(){try{var b=document.getElementById("mbl-bar");if(b&&sessionStorage.getItem("mbl-closed")===b.getAttribute("data-key")){b.style.display="none";}}catch(e){}})();</script>' . "\n";
	}

	/**
	 * Leiste direkt nach <body> ausgeben.
	 */
	public function print_bar(): void {
		if ( self::$printed || ! self::should_render() ) {
			return;
		}
		self::$printed = true;
		$settings      = Config::get();
		echo self::render_bar( $settings, Config::visible_messages( $settings ) ) . "\n"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- render_bar escaped.
		echo self::dismiss_script( $settings ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Fester Code.
	}

	/**
	 * Falls das Theme wp_body_open() nicht aufruft: im Footer ausgeben, das Skript setzt sie nach oben.
	 */
	public function print_bar_fallback(): void {
		if ( self::$printed || ! self::should_render() ) {
			return;
		}
		ob_start();
		$this->print_bar();
		$html = (string) ob_get_clean();
		echo str_replace( 'id="mbl-bar"', 'id="mbl-bar" data-move="1"', $html ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- render_bar escaped.
	}

	/**
	 * Shortcode [mediabees_lauftext]: nur bei Platzierung „Shortcode“, Leiste an und aktivem Text.
	 * Im Elementor-Editor erscheint immer eine Vorschau, damit man die Leiste platzieren kann.
	 *
	 * @return string
	 */
	public function shortcode(): string {
		$settings = Config::get();

		if ( self::in_elementor_editor() ) {
			$messages = Config::visible_messages( $settings );
			if ( ! $messages ) {
				foreach ( $settings['messages'] as $m ) {
					if ( ! empty( $m['active'] ) ) {
						$messages[] = $m;
					}
				}
			}
			if ( ! $messages ) {
				$messages = array(
					array(
						'text' => __( 'MediaBees Lauftext – hier erscheinen die Texte aus Einstellungen → MB All-In-One → Lauftext.', 'mediabees-all-in-one' ),
						'link' => '',
					),
				);
			}
			$note = array();
			if ( empty( $settings['enabled'] ) ) {
				$note[] = __( 'Leiste ist AUS', 'mediabees-all-in-one' );
			}
			if ( 'shortcode' !== $settings['placement'] ) {
				$note[] = __( 'Platzierung steht auf „automatisch“ – der Shortcode wird auf der Website nicht angezeigt', 'mediabees-all-in-one' );
			}
			self::enqueue();
			$html = self::render_bar( $settings, $messages, $note ? 'mbl--editor-off' : '' );
			if ( $note ) {
				$html = '<div class="mbl-editor-note">' . esc_html__( 'Editor-Vorschau:', 'mediabees-all-in-one' ) . ' ' . esc_html( implode( ' · ', $note ) ) . '</div>' . $html;
			}
			return $html;
		}

		if ( 'shortcode' !== $settings['placement'] || ! Config::is_live( $settings ) || is_admin() || is_feed() || self::$printed ) {
			return '';
		}
		self::$printed = true;
		self::enqueue();
		return self::render_bar( $settings, Config::visible_messages( $settings ) ) . self::dismiss_script( $settings );
	}
}
