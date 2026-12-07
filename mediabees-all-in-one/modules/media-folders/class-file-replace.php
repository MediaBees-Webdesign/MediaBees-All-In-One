<?php
/**
 * Datei ersetzen: Eine Datei der Mediathek durch eine neue Fassung austauschen. ID und
 * Adresse bleiben gleich, deshalb zeigen alle Stellen (auch in Elementor) automatisch die
 * neue Datei. Erlaubt ist nur der gleiche Dateityp; die bisherige Datei und ihre
 * Vorschaubilder werden gelöscht.
 *
 * @package MediaBees\AIO
 */

namespace MediaBees\AIO\Modules\Media_Folders;

use WP_Error;
use WP_Post;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Datei ersetzen.
 */
final class File_Replace {

	/**
	 * Seiten-Slug (unter „Medien“, ohne eigenen Menüpunkt). Bewusst ohne „mbaio-“ am Anfang:
	 * Das ist den Einstellungsseiten des Plugins vorbehalten (Menü-Markierung, eigenes CSS).
	 */
	public const PAGE = 'mediabees-replace-file';

	/**
	 * admin-post-Aktion.
	 */
	public const ACTION = 'mbaio_media_replace';

	/**
	 * Metadaten am Anhang: wann und von wem zuletzt ersetzt.
	 */
	public const META = '_mbaio_replaced';

	/**
	 * Name des Dateifelds.
	 */
	private const FIELD = 'mbaio_file';

	/**
	 * Einstellungen.
	 *
	 * @var array<string, mixed>
	 */
	private array $settings;

	/**
	 * Konstruktor.
	 *
	 * @param array<string, mixed> $settings Einstellungen des Moduls.
	 */
	public function __construct( array $settings ) {
		$this->settings = $settings;
	}

	/**
	 * Hooks registrieren (nur im Backend).
	 */
	public function register(): void {
		add_action( 'admin_menu', array( $this, 'add_page' ) );
		add_filter( 'submenu_file', array( $this, 'hide_page' ) );
		add_action( 'admin_post_' . self::ACTION, array( $this, 'handle' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue' ) );
		add_filter( 'media_row_actions', array( $this, 'row_action' ), 20, 2 );
		add_filter( 'attachment_fields_to_edit', array( $this, 'field' ), 30, 2 );
	}

	/**
	 * Darf der aktuelle Benutzer diese Datei ersetzen?
	 *
	 * @param int $id Anhang.
	 */
	public static function can_replace( int $id ): bool {
		$post = $id > 0 ? get_post( $id ) : null;
		return $post instanceof WP_Post && 'attachment' === $post->post_type && current_user_can( 'upload_files' ) && current_user_can( 'edit_post', $id );
	}

	/**
	 * Adresse der Seite „Datei ersetzen“.
	 *
	 * @param int $id Anhang.
	 */
	public static function url( int $id ): string {
		return add_query_arg(
			array(
				'page'          => self::PAGE,
				'attachment_id' => $id,
			),
			admin_url( 'upload.php' )
		);
	}

	/**
	 * Seite unter „Medien“ registrieren.
	 */
	public function add_page(): void {
		add_submenu_page(
			'upload.php',
			__( 'Datei ersetzen', 'mediabees-all-in-one' ),
			__( 'Datei ersetzen', 'mediabees-all-in-one' ),
			'upload_files',
			self::PAGE,
			array( $this, 'render' )
		);
	}

	/**
	 * Menüpunkt kurz vor der Ausgabe des Menüs entfernen, „Mediathek“ bleibt markiert.
	 *
	 * @param mixed $submenu_file Aktiver Untermenüpunkt.
	 * @return mixed
	 */
	public function hide_page( $submenu_file ) {
		global $submenu, $plugin_page;
		if ( isset( $submenu['upload.php'] ) && is_array( $submenu['upload.php'] ) ) {
			foreach ( $submenu['upload.php'] as $index => $item ) {
				if ( isset( $item[2] ) && self::PAGE === $item[2] ) {
					unset( $submenu['upload.php'][ $index ] );
				}
			}
		}
		return self::PAGE === $plugin_page ? 'upload.php' : $submenu_file;
	}

	/**
	 * Link „Datei ersetzen“ in der Listenansicht der Mediathek.
	 *
	 * @param mixed $actions Aktionen.
	 * @param mixed $post    Anhang.
	 * @return mixed
	 */
	public function row_action( $actions, $post ) {
		if ( ! is_array( $actions ) || ! $post instanceof WP_Post || ! self::can_replace( $post->ID ) ) {
			return $actions;
		}
		$actions['mbaio_replace'] = sprintf(
			'<a href="%1$s" aria-label="%2$s">%3$s</a>',
			esc_url( self::url( $post->ID ) ),
			/* translators: %s: Dateititel */
			esc_attr( sprintf( __( '„%s“ ersetzen', 'mediabees-all-in-one' ), _draft_or_post_title( $post ) ) ),
			esc_html__( 'Datei ersetzen', 'mediabees-all-in-one' )
		);
		return $actions;
	}

	/**
	 * Knopf in den Datei-Details (Mediathek-Fenster, auch in Elementor, und Bearbeiten-Seite).
	 *
	 * @param mixed $fields Felder.
	 * @param mixed $post   Anhang.
	 * @return mixed
	 */
	public function field( $fields, $post ) {
		if ( ! is_array( $fields ) || ! $post instanceof WP_Post || ! self::can_replace( $post->ID ) ) {
			return $fields;
		}
		// Öffnet im gleichen Tab (im Elementor-Editor fragt der Browser bei ungespeicherten
		// Änderungen vorher nach).
		$html = sprintf(
			'<a class="button" href="%1$s">%2$s</a>',
			esc_url( self::url( $post->ID ) ),
			esc_html__( 'Neue Datei hochladen', 'mediabees-all-in-one' )
		);
		$html .= '<p class="description">' . esc_html__( 'Gleicher Dateityp, die Adresse bleibt gleich.', 'mediabees-all-in-one' );
		$last  = get_post_meta( $post->ID, self::META, true );
		if ( is_array( $last ) && ! empty( $last['time'] ) ) {
			/* translators: %s: Datum und Uhrzeit */
			$html .= ' ' . esc_html( sprintf( __( 'Zuletzt ersetzt: %s', 'mediabees-all-in-one' ), self::date( (int) $last['time'] ) ) );
		}
		$html .= '</p>';

		$fields['mbaio_replace'] = array(
			'label' => __( 'Datei ersetzen', 'mediabees-all-in-one' ),
			'input' => 'html',
			'html'  => $html,
		);
		return $fields;
	}

	/**
	 * Datum und Uhrzeit im Format der Website.
	 *
	 * @param int $time Zeitstempel.
	 */
	private static function date( int $time ): string {
		return (string) wp_date( get_option( 'date_format' ) . ', ' . get_option( 'time_format' ), $time );
	}

	/**
	 * Erlaubte Dateitypen für den Ersatz (Endungen => MIME-Typ). Nur der bisherige Typ –
	 * bei WebP-Dateien mit eingeschalteter Umwandlung auch JPG und PNG (werden zu WebP).
	 * Berücksichtigt, welche Typen der Benutzer überhaupt hochladen darf.
	 *
	 * @param string               $mime     Bisheriger MIME-Typ.
	 * @param array<string, mixed> $settings Einstellungen.
	 * @return array<string, string>
	 */
	public static function allowed_mimes( string $mime, array $settings ): array {
		$targets = array( $mime );
		if ( 'image/webp' === $mime && ! empty( $settings['webp'] ) && Image_Optimizer::webp_supported() ) {
			$targets[] = 'image/jpeg';
			$targets[] = 'image/png';
		}
		$allowed = array();
		foreach ( get_allowed_mime_types() as $exts => $type ) {
			if ( in_array( $type, $targets, true ) ) {
				$allowed[ (string) $exts ] = (string) $type;
			}
		}
		return $allowed;
	}

	/**
	 * Lesbare Bezeichnung der erlaubten Typen, z. B. „JPG“ oder „WebP, JPG oder PNG“.
	 *
	 * @param array<string, string> $mimes Erlaubte Typen.
	 */
	private static function type_label( array $mimes, string $first_type = '' ): string {
		$names = array();
		if ( '' !== $first_type ) {
			uasort(
				$mimes,
				static function ( $x, $y ) use ( $first_type ) {
					return (int) ( $y === $first_type ) - (int) ( $x === $first_type );
				}
			);
		}
		foreach ( $mimes as $exts => $type ) {
			$first   = strtok( $exts, '|' );
			$names[] = 'image/webp' === $type ? 'WebP' : strtoupper( (string) $first );
		}
		$names = array_values( array_unique( $names ) );
		if ( count( $names ) < 2 ) {
			return (string) ( $names[0] ?? '' );
		}
		$last = array_pop( $names );
		/* translators: 1: Liste von Dateitypen, 2: letzter Dateityp */
		return sprintf( __( '%1$s oder %2$s', 'mediabees-all-in-one' ), implode( ', ', $names ), $last );
	}

	/**
	 * Alle Endungen für das accept-Attribut.
	 *
	 * @param array<string, string> $mimes Erlaubte Typen.
	 */
	private static function accept( array $mimes ): string {
		$list = array();
		foreach ( array_keys( $mimes ) as $exts ) {
			foreach ( explode( '|', $exts ) as $ext ) {
				$list[] = '.' . $ext;
			}
		}
		return implode( ',', array_unique( $list ) );
	}

	/**
	 * Skript und Styles der Seite.
	 */
	public function enqueue(): void {
		global $plugin_page;
		if ( self::PAGE !== $plugin_page ) {
			return;
		}
		wp_register_style( 'mbaio-replace', false, array(), MBAIO_VERSION );
		wp_enqueue_style( 'mbaio-replace' );
		wp_add_inline_style(
			'mbaio-replace',
			'.mbaio-replace__grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(min(100%,340px),1fr));gap:20px;max-width:1100px;margin:16px 0 0}'
			. '.mbaio-replace__card{background:#fff;border:1px solid #c3c4c7;border-radius:4px;padding:20px 24px;box-sizing:border-box;min-width:0}'
			. '.mbaio-replace__card h2{margin:0 0 16px;font-size:16px}'
			. '.mbaio-replace__preview{display:flex;align-items:center;justify-content:center;min-height:160px;margin:0 0 16px;padding:12px;border:1px solid #dcdcde;border-radius:4px;background:repeating-conic-gradient(#f0f0f1 0 25%,#fff 0 50%) 0 0/16px 16px}'
			. '.mbaio-replace__preview img{display:block;width:auto;max-width:100%;height:auto;max-height:260px}'
			. '.mbaio-replace__facts{display:grid;grid-template-columns:max-content minmax(0,1fr);gap:6px 16px;margin:0}'
			. '.mbaio-replace__facts dt{font-weight:600;color:#1d2327}'
			. '.mbaio-replace__facts dd{margin:0;overflow-wrap:anywhere}'
			. '.mbaio-replace__label{display:block;margin:0 0 6px;font-weight:600}'
			. '.wrap.mbaio-replace input.mbaio-replace__file{display:block;width:100%;padding:18px 16px;border:2px dashed #8c8f94;border-radius:4px;background:#f6f7f7;box-sizing:border-box;cursor:pointer}'
			. '.wrap.mbaio-replace input.mbaio-replace__file:hover{border-color:#2271b1}'
			. '.mbaio-replace__file:focus-visible{outline:2px solid #2271b1;outline-offset:2px}'
			. '.mbaio-replace__hint{margin:8px 0 0;color:#50575e}'
			. '.mbaio-replace__warn{margin:16px 0 0;padding:10px 12px;border-left:4px solid #d63638;background:#fcf0f1}'
			. '.mbaio-replace__warn p{margin:0}'
			. '.mbaio-replace__info{margin:12px 0 0 1.2em;padding:0;list-style:disc;color:#50575e}'
			. '.mbaio-replace__info li{margin:4px 0}'
			. '.mbaio-replace__error{margin:10px 0 0;color:#b32d2e;font-weight:600}'
			. '.mbaio-replace__error:empty{display:none}'
			. '.mbaio-replace__actions{display:flex;flex-wrap:wrap;align-items:center;gap:8px 16px;margin:20px 0 0}'
		);
		wp_register_script( 'mbaio-replace', false, array(), MBAIO_VERSION, true );
		wp_enqueue_script( 'mbaio-replace' );
		wp_add_inline_script(
			'mbaio-replace',
			'(function(){var f=document.getElementById("mbaio-replace-form");if(!f){return;}'
			. 'var i=document.getElementById("mbaio-replace-file"),e=document.getElementById("mbaio-replace-error"),max=parseInt(f.getAttribute("data-max"),10)||0;'
			. 'i.addEventListener("change",function(){e.textContent="";i.removeAttribute("aria-invalid");});'
			. 'f.addEventListener("submit",function(ev){var file=i.files&&i.files[0];if(!file){return;}'
			. 'if(max&&file.size>max){ev.preventDefault();e.textContent=f.getAttribute("data-too-big");i.setAttribute("aria-invalid","true");i.focus();return;}'
			. 'if(!window.confirm(f.getAttribute("data-confirm"))){ev.preventDefault();return;}'
			. 'var b=f.querySelector("[type=submit]");if(b){b.disabled=true;b.textContent=f.getAttribute("data-busy");}});})();'
		);
	}

	/**
	 * Meldung für die nächste Anzeige merken.
	 *
	 * @param string $type success oder error.
	 * @param string $text Text.
	 */
	private static function remember_notice( string $type, string $text ): void {
		set_transient( 'mbaio_replace_notice_' . get_current_user_id(), array( 'type' => $type, 'text' => $text ), 120 );
	}

	/**
	 * Formular verarbeiten.
	 */
	public function handle(): void {
		$id = isset( $_REQUEST['attachment_id'] ) ? absint( wp_unslash( $_REQUEST['attachment_id'] ) ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Nonce wird unten geprüft.
		if ( ! self::can_replace( $id ) ) {
			wp_die( esc_html__( 'Du darfst diese Datei nicht ersetzen.', 'mediabees-all-in-one' ), 403 );
		}

		// Datei größer als post_max_size: PHP verwirft das ganze Formular (auch die Nonce).
		$length = isset( $_SERVER['CONTENT_LENGTH'] ) ? (int) $_SERVER['CONTENT_LENGTH'] : 0;
		if ( empty( $_POST ) && empty( $_FILES ) && $length > 0 ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Nur Prüfung auf leeres Formular, es wird nichts geändert.
			self::remember_notice( 'error', self::too_big_message() );
			wp_safe_redirect( self::url( $id ) );
			exit;
		}

		check_admin_referer( self::ACTION . '_' . $id );

		$file   = isset( $_FILES[ self::FIELD ] ) && is_array( $_FILES[ self::FIELD ] ) ? $_FILES[ self::FIELD ] : null; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Wird von wp_handle_upload geprüft.
		$result = $this->replace( $id, $file );
		if ( is_wp_error( $result ) ) {
			self::remember_notice( 'error', $result->get_error_message() );
		} else {
			self::remember_notice( 'success', __( 'Die Datei wurde ersetzt. Überall, wo sie verwendet wird, erscheint jetzt die neue Fassung.', 'mediabees-all-in-one' ) );
		}
		wp_safe_redirect( self::url( $id ) );
		exit;
	}

	/**
	 * Meldung „Datei zu groß“.
	 */
	private static function too_big_message(): string {
		/* translators: %s: maximale Dateigröße */
		return sprintf( __( 'Die Datei ist zu groß. Erlaubt sind höchstens %s.', 'mediabees-all-in-one' ), size_format( wp_max_upload_size() ) );
	}

	/**
	 * Datei ersetzen.
	 *
	 * @param int                       $id   Anhang.
	 * @param array<string, mixed>|null $file Eintrag aus $_FILES.
	 * @return true|WP_Error
	 */
	public function replace( int $id, ?array $file ) {
		require_once ABSPATH . 'wp-admin/includes/file.php';
		require_once ABSPATH . 'wp-admin/includes/image.php';
		require_once ABSPATH . 'wp-admin/includes/media.php';

		$mime   = (string) get_post_mime_type( $id );
		$target = (string) get_attached_file( $id, true );
		if ( '' === $mime || '' === $target ) {
			return new WP_Error( 'mbaio_replace', __( 'Zu diesem Eintrag ist keine Datei gespeichert.', 'mediabees-all-in-one' ) );
		}
		$target = wp_normalize_path( $target );
		$dir    = dirname( $target );

		// Die Datei muss im Upload-Ordner dieser Website liegen (nicht z. B. ausgelagert in die Cloud).
		$uploads  = wp_get_upload_dir();
		$base     = realpath( (string) $uploads['basedir'] );
		$real_dir = realpath( $dir );
		if ( false === $base || false === $real_dir ) {
			return new WP_Error( 'mbaio_replace', __( 'Die Datei liegt nicht im Upload-Ordner dieser Website und kann hier nicht ersetzt werden.', 'mediabees-all-in-one' ) );
		}
		$base     = trailingslashit( wp_normalize_path( $base ) );
		$real_dir = trailingslashit( wp_normalize_path( $real_dir ) );
		if ( 0 !== strpos( $real_dir, $base ) ) {
			return new WP_Error( 'mbaio_replace', __( 'Die Datei liegt nicht im Upload-Ordner dieser Website und kann hier nicht ersetzt werden.', 'mediabees-all-in-one' ) );
		}
		if ( ! wp_is_writable( $dir ) || ( file_exists( $target ) && ! wp_is_writable( $target ) ) ) {
			return new WP_Error( 'mbaio_replace', __( 'Der Server erlaubt nicht, diese Datei zu überschreiben (fehlende Schreibrechte).', 'mediabees-all-in-one' ) );
		}

		// Hochgeladene Datei prüfen.
		if ( null === $file || ! isset( $file['error'], $file['name'], $file['tmp_name'] ) || UPLOAD_ERR_NO_FILE === (int) $file['error'] ) {
			return new WP_Error( 'mbaio_replace', __( 'Bitte wähle eine Datei aus.', 'mediabees-all-in-one' ) );
		}
		$error = (int) $file['error'];
		if ( UPLOAD_ERR_INI_SIZE === $error || UPLOAD_ERR_FORM_SIZE === $error ) {
			return new WP_Error( 'mbaio_replace', self::too_big_message() );
		}
		if ( UPLOAD_ERR_OK !== $error ) {
			/* translators: %d: Fehlercode */
			return new WP_Error( 'mbaio_replace', sprintf( __( 'Die Datei konnte nicht hochgeladen werden (Fehler %d). Bitte versuche es noch einmal.', 'mediabees-all-in-one' ), $error ) );
		}

		$mimes = self::allowed_mimes( $mime, $this->settings );
		if ( ! $mimes ) {
			return new WP_Error( 'mbaio_replace', __( 'Dateien dieses Typs darfst du nicht hochladen.', 'mediabees-all-in-one' ) );
		}
		$ext = strtolower( pathinfo( (string) $file['name'], PATHINFO_EXTENSION ) );
		if ( '' === $ext || ! wp_check_filetype( 'datei.' . $ext, $mimes )['type'] ) {
			/* translators: %s: erlaubte Dateitypen, z. B. JPG */
			return new WP_Error( 'mbaio_replace', sprintf( __( 'Bitte lade eine Datei vom gleichen Typ hoch (%s).', 'mediabees-all-in-one' ), self::type_label( $mimes, $mime ) ) );
		}

		// Unter einem eindeutigen Namen im selben Ordner speichern – WordPress prüft dabei Typ
		// und Inhalt wie bei jedem Upload; Bildoptimierung und SVG-Bereinigung laufen mit.
		$file['name'] = 'mbaio-replace-' . strtolower( wp_generate_password( 12, false ) ) . '.' . $ext;
		$rel          = ltrim( substr( $real_dir, strlen( $base ) ), '/' );
		$rel          = untrailingslashit( $rel );
		$upload_dir   = static function ( $dirs ) use ( $real_dir, $rel, $uploads ) {
			if ( ! is_array( $dirs ) ) {
				return $dirs;
			}
			$dirs['path']   = untrailingslashit( $real_dir );
			$dirs['subdir'] = '' === $rel ? '' : '/' . $rel;
			$dirs['url']    = untrailingslashit( (string) $uploads['baseurl'] ) . $dirs['subdir'];
			$dirs['error']  = false;
			return $dirs;
		};
		add_filter( 'upload_dir', $upload_dir, 999 );
		Image_Optimizer::target_type( $mime );
		$upload = wp_handle_upload(
			$file,
			array(
				'test_form' => false,
				'mimes'     => $mimes,
			)
		);
		Image_Optimizer::target_type( null );
		remove_filter( 'upload_dir', $upload_dir, 999 );

		if ( ! is_array( $upload ) || isset( $upload['error'] ) || empty( $upload['file'] ) ) {
			$message = is_array( $upload ) && isset( $upload['error'] ) ? (string) $upload['error'] : __( 'Die Datei konnte nicht hochgeladen werden.', 'mediabees-all-in-one' );
			return new WP_Error( 'mbaio_replace', $message );
		}
		$new       = wp_normalize_path( (string) $upload['file'] );
		$optimized = Image_Optimizer::take_result( $new );
		if ( (string) ( $upload['type'] ?? '' ) !== $mime ) {
			wp_delete_file( $new );
			/* translators: %s: erlaubte Dateitypen */
			return new WP_Error( 'mbaio_replace', sprintf( __( 'Die neue Datei hat einen anderen Dateityp. Bitte lade eine Datei vom gleichen Typ hoch (%s).', 'mediabees-all-in-one' ), self::type_label( $mimes, $mime ) ) );
		}

		// Ausrichtung aus den Kameradaten ins Bild übernehmen – sonst legt WordPress eine
		// gedrehte Kopie mit neuem Namen („-rotated“) an und die Adresse würde sich ändern.
		self::apply_orientation( $new, $mime );

		$old_meta   = wp_get_attachment_metadata( $id );
		$old_backup = get_post_meta( $id, '_wp_attachment_backup_sizes', true );

		// Bisherige Datei in einem Schritt überschreiben.
		if ( ! @rename( $new, $target ) ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions.rename_rename -- Fehler wird behandelt.
			wp_delete_file( $new );
			return new WP_Error( 'mbaio_replace', __( 'Die Datei konnte nicht ersetzt werden (fehlende Schreibrechte). Die bisherige Datei ist unverändert.', 'mediabees-all-in-one' ) );
		}
		$stat  = @stat( dirname( $target ) ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- Rechte wie WordPress beim Upload.
		$perms = $stat ? ( $stat['mode'] & 0000666 ) : 0644;
		chmod( $target, $perms ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_chmod -- Rechte wie WordPress beim Upload.

		// Alte Vorschaubilder, Original vor dem Verkleinern und Bearbeitungs-Sicherungen löschen.
		self::delete_old_files( $old_meta, $old_backup, $target );
		delete_post_meta( $id, '_wp_attachment_backup_sizes' );

		// Vorschaubilder neu erzeugen. Kein automatisches Verkleinern mit „-scaled“, sonst
		// würde sich die Adresse ändern.
		add_filter( 'big_image_size_threshold', '__return_false', 999 );
		$meta = wp_generate_attachment_metadata( $id, $target );
		remove_filter( 'big_image_size_threshold', '__return_false', 999 );
		wp_update_attachment_metadata( $id, is_array( $meta ) ? $meta : array() );

		if ( is_array( $optimized ) ) {
			update_post_meta( $id, Image_Optimizer::META, $optimized );
		} else {
			delete_post_meta( $id, Image_Optimizer::META );
		}
		update_post_meta(
			$id,
			self::META,
			array(
				'time' => time(),
				'user' => get_current_user_id(),
			)
		);

		// Änderungsdatum setzen, ohne den Beitrag neu zu speichern.
		global $wpdb;
		$wpdb->update( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$wpdb->posts,
			array(
				'post_modified'     => current_time( 'mysql' ),
				'post_modified_gmt' => current_time( 'mysql', true ),
			),
			array( 'ID' => $id )
		);
		clean_post_cache( $id );

		self::clear_elementor_cache();

		/**
		 * Eine Datei der Mediathek wurde ersetzt (z. B. um einen Cache zu leeren).
		 *
		 * @param int    $id     Anhang.
		 * @param string $target Pfad der Datei.
		 */
		do_action( 'mbaio_media_replaced', $id, $target );
		return true;
	}

	/**
	 * Ausrichtung aus den EXIF-Daten ins Bild übernehmen.
	 *
	 * @param string $file Datei.
	 * @param string $mime MIME-Typ.
	 */
	private static function apply_orientation( string $file, string $mime ): void {
		if ( ! in_array( $mime, array( 'image/jpeg', 'image/webp' ), true ) || ! function_exists( 'wp_read_image_metadata' ) ) {
			return;
		}
		$exif = wp_read_image_metadata( $file );
		if ( ! is_array( $exif ) || empty( $exif['orientation'] ) || 1 === (int) $exif['orientation'] ) {
			return;
		}
		$editor = wp_get_image_editor( $file );
		if ( is_wp_error( $editor ) || ! method_exists( $editor, 'maybe_exif_rotate' ) ) {
			return;
		}
		if ( true === $editor->maybe_exif_rotate() ) {
			$editor->save( $file, $mime );
		}
	}

	/**
	 * Abgeleitete Dateien des alten Stands löschen (nur im Ordner der Datei).
	 *
	 * @param mixed  $meta   Alte Metadaten.
	 * @param mixed  $backup Alte Bearbeitungs-Sicherungen.
	 * @param string $target Pfad der (neuen) Hauptdatei – bleibt erhalten.
	 */
	private static function delete_old_files( $meta, $backup, string $target ): void {
		$dir   = dirname( $target );
		$keep  = wp_basename( $target );
		$names = array();
		if ( is_array( $meta ) ) {
			if ( ! empty( $meta['sizes'] ) && is_array( $meta['sizes'] ) ) {
				foreach ( $meta['sizes'] as $size ) {
					if ( is_array( $size ) && ! empty( $size['file'] ) ) {
						$names[] = (string) $size['file'];
					}
				}
			}
			if ( ! empty( $meta['original_image'] ) ) {
				$names[] = (string) $meta['original_image'];
			}
		}
		if ( is_array( $backup ) ) {
			foreach ( $backup as $size ) {
				if ( is_array( $size ) && ! empty( $size['file'] ) ) {
					$names[] = (string) $size['file'];
				}
			}
		}
		foreach ( array_unique( $names ) as $name ) {
			$name = wp_basename( $name );
			if ( '' === $name || $keep === $name ) {
				continue;
			}
			wp_delete_file_from_directory( $dir . '/' . $name, $dir );
		}
	}

	/**
	 * Elementor-Cache (CSS und zwischengespeicherte Widgets) leeren, damit Vorschaubilder
	 * mit neuen Maßen überall richtig verlinkt sind.
	 */
	private static function clear_elementor_cache(): void {
		if ( ! did_action( 'elementor/loaded' ) || ! class_exists( '\Elementor\Plugin' ) ) {
			return;
		}
		try {
			$elementor = \Elementor\Plugin::$instance;
			if ( isset( $elementor->files_manager ) && is_object( $elementor->files_manager ) && method_exists( $elementor->files_manager, 'clear_cache' ) ) {
				$elementor->files_manager->clear_cache();
			}
		} catch ( \Throwable $e ) { // phpcs:ignore Generic.CodeAnalysis.EmptyStatement.DetectedCatch -- Cache leeren ist nur ein Zusatz.
		}
	}

	/**
	 * Seite ausgeben.
	 */
	public function render(): void {
		$id = isset( $_GET['attachment_id'] ) ? absint( wp_unslash( $_GET['attachment_id'] ) ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Nur Anzeige.
		if ( ! self::can_replace( $id ) ) {
			wp_die( esc_html__( 'Diese Datei wurde nicht gefunden oder du darfst sie nicht ersetzen.', 'mediabees-all-in-one' ), 403 );
		}
		$post    = get_post( $id );
		$mime    = (string) get_post_mime_type( $id );
		$path    = (string) get_attached_file( $id );
		$exists  = '' !== $path && is_file( $path );
		$meta    = wp_get_attachment_metadata( $id );
		$mimes   = self::allowed_mimes( $mime, $this->settings );
		$label   = self::type_label( $mimes, $mime );
		$url     = (string) wp_get_attachment_url( $id );
		$version = $exists ? (string) filemtime( $path ) : '';
		$notice  = get_transient( 'mbaio_replace_notice_' . get_current_user_id() );
		if ( false !== $notice ) {
			delete_transient( 'mbaio_replace_notice_' . get_current_user_id() );
		}

		$preview = wp_get_attachment_image_src( $id, 'medium', false );
		$src     = is_array( $preview ) ? (string) $preview[0] : '';
		if ( '' !== $src && '' !== $version ) {
			$src = add_query_arg( 'v', $version, $src );
		}
		$size = $exists ? (int) filesize( $path ) : ( is_array( $meta ) && ! empty( $meta['filesize'] ) ? (int) $meta['filesize'] : 0 );
		?>
		<div class="wrap mbaio-replace">
			<h1><?php esc_html_e( 'Datei ersetzen', 'mediabees-all-in-one' ); ?></h1>
			<hr class="wp-header-end" />

			<?php if ( is_array( $notice ) && ! empty( $notice['text'] ) ) : ?>
				<?php $ok = 'success' === ( $notice['type'] ?? '' ); ?>
				<div class="notice <?php echo $ok ? 'notice-success' : 'notice-error'; ?>" role="<?php echo $ok ? 'status' : 'alert'; ?>">
					<p><?php echo esc_html( (string) $notice['text'] ); ?></p>
					<?php if ( $ok ) : ?>
						<p><?php esc_html_e( 'Wird noch die alte Fassung angezeigt, liegt das am Zwischenspeicher: Seite im Browser neu laden (Strg + F5 bzw. Cmd + Shift + R) und ggf. den Cache des Cache-Plugins leeren.', 'mediabees-all-in-one' ); ?></p>
					<?php endif; ?>
				</div>
			<?php endif; ?>

			<div class="mbaio-replace__grid">
				<section class="mbaio-replace__card" aria-labelledby="mbaio-replace-current">
					<h2 id="mbaio-replace-current"><?php esc_html_e( 'Aktuelle Datei', 'mediabees-all-in-one' ); ?></h2>
					<?php if ( '' !== $src ) : ?>
						<div class="mbaio-replace__preview">
							<img src="<?php echo esc_url( $src ); ?>" alt="<?php esc_attr_e( 'Vorschau der aktuellen Datei', 'mediabees-all-in-one' ); ?>" />
						</div>
					<?php endif; ?>
					<dl class="mbaio-replace__facts">
						<dt><?php esc_html_e( 'Titel', 'mediabees-all-in-one' ); ?></dt>
						<dd><?php echo esc_html( _draft_or_post_title( $post ) ); ?></dd>
						<dt><?php esc_html_e( 'Dateiname', 'mediabees-all-in-one' ); ?></dt>
						<dd><?php echo esc_html( wp_basename( $path ) ); ?></dd>
						<dt><?php esc_html_e( 'Dateityp', 'mediabees-all-in-one' ); ?></dt>
						<dd><?php echo esc_html( $mime ); ?></dd>
						<?php if ( $size ) : ?>
							<dt><?php esc_html_e( 'Dateigröße', 'mediabees-all-in-one' ); ?></dt>
							<dd><?php echo esc_html( size_format( $size, 1 ) ); ?></dd>
						<?php endif; ?>
						<?php if ( is_array( $meta ) && ! empty( $meta['width'] ) && ! empty( $meta['height'] ) ) : ?>
							<dt><?php esc_html_e( 'Maße', 'mediabees-all-in-one' ); ?></dt>
							<dd><?php echo esc_html( sprintf( '%d × %d px', (int) $meta['width'], (int) $meta['height'] ) ); ?></dd>
						<?php endif; ?>
						<dt><?php esc_html_e( 'Adresse', 'mediabees-all-in-one' ); ?></dt>
						<dd><a href="<?php echo esc_url( $url ); ?>" target="_blank" rel="noopener"><?php echo esc_html( $url ); ?><span class="screen-reader-text"> <?php esc_html_e( '(öffnet in neuem Tab)', 'mediabees-all-in-one' ); ?></span></a></dd>
						<dt><?php esc_html_e( 'Hochgeladen', 'mediabees-all-in-one' ); ?></dt>
						<dd><?php echo esc_html( self::date( (int) get_post_timestamp( $post ) ) ); ?></dd>
						<?php $last = get_post_meta( $id, self::META, true ); ?>
						<?php if ( is_array( $last ) && ! empty( $last['time'] ) ) : ?>
							<?php $user = ! empty( $last['user'] ) ? get_userdata( (int) $last['user'] ) : false; ?>
							<dt><?php esc_html_e( 'Zuletzt ersetzt', 'mediabees-all-in-one' ); ?></dt>
							<dd>
								<?php
								echo esc_html( self::date( (int) $last['time'] ) );
								if ( $user ) {
									/* translators: %s: Benutzername */
									echo esc_html( ' ' . sprintf( __( 'von %s', 'mediabees-all-in-one' ), $user->display_name ) );
								}
								?>
							</dd>
						<?php endif; ?>
					</dl>
					<?php if ( ! $exists ) : ?>
						<p class="mbaio-replace__error"><?php esc_html_e( 'Die Datei fehlt auf dem Server. Mit einer neuen Datei lässt sie sich wiederherstellen.', 'mediabees-all-in-one' ); ?></p>
					<?php endif; ?>
				</section>

				<section class="mbaio-replace__card" aria-labelledby="mbaio-replace-new">
					<h2 id="mbaio-replace-new"><?php esc_html_e( 'Neue Datei hochladen', 'mediabees-all-in-one' ); ?></h2>
					<?php if ( ! $mimes ) : ?>
						<p><?php esc_html_e( 'Dateien dieses Typs darfst du nicht hochladen.', 'mediabees-all-in-one' ); ?></p>
					<?php else : ?>
						<?php $max = wp_max_upload_size(); ?>
						<form id="mbaio-replace-form" method="post" enctype="multipart/form-data"
							action="<?php echo esc_url( add_query_arg( array( 'action' => self::ACTION, 'attachment_id' => $id ), admin_url( 'admin-post.php' ) ) ); ?>"
							data-max="<?php echo esc_attr( (string) $max ); ?>"
							data-too-big="<?php echo esc_attr( self::too_big_message() ); ?>"
							data-confirm="<?php esc_attr_e( 'Die bisherige Datei wird endgültig gelöscht und durch die neue ersetzt. Fortfahren?', 'mediabees-all-in-one' ); ?>"
							data-busy="<?php esc_attr_e( 'Wird ersetzt …', 'mediabees-all-in-one' ); ?>">
							<?php wp_nonce_field( self::ACTION . '_' . $id ); ?>
							<input type="hidden" name="attachment_id" value="<?php echo esc_attr( (string) $id ); ?>" />

							<label class="mbaio-replace__label" for="mbaio-replace-file"><?php esc_html_e( 'Neue Datei', 'mediabees-all-in-one' ); ?></label>
							<input class="mbaio-replace__file" type="file" id="mbaio-replace-file" name="<?php echo esc_attr( self::FIELD ); ?>" accept="<?php echo esc_attr( self::accept( $mimes ) ); ?>" required aria-describedby="mbaio-replace-hint mbaio-replace-error" />
							<p class="mbaio-replace__hint" id="mbaio-replace-hint">
								<?php
								/* translators: 1: erlaubte Dateitypen, 2: maximale Dateigröße */
								echo esc_html( sprintf( __( 'Erlaubt: %1$s · höchstens %2$s', 'mediabees-all-in-one' ), $label, size_format( $max ) ) );
								if ( count( $mimes ) > 1 ) {
									echo ' – ' . esc_html__( 'JPG und PNG werden automatisch in WebP umgewandelt.', 'mediabees-all-in-one' );
								}
								?>
							</p>
							<p class="mbaio-replace__error" id="mbaio-replace-error" aria-live="assertive"></p>

							<div class="mbaio-replace__warn">
								<p><strong><?php esc_html_e( 'Die bisherige Datei wird gelöscht.', 'mediabees-all-in-one' ); ?></strong> <?php esc_html_e( 'Das lässt sich nicht rückgängig machen.', 'mediabees-all-in-one' ); ?></p>
							</div>
							<ul class="mbaio-replace__info">
								<li><?php esc_html_e( 'Adresse, Titel, Alternativtext, Beschreibung und Ordner bleiben erhalten.', 'mediabees-all-in-one' ); ?></li>
								<li><?php esc_html_e( 'Überall, wo die Datei verwendet wird – auch in Elementor –, erscheint automatisch die neue Fassung.', 'mediabees-all-in-one' ); ?></li>
								<?php if ( 0 === strpos( $mime, 'image/' ) && ( ! empty( $this->settings['webp'] ) || ! empty( $this->settings['resize'] ) || ! empty( $this->settings['strip_exif'] ) ) ) : ?>
									<li><?php esc_html_e( 'Die Bildoptimierung läuft wie bei einem normalen Upload.', 'mediabees-all-in-one' ); ?></li>
								<?php endif; ?>
							</ul>

							<div class="mbaio-replace__actions">
								<button type="submit" class="button button-primary"><?php esc_html_e( 'Datei ersetzen', 'mediabees-all-in-one' ); ?></button>
								<a href="<?php echo esc_url( admin_url( 'upload.php' ) ); ?>"><?php esc_html_e( 'Zurück zur Mediathek', 'mediabees-all-in-one' ); ?></a>
								<?php $edit = get_edit_post_link( $id ); ?>
								<?php if ( $edit ) : ?>
									<a href="<?php echo esc_url( $edit ); ?>"><?php esc_html_e( 'Datei-Details bearbeiten', 'mediabees-all-in-one' ); ?></a>
								<?php endif; ?>
							</div>
						</form>
					<?php endif; ?>
				</section>
			</div>
		</div>
		<?php
	}
}
