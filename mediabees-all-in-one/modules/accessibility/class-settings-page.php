<?php
/**
 * Einstellungsseite des Moduls „Barrierefreiheit“ mit Live-Vorschau des Buttons.
 *
 * @package MediaBees\AIO
 */

namespace MediaBees\AIO\Modules\Accessibility;

use MediaBees\AIO\Admin_Dashboard;
use MediaBees\AIO\Admin_Ui;
use MediaBees\AIO\Plugin;
use MediaBees\AIO\Modules\Back_To_Top\Back_To_Top_Module;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Einstellungen.
 */
final class Settings_Page {

	/**
	 * Seiten-Slug.
	 */
	public const SLUG = 'mbaio-accessibility';

	/**
	 * Gruppe für die Settings API.
	 */
	private const GROUP = 'mbaio_accessibility_group';

	/**
	 * Hooks registrieren.
	 */
	public function register(): void {
		add_action( 'admin_menu', array( $this, 'add_page' ), 20 );
		add_action( 'admin_init', array( $this, 'register_setting' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue' ), 20 );
	}

	/**
	 * Unterseite (unsichtbar im Menü).
	 */
	public function add_page(): void {
		add_submenu_page(
			Admin_Dashboard::HIDDEN_PARENT,
			__( 'Barrierefreiheit – MB All-In-One', 'mediabees-all-in-one' ),
			__( 'Barrierefreiheit', 'mediabees-all-in-one' ),
			Admin_Dashboard::CAPABILITY,
			self::SLUG,
			array( $this, 'render' )
		);
	}

	/**
	 * Option registrieren.
	 */
	public function register_setting(): void {
		register_setting(
			self::GROUP,
			Accessibility_Module::SETTINGS_OPTION,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( Accessibility_Module::class, 'sanitize_settings' ),
				'show_in_rest'      => false,
			)
		);
	}

	/**
	 * CSS und Vorschau-Skript nur auf dieser Seite.
	 */
	public function enqueue(): void {
		$page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Nur Lesen.
		if ( self::SLUG !== $page ) {
			return;
		}
		wp_add_inline_style( 'mbaio-admin', self::admin_css() );
		Admin_Ui::enqueue_color_field();
		wp_enqueue_script( 'mbaio-a11y-admin', MBAIO_URL . 'modules/accessibility/assets/a11y-admin.js', array(), MBAIO_VERSION, true );
		wp_add_inline_script(
			'mbaio-a11y-admin',
			'window.mbaioA11yAdmin = ' . wp_json_encode(
				array(
					'copied' => __( 'Kopiert', 'mediabees-all-in-one' ),
				),
				JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT
			) . ';',
			'before'
		);
	}

	/**
	 * CSS der Einstellungsseite.
	 */
	private static function admin_css(): string {
		return '.mbaio-a11y-preview{position:relative;min-height:230px;margin-top:6px;border:1px solid var(--mbaio-border);border-radius:var(--mbaio-radius-sm);background:repeating-linear-gradient(135deg,#f4f4f5 0 14px,#ececee 14px 28px);overflow:hidden}'
			. '.mbaio-a11y-demo{position:absolute;display:flex;align-items:center;justify-content:center;width:var(--mbaio-a11y-size);height:var(--mbaio-a11y-size);border:2px solid var(--mbaio-a11y-fg);border-radius:50%;background:var(--mbaio-a11y-bg);color:var(--mbaio-a11y-fg);box-shadow:0 4px 14px rgba(0,0,0,.28)}'
			. '.mbaio-a11y-demo svg{width:64%;height:64%}'
			. '.mbaio-a11y-demo.pos-bottom-left{left:var(--mbaio-a11y-x);bottom:var(--mbaio-a11y-y)}'
			. '.mbaio-a11y-demo.pos-bottom-right{right:var(--mbaio-a11y-x);bottom:var(--mbaio-a11y-y)}'
			. '.mbaio-a11y-demo.pos-middle-left{left:var(--mbaio-a11y-x);top:50%;transform:translateY(-50%)}'
			. '.mbaio-a11y-demo.pos-middle-right{right:var(--mbaio-a11y-x);top:50%;transform:translateY(-50%)}'
			. '.mbaio-a11y-features{display:grid;grid-template-columns:repeat(auto-fit,minmax(220px,1fr));gap:18px 24px}'
			. '.mbaio-a11y-features fieldset{margin:0;padding:0;border:0}'
			. '.mbaio-a11y-features legend{margin:0 0 8px;padding:0;color:var(--mbaio-ink);font-weight:600}'
			. '.mbaio-a11y-features .mbaio-choice{display:flex;margin:0 0 8px}'
			. '.mbaio-wrap textarea.mbaio-a11y-privacy{width:100%;max-width:none;min-height:220px;line-height:1.5}'
			. '.mbaio-a11y-sub{margin:18px 0 0;color:var(--mbaio-ink);font-size:14px;font-weight:600}.mbaio-a11y-shortcode{display:flex;flex-wrap:wrap;gap:8px;align-items:center;margin:12px 0}.mbaio-a11y-shortcode input{width:360px;max-width:100%;font-family:ui-monospace,SFMono-Regular,Menlo,monospace}'
			. '.mbaio-a11y-actions{display:flex;flex-wrap:wrap;gap:10px;align-items:center;margin-top:10px}'
			. '#mbaio-a11y-contrast-warning[hidden],#mbaio-a11y-white-warning[hidden]{display:none}'
			. '#mbaio-a11y-contrast-warning,#mbaio-a11y-white-warning{margin:10px 0 0;color:#ffb4a8}';
	}

	/**
	 * Zeile mit Zahlenfeld in Pixeln.
	 *
	 * @param string               $key      Schlüssel.
	 * @param string               $label    Beschriftung.
	 * @param string               $desc     Beschreibung.
	 * @param array<string, mixed> $settings Einstellungen.
	 */
	private static function number_row( string $key, string $label, string $desc, array $settings ): void {
		$limit = Accessibility_Module::LIMITS[ $key ];
		$id    = 'mbaio-a11y-' . str_replace( '_', '-', $key );
		?>
		<div class="mbaio-setting">
			<div class="mbaio-setting__text">
				<label class="mbaio-setting__label" for="<?php echo esc_attr( $id ); ?>"><?php echo esc_html( $label ); ?></label>
				<p class="mbaio-setting__desc" id="<?php echo esc_attr( $id ); ?>-desc">
					<?php
					echo esc_html( $desc ) . ' ';
					/* translators: 1: Minimum, 2: Maximum, 3: Standard */
					echo esc_html( sprintf( __( '(%1$d bis %2$d px, Standard: %3$d px)', 'mediabees-all-in-one' ), $limit[0], $limit[1], $limit[2] ) );
					?>
				</p>
			</div>
			<span class="mbaio-number">
				<input type="number" id="<?php echo esc_attr( $id ); ?>" name="<?php echo esc_attr( Accessibility_Module::SETTINGS_OPTION . '[' . $key . ']' ); ?>" value="<?php echo esc_attr( (string) $settings[ $key ] ); ?>" min="<?php echo esc_attr( (string) $limit[0] ); ?>" max="<?php echo esc_attr( (string) $limit[1] ); ?>" step="1" inputmode="numeric" required data-mbaio-a11y="<?php echo esc_attr( $key ); ?>" aria-describedby="<?php echo esc_attr( $id ); ?>-desc" />
				<span aria-hidden="true">px</span>
			</span>
		</div>
		<?php
	}

	/**
	 * Beschriftungen der Funktionen, nach Gruppen.
	 *
	 * @return array<string, array{label:string, items:array<string,string>}>
	 */
	private static function feature_groups(): array {
		return array(
			'read'        => array(
				'label' => __( 'Lesbarkeit', 'mediabees-all-in-one' ),
				'items' => array(
					'font_size'      => __( 'Schriftgröße', 'mediabees-all-in-one' ),
					'line_height'    => __( 'Zeilenabstand', 'mediabees-all-in-one' ),
					'letter_spacing' => __( 'Zeichenabstand', 'mediabees-all-in-one' ),
					'readable_font'  => __( 'Lesbare Schrift', 'mediabees-all-in-one' ),
					'align_left'     => __( 'Text linksbündig', 'mediabees-all-in-one' ),
				),
			),
			'contrast'    => array(
				'label' => __( 'Kontrast & Farben', 'mediabees-all-in-one' ),
				'items' => array(
					'contrast' => __( 'Hoher Kontrast, Dunkel, Hell, Graustufen, Farben umkehren', 'mediabees-all-in-one' ),
				),
			),
			'orientation' => array(
				'label' => __( 'Orientierung', 'mediabees-all-in-one' ),
				'items' => array(
					'links'          => __( 'Links hervorheben', 'mediabees-all-in-one' ),
					'headings'       => __( 'Überschriften hervorheben', 'mediabees-all-in-one' ),
					'reading_guide'  => __( 'Lesehilfe-Linie', 'mediabees-all-in-one' ),
					'reading_mask'   => __( 'Lesemaske', 'mediabees-all-in-one' ),
					'big_cursor'     => __( 'Großer Mauszeiger', 'mediabees-all-in-one' ),
					'page_structure' => __( 'Seitenübersicht (Sprungliste der Überschriften)', 'mediabees-all-in-one' ),
				),
			),
			'calm'        => array(
				'label' => __( 'Ruhe', 'mediabees-all-in-one' ),
				'items' => array(
					'stop_animations' => __( 'Animationen stoppen (auch Videos, Slider, Smooth Scroll, Lauftext)', 'mediabees-all-in-one' ),
					'hide_images'     => __( 'Bilder ausblenden', 'mediabees-all-in-one' ),
				),
			),
		);
	}

	/**
	 * Textbaustein für die Datenschutzerklärung.
	 */
	public static function privacy_text(): string {
		return Privacy_Text::plain();
	}

	/**
	 * Hinweis, wenn der Back-to-Top-Button in derselben Ecke sitzt.
	 *
	 * @param array<string, mixed> $settings Einstellungen.
	 */
	private static function overlap_notice( array $settings ): string {
		if ( ! class_exists( Back_To_Top_Module::class ) || ! Plugin::instance()->registry()->is_enabled( Back_To_Top_Module::ID ) ) {
			return '';
		}
		$btt = Back_To_Top_Module::settings();
		if ( 'bottom-' . $btt['position'] !== $settings['position'] ) {
			return '';
		}
		return 'left' === $btt['position']
			? __( 'Der „Back to Top“-Button sitzt ebenfalls links unten. Wähle eine andere Ecke oder einen größeren Abstand nach unten, damit sich die Buttons nicht überdecken.', 'mediabees-all-in-one' )
			: __( 'Der „Back to Top“-Button sitzt ebenfalls rechts unten. Wähle eine andere Ecke oder einen größeren Abstand nach unten, damit sich die Buttons nicht überdecken.', 'mediabees-all-in-one' );
	}

	/**
	 * Seite ausgeben.
	 */
	public function render(): void {
		if ( ! current_user_can( Admin_Dashboard::CAPABILITY ) ) {
			wp_die( esc_html__( 'Du hast keine Berechtigung für diese Seite.', 'mediabees-all-in-one' ), 403 );
		}

		$settings = Accessibility_Module::settings();
		$option   = Accessibility_Module::SETTINGS_OPTION;
		$bp       = Accessibility_Module::mobile_breakpoint();
		$bg       = Accessibility_Module::bg( $settings );
		$ratio    = Accessibility_Module::contrast( $bg, Accessibility_Module::fg( $settings ) );
		$on_white = Accessibility_Module::contrast( $bg, '#ffffff' );
		$overlap  = self::overlap_notice( $settings );

		Admin_Ui::page_start(
			__( 'Barrierefreiheit', 'mediabees-all-in-one' ),
			__( 'Ein Button auf der Website öffnet ein Menü, mit dem Besucher Schrift, Kontrast, Lesehilfen und Animationen an ihre Bedürfnisse anpassen. Alles läuft im Browser – ohne Cookies und ohne externe Dienste.', 'mediabees-all-in-one' )
		);
		Admin_Ui::notice( 'info', __( 'Wichtig: Das Widget ist eine Komfortfunktion und macht eine Website nicht automatisch barrierefrei im Sinne von BFSG/WCAG. Dafür müssen Inhalte und Aufbau stimmen – z. B. Alt-Texte, Überschriften-Reihenfolge, Kontraste und Tastaturbedienung.', 'mediabees-all-in-one' ) );
		?>
		<?php Admin_Ui::form_open(); ?>
			<?php settings_fields( self::GROUP ); ?>

			<?php Admin_Ui::card_start( 'mbaio-a11y-preview-card', __( 'Vorschau', 'mediabees-all-in-one' ), __( 'Zeigt Änderungen am Button sofort an – gespeichert wird erst mit „Einstellungen speichern“.', 'mediabees-all-in-one' ) ); ?>
				<div class="mbaio-a11y-preview" id="mbaio-a11y-preview" aria-hidden="true">
					<span class="mbaio-a11y-demo pos-<?php echo esc_attr( (string) $settings['position'] ); ?>" id="mbaio-a11y-demo" style="<?php echo esc_attr( Accessibility_Module::css_vars( $settings ) ); ?>">
						<?php echo Accessibility_Module::icon_svg(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Festes SVG. ?>
					</span>
				</div>
				<p class="mbaio-a11y-actions">
					<a class="button mbaio-button-ghost" href="<?php echo esc_url( home_url( '/' ) ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'Auf der Website ausprobieren', 'mediabees-all-in-one' ); ?><span class="screen-reader-text"> <?php esc_html_e( '(neuer Tab)', 'mediabees-all-in-one' ); ?></span></a>
				</p>
			<?php Admin_Ui::card_end(); ?>

			<?php Admin_Ui::card_start( 'mbaio-a11y-look', __( 'Button', 'mediabees-all-in-one' ) ); ?>
				<div class="mbaio-colors">
					<?php
					Admin_Ui::color_field(
						array(
							'id'    => 'mbaio-a11y-bg-color',
							'name'  => $option . '[bg_color]',
							'label' => __( 'Hintergrund', 'mediabees-all-in-one' ),
							'value' => (string) $settings['bg_color'],
							'attrs' => array( 'data-mbaio-a11y' => 'bg_color' ),
							'auto'  => Admin_Ui::elementor_auto( (string) $settings['bg_color'], Accessibility_Module::COLORS['bg_color'] ),
						)
					);
					Admin_Ui::color_field(
						array(
							'id'    => 'mbaio-a11y-icon-color',
							'name'  => $option . '[icon_color]',
							'label' => __( 'Symbol und Rand', 'mediabees-all-in-one' ),
							'value' => (string) $settings['icon_color'],
							'attrs' => array( 'data-mbaio-a11y' => 'icon_color' ),
							'auto'  => array(
								'on'    => '' === (string) $settings['icon_color'],
								'color' => \MediaBees\AIO\Elementor_Colors::readable_on( $bg ),
								'label' => __( 'Automatisch: gut lesbar auf dem Hintergrund', 'mediabees-all-in-one' ),
							),
						)
					);
					?>
				</div>
				<div role="status">
					<p class="mbaio-setting__desc" id="mbaio-a11y-contrast-warning" <?php echo $ratio >= 4.5 ? 'hidden' : ''; ?>>
						<?php esc_html_e( 'Achtung: Symbol und Hintergrund unterscheiden sich zu wenig (unter 4,5 : 1). In dieser Farbe steht auch die Überschrift des Menüs – sie wäre schlecht lesbar.', 'mediabees-all-in-one' ); ?>
					</p>
					<p class="mbaio-setting__desc" id="mbaio-a11y-white-warning" <?php echo $on_white >= 3 ? 'hidden' : ''; ?>>
						<?php esc_html_e( 'Achtung: Die Hintergrundfarbe ist sehr hell. Sie markiert im Menü auch die gewählten Einstellungen (auf Weiß) – dort wäre sie kaum zu erkennen (unter 3 : 1). Besser eine kräftigere Farbe wählen.', 'mediabees-all-in-one' ); ?>
					</p>
				</div>
				<?php self::number_row( 'size', __( 'Button-Größe', 'mediabees-all-in-one' ), __( 'Durchmesser des Kreises. Mindestens 44 px sind für Touch-Bedienung empfehlenswert.', 'mediabees-all-in-one' ), $settings ); ?>
			<?php Admin_Ui::card_end(); ?>

			<?php Admin_Ui::card_start( 'mbaio-a11y-position', __( 'Position', 'mediabees-all-in-one' ) ); ?>
				<?php if ( '' !== $overlap ) : ?>
					<?php Admin_Ui::notice( 'warning', $overlap ); ?>
				<?php endif; ?>
				<fieldset class="mbaio-field">
					<legend class="mbaio-setting__label"><?php esc_html_e( 'Ecke', 'mediabees-all-in-one' ); ?></legend>
					<div class="mbaio-choices">
						<?php
						$positions = array(
							'bottom-left'  => __( 'Links unten', 'mediabees-all-in-one' ),
							'bottom-right' => __( 'Rechts unten', 'mediabees-all-in-one' ),
							'middle-left'  => __( 'Links mittig', 'mediabees-all-in-one' ),
							'middle-right' => __( 'Rechts mittig', 'mediabees-all-in-one' ),
						);
						foreach ( $positions as $key => $label ) :
							?>
							<span class="mbaio-choice">
								<input type="radio" id="mbaio-a11y-pos-<?php echo esc_attr( $key ); ?>" name="<?php echo esc_attr( $option ); ?>[position]" value="<?php echo esc_attr( $key ); ?>" data-mbaio-a11y="position" <?php checked( $settings['position'], $key ); ?> />
								<label for="mbaio-a11y-pos-<?php echo esc_attr( $key ); ?>"><?php echo esc_html( $label ); ?></label>
							</span>
						<?php endforeach; ?>
					</div>
				</fieldset>
				<?php
				self::number_row( 'offset_x', __( 'Abstand zum seitlichen Rand', 'mediabees-all-in-one' ), __( 'Abstand vom linken bzw. rechten Fensterrand.', 'mediabees-all-in-one' ), $settings );
				self::number_row( 'offset_y', __( 'Abstand zum unteren Rand', 'mediabees-all-in-one' ), __( 'Abstand vom unteren Fensterrand (bei „mittig“ ohne Wirkung).', 'mediabees-all-in-one' ), $settings );
				Admin_Ui::toggle(
					array(
						'id'          => 'mbaio-a11y-hide-mobile',
						'name'        => $option . '[hide_mobile]',
						'label'       => __( 'Auf Smartphones ausblenden', 'mediabees-all-in-one' ),
						/* translators: %d: Pixel */
						'description' => sprintf( __( 'Bildschirmbreite bis %d px (wie Elementor).', 'mediabees-all-in-one' ), $bp ),
						'checked'     => $settings['hide_mobile'],
					)
				);
				Admin_Ui::toggle(
					array(
						'id'          => 'mbaio-a11y-hide-desktop',
						'name'        => $option . '[hide_desktop]',
						'label'       => __( 'Auf Tablets und Desktop ausblenden', 'mediabees-all-in-one' ),
						/* translators: %d: Pixel */
						'description' => sprintf( __( 'Bildschirmbreite ab %d px.', 'mediabees-all-in-one' ), $bp + 1 ),
						'checked'     => $settings['hide_desktop'],
					)
				);
				?>
			<?php Admin_Ui::card_end(); ?>

			<?php Admin_Ui::card_start( 'mbaio-a11y-features-card', __( 'Funktionen im Widget', 'mediabees-all-in-one' ), __( 'Ausgeschaltete Funktionen erscheinen nicht im Menü. Sind alle aus, wird kein Button angezeigt.', 'mediabees-all-in-one' ) ); ?>
				<div class="mbaio-a11y-features">
					<?php foreach ( self::feature_groups() as $group_key => $group ) : ?>
						<fieldset>
							<legend><?php echo esc_html( $group['label'] ); ?></legend>
							<?php foreach ( $group['items'] as $key => $label ) : ?>
								<span class="mbaio-choice">
									<input type="checkbox" id="mbaio-a11y-f-<?php echo esc_attr( $key ); ?>" name="<?php echo esc_attr( $option ); ?>[features][]" value="<?php echo esc_attr( $key ); ?>" <?php checked( in_array( $key, $settings['features'], true ) ); ?> />
									<label for="mbaio-a11y-f-<?php echo esc_attr( $key ); ?>"><?php echo esc_html( $label ); ?></label>
								</span>
							<?php endforeach; ?>
						</fieldset>
					<?php endforeach; ?>
				</div>
			<?php Admin_Ui::card_end(); ?>

			<?php Admin_Ui::card_start( 'mbaio-a11y-privacy-card', __( 'Datenschutz', 'mediabees-all-in-one' ), __( 'Keine Cookies, keine externen Dienste, keine Übertragung. Die Auswahl der Besucher wird nur in ihrem Browser gespeichert – nach unserem Verständnis ohne Einwilligung zulässig, weil sie für die gewünschte Funktion nötig ist (keine Rechtsberatung).', 'mediabees-all-in-one' ) ); ?>
				<h3 class="mbaio-a11y-sub"><?php esc_html_e( 'Shortcode für die Datenschutzerklärung', 'mediabees-all-in-one' ); ?></h3>
				<p class="mbaio-card__desc"><?php esc_html_e( 'Empfohlen: der Sammel-Shortcode. Er zeigt die Abschnitte aller eingeschalteten Module (Statistik, Barrierefreiheit) – ein Shortcode für alles. Einfach in die Datenschutzerklärung einfügen (Elementor: Shortcode-Widget).', 'mediabees-all-in-one' ); ?></p>
				<div class="mbaio-a11y-actions mbaio-a11y-shortcode">
					<label class="screen-reader-text" for="mbaio-a11y-shortcode-all"><?php esc_html_e( 'Sammel-Shortcode', 'mediabees-all-in-one' ); ?></label>
					<input type="text" id="mbaio-a11y-shortcode-all" class="mbaio-input code" readonly value="<?php echo esc_attr( '[' . \MediaBees\AIO\Privacy_Shortcode::SHORTCODE . ']' ); ?>" />
					<button type="button" class="button mbaio-button-ghost" data-mbaio-a11y-copy="mbaio-a11y-shortcode-all"><?php esc_html_e( 'Shortcode kopieren', 'mediabees-all-in-one' ); ?></button>
				</div>
				<p class="mbaio-card__desc"><?php esc_html_e( 'Nur dieser Abschnitt (funktioniert weiterhin). Ist das Modul Barrierefreiheit aus, zeigt der Shortcode nichts an.', 'mediabees-all-in-one' ); ?></p>
				<div class="mbaio-a11y-actions mbaio-a11y-shortcode">
					<label class="screen-reader-text" for="mbaio-a11y-shortcode"><?php esc_html_e( 'Shortcode', 'mediabees-all-in-one' ); ?></label>
					<input type="text" id="mbaio-a11y-shortcode" class="mbaio-input code" readonly value="<?php echo esc_attr( '[' . Privacy_Text::SHORTCODE . ']' ); ?>" />
					<button type="button" class="button mbaio-button-ghost" data-mbaio-a11y-copy="mbaio-a11y-shortcode"><?php esc_html_e( 'Shortcode kopieren', 'mediabees-all-in-one' ); ?></button>
				</div>
				<p class="mbaio-card__desc"><?php echo wp_kses( __( 'Überschrift ändern: <code>ueberschrift="h2"</code> (h2 bis h6, Standard h3) oder <code>ueberschrift="keine"</code>.', 'mediabees-all-in-one' ), array( 'code' => array() ) ); ?></p>
				<h3 class="mbaio-a11y-sub"><?php esc_html_e( 'Oder als Text', 'mediabees-all-in-one' ); ?></h3>
				<label class="screen-reader-text" for="mbaio-a11y-privacy-text"><?php esc_html_e( 'Textbaustein für die Datenschutzerklärung', 'mediabees-all-in-one' ); ?></label>
				<textarea id="mbaio-a11y-privacy-text" class="mbaio-textarea mbaio-a11y-privacy" readonly><?php echo esc_textarea( self::privacy_text() ); ?></textarea>
				<p class="mbaio-a11y-actions">
					<button type="button" class="button mbaio-button-ghost" data-mbaio-a11y-copy="mbaio-a11y-privacy-text"><?php esc_html_e( 'Text kopieren', 'mediabees-all-in-one' ); ?></button>
					<span class="screen-reader-text" id="mbaio-a11y-copy-status" role="status"></span>
				</p>
			<?php Admin_Ui::card_end(); ?>
		</form>
		<?php
		Admin_Ui::page_end();
	}
}
