<?php
/**
 * Einstellungsseite des Moduls „Optimierungen“.
 *
 * @package MediaBees\AIO
 */

namespace MediaBees\AIO\Modules\Enhancements;

use MediaBees\AIO\Admin_Dashboard;
use MediaBees\AIO\Admin_Ui;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Optimierungen-Einstellungen.
 */
final class Settings_Page {

	/**
	 * Seiten-Slug.
	 */
	public const SLUG = 'mbaio-enhancements';

	/**
	 * Gruppe für die Settings API.
	 */
	private const GROUP = 'mbaio_enhancements_group';

	/**
	 * Hooks registrieren.
	 */
	public function register(): void {
		add_action( 'admin_menu', array( $this, 'add_page' ), 20 );
		add_action( 'admin_init', array( $this, 'register_setting' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue' ), 20 );
	}

	/**
	 * Skript für den Menü-Editor (Drag & Drop über jQuery UI Sortable aus WordPress).
	 */
	public function enqueue(): void {
		$page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Nur Lesen.
		if ( self::SLUG !== $page ) {
			return;
		}
		wp_add_inline_style(
			'mbaio-admin',
			'.mbaio-login-logo{display:flex;flex-wrap:wrap;align-items:center;gap:8px 20px;padding:4px 0 0}'
			. '.mbaio-login-logo__preview{display:flex;align-items:center;justify-content:center;width:160px;height:72px;padding:8px;border:1px solid var(--mbaio-border);border-radius:var(--mbaio-radius-sm);background:#f0f0f1}'
			. '.mbaio-login-logo__preview img{max-width:100%;max-height:100%;width:auto;height:auto}'
			. '.mbaio-login-logo__text{flex:1 1 280px}'
			. '.mbaio-login-logo__text .mbaio-setting__desc{margin:0 0 4px}'
			. '.mbaio-login-color{padding:4px 0 6px}'
			. '.mbaio-login-color .mbaio-setting__desc{margin:8px 0 0}'
		);
		Admin_Ui::enqueue_color_field();
		wp_enqueue_script( 'mbaio-menu-editor', MBAIO_URL . 'modules/enhancements/assets/menu-editor.js', array( 'jquery', 'jquery-ui-sortable', 'jquery-touch-punch' ), MBAIO_VERSION, true );
		wp_add_inline_script(
			'mbaio-menu-editor',
			'window.mbaioMenuEditor = ' . wp_json_encode(
				array(
					/* translators: 1: Name, 2: Position, 3: Anzahl */
					'moved'   => __( '„%1$s“ ist jetzt an Position %2$d von %3$d.', 'mediabees-all-in-one' ),
					/* translators: %s: Name */
					'top'     => __( '„%s“ ist bereits ganz oben.', 'mediabees-all-in-one' ),
					/* translators: %s: Name */
					'bottom'  => __( '„%s“ ist bereits ganz unten.', 'mediabees-all-in-one' ),
					'confirm' => __( 'Alle Anpassungen am Admin-Menü zurücksetzen?', 'mediabees-all-in-one' ),
					'added'   => __( 'Trennlinie am Ende der Liste hinzugefügt. Mit den Pfeil-Buttons an die gewünschte Stelle schieben.', 'mediabees-all-in-one' ),
					'removed' => __( 'Trennlinie entfernt.', 'mediabees-all-in-one' ),
					'max'     => __( 'Mehr Trennlinien sind nicht möglich.', 'mediabees-all-in-one' ),
					'sep'     => __( 'Trennlinie', 'mediabees-all-in-one' ),
					/* translators: %s: Überschrift */
					'sepNamed' => __( 'Trennlinie „%s“', 'mediabees-all-in-one' ),
				),
				JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT
			) . ';',
			'before'
		);
	}

	/**
	 * Untermenüpunkt.
	 */
	public function add_page(): void {
		add_submenu_page(
			Admin_Dashboard::HIDDEN_PARENT,
			__( 'Optimierungen – MB All-In-One', 'mediabees-all-in-one' ),
			__( 'Optimierungen', 'mediabees-all-in-one' ),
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
			Admin_Bar_Cleanup::OPTION,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( Admin_Bar_Cleanup::class, 'sanitize' ),
				'show_in_rest'      => false,
			)
		);
		register_setting(
			self::GROUP,
			Dashboard_Widgets::OPTION,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( Dashboard_Widgets::class, 'sanitize' ),
				'show_in_rest'      => false,
			)
		);
		register_setting(
			self::GROUP,
			Admin_Menu::OPTION,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( Admin_Menu::class, 'sanitize' ),
				'show_in_rest'      => false,
			)
		);

		register_setting(
			self::GROUP,
			Enhancements_Module::SETTINGS_OPTION,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( Enhancements_Module::class, 'sanitize_settings' ),
				'show_in_rest'      => false,
			)
		);
	}

	/**
	 * Seite ausgeben.
	 */
	public function render(): void {
		if ( ! current_user_can( Admin_Dashboard::CAPABILITY ) ) {
			wp_die( esc_html__( 'Du hast keine Berechtigung für diese Seite.', 'mediabees-all-in-one' ), 403 );
		}

		$settings = Enhancements_Module::settings();
		$option   = Enhancements_Module::SETTINGS_OPTION;

		Admin_Ui::page_start(
			__( 'Optimierungen', 'mediabees-all-in-one' ),
			__( 'Jede Funktion lässt sich einzeln ein- und ausschalten. Beim Ausschalten ist alles sofort wieder wie vorher.', 'mediabees-all-in-one' )
		);
		?>
		<?php Admin_Ui::form_open(); ?>
			<?php settings_fields( self::GROUP ); ?>
			<?php // Standard-Button für die Enter-Taste: speichert (statt „Zurücksetzen“ auszulösen). ?>
			<button type="submit" name="submit" class="mbaio-default-submit" tabindex="-1" aria-hidden="true"><?php esc_html_e( 'Änderungen speichern', 'mediabees-all-in-one' ); ?></button>

			<?php $this->render_menu_editor( $settings, $option ); ?>

			<?php Admin_Ui::card_start( 'mbaio-enh-editor', __( 'Editor', 'mediabees-all-in-one' ) ); ?>
				<?php
				Admin_Ui::toggle(
					array(
						'id'          => 'mbaio-enh-classic-editor',
						'name'        => $option . '[classic_editor]',
						'label'       => __( 'Block-Editor (Gutenberg) deaktivieren', 'mediabees-all-in-one' ),
						'description' => __( 'Seiten, Beiträge und alle anderen Inhalte werden im klassischen Editor bearbeitet. Elementor funktioniert weiterhin über den Button „Mit Elementor bearbeiten“.', 'mediabees-all-in-one' ),
						'checked'     => $settings['classic_editor'],
					)
				);
				$other = Classic_Editor::other_plugin();
				if ( $settings['classic_editor'] && null !== $other ) {
					/* translators: %s: Plugin-Name */
					Admin_Ui::notice( 'info', sprintf( __( 'Das Plugin „%s“ ist ebenfalls aktiv. Es stört nicht, wird aber nicht mehr gebraucht und kann deaktiviert werden.', 'mediabees-all-in-one' ), $other ) );
				}
				?>
				<fieldset class="mbaio-suboptions" aria-describedby="mbaio-enh-classic-editor-desc">
					<legend class="screen-reader-text"><?php esc_html_e( 'Optionen für den klassischen Editor', 'mediabees-all-in-one' ); ?></legend>
					<span class="mbaio-choice">
						<input type="checkbox" id="mbaio-enh-ce-widgets" name="<?php echo esc_attr( $option ); ?>[classic_widgets]" value="1" aria-describedby="mbaio-enh-ce-widgets-desc" <?php checked( $settings['classic_widgets'] ); ?> />
						<label for="mbaio-enh-ce-widgets"><?php esc_html_e( 'Klassische Widgets verwenden', 'mediabees-all-in-one' ); ?></label>
					</span>
					<p class="mbaio-setting__desc mbaio-suboptions__desc" id="mbaio-enh-ce-widgets-desc"><?php esc_html_e( 'Ersetzt den Block-Editor unter Design → Widgets durch die klassische Widget-Verwaltung.', 'mediabees-all-in-one' ); ?></p>
					<span class="mbaio-choice">
						<input type="checkbox" id="mbaio-enh-ce-styles" name="<?php echo esc_attr( $option ); ?>[remove_block_styles]" value="1" aria-describedby="mbaio-enh-ce-styles-desc" <?php checked( $settings['remove_block_styles'] ); ?> />
						<label for="mbaio-enh-ce-styles"><?php esc_html_e( 'CSS des Block-Editors im Frontend nicht laden', 'mediabees-all-in-one' ); ?></label>
					</span>
					<p class="mbaio-setting__desc mbaio-suboptions__desc" id="mbaio-enh-ce-styles-desc"><?php esc_html_e( 'Spart Ladezeit, wenn die Website komplett mit Elementor oder dem klassischen Editor gebaut ist. Nicht aktivieren, wenn ältere Inhalte noch mit Blöcken erstellt wurden – deren Darstellung kann sich sonst ändern.', 'mediabees-all-in-one' ); ?></p>
				</fieldset>
			<?php Admin_Ui::card_end(); ?>

			<?php Admin_Ui::card_start( 'mbaio-enh-content', __( 'Inhalte', 'mediabees-all-in-one' ) ); ?>
				<?php
				Admin_Ui::toggle(
					array(
						'id'          => 'mbaio-enh-duplicate',
						'name'        => $option . '[duplicate]',
						'label'       => __( 'Seiten und Beiträge duplizieren', 'mediabees-all-in-one' ),
						'description' => __( 'Fügt in den Listen den Link „Duplizieren“ und eine Mehrfachaktion hinzu. Die Kopie ist ein Entwurf mit allen Inhalten, Elementor-Layout, Beitragsbild, Kategorien und SEO-Angaben.', 'mediabees-all-in-one' ),
						'checked'     => $settings['duplicate'],
					)
				);
				Admin_Ui::toggle(
					array(
						'id'          => 'mbaio-enh-duplicate-menus',
						'name'        => $option . '[duplicate_menus]',
						'label'       => __( 'Menüs duplizieren', 'mediabees-all-in-one' ),
						'description' => __( 'Fügt unter Design → Menüs den Knopf „Menü duplizieren“ hinzu. Die Kopie enthält alle Einträge mit Unterpunkten und Einstellungen, ist aber noch keinem Menü-Bereich zugeordnet. Kopien bleiben erhalten, auch wenn die Funktion wieder ausgeschaltet wird.', 'mediabees-all-in-one' ),
						'checked'     => $settings['duplicate_menus'],
					)
				);
				?>
			<?php Admin_Ui::card_end(); ?>

			<?php Admin_Ui::card_start( 'mbaio-enh-disable', __( 'Deaktivieren', 'mediabees-all-in-one' ) ); ?>
				<?php
				Admin_Ui::toggle(
					array(
						'id'          => 'mbaio-enh-comments',
						'name'        => $option . '[disable_comments]',
						'label'       => __( 'Kommentare vollständig deaktivieren', 'mediabees-all-in-one' ),
						'description' => __( 'Schließt Kommentare und Pingbacks überall, blendet vorhandene Kommentare aus und entfernt den Menüpunkt „Kommentare“, die Diskussions-Einstellungen sowie die Kommentar-Schnittstellen. Vorhandene Kommentare werden nicht gelöscht.', 'mediabees-all-in-one' ),
						'checked'     => $settings['disable_comments'],
					)
				);
				Admin_Ui::toggle(
					array(
						'id'          => 'mbaio-enh-gravatar',
						'name'        => $option . '[disable_gravatar]',
						'label'       => __( 'Gravatar deaktivieren', 'mediabees-all-in-one' ),
						'description' => __( 'Profilbilder werden nicht mehr von gravatar.com geladen, stattdessen erscheint ein neutrales Standardbild. Gut für den Datenschutz (DSGVO).', 'mediabees-all-in-one' ),
						'checked'     => $settings['disable_gravatar'],
					)
				);
				Admin_Ui::toggle(
					array(
						'id'          => 'mbaio-enh-update-mails',
						'name'        => $option . '[mute_update_mails]',
						'label'       => __( 'Update-Mails abschalten', 'mediabees-all-in-one' ),
						'description' => __( 'Keine E-Mails mehr an die Admin-Adresse, wenn Plugins, Themes oder WordPress automatisch aktualisiert wurden oder ein WordPress-Update bereitsteht. Fehlgeschlagene Updates werden weiter gemeldet.', 'mediabees-all-in-one' ),
						'checked'     => $settings['mute_update_mails'],
					)
				);
				?>
			<?php Admin_Ui::card_end(); ?>

			<?php Admin_Ui::card_start( 'mbaio-enh-speed', __( 'Ladezeit im Frontend', 'mediabees-all-in-one' ), __( 'Kleine Dateien, die Besucher nicht brauchen, gar nicht erst laden.', 'mediabees-all-in-one' ) ); ?>
				<?php
				Admin_Ui::toggle(
					array(
						'id'          => 'mbaio-enh-emojis',
						'name'        => $option . '[disable_emojis]',
						'label'       => __( 'WordPress-Emojis deaktivieren', 'mediabees-all-in-one' ),
						'description' => __( 'Entfernt das Emoji-Skript und die Verbindung zu s.w.org. Emojis werden weiterhin angezeigt, dann vom Browser selbst. Spart Ladezeit.', 'mediabees-all-in-one' ),
						'checked'     => $settings['disable_emojis'],
					)
				);
				Admin_Ui::toggle(
					array(
						'id'          => 'mbaio-enh-jquery-migrate',
						'name'        => $option . '[remove_jquery_migrate]',
						'label'       => __( 'jQuery Migrate nicht laden', 'mediabees-all-in-one' ),
						'description' => __( 'Lässt die Übergangshilfe für sehr alten jQuery-Code weg (etwa 13 KB weniger, die den Seitenaufbau aufhalten). Elementor braucht sie nicht, ältere Zusatz-Plugins manchmal schon. Backend, Anmeldeseite und Elementor-Editor bleiben unberührt. Vorher prüfen: Auf einer Testkopie in der wp-config.php „SCRIPT_DEBUG“ einschalten, einige Seiten durchklicken und in der Browser-Konsole (F12) nach Warnungen mit „JQMIGRATE“ schauen. Gibt es keine (außer „Migrate is installed“), kann der Schalter an. Nach dem Einschalten Menü, Slider, Formulare und Popups kurz testen.', 'mediabees-all-in-one' ),
						'checked'     => $settings['remove_jquery_migrate'],
					)
				);
				?>
			<?php Admin_Ui::card_end(); ?>

			<?php Admin_Ui::card_start( 'mbaio-enh-admin', __( 'Admin-Bereich', 'mediabees-all-in-one' ) ); ?>
				<?php
				Admin_Ui::toggle(
					array(
						'id'          => 'mbaio-enh-search-status',
						'name'        => $option . '[search_status]',
						'label'       => __( 'Status der Suchmaschinensichtbarkeit anzeigen', 'mediabees-all-in-one' ),
						'description' => __( 'Zeigt in der Werkzeugleiste oben einen gelben Hinweis „Suchmaschinen blockiert“, solange unter Einstellungen → Lesen „Suchmaschinen davon abhalten, diese Website zu indexieren“ aktiviert ist. So wird das nach dem Livegang nicht vergessen.', 'mediabees-all-in-one' ),
						'checked'     => $settings['search_status'],
					)
				);
				Admin_Ui::toggle(
					array(
						'id'          => 'mbaio-enh-admin-bar',
						'name'        => $option . '[admin_bar]',
						'label'       => __( 'Admin-Bar aufräumen', 'mediabees-all-in-one' ),
						'description' => __( 'Entfernt die ausgewählten Elemente aus der Werkzeugleiste oben – im Admin-Bereich und im Frontend, für alle Benutzer.', 'mediabees-all-in-one' ),
						'checked'     => $settings['admin_bar'],
					)
				);
				$bar = Admin_Bar_Cleanup::config();
				?>
				<fieldset class="mbaio-suboptions" aria-describedby="mbaio-enh-admin-bar-desc">
					<legend class="screen-reader-text"><?php esc_html_e( 'Elemente der Admin-Bar', 'mediabees-all-in-one' ); ?></legend>
					<?php foreach ( Admin_Bar_Cleanup::items() as $key => $label ) : ?>
						<span class="mbaio-choice">
							<input type="checkbox" id="mbaio-bar-<?php echo esc_attr( $key ); ?>" name="<?php echo esc_attr( Admin_Bar_Cleanup::OPTION ); ?>[<?php echo esc_attr( $key ); ?>]" value="1" <?php checked( $bar[ $key ] ); ?> />
							<label for="mbaio-bar-<?php echo esc_attr( $key ); ?>"><?php echo esc_html( $label ); ?></label>
						</span>
					<?php endforeach; ?>
				</fieldset>
				<?php
				Admin_Ui::toggle(
					array(
						'id'          => 'mbaio-enh-last-login',
						'name'        => $option . '[last_login]',
						'label'       => __( 'Spalte „Letzte Anmeldung“', 'mediabees-all-in-one' ),
						'description' => __( 'Zeigt in der Benutzerliste, wann sich jeder Benutzer zuletzt angemeldet hat – sortierbar. Gezählt wird ab dem Einschalten; ist das Aktivitätsprotokoll an, wird die letzte dort erfasste Anmeldung übernommen.', 'mediabees-all-in-one' ),
						'checked'     => $settings['last_login'],
					)
				);
				Admin_Ui::toggle(
					array(
						'id'          => 'mbaio-enh-admin-footer',
						'name'        => $option . '[admin_footer]',
						'label'       => __( 'Fußzeile im Admin-Bereich ausblenden', 'mediabees-all-in-one' ),
						'description' => __( 'Entfernt unten im Admin-Bereich „Danke für dein Vertrauen in WordPress.“ und die WordPress-Versionsnummer – für alle Benutzer.', 'mediabees-all-in-one' ),
						'checked'     => $settings['admin_footer'],
					)
				);
				?>
			<?php Admin_Ui::card_end(); ?>

			<?php $this->render_dashboard( $settings, $option ); ?>

			<?php Admin_Ui::card_start( 'mbaio-enh-login', __( 'Anmeldeseite', 'mediabees-all-in-one' ) ); ?>
				<?php
				Admin_Ui::toggle(
					array(
						'id'          => 'mbaio-enh-login-branding',
						'name'        => $option . '[login_branding]',
						'label'       => __( 'Website-Identität auf der Anmeldeseite', 'mediabees-all-in-one' ),
						'description' => __( 'Zeigt auf der Anmeldeseite das Logo der Website statt des WordPress-Logos; ein Klick darauf führt zur Startseite statt zu wordpress.org. Ohne Logo wird das Website-Icon verwendet, ohne beides der Name der Website.', 'mediabees-all-in-one' ),
						'checked'     => $settings['login_branding'],
					)
				);
				$logo      = Login_Branding::logo();
				$customize = admin_url( 'customize.php?autofocus[section]=title_tagline' );
				?>
				<div class="mbaio-login-logo">
					<?php if ( null !== $logo ) : ?>
						<span class="mbaio-login-logo__preview"><?php echo wp_get_attachment_image( $logo['id'], 'medium', false, array( 'alt' => '' ) ); ?></span>
					<?php endif; ?>
					<div class="mbaio-login-logo__text">
					<?php if ( null !== $logo ) : ?>
						<p class="mbaio-setting__desc">
							<?php echo esc_html( 'logo' === $logo['source'] ? __( 'Verwendet wird das Website-Logo.', 'mediabees-all-in-one' ) : __( 'Kein Website-Logo hinterlegt – verwendet wird das Website-Icon.', 'mediabees-all-in-one' ) ); ?>
							<a class="mbaio-link" href="<?php echo esc_url( $customize ); ?>"><?php esc_html_e( 'Logo ändern', 'mediabees-all-in-one' ); ?></a>
						</p>
					<?php else : ?>
						<p class="mbaio-setting__desc">
							<?php esc_html_e( 'Noch kein Logo hinterlegt – angezeigt wird der Name der Website.', 'mediabees-all-in-one' ); ?>
							<a class="mbaio-link" href="<?php echo esc_url( $customize ); ?>"><?php esc_html_e( 'Logo festlegen', 'mediabees-all-in-one' ); ?></a>
						</p>
					<?php endif; ?>
					<p class="mbaio-setting__desc"><?php esc_html_e( 'Mit Elementor: Website-Einstellungen → Website-Identität. Ohne Elementor: Design → Customizer → Website-Identität.', 'mediabees-all-in-one' ); ?></p>
					</div>
				</div>
				<?php
				Admin_Ui::toggle(
					array(
						'id'          => 'mbaio-enh-login-modern',
						'name'        => $option . '[login_modern]',
						'label'       => __( 'Modernes Login-Design', 'mediabees-all-in-one' ),
						'description' => __( 'Helle Karte mit Logo, großen Feldern, Schalter „Angemeldet bleiben“ und Knopf in der Markenfarbe. Die Sprachauswahl unter dem Formular wird ausgeblendet.', 'mediabees-all-in-one' ),
						'checked'     => $settings['login_modern'],
					)
				);
				?>
				<div class="mbaio-login-color">
					<?php
					Admin_Ui::color_field(
						array(
							'id'    => 'mbaio-enh-login-color',
							'name'  => $option . '[login_color]',
							'label' => __( 'Markenfarbe', 'mediabees-all-in-one' ),
							'value' => (string) $settings['login_color'],
							'auto'  => Admin_Ui::elementor_auto( (string) $settings['login_color'], Enhancements_Module::LOGIN_COLOR_FALLBACK ),
						)
					);
					?>
					<p class="mbaio-setting__desc">
						<?php esc_html_e( 'Für Knopf, Schalter, Farbkante und Hintergrund. Die Schrift auf dem Knopf wird automatisch hell oder dunkel, damit sie gut lesbar bleibt.', 'mediabees-all-in-one' ); ?>
						<a class="mbaio-link" href="<?php echo esc_url( wp_login_url() ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'Anmeldeseite ansehen', 'mediabees-all-in-one' ); ?><span class="screen-reader-text"> <?php esc_html_e( '(öffnet in neuem Tab)', 'mediabees-all-in-one' ); ?></span></a>
					</p>
				</div>
			<?php Admin_Ui::card_end(); ?>

			<?php $this->render_maintenance( $settings, $option ); ?>

		</form>
		<?php
		Admin_Ui::page_end();
	}

	/**
	 * Karte „Wartungsseite bei Updates“.
	 *
	 * @param array<string, bool|string> $settings Moduleinstellungen.
	 * @param string                     $option   Name der Moduloption.
	 */
	private function render_maintenance( array $settings, string $option ): void {
		// Datei auf den aktuellen Stand bringen, damit der Hinweis stimmt.
		Maintenance_Page::sync_now();
		$reason = Maintenance_Page::unavailable_reason();
		Admin_Ui::card_start(
			'mbaio-enh-maintenance',
			__( 'Wartungsseite bei Updates', 'mediabees-all-in-one' ),
			__( 'Während WordPress, Plugins oder Themes aktualisiert werden, zeigt WordPress Besuchern kurz eine Wartungsmeldung – ohne diese Funktion nur auf Englisch („Briefly unavailable for scheduled maintenance“).', 'mediabees-all-in-one' )
		);
		Admin_Ui::toggle(
			array(
				'id'          => 'mbaio-enh-maintenance-page',
				'name'        => $option . '[maintenance_page]',
				'label'       => __( 'Eigene Wartungsseite anzeigen', 'mediabees-all-in-one' ),
				'description' => __( 'Deutsche Seite im Design der Anmeldeseite mit Logo und Markenfarbe. Sie meldet Suchmaschinen „gleich wieder da“ und lädt sich automatisch neu, sobald das Update fertig ist. Technisch: die Datei wp-content/maintenance.php, die beim Ausschalten wieder entfernt wird.', 'mediabees-all-in-one' ),
				'checked'     => ! empty( $settings['maintenance_page'] ),
			)
		);
		Admin_Ui::text_field(
			array(
				'id'          => 'mbaio-enh-maintenance-heading',
				'name'        => $option . '[maintenance_title]',
				'label'       => __( 'Überschrift', 'mediabees-all-in-one' ),
				'value'       => (string) $settings['maintenance_title'],
				'description' => __( 'Leer lassen für „Gleich sind wir wieder da“. Der Text darunter ist fest: „Wir aktualisieren gerade unsere Website. Bitte versuchen Sie es in einer Minute erneut.“', 'mediabees-all-in-one' ),
				'attrs'       => array(
					'maxlength'   => Maintenance_Page::TITLE_MAX,
					'placeholder' => Maintenance_Page::DEFAULT_TITLE,
				),
			)
		);
		if ( '' !== $reason ) {
			Admin_Ui::notice( 'warning', $reason );
		}
		?>
		<p class="mbaio-setting__desc">
			<?php esc_html_e( 'Logo und Markenfarbe kommen aus der Karte „Anmeldeseite“.', 'mediabees-all-in-one' ); ?>
			<a class="mbaio-link" id="mbaio-enh-maintenance-preview" href="<?php echo esc_url( Maintenance_Page::preview_url() ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'Vorschau ansehen', 'mediabees-all-in-one' ); ?><span class="screen-reader-text"> <?php esc_html_e( '(öffnet in neuem Tab)', 'mediabees-all-in-one' ); ?></span></a>
		</p>
		<?php
		Admin_Ui::card_end();
	}

	/**
	 * Karte „Dashboard“: MediaBees-Karte und Widgets ausblenden.
	 *
	 * @param array<string, bool> $settings Moduleinstellungen.
	 * @param string              $option   Name der Moduloption.
	 */
	private function render_dashboard( array $settings, string $option ): void {
		Admin_Ui::card_start( 'mbaio-enh-dashboard', __( 'Dashboard', 'mediabees-all-in-one' ) );
		Admin_Ui::toggle(
			array(
				'id'          => 'mbaio-enh-mediabees-card',
				'name'        => $option . '[mediabees_card]',
				'label'       => __( 'MediaBees-Karte im Dashboard', 'mediabees-all-in-one' ),
				'description' => __( 'Breite Karte oben im Dashboard mit Begrüßung, euren Kontaktdaten und Bürozeiten sowie Besuchern, Link-Prüfung, letztem Backup (WPvivid) und Systemangaben. Kacheln zu ausgeschalteten Modulen entfallen. Die Zahlen sieht, wer Beiträge bearbeiten darf.', 'mediabees-all-in-one' ),
				'checked'     => $settings['mediabees_card'],
			)
		);
		Admin_Ui::toggle(
			array(
				'id'          => 'mbaio-enh-dashboard-widgets',
				'name'        => $option . '[dashboard_widgets]',
				'label'       => __( 'Dashboard-Widgets ausblenden', 'mediabees-all-in-one' ),
				'description' => __( 'Blendet die ausgewählten Widgets für alle Benutzer aus. Sie werden gar nicht erst geladen und fehlen auch unter „Ansicht anpassen“. Die Liste zeigt alle Widgets, die beim Aufruf des Dashboards schon einmal da waren.', 'mediabees-all-in-one' ),
				'checked'     => $settings['dashboard_widgets'],
			)
		);
		$hidden = Dashboard_Widgets::hidden();
		$known  = Dashboard_Widgets::known();
		?>
		<fieldset class="mbaio-suboptions" aria-describedby="mbaio-enh-dashboard-widgets-desc">
			<legend class="screen-reader-text"><?php esc_html_e( 'Auszublendende Widgets', 'mediabees-all-in-one' ); ?></legend>
			<?php foreach ( $known as $id => $title ) : ?>
				<span class="mbaio-choice">
					<input type="checkbox" id="mbaio-dw-<?php echo esc_attr( $id ); ?>" name="<?php echo esc_attr( Dashboard_Widgets::OPTION ); ?>[<?php echo esc_attr( $id ); ?>]" value="1" <?php checked( in_array( $id, $hidden, true ) ); ?> />
					<label for="mbaio-dw-<?php echo esc_attr( $id ); ?>"><?php echo esc_html( $title ); ?></label>
				</span>
			<?php endforeach; ?>
			<?php if ( count( $known ) < 2 ) : ?>
				<p class="mbaio-setting__desc">
					<?php esc_html_e( 'Die übrigen Widgets erscheinen hier, sobald das Dashboard einmal mit eingeschalteter Funktion aufgerufen wurde.', 'mediabees-all-in-one' ); ?>
					<a class="mbaio-link" href="<?php echo esc_url( admin_url( 'index.php' ) ); ?>"><?php esc_html_e( 'Dashboard öffnen', 'mediabees-all-in-one' ); ?></a>
				</p>
			<?php endif; ?>
		</fieldset>
		<?php
		Admin_Ui::card_end();
	}

	/**
	 * Karte „Admin-Menü“ mit Editor.
	 *
	 * @param array<string, bool> $settings Moduleinstellungen.
	 * @param string              $option   Name der Moduloption.
	 */
	private function render_menu_editor( array $settings, string $option ): void {
		$config = Admin_Menu::config();
		$items  = Admin_Menu::editor_items();
		$name   = Admin_Menu::OPTION;

		Admin_Ui::card_start(
			'mbaio-enh-menu',
			__( 'Admin-Menü', 'mediabees-all-in-one' ),
			__( 'Passe die linke Seitenleiste für alle Benutzer an. Ausgeblendete Punkte werden nur versteckt – die Seiten bleiben für berechtigte Benutzer erreichbar.', 'mediabees-all-in-one' )
		);

		Admin_Ui::toggle(
			array(
				'id'          => 'mbaio-enh-admin-menu',
				'name'        => $option . '[admin_menu]',
				'label'       => __( 'Admin-Menü anpassen', 'mediabees-all-in-one' ),
				'description' => __( 'Schaltet Reihenfolge, Namen und Ausblenden aus der Liste unten ein. Ausgeschaltet ist das Menü wieder im Originalzustand; die Einstellungen bleiben gespeichert.', 'mediabees-all-in-one' ),
				'checked'     => $settings['admin_menu'],
			)
		);
		Admin_Ui::toggle(
			array(
				'id'          => 'mbaio-enh-hide-collapse',
				'name'        => $name . '[hide_collapse]',
				'label'       => __( '„Menü reduzieren“ entfernen', 'mediabees-all-in-one' ),
				'description' => __( 'Blendet den Punkt „Menü reduzieren“ unten in der Seitenleiste aus. Gibt es ausgeblendete Menüpunkte, steht dort der Button „Alles anzeigen“, der sie vorübergehend wieder sichtbar macht. Auf schmalen Bildschirmen (unter 961 px) bleibt „Menü reduzieren“ erhalten, weil WordPress das Menü dort selbst einklappt.', 'mediabees-all-in-one' ),
				'checked'     => $config['hide_collapse'],
			)
		);
		?>
		<div class="mbaio-field">
			<p class="mbaio-setting__label" id="mbaio-menu-editor-label"><?php esc_html_e( 'Menüpunkte', 'mediabees-all-in-one' ); ?></p>
			<p class="mbaio-setting__desc" id="mbaio-menu-editor-help"><?php esc_html_e( 'Reihenfolge per Drag & Drop am Griff ändern oder mit den Pfeil-Buttons. Ein leerer Name bedeutet: Originalname. Trennlinien gliedern das Menü und können eine kleine Überschrift bekommen. Änderungen gelten nach dem Speichern.', 'mediabees-all-in-one' ); ?></p>

			<?php if ( ! $items ) : ?>
				<p><?php esc_html_e( 'Das Admin-Menü konnte nicht gelesen werden.', 'mediabees-all-in-one' ); ?></p>
			<?php else : ?>
				<input type="hidden" name="<?php echo esc_attr( $name ); ?>[order_changed]" id="mbaio-menu-order-changed" value="0" />
				<ol class="mbaio-menu-editor" id="mbaio-menu-editor" aria-labelledby="mbaio-menu-editor-label" aria-describedby="mbaio-menu-editor-help">
					<?php
					foreach ( $items as $i => $item ) {
						$this->render_menu_item( $item, 'mbaio-menu-' . $i, $config, $name );
					}
					?>
				</ol>
				<template id="mbaio-menu-sep-template">
					<?php
					$this->render_menu_item(
						array(
							'slug'      => '',
							'title'     => '',
							'icon'      => '',
							'separator' => true,
						),
						'mbaio-menu-new',
						$config,
						$name,
						true
					);
					?>
				</template>
				<p class="mbaio-menu-editor__add">
					<button type="button" class="button mbaio-button-secondary" id="mbaio-menu-add-sep" data-max="<?php echo esc_attr( (string) Admin_Menu::MAX_SEPARATORS ); ?>">
						<span class="dashicons dashicons-plus-alt2" aria-hidden="true"></span>
						<?php esc_html_e( 'Trennlinie hinzufügen', 'mediabees-all-in-one' ); ?>
					</button>
				</p>
				<p class="screen-reader-text" id="mbaio-menu-editor-status" role="status" aria-live="polite"></p>
				<p class="mbaio-menu-editor__reset">
					<button type="submit" class="button mbaio-button-secondary" name="<?php echo esc_attr( $name ); ?>[reset]" value="1" data-mbaio-confirm>
						<?php esc_html_e( 'Admin-Menü auf Standard zurücksetzen', 'mediabees-all-in-one' ); ?>
					</button>
				</p>
			<?php endif; ?>
		</div>
		<?php
		Admin_Ui::card_end();
	}

	/**
	 * Eine Zeile im Menü-Editor.
	 *
	 * @param array{slug:string, title:string, icon:string, separator:bool} $item     Menüpunkt.
	 * @param string                                                        $field_id ID-Präfix der Felder.
	 * @param array<string, mixed>                                          $config   Menü-Konfiguration.
	 * @param string                                                        $name     Name der Option.
	 * @param bool                                                          $is_new   Vorlage für eine neue Trennlinie?
	 */
	private function render_menu_item( array $item, string $field_id, array $config, string $name, bool $is_new = false ): void {
		$slug      = $item['slug'];
		$is_sep    = $item['separator'];
		$is_custom = $is_new || ( $is_sep && Admin_Menu::is_custom_separator( $slug ) );
		$is_hidden = in_array( $slug, $config['hidden'], true );
		$custom    = (string) ( $config['titles'][ $slug ] ?? '' );
		if ( $is_sep ) {
			/* translators: %s: Überschrift */
			$label = '' !== $custom ? sprintf( __( 'Trennlinie „%s“', 'mediabees-all-in-one' ), $custom ) : __( 'Trennlinie', 'mediabees-all-in-one' );
		} else {
			$label = $item['title'];
		}
		$icon    = preg_match( '/^dashicons-[a-z0-9-]+$/', $item['icon'] ) ? $item['icon'] : ( $is_sep ? 'dashicons-minus' : 'dashicons-admin-generic' );
		$classes = 'mbaio-menu-item' . ( $is_sep ? ' is-separator' : '' ) . ( $is_custom ? ' is-custom' : '' ) . ( $is_hidden ? ' is-hidden' : '' );
		?>
		<li class="<?php echo esc_attr( $classes ); ?>" data-label="<?php echo esc_attr( $label ); ?>">
			<input type="hidden" class="mbaio-menu-item__slug" name="<?php echo esc_attr( $name ); ?>[order][]" value="<?php echo esc_attr( $slug ); ?>" />
			<?php if ( $is_custom ) : ?>
				<input type="hidden" class="mbaio-menu-item__sep" name="<?php echo esc_attr( $name ); ?>[separators][]" value="<?php echo esc_attr( $slug ); ?>" />
			<?php endif; ?>
			<span class="mbaio-menu-item__handle dashicons dashicons-move" aria-hidden="true" title="<?php esc_attr_e( 'Ziehen zum Verschieben', 'mediabees-all-in-one' ); ?>"></span>
			<span class="mbaio-menu-item__icon dashicons <?php echo esc_attr( $icon ); ?>" aria-hidden="true"></span>

			<span class="mbaio-menu-item__main">
				<?php if ( $is_sep ) : ?>
					<label class="mbaio-menu-item__name" for="<?php echo esc_attr( $field_id ); ?>-title"><?php esc_html_e( 'Trennlinie', 'mediabees-all-in-one' ); ?></label>
					<input
						type="text"
						class="mbaio-menu-item__input mbaio-menu-item__input--sep"
						id="<?php echo esc_attr( $field_id ); ?>-title"
						name="<?php echo esc_attr( $name ); ?>[title][]"
						value="<?php echo esc_attr( $custom ); ?>"
						placeholder="<?php esc_attr_e( 'Überschrift (optional)', 'mediabees-all-in-one' ); ?>"
						maxlength="60"
						autocomplete="off"
					/>
				<?php else : ?>
					<label class="screen-reader-text" for="<?php echo esc_attr( $field_id ); ?>-title">
						<?php
						/* translators: %s: Originalname */
						echo esc_html( sprintf( __( 'Name für „%s“', 'mediabees-all-in-one' ), $label ) );
						?>
					</label>
					<input
						type="text"
						class="mbaio-menu-item__input"
						id="<?php echo esc_attr( $field_id ); ?>-title"
						name="<?php echo esc_attr( $name ); ?>[title][]"
						value="<?php echo esc_attr( $custom ); ?>"
						placeholder="<?php echo esc_attr( $label ); ?>"
						maxlength="60"
						autocomplete="off"
					/>
				<?php endif; ?>
			</span>

			<span class="mbaio-menu-item__hide">
				<input type="checkbox" id="<?php echo esc_attr( $field_id ); ?>-hide" name="<?php echo esc_attr( $name ); ?>[hidden][]" value="<?php echo esc_attr( $slug ); ?>" <?php checked( $is_hidden ); ?> />
				<label for="<?php echo esc_attr( $field_id ); ?>-hide">
					<?php esc_html_e( 'Ausblenden', 'mediabees-all-in-one' ); ?>
					<span class="screen-reader-text mbaio-menu-item__sr-name">
						<?php
						/* translators: %s: Name */
						echo esc_html( sprintf( __( '„%s“', 'mediabees-all-in-one' ), $label ) );
						?>
					</span>
				</label>
			</span>

			<span class="mbaio-menu-item__move">
				<button type="button" class="mbaio-icon-button" data-move="up">
					<span class="dashicons dashicons-arrow-up-alt2" aria-hidden="true"></span>
					<span class="screen-reader-text mbaio-menu-item__sr-name">
						<?php
						/* translators: %s: Name */
						echo esc_html( sprintf( __( '„%s“ nach oben', 'mediabees-all-in-one' ), $label ) );
						?>
					</span>
				</button>
				<button type="button" class="mbaio-icon-button" data-move="down">
					<span class="dashicons dashicons-arrow-down-alt2" aria-hidden="true"></span>
					<span class="screen-reader-text mbaio-menu-item__sr-name">
						<?php
						/* translators: %s: Name */
						echo esc_html( sprintf( __( '„%s“ nach unten', 'mediabees-all-in-one' ), $label ) );
						?>
					</span>
				</button>
				<?php if ( $is_custom ) : ?>
					<button type="button" class="mbaio-icon-button mbaio-icon-button--danger" data-remove>
						<span class="dashicons dashicons-no-alt" aria-hidden="true"></span>
						<span class="screen-reader-text mbaio-menu-item__sr-name">
							<?php
							/* translators: %s: Name */
							echo esc_html( sprintf( __( '„%s“ entfernen', 'mediabees-all-in-one' ), $label ) );
							?>
						</span>
					</button>
				<?php endif; ?>
			</span>
		</li>
		<?php
	}
}
