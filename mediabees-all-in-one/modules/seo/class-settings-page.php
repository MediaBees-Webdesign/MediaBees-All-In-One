<?php
/**
 * Einstellungsseite des SEO-Moduls (MediaBees → SEO).
 *
 * @package MediaBees\AIO
 */

namespace MediaBees\AIO\Modules\Seo;

use MediaBees\AIO\Admin_Dashboard;
use MediaBees\AIO\Admin_Ui;
use MediaBees\AIO\Plugin;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * SEO-Einstellungen.
 */
final class Settings_Page {

	/**
	 * Seiten-Slug.
	 */
	public const SLUG = 'mbaio-seo';

	/**
	 * Gruppe für die Settings API.
	 */
	private const GROUP = 'mbaio_seo_group';

	/**
	 * admin-post-Aktion „Übernehmen“.
	 */
	private const ACTION_IMPORT = 'mbaio_seo_import';

	/**
	 * admin-post-Aktion „Für Yoast/Rank Math vorbereiten“.
	 */
	private const ACTION_EXPORT = 'mbaio_seo_export';

	/**
	 * Hooks registrieren.
	 */
	public function register(): void {
		add_action( 'admin_menu', array( $this, 'add_page' ), 20 );
		add_action( 'admin_init', array( $this, 'register_setting' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue' ), 20 );
		add_action( 'admin_post_' . self::ACTION_IMPORT, array( $this, 'handle_import' ) );
		add_action( 'admin_post_' . self::ACTION_EXPORT, array( $this, 'handle_export' ) );
	}

	/**
	 * „Für Yoast SEO / Rank Math vorbereiten“.
	 */
	public function handle_export(): void {
		if ( ! current_user_can( Admin_Dashboard::CAPABILITY ) ) {
			wp_die( esc_html__( 'Du hast keine Berechtigung für diese Seite.', 'mediabees-all-in-one' ), 403 );
		}
		check_admin_referer( self::ACTION_EXPORT );
		$target = isset( $_POST['target'] ) ? sanitize_key( wp_unslash( $_POST['target'] ) ) : '';
		$result = Exporter::run( $target );
		if ( is_wp_error( $result ) ) {
			self::back( $result->get_error_message(), 'error', 'mbaio-seo-export' );
		}
		$fields = array(
			'title'       => __( 'Titel', 'mediabees-all-in-one' ),
			'description' => __( 'Beschreibung', 'mediabees-all-in-one' ),
			'keywords'    => __( 'Keywords', 'mediabees-all-in-one' ),
			'canonical'   => __( 'Canonical', 'mediabees-all-in-one' ),
			'robots'      => __( 'noindex/nofollow', 'mediabees-all-in-one' ),
			'social'      => __( 'Social Media', 'mediabees-all-in-one' ),
		);
		$detail = array();
		foreach ( $fields as $key => $label ) {
			if ( $result[ $key ] ) {
				$detail[] = $label . ' ' . $result[ $key ];
			}
		}
		self::back(
			sprintf(
				/* translators: 1: Plugin, 2: Anzahl, 3: Details */
				__( 'Für %1$s vorbereitet: %2$s. Bereits vorhandene Angaben von %1$s wurden nicht verändert.', 'mediabees-all-in-one' ),
				Importer::name( $target ),
				/* translators: %d: Anzahl */
				sprintf( _n( '%d Seite bzw. Beitrag ergänzt', '%d Seiten bzw. Beiträge ergänzt', $result['posts'], 'mediabees-all-in-one' ), $result['posts'] ) . ( $detail ? ' (' . implode( ', ', $detail ) . ')' : '' )
			),
			'success',
			'mbaio-seo-export'
		);
	}

	/**
	 * „Übernehmen“ aus Yoast SEO / Rank Math.
	 */
	public function handle_import(): void {
		if ( ! current_user_can( Admin_Dashboard::CAPABILITY ) ) {
			wp_die( esc_html__( 'Du hast keine Berechtigung für diese Seite.', 'mediabees-all-in-one' ), 403 );
		}
		check_admin_referer( self::ACTION_IMPORT );
		$source    = isset( $_POST['source'] ) ? sanitize_key( wp_unslash( $_POST['source'] ) ) : '';
		$redirects = ! empty( $_POST['redirects'] ) && Plugin::instance()->registry()->is_enabled( 'redirects' );
		$settings  = ! empty( $_POST['settings'] );
		$result    = Importer::run( $source, $redirects, $settings );
		if ( is_wp_error( $result ) ) {
			self::back( $result->get_error_message(), 'error' );
		}
		$parts = array(
			/* translators: %d: Anzahl */
			sprintf( _n( '%d Seite bzw. Beitrag ergänzt', '%d Seiten bzw. Beiträge ergänzt', $result['updated'], 'mediabees-all-in-one' ), $result['updated'] ),
		);
		$fields = array(
			'title'       => __( 'Titel', 'mediabees-all-in-one' ),
			'description' => __( 'Beschreibung', 'mediabees-all-in-one' ),
			'keywords'    => __( 'Keywords', 'mediabees-all-in-one' ),
			'canonical'   => __( 'Canonical', 'mediabees-all-in-one' ),
			'robots'      => __( 'noindex/nofollow', 'mediabees-all-in-one' ),
			'social'      => __( 'Social Media', 'mediabees-all-in-one' ),
		);
		$detail = array();
		foreach ( $fields as $key => $label ) {
			if ( $result[ $key ] ) {
				$detail[] = $label . ' ' . $result[ $key ];
			}
		}
		if ( $detail ) {
			$parts[0] .= ' (' . implode( ', ', $detail ) . ')';
		}
		if ( $settings ) {
			$parts[] = $result['settings']
				/* translators: %s: Liste, z. B. „Firmenangaben, Verifizierung“ */
				? sprintf( __( 'Einstellungen übernommen: %s', 'mediabees-all-in-one' ), implode( ', ', $result['settings'] ) )
				: __( 'keine Einstellungen übernommen (schon ausgefüllt)', 'mediabees-all-in-one' );
		}
		if ( $redirects ) {
			/* translators: 1: übernommen, 2: schon vorhanden/übersprungen */
			$parts[] = sprintf( __( '%1$d Weiterleitungen übernommen, %2$d schon vorhanden oder übersprungen', 'mediabees-all-in-one' ), $result['redirects'], $result['skipped'] );
		}
		self::back(
			sprintf(
				/* translators: 1: Plugin, 2: Ergebnis */
				__( 'Übernahme aus %1$s abgeschlossen: %2$s. Bereits vorhandene Angaben wurden nicht verändert.', 'mediabees-all-in-one' ),
				Importer::name( $source ),
				implode( '; ', $parts )
			)
		);
	}

	/**
	 * Meldung merken und zurück.
	 *
	 * @param string $message Meldung.
	 * @param string $type    success oder error.
	 */
	private static function back( string $message, string $type = 'success', string $anchor = 'mbaio-seo-import' ): void {
		add_settings_error( 'mbaio_seo', 'mbaio_seo', esc_html( $message ), $type );
		set_transient( 'settings_errors', get_settings_errors(), 30 );
		wp_safe_redirect( add_query_arg( 'settings-updated', 'true', Admin_Dashboard::page_url( self::SLUG ) ) . '#' . $anchor );
		exit;
	}

	/**
	 * Mediathek, Skript und CSS nur auf dieser Seite.
	 */
	public function enqueue(): void {
		$page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Nur Lesen.
		if ( self::SLUG !== $page ) {
			return;
		}
		Admin_Ui::enqueue_media_field();
		wp_enqueue_script( 'mbaio-seo-settings', MBAIO_URL . 'modules/seo/assets/seo-settings.js', array(), MBAIO_VERSION, true );
		wp_add_inline_style(
			'mbaio-admin',
			'.mbaio-wrap #mbaio-seo-archives select{min-width:17rem;padding-right:34px}'
			. '.mbaio-seo-sub{margin:8px 0 0;padding:16px 0 0;border-top:1px solid var(--mbaio-border)}'
			. '.mbaio-wrap .mbaio-seo-sub__title{margin:0 0 4px;color:var(--mbaio-ink);font-size:14px;font-weight:600}'
			. '.mbaio-seo-sub > .mbaio-setting:first-of-type{border-top:0}'
			. '.mbaio-hours{width:100%;max-width:40rem;margin:12px 0 0;border-collapse:collapse}'
			. '.mbaio-hours th,.mbaio-hours td{padding:6px 8px 6px 0;text-align:left;vertical-align:middle}'
			. '.mbaio-hours thead th{color:var(--mbaio-muted);font-size:12px;font-weight:600}'
			. '.mbaio-hours tbody th{color:var(--mbaio-ink);font-weight:600;white-space:nowrap}'
			. '.mbaio-hours__range{display:flex;align-items:center;gap:6px}'
			. '.mbaio-wrap .mbaio-hours input[type="time"]{width:7.5rem;min-height:36px;padding:0 8px}'
			. '.mbaio-hours-tools{display:flex;flex-wrap:wrap;gap:8px;margin:12px 0 0}'
			. '.mbaio-seo-notes{margin:16px 0 0;padding:0;list-style:none}'
			. '.mbaio-seo-notes li{display:flex;gap:8px;margin:0 0 6px;color:var(--mbaio-text)}'
			. '.mbaio-seo-notes .mbaio-badge{flex:none}'
			. '.mbaio-badge--info{color:var(--mbaio-info)}'
			. '.mbaio-badge--warning{color:var(--mbaio-accent)}'
			. '.mbaio-seo-test{display:flex;flex-wrap:wrap;gap:8px 20px;margin:12px 0 0}'
			. '.mbaio-wrap .mbaio-seo-profiles{min-height:7rem}'
			. '.mbaio-seo-import{margin:12px 0 0;padding:0;list-style:none}'
			. '.mbaio-seo-import li{display:flex;flex-wrap:wrap;align-items:center;justify-content:space-between;gap:10px 16px;padding:14px 0;border-top:1px solid var(--mbaio-border)}'
			. '.mbaio-seo-import li:first-child{border-top:0}'
			. '.mbaio-seo-import strong{display:block;color:var(--mbaio-ink)}'
			. '.mbaio-seo-import span{color:var(--mbaio-muted)}'
			. '.mbaio-seo-import form{display:flex;flex-wrap:wrap;align-items:center;gap:10px 18px;margin:0}'
			. '.mbaio-seo-import .mbaio-choice label{color:var(--mbaio-text)}'
			. '.mbaio-seo-export-notes{margin:14px 0 0;padding:0 0 0 18px;color:var(--mbaio-muted);list-style:disc}'
			. '.mbaio-seo-export-notes li{margin:0 0 6px}'
			. '@media (max-width:782px){.mbaio-hours thead{display:none}.mbaio-hours tr{display:grid;grid-template-columns:1fr;gap:6px;padding:8px 0;border-top:1px solid var(--mbaio-border)}.mbaio-hours th,.mbaio-hours td{padding:0}}'
		);
	}

	/**
	 * Untermenüpunkt.
	 */
	public function add_page(): void {
		add_submenu_page(
			Admin_Dashboard::HIDDEN_PARENT,
			__( 'SEO – MB All-In-One', 'mediabees-all-in-one' ),
			__( 'SEO', 'mediabees-all-in-one' ),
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
			Seo_Module::SETTINGS_OPTION,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( Seo_Module::class, 'sanitize_settings' ),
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

		$settings  = Seo_Module::settings();
		$option    = Seo_Module::SETTINGS_OPTION;
		$conflict  = Conflict_Detector::message();
		$plain     = Llms_Txt::plain_permalinks();
		$llms_url  = Llms_Txt::url( 'index' );
		$full_url  = Llms_Txt::url( 'full' );
		$members   = Llms_Txt::restricted_content_plugin();
		$new_tab   = __( '(öffnet in neuem Tab)', 'mediabees-all-in-one' );
		$type_list = array(
			'page' => __( 'Seiten', 'mediabees-all-in-one' ),
			'post' => __( 'Beiträge', 'mediabees-all-in-one' ),
		);

		Admin_Ui::page_start( __( 'SEO', 'mediabees-all-in-one' ) );
		Overview_Page::subnav( self::SLUG );

		if ( $conflict ) {
			Admin_Ui::notice( 'warning', $conflict );
		}
		?>
		<?php Admin_Ui::form_open(); ?>
			<?php settings_fields( self::GROUP ); ?>

			<?php Admin_Ui::card_start( 'mbaio-seo-titles', __( 'Seitentitel', 'mediabees-all-in-one' ) ); ?>
				<div class="mbaio-field">
					<label class="mbaio-setting__label" for="mbaio-seo-separator"><?php esc_html_e( 'Trennzeichen', 'mediabees-all-in-one' ); ?></label>
					<p class="mbaio-setting__desc" id="mbaio-seo-separator-desc">
						<?php
						echo esc_html(
							sprintf(
								/* translators: 1: Trennzeichen, 2: Seitenname */
								__( 'Wird für den automatischen Titel verwendet, z. B. „Leistungen %1$s %2$s“.', 'mediabees-all-in-one' ),
								$settings['separator'],
								Meta::site_name()
							)
						);
						?>
					</p>
					<select id="mbaio-seo-separator" class="mbaio-select" name="<?php echo esc_attr( $option ); ?>[separator]" aria-describedby="mbaio-seo-separator-desc">
						<?php foreach ( Seo_Module::SEPARATORS as $sep ) : ?>
							<option value="<?php echo esc_attr( $sep ); ?>" <?php selected( $settings['separator'], $sep ); ?>><?php echo esc_html( $sep ); ?></option>
						<?php endforeach; ?>
					</select>
				</div>
			<?php Admin_Ui::card_end(); ?>

			<?php $this->render_archives( $settings['archives'], $option ); ?>
			<?php $this->render_social( $settings, $option ); ?>
			<?php $this->render_verification( $settings, $option ); ?>
			<?php $this->render_schema( $settings, $option ); ?>

			<?php
			Admin_Ui::card_start(
				'mbaio-seo-llms',
				__( 'llms.txt für KI-Systeme', 'mediabees-all-in-one' ),
				__( 'Eine Übersicht der Website, die KI-Systeme wie ChatGPT, Claude oder Perplexity leicht lesen können. Sie wird automatisch aus den veröffentlichten Seiten und Beiträgen erzeugt. Seiten mit „noindex“ oder dem Haken „nicht in llms.txt aufnehmen“ werden ausgelassen.', 'mediabees-all-in-one' )
			);

			if ( $plain ) {
				Admin_Ui::notice( 'info', __( 'Die Permalinks stehen auf „Einfach“. Damit /llms.txt erreichbar ist, wähle unter Einstellungen → Permalinks eine andere Struktur. Bis dahin ist die Datei über die unten verlinkte Adresse erreichbar.', 'mediabees-all-in-one' ) );
			}
			if ( ! Llms_Txt::site_is_public() ) {
				Admin_Ui::notice( 'warning', __( 'Unter Einstellungen → Lesen ist „Suchmaschinen davon abhalten, diese Website zu indexieren“ aktiviert. Solange das so ist, werden llms.txt und llms-full.txt nicht ausgeliefert (Schutz für Staging-Seiten).', 'mediabees-all-in-one' ) );
			}
			if ( null !== $members ) {
				Admin_Ui::notice(
					'info',
					sprintf(
						/* translators: %s: Plugin-Name */
						__( 'Ein Mitglieder-Plugin ist aktiv (%s). Damit geschützte Inhalte nicht öffentlich werden, enthält die llms-full.txt nur Titel, Adressen und Beschreibungen.', 'mediabees-all-in-one' ),
						$members
					)
				);
			}
			if ( Llms_Txt::physical_file_exists() ) {
				Admin_Ui::notice( 'warning', __( 'Im Hauptverzeichnis der Website liegt bereits eine Datei llms.txt. Der Webserver liefert diese Datei aus, nicht die automatisch erzeugte. Lösche sie, um die automatische Version zu nutzen.', 'mediabees-all-in-one' ) );
			}

			Admin_Ui::toggle(
				array(
					'id'          => 'mbaio-seo-llms-enabled',
					'name'        => $option . '[llms_enabled]',
					'label'       => __( 'llms.txt erzeugen', 'mediabees-all-in-one' ),
					'description' => __( 'Liste aller Seiten mit Titel, Link und Beschreibung.', 'mediabees-all-in-one' ),
					'checked'     => $settings['llms_enabled'],
				)
			);
			Admin_Ui::toggle(
				array(
					'id'          => 'mbaio-seo-llms-full',
					'name'        => $option . '[llms_full_enabled]',
					'label'       => __( 'llms-full.txt erzeugen', 'mediabees-all-in-one' ),
					'description' => __( 'Zusätzlich der vollständige Textinhalt der Seiten (max. 100 pro Inhaltstyp).', 'mediabees-all-in-one' ),
					'checked'     => $settings['llms_full_enabled'],
				)
			);
			?>

			<fieldset class="mbaio-field">
				<legend class="mbaio-setting__label"><?php esc_html_e( 'Inhalte in der llms.txt', 'mediabees-all-in-one' ); ?></legend>
				<div class="mbaio-choices">
					<?php foreach ( $type_list as $type => $label ) : ?>
						<span class="mbaio-choice">
							<input type="checkbox" id="mbaio-seo-llms-type-<?php echo esc_attr( $type ); ?>" name="<?php echo esc_attr( $option ); ?>[llms_post_types][]" value="<?php echo esc_attr( $type ); ?>" <?php checked( in_array( $type, $settings['llms_post_types'], true ) ); ?> />
							<label for="mbaio-seo-llms-type-<?php echo esc_attr( $type ); ?>"><?php echo esc_html( $label ); ?></label>
						</span>
					<?php endforeach; ?>
				</div>
			</fieldset>

			<div class="mbaio-field">
				<label class="mbaio-setting__label" for="mbaio-seo-llms-intro"><?php esc_html_e( 'Einleitungstext', 'mediabees-all-in-one' ); ?></label>
				<p class="mbaio-setting__desc" id="mbaio-seo-llms-intro-desc"><?php esc_html_e( 'Optional. Beschreibe kurz, wer ihr seid, was ihr anbietet und für wen. Erscheint oben in der llms.txt unter dem Namen und dem Untertitel der Website. Maximal 2000 Zeichen.', 'mediabees-all-in-one' ); ?></p>
				<textarea id="mbaio-seo-llms-intro" class="mbaio-textarea" name="<?php echo esc_attr( $option ); ?>[llms_intro]" rows="6" maxlength="2000" aria-describedby="mbaio-seo-llms-intro-desc"><?php echo esc_textarea( $settings['llms_intro'] ); ?></textarea>
			</div>

			<?php if ( $settings['llms_enabled'] || $settings['llms_full_enabled'] ) : ?>
				<div class="mbaio-field">
					<p class="mbaio-setting__label"><?php esc_html_e( 'Ansehen', 'mediabees-all-in-one' ); ?></p>
					<ul class="mbaio-links">
						<?php if ( $settings['llms_enabled'] ) : ?>
							<li><a class="mbaio-link" href="<?php echo esc_url( $llms_url ); ?>" target="_blank" rel="noopener"><?php echo esc_html( $llms_url ); ?> <span class="screen-reader-text"><?php echo esc_html( $new_tab ); ?></span><span class="dashicons dashicons-external" aria-hidden="true"></span></a></li>
						<?php endif; ?>
						<?php if ( $settings['llms_full_enabled'] ) : ?>
							<li><a class="mbaio-link" href="<?php echo esc_url( $full_url ); ?>" target="_blank" rel="noopener"><?php echo esc_html( $full_url ); ?> <span class="screen-reader-text"><?php echo esc_html( $new_tab ); ?></span><span class="dashicons dashicons-external" aria-hidden="true"></span></a></li>
						<?php endif; ?>
					</ul>
				</div>
			<?php endif; ?>

			<?php Admin_Ui::card_end(); ?>

		</form>
		<?php
		$this->render_import();
		$this->render_export();
		Admin_Ui::page_end();
	}

	/**
	 * Karte „Übernahme aus anderen SEO-Plugins“.
	 */
	private function render_import(): void {
		$sources  = Importer::detect();
		$has_redr = Plugin::instance()->registry()->is_enabled( 'redirects' );
		Admin_Ui::card_start(
			'mbaio-seo-import',
			__( 'Übernahme aus anderen SEO-Plugins', 'mediabees-all-in-one' ),
			__( 'Übernimmt SEO-Titel, Beschreibungen, Fokus-Keywords, Canonical, noindex/nofollow und Social-Media-Angaben der Seiten aus Yoast SEO oder Rank Math – auf Wunsch auch allgemeine Einstellungen (Firmenangaben, Verifizierung, Standard-Bild, Trennzeichen) und Weiterleitungen. Das andere Plugin muss dafür nicht aktiv sein. Übernommen wird nur, was hier noch leer ist; vorhandene Angaben bleiben unverändert. Die Übernahme kann gefahrlos wiederholt werden.', 'mediabees-all-in-one' )
		);
		if ( ! $sources ) {
			echo '<p class="mbaio-card__desc">' . esc_html__( 'Keine Daten von Yoast SEO oder Rank Math gefunden.', 'mediabees-all-in-one' ) . '</p>';
			Admin_Ui::card_end();
			return;
		}
		?>
		<ul class="mbaio-seo-import">
			<?php foreach ( $sources as $key => $source ) : ?>
				<li>
					<div>
						<strong><?php echo esc_html( $source['name'] ); ?></strong>
						<span>
							<?php
							/* translators: %d: Anzahl */
							echo esc_html( sprintf( _n( '%d Seite bzw. Beitrag mit SEO-Daten', '%d Seiten bzw. Beiträge mit SEO-Daten', $source['posts'], 'mediabees-all-in-one' ), $source['posts'] ) );
							if ( $source['redirects'] ) {
								/* translators: %d: Anzahl */
								echo esc_html( ' · ' . sprintf( _n( '%d Weiterleitung', '%d Weiterleitungen', $source['redirects'], 'mediabees-all-in-one' ), $source['redirects'] ) );
							}
							if ( $source['settings'] ) {
								echo esc_html( ' · ' . implode( ', ', $source['settings'] ) );
							}
							?>
						</span>
					</div>
					<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" data-mbaio-confirm="<?php echo esc_attr( sprintf( /* translators: %s: Plugin */ __( 'SEO-Daten aus %s übernehmen? Bereits vorhandene Angaben bleiben unverändert.', 'mediabees-all-in-one' ), $source['name'] ) ); ?>">
						<input type="hidden" name="action" value="<?php echo esc_attr( self::ACTION_IMPORT ); ?>" />
						<input type="hidden" name="source" value="<?php echo esc_attr( $key ); ?>" />
						<?php wp_nonce_field( self::ACTION_IMPORT ); ?>
						<?php if ( $source['settings'] ) : ?>
							<span class="mbaio-choice">
								<input type="checkbox" id="mbaio-seo-import-settings-<?php echo esc_attr( $key ); ?>" name="settings" value="1" checked />
								<label for="mbaio-seo-import-settings-<?php echo esc_attr( $key ); ?>"><?php esc_html_e( 'Allgemeine Einstellungen übernehmen', 'mediabees-all-in-one' ); ?></label>
							</span>
						<?php endif; ?>
						<?php if ( $source['redirects'] ) : ?>
							<span class="mbaio-choice">
								<input type="checkbox" id="mbaio-seo-import-redirects-<?php echo esc_attr( $key ); ?>" name="redirects" value="1" <?php checked( $has_redr ); ?> <?php disabled( ! $has_redr ); ?> />
								<label for="mbaio-seo-import-redirects-<?php echo esc_attr( $key ); ?>"><?php esc_html_e( 'Weiterleitungen übernehmen', 'mediabees-all-in-one' ); ?></label>
							</span>
						<?php endif; ?>
						<button type="submit" class="button mbaio-button-ghost">
							<?php
							/* translators: %s: Plugin */
							echo esc_html( sprintf( __( 'Aus %s übernehmen', 'mediabees-all-in-one' ), $source['name'] ) );
							?>
						</button>
					</form>
				</li>
			<?php endforeach; ?>
		</ul>
		<?php
		$any_redirects = array_sum( array_column( $sources, 'redirects' ) ) > 0;
		if ( $any_redirects && ! $has_redr ) {
			Admin_Ui::notice( 'info', __( 'Um auch die Weiterleitungen zu übernehmen, schalte zuerst das Modul „Weiterleitungen“ ein.', 'mediabees-all-in-one' ) );
		}
		Admin_Ui::card_end();
	}

	/**
	 * Karte „Archive und Sonderseiten“.
	 *
	 * @param array<string, bool|string> $archives Einstellungen.
	 * @param string                     $option   Optionsname.
	 */
	private function render_archives( array $archives, string $option ): void {
		$a = $option . '[archives]';
		Admin_Ui::card_start(
			'mbaio-seo-archives',
			__( 'Archive und Sonderseiten', 'mediabees-all-in-one' ),
			__( 'WordPress legt neben Seiten und Beiträgen viele automatische Seiten an – Übersichten pro Kategorie, Schlagwort, Autor oder Monat und eine eigene Seite für jedes Bild. Meist sind das dünne oder doppelte Inhalte, die bei Google nichts bringen. Ausgeschaltete Bereiche bekommen „noindex“ und erscheinen nicht mehr in der Sitemap.', 'mediabees-all-in-one' )
		);
		Admin_Ui::toggle(
			array(
				'id'          => 'mbaio-seo-arch-enabled',
				'name'        => $a . '[enabled]',
				'label'       => __( 'Archive und Sonderseiten steuern', 'mediabees-all-in-one' ),
				'description' => __( 'Aus = WordPress-Standard: Alles darf in Google erscheinen. Beim Einschalten sind die empfohlenen Werte schon ausgewählt.', 'mediabees-all-in-one' ),
				'checked'     => $archives['enabled'],
			)
		);
		?>
		<div id="mbaio-seo-arch-fields" class="mbaio-seo-sub">
			<h3 class="mbaio-seo-sub__title"><?php esc_html_e( 'Was soll in Google erscheinen?', 'mediabees-all-in-one' ); ?></h3>
			<?php
			$toggles = array(
				'category' => array(
					__( 'Kategorien', 'mediabees-all-in-one' ),
					__( 'Übersichtsseiten der Beitragskategorien, z. B. /category/news/. Sinnvoll, wenn es einen Blog oder Referenzen mit Kategorien gibt. Empfohlen: an.', 'mediabees-all-in-one' ),
				),
				'post_tag' => array(
					__( 'Schlagwörter', 'mediabees-all-in-one' ),
					__( 'Übersichtsseiten der Schlagwörter (Tags), z. B. /tag/tipps/. Meist sehr dünn und doppelt zu den Kategorien. Empfohlen: aus.', 'mediabees-all-in-one' ),
				),
				'date'     => array(
					__( 'Datumsarchive', 'mediabees-all-in-one' ),
					__( 'Beiträge nach Jahr und Monat, z. B. /2026/10/. Doppelt zum Blog. Empfohlen: aus.', 'mediabees-all-in-one' ),
				),
			);
			foreach ( $toggles as $key => $field ) {
				Admin_Ui::toggle(
					array(
						'id'          => 'mbaio-seo-arch-' . str_replace( '_', '-', $key ),
						'name'        => $a . '[' . $key . ']',
						'label'       => $field[0],
						'description' => $field[1],
						'checked'     => $archives[ $key ],
					)
				);
			}

			self::select_row(
				'mbaio-seo-arch-author',
				$a . '[author]',
				__( 'Autorenarchive', 'mediabees-all-in-one' ),
				__( 'Übersicht pro Autor, z. B. /author/mediabees/. Bei Websites mit einem oder gar keinem Blog-Autor doppelt zum Blog – und die Adresse verrät den Benutzernamen. „Abschalten“ zeigt dort „Seite nicht gefunden“. Empfohlen: nicht in Google anzeigen.', 'mediabees-all-in-one' ),
				(string) $archives['author'],
				array(
					'index'   => __( 'In Google anzeigen', 'mediabees-all-in-one' ),
					'noindex' => __( 'Nicht in Google anzeigen', 'mediabees-all-in-one' ),
					'off'     => __( 'Abschalten (Seite nicht gefunden)', 'mediabees-all-in-one' ),
				)
			);
			self::select_row(
				'mbaio-seo-arch-attachment',
				$a . '[attachment]',
				__( 'Anhangseiten', 'mediabees-all-in-one' ),
				__( 'Die Einzelseite, die WordPress zu jedem Bild und jeder Datei der Mediathek anlegt – fast ohne Inhalt. Mit „Weiterleiten“ führt die Adresse direkt zur Datei (301). Empfohlen: weiterleiten.', 'mediabees-all-in-one' ),
				(string) $archives['attachment'],
				array(
					'redirect' => __( 'Auf die Datei weiterleiten', 'mediabees-all-in-one' ),
					'noindex'  => __( 'Nicht in Google anzeigen', 'mediabees-all-in-one' ),
					'index'    => __( 'In Google anzeigen', 'mediabees-all-in-one' ),
				)
			);

			Admin_Ui::toggle(
				array(
					'id'          => 'mbaio-seo-arch-templates',
					'name'        => $a . '[templates]',
					'label'       => __( 'Elementor-Vorlagen', 'mediabees-all-in-one' ),
					'description' => __( 'Vorlagen aus der Elementor-Bibliothek wie Header, Footer, Popups und Abschnitte. Sie haben eine eigene Adresse, gehören aber nie in die Suche. Empfohlen: aus.', 'mediabees-all-in-one' ),
					'checked'     => $archives['templates'],
				)
			);
			Admin_Ui::toggle(
				array(
					'id'          => 'mbaio-seo-arch-landing',
					'name'        => $a . '[landing]',
					'label'       => __( 'Elementor-Landingpages', 'mediabees-all-in-one' ),
					'description' => __( 'Landingpages, die mit Elementor angelegt wurden (falls genutzt). Aus, wenn sie nur für Werbeanzeigen gedacht sind. Empfohlen: an.', 'mediabees-all-in-one' ),
					'checked'     => $archives['landing'],
				)
			);
			?>
			<p class="mbaio-setting__desc"><?php esc_html_e( 'Die Ergebnisse der Website-Suche setzt WordPress schon von sich aus auf „noindex“.', 'mediabees-all-in-one' ); ?></p>
		</div>
		<?php
		Admin_Ui::card_end();
	}

	/**
	 * Auswahlfeld als Einstellungszeile.
	 *
	 * @param string                $id      ID.
	 * @param string                $name    Feldname.
	 * @param string                $label   Beschriftung.
	 * @param string                $desc    Beschreibung.
	 * @param string                $value   Aktueller Wert.
	 * @param array<string, string> $choices Wert => Beschriftung.
	 */
	private static function select_row( string $id, string $name, string $label, string $desc, string $value, array $choices ): void {
		?>
		<div class="mbaio-setting">
			<div class="mbaio-setting__text">
				<label class="mbaio-setting__label" for="<?php echo esc_attr( $id ); ?>"><?php echo esc_html( $label ); ?></label>
				<p class="mbaio-setting__desc" id="<?php echo esc_attr( $id ); ?>-desc"><?php echo esc_html( $desc ); ?></p>
			</div>
			<select id="<?php echo esc_attr( $id ); ?>" class="mbaio-select" name="<?php echo esc_attr( $name ); ?>" aria-describedby="<?php echo esc_attr( $id ); ?>-desc">
				<?php foreach ( $choices as $key => $text ) : ?>
					<option value="<?php echo esc_attr( $key ); ?>" <?php selected( $value, $key ); ?>><?php echo esc_html( $text ); ?></option>
				<?php endforeach; ?>
			</select>
		</div>
		<?php
	}

	/**
	 * Karte „Wechsel zu einem anderen SEO-Plugin“.
	 */
	private function render_export(): void {
		$has_redr = Plugin::instance()->registry()->is_enabled( 'redirects' );
		Admin_Ui::card_start(
			'mbaio-seo-export',
			__( 'Wechsel zu einem anderen SEO-Plugin', 'mediabees-all-in-one' ),
			__( 'Falls eine Website später ohne dieses Plugin weiterlaufen soll: Überträgt SEO-Titel, Beschreibungen, Fokus-Keywords, Canonical, noindex/nofollow und Social-Media-Angaben aller Seiten und Beiträge in die Felder von Yoast SEO oder Rank Math. Wird das Plugin danach installiert, sind die Angaben sofort da. Angaben, die dort schon vorhanden sind, bleiben unverändert; die eigenen Angaben hier bleiben ebenfalls erhalten. Am besten vor der Installation des anderen Plugins ausführen.', 'mediabees-all-in-one' )
		);
		?>
		<ul class="mbaio-seo-import">
			<?php foreach ( Importer::SOURCES as $target ) : ?>
				<li>
					<div>
						<strong><?php echo esc_html( Importer::name( $target ) ); ?></strong>
						<span>
							<?php
							echo esc_html(
								'yoast' === $target
									? __( 'Weitere Fokus-Keywords übernimmt nur Yoast SEO Premium.', 'mediabees-all-in-one' )
									: __( 'Alle Fokus-Keywords werden übernommen.', 'mediabees-all-in-one' )
							);
							?>
						</span>
					</div>
					<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" data-mbaio-confirm="<?php echo esc_attr( sprintf( /* translators: %s: Plugin */ __( 'SEO-Angaben für %s vorbereiten? Vorhandene Angaben dort bleiben unverändert.', 'mediabees-all-in-one' ), Importer::name( $target ) ) ); ?>">
						<input type="hidden" name="action" value="<?php echo esc_attr( self::ACTION_EXPORT ); ?>" />
						<input type="hidden" name="target" value="<?php echo esc_attr( $target ); ?>" />
						<?php wp_nonce_field( self::ACTION_EXPORT ); ?>
						<button type="submit" class="button mbaio-button-ghost">
							<?php
							/* translators: %s: Plugin */
							echo esc_html( sprintf( __( 'Für %s vorbereiten', 'mediabees-all-in-one' ), Importer::name( $target ) ) );
							?>
						</button>
					</form>
				</li>
			<?php endforeach; ?>
		</ul>
		<ul class="mbaio-seo-export-notes">
			<li>
				<?php esc_html_e( 'Weiterleitungen:', 'mediabees-all-in-one' ); ?>
				<?php if ( $has_redr && class_exists( \MediaBees\AIO\Modules\Redirects\Settings_Page::class ) ) : ?>
					<a class="mbaio-link" href="<?php echo esc_url( \MediaBees\AIO\Modules\Redirects\Settings_Page::url( array(), 'mbaio-redirects-csv' ) ); ?>"><?php esc_html_e( 'als CSV-Datei exportieren', 'mediabees-all-in-one' ); ?></a>
				<?php else : ?>
					<?php esc_html_e( 'im Modul „Weiterleitungen“ als CSV-Datei exportieren', 'mediabees-all-in-one' ); ?>
				<?php endif; ?>
				<?php esc_html_e( '– fast jedes Weiterleitungs-Plugin kann CSV einlesen (Yoast nur in der Premium-Version).', 'mediabees-all-in-one' ); ?>
			</li>
			<li><?php esc_html_e( 'Allgemeine Einstellungen wie Firmenangaben, Verifizierungscodes und das Standardbild bitte im neuen Plugin einmal eintragen.', 'mediabees-all-in-one' ); ?></li>
			<li><?php esc_html_e( 'Ist Yoast SEO schon installiert, danach dort unter „Werkzeuge“ die SEO-Datenoptimierung starten, damit Yoast die Angaben einliest.', 'mediabees-all-in-one' ); ?></li>
		</ul>
		<?php
		Admin_Ui::card_end();
	}

	/**
	 * Karte „Social-Media-Vorschau“.
	 *
	 * @param array<string, mixed> $settings Einstellungen.
	 * @param string               $option   Optionsname.
	 */
	private function render_social( array $settings, string $option ): void {
		$new_tab = __( '(öffnet in neuem Tab)', 'mediabees-all-in-one' );
		Admin_Ui::card_start(
			'mbaio-seo-social',
			__( 'Social-Media-Vorschau (Open Graph)', 'mediabees-all-in-one' ),
			__( 'Titel, Beschreibung und Bild, die LinkedIn, WhatsApp, Facebook, X und andere anzeigen, wenn ein Link geteilt wird. Pro Seite lassen sich die Angaben in der SEO-Box anpassen – sonst werden SEO-Titel, Meta-Description und Beitragsbild verwendet.', 'mediabees-all-in-one' )
		);
		Admin_Ui::toggle(
			array(
				'id'          => 'mbaio-seo-og',
				'name'        => $option . '[og_enabled]',
				'label'       => __( 'Social-Media-Vorschau ausgeben', 'mediabees-all-in-one' ),
				'description' => __( 'Fügt Seiten und Beiträgen die Open-Graph-Angaben hinzu.', 'mediabees-all-in-one' ),
				'checked'     => $settings['og_enabled'],
			)
		);
		Admin_Ui::image_field(
			array(
				'id'          => 'mbaio-seo-og-image',
				'name'        => $option . '[og_image]',
				'label'       => __( 'Standardbild', 'mediabees-all-in-one' ),
				'description' => __( 'Für Seiten ohne eigenes Social-Media-Bild und ohne Beitragsbild, z. B. ein Foto mit Logo. Ideal: 1200 × 630 Pixel als JPG oder PNG.', 'mediabees-all-in-one' ),
				'value'       => $settings['og_image'],
				'recommend'   => array( Open_Graph::IMAGE_WIDTH, Open_Graph::IMAGE_HEIGHT ),
			)
		);
		?>
		<p class="mbaio-setting__desc">
			<?php esc_html_e( 'Facebook und LinkedIn merken sich eine Vorschau eine Weile. Nach Änderungen lässt sie sich dort neu laden:', 'mediabees-all-in-one' ); ?>
			<a class="mbaio-link" href="https://developers.facebook.com/tools/debug/" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Facebook Sharing Debugger', 'mediabees-all-in-one' ); ?><span class="screen-reader-text"> <?php echo esc_html( $new_tab ); ?></span></a>,
			<a class="mbaio-link" href="https://www.linkedin.com/post-inspector/" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'LinkedIn Post Inspector', 'mediabees-all-in-one' ); ?><span class="screen-reader-text"> <?php echo esc_html( $new_tab ); ?></span></a>.
		</p>
		<?php
		Admin_Ui::card_end();
	}

	/**
	 * Karte „Website-Verifizierung“.
	 *
	 * @param array<string, mixed> $settings Einstellungen.
	 * @param string               $option   Optionsname.
	 */
	private function render_verification( array $settings, string $option ): void {
		Admin_Ui::card_start(
			'mbaio-seo-verify',
			__( 'Website-Verifizierung', 'mediabees-all-in-one' ),
			__( 'Bestätigt Google, Bing oder Pinterest, dass die Website dir gehört. Wähle dort die Methode „HTML-Tag“ und füge den Code oder gleich das ganze Meta-Tag ein – der Code wird automatisch herausgelöst. Die Tags stehen nur auf der Startseite.', 'mediabees-all-in-one' )
		);
		$fields = array(
			'verify_google'    => array(
				__( 'Google Search Console', 'mediabees-all-in-one' ),
				__( 'Property vom Typ „URL-Präfix“ anlegen, dann „HTML-Tag“. (Eine Domain-Property braucht stattdessen einen DNS-Eintrag beim Hoster.)', 'mediabees-all-in-one' ),
			),
			'verify_bing'      => array(
				__( 'Bing Webmaster Tools', 'mediabees-all-in-one' ),
				__( 'Methode „HTML-Meta-Tag“ (msvalidate.01). Tipp: Bing kann die Website auch direkt aus der Search Console übernehmen.', 'mediabees-all-in-one' ),
			),
			'verify_pinterest' => array(
				__( 'Pinterest', 'mediabees-all-in-one' ),
				__( 'Einstellungen → Beanspruchte Konten → Website beanspruchen → „HTML-Tag hinzufügen“.', 'mediabees-all-in-one' ),
			),
		);
		foreach ( $fields as $key => $field ) {
			Admin_Ui::text_field(
				array(
					'id'          => 'mbaio-seo-' . str_replace( '_', '-', $key ),
					'name'        => $option . '[' . $key . ']',
					'label'       => $field[0],
					'description' => $field[1],
					'value'       => $settings[ $key ],
					'attrs'       => array(
						'autocomplete' => 'off',
						'spellcheck'   => 'false',
						'placeholder'  => __( 'Code oder Meta-Tag', 'mediabees-all-in-one' ),
					),
				)
			);
		}
		Admin_Ui::card_end();
	}

	/**
	 * Karte „Firmenangaben für Google“.
	 *
	 * @param array<string, mixed> $settings Einstellungen.
	 * @param string               $option   Optionsname.
	 */
	private function render_schema( array $settings, string $option ): void {
		$type    = (string) $settings['schema_type'];
		$org     = $settings['org'];
		$o       = $option . '[org]';
		$local   = Schema::is_local( $type );
		$new_tab = __( '(öffnet in neuem Tab)', 'mediabees-all-in-one' );
		$types   = Schema::types();

		Admin_Ui::card_start(
			'mbaio-seo-schema',
			__( 'Firmenangaben für Google (strukturierte Daten)', 'mediabees-all-in-one' ),
			__( 'Beschreibt dein Unternehmen in einer Form, die Suchmaschinen sicher verstehen: Name, Logo, Adresse, Öffnungszeiten und Profile. Das hilft Google, die Website deinem Unternehmen zuzuordnen – etwa für das Logo in den Suchergebnissen und lokale Suchen. Die Angaben stehen unsichtbar im Code der Startseite.', 'mediabees-all-in-one' )
		);
		?>
		<div class="mbaio-setting">
			<div class="mbaio-setting__text">
				<label class="mbaio-setting__label" for="mbaio-seo-schema-type"><?php esc_html_e( 'Art des Unternehmens', 'mediabees-all-in-one' ); ?></label>
				<p class="mbaio-setting__desc" id="mbaio-seo-schema-type-desc"><?php esc_html_e( 'Mit Ladenlokal, Praxis oder Werkstatt, die Kunden besuchen können: die passende Branche oder „Lokales Unternehmen“. Sonst „Unternehmen ohne Ladenlokal“.', 'mediabees-all-in-one' ); ?></p>
			</div>
			<select id="mbaio-seo-schema-type" class="mbaio-select" name="<?php echo esc_attr( $option ); ?>[schema_type]" aria-describedby="mbaio-seo-schema-type-desc">
				<option value="" <?php selected( $type, '' ); ?>><?php esc_html_e( 'Keine Firmenangaben ausgeben', 'mediabees-all-in-one' ); ?></option>
				<?php foreach ( $types as $value => $label ) : ?>
					<option value="<?php echo esc_attr( $value ); ?>" data-local="<?php echo Schema::is_local( $value ) ? '1' : '0'; ?>" <?php selected( $type, $value ); ?>><?php echo esc_html( $label ); ?></option>
				<?php endforeach; ?>
			</select>
		</div>

		<div id="mbaio-seo-org" <?php echo '' === $type ? 'hidden' : ''; ?>>
			<div class="mbaio-seo-sub">
				<h3 class="mbaio-seo-sub__title"><?php esc_html_e( 'Unternehmen', 'mediabees-all-in-one' ); ?></h3>
				<?php
				Admin_Ui::text_field(
					array(
						'id'          => 'mbaio-seo-org-name',
						'name'        => $o . '[name]',
						'label'       => __( 'Name', 'mediabees-all-in-one' ),
						'description' => __( 'Offizieller Name, z. B. „Muster GmbH“. Leer = Name der Website.', 'mediabees-all-in-one' ),
						'value'       => $org['name'],
						'attrs'       => array(
							'placeholder'  => Meta::site_name(),
							'autocomplete' => 'organization',
							'maxlength'    => '200',
						),
					)
				);
				Admin_Ui::image_field(
					array(
						'id'          => 'mbaio-seo-org-logo',
						'name'        => $o . '[logo]',
						'label'       => __( 'Logo', 'mediabees-all-in-one' ),
						'description' => __( 'Mindestens 112 × 112 Pixel, als PNG, JPG oder WebP. Leer = Logo aus dem Theme bzw. Website-Icon.', 'mediabees-all-in-one' ),
						'value'       => $org['logo'],
					)
				);
				Admin_Ui::text_field(
					array(
						'id'          => 'mbaio-seo-org-phone',
						'name'        => $o . '[phone]',
						'label'       => __( 'Telefon', 'mediabees-all-in-one' ),
						'description' => __( 'Am besten international, z. B. „+49 30 1234567“.', 'mediabees-all-in-one' ),
						'value'       => $org['phone'],
						'type'        => 'tel',
						'attrs'       => array(
							'autocomplete' => 'tel',
							'maxlength'    => '40',
						),
					)
				);
				Admin_Ui::text_field(
					array(
						'id'    => 'mbaio-seo-org-email',
						'name'  => $o . '[email]',
						'label' => __( 'E-Mail', 'mediabees-all-in-one' ),
						'value' => $org['email'],
						'type'  => 'email',
						'attrs' => array(
							'autocomplete' => 'email',
							'maxlength'    => '100',
						),
					)
				);
				?>
			</div>

			<div class="mbaio-seo-sub">
				<h3 class="mbaio-seo-sub__title"><?php esc_html_e( 'Adresse', 'mediabees-all-in-one' ); ?></h3>
				<?php
				$address = array(
					'street'      => array( __( 'Straße und Hausnummer', 'mediabees-all-in-one' ), 'address-line1', '200' ),
					'postal_code' => array( __( 'PLZ', 'mediabees-all-in-one' ), 'postal-code', '12' ),
					'city'        => array( __( 'Ort', 'mediabees-all-in-one' ), 'address-level2', '100' ),
					'region'      => array( __( 'Bundesland / Kanton (optional)', 'mediabees-all-in-one' ), 'address-level1', '100' ),
				);
				foreach ( $address as $key => $field ) {
					Admin_Ui::text_field(
						array(
							'id'    => 'mbaio-seo-org-' . str_replace( '_', '-', $key ),
							'name'  => $o . '[' . $key . ']',
							'label' => $field[0],
							'value' => $org[ $key ],
							'attrs' => array(
								'autocomplete' => $field[1],
								'maxlength'    => $field[2],
							),
						)
					);
				}
				$countries = self::countries();
				if ( ! isset( $countries[ $org['country'] ] ) ) {
					$countries[ $org['country'] ] = $org['country'];
				}
				?>
				<div class="mbaio-setting">
					<div class="mbaio-setting__text">
						<label class="mbaio-setting__label" for="mbaio-seo-org-country"><?php esc_html_e( 'Land', 'mediabees-all-in-one' ); ?></label>
					</div>
					<select id="mbaio-seo-org-country" class="mbaio-select" name="<?php echo esc_attr( $o ); ?>[country]" autocomplete="country">
						<?php foreach ( $countries as $code => $label ) : ?>
							<option value="<?php echo esc_attr( $code ); ?>" <?php selected( $org['country'], $code ); ?>><?php echo esc_html( $label ); ?></option>
						<?php endforeach; ?>
					</select>
				</div>
			</div>

			<div class="mbaio-seo-sub" id="mbaio-seo-local" <?php echo $local ? '' : 'hidden'; ?>>
				<h3 class="mbaio-seo-sub__title"><?php esc_html_e( 'Lokales Unternehmen', 'mediabees-all-in-one' ); ?></h3>
				<?php
				Admin_Ui::text_field(
					array(
						'id'          => 'mbaio-seo-org-lat',
						'name'        => $o . '[latitude]',
						'label'       => __( 'Breitengrad (optional)', 'mediabees-all-in-one' ),
						'description' => __( 'Genaue Lage, z. B. 52.520008. In Google Maps: Rechtsklick auf den Ort, dann auf die Zahlen klicken – sie werden kopiert (erste Zahl).', 'mediabees-all-in-one' ),
						'value'       => $org['latitude'],
						'attrs'       => array(
							'inputmode' => 'decimal',
							'maxlength' => '20',
						),
					)
				);
				Admin_Ui::text_field(
					array(
						'id'          => 'mbaio-seo-org-lng',
						'name'        => $o . '[longitude]',
						'label'       => __( 'Längengrad (optional)', 'mediabees-all-in-one' ),
						'description' => __( 'Die zweite Zahl, z. B. 13.404954.', 'mediabees-all-in-one' ),
						'value'       => $org['longitude'],
						'attrs'       => array(
							'inputmode' => 'decimal',
							'maxlength' => '20',
						),
					)
				);
				Admin_Ui::text_field(
					array(
						'id'          => 'mbaio-seo-org-price',
						'name'        => $o . '[price_range]',
						'label'       => __( 'Preisniveau (optional)', 'mediabees-all-in-one' ),
						'description' => __( 'Z. B. „€€“ oder „10–30 €“.', 'mediabees-all-in-one' ),
						'value'       => $org['price_range'],
						'attrs'       => array( 'maxlength' => '30' ),
					)
				);
				$this->render_hours( $org['hours'], $o );
				?>
			</div>

			<div class="mbaio-seo-sub">
				<h3 class="mbaio-seo-sub__title"><label for="mbaio-seo-org-profiles"><?php esc_html_e( 'Profile', 'mediabees-all-in-one' ); ?></label></h3>
				<p class="mbaio-setting__desc" id="mbaio-seo-org-profiles-desc">
					<?php
					/* translators: %d: Höchstzahl */
					echo esc_html( sprintf( __( 'Eine Adresse pro Zeile: Google-Unternehmensprofil, LinkedIn, Instagram, Facebook, YouTube, Xing usw. Höchstens %d.', 'mediabees-all-in-one' ), Schema::MAX_PROFILES ) );
					?>
				</p>
				<textarea id="mbaio-seo-org-profiles" class="mbaio-textarea mbaio-seo-profiles" name="<?php echo esc_attr( $o ); ?>[profiles]" rows="4" spellcheck="false" autocomplete="off" aria-describedby="mbaio-seo-org-profiles-desc"><?php echo esc_textarea( implode( "\n", $org['profiles'] ) ); ?></textarea>
			</div>

			<?php
			$graph = Schema::graph( $settings );
			$notes = Schema::check( $settings );
			if ( null !== $graph ) :
				$labels = array(
					'info'    => __( 'Hinweis', 'mediabees-all-in-one' ),
					'warning' => __( 'Prüfen', 'mediabees-all-in-one' ),
				);
				$home   = home_url( '/' );
				?>
				<div class="mbaio-seo-sub">
					<h3 class="mbaio-seo-sub__title"><?php esc_html_e( 'Prüfung der gespeicherten Angaben', 'mediabees-all-in-one' ); ?></h3>
					<?php if ( $notes ) : ?>
						<ul class="mbaio-seo-notes">
							<?php foreach ( $notes as $note ) : ?>
								<li><span class="mbaio-badge mbaio-badge--<?php echo esc_attr( $note['level'] ); ?>"><?php echo esc_html( $labels[ $note['level'] ] ); ?></span><span><?php echo esc_html( $note['text'] ); ?></span></li>
							<?php endforeach; ?>
						</ul>
					<?php else : ?>
						<p class="mbaio-setting__desc"><?php esc_html_e( 'Alle wichtigen Angaben sind vorhanden.', 'mediabees-all-in-one' ); ?></p>
					<?php endif; ?>
					<details class="mbaio-details">
						<summary><?php esc_html_e( 'Erzeugten Code ansehen', 'mediabees-all-in-one' ); ?></summary>
						<pre class="mbaio-code"><?php echo esc_html( Schema::encode( $graph, true ) ); ?></pre>
					</details>
					<p class="mbaio-seo-test">
						<a class="mbaio-link" href="<?php echo esc_url( 'https://search.google.com/test/rich-results?url=' . rawurlencode( $home ) ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Mit Google testen', 'mediabees-all-in-one' ); ?><span class="screen-reader-text"> <?php echo esc_html( $new_tab ); ?></span><span class="dashicons dashicons-external" aria-hidden="true"></span></a>
						<a class="mbaio-link" href="<?php echo esc_url( 'https://validator.schema.org/#url=' . rawurlencode( $home ) ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Mit dem Schema-Validator testen', 'mediabees-all-in-one' ); ?><span class="screen-reader-text"> <?php echo esc_html( $new_tab ); ?></span><span class="dashicons dashicons-external" aria-hidden="true"></span></a>
					</p>
				</div>
			<?php endif; ?>
		</div>
		<?php
		Admin_Ui::card_end();
	}

	/**
	 * Tabelle der Öffnungszeiten.
	 *
	 * @param array<string, array<int, array{open:string, close:string}>> $hours Gespeicherte Zeiten.
	 * @param string                                                         $name  Feldname-Präfix.
	 */
	private function render_hours( array $hours, string $name ): void {
		$days = Schema::day_labels();
		?>
		<fieldset class="mbaio-field mbaio-hours-field">
			<legend class="mbaio-setting__label"><?php esc_html_e( 'Öffnungszeiten', 'mediabees-all-in-one' ); ?></legend>
			<p class="mbaio-setting__desc" id="mbaio-seo-hours-desc"><?php esc_html_e( 'Leere Felder = geschlossen. Der zweite Zeitraum ist für eine Mittagspause gedacht. Endet ein Zeitraum nach Mitternacht, einfach die frühere Uhrzeit als Ende eintragen (z. B. 18:00 bis 02:00).', 'mediabees-all-in-one' ); ?></p>
			<table class="mbaio-hours" aria-describedby="mbaio-seo-hours-desc">
				<thead>
					<tr>
						<th scope="col"><?php esc_html_e( 'Tag', 'mediabees-all-in-one' ); ?></th>
						<th scope="col"><?php esc_html_e( 'Zeitraum 1', 'mediabees-all-in-one' ); ?></th>
						<th scope="col"><?php esc_html_e( 'Zeitraum 2 (optional)', 'mediabees-all-in-one' ); ?></th>
					</tr>
				</thead>
				<tbody>
					<?php foreach ( $days as $day => $label ) : ?>
						<tr data-day="<?php echo esc_attr( $day ); ?>">
							<th scope="row"><?php echo esc_html( $label ); ?></th>
							<?php for ( $i = 0; $i < Schema::RANGES_PER_DAY; $i++ ) : ?>
								<?php
								$range = $hours[ $day ][ $i ] ?? array(
									'open'  => '',
									'close' => '',
								);
								$base  = $name . '[hours][' . $day . '][' . $i . ']';
								?>
								<td>
									<span class="mbaio-hours__range">
										<input type="time" name="<?php echo esc_attr( $base ); ?>[open]" value="<?php echo esc_attr( $range['open'] ); ?>" aria-label="<?php echo esc_attr( sprintf( /* translators: 1: Wochentag, 2: Nummer des Zeitraums */ __( '%1$s, Zeitraum %2$d: öffnet', 'mediabees-all-in-one' ), $label, $i + 1 ) ); ?>" />
										<span aria-hidden="true">–</span>
										<input type="time" name="<?php echo esc_attr( $base ); ?>[close]" value="<?php echo esc_attr( $range['close'] ); ?>" aria-label="<?php echo esc_attr( sprintf( /* translators: 1: Wochentag, 2: Nummer des Zeitraums */ __( '%1$s, Zeitraum %2$d: schließt', 'mediabees-all-in-one' ), $label, $i + 1 ) ); ?>" />
									</span>
								</td>
							<?php endfor; ?>
						</tr>
					<?php endforeach; ?>
				</tbody>
			</table>
			<div class="mbaio-hours-tools">
				<button type="button" class="button mbaio-button-ghost" id="mbaio-seo-hours-copy" data-done="<?php esc_attr_e( 'Zeiten von Montag auf Dienstag bis Freitag übertragen.', 'mediabees-all-in-one' ); ?>" hidden><?php esc_html_e( 'Montag auf Di–Fr übertragen', 'mediabees-all-in-one' ); ?></button>
				<button type="button" class="button mbaio-button-ghost" id="mbaio-seo-hours-clear" data-done="<?php esc_attr_e( 'Alle Öffnungszeiten geleert.', 'mediabees-all-in-one' ); ?>" hidden><?php esc_html_e( 'Alle leeren', 'mediabees-all-in-one' ); ?></button>
			</div>
			<p class="screen-reader-text" id="mbaio-seo-hours-status" role="status" aria-live="polite"></p>
		</fieldset>
		<?php
	}

	/**
	 * Länderauswahl (ISO-Code => Name).
	 *
	 * @return array<string, string>
	 */
	private static function countries(): array {
		return array(
			'DE' => __( 'Deutschland', 'mediabees-all-in-one' ),
			'AT' => __( 'Österreich', 'mediabees-all-in-one' ),
			'CH' => __( 'Schweiz', 'mediabees-all-in-one' ),
			'LI' => __( 'Liechtenstein', 'mediabees-all-in-one' ),
			'LU' => __( 'Luxemburg', 'mediabees-all-in-one' ),
			'BE' => __( 'Belgien', 'mediabees-all-in-one' ),
			'NL' => __( 'Niederlande', 'mediabees-all-in-one' ),
			'DK' => __( 'Dänemark', 'mediabees-all-in-one' ),
			'PL' => __( 'Polen', 'mediabees-all-in-one' ),
			'CZ' => __( 'Tschechien', 'mediabees-all-in-one' ),
			'FR' => __( 'Frankreich', 'mediabees-all-in-one' ),
			'IT' => __( 'Italien', 'mediabees-all-in-one' ),
			'ES' => __( 'Spanien', 'mediabees-all-in-one' ),
			'GB' => __( 'Vereinigtes Königreich', 'mediabees-all-in-one' ),
			'US' => __( 'USA', 'mediabees-all-in-one' ),
		);
	}
}
