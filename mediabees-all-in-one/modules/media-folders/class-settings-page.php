<?php
/**
 * Einstellungsseite des Moduls „Medien“: Ordner, Bildoptimierung, SVG-Upload und Übernahme
 * aus anderen Ordner-Plugins.
 *
 * @package MediaBees\AIO
 */

namespace MediaBees\AIO\Modules\Media_Folders;

use MediaBees\AIO\Admin_Dashboard;
use MediaBees\AIO\Admin_Ui;
use MediaBees\AIO\Plugin;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Medien-Einstellungen.
 */
final class Settings_Page {

	/**
	 * Seiten-Slug.
	 */
	public const SLUG = 'mbaio-media-folders';

	/**
	 * admin-post-Aktion „Übernehmen“.
	 */
	private const ACTION_IMPORT = 'mbaio_mf_import';

	/**
	 * Gruppe für die Settings API.
	 */
	private const GROUP = 'mbaio_media_group';

	/**
	 * Hooks registrieren.
	 */
	public function register(): void {
		add_action( 'admin_menu', array( $this, 'add_page' ), 20 );
		add_action( 'admin_init', array( $this, 'register_setting' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue' ), 20 );
		add_action( 'admin_post_' . self::ACTION_IMPORT, array( $this, 'handle_import' ) );
	}

	/**
	 * Unterseite (unsichtbar im Menü).
	 */
	public function add_page(): void {
		add_submenu_page(
			Admin_Dashboard::HIDDEN_PARENT,
			__( 'Medien – MB All-In-One', 'mediabees-all-in-one' ),
			__( 'Medien', 'mediabees-all-in-one' ),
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
			Media_Folders_Module::SETTINGS_OPTION,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( Media_Folders_Module::class, 'sanitize_settings' ),
				'show_in_rest'      => false,
			)
		);
	}

	/**
	 * Rückfrage vor der Übernahme.
	 */
	public function enqueue(): void {
		$page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Nur Lesen.
		if ( self::SLUG !== $page ) {
			return;
		}
		// Allgemeine Rückfrage vor Formularen mit data-mbaio-confirm (Kern, nicht vom Connector).
		wp_enqueue_script( 'mbaio-admin', MBAIO_URL . 'assets/admin/admin.js', array(), MBAIO_VERSION, true );
		wp_add_inline_style(
			'mbaio-admin',
			'.mbaio-mf-stats{display:grid;grid-template-columns:repeat(auto-fit,minmax(min(100%,180px),1fr));gap:12px;margin:12px 0 0}'
			. '.mbaio-mf-stat{margin:0;padding:14px 16px;border:1px solid var(--mbaio-border);border-radius:var(--mbaio-radius-sm);background:var(--mbaio-surface-2)}'
			. '.mbaio-mf-stat strong{display:block;color:var(--mbaio-accent);font-size:26px;line-height:1.15}'
			. '.mbaio-mf-stat span{color:var(--mbaio-muted);font-size:12px}'
			. '.mbaio-mf-sources{margin:12px 0 0;padding:0;list-style:none}'
			. '.mbaio-mf-sources li{display:flex;flex-wrap:wrap;align-items:center;justify-content:space-between;gap:10px 16px;padding:14px 0;border-top:1px solid var(--mbaio-border)}'
			. '.mbaio-mf-sources li:first-child{border-top:0}'
			. '.mbaio-mf-sources strong{display:block;color:var(--mbaio-ink)}'
			. '.mbaio-mf-sources span{color:var(--mbaio-muted)}'
			. '.mbaio-mf-sources form{margin:0}'
			. '.mbaio-mf-howto{margin:8px 0 0 1.2em;padding:0;list-style:disc}'
			. '.mbaio-mf-howto li{margin:4px 0}'
			. '.mbaio-mf-actions{margin:16px 0 0}'
			. '.mbaio-mf-status{display:flex;flex-wrap:wrap;gap:8px;margin:0 0 14px}'
			. '.mbaio-mf-pill{display:inline-flex;align-items:center;gap:6px;padding:4px 10px;border-radius:999px;background:var(--mbaio-surface-2);color:var(--mbaio-text);font-size:12px}'
			. '.mbaio-mf-pill--ok{background:rgba(74,222,128,.14);color:#9be7b5}'
			. '.mbaio-mf-pill--no{background:rgba(248,99,104,.16);color:#ffb4b6}'
			. '.mbaio-mf-roles{display:flex;flex-wrap:wrap;gap:8px 18px;margin:8px 0 0}'
		);
	}

	/**
	 * Adresse der Seite.
	 */
	public static function url(): string {
		return Admin_Dashboard::page_url( self::SLUG );
	}

	/**
	 * „Übernehmen“.
	 */
	public function handle_import(): void {
		if ( ! current_user_can( Admin_Dashboard::CAPABILITY ) ) {
			wp_die( esc_html__( 'Du hast keine Berechtigung für diese Seite.', 'mediabees-all-in-one' ), 403 );
		}
		check_admin_referer( self::ACTION_IMPORT );

		$key = isset( $_POST['source'] ) ? sanitize_key( wp_unslash( $_POST['source'] ) ) : '';
		if ( ! Plugin::instance()->registry()->is_enabled( Media_Folders_Module::ID ) || ! Media_Folders_Module::settings()['folders'] ) {
			self::back( __( 'Bitte schalte das Modul und die Ordner zuerst ein.', 'mediabees-all-in-one' ), 'error' );
		}
		Folders::register_taxonomy();
		$result = Importer::run( $key );
		if ( null === $result ) {
			self::back( __( 'Für dieses Plugin wurden keine Ordner gefunden.', 'mediabees-all-in-one' ), 'error' );
		}
		self::back(
			sprintf(
				/* translators: 1: Plugin, 2: Anzahl Ordner, 3: Anzahl Dateien */
				__( 'Übernahme aus %1$s abgeschlossen: %2$d Ordner neu angelegt, %3$d Dateien einsortiert.', 'mediabees-all-in-one' ),
				Importer::name( $key ),
				$result['folders'],
				$result['files']
			)
		);
	}

	/**
	 * Meldung merken und zurück.
	 *
	 * @param string $message Meldung.
	 * @param string $type    success oder error.
	 */
	private static function back( string $message, string $type = 'success' ): void {
		add_settings_error( 'mbaio_mf', 'mbaio_mf', esc_html( $message ), $type );
		set_transient( 'settings_errors', get_settings_errors(), 30 );
		wp_safe_redirect( add_query_arg( 'settings-updated', 'true', self::url() ) );
		exit;
	}

	/**
	 * Seite ausgeben.
	 */
	public function render(): void {
		if ( ! current_user_can( Admin_Dashboard::CAPABILITY ) ) {
			wp_die( esc_html__( 'Du hast keine Berechtigung für diese Seite.', 'mediabees-all-in-one' ), 403 );
		}
		Folders::register_taxonomy();
		$tree     = Folders::tree_data();
		$sources  = Importer::detect();
		$settings = Media_Folders_Module::settings();
		$enabled  = Plugin::instance()->registry()->is_enabled( Media_Folders_Module::ID ) && $settings['folders'];
		$option   = Media_Folders_Module::SETTINGS_OPTION;

		Admin_Ui::page_start(
			__( 'Medien', 'mediabees-all-in-one' ),
			__( 'Ordner für die Mediathek, unendliches Scrollen, Bildoptimierung beim Hochladen, Datei ersetzen, SVG-Upload mit Sicherheitsprüfung und Medien-Prüfung für ungenutzte Dateien. Jede Funktion lässt sich einzeln ein- und ausschalten.', 'mediabees-all-in-one' )
		);
		?>
		<?php Admin_Ui::form_open(); ?>
			<?php settings_fields( self::GROUP ); ?>

			<?php Admin_Ui::card_start( 'mbaio-mf-folders', __( 'Ordner', 'mediabees-all-in-one' ) ); ?>
				<?php
				Admin_Ui::toggle(
					array(
						'id'          => 'mbaio-mf-folders-on',
						'name'        => $option . '[folders]',
						'label'       => __( 'Ordner in der Mediathek', 'mediabees-all-in-one' ),
						'description' => __( 'Ordner und Unterordner – auch im Auswahlfenster von Elementor und im Block-Editor. Die Ordner sind virtuell: Dateien bleiben, wo sie sind, Bild-Adressen ändern sich nicht. Ausgeschaltet bleiben die Ordner gespeichert.', 'mediabees-all-in-one' ),
						'checked'     => $settings['folders'],
					)
				);
				Admin_Ui::toggle(
					array(
						'id'          => 'mbaio-mf-download-on',
						'name'        => $option . '[download]',
						'label'       => __( 'Ordner als ZIP herunterladen', 'mediabees-all-in-one' ),
						'description' => __( 'Im Menü „…“ jedes Ordners erscheint „Als ZIP herunterladen“: alle Dateien des Ordners samt Unterordnern als Originale (bei verkleinerten Fotos die hochgeladene Fassung). Höchstens 1.000 Dateien bzw. 1 GB pro ZIP. Herunterladen darf, wer Dateien hochladen darf.', 'mediabees-all-in-one' ),
						'checked'     => $settings['download'],
					)
				);
				?>
			<?php Admin_Ui::card_end(); ?>

			<?php Admin_Ui::card_start( 'mbaio-mf-grid', __( 'Rasteransicht', 'mediabees-all-in-one' ) ); ?>
				<?php
				Admin_Ui::toggle(
					array(
						'id'          => 'mbaio-mf-infinite-on',
						'name'        => $option . '[infinite]',
						'label'       => __( 'Unendliches Scrollen', 'mediabees-all-in-one' ),
						'description' => __( 'Die Rasteransicht der Mediathek lädt beim Herunterscrollen automatisch weitere Dateien nach, statt einen Knopf „Mehr laden“ zu zeigen. Praktisch bei großen Mediatheken.', 'mediabees-all-in-one' ),
						'checked'     => $settings['infinite'],
					)
				);
				?>
			<?php Admin_Ui::card_end(); ?>

			<?php $this->render_optimizer( $settings ); ?>
			<?php $this->render_replace( $settings ); ?>
			<?php $this->render_svg( $settings ); ?>
			<?php $this->render_check( $settings ); ?>
		</form>
		<?php
		if ( ! $settings['folders'] ) {
			Admin_Ui::page_end();
			return;
		}
		?>

		<?php Admin_Ui::card_start( 'mbaio-mf-overview', __( 'Übersicht', 'mediabees-all-in-one' ) ); ?>
			<div class="mbaio-mf-stats">
				<p class="mbaio-mf-stat"><strong><?php echo esc_html( number_format_i18n( count( $tree['folders'] ) ) ); ?></strong><span><?php esc_html_e( 'Ordner', 'mediabees-all-in-one' ); ?></span></p>
				<p class="mbaio-mf-stat"><strong><?php echo esc_html( number_format_i18n( $tree['total'] - $tree['none'] ) ); ?></strong><span><?php esc_html_e( 'Dateien in Ordnern', 'mediabees-all-in-one' ); ?></span></p>
				<p class="mbaio-mf-stat"><strong><?php echo esc_html( number_format_i18n( $tree['none'] ) ); ?></strong><span><?php esc_html_e( 'Dateien ohne Ordner', 'mediabees-all-in-one' ); ?></span></p>
			</div>
			<p class="mbaio-mf-actions">
				<a class="button mbaio-button" href="<?php echo esc_url( admin_url( 'upload.php?mode=grid' ) ); ?>"><?php esc_html_e( 'Zur Mediathek', 'mediabees-all-in-one' ); ?></a>
			</p>
		<?php Admin_Ui::card_end(); ?>

		<?php Admin_Ui::card_start( 'mbaio-mf-import', __( 'Übernahme aus anderen Ordner-Plugins', 'mediabees-all-in-one' ), __( 'Übernimmt Ordner, Unterordner und Zuordnungen aus FileBird, Real Media Library, HappyFiles, WP Media Folder oder Folders (Premio) – das andere Plugin muss dafür nicht aktiv sein. Dateien, die hier schon in einem Ordner liegen, bleiben dort. Die Übernahme kann gefahrlos wiederholt werden.', 'mediabees-all-in-one' ) ); ?>
			<?php if ( ! $sources ) : ?>
				<p class="mbaio-card__desc"><?php esc_html_e( 'Keine Daten anderer Ordner-Plugins gefunden.', 'mediabees-all-in-one' ); ?></p>
			<?php else : ?>
				<ul class="mbaio-mf-sources">
					<?php foreach ( $sources as $key => $source ) : ?>
						<li>
							<div>
								<strong><?php echo esc_html( $source['name'] ); ?></strong>
								<span>
									<?php
									/* translators: 1: Anzahl Ordner, 2: Anzahl Dateien */
									echo esc_html( sprintf( __( '%1$d Ordner, %2$d zugeordnete Dateien', 'mediabees-all-in-one' ), $source['folders'], $source['files'] ) );
									?>
								</span>
							</div>
							<?php if ( $enabled ) : ?>
								<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" data-mbaio-confirm="<?php echo esc_attr( sprintf( /* translators: %s: Plugin */ __( 'Ordner aus %s übernehmen?', 'mediabees-all-in-one' ), $source['name'] ) ); ?>">
									<input type="hidden" name="action" value="<?php echo esc_attr( self::ACTION_IMPORT ); ?>" />
									<input type="hidden" name="source" value="<?php echo esc_attr( $key ); ?>" />
									<?php wp_nonce_field( self::ACTION_IMPORT ); ?>
									<button type="submit" class="button mbaio-button-ghost">
										<?php
										/* translators: %s: Plugin */
										echo esc_html( sprintf( __( 'Aus %s übernehmen', 'mediabees-all-in-one' ), $source['name'] ) );
										?>
									</button>
								</form>
							<?php endif; ?>
						</li>
					<?php endforeach; ?>
				</ul>
			<?php endif; ?>
		<?php Admin_Ui::card_end(); ?>

		<?php Admin_Ui::card_start( 'mbaio-mf-help', __( 'So funktioniert’s', 'mediabees-all-in-one' ) ); ?>
			<ul class="mbaio-mf-howto">
				<li><?php esc_html_e( 'Links neben der Mediathek erscheint die Ordnerleiste. „Neuer Ordner“ legt einen Ordner an; über „…“ neben einem Ordner: Unterordner, Umbenennen, Verschieben, Löschen.', 'mediabees-all-in-one' ); ?></li>
				<li><?php esc_html_e( 'Dateien per Drag & Drop auf einen Ordner ziehen – in der Mehrfachauswahl auch mehrere auf einmal. Ohne Maus: in den Datei-Details das Feld „Ordner“ nutzen oder in der Listenansicht die Sammelaktion „In Ordner verschieben“.', 'mediabees-all-in-one' ); ?></li>
				<li><?php esc_html_e( 'Ordner per Drag & Drop anordnen oder in einen anderen Ordner ziehen.', 'mediabees-all-in-one' ); ?></li>
				<li><?php esc_html_e( 'Wer einen Ordner geöffnet hat und hochlädt, legt die Dateien direkt dort ab.', 'mediabees-all-in-one' ); ?></li>
				<li><?php esc_html_e( 'Beim Löschen eines Ordners werden seine Unterordner mitgelöscht; die Dateien bleiben erhalten und landen in „Ohne Ordner“.', 'mediabees-all-in-one' ); ?></li>
				<li><?php esc_html_e( 'Dateien einsortieren darf jeder, der Medien hochladen darf. Ordner anlegen, umbenennen, verschieben und löschen dürfen Redakteure und Administratoren.', 'mediabees-all-in-one' ); ?></li>
			</ul>
		<?php Admin_Ui::card_end(); ?>
		<?php
		Admin_Ui::page_end();
	}

	/**
	 * Zeile mit Zahlenfeld.
	 *
	 * @param string               $key      Schlüssel.
	 * @param string               $label    Beschriftung.
	 * @param string               $desc     Beschreibung.
	 * @param string               $unit     Einheit.
	 * @param array<string, mixed> $settings Einstellungen.
	 */
	private static function number_row( string $key, string $label, string $desc, string $unit, array $settings ): void {
		$limit = Media_Folders_Module::LIMITS[ $key ];
		$id    = 'mbaio-mf-' . str_replace( '_', '-', $key );
		?>
		<div class="mbaio-setting">
			<div class="mbaio-setting__text">
				<label class="mbaio-setting__label" for="<?php echo esc_attr( $id ); ?>"><?php echo esc_html( $label ); ?></label>
				<p class="mbaio-setting__desc" id="<?php echo esc_attr( $id ); ?>-desc">
					<?php
					echo esc_html( $desc ) . ' ';
					/* translators: 1: Minimum, 2: Maximum, 3: Einheit, 4: Standard */
					echo esc_html( sprintf( __( '(%1$d bis %2$d %3$s, empfohlen: %4$d)', 'mediabees-all-in-one' ), $limit[0], $limit[1], $unit, $limit[2] ) );
					?>
				</p>
			</div>
			<span class="mbaio-number">
				<input type="number" id="<?php echo esc_attr( $id ); ?>" name="<?php echo esc_attr( Media_Folders_Module::SETTINGS_OPTION . '[' . $key . ']' ); ?>" value="<?php echo esc_attr( (string) $settings[ $key ] ); ?>" min="<?php echo esc_attr( (string) $limit[0] ); ?>" max="<?php echo esc_attr( (string) $limit[1] ); ?>" step="1" inputmode="numeric" required aria-describedby="<?php echo esc_attr( $id ); ?>-desc" />
				<span aria-hidden="true"><?php echo esc_html( $unit ); ?></span>
			</span>
		</div>
		<?php
	}

	/**
	 * Karte „Bildoptimierung“.
	 *
	 * @param array<string, mixed> $settings Einstellungen.
	 */
	private function render_optimizer( array $settings ): void {
		$option = Media_Folders_Module::SETTINGS_OPTION;
		$webp   = Image_Optimizer::webp_supported();
		$lib    = Image_Optimizer::editor_name();
		$totals = Image_Optimizer::totals();
		Admin_Ui::card_start(
			'mbaio-mf-optimize',
			__( 'Bildoptimierung beim Hochladen', 'mediabees-all-in-one' ),
			__( 'Gilt nur für neu hochgeladene Bilder – vorhandene Bilder und ihre Adressen in Elementor bleiben unverändert. Läuft auf dem eigenen Server, ohne externen Dienst. GIFs (Animationen) bleiben, wie sie sind.', 'mediabees-all-in-one' )
		);
		?>
		<div class="mbaio-mf-status">
			<span class="mbaio-mf-pill <?php echo '' !== $lib ? 'mbaio-mf-pill--ok' : 'mbaio-mf-pill--no'; ?>">
				<?php
				/* translators: %s: Name der Bildbibliothek */
				echo esc_html( '' !== $lib ? sprintf( __( 'Bildbibliothek: %s', 'mediabees-all-in-one' ), $lib ) : __( 'Keine Bildbibliothek gefunden', 'mediabees-all-in-one' ) );
				?>
			</span>
			<span class="mbaio-mf-pill <?php echo $webp ? 'mbaio-mf-pill--ok' : 'mbaio-mf-pill--no'; ?>">
				<?php echo esc_html( $webp ? __( 'WebP wird unterstützt', 'mediabees-all-in-one' ) : __( 'WebP wird vom Server nicht unterstützt', 'mediabees-all-in-one' ) ); ?>
			</span>
			<?php if ( $totals['count'] ) : ?>
				<span class="mbaio-mf-pill">
					<?php
					/* translators: 1: Anzahl Bilder, 2: eingesparte Größe */
					echo esc_html( sprintf( _n( '%1$d Bild optimiert, %2$s gespart', '%1$d Bilder optimiert, %2$s gespart', $totals['count'], 'mediabees-all-in-one' ), $totals['count'], size_format( max( 0, $totals['before'] - $totals['after'] ), 1 ) ) );
					?>
				</span>
			<?php endif; ?>
		</div>
		<?php
		if ( ! $webp && $settings['webp'] ) {
			Admin_Ui::notice( 'warning', __( 'Der Server kann kein WebP erzeugen – die Umwandlung wird übersprungen. Der Hoster kann WebP-Unterstützung für Imagick oder GD aktivieren.', 'mediabees-all-in-one' ) );
		}
		Admin_Ui::toggle(
			array(
				'id'          => 'mbaio-mf-webp',
				'name'        => $option . '[webp]',
				'label'       => __( 'JPG und PNG in WebP umwandeln', 'mediabees-all-in-one' ),
				'description' => __( 'WebP-Dateien sind bei gleicher Qualität meist 25–35 % kleiner. Die JPG- bzw. PNG-Datei wird ersetzt – es bleibt nur die WebP-Fassung. Ist WebP ausnahmsweise größer, bleibt das Original.', 'mediabees-all-in-one' ),
				'checked'     => $settings['webp'],
			)
		);
		self::number_row( 'quality', __( 'Qualität', 'mediabees-all-in-one' ), __( 'Höher = schärfer, aber größer. Gilt für WebP und JPG.', 'mediabees-all-in-one' ), '%', $settings );
		Admin_Ui::toggle(
			array(
				'id'          => 'mbaio-mf-resize',
				'name'        => $option . '[resize]',
				'label'       => __( 'Zu große Bilder verkleinern', 'mediabees-all-in-one' ),
				'description' => __( 'Bilder, deren längere Seite größer ist als die Maximalgröße, werden beim Hochladen verkleinert. Anders als WordPress selbst wird dabei kein riesiges Original aufbewahrt.', 'mediabees-all-in-one' ),
				'checked'     => $settings['resize'],
			)
		);
		self::number_row( 'max_size', __( 'Maximalgröße (längere Seite)', 'mediabees-all-in-one' ), __( '2560 px reichen auch für große Bildschirme.', 'mediabees-all-in-one' ), 'px', $settings );
		Admin_Ui::toggle(
			array(
				'id'          => 'mbaio-mf-strip',
				'name'        => $option . '[strip_exif]',
				'label'       => __( 'Kameradaten entfernen (EXIF, GPS)', 'mediabees-all-in-one' ),
				'description' => __( 'Fotos vom Smartphone enthalten oft Kameramodell, Aufnahmezeit und den genauen Aufnahmeort. Diese Daten werden entfernt; die Ausrichtung des Fotos bleibt richtig, das Farbprofil bleibt erhalten.', 'mediabees-all-in-one' ),
				'checked'     => $settings['strip_exif'],
			)
		);
		Admin_Ui::card_end();
	}

	/**
	 * Karte „Datei ersetzen“.
	 *
	 * @param array<string, mixed> $settings Einstellungen.
	 */
	private function render_replace( array $settings ): void {
		Admin_Ui::card_start(
			'mbaio-mf-replace',
			__( 'Datei ersetzen', 'mediabees-all-in-one' ),
			__( 'Tauscht eine Datei der Mediathek gegen eine neue Fassung aus – z. B. eine aktualisierte Preisliste oder ein neues Foto. Die Adresse bleibt gleich, deshalb erscheint die neue Datei überall automatisch, auch in Elementor.', 'mediabees-all-in-one' )
		);
		Admin_Ui::toggle(
			array(
				'id'          => 'mbaio-mf-replace-on',
				'name'        => Media_Folders_Module::SETTINGS_OPTION . '[replace]',
				'label'       => __( 'Dateien ersetzen erlauben', 'mediabees-all-in-one' ),
				'description' => __( 'In der Mediathek erscheint „Datei ersetzen“ – in den Datei-Details und in der Listenansicht. Erlaubt ist nur der gleiche Dateityp (bei WebP-Bildern mit eingeschalteter Umwandlung auch JPG und PNG). Die bisherige Datei und ihre Vorschaubilder werden gelöscht. Ersetzen darf, wer die Datei auch bearbeiten darf.', 'mediabees-all-in-one' ),
				'checked'     => $settings['replace'],
			)
		);
		Admin_Ui::card_end();
	}

	/**
	 * Karte „Medien-Prüfung“.
	 *
	 * @param array<string, mixed> $settings Einstellungen.
	 */
	private function render_check( array $settings ): void {
		$option = Media_Folders_Module::SETTINGS_OPTION;
		Admin_Ui::card_start(
			'mbaio-mf-check',
			__( 'Medien-Prüfung', 'mediabees-all-in-one' ),
			__( 'Findet Dateien, die auf keiner Seite, in keinem Beitrag, keiner Elementor-Vorlage, keinem Menü und keiner Einstellung vorkommen – zum gezielten Löschen, um Speicher zu sparen. Prüfen und löschen darf nur MediaBees.', 'mediabees-all-in-one' )
		);
		Admin_Ui::toggle(
			array(
				'id'          => 'mbaio-mf-check-on',
				'name'        => $option . '[check]',
				'label'       => __( 'Medien-Prüfung einschalten', 'mediabees-all-in-one' ),
				'description' => __( 'Danach erscheint hier der Knopf zur Prüfung. Geprüft wird nur auf Knopfdruck oder – wenn eingeschaltet – einmal pro Woche nachts.', 'mediabees-all-in-one' ),
				'checked'     => $settings['check'],
			)
		);
		Admin_Ui::toggle(
			array(
				'id'          => 'mbaio-mf-check-weekly',
				'name'        => $option . '[check_weekly]',
				'label'       => __( 'Einmal pro Woche automatisch prüfen', 'mediabees-all-in-one' ),
				'description' => __( 'Nachts im Hintergrund. Gelöscht wird dabei nie etwas.', 'mediabees-all-in-one' ),
				'checked'     => $settings['check_weekly'],
			)
		);
		if ( $settings['check'] && Plugin::instance()->registry()->is_enabled( Media_Folders_Module::ID ) ) {
			echo '<p class="mbaio-mf-actions"><a class="button mbaio-button" href="' . esc_url( Check_Page::url() ) . '">' . esc_html__( 'Zur Medien-Prüfung', 'mediabees-all-in-one' ) . '</a></p>';
		}
		Admin_Ui::card_end();
	}

	/**
	 * Karte „SVG-Upload“.
	 *
	 * @param array<string, mixed> $settings Einstellungen.
	 */
	private function render_svg( array $settings ): void {
		$option = Media_Folders_Module::SETTINGS_OPTION;
		Admin_Ui::card_start(
			'mbaio-mf-svg',
			__( 'SVG-Upload', 'mediabees-all-in-one' ),
			__( 'SVG-Dateien können Programmcode enthalten. Deshalb wird jede Datei vor dem Speichern bereinigt: Skripte, Klick-Aktionen, externe Verweise und eingebettetes HTML werden entfernt, erlaubt bleiben nur bekannte SVG-Bestandteile. Ungültige oder komprimierte Dateien (SVGZ) werden abgelehnt.', 'mediabees-all-in-one' )
		);
		if ( ! class_exists( '\DOMDocument' ) ) {
			Admin_Ui::notice( 'warning', __( 'Auf dem Server fehlt die PHP-Erweiterung „DOM“ – ohne sie können SVGs nicht geprüft werden und werden abgelehnt.', 'mediabees-all-in-one' ) );
		}
		Admin_Ui::toggle(
			array(
				'id'          => 'mbaio-mf-svg-on',
				'name'        => $option . '[svg]',
				'label'       => __( 'SVG-Dateien erlauben', 'mediabees-all-in-one' ),
				'description' => __( 'SVGs erscheinen danach mit Vorschau in der Mediathek und lassen sich z. B. im Bild-Widget von Elementor verwenden.', 'mediabees-all-in-one' ),
				'checked'     => $settings['svg'],
			)
		);
		?>
		<fieldset class="mbaio-field">
			<legend class="mbaio-setting__label"><?php esc_html_e( 'Wer darf SVGs hochladen?', 'mediabees-all-in-one' ); ?></legend>
			<p class="mbaio-setting__desc"><?php esc_html_e( 'Nur Rollen, die überhaupt Dateien hochladen dürfen. Empfohlen: Administratoren und Redakteure.', 'mediabees-all-in-one' ); ?></p>
			<div class="mbaio-mf-roles">
				<?php
				foreach ( wp_roles()->roles as $slug => $role ) :
					if ( empty( $role['capabilities']['upload_files'] ) ) {
						continue;
					}
					$id = 'mbaio-mf-role-' . sanitize_key( $slug );
					?>
					<span class="mbaio-choice">
						<input type="checkbox" id="<?php echo esc_attr( $id ); ?>" name="<?php echo esc_attr( $option ); ?>[svg_roles][]" value="<?php echo esc_attr( $slug ); ?>" <?php checked( in_array( $slug, (array) $settings['svg_roles'], true ) ); ?> />
						<label for="<?php echo esc_attr( $id ); ?>"><?php echo esc_html( translate_user_role( (string) $role['name'] ) ); ?></label>
					</span>
				<?php endforeach; ?>
			</div>
		</fieldset>
		<?php
		Admin_Ui::card_end();
	}
}
