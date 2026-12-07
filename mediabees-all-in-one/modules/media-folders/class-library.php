<?php
/**
 * Medienordner in der Mediathek: Filter der Abfragen, Hochladen in den offenen Ordner,
 * Ordner-Feld in den Datei-Details, Listenansicht und Skripte (auch im Mediathek-Fenster
 * von Elementor, Gutenberg & Co.).
 *
 * @package MediaBees\AIO
 */

namespace MediaBees\AIO\Modules\Media_Folders;

use WP_Post;
use WP_Query;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Mediathek-Integration.
 */
final class Library {

	/**
	 * Script-/Style-Handle.
	 */
	public const HANDLE = 'mbaio-media-folders';

	/**
	 * Parametername (Abfragen, Uploads, Listenansicht).
	 */
	public const PARAM = 'mbaio_folder';

	/**
	 * Wurden die Skripte schon eingereiht?
	 *
	 * @var bool
	 */
	private static bool $enqueued = false;

	/**
	 * Hooks registrieren.
	 */
	public function register(): void {
		add_filter( 'ajax_query_attachments_args', array( $this, 'filter_ajax_query' ) );
		add_action( 'add_attachment', array( $this, 'assign_uploaded' ) );
		add_filter( 'attachment_fields_to_edit', array( $this, 'field_to_edit' ), 20, 2 );
		add_filter( 'attachment_fields_to_save', array( $this, 'field_to_save' ), 20, 2 );

		// Skripte überall dort, wo das Mediathek-Fenster geladen wird (auch Elementor-Editor).
		add_action( 'wp_enqueue_media', array( $this, 'enqueue' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_upload_screen' ) );

		// Listenansicht der Mediathek.
		add_action( 'pre_get_posts', array( $this, 'filter_list_query' ) );
		add_action( 'restrict_manage_posts', array( $this, 'list_filter_dropdown' ), 10, 2 );
		add_filter( 'manage_media_columns', array( $this, 'list_column' ) );
		add_action( 'manage_media_custom_column', array( $this, 'list_column_value' ), 10, 2 );
		add_filter( 'bulk_actions-upload', array( $this, 'list_bulk_action' ) );
	}

	/**
	 * Ordner-Wert aus einer Anfrage lesen: „none“ für „Ohne Ordner“, sonst Ordner-ID.
	 *
	 * @param mixed $raw Rohwert.
	 * @return int|string|null Ordner-ID, 'none' oder null (= alle Dateien).
	 */
	private static function parse_folder( $raw ) {
		if ( ! is_scalar( $raw ) ) {
			return null;
		}
		$raw = (string) $raw;
		if ( 'none' === $raw ) {
			return 'none';
		}
		$id = (int) $raw;
		return $id > 0 ? $id : null;
	}

	/**
	 * Steuerung der Abfrage für einen Ordner.
	 *
	 * @param int|string $folder Ordner-ID oder 'none'.
	 * @return array<string, mixed>
	 */
	private static function tax_clause( $folder ): array {
		if ( 'none' === $folder ) {
			return array(
				'taxonomy' => Folders::TAXONOMY,
				'operator' => 'NOT EXISTS',
			);
		}
		return array(
			'taxonomy'         => Folders::TAXONOMY,
			'field'            => 'term_id',
			'terms'            => array( (int) $folder ),
			'include_children' => false,
		);
	}

	/**
	 * Abfrage des Mediathek-Fensters (Raster und Auswahlfenster) nach Ordner filtern.
	 * WordPress lässt eigene Parameter nicht durch – deshalb direkt aus der Anfrage lesen.
	 *
	 * @param array<string, mixed> $query Abfrage.
	 * @return array<string, mixed>
	 */
	public function filter_ajax_query( $query ): array {
		$query = is_array( $query ) ? $query : array();
		if ( ! Folders::can_assign() ) {
			return $query;
		}
		$request = isset( $_REQUEST['query'] ) && is_array( $_REQUEST['query'] ) ? wp_unslash( $_REQUEST['query'] ) : array(); // phpcs:ignore WordPress.Security.NonceVerification.Recommended, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- WordPress prüft die Anfrage; Wert wird streng geprüft.
		$folder  = self::parse_folder( $request[ self::PARAM ] ?? null );
		if ( null === $folder ) {
			return $query;
		}
		$tax_query          = isset( $query['tax_query'] ) && is_array( $query['tax_query'] ) ? $query['tax_query'] : array(); // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query -- Ordnerfilter.
		$tax_query[]        = self::tax_clause( $folder );
		$query['tax_query'] = $tax_query; // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query -- Ordnerfilter.
		return $query;
	}

	/**
	 * Hochgeladene Datei in den gerade geöffneten Ordner legen.
	 * Der Upload selbst ist von WordPress geprüft (Nonce „media-form“, Recht „upload_files“).
	 *
	 * @param int $attachment_id Neuer Anhang.
	 */
	public function assign_uploaded( $attachment_id ): void {
		if ( ! isset( $_REQUEST[ self::PARAM ] ) || ! Folders::can_assign() ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Upload-Anfrage ist von WordPress geprüft.
			return;
		}
		$folder = self::parse_folder( wp_unslash( $_REQUEST[ self::PARAM ] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- s. o.; Wert wird streng geprüft.
		if ( is_int( $folder ) && Folders::exists( $folder ) ) {
			Folders::assign( array( (int) $attachment_id ), $folder );
		}
	}

	/**
	 * Auswahlfeld „Ordner“ in den Datei-Details (Mediathek-Fenster, Bearbeiten-Seite) –
	 * die Alternative zu Drag & Drop, auch per Tastatur.
	 *
	 * @param array<string, mixed> $fields Felder.
	 * @param WP_Post|null         $post   Anhang.
	 * @return array<string, mixed>
	 */
	public function field_to_edit( $fields, $post ): array {
		$fields = is_array( $fields ) ? $fields : array();
		if ( ! $post instanceof WP_Post || ! Folders::can_assign() ) {
			return $fields;
		}
		$id      = (int) $post->ID;
		$current = Folders::folder_of( $id );
		if ( wp_doing_ajax() ) {
			// Im Mediathek-Fenster steht das Feld in jeder Antwort für jede Datei – dort nur die
			// aktuelle Auswahl ausgeben; die übrigen Ordner ergänzt das Skript aus dem Ordnerbaum.
			$term    = $current ? get_term( $current, Folders::TAXONOMY ) : null;
			$label   = $term instanceof \WP_Term ? html_entity_decode( $term->name, ENT_QUOTES | ENT_HTML5, 'UTF-8' ) : __( '— Ohne Ordner —', 'mediabees-all-in-one' );
			$options = '<option value="' . esc_attr( (string) $current ) . '" selected="selected">' . esc_html( $label ) . '</option>';
		} else {
			$options = Folders::select_options( $current );
		}
		$fields[ self::PARAM ] = array(
			'label' => __( 'Ordner', 'mediabees-all-in-one' ),
			'input' => 'html',
			'html'  => '<select class="mbaio-mf-field" name="attachments[' . $id . '][' . self::PARAM . ']" id="attachments-' . $id . '-' . self::PARAM . '" data-mbaio-current="' . esc_attr( (string) $current ) . '">' . $options . '</select>',
		);
		return $fields;
	}

	/**
	 * Auswahl aus den Datei-Details speichern.
	 *
	 * @param array<string, mixed> $post       Beitragsdaten.
	 * @param array<string, mixed> $attachment Feldwerte.
	 * @return array<string, mixed>
	 */
	public function field_to_save( $post, $attachment ): array {
		$post = is_array( $post ) ? $post : array();
		if ( ! is_array( $attachment ) || ! array_key_exists( self::PARAM, $attachment ) || ! Folders::can_assign() ) {
			return $post;
		}
		$id     = (int) ( $post['ID'] ?? 0 );
		$folder = is_scalar( $attachment[ self::PARAM ] ) ? (int) $attachment[ self::PARAM ] : -1;
		if ( $id > 0 && ( 0 === $folder || Folders::exists( $folder ) ) && Folders::folder_of( $id ) !== $folder ) {
			Folders::assign( array( $id ), $folder );
		}
		return $post;
	}

	/* ---------------------------------------------------------------------
	 * Listenansicht (upload.php?mode=list)
	 * ------------------------------------------------------------------- */

	/**
	 * Ist das die Mediathek in der Listenansicht?
	 */
	private static function is_list_screen(): bool {
		global $pagenow;
		if ( ! is_admin() || 'upload.php' !== $pagenow ) {
			return false;
		}
		$mode = isset( $_GET['mode'] ) ? sanitize_key( wp_unslash( $_GET['mode'] ) ) : get_user_option( 'media_library_mode', get_current_user_id() ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Nur Lesen.
		return 'list' === $mode;
	}

	/**
	 * Ordner aus der Adresse der Listenansicht.
	 *
	 * @return int|string|null
	 */
	private static function list_folder() {
		return isset( $_GET[ self::PARAM ] ) ? self::parse_folder( sanitize_text_field( wp_unslash( $_GET[ self::PARAM ] ) ) ) : null; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Nur Filter.
	}

	/**
	 * Listenansicht nach Ordner filtern.
	 *
	 * @param WP_Query $query Abfrage.
	 */
	public function filter_list_query( $query ): void {
		if ( ! $query instanceof WP_Query || ! $query->is_main_query() || ! self::is_list_screen() || ! Folders::can_assign() ) {
			return;
		}
		$folder = self::list_folder();
		if ( null === $folder ) {
			return;
		}
		$tax_query   = (array) $query->get( 'tax_query' );
		$tax_query[] = self::tax_clause( $folder );
		$query->set( 'tax_query', $tax_query ); // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query -- Ordnerfilter.
	}

	/**
	 * Auswahlfeld „Ordner“ über der Liste (Filter ohne Maus).
	 *
	 * @param string $post_type Inhaltstyp.
	 * @param string $which     top oder bottom.
	 */
	public function list_filter_dropdown( $post_type = '', $which = 'top' ): void {
		if ( 'attachment' !== $post_type || 'top' !== $which || ! Folders::can_assign() ) {
			return;
		}
		$folder = self::list_folder();
		?>
		<label for="mbaio-mf-filter" class="screen-reader-text"><?php esc_html_e( 'Nach Ordner filtern', 'mediabees-all-in-one' ); ?></label>
		<select name="<?php echo esc_attr( self::PARAM ); ?>" id="mbaio-mf-filter">
			<option value=""><?php esc_html_e( 'Alle Ordner', 'mediabees-all-in-one' ); ?></option>
			<option value="none" <?php selected( 'none', $folder ); ?>><?php esc_html_e( 'Ohne Ordner', 'mediabees-all-in-one' ); ?></option>
			<?php foreach ( Folders::flat_tree() as $item ) : ?>
				<option value="<?php echo esc_attr( (string) $item['id'] ); ?>" <?php selected( $item['id'], $folder ); ?>><?php echo str_repeat( '&nbsp;&nbsp;&nbsp;', $item['depth'] ) . esc_html( $item['name'] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Feste Einrückung. ?></option>
			<?php endforeach; ?>
		</select>
		<?php
	}

	/**
	 * Spalte „Ordner“.
	 *
	 * @param array<string, string> $columns Spalten.
	 * @return array<string, string>
	 */
	public function list_column( $columns ): array {
		$columns = is_array( $columns ) ? $columns : array();
		if ( ! Folders::can_assign() ) {
			return $columns;
		}
		$out = array();
		foreach ( $columns as $key => $label ) {
			$out[ $key ] = $label;
			if ( 'author' === $key ) {
				$out[ self::PARAM ] = __( 'Ordner', 'mediabees-all-in-one' );
			}
		}
		if ( ! isset( $out[ self::PARAM ] ) ) {
			$out[ self::PARAM ] = __( 'Ordner', 'mediabees-all-in-one' );
		}
		return $out;
	}

	/**
	 * Wert der Spalte „Ordner“.
	 *
	 * @param string $column  Spalte.
	 * @param int    $post_id Anhang.
	 */
	public function list_column_value( $column, $post_id ): void {
		if ( self::PARAM !== $column ) {
			return;
		}
		$folder = Folders::folder_of( (int) $post_id );
		if ( 0 === $folder ) {
			echo '<span aria-hidden="true">—</span><span class="screen-reader-text">' . esc_html__( 'Ohne Ordner', 'mediabees-all-in-one' ) . '</span>';
			return;
		}
		$term = get_term( $folder, Folders::TAXONOMY );
		if ( $term && ! is_wp_error( $term ) ) {
			$url = add_query_arg(
				array(
					'mode'      => 'list',
					self::PARAM => $folder,
				),
				admin_url( 'upload.php' )
			);
			echo '<a href="' . esc_url( $url ) . '">' . esc_html( html_entity_decode( $term->name, ENT_QUOTES | ENT_HTML5, 'UTF-8' ) ) . '</a>';
		}
	}

	/**
	 * Sammelaktion „In Ordner verschieben“ (Zielordner wählt ein Dialog).
	 *
	 * @param array<string, string> $actions Aktionen.
	 * @return array<string, string>
	 */
	public function list_bulk_action( $actions ): array {
		$actions = is_array( $actions ) ? $actions : array();
		if ( Folders::can_assign() ) {
			$actions['mbaio_mf_move'] = __( 'In Ordner verschieben', 'mediabees-all-in-one' );
		}
		return $actions;
	}

	/* ---------------------------------------------------------------------
	 * Skripte
	 * ------------------------------------------------------------------- */

	/**
	 * Listenansicht lädt das Mediathek-Fenster nicht – dort die Skripte selbst laden.
	 *
	 * @param string $hook_suffix Admin-Seite.
	 */
	public function enqueue_upload_screen( $hook_suffix ): void {
		if ( 'upload.php' === $hook_suffix ) {
			$this->enqueue();
		}
	}

	/**
	 * Skripte, Styles und Daten für die Ordnerleiste.
	 */
	public function enqueue(): void {
		if ( self::$enqueued || ! is_user_logged_in() || ! Folders::can_assign() ) {
			return;
		}
		self::$enqueued = true;

		$deps = array( 'jquery', 'wp-a11y' );
		if ( wp_script_is( 'media-views', 'registered' ) && ( did_action( 'wp_enqueue_media' ) || wp_script_is( 'media-views', 'enqueued' ) ) ) {
			$deps[] = 'media-views';
		}
		$base = MBAIO_URL . 'modules/media-folders/assets/';
		wp_enqueue_style( self::HANDLE, $base . 'media-folders.css', array( 'dashicons' ), MBAIO_VERSION );
		wp_enqueue_script( self::HANDLE, $base . 'media-folders.js', $deps, MBAIO_VERSION, true );

		$list   = self::is_list_screen();
		$folder = $list ? self::list_folder() : null;
		$data   = array(
			'ajaxUrl'   => admin_url( 'admin-ajax.php' ),
			'nonce'     => wp_create_nonce( Ajax::NONCE ),
			'canManage' => Folders::can_manage(),
			'download'  => Media_Folders_Module::settings()['download'] && Folder_Download::can() ? Folder_Download::base_url() : '',
			'param'     => self::PARAM,
			'tree'      => Folders::tree_data(),
			'list'      => $list,
			'listUrl'   => admin_url( 'upload.php?mode=list' ),
			'current'   => null === $folder ? 'all' : (string) $folder,
			'i18n'      => array(
				'folders'        => __( 'Ordner', 'mediabees-all-in-one' ),
				'all'            => __( 'Alle Dateien', 'mediabees-all-in-one' ),
				'none'           => __( 'Ohne Ordner', 'mediabees-all-in-one' ),
				'noneOption'     => __( '— Ohne Ordner —', 'mediabees-all-in-one' ),
				'newFolder'      => __( 'Neuer Ordner', 'mediabees-all-in-one' ),
				'newSub'         => __( 'Unterordner anlegen', 'mediabees-all-in-one' ),
				'rename'         => __( 'Umbenennen', 'mediabees-all-in-one' ),
				'moveUp'         => __( 'Nach oben', 'mediabees-all-in-one' ),
				'moveDown'       => __( 'Nach unten', 'mediabees-all-in-one' ),
				'moveTo'         => __( 'Verschieben nach …', 'mediabees-all-in-one' ),
				'delete'         => __( 'Löschen', 'mediabees-all-in-one' ),
				'download'       => __( 'Als ZIP herunterladen', 'mediabees-all-in-one' ),
				'downloading'    => __( 'ZIP wird erstellt – der Download startet gleich.', 'mediabees-all-in-one' ),
				/* translators: %s: Ordnername */
				'actionsFor'     => __( 'Aktionen für „%s“', 'mediabees-all-in-one' ),
				/* translators: %s: Ordnername */
				'toggleFor'      => __( 'Unterordner von „%s“', 'mediabees-all-in-one' ),
				'namePlaceholder' => __( 'Name des Ordners', 'mediabees-all-in-one' ),
				'nameLabel'      => __( 'Ordnername', 'mediabees-all-in-one' ),
				/* translators: %s: Ordnername */
				'confirmDelete'  => __( 'Ordner „%s“ löschen? Unterordner werden mitgelöscht. Die Dateien bleiben erhalten und landen in „Ohne Ordner“.', 'mediabees-all-in-one' ),
				'topLevel'       => __( '— Oberste Ebene —', 'mediabees-all-in-one' ),
				'moveDialog'     => __( 'Ordner verschieben', 'mediabees-all-in-one' ),
				'assignDialog'   => __( 'In Ordner verschieben', 'mediabees-all-in-one' ),
				'target'         => __( 'Zielordner', 'mediabees-all-in-one' ),
				'move'           => __( 'Verschieben', 'mediabees-all-in-one' ),
				'cancel'         => __( 'Abbrechen', 'mediabees-all-in-one' ),
				'bulkMove'       => __( 'In Ordner verschieben', 'mediabees-all-in-one' ),
				'noneSelected'   => __( 'Bitte zuerst Dateien auswählen.', 'mediabees-all-in-one' ),
				/* translators: %d: Anzahl */
				'dragFiles'      => __( '%d Dateien', 'mediabees-all-in-one' ),
				'dragFile'       => __( '1 Datei', 'mediabees-all-in-one' ),
				/* translators: 1: Anzahl, 2: Ordnername */
				'moved'          => __( '%1$d Datei(en) nach „%2$s“ verschoben.', 'mediabees-all-in-one' ),
				/* translators: %s: Ordnername */
				'opened'         => __( 'Ordner „%s“ geöffnet.', 'mediabees-all-in-one' ),
				/* translators: %s: Ordnername */
				'created'        => __( 'Ordner „%s“ angelegt.', 'mediabees-all-in-one' ),
				'renamed'        => __( 'Ordner umbenannt.', 'mediabees-all-in-one' ),
				'deleted'        => __( 'Ordner gelöscht.', 'mediabees-all-in-one' ),
				'reordered'      => __( 'Ordner verschoben.', 'mediabees-all-in-one' ),
				'error'          => __( 'Das hat nicht geklappt. Bitte versuche es noch einmal.', 'mediabees-all-in-one' ),
				/* translators: %d: Anzahl */
				'filesCount'     => __( '%d Dateien', 'mediabees-all-in-one' ),
				'empty'          => __( 'Noch keine Ordner.', 'mediabees-all-in-one' ),
			),
		);
		wp_add_inline_script( self::HANDLE, 'window.mbaioMediaFolders = ' . wp_json_encode( $data, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT ) . ';', 'before' );
	}
}
