<?php
/**
 * Verwaltungsseite des Moduls „Weiterleitungen“.
 *
 * Alle Änderungen laufen über admin-post.php mit Nonce und Rechteprüfung;
 * die Einstellungen über die Settings API (options.php).
 *
 * @package MediaBees\AIO
 */

namespace MediaBees\AIO\Modules\Redirects;

use MediaBees\AIO\Admin_Dashboard;
use MediaBees\AIO\Admin_Ui;
use WP_Error;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Weiterleitungen verwalten.
 */
final class Settings_Page {

	/**
	 * Seiten-Slug.
	 */
	public const SLUG = 'mbaio-redirects';

	/**
	 * Gruppe für die Settings API.
	 */
	private const GROUP = 'mbaio_redirects_group';

	/**
	 * Aktionen für admin-post.php.
	 */
	public const ACTION_SAVE       = 'mbaio_redirect_save';
	public const ACTION_DELETE     = 'mbaio_redirect_delete';
	public const ACTION_LOG_DELETE = 'mbaio_404_delete';
	public const ACTION_LOG_CLEAR  = 'mbaio_404_clear';
	public const ACTION_EXPORT     = 'mbaio_redirects_export';
	public const ACTION_IMPORT     = 'mbaio_redirects_import';

	/**
	 * Einträge pro Seite in den Tabellen.
	 */
	private const PER_PAGE = 50;

	/**
	 * Hooks registrieren.
	 */
	public function register(): void {
		add_action( 'admin_menu', array( $this, 'add_page' ), 20 );
		add_action( 'admin_init', array( $this, 'register_setting' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue' ) );

		add_action( 'admin_post_' . self::ACTION_SAVE, array( $this, 'handle_save' ) );
		add_action( 'admin_post_' . self::ACTION_DELETE, array( $this, 'handle_delete' ) );
		add_action( 'admin_post_' . self::ACTION_LOG_DELETE, array( $this, 'handle_log_delete' ) );
		add_action( 'admin_post_' . self::ACTION_LOG_CLEAR, array( $this, 'handle_log_clear' ) );
		add_action( 'admin_post_' . self::ACTION_EXPORT, array( $this, 'handle_export' ) );
		add_action( 'admin_post_' . self::ACTION_IMPORT, array( $this, 'handle_import' ) );
	}

	/**
	 * Unterseite (unsichtbar im Menü).
	 */
	public function add_page(): void {
		add_submenu_page(
			Admin_Dashboard::HIDDEN_PARENT,
			__( 'Weiterleitungen – MB All-In-One', 'mediabees-all-in-one' ),
			__( 'Weiterleitungen', 'mediabees-all-in-one' ),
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
			Redirects_Module::SETTINGS_OPTION,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( Redirects_Module::class, 'sanitize_settings' ),
				'show_in_rest'      => false,
			)
		);
	}

	/**
	 * CSS und Skript nur auf dieser Seite.
	 */
	public function enqueue(): void {
		$page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Nur Lesen.
		if ( self::SLUG !== $page ) {
			return;
		}
		wp_enqueue_style( 'mbaio-redirects', MBAIO_URL . 'modules/redirects/assets/redirects.css', array( 'mbaio-admin' ), MBAIO_VERSION );
		wp_enqueue_script( 'mbaio-redirects', MBAIO_URL . 'modules/redirects/assets/redirects.js', array(), MBAIO_VERSION, true );
	}

	/**
	 * URL dieser Seite.
	 *
	 * @param array<string, scalar> $args   Zusätzliche Parameter.
	 * @param string                $anchor Sprungmarke ohne „#“.
	 */
	public static function url( array $args = array(), string $anchor = '' ): string {
		$url = Admin_Dashboard::page_url( self::SLUG );
		if ( $args ) {
			$url = add_query_arg( array_map( 'rawurlencode', array_map( 'strval', $args ) ), $url );
		}
		return '' !== $anchor ? $url . '#' . $anchor : $url;
	}

	/* ---------------------------------------------------------------------
	 * Aktionen
	 * ------------------------------------------------------------------- */

	/**
	 * Rechte und Nonce prüfen.
	 *
	 * @param string $action Aktion.
	 */
	private static function verify( string $action ): void {
		if ( ! current_user_can( Admin_Dashboard::CAPABILITY ) ) {
			wp_die( esc_html__( 'Du hast keine Berechtigung für diese Aktion.', 'mediabees-all-in-one' ), 403 );
		}
		check_admin_referer( $action );
		Store::maybe_install();
	}

	/**
	 * Meldung merken und zurück zur Seite.
	 *
	 * @param string               $type    success oder error.
	 * @param string               $message Text (wird escaped).
	 * @param string               $anchor  Sprungmarke.
	 * @param array<string, mixed> $args    Zusätzliche Parameter.
	 */
	private static function finish( string $type, string $message, string $anchor = '', array $args = array() ): void {
		if ( '' !== $message ) {
			add_settings_error( 'mbaio_redirects', 'mbaio_redirects', esc_html( $message ), $type );
			set_transient( 'settings_errors', get_settings_errors(), 30 );
			$args['settings-updated'] = 'true';
		}
		wp_safe_redirect( self::url( $args, $anchor ) );
		exit;
	}

	/**
	 * Weiterleitung anlegen oder ändern.
	 */
	public function handle_save(): void {
		self::verify( self::ACTION_SAVE );

		// phpcs:disable WordPress.Security.NonceVerification.Missing -- verify() prüft die Nonce.
		$id     = isset( $_POST['mbaio_id'] ) ? absint( wp_unslash( $_POST['mbaio_id'] ) ) : 0;
		$source = self::posted_text( 'mbaio_source' );
		$target = self::posted_text( 'mbaio_target' );
		$type   = isset( $_POST['mbaio_type'] ) ? absint( wp_unslash( $_POST['mbaio_type'] ) ) : 301;
		// phpcs:enable

		if ( $id > 0 && null === Store::get( $id ) ) {
			self::finish( 'error', __( 'Die Weiterleitung existiert nicht mehr.', 'mediabees-all-in-one' ), 'mbaio-redirect-form' );
		}

		$result = Store::save( $source, $target, $type, $id );

		if ( is_wp_error( $result ) ) {
			// Eingaben behalten, damit nichts neu getippt werden muss.
			set_transient(
				self::form_transient(),
				array(
					'id'     => $id,
					'source' => $source,
					'target' => $target,
					'type'   => $type,
					'error'  => $result->get_error_message(),
					'field'  => self::error_field( (string) $result->get_error_code() ),
				),
				5 * MINUTE_IN_SECONDS
			);
			// Fehler erscheint direkt im Formular (mit Bezug zum Feld), nicht oben auf der Seite.
			self::finish( 'error', '', 'mbaio-redirect-form' );
		}

		self::finish(
			'success',
			$id > 0 ? __( 'Weiterleitung gespeichert.', 'mediabees-all-in-one' ) : __( 'Weiterleitung angelegt.', 'mediabees-all-in-one' ),
			'mbaio-redirects-list'
		);
	}

	/**
	 * Weiterleitungen löschen (eine oder ausgewählte).
	 */
	public function handle_delete(): void {
		self::verify( self::ACTION_DELETE );
		$ids     = self::posted_ids();
		$deleted = Store::delete( $ids );
		if ( 0 === $deleted ) {
			self::finish( 'error', __( 'Keine Weiterleitung ausgewählt.', 'mediabees-all-in-one' ), 'mbaio-redirects-list' );
		}
		/* translators: %d: Anzahl */
		self::finish( 'success', sprintf( _n( '%d Weiterleitung gelöscht.', '%d Weiterleitungen gelöscht.', $deleted, 'mediabees-all-in-one' ), $deleted ), 'mbaio-redirects-list' );
	}

	/**
	 * Einträge im 404-Protokoll löschen.
	 */
	public function handle_log_delete(): void {
		self::verify( self::ACTION_LOG_DELETE );
		$deleted = Log::delete( self::posted_ids() );
		if ( 0 === $deleted ) {
			self::finish( 'error', __( 'Kein Eintrag ausgewählt.', 'mediabees-all-in-one' ), 'mbaio-404-log' );
		}
		/* translators: %d: Anzahl */
		self::finish( 'success', sprintf( _n( '%d Eintrag gelöscht.', '%d Einträge gelöscht.', $deleted, 'mediabees-all-in-one' ), $deleted ), 'mbaio-404-log' );
	}

	/**
	 * 404-Protokoll leeren.
	 */
	public function handle_log_clear(): void {
		self::verify( self::ACTION_LOG_CLEAR );
		Log::clear();
		self::finish( 'success', __( 'Das 404-Protokoll wurde geleert.', 'mediabees-all-in-one' ), 'mbaio-404-log' );
	}

	/**
	 * Gesendeter Text für Adressen. Bewusst ohne sanitize_text_field(), weil das kodierte
	 * Zeichen wie %20 entfernen würde – geprüft wird anschließend in Path.
	 *
	 * @param string $key Feldname.
	 */
	private static function posted_text( string $key ): string {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- verify() prüft die Nonce, Path prüft den Inhalt.
		$value = isset( $_POST[ $key ] ) && is_string( $_POST[ $key ] ) ? (string) wp_unslash( $_POST[ $key ] ) : '';
		return trim( mb_substr( wp_check_invalid_utf8( $value ), 0, Path::MAX_LENGTH + 10, 'UTF-8' ) );
	}

	/**
	 * Gesendete IDs (einzelner Löschen-Button oder Auswahl).
	 *
	 * @return int[]
	 */
	private static function posted_ids(): array {
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- verify() prüft die Nonce.
		if ( isset( $_POST['mbaio_delete_one'] ) ) {
			return array( absint( wp_unslash( $_POST['mbaio_delete_one'] ) ) );
		}
		$ids = isset( $_POST['mbaio_ids'] ) && is_array( $_POST['mbaio_ids'] ) ? array_map( 'absint', wp_unslash( $_POST['mbaio_ids'] ) ) : array();
		// phpcs:enable
		return array_slice( $ids, 0, 500 );
	}

	/**
	 * CSV-Export.
	 */
	public function handle_export(): void {
		self::verify( self::ACTION_EXPORT );
		$host     = (string) wp_parse_url( home_url(), PHP_URL_HOST );
		$filename = 'weiterleitungen-' . sanitize_file_name( $host ) . '-' . gmdate( 'Y-m-d' ) . '.csv';

		nocache_headers();
		header( 'Content-Type: text/csv; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="' . $filename . '"' );
		header( 'X-Content-Type-Options: nosniff' );
		Csv::output();
		exit;
	}

	/**
	 * CSV-Import.
	 */
	public function handle_import(): void {
		self::verify( self::ACTION_IMPORT );

		$file = isset( $_FILES['mbaio_csv_file'] ) && is_array( $_FILES['mbaio_csv_file'] ) ? $_FILES['mbaio_csv_file'] : null; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Wird unten geprüft.
		if ( null === $file || ! isset( $file['error'], $file['tmp_name'], $file['size'] ) || UPLOAD_ERR_OK !== (int) $file['error'] ) {
			self::finish( 'error', __( 'Bitte wähle eine CSV-Datei aus.', 'mediabees-all-in-one' ), 'mbaio-redirects-csv' );
		}
		if ( (int) $file['size'] <= 0 || (int) $file['size'] > Csv::MAX_BYTES ) {
			self::finish( 'error', __( 'Die Datei ist leer oder zu groß (maximal 2 MB).', 'mediabees-all-in-one' ), 'mbaio-redirects-csv' );
		}
		$name = isset( $file['name'] ) ? (string) $file['name'] : '';
		if ( '' !== $name && ! in_array( strtolower( pathinfo( $name, PATHINFO_EXTENSION ) ), array( 'csv', 'txt' ), true ) ) {
			self::finish( 'error', __( 'Es werden nur .csv-Dateien akzeptiert.', 'mediabees-all-in-one' ), 'mbaio-redirects-csv' );
		}
		$tmp = (string) $file['tmp_name'];
		if ( ! is_uploaded_file( $tmp ) ) {
			self::finish( 'error', __( 'Die Datei konnte nicht gelesen werden.', 'mediabees-all-in-one' ), 'mbaio-redirects-csv' );
		}
		$content = file_get_contents( $tmp ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Temporäre Upload-Datei, wird nicht gespeichert.
		if ( false === $content ) {
			self::finish( 'error', __( 'Die Datei konnte nicht gelesen werden.', 'mediabees-all-in-one' ), 'mbaio-redirects-csv' );
		}

		$result = Csv::import( (string) $content );
		if ( is_wp_error( $result ) ) {
			self::finish( 'error', $result->get_error_message(), 'mbaio-redirects-csv' );
		}

		self::finish( $result['errors'] && 0 === $result['created'] + $result['updated'] ? 'error' : 'success', self::import_message( $result ), 'mbaio-redirects-csv' );
	}

	/**
	 * Ergebnis des CSV-Imports als Text.
	 *
	 * @param array{created:int, updated:int, errors:string[], header?:string} $result Ergebnis.
	 */
	public static function import_message( array $result ): string {
		$message = sprintf(
			/* translators: 1: neu, 2: aktualisiert */
			__( 'CSV-Import: %1$d neu angelegt, %2$d aktualisiert.', 'mediabees-all-in-one' ),
			$result['created'],
			$result['updated']
		);
		if ( ! empty( $result['header'] ) && ! preg_match( '/^(?:alte adresse|alte url|alt|old|old url|source|quelle|von|from|url|adresse)\s*(?:;|$)/i', $result['header'] ) ) {
			/* translators: %s: Inhalt der ersten Zeile */
			$message .= ' ' . sprintf( __( 'Zeile 1 („%s“) wurde als Überschrift übersprungen.', 'mediabees-all-in-one' ), mb_substr( $result['header'], 0, 80, 'UTF-8' ) );
		}
		$errors = count( $result['errors'] );
		if ( $errors ) {
			/* translators: %d: Anzahl */
			$message .= ' ' . sprintf( _n( '%d Zeile übersprungen:', '%d Zeilen übersprungen:', $errors, 'mediabees-all-in-one' ), $errors );
			$message .= ' ' . implode( ' · ', array_slice( $result['errors'], 0, 10 ) );
			if ( $errors > 10 ) {
				$message .= ' …';
			}
		}
		return $message;
	}

	/**
	 * Welches Feld betrifft ein Fehler?
	 *
	 * @param string $code Fehlercode.
	 */
	private static function error_field( string $code ): string {
		if ( 0 === strpos( $code, 'mbaio_target' ) || 'mbaio_loop' === $code ) {
			return 'target';
		}
		if ( 'mbaio_type' === $code ) {
			return 'type';
		}
		return 'source';
	}

	/**
	 * Nonce-Feld ohne id-Attribut (mehrere Formulare auf einer Seite, ids müssen eindeutig sein).
	 *
	 * @param string $action Aktion.
	 */
	private static function nonce( string $action ): void {
		echo '<input type="hidden" name="_wpnonce" value="' . esc_attr( wp_create_nonce( $action ) ) . '" />';
		wp_referer_field();
	}

	/**
	 * Name des Zwischenspeichers für Formulareingaben (pro Benutzer).
	 */
	private static function form_transient(): string {
		return 'mbaio_redirect_form_' . get_current_user_id();
	}

	/* ---------------------------------------------------------------------
	 * Ausgabe
	 * ------------------------------------------------------------------- */

	/**
	 * Seite ausgeben.
	 */
	public function render(): void {
		if ( ! current_user_can( Admin_Dashboard::CAPABILITY ) ) {
			wp_die( esc_html__( 'Du hast keine Berechtigung für diese Seite.', 'mediabees-all-in-one' ), 403 );
		}
		Store::maybe_install();

		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Nur Anzeige (Seite, Suche, Sortierung).
		$search   = isset( $_GET['rs'] ) ? sanitize_text_field( wp_unslash( $_GET['rs'] ) ) : '';
		$r_page   = isset( $_GET['rpage'] ) ? max( 1, absint( wp_unslash( $_GET['rpage'] ) ) ) : 1;
		$l_page   = isset( $_GET['lpage'] ) ? max( 1, absint( wp_unslash( $_GET['lpage'] ) ) ) : 1;
		$l_order  = isset( $_GET['lorder'] ) && 'last_seen' === sanitize_key( wp_unslash( $_GET['lorder'] ) ) ? 'last_seen' : 'hits';
		$edit_id  = isset( $_GET['edit'] ) ? absint( wp_unslash( $_GET['edit'] ) ) : 0;
		$from_log = isset( $_GET['from_log'] ) ? absint( wp_unslash( $_GET['from_log'] ) ) : 0;
		// phpcs:enable

		$settings  = Redirects_Module::settings();
		$redirects = Store::query( $search, $r_page, self::PER_PAGE );
		$log       = Log::query( $l_order, $l_page, self::PER_PAGE );
		$form      = $this->form_values( $edit_id, $from_log );

		Admin_Ui::page_start(
			__( 'Weiterleitungen', 'mediabees-all-in-one' ),
			__( 'Leite alte Adressen gezielt auf neue Seiten weiter, z. B. nach einem Relaunch, und sieh im 404-Protokoll, welche Adressen ins Leere laufen.', 'mediabees-all-in-one' )
		);

		if ( defined( 'REDIRECTION_VERSION' ) ) {
			Admin_Ui::notice( 'warning', __( 'Das Plugin „Redirection“ ist ebenfalls aktiv. Lege Weiterleitungen nur an einer Stelle an, sonst ist unklar, welche greift.', 'mediabees-all-in-one' ) );
		}
		?>
		<nav class="mbaio-jump" aria-label="<?php esc_attr_e( 'Bereiche dieser Seite', 'mediabees-all-in-one' ); ?>">
			<ul>
				<li><a href="#mbaio-redirect-form"><?php echo esc_html( $form['id'] ? __( 'Bearbeiten', 'mediabees-all-in-one' ) : __( 'Neue Weiterleitung', 'mediabees-all-in-one' ) ); ?></a></li>
				<?php /* translators: %s: Anzahl */ ?>
				<li><a href="#mbaio-redirects-list"><?php echo esc_html( sprintf( __( 'Weiterleitungen (%s)', 'mediabees-all-in-one' ), number_format_i18n( Store::count() ) ) ); ?></a></li>
				<?php /* translators: %s: Anzahl */ ?>
				<li><a href="#mbaio-404-log"><?php echo esc_html( sprintf( __( '404-Protokoll (%s)', 'mediabees-all-in-one' ), number_format_i18n( $log['total'] ) ) ); ?></a></li>
				<li><a href="#mbaio-redirects-csv"><?php esc_html_e( 'CSV-Import/-Export', 'mediabees-all-in-one' ); ?></a></li>
				<li><a href="#mbaio-redirects-settings"><?php esc_html_e( 'Einstellungen', 'mediabees-all-in-one' ); ?></a></li>
			</ul>
		</nav>
		<?php
		$this->render_form( $form );
		$this->render_list( $redirects, $search, $r_page );
		$this->render_log( $log, $settings, $l_order, $l_page );
		$this->render_csv();
		$this->render_settings( $settings );

		Admin_Ui::page_end();
	}

	/**
	 * Werte für das Formular (neu, bearbeiten, aus dem Protokoll oder nach einem Fehler).
	 *
	 * @param int $edit_id  Zu bearbeitende Weiterleitung.
	 * @param int $from_log Eintrag aus dem 404-Protokoll.
	 * @return array{id:int, source:string, target:string, type:int, error:string, field:string}
	 */
	private function form_values( int $edit_id, int $from_log ): array {
		$values = array(
			'id'     => 0,
			'source' => '',
			'target' => '',
			'type'   => 301,
			'error'  => '',
			'field'  => '',
		);

		$kept = get_transient( self::form_transient() );
		if ( is_array( $kept ) ) {
			delete_transient( self::form_transient() );
			return array(
				'id'     => absint( $kept['id'] ?? 0 ),
				'source' => is_string( $kept['source'] ?? null ) ? $kept['source'] : '',
				'target' => is_string( $kept['target'] ?? null ) ? $kept['target'] : '',
				'type'   => in_array( (int) ( $kept['type'] ?? 301 ), Store::TYPES, true ) ? (int) $kept['type'] : 301,
				'error'  => is_string( $kept['error'] ?? null ) ? $kept['error'] : '',
				'field'  => in_array( $kept['field'] ?? '', array( 'source', 'target', 'type' ), true ) ? $kept['field'] : 'source',
			);
		}

		if ( $edit_id ) {
			$row = Store::get( $edit_id );
			if ( $row ) {
				return array_merge(
					$values,
					array(
						'id'     => (int) $row['id'],
						'source' => (string) $row['source'],
						'target' => (string) $row['target'],
						'type'   => (int) $row['type'],
					)
				);
			}
		}

		if ( $from_log ) {
			$row = Log::get( $from_log );
			if ( $row ) {
				$values['source'] = (string) $row['url'];
			}
		} elseif ( ! $edit_id && isset( $_GET['source'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Nur Vorbelegung des Formulars (z. B. aus der Link-Prüfung).
			$values['source'] = substr( sanitize_text_field( wp_unslash( $_GET['source'] ) ), 0, 2000 ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Nur Vorbelegung.
		}
		return $values;
	}

	/**
	 * Formular „Neue Weiterleitung“ / „Weiterleitung bearbeiten“.
	 *
	 * @param array{id:int, source:string, target:string, type:int, error:string, field:string} $form Werte.
	 */
	private function render_form( array $form ): void {
		$editing = $form['id'] > 0;
		Admin_Ui::card_start(
			'mbaio-redirect-form',
			$editing ? __( 'Weiterleitung bearbeiten', 'mediabees-all-in-one' ) : __( 'Neue Weiterleitung', 'mediabees-all-in-one' ),
			__( 'Die alte Adresse muss genau übereinstimmen. Groß-/Kleinschreibung und ein Schrägstrich am Ende spielen keine Rolle. Parameter wie ?utm_source=… werden an das Ziel weitergegeben.', 'mediabees-all-in-one' )
		);
		$home = untrailingslashit( home_url() );
		?>
		<form class="mbaio-redirect-form" method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<input type="hidden" name="action" value="<?php echo esc_attr( self::ACTION_SAVE ); ?>" />
			<input type="hidden" name="mbaio_id" value="<?php echo esc_attr( (string) $form['id'] ); ?>" />
			<?php self::nonce( self::ACTION_SAVE ); ?>

			<?php if ( '' !== $form['error'] ) : ?>
				<div class="mbaio-notice mbaio-notice--error" id="mbaio-form-error" role="alert">
					<span class="dashicons dashicons-warning" aria-hidden="true"></span>
					<p><?php echo esc_html( $form['error'] ); ?></p>
				</div>
			<?php endif; ?>

			<div class="mbaio-redirect-form__grid">
				<p class="mbaio-redirect-form__field">
					<label class="mbaio-setting__label" for="mbaio-source"><?php esc_html_e( 'Alte Adresse', 'mediabees-all-in-one' ); ?></label>
					<span class="mbaio-setting__desc" id="mbaio-source-desc">
						<?php
						/* translators: %s: Adresse der Website */
						echo esc_html( sprintf( __( 'Pfad auf %s, z. B. /alte-seite/ oder /index.php?id=12', 'mediabees-all-in-one' ), $home ) );
						?>
					</span>
					<input type="text" id="mbaio-source" name="mbaio_source" value="<?php echo esc_attr( $form['source'] ); ?>" required maxlength="<?php echo esc_attr( (string) Path::MAX_LENGTH ); ?>" autocomplete="off" spellcheck="false" <?php echo self::invalid_attrs( $form, 'source', 'mbaio-source-desc' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- In invalid_attrs() escaped. ?> placeholder="/alte-seite/" />
				</p>

				<p class="mbaio-redirect-form__field" id="mbaio-target-field">
					<label class="mbaio-setting__label" for="mbaio-target"><?php esc_html_e( 'Ziel', 'mediabees-all-in-one' ); ?></label>
					<span class="mbaio-setting__desc" id="mbaio-target-desc"><?php esc_html_e( 'Pfad dieser Website (/neue-seite/) oder vollständige Adresse (https://…). Bei 410 leer lassen.', 'mediabees-all-in-one' ); ?></span>
					<input type="text" id="mbaio-target" name="mbaio_target" value="<?php echo esc_attr( $form['target'] ); ?>" maxlength="<?php echo esc_attr( (string) Path::MAX_LENGTH ); ?>" autocomplete="off" spellcheck="false" <?php echo self::invalid_attrs( $form, 'target', 'mbaio-target-desc' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- In invalid_attrs() escaped. ?> placeholder="/neue-seite/" <?php echo 410 === $form['type'] ? '' : 'required'; ?> />
				</p>

				<p class="mbaio-redirect-form__field mbaio-redirect-form__field--type">
					<label class="mbaio-setting__label" for="mbaio-type"><?php esc_html_e( 'Art', 'mediabees-all-in-one' ); ?></label>
					<span class="mbaio-setting__desc" id="mbaio-type-desc"><?php esc_html_e( 'Im Zweifel 301.', 'mediabees-all-in-one' ); ?></span>
					<select id="mbaio-type" name="mbaio_type" <?php echo self::invalid_attrs( $form, 'type', 'mbaio-type-desc' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- In invalid_attrs() escaped. ?>>
						<?php foreach ( Store::type_labels() as $code => $label ) : ?>
							<option value="<?php echo esc_attr( (string) $code ); ?>" <?php selected( $form['type'], $code ); ?>><?php echo esc_html( $label ); ?></option>
						<?php endforeach; ?>
					</select>
				</p>
			</div>

			<div class="mbaio-actions">
				<button type="submit" class="button button-primary mbaio-button">
					<?php echo esc_html( $editing ? __( 'Änderungen speichern', 'mediabees-all-in-one' ) : __( 'Weiterleitung anlegen', 'mediabees-all-in-one' ) ); ?>
				</button>
				<?php if ( $editing || '' !== $form['source'] ) : ?>
					<a class="mbaio-link mbaio-redirect-form__cancel" href="<?php echo esc_url( self::url() ); ?>"><?php esc_html_e( 'Abbrechen', 'mediabees-all-in-one' ); ?></a>
				<?php endif; ?>
			</div>
		</form>
		<?php
		Admin_Ui::card_end();
	}

	/**
	 * aria-describedby (und bei Fehlern aria-invalid) für ein Formularfeld.
	 *
	 * @param array<string, mixed> $form    Formularwerte.
	 * @param string               $field   Feld.
	 * @param string               $desc_id ID der Beschreibung.
	 */
	private static function invalid_attrs( array $form, string $field, string $desc_id ): string {
		if ( '' !== $form['error'] && $field === $form['field'] ) {
			return 'aria-invalid="true" aria-describedby="' . esc_attr( $desc_id . ' mbaio-form-error' ) . '"';
		}
		return 'aria-describedby="' . esc_attr( $desc_id ) . '"';
	}

	/**
	 * Liste der Weiterleitungen.
	 *
	 * @param array{rows:array<int, array<string, mixed>>, total:int} $data   Daten.
	 * @param string                                                  $search Suchbegriff.
	 * @param int                                                     $page   Aktuelle Seite.
	 */
	private function render_list( array $data, string $search, int $page ): void {
		$total = Store::count();
		Admin_Ui::card_start( 'mbaio-redirects-list', __( 'Weiterleitungen', 'mediabees-all-in-one' ) );

		if ( 0 === $total ) {
			echo '<p class="mbaio-card__desc">' . esc_html__( 'Noch keine Weiterleitungen. Lege oben die erste an oder importiere eine CSV-Datei.', 'mediabees-all-in-one' ) . '</p>';
			Admin_Ui::card_end();
			return;
		}
		?>
		<form class="mbaio-table-search" method="get" action="<?php echo esc_url( admin_url( Admin_Dashboard::HIDDEN_PARENT ) ); ?>" role="search">
			<input type="hidden" name="page" value="<?php echo esc_attr( self::SLUG ); ?>" />
			<label class="screen-reader-text" for="mbaio-redirects-search"><?php esc_html_e( 'Weiterleitungen durchsuchen', 'mediabees-all-in-one' ); ?></label>
			<input type="search" id="mbaio-redirects-search" name="rs" value="<?php echo esc_attr( $search ); ?>" placeholder="<?php esc_attr_e( 'Adresse oder Ziel suchen …', 'mediabees-all-in-one' ); ?>" />
			<button type="submit" class="button mbaio-button-ghost"><?php esc_html_e( 'Suchen', 'mediabees-all-in-one' ); ?></button>
			<?php if ( '' !== $search ) : ?>
				<a class="mbaio-link" href="<?php echo esc_url( self::url( array(), 'mbaio-redirects-list' ) ); ?>"><?php esc_html_e( 'Suche zurücksetzen', 'mediabees-all-in-one' ); ?></a>
			<?php endif; ?>
		</form>

		<?php if ( ! $data['rows'] ) : ?>
			<p class="mbaio-card__desc" role="status"><?php esc_html_e( 'Keine passenden Weiterleitungen gefunden.', 'mediabees-all-in-one' ); ?></p>
			<?php
			Admin_Ui::card_end();
			return;
		endif;
		?>

		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" data-mbaio-confirm="<?php esc_attr_e( 'Die Weiterleitung(en) wirklich löschen?', 'mediabees-all-in-one' ); ?>">
			<input type="hidden" name="action" value="<?php echo esc_attr( self::ACTION_DELETE ); ?>" />
			<?php self::nonce( self::ACTION_DELETE ); ?>
			<div class="mbaio-table-wrap">
				<table class="mbaio-table">
					<caption class="screen-reader-text"><?php esc_html_e( 'Weiterleitungen', 'mediabees-all-in-one' ); ?></caption>
					<thead>
						<tr>
							<td class="mbaio-table__check">
								<input type="checkbox" class="mbaio-select-all" id="mbaio-redirects-all" data-mbaio-select="mbaio-redirect-id" hidden />
								<label class="screen-reader-text" for="mbaio-redirects-all"><?php esc_html_e( 'Alle auswählen', 'mediabees-all-in-one' ); ?></label>
							</td>
							<th scope="col"><?php esc_html_e( 'Alte Adresse', 'mediabees-all-in-one' ); ?></th>
							<th scope="col"><?php esc_html_e( 'Ziel', 'mediabees-all-in-one' ); ?></th>
							<th scope="col"><?php esc_html_e( 'Art', 'mediabees-all-in-one' ); ?></th>
							<th scope="col" class="mbaio-table__num"><?php esc_html_e( 'Aufrufe', 'mediabees-all-in-one' ); ?></th>
							<th scope="col"><?php esc_html_e( 'Zuletzt', 'mediabees-all-in-one' ); ?></th>
							<th scope="col"><span class="screen-reader-text"><?php esc_html_e( 'Aktionen', 'mediabees-all-in-one' ); ?></span></th>
						</tr>
					</thead>
					<tbody>
						<?php foreach ( $data['rows'] as $row ) : ?>
							<?php
							$id     = (int) $row['id'];
							$type   = (int) $row['type'];
							$target = (string) $row['target'];
							?>
							<tr>
								<td class="mbaio-table__check">
									<input type="checkbox" class="mbaio-redirect-id" id="mbaio-redirect-<?php echo esc_attr( (string) $id ); ?>" name="mbaio_ids[]" value="<?php echo esc_attr( (string) $id ); ?>" />
									<label class="screen-reader-text" for="mbaio-redirect-<?php echo esc_attr( (string) $id ); ?>">
										<?php
										/* translators: %s: alte Adresse */
										echo esc_html( sprintf( __( 'Auswählen: %s', 'mediabees-all-in-one' ), (string) $row['source'] ) );
										?>
									</label>
								</td>
								<td class="mbaio-table__url"><code><?php echo esc_html( (string) $row['source'] ); ?></code></td>
								<td class="mbaio-table__url">
									<?php if ( 410 === $type ) : ?>
										<span class="mbaio-muted"><?php esc_html_e( '– (gelöscht)', 'mediabees-all-in-one' ); ?></span>
									<?php else : ?>
										<a href="<?php echo esc_url( Path::target_url( $target ) ); ?>" target="_blank" rel="noopener noreferrer"><?php echo esc_html( $target ); ?><span class="screen-reader-text"> <?php esc_html_e( '(öffnet in neuem Tab)', 'mediabees-all-in-one' ); ?></span></a>
									<?php endif; ?>
								</td>
								<td><span class="mbaio-badge mbaio-badge--<?php echo esc_attr( (string) $type ); ?>"><?php echo esc_html( (string) $type ); ?></span></td>
								<td class="mbaio-table__num"><?php echo esc_html( number_format_i18n( (int) $row['hits'] ) ); ?></td>
								<td class="mbaio-table__date"><?php echo esc_html( self::format_date( $row['last_hit'] ?? null ) ); ?></td>
								<td class="mbaio-table__actions">
									<a class="mbaio-row-action" href="<?php echo esc_url( self::url( array( 'edit' => $id ), 'mbaio-redirect-form' ) ); ?>">
										<?php esc_html_e( 'Bearbeiten', 'mediabees-all-in-one' ); ?><span class="screen-reader-text">: <?php echo esc_html( (string) $row['source'] ); ?></span>
									</a>
									<button type="submit" class="mbaio-row-action mbaio-row-action--danger" name="mbaio_delete_one" value="<?php echo esc_attr( (string) $id ); ?>">
										<?php esc_html_e( 'Löschen', 'mediabees-all-in-one' ); ?><span class="screen-reader-text">: <?php echo esc_html( (string) $row['source'] ); ?></span>
									</button>
								</td>
							</tr>
						<?php endforeach; ?>
					</tbody>
				</table>
			</div>
			<div class="mbaio-table-footer">
				<button type="submit" class="button mbaio-button-ghost mbaio-button-ghost--danger"><?php esc_html_e( 'Ausgewählte löschen', 'mediabees-all-in-one' ); ?></button>
				<?php self::pagination( $data['total'], $page, 'rpage', array( 'rs' => $search ), 'mbaio-redirects-list', __( 'Seiten der Weiterleitungen', 'mediabees-all-in-one' ) ); ?>
			</div>
		</form>
		<?php
		Admin_Ui::card_end();
	}

	/**
	 * 404-Protokoll.
	 *
	 * @param array{rows:array<int, array<string, mixed>>, total:int} $data     Daten.
	 * @param array<string, mixed>                                    $settings Einstellungen.
	 * @param string                                                  $order    Sortierung.
	 * @param int                                                     $page     Aktuelle Seite.
	 */
	private function render_log( array $data, array $settings, string $order, int $page ): void {
		Admin_Ui::card_start(
			'mbaio-404-log',
			__( '404-Protokoll', 'mediabees-all-in-one' ),
			sprintf(
				/* translators: %d: Tage */
				_n(
					'Adressen, die nicht gefunden wurden – mit Anzahl, letztem Aufruf und verweisender Seite. Ohne IP-Adressen, Einträge werden nach %d Tag ohne neuen Aufruf gelöscht.',
					'Adressen, die nicht gefunden wurden – mit Anzahl, letztem Aufruf und verweisender Seite. Ohne IP-Adressen, Einträge werden nach %d Tagen ohne neuen Aufruf gelöscht.',
					(int) $settings['retention_days'],
					'mediabees-all-in-one'
				),
				(int) $settings['retention_days']
			)
		);

		if ( empty( $settings['log_404'] ) ) {
			Admin_Ui::notice( 'info', __( 'Das Protokoll ist ausgeschaltet. Du kannst es unten in den Einstellungen einschalten.', 'mediabees-all-in-one' ) );
		}

		if ( 0 === $data['total'] ) {
			echo '<p class="mbaio-card__desc">' . esc_html__( 'Bisher keine Einträge – prima!', 'mediabees-all-in-one' ) . '</p>';
			Admin_Ui::card_end();
			return;
		}
		?>
		<p class="mbaio-sort" role="group" aria-labelledby="mbaio-sort-label">
			<span id="mbaio-sort-label"><?php esc_html_e( 'Sortieren nach:', 'mediabees-all-in-one' ); ?></span>
			<a href="<?php echo esc_url( self::url( array(), 'mbaio-404-log' ) ); ?>" <?php echo 'hits' === $order ? 'aria-current="true"' : ''; ?>><?php esc_html_e( 'Häufigkeit', 'mediabees-all-in-one' ); ?></a>
			<a href="<?php echo esc_url( self::url( array( 'lorder' => 'last_seen' ), 'mbaio-404-log' ) ); ?>" <?php echo 'last_seen' === $order ? 'aria-current="true"' : ''; ?>><?php esc_html_e( 'Letztem Aufruf', 'mediabees-all-in-one' ); ?></a>
		</p>

		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" data-mbaio-confirm="<?php esc_attr_e( 'Den/die Eintrag/Einträge wirklich löschen?', 'mediabees-all-in-one' ); ?>">
			<input type="hidden" name="action" value="<?php echo esc_attr( self::ACTION_LOG_DELETE ); ?>" />
			<?php self::nonce( self::ACTION_LOG_DELETE ); ?>
			<div class="mbaio-table-wrap">
				<table class="mbaio-table">
					<caption class="screen-reader-text"><?php esc_html_e( '404-Protokoll', 'mediabees-all-in-one' ); ?></caption>
					<thead>
						<tr>
							<td class="mbaio-table__check">
								<input type="checkbox" class="mbaio-select-all" id="mbaio-log-all" data-mbaio-select="mbaio-log-id" hidden />
								<label class="screen-reader-text" for="mbaio-log-all"><?php esc_html_e( 'Alle auswählen', 'mediabees-all-in-one' ); ?></label>
							</td>
							<th scope="col"><?php esc_html_e( 'Adresse', 'mediabees-all-in-one' ); ?></th>
							<th scope="col" class="mbaio-table__num"><?php esc_html_e( 'Aufrufe', 'mediabees-all-in-one' ); ?></th>
							<th scope="col"><?php esc_html_e( 'Zuletzt', 'mediabees-all-in-one' ); ?></th>
							<th scope="col"><?php esc_html_e( 'Verweisende Seite', 'mediabees-all-in-one' ); ?></th>
							<th scope="col"><span class="screen-reader-text"><?php esc_html_e( 'Aktionen', 'mediabees-all-in-one' ); ?></span></th>
						</tr>
					</thead>
					<tbody>
						<?php foreach ( $data['rows'] as $row ) : ?>
							<?php
							$id  = (int) $row['id'];
							$url = (string) $row['url'];
							$ref = (string) $row['referrer'];
							?>
							<tr>
								<td class="mbaio-table__check">
									<input type="checkbox" class="mbaio-log-id" id="mbaio-log-<?php echo esc_attr( (string) $id ); ?>" name="mbaio_ids[]" value="<?php echo esc_attr( (string) $id ); ?>" />
									<label class="screen-reader-text" for="mbaio-log-<?php echo esc_attr( (string) $id ); ?>">
										<?php
										/* translators: %s: Adresse */
										echo esc_html( sprintf( __( 'Auswählen: %s', 'mediabees-all-in-one' ), $url ) );
										?>
									</label>
								</td>
								<td class="mbaio-table__url"><code><?php echo esc_html( $url ); ?></code></td>
								<td class="mbaio-table__num"><?php echo esc_html( number_format_i18n( (int) $row['hits'] ) ); ?></td>
								<td class="mbaio-table__date"><?php echo esc_html( self::format_date( $row['last_seen'] ?? null ) ); ?></td>
								<td class="mbaio-table__url mbaio-muted">
									<?php
									if ( '' === $ref ) {
										esc_html_e( '– (direkt aufgerufen)', 'mediabees-all-in-one' );
									} else {
										echo esc_html( $ref );
										if ( Path::is_own_host( (string) wp_parse_url( $ref, PHP_URL_HOST ) ) ) {
											echo ' <span class="mbaio-badge mbaio-badge--internal">' . esc_html__( 'interner Link', 'mediabees-all-in-one' ) . '</span>';
										}
									}
									?>
								</td>
								<td class="mbaio-table__actions">
									<a class="mbaio-row-action" href="<?php echo esc_url( self::url( array( 'from_log' => $id ), 'mbaio-redirect-form' ) ); ?>">
										<?php esc_html_e( 'Weiterleiten', 'mediabees-all-in-one' ); ?><span class="screen-reader-text">: <?php echo esc_html( $url ); ?></span>
									</a>
									<button type="submit" class="mbaio-row-action mbaio-row-action--danger" name="mbaio_delete_one" value="<?php echo esc_attr( (string) $id ); ?>">
										<?php esc_html_e( 'Löschen', 'mediabees-all-in-one' ); ?><span class="screen-reader-text">: <?php echo esc_html( $url ); ?></span>
									</button>
								</td>
							</tr>
						<?php endforeach; ?>
					</tbody>
				</table>
			</div>
			<div class="mbaio-table-footer">
				<button type="submit" class="button mbaio-button-ghost mbaio-button-ghost--danger"><?php esc_html_e( 'Ausgewählte löschen', 'mediabees-all-in-one' ); ?></button>
				<?php self::pagination( $data['total'], $page, 'lpage', 'last_seen' === $order ? array( 'lorder' => 'last_seen' ) : array(), 'mbaio-404-log', __( 'Seiten des 404-Protokolls', 'mediabees-all-in-one' ) ); ?>
			</div>
		</form>

		<form class="mbaio-log-clear" method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" data-mbaio-confirm="<?php esc_attr_e( 'Das gesamte 404-Protokoll leeren?', 'mediabees-all-in-one' ); ?>">
			<input type="hidden" name="action" value="<?php echo esc_attr( self::ACTION_LOG_CLEAR ); ?>" />
			<?php self::nonce( self::ACTION_LOG_CLEAR ); ?>
			<button type="submit" class="button mbaio-button-ghost mbaio-button-ghost--danger"><?php esc_html_e( 'Protokoll leeren', 'mediabees-all-in-one' ); ?></button>
		</form>
		<?php
		Admin_Ui::card_end();
	}

	/**
	 * CSV-Import/-Export.
	 */
	private function render_csv(): void {
		Admin_Ui::card_start(
			'mbaio-redirects-csv',
			__( 'CSV-Import/-Export', 'mediabees-all-in-one' ),
			__( 'Ideal für einen Relaunch: Liste in Excel oder Numbers pflegen und hier einspielen. Pro Zeile: alte Adresse; neue Adresse; Art (301, 302 oder 410 – leer bedeutet 301). Eine Überschriftenzeile ist erlaubt. Vorhandene Weiterleitungen mit derselben alten Adresse werden aktualisiert.', 'mediabees-all-in-one' )
		);
		?>
		<figure class="mbaio-example">
			<figcaption class="mbaio-setting__desc"><?php esc_html_e( 'Beispiel:', 'mediabees-all-in-one' ); ?></figcaption>
			<pre class="mbaio-code"><?php echo esc_html( "Alte Adresse;Neue Adresse;Art\n/alte-seite/;/neue-seite/;301\n/produkte/alt.html;https://shop.example.de/neu/;301\n/aktion-2019/;;410" ); ?></pre>
		</figure>
		<div class="mbaio-transfer">
			<form class="mbaio-transfer__part" method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="<?php echo esc_attr( self::ACTION_EXPORT ); ?>" />
				<?php self::nonce( self::ACTION_EXPORT ); ?>
				<h3 class="mbaio-setting__label"><?php esc_html_e( 'Exportieren', 'mediabees-all-in-one' ); ?></h3>
				<p class="mbaio-setting__desc"><?php esc_html_e( 'Lädt alle Weiterleitungen als .csv-Datei herunter (öffnet sich direkt in Excel).', 'mediabees-all-in-one' ); ?></p>
				<p>
					<button type="submit" class="button mbaio-button-ghost" <?php disabled( 0 === Store::count() ); ?>>
						<span class="dashicons dashicons-download" aria-hidden="true"></span>
						<?php esc_html_e( 'CSV exportieren', 'mediabees-all-in-one' ); ?>
					</button>
				</p>
			</form>

			<form class="mbaio-transfer__part" method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" enctype="multipart/form-data">
				<input type="hidden" name="action" value="<?php echo esc_attr( self::ACTION_IMPORT ); ?>" />
				<?php self::nonce( self::ACTION_IMPORT ); ?>
				<h3 class="mbaio-setting__label"><?php esc_html_e( 'Importieren', 'mediabees-all-in-one' ); ?></h3>
				<p class="mbaio-setting__desc" id="mbaio-csv-desc"><?php esc_html_e( 'CSV-Datei bis 2 MB und 5.000 Zeilen. Fehlerhafte Zeilen werden übersprungen und gemeldet.', 'mediabees-all-in-one' ); ?></p>
				<p>
					<label class="screen-reader-text" for="mbaio-csv-file"><?php esc_html_e( 'CSV-Datei auswählen', 'mediabees-all-in-one' ); ?></label>
					<input type="file" id="mbaio-csv-file" class="mbaio-file" name="mbaio_csv_file" accept=".csv,.txt,text/csv" required aria-describedby="mbaio-csv-desc" />
				</p>
				<p>
					<button type="submit" class="button mbaio-button-ghost">
						<span class="dashicons dashicons-upload" aria-hidden="true"></span>
						<?php esc_html_e( 'CSV importieren', 'mediabees-all-in-one' ); ?>
					</button>
				</p>
			</form>
		</div>
		<?php
		Admin_Ui::card_end();
	}

	/**
	 * Einstellungen (Settings API).
	 *
	 * @param array<string, mixed> $settings Einstellungen.
	 */
	private function render_settings( array $settings ): void {
		$option = Redirects_Module::SETTINGS_OPTION;
		?>
		<?php Admin_Ui::form_open(); ?>
			<?php settings_fields( self::GROUP ); ?>

			<?php Admin_Ui::card_start( 'mbaio-redirects-settings', __( 'Einstellungen', 'mediabees-all-in-one' ) ); ?>
				<?php
				Admin_Ui::toggle(
					array(
						'id'          => 'mbaio-red-log',
						'name'        => $option . '[log_404]',
						'label'       => __( '404-Protokoll führen', 'mediabees-all-in-one' ),
						'description' => __( 'Merkt sich, welche Adressen nicht gefunden wurden. Typische Angriffs-Scans (z. B. /.env oder Sicherungsdateien) werden nicht protokolliert.', 'mediabees-all-in-one' ),
						'checked'     => $settings['log_404'],
					)
				);
				?>
				<div class="mbaio-setting">
					<div class="mbaio-setting__text">
						<label class="mbaio-setting__label" for="mbaio-red-retention"><?php esc_html_e( 'Protokoll-Einträge aufbewahren', 'mediabees-all-in-one' ); ?></label>
						<p class="mbaio-setting__desc" id="mbaio-red-retention-desc">
							<?php
							/* translators: 1: Minimum, 2: Maximum */
							echo esc_html( sprintf( __( 'Anzahl der Tage ohne neuen Aufruf, bis ein Eintrag automatisch gelöscht wird (%1$d bis %2$d).', 'mediabees-all-in-one' ), Redirects_Module::RETENTION_MIN, Redirects_Module::RETENTION_MAX ) );
							?>
						</p>
					</div>
					<span class="mbaio-number">
						<input type="number" id="mbaio-red-retention" name="<?php echo esc_attr( $option ); ?>[retention_days]" value="<?php echo esc_attr( (string) $settings['retention_days'] ); ?>" min="<?php echo esc_attr( (string) Redirects_Module::RETENTION_MIN ); ?>" max="<?php echo esc_attr( (string) Redirects_Module::RETENTION_MAX ); ?>" step="1" required inputmode="numeric" aria-describedby="mbaio-red-retention-desc" />
						<span aria-hidden="true"><?php esc_html_e( 'Tage', 'mediabees-all-in-one' ); ?></span>
					</span>
				</div>
			<?php Admin_Ui::card_end(); ?>

		</form>
		<?php
	}

	/**
	 * Seitennavigation unter einer Tabelle.
	 *
	 * @param int                   $total  Gesamtzahl.
	 * @param int                   $page   Aktuelle Seite.
	 * @param string                $param  Name des Parameters.
	 * @param array<string, string> $keep   Weitere Parameter.
	 * @param string                $anchor Sprungmarke.
	 * @param string                $label  Name der Navigation (für Screenreader).
	 */
	private static function pagination( int $total, int $page, string $param, array $keep, string $anchor, string $label ): void {
		$pages = (int) ceil( $total / self::PER_PAGE );
		if ( $pages <= 1 ) {
			return;
		}
		$keep = array_filter( $keep, 'strlen' );
		?>
		<nav class="mbaio-pagination" aria-label="<?php echo esc_attr( $label ); ?>">
			<?php if ( $page > 1 ) : ?>
				<a class="mbaio-link" href="<?php echo esc_url( self::url( array_merge( $keep, array( $param => $page - 1 ) ), $anchor ) ); ?>"><?php esc_html_e( '← Zurück', 'mediabees-all-in-one' ); ?></a>
			<?php endif; ?>
			<span>
				<?php
				/* translators: 1: Seite, 2: Seiten */
				echo esc_html( sprintf( __( 'Seite %1$d von %2$d', 'mediabees-all-in-one' ), $page, $pages ) );
				?>
			</span>
			<?php if ( $page < $pages ) : ?>
				<a class="mbaio-link" href="<?php echo esc_url( self::url( array_merge( $keep, array( $param => $page + 1 ) ), $anchor ) ); ?>"><?php esc_html_e( 'Weiter →', 'mediabees-all-in-one' ); ?></a>
			<?php endif; ?>
		</nav>
		<?php
	}

	/**
	 * Datum (gespeichert in UTC) in Ortszeit.
	 *
	 * @param mixed $gmt Datum oder null.
	 */
	private static function format_date( $gmt ): string {
		if ( ! is_string( $gmt ) || '' === $gmt || 0 === strpos( $gmt, '0000' ) ) {
			return '–';
		}
		$time = strtotime( $gmt . ' UTC' );
		return false === $time ? '–' : (string) wp_date( 'd.m.Y, H:i', $time );
	}
}
