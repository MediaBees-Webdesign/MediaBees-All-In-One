<?php
/**
 * Link-Prüfung: Einstellungsseite mit Ergebnis, „Jetzt prüfen“ und Listen der defekten Links
 * und Hinweise.
 *
 * @package MediaBees\AIO
 */

namespace MediaBees\AIO\Modules\Link_Checker;

use MediaBees\AIO\Admin_Dashboard;
use MediaBees\AIO\Admin_Ui;
use MediaBees\AIO\Modules\Redirects\Settings_Page as Redirects_Page;
use MediaBees\AIO\Plugin;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Einstellungsseite.
 */
final class Settings_Page {

	/**
	 * Seiten-Slug.
	 */
	public const SLUG = 'mbaio-link-checker';

	/**
	 * Berechtigung (nur Administratoren).
	 */
	public const CAPABILITY = Admin_Dashboard::CAPABILITY;

	/**
	 * Aktionen.
	 */
	private const ACTION_START  = 'mbaio_lc_start';
	private const ACTION_STEP   = 'mbaio_lc_step';
	private const ACTION_IGNORE = 'mbaio_lc_ignore';

	/**
	 * Gruppe für die Settings API.
	 */
	private const GROUP = 'mbaio_lc_group';

	/**
	 * Höchstzahl angezeigter Zeilen je Liste.
	 */
	private const LIMIT = 300;

	/**
	 * Hooks registrieren.
	 */
	public function register(): void {
		add_action( 'admin_menu', array( $this, 'add_page' ), 20 );
		add_action( 'admin_init', array( $this, 'register_setting' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue' ), 20 );
		add_action( 'admin_post_' . self::ACTION_START, array( $this, 'handle_start' ) );
		add_action( 'admin_post_' . self::ACTION_IGNORE, array( $this, 'handle_ignore' ) );
		add_action( 'wp_ajax_' . self::ACTION_START, array( $this, 'ajax_start' ) );
		add_action( 'wp_ajax_' . self::ACTION_STEP, array( $this, 'ajax_step' ) );
	}

	/**
	 * Adresse der Seite.
	 *
	 * @param string $anchor Sprungmarke ohne „#“.
	 */
	public static function url( string $anchor = '' ): string {
		return Admin_Dashboard::page_url( self::SLUG ) . ( '' !== $anchor ? '#' . $anchor : '' );
	}

	/**
	 * Unterseite (unsichtbar im Menü).
	 */
	public function add_page(): void {
		add_submenu_page(
			Admin_Dashboard::HIDDEN_PARENT,
			__( 'Link-Prüfung – MB All-In-One', 'mediabees-all-in-one' ),
			__( 'Link-Prüfung', 'mediabees-all-in-one' ),
			self::CAPABILITY,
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
			Link_Checker_Module::SETTINGS_OPTION,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( Link_Checker_Module::class, 'sanitize_settings' ),
				'show_in_rest'      => false,
			)
		);
	}

	/**
	 * Skript und Styles.
	 */
	public function enqueue(): void {
		$page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Nur Lesen.
		if ( self::SLUG !== $page ) {
			return;
		}
		wp_enqueue_script( 'mbaio-link-checker', MBAIO_URL . 'modules/link-checker/assets/link-checker-admin.js', array(), MBAIO_VERSION, true );
		wp_add_inline_script(
			'mbaio-link-checker',
			'window.mbaioLc = ' . wp_json_encode(
				array(
					'ajaxUrl' => admin_url( 'admin-ajax.php' ),
					'start'   => self::ACTION_START,
					'step'    => self::ACTION_STEP,
					'nonce'   => wp_create_nonce( self::ACTION_START ),
					'busy'    => __( 'Prüfung läuft …', 'mediabees-all-in-one' ),
					'done'    => __( 'Prüfung abgeschlossen – Ergebnis wird geladen …', 'mediabees-all-in-one' ),
					'failed'  => __( 'Die Prüfung wurde unterbrochen. Sie läuft im Hintergrund weiter; die Seite später neu laden.', 'mediabees-all-in-one' ),
				)
			) . ';',
			'before'
		);
		wp_add_inline_style( 'mbaio-admin', self::styles() );
	}

	/**
	 * Gemeinsame Styles (Status, Fortschritt, Tabellen) – auch vom Modul „Semantik“ genutzt.
	 */
	public static function styles(): string {
		return '.mbaio-lc-status{display:flex;flex-wrap:wrap;align-items:center;gap:14px 18px;margin:0 0 16px;padding:16px 18px;border:1px solid var(--mbaio-border);border-radius:var(--mbaio-radius-sm);background:var(--mbaio-surface-2)}'
			. '.mbaio-lc-status .dashicons{flex:none;width:34px;height:34px;font-size:34px}'
			. '.mbaio-lc-status--ok{border-color:rgba(111,217,140,.45)}.mbaio-lc-status--ok .dashicons{color:var(--mbaio-success)}'
			. '.mbaio-lc-status--bad{border-color:rgba(255,138,138,.55)}.mbaio-lc-status--bad .dashicons{color:var(--mbaio-danger)}'
			. '.mbaio-lc-status--warn{border-color:var(--mbaio-accent-line)}.mbaio-lc-status--warn .dashicons{color:var(--mbaio-accent)}'
			. '.mbaio-lc-status--none .dashicons,.mbaio-lc-status--run .dashicons{color:var(--mbaio-muted)}'
			. '.mbaio-lc-status__text{flex:1 1 260px;min-width:0}'
			. '.mbaio-lc-status__title{margin:0;color:var(--mbaio-ink);font-size:17px;font-weight:600;line-height:1.35}'
			. '.mbaio-lc-status__sub{margin:3px 0 0;color:var(--mbaio-muted)}'
			. '.mbaio-lc-run{margin:0}'
			. '.mbaio-lc-stats{display:grid;grid-template-columns:repeat(auto-fit,minmax(min(100%,160px),1fr));gap:12px;margin:0 0 14px}'
			. '.mbaio-lc-stat{margin:0;padding:12px 14px;border:1px solid var(--mbaio-border);border-radius:var(--mbaio-radius-sm);background:var(--mbaio-surface-2)}'
			. '.mbaio-lc-stat strong{display:block;color:var(--mbaio-ink);font-size:24px;line-height:1.2;font-variant-numeric:tabular-nums}'
			. '.mbaio-lc-stat--bad strong{color:var(--mbaio-danger)}'
			. '.mbaio-lc-stat span{color:var(--mbaio-muted);font-size:12px}'
			. '.mbaio-lc-meta{margin:0;color:var(--mbaio-muted)}'
			. '.mbaio-lc-progress{margin:0 0 16px}'
			. '.mbaio-lc-progress__bar{height:8px;overflow:hidden;border-radius:999px;background:var(--mbaio-bg)}'
			. '.mbaio-lc-progress__fill{width:0;height:100%;border-radius:999px;background:var(--mbaio-accent);transition:width .3s ease}'
			. '.mbaio-lc-progress__text{margin:6px 0 0;color:var(--mbaio-text)}'
			. '@media (prefers-reduced-motion:reduce){.mbaio-lc-progress__fill{transition:none}}'
			. '.mbaio-lc-table td{vertical-align:top}'
			. '.mbaio-lc-reason{display:block;margin-top:6px;color:var(--mbaio-muted);font-size:12px}'
			. '.mbaio-lc-reason code{font-size:12px}'
			. '.mbaio-lc-sources{margin:0;padding:0;list-style:none}'
			. '.mbaio-lc-sources li{margin:0 0 8px}'
			. '.mbaio-lc-sources li:last-child{margin-bottom:0}'
			. '.mbaio-lc-sources strong{color:var(--mbaio-ink);font-weight:600}'
			. '.mbaio-lc-sources .mbaio-lc-kind{display:block;color:var(--mbaio-muted);font-size:12px}'
			. '.mbaio-lc-sources a{margin-right:10px;font-size:12px}'
			. '.mbaio-lc-more summary{cursor:pointer;color:var(--mbaio-accent);font-size:12px}'
			. '.mbaio-lc-more[open] summary{margin-bottom:8px}'
			. '.mbaio-lc-actions{display:flex;flex-direction:column;align-items:flex-end;gap:6px}'
			. '.mbaio-lc-actions form{margin:0}'
			. '.mbaio-badge--404,.mbaio-badge--bad{color:var(--mbaio-danger)}'
			. '.mbaio-badge--hint{color:var(--mbaio-info)}'
			. '.mbaio-lc-help{margin:8px 0 0 1.2em;padding:0;list-style:disc}'
			. '.mbaio-lc-help li{margin:4px 0}'
			. '@media (max-width:782px){.mbaio-lc-actions{align-items:flex-start}}';
	}

	/* ---------------------------------------------------------------------
	 * Aktionen
	 * ------------------------------------------------------------------- */

	/**
	 * Rechte prüfen.
	 */
	private static function guard(): void {
		if ( ! current_user_can( self::CAPABILITY ) ) {
			wp_die( esc_html__( 'Du hast keine Berechtigung für diese Seite.', 'mediabees-all-in-one' ), 403 );
		}
	}

	/**
	 * Meldung merken und zurück.
	 *
	 * @param string $message Meldung.
	 * @param string $type    success, info oder error.
	 * @param string $anchor  Sprungmarke.
	 */
	private static function back( string $message, string $type = 'success', string $anchor = '' ): void {
		add_settings_error( 'mbaio_lc', 'mbaio_lc', esc_html( $message ), $type );
		set_transient( 'settings_errors', get_settings_errors(), 30 );
		wp_safe_redirect( add_query_arg( 'settings-updated', 'true', Admin_Dashboard::page_url( self::SLUG ) ) . ( '' !== $anchor ? '#' . $anchor : '' ) );
		exit;
	}

	/**
	 * „Jetzt prüfen“ ohne JavaScript: Prüfung starten, läuft im Hintergrund.
	 */
	public function handle_start(): void {
		self::guard();
		check_admin_referer( self::ACTION_START );
		$result = Scanner::start( 'manual' );
		if ( is_wp_error( $result ) ) {
			self::back( $result->get_error_message(), 'error' );
		}
		Scanner::schedule_step( 1 );
		self::back( __( 'Die Prüfung läuft im Hintergrund. Lade die Seite in ein paar Minuten neu.', 'mediabees-all-in-one' ), 'info' );
	}

	/**
	 * AJAX: Prüfung starten.
	 */
	public function ajax_start(): void {
		if ( ! current_user_can( self::CAPABILITY ) || ! check_ajax_referer( self::ACTION_START, 'nonce', false ) ) {
			wp_send_json_error( array( 'message' => __( 'Keine Berechtigung.', 'mediabees-all-in-one' ) ), 403 );
		}
		$result = Scanner::start( 'manual' );
		if ( is_wp_error( $result ) ) {
			wp_send_json_error( array( 'message' => $result->get_error_message() ) );
		}
		wp_send_json_success( Scanner::progress() );
	}

	/**
	 * AJAX: nächster Schritt (läuft ca. 6 Sekunden).
	 */
	public function ajax_step(): void {
		if ( ! current_user_can( self::CAPABILITY ) || ! check_ajax_referer( self::ACTION_START, 'nonce', false ) ) {
			wp_send_json_error( array( 'message' => __( 'Keine Berechtigung.', 'mediabees-all-in-one' ) ), 403 );
		}
		wp_send_json_success( Scanner::step( 6.0 ) );
	}

	/**
	 * Adresse aus- oder wieder einblenden.
	 */
	public function handle_ignore(): void {
		self::guard();
		$hash = isset( $_POST['hash'] ) ? sanitize_key( wp_unslash( $_POST['hash'] ) ) : '';
		check_admin_referer( self::ACTION_IGNORE . '_' . $hash );
		$undo = ! empty( $_POST['undo'] );
		if ( ! preg_match( '/^[a-f0-9]{32}$/', $hash ) ) {
			self::back( __( 'Unbekannte Adresse.', 'mediabees-all-in-one' ), 'error' );
		}
		$summary = Db::summary();
		$rows    = $summary['scan'] ? Db::by_hashes( $summary['scan'], array( $hash ) ) : array();
		$url     = $rows ? (string) $rows[0]['url'] : (string) ( Db::ignored()[ $hash ] ?? '' );
		if ( '' === $url ) {
			self::back( __( 'Unbekannte Adresse.', 'mediabees-all-in-one' ), 'error' );
		}
		if ( ! Db::set_ignored( $hash, $url, ! $undo ) ) {
			/* translators: %d: Höchstzahl */
			self::back( sprintf( __( 'Es können höchstens %d Adressen ausgeblendet werden.', 'mediabees-all-in-one' ), Db::MAX_IGNORED ), 'error' );
		}
		Scanner::recount();
		self::back(
			$undo ? __( 'Die Adresse wird wieder angezeigt.', 'mediabees-all-in-one' ) : __( 'Die Adresse wird ausgeblendet und nicht mehr gezählt.', 'mediabees-all-in-one' ),
			'success',
			$undo ? '' : 'mbaio-lc-ignored'
		);
	}

	/* ---------------------------------------------------------------------
	 * Hilfen für die Anzeige
	 * ------------------------------------------------------------------- */

	/**
	 * Datum und Uhrzeit im Format der Website.
	 *
	 * @param int $time Zeitstempel.
	 */
	public static function date( int $time ): string {
		return (string) wp_date( get_option( 'date_format' ) . ', ' . get_option( 'time_format' ), $time );
	}

	/**
	 * Adresse ohne Domain (bei eigener Domain).
	 *
	 * @param string $url Adresse.
	 */
	public static function short_url( string $url ): string {
		if ( Contact::handles( $url ) ) {
			return Contact::display( $url );
		}
		$parts = wp_parse_url( $url );
		if ( ! is_array( $parts ) || empty( $parts['host'] ) || ! Extractor::is_internal( (string) $parts['host'] ) ) {
			return $url;
		}
		$short = ( $parts['path'] ?? '/' ) . ( isset( $parts['query'] ) ? '?' . $parts['query'] : '' );
		return rawurldecode( $short );
	}

	/**
	 * Beschriftung und Links einer Fundstelle.
	 *
	 * @param array<string, string> $source Fundstelle.
	 * @return array{title:string, type:string, edit:string, edit_label:string, new_tab:bool, view:string}
	 */
	public static function source_label( array $source ): array {
		$id  = (int) $source['source_id'];
		$out = array(
			'title'      => '',
			'type'       => '',
			'edit'       => '',
			'edit_label' => __( 'Bearbeiten', 'mediabees-all-in-one' ),
			'new_tab'    => false,
			'view'       => '',
		);
		if ( 'menu' === $source['source_type'] ) {
			$terms        = wp_get_object_terms( $id, 'nav_menu' );
			$menu         = is_array( $terms ) && $terms ? $terms[0] : null;
			$out['title'] = $menu ? $menu->name : __( 'Menü', 'mediabees-all-in-one' );
			$out['type']  = __( 'Menü', 'mediabees-all-in-one' );
			$out['edit']  = $menu ? admin_url( 'nav-menus.php?action=edit&menu=' . (int) $menu->term_id ) : admin_url( 'nav-menus.php' );
			return $out;
		}
		$post = get_post( $id );
		if ( ! $post ) {
			$out['title'] = __( '(gelöscht)', 'mediabees-all-in-one' );
			return $out;
		}
		$title        = get_the_title( $post );
		$out['title'] = '' !== trim( $title ) ? wp_strip_all_tags( $title ) : __( '(ohne Titel)', 'mediabees-all-in-one' );
		$type         = get_post_type_object( $post->post_type );
		$out['type']  = $type ? (string) $type->labels->singular_name : $post->post_type;
		if ( 'elementor_library' === $post->post_type ) {
			$template = (string) get_post_meta( $id, '_elementor_template_type', true );
			$names    = array(
				'header'  => __( 'Header', 'mediabees-all-in-one' ),
				'footer'  => __( 'Footer', 'mediabees-all-in-one' ),
				'popup'   => __( 'Popup', 'mediabees-all-in-one' ),
				'section' => __( 'Abschnitt', 'mediabees-all-in-one' ),
				'single'  => __( 'Einzelansicht', 'mediabees-all-in-one' ),
				'archive' => __( 'Archiv', 'mediabees-all-in-one' ),
			);
			/* translators: %s: Art der Vorlage */
			$out['type'] = sprintf( __( 'Elementor-Vorlage: %s', 'mediabees-all-in-one' ), $names[ $template ] ?? ( '' !== $template ? $template : __( 'Vorlage', 'mediabees-all-in-one' ) ) );
		}
		if ( current_user_can( 'edit_post', $id ) ) {
			if ( Extractor::is_elementor( $id ) ) {
				$out['edit']       = admin_url( 'post.php?post=' . $id . '&action=elementor' );
				$out['edit_label'] = __( 'Mit Elementor bearbeiten', 'mediabees-all-in-one' );
				$out['new_tab']    = true;
			} else {
				$out['edit'] = (string) get_edit_post_link( $id, 'raw' );
			}
		}
		if ( 'elementor_library' !== $post->post_type && 'wp_block' !== $post->post_type ) {
			$out['view'] = (string) get_permalink( $post );
		}
		return $out;
	}

	/**
	 * Lesbare Art der Fundstelle.
	 *
	 * @param string $kind link, image oder menu.
	 */
	private static function kind_label( string $kind ): string {
		if ( 'image' === $kind ) {
			return __( 'Bild', 'mediabees-all-in-one' );
		}
		if ( 'text' === $kind ) {
			return __( 'Text', 'mediabees-all-in-one' );
		}
		return 'menu' === $kind ? __( 'Menüpunkt', 'mediabees-all-in-one' ) : __( 'Link', 'mediabees-all-in-one' );
	}

	/**
	 * Pfad für eine neue Weiterleitung (relativ zur Startseite).
	 *
	 * @param string $url Adresse.
	 */
	private static function redirect_source( string $url ): string {
		$path = (string) wp_parse_url( $url, PHP_URL_PATH );
		$home = rtrim( (string) wp_parse_url( home_url( '/' ), PHP_URL_PATH ), '/' );
		if ( '' !== $home && 0 === stripos( $path, $home . '/' ) ) {
			$path = substr( $path, strlen( $home ) );
		}
		$query = (string) wp_parse_url( $url, PHP_URL_QUERY );
		return ( '' !== $path ? $path : '/' ) . ( '' !== $query ? '?' . $query : '' );
	}

	/* ---------------------------------------------------------------------
	 * Seite
	 * ------------------------------------------------------------------- */

	/**
	 * Seite ausgeben.
	 */
	public function render(): void {
		self::guard();
		Db::maybe_install();
		$settings = Link_Checker_Module::settings();
		$summary  = Db::summary();
		$progress = Scanner::progress();
		$enabled  = Plugin::instance()->registry()->is_enabled( Link_Checker_Module::ID );
		$option   = Link_Checker_Module::SETTINGS_OPTION;

		Admin_Ui::page_start(
			__( 'Link-Prüfung', 'mediabees-all-in-one' ),
			__( 'Findet Links auf der eigenen Website, die ins Leere führen, und Bilder, die fehlen – in Seiten, Beiträgen, Elementor-Inhalten und -Vorlagen (Header, Footer, Popups) sowie in Menüs. Geprüft wird wie ein Besucher, der nicht angemeldet ist. Links zu anderen Websites werden nicht geprüft. Telefon- und E-Mail-Links werden auf ihr Format geprüft, dazu Nummern und Adressen, die im Text stehen, aber nicht verlinkt sind.', 'mediabees-all-in-one' )
		);

		Admin_Ui::card_start( 'mbaio-lc-overview', __( 'Ergebnis', 'mediabees-all-in-one' ) );
		$this->render_status( $summary, $progress, $enabled );
		Admin_Ui::card_end();
		?>

		<?php Admin_Ui::form_open(); ?>
			<?php settings_fields( self::GROUP ); ?>
			<?php Admin_Ui::card_start( 'mbaio-lc-settings', __( 'Einstellungen', 'mediabees-all-in-one' ) ); ?>
				<?php
				Admin_Ui::toggle(
					array(
						'id'          => 'mbaio-lc-auto',
						'name'        => $option . '[auto]',
						'label'       => __( 'Einmal pro Woche automatisch prüfen', 'mediabees-all-in-one' ),
						'description' => __( 'Nachts im Hintergrund, in kleinen Paketen, damit die Website nicht ausgebremst wird.', 'mediabees-all-in-one' ),
						'checked'     => $settings['auto'],
					)
				);
				?>
			<?php Admin_Ui::card_end(); ?>
		</form>

		<?php
		if ( $summary['scan'] ) {
			$ignored = Db::ignored();
			$broken  = array_values( array_filter( Db::results( $summary['scan'], Db::BROKEN, self::LIMIT ), static fn( $r ) => ! isset( $ignored[ $r['url_hash'] ] ) ) );
			$hints   = array_values( array_filter( Db::results( $summary['scan'], Db::HINTS, self::LIMIT ), static fn( $r ) => ! isset( $ignored[ $r['url_hash'] ] ) ) );
			$hidden  = $ignored ? Db::by_hashes( $summary['scan'], array_keys( $ignored ) ) : array();

			Admin_Ui::card_start(
				'mbaio-lc-broken',
				/* translators: %s: Anzahl */
				sprintf( __( 'Defekte Links (%s)', 'mediabees-all-in-one' ), number_format_i18n( count( $broken ) ) ),
				__( 'Diese Adressen gibt es nicht (mehr). Am besten den Link auf der jeweiligen Seite korrigieren – oder eine Weiterleitung auf die neue Adresse anlegen. Auch kaputte Telefon- und E-Mail-Links stehen hier.', 'mediabees-all-in-one' )
			);
			$this->render_table( $broken, $summary['scan'], 'broken' );
			Admin_Ui::card_end();

			Admin_Ui::card_start(
				'mbaio-lc-hints',
				/* translators: %s: Anzahl */
				sprintf( __( 'Hinweise (%s)', 'mediabees-all-in-one' ), number_format_i18n( count( $hints ) ) ),
				__( 'Diese Links funktionieren, führen aber über eine Weiterleitung – oder ließen sich nicht prüfen (z. B. passwortgeschützt). Dazu Telefon- und E-Mail-Links, die besser geschrieben werden könnten, deren Text nicht zum Link passt oder die im Text stehen, aber nicht verlinkt sind. Kein Fehler – ist ein Treffer in Ordnung (z. B. eine Bestellnummer), einfach ausblenden.', 'mediabees-all-in-one' )
			);
			$this->render_table( $hints, $summary['scan'], 'hint' );
			Admin_Ui::card_end();

			if ( $hidden ) {
				Admin_Ui::card_start(
					'mbaio-lc-ignored',
					/* translators: %s: Anzahl */
					sprintf( __( 'Ausgeblendet (%s)', 'mediabees-all-in-one' ), number_format_i18n( count( $hidden ) ) ),
					__( 'Ausgeblendete Adressen werden weiter geprüft, aber nicht gezählt und nicht im Dashboard angezeigt.', 'mediabees-all-in-one' )
				);
				$this->render_table( $hidden, $summary['scan'], 'ignored' );
				Admin_Ui::card_end();
			}
		}

		Admin_Ui::card_start( 'mbaio-lc-help', __( 'So funktioniert’s', 'mediabees-all-in-one' ) );
		?>
		<ul class="mbaio-lc-help">
			<li><?php esc_html_e( 'Durchsucht werden veröffentlichte Seiten, Beiträge und weitere öffentliche Inhaltstypen, Elementor-Vorlagen sowie eigene Links in Menüs.', 'mediabees-all-in-one' ); ?></li>
			<li><?php esc_html_e( 'Jede Adresse wird nur einmal geprüft, auch wenn sie auf vielen Seiten vorkommt. Bilder und Dateien aus der Mediathek werden direkt auf dem Server nachgesehen.', 'mediabees-all-in-one' ); ?></li>
			<li><?php esc_html_e( 'Links auf Seiten, die nur angemeldete Benutzer sehen (privat), gelten als defekt – Besucher landen dort auf „Seite nicht gefunden“.', 'mediabees-all-in-one' ); ?></li>
			<li><?php esc_html_e( 'Telefon- und E-Mail-Links werden auf ihr Format geprüft (nicht, ob es die Nummer oder das Postfach gibt). Fehler: kaputter Link, „(0)“ in der Nummer, fehlendes tel: oder mailto:. Hinweise: Leer- und Trennzeichen, fehlende Ländervorwahl, Text passt nicht zum Link, Nummer oder Adresse steht unverlinkt im Text.', 'mediabees-all-in-one' ); ?></li>
			<li><?php esc_html_e( 'Nach dem Korrigieren einfach „Jetzt prüfen“ klicken – oder bis zur nächsten automatischen Prüfung warten.', 'mediabees-all-in-one' ); ?></li>
			<li><?php esc_html_e( 'Ist ein Treffer kein echter Fehler, lässt er sich mit „Ausblenden“ aus der Zählung nehmen.', 'mediabees-all-in-one' ); ?></li>
		</ul>
		<?php
		Admin_Ui::card_end();
		Admin_Ui::page_end();
	}

	/**
	 * Statusbereich mit Zahlen und „Jetzt prüfen“.
	 *
	 * @param array<string, mixed> $summary  Ergebnis.
	 * @param array<string, mixed> $progress Fortschritt.
	 * @param bool                 $enabled  Modul aktiv?
	 */
	private function render_status( array $summary, array $progress, bool $enabled ): void {
		$error = '' !== $summary['error'] && $summary['error_time'] >= $summary['finished'];
		if ( $progress['running'] ) {
			$type  = 'run';
			$icon  = 'dashicons-update';
			$title = __( 'Prüfung läuft …', 'mediabees-all-in-one' );
			$sub   = __( 'Das Ergebnis erscheint hier, sobald alle Adressen geprüft sind.', 'mediabees-all-in-one' );
		} elseif ( $error ) {
			$type  = 'warn';
			$icon  = 'dashicons-warning';
			$title = __( 'Prüfung nicht möglich', 'mediabees-all-in-one' );
			$sub   = (string) $summary['error'];
		} elseif ( ! $summary['finished'] ) {
			$type  = 'none';
			$icon  = 'dashicons-clock';
			$title = __( 'Noch nicht geprüft', 'mediabees-all-in-one' );
			$sub   = __( 'Mit „Jetzt prüfen“ startet die erste Prüfung sofort.', 'mediabees-all-in-one' );
		} elseif ( $summary['broken'] ) {
			$type = 'bad';
			$icon = 'dashicons-dismiss';
			/* translators: %s: Anzahl */
			$title = sprintf( _n( '%s defekter Link gefunden', '%s defekte Links gefunden', $summary['broken'], 'mediabees-all-in-one' ), number_format_i18n( $summary['broken'] ) );
			$sub   = __( 'Die Liste unten zeigt, wo die Links stehen.', 'mediabees-all-in-one' );
		} else {
			$type  = 'ok';
			$icon  = 'dashicons-yes-alt';
			$title = $summary['total'] ? __( 'Alle Links in Ordnung', 'mediabees-all-in-one' ) : __( 'Keine internen Links gefunden', 'mediabees-all-in-one' );
			$sub   = $summary['hints'] ? __( 'Es gibt nur Hinweise, keine Fehler.', 'mediabees-all-in-one' ) : __( 'Kein defekter Link, kein fehlendes Bild.', 'mediabees-all-in-one' );
		}
		?>
		<div class="mbaio-lc-status mbaio-lc-status--<?php echo esc_attr( $type ); ?>">
			<span class="dashicons <?php echo esc_attr( $icon ); ?>" aria-hidden="true"></span>
			<div class="mbaio-lc-status__text">
				<p class="mbaio-lc-status__title"><?php echo esc_html( $title ); ?></p>
				<p class="mbaio-lc-status__sub"><?php echo esc_html( $sub ); ?></p>
			</div>
			<?php if ( $enabled ) : ?>
				<form class="mbaio-lc-run" id="mbaio-lc-run" method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" data-running="<?php echo $progress['running'] ? '1' : '0'; ?>">
					<input type="hidden" name="action" value="<?php echo esc_attr( self::ACTION_START ); ?>" />
					<?php wp_nonce_field( self::ACTION_START ); ?>
					<button type="submit" class="button button-primary mbaio-button"<?php disabled( $progress['running'] ); ?>><?php esc_html_e( 'Jetzt prüfen', 'mediabees-all-in-one' ); ?></button>
				</form>
			<?php endif; ?>
		</div>

		<div class="mbaio-lc-progress" id="mbaio-lc-progress"<?php echo $progress['running'] ? '' : ' hidden'; ?>>
			<div class="mbaio-lc-progress__bar" role="progressbar" aria-labelledby="mbaio-lc-progress-text" aria-valuemin="0" aria-valuemax="100" aria-valuenow="<?php echo esc_attr( (string) $progress['percent'] ); ?>">
				<div class="mbaio-lc-progress__fill" style="width:<?php echo esc_attr( (string) $progress['percent'] ); ?>%"></div>
			</div>
			<p class="mbaio-lc-progress__text" id="mbaio-lc-progress-text" aria-live="polite"><?php echo esc_html( (string) $progress['text'] ); ?></p>
		</div>

		<?php if ( $summary['finished'] ) : ?>
			<div class="mbaio-lc-stats">
				<p class="mbaio-lc-stat"><strong><?php echo esc_html( number_format_i18n( $summary['total'] ) ); ?></strong><span><?php esc_html_e( 'Adressen geprüft', 'mediabees-all-in-one' ); ?></span></p>
				<p class="mbaio-lc-stat<?php echo $summary['broken'] ? ' mbaio-lc-stat--bad' : ''; ?>"><strong><?php echo esc_html( number_format_i18n( $summary['broken'] ) ); ?></strong><span><?php esc_html_e( 'defekt', 'mediabees-all-in-one' ); ?></span></p>
				<p class="mbaio-lc-stat"><strong><?php echo esc_html( number_format_i18n( $summary['hints'] ) ); ?></strong><span><?php esc_html_e( 'Hinweise', 'mediabees-all-in-one' ); ?></span></p>
			</div>
		<?php endif; ?>
		<p class="mbaio-lc-meta">
			<?php
			$parts = array();
			if ( $summary['finished'] ) {
				/* translators: %s: Datum und Uhrzeit */
				$parts[] = sprintf( __( 'Zuletzt geprüft: %s', 'mediabees-all-in-one' ), self::date( $summary['finished'] ) );
			}
			$next = wp_next_scheduled( Scanner::CRON_WEEKLY );
			if ( $next && Link_Checker_Module::settings()['auto'] ) {
				/* translators: %s: Datum und Uhrzeit */
				$parts[] = sprintf( __( 'Nächste automatische Prüfung: %s', 'mediabees-all-in-one' ), self::date( (int) $next ) );
			} else {
				$parts[] = __( 'Automatische Prüfung ist aus.', 'mediabees-all-in-one' );
			}
			echo esc_html( implode( ' · ', $parts ) );
			?>
		</p>
		<?php
	}

	/**
	 * Tabelle mit Adressen und Fundstellen.
	 *
	 * @param array<int, array<string, string>> $rows Adressen.
	 * @param int                               $scan Prüfung.
	 * @param string                            $mode broken, hint oder ignored.
	 */
	private function render_table( array $rows, int $scan, string $mode ): void {
		if ( ! $rows ) {
			echo '<p class="mbaio-card__desc">' . esc_html( 'broken' === $mode ? __( 'Keine defekten Links. Sehr gut!', 'mediabees-all-in-one' ) : __( 'Keine Hinweise.', 'mediabees-all-in-one' ) ) . '</p>';
			return;
		}
		$sources   = Db::sources( $scan, array_map( static fn( $r ) => (int) $r['id'], $rows ) );
		$redirects = Plugin::instance()->registry()->is_enabled( 'redirects' ) && class_exists( Redirects_Page::class );
		?>
		<div class="mbaio-table-wrap">
			<table class="mbaio-table mbaio-lc-table">
				<thead>
					<tr>
						<th scope="col"><?php esc_html_e( 'Adresse', 'mediabees-all-in-one' ); ?></th>
						<th scope="col"><?php esc_html_e( 'Gefunden auf', 'mediabees-all-in-one' ); ?></th>
						<th scope="col" class="mbaio-table__actions"><?php esc_html_e( 'Aktionen', 'mediabees-all-in-one' ); ?></th>
					</tr>
				</thead>
				<tbody>
					<?php foreach ( $rows as $row ) : ?>
						<?php
						$list  = $sources[ (int) $row['id'] ] ?? array();
						$short = self::short_url( $row['url'] );
						$bad   = 'broken' === $row['status'];
						$phone = Contact::handles( $row['url'] );
						?>
						<tr>
							<td class="mbaio-table__url">
								<code><?php echo esc_html( $short ); ?></code>
								<span class="mbaio-lc-reason">
									<span class="mbaio-badge <?php echo $bad ? 'mbaio-badge--bad' : 'mbaio-badge--hint'; ?>"><?php echo esc_html( $row['code'] ? (string) $row['code'] : ( $bad ? __( 'Fehler', 'mediabees-all-in-one' ) : __( 'Hinweis', 'mediabees-all-in-one' ) ) ); ?></span>
									<?php echo esc_html( (string) $row['message'] ); ?>
									<?php if ( '' !== (string) $row['final_url'] ) : ?>
										<br /><?php esc_html_e( 'Ziel:', 'mediabees-all-in-one' ); ?> <code><?php echo esc_html( self::short_url( (string) $row['final_url'] ) ); ?></code>
									<?php endif; ?>
								</span>
							</td>
							<td>
								<?php $this->render_sources( $list ); ?>
							</td>
							<td class="mbaio-table__actions">
								<div class="mbaio-lc-actions">
									<?php if ( $redirects && $bad && ! $phone && 'ignored' !== $mode ) : ?>
										<a class="mbaio-row-action" href="<?php echo esc_url( Redirects_Page::url( array( 'source' => self::redirect_source( $row['url'] ) ), 'mbaio-redirect-form' ) ); ?>">
											<?php esc_html_e( 'Weiterleitung anlegen', 'mediabees-all-in-one' ); ?><span class="screen-reader-text">: <?php echo esc_html( $short ); ?></span>
										</a>
									<?php endif; ?>
									<?php if ( ! $phone ) : ?>
										<a class="mbaio-row-action" href="<?php echo esc_url( $row['url'] ); ?>" target="_blank" rel="noopener noreferrer">
											<?php esc_html_e( 'Aufrufen', 'mediabees-all-in-one' ); ?><span class="screen-reader-text">: <?php echo esc_html( $short ); ?> <?php esc_html_e( '(öffnet in neuem Tab)', 'mediabees-all-in-one' ); ?></span>
										</a>
									<?php endif; ?>
									<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
										<input type="hidden" name="action" value="<?php echo esc_attr( self::ACTION_IGNORE ); ?>" />
										<input type="hidden" name="hash" value="<?php echo esc_attr( $row['url_hash'] ); ?>" />
										<?php if ( 'ignored' === $mode ) : ?>
											<input type="hidden" name="undo" value="1" />
										<?php endif; ?>
										<?php wp_nonce_field( self::ACTION_IGNORE . '_' . $row['url_hash'] ); ?>
										<button type="submit" class="mbaio-row-action">
											<?php echo esc_html( 'ignored' === $mode ? __( 'Wieder einblenden', 'mediabees-all-in-one' ) : __( 'Ausblenden', 'mediabees-all-in-one' ) ); ?><span class="screen-reader-text">: <?php echo esc_html( $short ); ?></span>
										</button>
									</form>
								</div>
							</td>
						</tr>
					<?php endforeach; ?>
				</tbody>
			</table>
		</div>
		<?php if ( count( $rows ) >= self::LIMIT ) : ?>
			<?php /* translators: %d: Anzahl */ ?>
			<p class="mbaio-card__desc"><?php echo esc_html( sprintf( __( 'Es werden die ersten %d Einträge angezeigt.', 'mediabees-all-in-one' ), self::LIMIT ) ); ?></p>
		<?php endif; ?>
		<?php
	}

	/**
	 * Fundstellen einer Adresse (die ersten drei, weitere aufklappbar).
	 *
	 * @param array<int, array<string, string>> $list Fundstellen.
	 */
	private function render_sources( array $list ): void {
		if ( ! $list ) {
			echo '<span class="mbaio-muted">' . esc_html__( 'Fundstelle nicht mehr vorhanden', 'mediabees-all-in-one' ) . '</span>';
			return;
		}
		$first = array_slice( $list, 0, 3 );
		$rest  = array_slice( $list, 3 );
		echo '<ul class="mbaio-lc-sources">';
		foreach ( $first as $source ) {
			$this->render_source( $source );
		}
		echo '</ul>';
		if ( $rest ) {
			echo '<details class="mbaio-lc-more"><summary>';
			/* translators: %d: Anzahl */
			echo esc_html( sprintf( _n( '%d weitere Fundstelle', '%d weitere Fundstellen', count( $rest ), 'mediabees-all-in-one' ), count( $rest ) ) );
			echo '</summary><ul class="mbaio-lc-sources">';
			foreach ( $rest as $source ) {
				$this->render_source( $source );
			}
			echo '</ul></details>';
		}
	}

	/**
	 * Eine Fundstelle.
	 *
	 * @param array<string, string> $source Fundstelle.
	 */
	private function render_source( array $source ): void {
		$label = self::source_label( $source );
		$kind  = self::kind_label( (string) $source['kind'] );
		$text  = trim( (string) $source['anchor'] );
		?>
		<li>
			<strong><?php echo esc_html( $label['title'] ); ?></strong>
			<span class="mbaio-lc-kind">
				<?php
				$bits = array_filter( array( $label['type'], '' !== $text ? $kind . ': „' . Db::cut( $text, 60 ) . '“' : $kind ) );
				echo esc_html( implode( ' · ', $bits ) );
				?>
			</span>
			<?php if ( '' !== $label['edit'] ) : ?>
				<?php if ( $label['new_tab'] ) : ?>
					<a href="<?php echo esc_url( $label['edit'] ); ?>" target="_blank" rel="noopener"><?php echo esc_html( $label['edit_label'] ); ?><span class="screen-reader-text">: <?php echo esc_html( $label['title'] ); ?> <?php esc_html_e( '(öffnet in neuem Tab)', 'mediabees-all-in-one' ); ?></span></a>
				<?php else : ?>
					<a href="<?php echo esc_url( $label['edit'] ); ?>"><?php echo esc_html( $label['edit_label'] ); ?><span class="screen-reader-text">: <?php echo esc_html( $label['title'] ); ?></span></a>
				<?php endif; ?>
			<?php endif; ?>
			<?php if ( '' !== $label['view'] ) : ?>
				<a href="<?php echo esc_url( $label['view'] ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Ansehen', 'mediabees-all-in-one' ); ?><span class="screen-reader-text">: <?php echo esc_html( $label['title'] ); ?> <?php esc_html_e( '(öffnet in neuem Tab)', 'mediabees-all-in-one' ); ?></span></a>
			<?php endif; ?>
		</li>
		<?php
	}
}
