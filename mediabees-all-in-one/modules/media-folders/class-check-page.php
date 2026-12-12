<?php
/**
 * Medien-Prüfung: Seite mit Ergebnis, Filter, Liste und Löschen (nur MediaBees).
 *
 * Gelöscht wird endgültig (Datei samt aller Vorschaubilder) und nur, was nicht als
 * „verwendet“ gilt. Kurz vor dem Löschen wird jede Datei noch einmal gesucht.
 *
 * @package MediaBees\AIO
 */

namespace MediaBees\AIO\Modules\Media_Folders;

use MediaBees\AIO\Admin_Dashboard;
use MediaBees\AIO\Admin_Ui;
use MediaBees\AIO\Backup_Info;
use MediaBees\AIO\Modules\Link_Checker\Settings_Page as Lc_Page;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Seite der Medien-Prüfung.
 */
final class Check_Page {

	public const SLUG = 'mbaio-media-check';

	private const ACTION_START  = 'mbaio_mc_start';
	private const ACTION_STEP   = 'mbaio_mc_step';
	private const ACTION_DELETE = 'mbaio_mc_delete';

	/**
	 * Einträge pro Seite und höchstens auf einmal löschbar.
	 */
	private const PER_PAGE   = 50;
	private const MAX_DELETE = 200;

	/**
	 * Hooks registrieren.
	 */
	public function register(): void {
		add_action( 'admin_menu', array( $this, 'add_page' ), 20 );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue' ), 20 );
		add_action( 'admin_post_' . self::ACTION_START, array( $this, 'handle_start' ) );
		add_action( 'admin_post_' . self::ACTION_DELETE, array( $this, 'handle_delete' ) );
		add_action( 'wp_ajax_' . self::ACTION_START, array( $this, 'ajax_start' ) );
		add_action( 'wp_ajax_' . self::ACTION_STEP, array( $this, 'ajax_step' ) );
	}

	/**
	 * Adresse der Seite.
	 *
	 * @param array<string, mixed> $args Parameter.
	 */
	public static function url( array $args = array() ): string {
		return add_query_arg( $args, Admin_Dashboard::page_url( self::SLUG ) );
	}

	/**
	 * Unterseite (nicht im Menü; erreichbar über die Medien-Seite).
	 */
	public function add_page(): void {
		add_submenu_page(
			Admin_Dashboard::HIDDEN_PARENT,
			__( 'Medien-Prüfung – MB All-In-One', 'mediabees-all-in-one' ),
			__( 'Medien-Prüfung', 'mediabees-all-in-one' ),
			Admin_Dashboard::CAPABILITY,
			self::SLUG,
			array( $this, 'render' )
		);
	}

	/**
	 * Skripte und Styles.
	 */
	public function enqueue(): void {
		$page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Nur Lesen.
		if ( self::SLUG !== $page ) {
			return;
		}
		wp_enqueue_script( 'mbaio-admin', MBAIO_URL . 'assets/admin/admin.js', array(), MBAIO_VERSION, true );
		wp_enqueue_script( 'mbaio-media-check', MBAIO_URL . 'modules/link-checker/assets/link-checker-admin.js', array(), MBAIO_VERSION, true );
		wp_add_inline_script(
			'mbaio-media-check',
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
		// Auswahl: „alle auswählen“, Zähler und Größe der Auswahl, Löschen-Knopf erst mit Auswahl.
		wp_add_inline_script(
			'mbaio-media-check',
			'(function(){var f=document.getElementById("mbaio-mc-delete");if(!f){return;}var all=document.getElementById("mbaio-mc-all"),btn=f.querySelector("button[type=submit]"),out=document.getElementById("mbaio-mc-selected"),boxes=f.querySelectorAll("input[name=\'ids[]\']");if(!btn){return;}'
			. 'function upd(){var n=0,b=0;boxes.forEach(function(x){if(x.checked){n++;b+=parseInt(x.getAttribute("data-bytes"),10)||0;}});btn.disabled=!n;if(out){out.textContent=n?(n+" "+(1===n?' . wp_json_encode( __( 'Datei', 'mediabees-all-in-one' ) ) . ':' . wp_json_encode( __( 'Dateien', 'mediabees-all-in-one' ) ) . ')+" · "+(b/1048576).toLocaleString("de-DE",{maximumFractionDigits:1})+" MB"):' . wp_json_encode( __( 'Nichts ausgewählt', 'mediabees-all-in-one' ) ) . ';}if(all){all.checked=n&&n===boxes.length;all.indeterminate=n>0&&n<boxes.length;}}'
			. 'if(all){all.addEventListener("change",function(){boxes.forEach(function(x){x.checked=all.checked;});upd();});}boxes.forEach(function(x){x.addEventListener("change",upd);});upd();})();'
		);
		wp_add_inline_style(
			'mbaio-admin',
			Lc_Page::styles()
			. '.mbaio-mc-filters{display:flex;flex-wrap:wrap;align-items:flex-end;gap:10px 14px;margin:0 0 14px}'
			. '.mbaio-mc-filters label{display:flex;flex-direction:column;gap:4px;color:var(--mbaio-muted);font-size:12px}'
			. '.mbaio-mc-levels{display:flex;flex-wrap:wrap;gap:8px;margin:0 0 14px;padding:0;list-style:none}'
			. '.mbaio-wrap a.mbaio-mc-level{display:inline-flex;align-items:center;gap:6px;min-height:34px;padding:0 14px;border:1px solid var(--mbaio-border-strong);border-radius:999px;color:var(--mbaio-ink);font-weight:600;text-decoration:none}'
			. '.mbaio-wrap a.mbaio-mc-level[aria-current="true"]{border-color:var(--mbaio-accent);background:var(--mbaio-accent-soft);color:var(--mbaio-accent)}'
			. '.mbaio-wrap a.mbaio-mc-level:hover,.mbaio-wrap a.mbaio-mc-level:focus{border-color:var(--mbaio-accent)}'
			. '.mbaio-mc-level small{color:var(--mbaio-muted);font-weight:500}'
			. '.mbaio-mc-table td{vertical-align:middle}'
			. '.mbaio-mc-table .mbaio-mc-check{width:34px}'
			. '.mbaio-mc-thumb{display:block;width:56px;height:56px;border-radius:6px;background:var(--mbaio-bg);object-fit:cover}'
			. '.mbaio-mc-thumb.dashicons{display:grid;place-items:center;font-size:28px;color:var(--mbaio-muted)}'
			. '.mbaio-mc-name strong{display:block;color:var(--mbaio-ink);overflow-wrap:anywhere}'
			. '.mbaio-mc-name small{display:block;color:var(--mbaio-muted);overflow-wrap:anywhere}'
			. '.mbaio-mc-where{margin:0;padding:0;list-style:none;font-size:12px}'
			. '.mbaio-mc-where li{margin:0 0 3px}'
			. '.mbaio-mc-where .is-uncertain{color:var(--mbaio-muted)}'
			. '.mbaio-mc-bar{display:flex;flex-wrap:wrap;align-items:center;gap:10px 16px;margin:0 0 12px;padding:12px 14px;border:1px solid var(--mbaio-border);border-radius:var(--mbaio-radius-sm);background:var(--mbaio-surface-2)}'
			. '.mbaio-mc-bar p{margin:0}'
			. '.mbaio-mc-bar .mbaio-mc-backup{flex:1 1 280px;color:var(--mbaio-muted)}'
			. '.mbaio-mc-bar .mbaio-mc-backup.is-warn{color:var(--mbaio-accent)}'
			. '.mbaio-mc-pages{display:flex;flex-wrap:wrap;gap:8px;margin:14px 0 0}'
			. '.mbaio-mc-hint{margin:0 0 12px;color:var(--mbaio-muted)}'
		);
	}

	/**
	 * Nur MediaBees.
	 */
	private static function guard(): void {
		if ( ! current_user_can( Admin_Dashboard::CAPABILITY ) ) {
			wp_die( esc_html__( 'Du hast keine Berechtigung für diese Seite.', 'mediabees-all-in-one' ), 403 );
		}
	}

	/**
	 * Mit Meldung zurück zur Seite.
	 *
	 * @param string               $message Meldung.
	 * @param string               $type    success, info oder error.
	 * @param array<string, mixed> $args    Parameter.
	 */
	private static function back( string $message, string $type = 'success', array $args = array() ): void {
		add_settings_error( 'mbaio_mc', 'mbaio_mc', esc_html( $message ), $type );
		set_transient( 'settings_errors', get_settings_errors(), 30 );
		wp_safe_redirect( self::url( array_merge( $args, array( 'settings-updated' => 'true' ) ) ) );
		exit;
	}

	/**
	 * Start ohne JavaScript (läuft im Hintergrund).
	 */
	public function handle_start(): void {
		self::guard();
		check_admin_referer( self::ACTION_START );
		$result = Check_Scanner::start( 'manual' );
		if ( is_wp_error( $result ) ) {
			self::back( $result->get_error_message(), 'error' );
		}
		Check_Scanner::schedule_step( 1 );
		self::back( __( 'Die Prüfung läuft im Hintergrund. Lade die Seite in ein paar Minuten neu.', 'mediabees-all-in-one' ), 'info' );
	}

	/**
	 * Start per AJAX.
	 */
	public function ajax_start(): void {
		if ( ! current_user_can( Admin_Dashboard::CAPABILITY ) || ! check_ajax_referer( self::ACTION_START, 'nonce', false ) ) {
			wp_send_json_error( array( 'message' => __( 'Keine Berechtigung.', 'mediabees-all-in-one' ) ), 403 );
		}
		$result = Check_Scanner::start( 'manual' );
		if ( is_wp_error( $result ) ) {
			wp_send_json_error( array( 'message' => $result->get_error_message() ) );
		}
		wp_send_json_success( Check_Scanner::progress() );
	}

	/**
	 * Schritt per AJAX.
	 */
	public function ajax_step(): void {
		if ( ! current_user_can( Admin_Dashboard::CAPABILITY ) || ! check_ajax_referer( self::ACTION_START, 'nonce', false ) ) {
			wp_send_json_error( array( 'message' => __( 'Keine Berechtigung.', 'mediabees-all-in-one' ) ), 403 );
		}
		wp_send_json_success( Check_Scanner::step( 6.0 ) );
	}

	/**
	 * Ausgewählte Dateien endgültig löschen.
	 */
	public function handle_delete(): void {
		self::guard();
		check_admin_referer( self::ACTION_DELETE );
		$ids     = isset( $_POST['ids'] ) && is_array( $_POST['ids'] ) ? array_slice( array_values( array_unique( array_filter( array_map( 'absint', wp_unslash( $_POST['ids'] ) ) ) ) ), 0, self::MAX_DELETE ) : array();
		$return  = array();
		foreach ( array( 'level', 'kind', 'order' ) as $key ) {
			if ( isset( $_POST[ $key ] ) && is_string( $_POST[ $key ] ) ) {
				$return[ $key ] = sanitize_key( wp_unslash( $_POST[ $key ] ) );
			}
		}
		if ( ! $ids ) {
			self::back( __( 'Es wurde keine Datei ausgewählt.', 'mediabees-all-in-one' ), 'error', $return );
		}
		if ( Check_Scanner::running() ) {
			self::back( __( 'Während einer Prüfung kann nichts gelöscht werden. Bitte warten, bis sie fertig ist.', 'mediabees-all-in-one' ), 'error', $return );
		}
		$scan    = Check_Db::summary()['scan'];
		$deleted = 0;
		$freed   = 0;
		$skipped = 0;
		foreach ( $ids as $id ) {
			$row = Check_Db::file( $scan, $id );
			if ( null === $row || Check_Db::USED === $row['level'] || 'attachment' !== get_post_type( $id ) || ! current_user_can( 'delete_post', $id ) ) {
				++$skipped;
				continue;
			}
			if ( ! Check_Scanner::still_unused( $id ) ) {
				++$skipped;
				continue;
			}
			if ( wp_delete_attachment( $id, true ) ) {
				++$deleted;
				$freed += $row['bytes'];
				Check_Db::forget( $scan, $id );
			} else {
				++$skipped;
			}
		}
		Check_Db::recount( $scan );
		delete_transient( 'mbaio_dash_upload_size' );
		$message = $deleted
			/* translators: 1: Anzahl, 2: Größe */
			? sprintf( _n( '%1$s Datei gelöscht, %2$s Speicher frei.', '%1$s Dateien gelöscht, %2$s Speicher frei.', $deleted, 'mediabees-all-in-one' ), number_format_i18n( $deleted ), size_format( $freed, 1 ) )
			: __( 'Es wurde nichts gelöscht.', 'mediabees-all-in-one' );
		if ( $skipped ) {
			/* translators: %s: Anzahl */
			$message .= ' ' . sprintf( _n( '%s Datei wurde übersprungen, weil sie inzwischen verwendet wird oder nicht gelöscht werden darf.', '%s Dateien wurden übersprungen, weil sie inzwischen verwendet werden oder nicht gelöscht werden dürfen.', $skipped, 'mediabees-all-in-one' ), number_format_i18n( $skipped ) );
		}
		self::back( $message, $deleted ? 'success' : 'error', $return );
	}

	/* ---------------------------------------------------------------------
	 * Ausgabe
	 * ------------------------------------------------------------------- */

	/**
	 * Bezeichnungen der Stufen.
	 *
	 * @return array<int, string>
	 */
	private static function levels(): array {
		return array(
			Check_Db::UNUSED    => __( 'Nirgends gefunden', 'mediabees-all-in-one' ),
			Check_Db::UNCERTAIN => __( 'Unsicher', 'mediabees-all-in-one' ),
			Check_Db::USED      => __( 'Verwendet', 'mediabees-all-in-one' ),
		);
	}

	/**
	 * Bezeichnungen der Arten.
	 *
	 * @return array<string, string>
	 */
	private static function kinds(): array {
		return array(
			''      => __( 'Alle Arten', 'mediabees-all-in-one' ),
			'image' => __( 'Bilder', 'mediabees-all-in-one' ),
			'video' => __( 'Videos', 'mediabees-all-in-one' ),
			'pdf'   => __( 'PDFs', 'mediabees-all-in-one' ),
			'audio' => __( 'Audio', 'mediabees-all-in-one' ),
			'other' => __( 'Sonstige', 'mediabees-all-in-one' ),
		);
	}

	/**
	 * Eine Fundstelle als Text mit Link.
	 *
	 * @param array{src:string, src_id:int, src_key:string, level:int} $ref Fundstelle.
	 * @return array{text:string, url:string}
	 */
	private static function describe( array $ref ): array {
		$where = array(
			'content'   => __( 'Inhalt', 'mediabees-all-in-one' ),
			'elementor' => __( 'Elementor', 'mediabees-all-in-one' ),
			'thumbnail' => __( 'Beitragsbild', 'mediabees-all-in-one' ),
			'gallery'   => __( 'Produktgalerie', 'mediabees-all-in-one' ),
			'seo'       => __( 'SEO-Bild', 'mediabees-all-in-one' ),
			'menu'      => __( 'Menüpunkt', 'mediabees-all-in-one' ),
		);
		if ( 'post' === $ref['src'] ) {
			$post = get_post( $ref['src_id'] );
			if ( ! $post ) {
				return array(
					'text' => '',
					'url'  => '',
				);
			}
			$key  = $ref['src_key'];
			$part = $where[ $key ] ?? ( 0 === strpos( $key, 'acf:' ) ? sprintf( /* translators: %s: Feldname */ __( 'Feld „%s“', 'mediabees-all-in-one' ), substr( $key, 4 ) ) : sprintf( /* translators: %s: Feldname */ __( 'Feld „%s“', 'mediabees-all-in-one' ), $key ) );
			if ( 'nav_menu_item' === $post->post_type ) {
				$menus = wp_get_post_terms( $post->ID, 'nav_menu', array( 'fields' => 'names' ) );
				return array(
					/* translators: %s: Menüname */
					'text' => sprintf( __( 'Menü „%s“', 'mediabees-all-in-one' ), is_array( $menus ) && $menus ? implode( ', ', $menus ) : '?' ),
					'url'  => admin_url( 'nav-menus.php' ),
				);
			}
			$type   = get_post_type_object( $post->post_type );
			$title  = '' !== trim( (string) $post->post_title ) ? wp_strip_all_tags( $post->post_title ) : __( '(ohne Titel)', 'mediabees-all-in-one' );
			$status = 'publish' !== $post->post_status ? ' (' . ( get_post_status_object( $post->post_status )->label ?? $post->post_status ) . ')' : '';
			// Rechte nur prüfen, wenn es die Beitragsart gibt (z. B. Elementor-Vorlagen bei ausgeschaltetem Elementor).
			$url = '';
			if ( $type && current_user_can( 'edit_post', $post->ID ) ) {
				$url = 'builder' === get_post_meta( $post->ID, '_elementor_edit_mode', true ) ? admin_url( 'post.php?post=' . $post->ID . '&action=elementor' ) : (string) get_edit_post_link( $post->ID, 'raw' );
			}
			return array(
				'text' => ( $type ? $type->labels->singular_name . ' ' : '' ) . '„' . $title . '“' . $status . ' · ' . $part,
				'url'  => $url,
			);
		}
		if ( 'term' === $ref['src'] ) {
			$term = get_term( $ref['src_id'] );
			return array(
				/* translators: %s: Name */
				'text' => $term && ! is_wp_error( $term ) ? sprintf( __( 'Kategorie „%s“', 'mediabees-all-in-one' ), $term->name ) : __( 'Kategorie', 'mediabees-all-in-one' ),
				'url'  => $term && ! is_wp_error( $term ) ? (string) get_edit_term_link( $term ) : '',
			);
		}
		$names = array(
			'site_icon'                     => __( 'Website-Icon', 'mediabees-all-in-one' ),
			'site_logo'                     => __( 'Website-Logo', 'mediabees-all-in-one' ),
			'woocommerce_placeholder_image' => __( 'WooCommerce-Platzhalterbild', 'mediabees-all-in-one' ),
			'mbaio_seo_settings'            => __( 'SEO-Einstellungen', 'mediabees-all-in-one' ),
			'mbaio_back_to_top_settings'    => __( 'Back to Top', 'mediabees-all-in-one' ),
		);
		$name  = $ref['src_key'];
		$label = $names[ $name ] ?? ( 0 === strpos( $name, 'theme_mods_' ) ? __( 'Theme (Logo, Kopf- oder Hintergrundbild)', 'mediabees-all-in-one' ) : ( 0 === strpos( $name, 'widget_' ) ? __( 'Widget', 'mediabees-all-in-one' ) : sprintf( /* translators: %s: Name der Einstellung */ __( 'Einstellung „%s“', 'mediabees-all-in-one' ), $name ) ) );
		return array(
			'text' => $label,
			'url'  => '',
		);
	}

	/**
	 * Seite ausgeben.
	 */
	public function render(): void {
		self::guard();
		Check_Db::maybe_install();
		$summary  = Check_Db::summary();
		$progress = Check_Scanner::progress();
		$settings = Media_Folders_Module::settings();

		Admin_Ui::page_start(
			__( 'Medien-Prüfung', 'mediabees-all-in-one' ),
			__( 'Findet Dateien der Mediathek, die auf keiner Seite, in keinem Beitrag, keiner Elementor-Vorlage, keinem Menü und keiner Einstellung vorkommen – damit sie sich gezielt löschen lassen und Speicher frei wird.', 'mediabees-all-in-one' ),
			false
		);

		Admin_Ui::card_start( 'mbaio-mc-overview', __( 'Ergebnis', 'mediabees-all-in-one' ) );
		$this->render_status( $summary, $progress, $settings );
		Admin_Ui::card_end();

		if ( $summary['scan'] > 0 && $summary['finished'] ) {
			$this->render_list( $summary, $progress['running'] );
		}

		Admin_Ui::card_start( 'mbaio-mc-help', __( 'So funktioniert’s', 'mediabees-all-in-one' ) );
		?>
		<ul class="mbaio-lc-help">
			<li><?php esc_html_e( 'Durchsucht werden alle Seiten, Beiträge, Elementor-Vorlagen (Header, Footer, Popups), Menüs und Kategorien – auch Entwürfe, geplante und private. Gefunden werden Bilder, Hintergründe, Galerien, Videos und Icons aus Elementor, verlinkte Dateien (z. B. PDFs in Buttons), Beitragsbilder, Logo und Website-Icon, SEO-Bilder und ACF-Felder.', 'mediabees-all-in-one' ); ?></li>
			<li><?php esc_html_e( '„Verwendet“: Die Datei steht an mindestens einer bekannten Stelle – sie lässt sich hier nicht löschen. „Unsicher“: Nur der Dateiname kommt irgendwo vor oder die Adresse steht in den Einstellungen eines anderen Plugins – vor dem Löschen die Fundstelle prüfen. „Nirgends gefunden“: kein Treffer.', 'mediabees-all-in-one' ); ?></li>
			<li><?php esc_html_e( 'Nicht erkennbar ist, ob eine Datei außerhalb der Website verlinkt ist – z. B. eine PDF in einem Newsletter, in der E-Mail-Signatur oder bei Google. Solche Dateien vor dem Löschen bewusst prüfen.', 'mediabees-all-in-one' ); ?></li>
			<li><?php esc_html_e( 'Gelöscht wird endgültig: die Datei mit allen Vorschaubildern. Kurz vorher wird jede Datei noch einmal gesucht; wurde sie inzwischen eingebaut, wird sie übersprungen. Seiten im Papierkorb zählen nicht als Verwendung.', 'mediabees-all-in-one' ); ?></li>
		</ul>
		<?php
		Admin_Ui::card_end();
		Admin_Ui::page_end();
	}

	/**
	 * Status, Zahlen und „Jetzt prüfen“.
	 *
	 * @param array<string, mixed> $summary  Ergebnis.
	 * @param array<string, mixed> $progress Fortschritt.
	 * @param array<string, mixed> $settings Einstellungen.
	 */
	private function render_status( array $summary, array $progress, array $settings ): void {
		$unused = (int) $summary['counts'][ Check_Db::UNUSED ];
		if ( $progress['running'] ) {
			$type  = 'run';
			$icon  = 'dashicons-update';
			$title = __( 'Prüfung läuft …', 'mediabees-all-in-one' );
			$sub   = __( 'Das Ergebnis erscheint hier, sobald alles durchsucht ist.', 'mediabees-all-in-one' );
		} elseif ( ! $summary['finished'] ) {
			$type  = 'none';
			$icon  = 'dashicons-clock';
			$title = __( 'Noch nicht geprüft', 'mediabees-all-in-one' );
			$sub   = __( 'Mit „Jetzt prüfen“ startet die erste Prüfung sofort.', 'mediabees-all-in-one' );
		} elseif ( $unused ) {
			$type = 'warn';
			$icon = 'dashicons-media-default';
			/* translators: 1: Anzahl, 2: Größe */
			$title = sprintf( _n( '%1$s Datei nirgends gefunden (%2$s)', '%1$s Dateien nirgends gefunden (%2$s)', $unused, 'mediabees-all-in-one' ), number_format_i18n( $unused ), size_format( $summary['bytes'][ Check_Db::UNUSED ], 1 ) );
			$sub   = __( 'Unten lassen sie sich ansehen und gezielt löschen.', 'mediabees-all-in-one' );
		} else {
			$type  = 'ok';
			$icon  = 'dashicons-yes-alt';
			$title = __( 'Alle Dateien werden verwendet', 'mediabees-all-in-one' );
			$sub   = $summary['counts'][ Check_Db::UNCERTAIN ] ? __( 'Bei einigen ist die Verwendung unsicher – siehe unten.', 'mediabees-all-in-one' ) : __( 'Keine ungenutzten Dateien gefunden.', 'mediabees-all-in-one' );
		}
		?>
		<div class="mbaio-lc-status mbaio-lc-status--<?php echo esc_attr( $type ); ?>">
			<span class="dashicons <?php echo esc_attr( $icon ); ?>" aria-hidden="true"></span>
			<div class="mbaio-lc-status__text">
				<p class="mbaio-lc-status__title"><?php echo esc_html( $title ); ?></p>
				<p class="mbaio-lc-status__sub"><?php echo esc_html( $sub ); ?></p>
			</div>
			<form class="mbaio-lc-run" id="mbaio-lc-run" method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" data-running="<?php echo $progress['running'] ? '1' : '0'; ?>">
				<input type="hidden" name="action" value="<?php echo esc_attr( self::ACTION_START ); ?>" />
				<?php wp_nonce_field( self::ACTION_START ); ?>
				<button type="submit" class="button button-primary mbaio-button"<?php disabled( $progress['running'] ); ?>><?php esc_html_e( 'Jetzt prüfen', 'mediabees-all-in-one' ); ?></button>
			</form>
		</div>

		<div class="mbaio-lc-progress" id="mbaio-lc-progress"<?php echo $progress['running'] ? '' : ' hidden'; ?>>
			<div class="mbaio-lc-progress__bar" role="progressbar" aria-labelledby="mbaio-lc-progress-text" aria-valuemin="0" aria-valuemax="100" aria-valuenow="<?php echo esc_attr( (string) $progress['percent'] ); ?>">
				<div class="mbaio-lc-progress__fill" style="width:<?php echo esc_attr( (string) $progress['percent'] ); ?>%"></div>
			</div>
			<p class="mbaio-lc-progress__text" id="mbaio-lc-progress-text" aria-live="polite"><?php echo esc_html( (string) $progress['text'] ); ?></p>
		</div>

		<?php if ( $summary['finished'] ) : ?>
			<div class="mbaio-lc-stats">
				<p class="mbaio-lc-stat"><strong><?php echo esc_html( number_format_i18n( $summary['files'] ) ); ?></strong><span><?php esc_html_e( 'Dateien geprüft', 'mediabees-all-in-one' ); ?></span></p>
				<p class="mbaio-lc-stat<?php echo $unused ? ' mbaio-lc-stat--bad' : ''; ?>"><strong><?php echo esc_html( number_format_i18n( $unused ) ); ?></strong><span><?php echo esc_html( sprintf( /* translators: %s: Größe */ __( 'nirgends gefunden · %s', 'mediabees-all-in-one' ), size_format( $summary['bytes'][ Check_Db::UNUSED ], 1 ) ) ); ?></span></p>
				<p class="mbaio-lc-stat"><strong><?php echo esc_html( number_format_i18n( $summary['counts'][ Check_Db::UNCERTAIN ] ) ); ?></strong><span><?php echo esc_html( sprintf( /* translators: %s: Größe */ __( 'unsicher · %s', 'mediabees-all-in-one' ), size_format( $summary['bytes'][ Check_Db::UNCERTAIN ], 1 ) ) ); ?></span></p>
				<p class="mbaio-lc-stat"><strong><?php echo esc_html( number_format_i18n( $summary['counts'][ Check_Db::USED ] ) ); ?></strong><span><?php esc_html_e( 'verwendet', 'mediabees-all-in-one' ); ?></span></p>
			</div>
		<?php endif; ?>
		<p class="mbaio-lc-meta">
			<?php
			$parts = array();
			if ( $summary['finished'] ) {
				/* translators: %s: Datum und Uhrzeit */
				$parts[] = sprintf( __( 'Zuletzt geprüft: %s', 'mediabees-all-in-one' ), Lc_Page::date( $summary['finished'] ) );
			}
			$next = wp_next_scheduled( Check_Scanner::CRON_WEEKLY );
			if ( $next && $settings['check_weekly'] ) {
				/* translators: %s: Datum und Uhrzeit */
				$parts[] = sprintf( __( 'Nächste automatische Prüfung: %s', 'mediabees-all-in-one' ), Lc_Page::date( (int) $next ) );
			} else {
				$parts[] = __( 'Automatische Prüfung ist aus.', 'mediabees-all-in-one' );
			}
			echo esc_html( implode( ' · ', $parts ) ) . ' ';
			?>
			<a href="<?php echo esc_url( Admin_Dashboard::page_url( Settings_Page::SLUG ) . '#mbaio-mf-check' ); ?>"><?php esc_html_e( 'Einstellungen', 'mediabees-all-in-one' ); ?></a>
		</p>
		<?php
	}

	/**
	 * Filter, Liste und Löschen.
	 *
	 * @param array<string, mixed> $summary Ergebnis.
	 * @param bool                 $running Läuft eine neue Prüfung?
	 */
	private function render_list( array $summary, bool $running ): void {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Nur Anzeige.
		$level = isset( $_GET['level'] ) ? (int) $_GET['level'] : Check_Db::UNUSED;
		$level = isset( self::levels()[ $level ] ) ? $level : Check_Db::UNUSED;
		$kind  = isset( $_GET['kind'] ) ? sanitize_key( wp_unslash( $_GET['kind'] ) ) : '';
		$kind  = isset( self::kinds()[ $kind ] ) ? $kind : '';
		$order = isset( $_GET['order'] ) && 'date' === $_GET['order'] ? 'date' : 'size';
		$paged = isset( $_GET['paged'] ) ? max( 1, (int) $_GET['paged'] ) : 1;
		// phpcs:enable WordPress.Security.NonceVerification.Recommended
		$scan  = (int) $summary['scan'];
		$count = Check_Db::count( $scan, $level, $kind );
		$pages = max( 1, (int) ceil( $count['n'] / self::PER_PAGE ) );
		$paged = min( $paged, $pages );
		$rows  = Check_Db::files( $scan, $level, $kind, $order, self::PER_PAGE, ( $paged - 1 ) * self::PER_PAGE );
		$refs  = Check_Db::refs( $scan, array_column( $rows, 'att' ) );
		$can   = Check_Db::USED !== $level && ! $running;
		$base  = array(
			'level' => $level,
			'kind'  => $kind,
			'order' => $order,
		);

		Admin_Ui::card_start( 'mbaio-mc-list', __( 'Dateien', 'mediabees-all-in-one' ) );
		?>
		<ul class="mbaio-mc-levels" aria-label="<?php esc_attr_e( 'Stufe wählen', 'mediabees-all-in-one' ); ?>">
			<?php foreach ( self::levels() as $key => $label ) : ?>
				<li><a class="mbaio-mc-level" href="<?php echo esc_url( self::url( array_merge( $base, array( 'level' => $key ) ) ) . '#mbaio-mc-list' ); ?>"<?php echo $key === $level ? ' aria-current="true"' : ''; ?>><?php echo esc_html( $label ); ?> <small><?php echo esc_html( number_format_i18n( $summary['counts'][ $key ] ) ); ?></small></a></li>
			<?php endforeach; ?>
		</ul>
		<form class="mbaio-mc-filters" method="get" action="<?php echo esc_url( admin_url( 'options-general.php' ) ); ?>">
			<input type="hidden" name="page" value="<?php echo esc_attr( self::SLUG ); ?>" />
			<input type="hidden" name="level" value="<?php echo esc_attr( (string) $level ); ?>" />
			<label for="mbaio-mc-kind"><?php esc_html_e( 'Art', 'mediabees-all-in-one' ); ?>
				<select id="mbaio-mc-kind" class="mbaio-select" name="kind">
					<?php foreach ( self::kinds() as $key => $label ) : ?>
						<option value="<?php echo esc_attr( $key ); ?>" <?php selected( $kind, $key ); ?>><?php echo esc_html( $label ); ?></option>
					<?php endforeach; ?>
				</select>
			</label>
			<label for="mbaio-mc-order"><?php esc_html_e( 'Sortierung', 'mediabees-all-in-one' ); ?>
				<select id="mbaio-mc-order" class="mbaio-select" name="order">
					<option value="size" <?php selected( $order, 'size' ); ?>><?php esc_html_e( 'Größte zuerst', 'mediabees-all-in-one' ); ?></option>
					<option value="date" <?php selected( $order, 'date' ); ?>><?php esc_html_e( 'Neueste zuerst', 'mediabees-all-in-one' ); ?></option>
				</select>
			</label>
			<button type="submit" class="button mbaio-button-ghost"><?php esc_html_e( 'Anzeigen', 'mediabees-all-in-one' ); ?></button>
		</form>
		<p class="mbaio-mc-hint" aria-live="polite">
			<?php
			echo esc_html(
				sprintf(
					/* translators: 1: Anzahl, 2: Größe */
					_n( '%1$s Datei, zusammen %2$s.', '%1$s Dateien, zusammen %2$s.', $count['n'], 'mediabees-all-in-one' ),
					number_format_i18n( $count['n'] ),
					size_format( $count['bytes'], 1 )
				)
			);
			if ( Check_Db::UNCERTAIN === $level ) {
				echo ' ' . esc_html__( 'Vor dem Löschen die Fundstelle prüfen – die Datei könnte noch gebraucht werden.', 'mediabees-all-in-one' );
			}
			if ( $running ) {
				echo ' ' . esc_html__( 'Löschen ist möglich, sobald die laufende Prüfung fertig ist.', 'mediabees-all-in-one' );
			}
			?>
		</p>
		<?php if ( ! $rows ) : ?>
			<p class="mbaio-card__desc"><?php esc_html_e( 'Keine Dateien in dieser Auswahl.', 'mediabees-all-in-one' ); ?></p>
			<?php
			Admin_Ui::card_end();
			return;
		endif;
		?>
		<form id="mbaio-mc-delete" method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" data-mbaio-confirm="<?php echo esc_attr( Check_Db::UNCERTAIN === $level ? __( 'Ausgewählte Dateien endgültig löschen? Bei „unsicher“ könnten sie noch gebraucht werden. Das lässt sich nicht rückgängig machen.', 'mediabees-all-in-one' ) : __( 'Ausgewählte Dateien endgültig löschen (mit allen Vorschaubildern)? Das lässt sich nicht rückgängig machen.', 'mediabees-all-in-one' ) ); ?>">
			<input type="hidden" name="action" value="<?php echo esc_attr( self::ACTION_DELETE ); ?>" />
			<?php foreach ( $base as $key => $value ) : ?>
				<input type="hidden" name="<?php echo esc_attr( $key ); ?>" value="<?php echo esc_attr( (string) $value ); ?>" />
			<?php endforeach; ?>
			<?php wp_nonce_field( self::ACTION_DELETE ); ?>
			<?php if ( $can ) : ?>
				<?php $hint = Backup_Info::hint( __( 'Gelöschte Dateien', 'mediabees-all-in-one' ) ); ?>
				<div class="mbaio-mc-bar">
					<p class="mbaio-mc-backup<?php echo $hint['warn'] ? ' is-warn' : ''; ?>"><?php echo esc_html( $hint['text'] ); ?></p>
					<p id="mbaio-mc-selected" aria-live="polite"></p>
					<button type="submit" class="button mbaio-button-ghost mbaio-button-ghost--danger"><?php esc_html_e( 'Ausgewählte endgültig löschen', 'mediabees-all-in-one' ); ?></button>
				</div>
			<?php endif; ?>
			<div class="mbaio-table-wrap">
				<table class="mbaio-table mbaio-mc-table">
					<caption class="screen-reader-text"><?php echo esc_html( self::levels()[ $level ] ); ?></caption>
					<thead>
						<tr>
							<?php if ( $can ) : ?>
								<td class="mbaio-mc-check"><input type="checkbox" id="mbaio-mc-all" /><label for="mbaio-mc-all" class="screen-reader-text"><?php esc_html_e( 'Alle auf dieser Seite auswählen', 'mediabees-all-in-one' ); ?></label></td>
							<?php endif; ?>
							<th scope="col"><span class="screen-reader-text"><?php esc_html_e( 'Vorschau', 'mediabees-all-in-one' ); ?></span></th>
							<th scope="col"><?php esc_html_e( 'Datei', 'mediabees-all-in-one' ); ?></th>
							<th scope="col" class="mbaio-table__num"><?php esc_html_e( 'Größe', 'mediabees-all-in-one' ); ?></th>
							<th scope="col"><?php esc_html_e( 'Hochgeladen', 'mediabees-all-in-one' ); ?></th>
							<th scope="col"><?php echo esc_html( Check_Db::UNUSED === $level ? __( 'Fundstellen', 'mediabees-all-in-one' ) : __( 'Gefunden in', 'mediabees-all-in-one' ) ); ?></th>
						</tr>
					</thead>
					<tbody>
						<?php foreach ( $rows as $row ) : ?>
							<?php
							$att   = $row['att'];
							$file  = (string) get_post_meta( $att, '_wp_attached_file', true );
							$thumb = 'image' === $row['kind'] ? wp_get_attachment_image_src( $att, 'thumbnail', false ) : false;
							$cb    = 'mbaio-mc-cb-' . $att;
							?>
							<tr>
								<?php if ( $can ) : ?>
									<td class="mbaio-mc-check"><input type="checkbox" id="<?php echo esc_attr( $cb ); ?>" name="ids[]" value="<?php echo esc_attr( (string) $att ); ?>" data-bytes="<?php echo esc_attr( (string) $row['bytes'] ); ?>" /><label for="<?php echo esc_attr( $cb ); ?>" class="screen-reader-text"><?php echo esc_html( basename( $file ) ); ?></label></td>
								<?php endif; ?>
								<td>
									<?php if ( $thumb ) : ?>
										<img class="mbaio-mc-thumb" src="<?php echo esc_url( $thumb[0] ); ?>" alt="" loading="lazy" width="56" height="56" />
									<?php else : ?>
										<span class="mbaio-mc-thumb dashicons <?php echo esc_attr( array( 'video' => 'dashicons-video-alt3', 'audio' => 'dashicons-format-audio', 'pdf' => 'dashicons-pdf' )[ $row['kind'] ] ?? 'dashicons-media-default' ); ?>" aria-hidden="true"></span>
									<?php endif; ?>
								</td>
								<td class="mbaio-mc-name">
									<strong><a href="<?php echo esc_url( (string) get_edit_post_link( $att, 'raw' ) ); ?>"><?php echo esc_html( '' !== $row['title'] ? $row['title'] : basename( $file ) ); ?></a></strong>
									<small><?php echo esc_html( $file ); ?></small>
								</td>
								<td class="mbaio-table__num"><?php echo esc_html( size_format( $row['bytes'], 1 ) ); ?></td>
								<td><?php echo esc_html( mysql2date( 'd.m.Y', $row['date'] ) ); ?></td>
								<td>
									<?php
									$list = $refs[ $att ] ?? array();
									if ( ! $list ) {
										echo '<span class="mbaio-mc-where">' . esc_html__( '–', 'mediabees-all-in-one' ) . '</span>';
									} else {
										echo '<ul class="mbaio-mc-where">';
										foreach ( array_slice( $list, 0, 4 ) as $ref ) {
											$d = self::describe( $ref );
											if ( '' === $d['text'] ) {
												continue;
											}
											$text = $d['text'] . ( Check_Db::UNCERTAIN === $ref['level'] ? ' ' . __( '(nur Dateiname bzw. fremde Einstellung)', 'mediabees-all-in-one' ) : '' );
											echo '<li class="' . ( Check_Db::UNCERTAIN === $ref['level'] ? 'is-uncertain' : '' ) . '">' . ( '' !== $d['url'] ? '<a href="' . esc_url( $d['url'] ) . '">' . esc_html( $text ) . '</a>' : esc_html( $text ) ) . '</li>';
										}
										if ( count( $list ) > 4 ) {
											/* translators: %s: Anzahl */
											echo '<li>' . esc_html( sprintf( __( '+ %s weitere', 'mediabees-all-in-one' ), number_format_i18n( count( $list ) - 4 ) ) ) . '</li>';
										}
										echo '</ul>';
									}
									?>
								</td>
							</tr>
						<?php endforeach; ?>
					</tbody>
				</table>
			</div>
		</form>
		<?php if ( $pages > 1 ) : ?>
			<nav class="mbaio-mc-pages" aria-label="<?php esc_attr_e( 'Seiten', 'mediabees-all-in-one' ); ?>">
				<?php if ( $paged > 1 ) : ?>
					<a class="button mbaio-button-ghost" href="<?php echo esc_url( self::url( array_merge( $base, array( 'paged' => $paged - 1 ) ) ) . '#mbaio-mc-list' ); ?>"><?php esc_html_e( '← Zurück', 'mediabees-all-in-one' ); ?></a>
				<?php endif; ?>
				<span class="mbaio-mc-hint" style="margin:0;align-self:center">
					<?php
					/* translators: 1: aktuelle Seite, 2: Seitenzahl */
					echo esc_html( sprintf( __( 'Seite %1$s von %2$s', 'mediabees-all-in-one' ), number_format_i18n( $paged ), number_format_i18n( $pages ) ) );
					?>
				</span>
				<?php if ( $paged < $pages ) : ?>
					<a class="button mbaio-button-ghost" href="<?php echo esc_url( self::url( array_merge( $base, array( 'paged' => $paged + 1 ) ) ) . '#mbaio-mc-list' ); ?>"><?php esc_html_e( 'Weiter →', 'mediabees-all-in-one' ); ?></a>
				<?php endif; ?>
			</nav>
		<?php endif; ?>
		<?php
		Admin_Ui::card_end();
	}
}
