<?php
/**
 * Einstellungen exportieren und importieren (JSON-Datei).
 *
 * Übertragen werden nur die Plugin-Einstellungen (Modul-Schalter, Moduloptionen,
 * Admin-Menü, Admin-Bar …), keine Inhalte einzelner Seiten. Beim Import wird jeder
 * Wert mit derselben Bereinigung geprüft wie beim Speichern im Formular.
 *
 * @package MediaBees\AIO
 */

namespace MediaBees\AIO;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Export/Import.
 */
final class Settings_Transfer {

	/**
	 * Kennung in der Datei.
	 */
	private const FILE_ID = 'mediabees-all-in-one';

	/**
	 * Version des Dateiformats.
	 */
	private const FORMAT = 1;

	/**
	 * Maximale Dateigröße (Bytes).
	 */
	private const MAX_BYTES = 524288;

	/**
	 * Aktionen für admin-post.php.
	 */
	public const ACTION_EXPORT = 'mbaio_export';
	public const ACTION_IMPORT = 'mbaio_import';

	/**
	 * Hooks registrieren.
	 */
	public function register(): void {
		add_action( 'admin_post_' . self::ACTION_EXPORT, array( $this, 'export' ) );
		add_action( 'admin_post_' . self::ACTION_IMPORT, array( $this, 'import' ) );
	}

	/**
	 * Alle übertragbaren Optionen (Option => Bereinigung) aus Kern und Modulen.
	 *
	 * @return array<string, callable>
	 */
	public static function options(): array {
		$options = array(
			Module_Registry::OPTION => array( Module_Registry::class, 'sanitize' ),
			Settings::OPTION        => array( Settings::class, 'sanitize' ),
		);
		foreach ( Module_Registry::module_classes() as $class ) {
			foreach ( $class::exportable_options() as $option => $sanitize ) {
				if ( is_string( $option ) && is_callable( $sanitize ) ) {
					$options[ $option ] = $sanitize;
				}
			}
		}
		return $options;
	}

	/**
	 * Inhalt der Exportdatei.
	 *
	 * @return array<string, mixed>
	 */
	public static function build_export(): array {
		$values = array();
		foreach ( array_keys( self::options() ) as $option ) {
			$value = get_option( $option, null );
			if ( null !== $value ) {
				$values[ $option ] = $value;
			}
		}
		return array(
			'plugin'   => self::FILE_ID,
			'format'   => self::FORMAT,
			'version'  => MBAIO_VERSION,
			'exported' => gmdate( 'c' ),
			'site'     => home_url( '/' ),
			'options'  => $values,
		);
	}

	/**
	 * Export als Download.
	 */
	public function export(): void {
		if ( ! current_user_can( Admin_Dashboard::CAPABILITY ) ) {
			wp_die( esc_html__( 'Du hast keine Berechtigung für diese Aktion.', 'mediabees-all-in-one' ), 403 );
		}
		check_admin_referer( self::ACTION_EXPORT );

		$host     = (string) wp_parse_url( home_url(), PHP_URL_HOST );
		$filename = 'mb-all-in-one-' . sanitize_file_name( $host ) . '-' . gmdate( 'Y-m-d' ) . '.json';

		nocache_headers();
		header( 'Content-Type: application/json; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="' . $filename . '"' );
		header( 'X-Content-Type-Options: nosniff' );

		echo wp_json_encode( self::build_export(), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- JSON-Download.
		exit;
	}

	/**
	 * Import aus hochgeladener Datei.
	 */
	public function import(): void {
		if ( ! current_user_can( Admin_Dashboard::CAPABILITY ) ) {
			wp_die( esc_html__( 'Du hast keine Berechtigung für diese Aktion.', 'mediabees-all-in-one' ), 403 );
		}
		check_admin_referer( self::ACTION_IMPORT );

		$file = isset( $_FILES['mbaio_import_file'] ) && is_array( $_FILES['mbaio_import_file'] ) ? $_FILES['mbaio_import_file'] : null; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Wird unten geprüft.
		$json = self::read_upload( $file );

		if ( is_wp_error( $json ) ) {
			self::finish( 'error', $json->get_error_message() );
		}

		$result = self::apply( $json );
		if ( is_wp_error( $result ) ) {
			self::finish( 'error', $result->get_error_message() );
		}

		self::finish( 'success', $result );
	}

	/**
	 * Liest und prüft die hochgeladene Datei.
	 *
	 * @param array<string, mixed>|null $file Eintrag aus $_FILES.
	 * @return string|\WP_Error Dateiinhalt.
	 */
	private static function read_upload( ?array $file ) {
		if ( null === $file || ! isset( $file['error'], $file['tmp_name'], $file['size'] ) || UPLOAD_ERR_OK !== (int) $file['error'] ) {
			return new \WP_Error( 'mbaio_upload', __( 'Bitte wähle eine Exportdatei (.json) aus.', 'mediabees-all-in-one' ) );
		}
		if ( (int) $file['size'] <= 0 || (int) $file['size'] > self::MAX_BYTES ) {
			return new \WP_Error( 'mbaio_size', __( 'Die Datei ist leer oder zu groß (maximal 512 KB).', 'mediabees-all-in-one' ) );
		}
		$name = isset( $file['name'] ) ? (string) $file['name'] : '';
		if ( '' !== $name && 'json' !== strtolower( pathinfo( $name, PATHINFO_EXTENSION ) ) ) {
			return new \WP_Error( 'mbaio_type', __( 'Es werden nur .json-Dateien aus dem Export dieses Plugins akzeptiert.', 'mediabees-all-in-one' ) );
		}
		$tmp = (string) $file['tmp_name'];
		if ( ! is_uploaded_file( $tmp ) ) {
			return new \WP_Error( 'mbaio_upload', __( 'Die Datei konnte nicht gelesen werden.', 'mediabees-all-in-one' ) );
		}
		$content = file_get_contents( $tmp ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Temporäre Upload-Datei, wird nicht gespeichert.
		if ( false === $content ) {
			return new \WP_Error( 'mbaio_upload', __( 'Die Datei konnte nicht gelesen werden.', 'mediabees-all-in-one' ) );
		}
		return $content;
	}

	/**
	 * Übernimmt die Einstellungen aus dem JSON-Text.
	 *
	 * @param string $json Dateiinhalt.
	 * @return string|\WP_Error Erfolgsmeldung oder Fehler.
	 */
	public static function apply( string $json ) {
		$data = json_decode( $json, true, 32 );

		if ( ! is_array( $data ) || ( $data['plugin'] ?? '' ) !== self::FILE_ID || ! isset( $data['options'] ) || ! is_array( $data['options'] ) ) {
			return new \WP_Error( 'mbaio_invalid', __( 'Die Datei ist keine gültige Exportdatei von MB All-In-One.', 'mediabees-all-in-one' ) );
		}
		if ( (int) ( $data['format'] ?? 0 ) > self::FORMAT ) {
			return new \WP_Error( 'mbaio_format', __( 'Die Datei stammt aus einer neueren Plugin-Version. Bitte aktualisiere zuerst das Plugin auf dieser Website.', 'mediabees-all-in-one' ) );
		}

		// Exportdateien älterer Versionen in den aktuellen Aufbau übertragen.
		$data['options'] = Upgrader::migrate_options( $data['options'] );

		$count = 0;
		foreach ( self::options() as $option => $sanitize ) {
			if ( ! array_key_exists( $option, $data['options'] ) ) {
				continue;
			}
			// Jeder Wert läuft durch dieselbe Bereinigung wie beim Speichern im Formular.
			$value = call_user_func( $sanitize, $data['options'][ $option ] );
			update_option( $option, $value );
			++$count;
		}

		if ( 0 === $count ) {
			return new \WP_Error( 'mbaio_empty', __( 'Die Datei enthält keine Einstellungen, die übernommen werden können.', 'mediabees-all-in-one' ) );
		}

		Plugin::schedule_rewrite_flush();

		/**
		 * Nach einem erfolgreichen Import.
		 *
		 * @param array<string, mixed> $data Inhalt der Datei.
		 */
		do_action( 'mbaio_settings_imported', $data );

		$site = isset( $data['site'] ) && is_string( $data['site'] ) ? (string) wp_parse_url( $data['site'], PHP_URL_HOST ) : '';
		$ver  = isset( $data['version'] ) && is_string( $data['version'] ) && preg_match( '/^[0-9][0-9A-Za-z.\-]{0,20}$/', $data['version'] ) ? $data['version'] : '';

		$message = sprintf(
			/* translators: %d: Anzahl */
			_n( '%d Einstellungsbereich wurde importiert.', '%d Einstellungsbereiche wurden importiert.', $count, 'mediabees-all-in-one' ),
			$count
		);
		if ( '' !== $site ) {
			/* translators: 1: Website, 2: Version */
			$message .= ' ' . sprintf( __( 'Quelle: %1$s (Version %2$s).', 'mediabees-all-in-one' ), $site, '' !== $ver ? $ver : '?' );
		}
		return $message;
	}

	/**
	 * Meldung merken und zurück zur Einstellungsseite.
	 *
	 * @param string $type    success oder error.
	 * @param string $message Text.
	 */
	private static function finish( string $type, string $message ): void {
		// WordPress gibt Meldungen als HTML aus – Inhalte aus der Datei daher escapen.
		add_settings_error( 'mbaio_transfer', 'mbaio_transfer', esc_html( $message ), $type );
		set_transient( 'settings_errors', get_settings_errors(), 30 );
		wp_safe_redirect( add_query_arg( 'settings-updated', 'true', Admin_Dashboard::page_url( Admin_Dashboard::SETTINGS_SLUG ) ) );
		exit;
	}

	/**
	 * Karte „Export / Import“ auf der Einstellungsseite.
	 */
	public static function render_card(): void {
		Admin_Ui::card_start(
			'mbaio-transfer',
			__( 'Export / Import', 'mediabees-all-in-one' ),
			__( 'Überträgt alle Einstellungen dieses Plugins (Module, Optionen, Admin-Menü, Admin-Bar) auf eine andere Website. SEO-Angaben einzelner Seiten und das SMTP-Passwort werden nicht übertragen, Weiterleitungen über den CSV-Export im Modul „Weiterleitungen“. Code Snippets werden mit übertragen, kommen aber ausgeschaltet und ohne Seitenauswahl an.', 'mediabees-all-in-one' )
		);
		?>
		<div class="mbaio-transfer">
			<form class="mbaio-transfer__part" method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="<?php echo esc_attr( self::ACTION_EXPORT ); ?>" />
				<?php wp_nonce_field( self::ACTION_EXPORT ); ?>
				<h3 class="mbaio-setting__label"><?php esc_html_e( 'Exportieren', 'mediabees-all-in-one' ); ?></h3>
				<p class="mbaio-setting__desc"><?php esc_html_e( 'Lädt eine .json-Datei mit den aktuellen Einstellungen herunter.', 'mediabees-all-in-one' ); ?></p>
				<p>
					<button type="submit" class="button mbaio-button-secondary">
						<span class="dashicons dashicons-download" aria-hidden="true"></span>
						<?php esc_html_e( 'Einstellungen exportieren', 'mediabees-all-in-one' ); ?>
					</button>
				</p>
			</form>

			<form class="mbaio-transfer__part" method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" enctype="multipart/form-data" data-mbaio-confirm="<?php esc_attr_e( 'Die aktuellen Einstellungen dieses Plugins werden durch die Werte aus der Datei ersetzt. Fortfahren?', 'mediabees-all-in-one' ); ?>">
				<input type="hidden" name="action" value="<?php echo esc_attr( self::ACTION_IMPORT ); ?>" />
				<?php wp_nonce_field( self::ACTION_IMPORT ); ?>
				<h3 class="mbaio-setting__label"><?php esc_html_e( 'Importieren', 'mediabees-all-in-one' ); ?></h3>
				<p class="mbaio-setting__desc" id="mbaio-import-desc"><?php esc_html_e( 'Ersetzt die Einstellungen durch die Werte aus einer Exportdatei. Alle Werte werden vor dem Speichern geprüft.', 'mediabees-all-in-one' ); ?></p>
				<p>
					<label class="screen-reader-text" for="mbaio-import-file"><?php esc_html_e( 'Exportdatei auswählen', 'mediabees-all-in-one' ); ?></label>
					<input type="file" id="mbaio-import-file" class="mbaio-file" name="mbaio_import_file" accept=".json,application/json" required aria-describedby="mbaio-import-desc" />
				</p>
				<p>
					<button type="submit" class="button mbaio-button-secondary">
						<span class="dashicons dashicons-upload" aria-hidden="true"></span>
						<?php esc_html_e( 'Einstellungen importieren', 'mediabees-all-in-one' ); ?>
					</button>
				</p>
			</form>
		</div>
		<?php
		Admin_Ui::card_end();
	}
}
