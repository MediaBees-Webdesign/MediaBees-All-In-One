<?php
/**
 * Einstellungsseite des Moduls „Back to Top“ mit Live-Vorschau.
 *
 * @package MediaBees\AIO
 */

namespace MediaBees\AIO\Modules\Back_To_Top;

use MediaBees\AIO\Admin_Dashboard;
use MediaBees\AIO\Admin_Ui;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Back-to-Top-Einstellungen.
 */
final class Settings_Page {

	/**
	 * Seiten-Slug.
	 */
	public const SLUG = 'mbaio-back-to-top';

	/**
	 * Gruppe für die Settings API.
	 */
	private const GROUP = 'mbaio_back_to_top_group';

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
			__( 'Back to Top – MB All-In-One', 'mediabees-all-in-one' ),
			__( 'Back to Top', 'mediabees-all-in-one' ),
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
			Back_To_Top_Module::SETTINGS_OPTION,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( Back_To_Top_Module::class, 'sanitize_settings' ),
				'show_in_rest'      => false,
			)
		);
	}

	/**
	 * CSS des Buttons und Vorschau-Skript nur auf dieser Seite.
	 */
	public function enqueue(): void {
		$page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Nur Lesen.
		if ( self::SLUG !== $page ) {
			return;
		}
		wp_add_inline_style( 'mbaio-admin', Back_To_Top_Module::base_css() . self::admin_css() );
		Admin_Ui::enqueue_color_field();
		Admin_Ui::enqueue_media_field();
		wp_enqueue_script( 'mbaio-back-to-top-admin', MBAIO_URL . 'modules/back-to-top/assets/back-to-top-admin.js', array(), MBAIO_VERSION, true );
	}

	/**
	 * CSS der Einstellungsseite (Vorschau, Icon-Auswahl, Farbfelder).
	 */
	private static function admin_css(): string {
		return '.mbaio-btt-preview{position:relative;display:flex;align-items:flex-end;min-height:190px;margin-top:6px;border:1px solid var(--mbaio-border);border-radius:var(--mbaio-radius-sm);background:repeating-linear-gradient(135deg,#f4f4f5 0 14px,#ececee 14px 28px);overflow:hidden}'
			. '.mbaio-btt-preview.is-dark{background:repeating-linear-gradient(135deg,#1f2226 0 14px,#25292e 14px 28px)}'
			. '.mbaio-btt-preview .mbaio-btt{position:absolute;opacity:1;visibility:visible;transform:none;cursor:default}'
			. '.mbaio-btt-preview__bar{display:flex;flex-wrap:wrap;gap:8px 18px;align-items:center;margin-top:10px}'
			. '.mbaio-btt-preview__bar input[type=range]{width:12rem;accent-color:var(--mbaio-accent)}'
			. '.mbaio-icon-choices{clear:both;display:grid;grid-template-columns:repeat(auto-fill,minmax(112px,1fr));gap:10px;padding-top:6px}'
			. '.mbaio-icon-choice{position:relative}'
			. '.mbaio-icon-choice input{position:absolute;opacity:0;pointer-events:none}'
			. '.mbaio-icon-choice label{display:flex;flex-direction:column;gap:8px;align-items:center;padding:14px 8px;border:1px solid var(--mbaio-border-strong);border-radius:var(--mbaio-radius-sm);background:var(--mbaio-bg);color:var(--mbaio-ink);font-size:12px;text-align:center;cursor:pointer}'
			. '.mbaio-icon-choice label svg{width:26px;height:26px}'
			. '.mbaio-icon-choice input:checked + label{border-color:var(--mbaio-accent);box-shadow:inset 0 0 0 1px var(--mbaio-accent);color:var(--mbaio-accent)}'
			. '.mbaio-icon-choice input:focus-visible + label{box-shadow:var(--mbaio-focus)}';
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
		$limit = Back_To_Top_Module::LIMITS[ $key ];
		$id    = 'mbaio-btt-' . str_replace( '_', '-', $key );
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
				<input type="number" id="<?php echo esc_attr( $id ); ?>" name="<?php echo esc_attr( Back_To_Top_Module::SETTINGS_OPTION . '[' . $key . ']' ); ?>" value="<?php echo esc_attr( (string) $settings[ $key ] ); ?>" min="<?php echo esc_attr( (string) $limit[0] ); ?>" max="<?php echo esc_attr( (string) $limit[1] ); ?>" step="1" inputmode="numeric" required data-mbaio-btt="<?php echo esc_attr( $key ); ?>" aria-describedby="<?php echo esc_attr( $id ); ?>-desc" />
				<span aria-hidden="true">px</span>
			</span>
		</div>
		<?php
	}

	/**
	 * Seite ausgeben.
	 */
	public function render(): void {
		if ( ! current_user_can( Admin_Dashboard::CAPABILITY ) ) {
			wp_die( esc_html__( 'Du hast keine Berechtigung für diese Seite.', 'mediabees-all-in-one' ), 403 );
		}

		$settings = Back_To_Top_Module::settings();
		$option   = Back_To_Top_Module::SETTINGS_OPTION;
		$bp       = Back_To_Top_Module::breakpoints();

		Admin_Ui::page_start(
			__( 'Back to Top', 'mediabees-all-in-one' ),
			__( 'Runder Button, der nach dem Herunterscrollen erscheint und zurück nach oben führt. Sein Rahmen füllt sich beim Scrollen mit dem Lesefortschritt.', 'mediabees-all-in-one' )
		);
		?>
		<?php Admin_Ui::form_open(); ?>
			<?php settings_fields( self::GROUP ); ?>

			<?php Admin_Ui::card_start( 'mbaio-btt-preview-card', __( 'Vorschau', 'mediabees-all-in-one' ), __( 'Zeigt Änderungen sofort an – gespeichert wird erst mit „Einstellungen speichern“.', 'mediabees-all-in-one' ) ); ?>
				<div class="mbaio-btt-preview" id="mbaio-btt-preview" aria-hidden="true">
					<?php echo Back_To_Top_Module::button_html( $settings, '', 'mbaio-btt-demo' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- In button_html() escaped. ?>
				</div>
				<div class="mbaio-btt-preview__bar">
					<label for="mbaio-btt-demo-progress"><?php esc_html_e( 'Scroll-Fortschritt in der Vorschau', 'mediabees-all-in-one' ); ?></label>
					<input type="range" id="mbaio-btt-demo-progress" min="0" max="100" value="60" />
					<span class="mbaio-choice">
						<input type="checkbox" id="mbaio-btt-demo-dark" />
						<label for="mbaio-btt-demo-dark"><?php esc_html_e( 'Dunkler Hintergrund', 'mediabees-all-in-one' ); ?></label>
					</span>
				</div>
			<?php Admin_Ui::card_end(); ?>

			<?php Admin_Ui::card_start( 'mbaio-btt-look', __( 'Darstellung', 'mediabees-all-in-one' ) ); ?>
				<fieldset class="mbaio-field">
					<legend class="mbaio-setting__label"><?php esc_html_e( 'Pfeil-Stil', 'mediabees-all-in-one' ); ?></legend>
					<div class="mbaio-icon-choices">
						<?php foreach ( Back_To_Top_Module::icon_labels() as $key => $label ) : ?>
							<span class="mbaio-icon-choice">
								<input type="radio" id="mbaio-btt-icon-<?php echo esc_attr( $key ); ?>" name="<?php echo esc_attr( $option ); ?>[icon]" value="<?php echo esc_attr( $key ); ?>" data-mbaio-btt="icon" <?php checked( $settings['icon'], $key ); ?> />
								<label for="mbaio-btt-icon-<?php echo esc_attr( $key ); ?>">
									<?php echo Back_To_Top_Module::icon_svg( $key ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Feste Liste. ?>
									<?php echo esc_html( $label ); ?>
								</label>
							</span>
						<?php endforeach; ?>
						<span class="mbaio-icon-choice">
							<input type="radio" id="mbaio-btt-icon-custom" name="<?php echo esc_attr( $option ); ?>[icon]" value="custom" data-mbaio-btt="icon" <?php checked( $settings['icon'], 'custom' ); ?> aria-controls="mbaio-btt-custom" />
							<label for="mbaio-btt-icon-custom">
								<svg class="mbaio-btt__icon" viewBox="0 0 24 24" width="24" height="24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><rect x="4" y="4" width="16" height="16" rx="3"/><path d="M8 15l3-3 2 2 3-3"/></svg>
								<?php esc_html_e( 'Eigenes Icon', 'mediabees-all-in-one' ); ?>
							</label>
						</span>
					</div>
				</fieldset>
				<div id="mbaio-btt-custom" class="mbaio-suboptions" <?php echo 'custom' === $settings['icon'] ? '' : 'hidden'; ?>>
					<?php
					Admin_Ui::image_field(
						array(
							'id'          => 'mbaio-btt-custom-icon',
							'name'        => $option . '[custom_icon]',
							'label'       => __( 'Eigenes Icon (SVG)', 'mediabees-all-in-one' ),
							'description' => __( 'Bild aus der Mediathek, am besten ein quadratisches SVG. Für SVG-Dateien muss unter Medien „SVG-Upload“ an sein. Ohne Bild wird der Standard-Pfeil gezeigt.', 'mediabees-all-in-one' ),
							'value'       => (int) $settings['custom_icon'],
						)
					);
					Admin_Ui::toggle(
						array(
							'id'          => 'mbaio-btt-custom-keep',
							'name'        => $option . '[custom_keep_colors]',
							'label'       => __( 'Originalfarben des SVG behalten', 'mediabees-all-in-one' ),
							'description' => __( 'Aus: Das Icon erscheint einfarbig in der Icon-Farbe (z. B. Elementor Primär). An: Das Bild bleibt so bunt, wie es ist – praktisch für mehrfarbige Icons.', 'mediabees-all-in-one' ),
							'checked'     => (bool) $settings['custom_keep_colors'],
						)
					);
					?>
				</div>
				<?php
				self::number_row( 'size', __( 'Button-Größe', 'mediabees-all-in-one' ), __( 'Durchmesser des Kreises.', 'mediabees-all-in-one' ), $settings );
				self::number_row( 'ring_width', __( 'Ringstärke', 'mediabees-all-in-one' ), __( 'Stärke von Rahmen und Fortschrittsanzeige.', 'mediabees-all-in-one' ), $settings );
				?>
			<?php Admin_Ui::card_end(); ?>

			<?php Admin_Ui::card_start( 'mbaio-btt-colors', __( 'Farben', 'mediabees-all-in-one' ) ); ?>
				<div class="mbaio-colors">
					<?php
					$colors = array(
						'icon_color'     => __( 'Icon', 'mediabees-all-in-one' ),
						'bg_color'       => __( 'Hintergrund', 'mediabees-all-in-one' ),
						'border_color'   => __( 'Rahmen', 'mediabees-all-in-one' ),
						'progress_color' => __( 'Fortschritt', 'mediabees-all-in-one' ),
					);
					foreach ( $colors as $key => $label ) :
						$id = 'mbaio-btt-' . str_replace( '_', '-', $key );
						?>
						<?php
						$auto = isset( Back_To_Top_Module::AUTO_COLORS[ $key ] ) ? Admin_Ui::elementor_auto( (string) $settings[ $key ], Back_To_Top_Module::AUTO_COLORS[ $key ] ) : null;
						Admin_Ui::color_field(
							array(
								'id'    => $id,
								'name'  => $option . '[' . $key . ']',
								'label' => $label,
								'value' => (string) $settings[ $key ],
								'attrs' => array( 'data-mbaio-btt' => $key ),
								'auto'  => $auto,
							)
						);
						?>
					<?php endforeach; ?>
				</div>
			<?php Admin_Ui::card_end(); ?>

			<?php Admin_Ui::card_start( 'mbaio-btt-position', __( 'Position und Verhalten', 'mediabees-all-in-one' ) ); ?>
				<fieldset class="mbaio-field">
					<legend class="mbaio-setting__label"><?php esc_html_e( 'Position', 'mediabees-all-in-one' ); ?></legend>
					<div class="mbaio-choices">
						<span class="mbaio-choice">
							<input type="radio" id="mbaio-btt-pos-right" name="<?php echo esc_attr( $option ); ?>[position]" value="right" data-mbaio-btt="position" <?php checked( 'right', $settings['position'] ); ?> />
							<label for="mbaio-btt-pos-right"><?php esc_html_e( 'Rechts unten', 'mediabees-all-in-one' ); ?></label>
						</span>
						<span class="mbaio-choice">
							<input type="radio" id="mbaio-btt-pos-left" name="<?php echo esc_attr( $option ); ?>[position]" value="left" data-mbaio-btt="position" <?php checked( 'left', $settings['position'] ); ?> />
							<label for="mbaio-btt-pos-left"><?php esc_html_e( 'Links unten', 'mediabees-all-in-one' ); ?></label>
						</span>
					</div>
				</fieldset>
				<?php
				self::number_row( 'offset_y', __( 'Abstand zum unteren Rand', 'mediabees-all-in-one' ), __( 'Abstand vom unteren Fensterrand.', 'mediabees-all-in-one' ), $settings );
				self::number_row( 'offset_x', __( 'Abstand zum seitlichen Rand', 'mediabees-all-in-one' ), __( 'Abstand vom linken bzw. rechten Fensterrand.', 'mediabees-all-in-one' ), $settings );
				self::number_row( 'show_after', __( 'Einblenden ab', 'mediabees-all-in-one' ), __( 'So weit muss von oben gescrollt werden, bis der Button erscheint.', 'mediabees-all-in-one' ), $settings );
				?>
			<?php Admin_Ui::card_end(); ?>

			<?php Admin_Ui::card_start( 'mbaio-btt-responsive', __( 'Responsive', 'mediabees-all-in-one' ) ); ?>
				<?php
				Admin_Ui::toggle(
					array(
						'id'          => 'mbaio-btt-hide-tablet',
						'name'        => $option . '[hide_tablet]',
						'label'       => __( 'Auf Tablets ausblenden', 'mediabees-all-in-one' ),
						/* translators: 1: von, 2: bis (Pixel) */
						'description' => sprintf( __( 'Bildschirmbreite %1$d bis %2$d px (wie Elementor).', 'mediabees-all-in-one' ), $bp['mobile'] + 1, $bp['tablet'] ),
						'checked'     => $settings['hide_tablet'],
					)
				);
				Admin_Ui::toggle(
					array(
						'id'          => 'mbaio-btt-hide-mobile',
						'name'        => $option . '[hide_mobile]',
						'label'       => __( 'Auf Smartphones ausblenden', 'mediabees-all-in-one' ),
						/* translators: %d: Pixel */
						'description' => sprintf( __( 'Bildschirmbreite bis %d px (wie Elementor).', 'mediabees-all-in-one' ), $bp['mobile'] ),
						'checked'     => $settings['hide_mobile'],
					)
				);
				?>
			<?php Admin_Ui::card_end(); ?>
		</form>
		<?php
		$icons = array_map( array( Back_To_Top_Module::class, 'icon_svg' ), array_combine( array_keys( Back_To_Top_Module::ICONS ), array_keys( Back_To_Top_Module::ICONS ) ) );
		$url   = Back_To_Top_Module::custom_icon_url( (int) $settings['custom_icon'] );
		?>
		<script type="application/json" id="mbaio-btt-icons"><?php echo wp_json_encode( $icons, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT ); ?></script>
		<script type="application/json" id="mbaio-btt-custom-url"><?php echo wp_json_encode( $url, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT ); ?></script>
		<?php
		Admin_Ui::page_end();
	}
}
