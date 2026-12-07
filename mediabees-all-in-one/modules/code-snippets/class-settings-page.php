<?php
/**
 * Code Snippets: Verwaltung (Liste und Bearbeiten).
 *
 * @package MediaBees\AIO
 */

namespace MediaBees\AIO\Modules\Code_Snippets;

use MediaBees\AIO\Admin_Dashboard;
use MediaBees\AIO\Admin_Ui;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Snippet-Verwaltung.
 */
final class Settings_Page {

	/**
	 * Seiten-Slug.
	 */
	public const SLUG = 'mbaio-code-snippets';

	/**
	 * admin-post- und AJAX-Aktionen.
	 */
	private const ACTION_SAVE   = 'mbaio_snip_save';
	private const ACTION_TOGGLE = 'mbaio_snip_toggle';
	private const ACTION_DELETE = 'mbaio_snip_delete';
	private const ACTION_SEARCH = 'mbaio_snip_posts';

	/**
	 * Hooks registrieren.
	 */
	public function register(): void {
		add_action( 'admin_menu', array( $this, 'add_page' ), 20 );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue' ), 20 );
		add_action( 'admin_post_' . self::ACTION_SAVE, array( $this, 'handle_save' ) );
		add_action( 'admin_post_' . self::ACTION_TOGGLE, array( $this, 'handle_toggle' ) );
		add_action( 'admin_post_' . self::ACTION_DELETE, array( $this, 'handle_delete' ) );
		add_action( 'wp_ajax_' . self::ACTION_SEARCH, array( $this, 'ajax_search' ) );
	}

	/**
	 * Unterseite (unsichtbar im Menü).
	 */
	public function add_page(): void {
		add_submenu_page(
			Admin_Dashboard::HIDDEN_PARENT,
			__( 'Code Snippets – MB All-In-One', 'mediabees-all-in-one' ),
			__( 'Code Snippets', 'mediabees-all-in-one' ),
			Admin_Dashboard::CAPABILITY,
			self::SLUG,
			array( $this, 'render' )
		);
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
	 * Wird gerade ein Snippet bearbeitet? (ID, 0 = neu, null = Liste)
	 */
	private static function editing(): ?int {
		if ( isset( $_GET['new'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Nur Anzeige.
			return 0;
		}
		if ( isset( $_GET['edit'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Nur Anzeige.
			$id = absint( wp_unslash( $_GET['edit'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Nur Anzeige.
			return $id > 0 ? $id : null;
		}
		return null;
	}

	/**
	 * Labels.
	 *
	 * @return array<string, array<string, string>>
	 */
	public static function labels(): array {
		return array(
			'type'     => array(
				'html' => __( 'HTML', 'mediabees-all-in-one' ),
				'js'   => __( 'JavaScript', 'mediabees-all-in-one' ),
				'css'  => __( 'CSS', 'mediabees-all-in-one' ),
			),
			'location' => array(
				'head'      => __( 'Kopfbereich (<head>)', 'mediabees-all-in-one' ),
				'body_open' => __( 'Anfang des <body>', 'mediabees-all-in-one' ),
				'footer'    => __( 'Ende des <body>', 'mediabees-all-in-one' ),
			),
			'scope'    => array(
				'all'     => __( 'Auf allen Seiten', 'mediabees-all-in-one' ),
				'front'   => __( 'Nur auf der Startseite', 'mediabees-all-in-one' ),
				'include' => __( 'Nur auf ausgewählten Seiten', 'mediabees-all-in-one' ),
				'exclude' => __( 'Auf allen Seiten außer den ausgewählten', 'mediabees-all-in-one' ),
			),
		);
	}

	/**
	 * Skripte (Code-Editor, Seitenauswahl) und CSS.
	 */
	public function enqueue(): void {
		$page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Nur Lesen.
		if ( self::SLUG !== $page ) {
			return;
		}
		$editor = false;
		if ( null !== self::editing() ) {
			$editor = wp_enqueue_code_editor(
				array(
					'type'       => 'text/html',
					'codemirror' => array(
						'lineNumbers'  => true,
						'lineWrapping' => true,
						'indentUnit'   => 2,
						'tabSize'      => 2,
					),
				)
			);
		}
		wp_enqueue_script( 'mbaio-snippets-admin', MBAIO_URL . 'modules/code-snippets/assets/snippets-admin.js', array( 'jquery', 'wp-a11y' ), MBAIO_VERSION, true );
		wp_add_inline_script(
			'mbaio-snippets-admin',
			'window.mbaioSnippets = ' . wp_json_encode(
				array(
					'ajaxUrl'  => admin_url( 'admin-ajax.php' ),
					'action'   => self::ACTION_SEARCH,
					'nonce'    => wp_create_nonce( self::ACTION_SEARCH ),
					'editor'   => $editor,
					'modes'    => array(
						'html' => 'text/html',
						'js'   => 'text/javascript',
						'css'  => 'text/css',
					),
					'i18n'     => array(
						'noResults' => __( 'Nichts gefunden.', 'mediabees-all-in-one' ),
						/* translators: %d: Anzahl */
						'results'   => __( '%d Treffer.', 'mediabees-all-in-one' ),
						/* translators: %s: Seitentitel */
						'added'     => __( '„%s“ hinzugefügt.', 'mediabees-all-in-one' ),
						/* translators: %s: Seitentitel */
						'removed'   => __( '„%s“ entfernt.', 'mediabees-all-in-one' ),
						/* translators: %s: Seitentitel */
						'remove'    => __( '„%s“ entfernen', 'mediabees-all-in-one' ),
						'add'       => __( 'Hinzufügen', 'mediabees-all-in-one' ),
						'already'   => __( 'bereits ausgewählt', 'mediabees-all-in-one' ),
						'error'     => __( 'Die Suche hat nicht geklappt.', 'mediabees-all-in-one' ),
						'headWarn'  => __( 'Im Kopfbereich (<head>) sind nur unsichtbare Elemente erlaubt – z. B. <script>, <style>, <meta>, <link>. Sichtbare Elemente wie <div> oder <iframe> gehören an den Anfang oder das Ende des <body>.', 'mediabees-all-in-one' ),
					),
				),
				JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT
			) . ';',
			'before'
		);
		wp_add_inline_style(
			'mbaio-admin',
			'.mbaio-snip-head{display:flex;flex-wrap:wrap;align-items:center;justify-content:space-between;gap:10px 16px;margin:0 0 12px}'
			. '.mbaio-snip-head .mbaio-card__title{margin:0}'
			. '.mbaio-snip-title{display:block;color:var(--mbaio-ink);font-weight:600}'
			. '.mbaio-wrap a.mbaio-snip-title{color:var(--mbaio-ink);text-decoration:none}'
			. '.mbaio-wrap a.mbaio-snip-title:hover,.mbaio-wrap a.mbaio-snip-title:focus{color:var(--mbaio-accent);text-decoration:underline}'
			. '.mbaio-snip-note{display:block;margin-top:2px;color:var(--mbaio-muted);font-size:12px}'
			. '.mbaio-snip-actions{display:flex;flex-wrap:wrap;justify-content:flex-end;gap:4px}'
			. '.mbaio-snip-actions form{margin:0}'
			. '.mbaio-badge--on{color:var(--mbaio-success)}'
			. '.mbaio-badge--off{color:var(--mbaio-muted)}'
			. '.mbaio-snip-warn{margin:12px 0 0}'
			. '.mbaio-snip-options{display:grid;gap:8px;margin:8px 0 0;clear:both}'
			. '.mbaio-snip-option{display:flex;gap:10px;align-items:flex-start;padding:12px 14px;border:1px solid var(--mbaio-border);border-radius:var(--mbaio-radius-sm);background:var(--mbaio-surface-2);cursor:pointer}'
			. '.mbaio-snip-option:has(input:checked){border-color:var(--mbaio-accent);background:var(--mbaio-accent-soft)}'
			. '.mbaio-snip-option input{margin-top:2px}'
			. '.mbaio-snip-option strong{display:block;color:var(--mbaio-ink)}'
			. '.mbaio-snip-option span{display:block;color:var(--mbaio-muted);font-size:12px}'
			. '.mbaio-snip-code{padding:16px 0 0;border-top:1px solid var(--mbaio-border)}'
			. '.mbaio-wrap textarea.mbaio-snip-textarea{width:100%;min-height:300px;padding:12px;font-family:Consolas,Monaco,"Courier New",monospace;font-size:13px;line-height:1.5}'
			. '.mbaio-wrap .CodeMirror{height:auto;min-height:300px;border:1px solid var(--mbaio-border-strong);border-radius:var(--mbaio-radius-sm);background:#111315;color:#e6e8eb;font-family:Consolas,Monaco,"Courier New",monospace;font-size:13px}'
			. '.mbaio-wrap .CodeMirror-scroll{min-height:300px}'
			. '.mbaio-wrap .CodeMirror-gutters{border-right:1px solid var(--mbaio-border);background:#181b1f}'
			. '.mbaio-wrap .CodeMirror-linenumber{color:#7c848f}'
			. '.mbaio-wrap .CodeMirror-cursor{border-left-color:#f7c508}'
			. '.mbaio-wrap .CodeMirror-selected,.mbaio-wrap .CodeMirror-focused .CodeMirror-selected{background:rgba(247,197,8,.22)}'
			. '.mbaio-wrap .CodeMirror-activeline-background{background:rgba(255,255,255,.04)}'
			. '.mbaio-wrap .CodeMirror-focused{outline:none;box-shadow:var(--mbaio-focus)}'
			. '.mbaio-wrap .cm-s-default .cm-tag{color:#7ec8ff}.mbaio-wrap .cm-s-default .cm-attribute{color:#f7c508}.mbaio-wrap .cm-s-default .cm-string{color:#9be59b}'
			. '.mbaio-wrap .cm-s-default .cm-comment{color:#8b929b;font-style:italic}.mbaio-wrap .cm-s-default .cm-keyword{color:#ff9ad5}.mbaio-wrap .cm-s-default .cm-number{color:#ffb86b}'
			. '.mbaio-wrap .cm-s-default .cm-def,.mbaio-wrap .cm-s-default .cm-property{color:#a5d6ff}.mbaio-wrap .cm-s-default .cm-variable,.mbaio-wrap .cm-s-default .cm-variable-2{color:#e6e8eb}'
			. '.mbaio-wrap .cm-s-default .cm-atom,.mbaio-wrap .cm-s-default .cm-qualifier,.mbaio-wrap .cm-s-default .cm-builtin{color:#ffb86b}.mbaio-wrap .cm-s-default .cm-bracket{color:#c9ced4}'
			. '.mbaio-wrap .cm-s-default .cm-meta{color:#c9a6ff}.mbaio-wrap .cm-s-default .cm-error{color:#ff8a8a}'
			. '.mbaio-wrap .CodeMirror-lint-tooltip{z-index:100000}'
			. '.mbaio-snip-picker{margin:14px 0 0}'
			. '.mbaio-snip-picker[hidden]{display:none}'
			. '.mbaio-snip-search{display:flex;flex-wrap:wrap;gap:8px;align-items:center}'
			. '.mbaio-wrap .mbaio-snip-search input{flex:1 1 260px;max-width:30rem;min-height:36px;padding:0 12px}'
			. '.mbaio-snip-results{margin:8px 0 0;padding:0;list-style:none;max-width:40rem}'
			. '.mbaio-snip-results li{display:flex;align-items:center;justify-content:space-between;gap:10px;padding:8px 10px;border-top:1px solid var(--mbaio-border)}'
			. '.mbaio-snip-results li:first-child{border-top:0}'
			. '.mbaio-snip-meta{color:var(--mbaio-muted);font-size:12px}'
			. '.mbaio-snip-chips{display:flex;flex-wrap:wrap;gap:8px;margin:12px 0 0;padding:0;list-style:none}'
			. '.mbaio-snip-chip{display:inline-flex;align-items:center;gap:6px;padding:4px 4px 4px 12px;border:1px solid var(--mbaio-border-strong);border-radius:999px;background:var(--mbaio-surface-2);color:var(--mbaio-ink)}'
			. '.mbaio-snip-chip .mbaio-snip-meta{margin-left:2px}'
			. '.mbaio-wrap .mbaio-snip-chip button{display:inline-flex;align-items:center;justify-content:center;width:26px;height:26px;padding:0;border:0;border-radius:50%;background:transparent;color:var(--mbaio-muted);cursor:pointer}'
			. '.mbaio-wrap .mbaio-snip-chip button:hover,.mbaio-wrap .mbaio-snip-chip button:focus{background:var(--mbaio-surface);color:var(--mbaio-danger)}'
			. '.mbaio-snip-empty{margin:10px 0 0;color:var(--mbaio-muted)}'
			. '.mbaio-snip-order{display:flex;align-items:center;gap:8px}'
			. '.mbaio-snip-howto{margin:8px 0 0 1.2em;padding:0;list-style:disc}'
			. '.mbaio-snip-howto li{margin:4px 0}'
			. '.mbaio-wrap .mbaio-snip-order input{width:6rem}'
		);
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
		if ( ! Store::can_edit() ) {
			wp_die( esc_html__( 'Snippets dürfen nur Administratoren bearbeiten, die ungefilterten HTML-Code verwenden dürfen.', 'mediabees-all-in-one' ), 403 );
		}
		check_admin_referer( $action );
	}

	/**
	 * Meldung merken und weiterleiten.
	 *
	 * @param string               $message Meldung.
	 * @param array<string, mixed> $args    Parameter der Zieladresse.
	 * @param string               $type    success oder error.
	 */
	private static function back( string $message, array $args = array(), string $type = 'success' ): void {
		add_settings_error( 'mbaio_snip', 'mbaio_snip', esc_html( $message ), $type );
		set_transient( 'settings_errors', get_settings_errors(), 30 );
		wp_safe_redirect( self::url( array_merge( $args, array( 'settings-updated' => 'true' ) ) ) );
		exit;
	}

	/**
	 * Snippet speichern.
	 */
	public function handle_save(): void {
		self::verify( self::ACTION_SAVE );
		$id   = isset( $_POST['id'] ) ? absint( wp_unslash( $_POST['id'] ) ) : 0;
		$in   = isset( $_POST['snippet'] ) && is_array( $_POST['snippet'] ) ? wp_unslash( $_POST['snippet'] ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Store::sanitize_input() prüft jedes Feld; der Code bleibt bewusst ungefiltert (nur mit unfiltered_html).
		$data = Store::sanitize_input( $in );

		$result = Store::save( $id, $data );
		if ( is_wp_error( $result ) ) {
			self::back( $result->get_error_message(), $id ? array( 'edit' => $id ) : array( 'new' => 1 ), 'error' );
		}
		self::back( __( 'Snippet gespeichert.', 'mediabees-all-in-one' ), array( 'edit' => $result ) );
	}

	/**
	 * Snippet ein-/ausschalten.
	 */
	public function handle_toggle(): void {
		self::verify( self::ACTION_TOGGLE );
		$id    = isset( $_POST['id'] ) ? absint( wp_unslash( $_POST['id'] ) ) : 0;
		$state = Store::toggle( $id );
		if ( null === $state ) {
			self::back( __( 'Das Snippet gibt es nicht mehr.', 'mediabees-all-in-one' ), array(), 'error' );
		}
		self::back( $state ? __( 'Snippet eingeschaltet.', 'mediabees-all-in-one' ) : __( 'Snippet ausgeschaltet.', 'mediabees-all-in-one' ) );
	}

	/**
	 * Snippet löschen.
	 */
	public function handle_delete(): void {
		self::verify( self::ACTION_DELETE );
		$id = isset( $_POST['id'] ) ? absint( wp_unslash( $_POST['id'] ) ) : 0;
		Store::delete( $id );
		self::back( __( 'Snippet gelöscht.', 'mediabees-all-in-one' ) );
	}

	/**
	 * Öffentliche Inhaltstypen für die Seitenauswahl.
	 *
	 * @return string[]
	 */
	private static function post_types(): array {
		$types = get_post_types( array( 'public' => true ), 'names' );
		unset( $types['attachment'] );
		return array_values( $types );
	}

	/**
	 * Beschreibung eines Beitrags für die Auswahl.
	 *
	 * @param int $id Beitrags-ID.
	 * @return array{id:int, title:string, meta:string}|null
	 */
	private static function describe( int $id ): ?array {
		$post = get_post( $id );
		if ( ! $post ) {
			return null;
		}
		$type   = get_post_type_object( $post->post_type );
		$meta   = $type ? $type->labels->singular_name : $post->post_type;
		$status = get_post_status_object( $post->post_status );
		if ( 'publish' !== $post->post_status && $status ) {
			$meta .= ' · ' . $status->label;
		}
		$title = get_the_title( $post );
		return array(
			'id'    => (int) $post->ID,
			'title' => html_entity_decode( '' !== $title ? $title : __( '(ohne Titel)', 'mediabees-all-in-one' ), ENT_QUOTES | ENT_HTML5, 'UTF-8' ),
			'meta'  => $meta,
		);
	}

	/**
	 * Seitensuche für die Auswahl (AJAX).
	 */
	public function ajax_search(): void {
		if ( ! Store::can_edit() || ! check_ajax_referer( self::ACTION_SEARCH, 'nonce', false ) ) {
			wp_send_json_error( array(), 403 );
		}
		$term  = isset( $_GET['q'] ) ? sanitize_text_field( wp_unslash( $_GET['q'] ) ) : '';
		$query = array(
			'post_type'              => self::post_types(),
			'post_status'            => array( 'publish', 'private', 'draft', 'future', 'pending' ),
			'posts_per_page'         => 20,
			'orderby'                => 'relevance',
			'no_found_rows'          => true,
			'update_post_meta_cache' => false,
			'update_post_term_cache' => false,
			'fields'                 => 'ids',
		);
		if ( ctype_digit( $term ) ) {
			$query['post__in'] = array( (int) $term );
			$query['orderby']  = 'post__in';
		} elseif ( '' !== $term ) {
			$query['s'] = $term;
		} else {
			$query['orderby'] = 'modified';
		}
		$items = array();
		foreach ( get_posts( $query ) as $id ) {
			$item = self::describe( (int) $id );
			if ( $item ) {
				$items[] = $item;
			}
		}
		wp_send_json_success( $items );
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
		$editing = self::editing();
		if ( null === $editing ) {
			$this->render_list();
			return;
		}
		$snippet = 0 === $editing ? null : Store::get( $editing );
		if ( 0 !== $editing && null === $snippet ) {
			$this->render_list( __( 'Das Snippet gibt es nicht mehr.', 'mediabees-all-in-one' ) );
			return;
		}
		$this->render_edit( $snippet );
	}

	/**
	 * Hinweis, wenn der Benutzer keinen ungefilterten Code verwenden darf.
	 */
	private static function cap_notice(): void {
		if ( Store::can_edit() ) {
			return;
		}
		Admin_Ui::notice(
			'warning',
			defined( 'DISALLOW_UNFILTERED_HTML' ) && DISALLOW_UNFILTERED_HTML
				? __( 'Snippets können nicht bearbeitet werden: In der wp-config.php ist DISALLOW_UNFILTERED_HTML gesetzt.', 'mediabees-all-in-one' )
				: __( 'Snippets können nur Administratoren bearbeiten, die ungefilterten HTML-Code verwenden dürfen.', 'mediabees-all-in-one' )
		);
	}

	/**
	 * Zusammenfassung des Geltungsbereichs.
	 *
	 * @param array<string, mixed> $s Snippet.
	 */
	private static function scope_summary( array $s ): string {
		$count = count( $s['posts'] );
		switch ( $s['scope'] ) {
			case 'front':
				return __( 'Startseite', 'mediabees-all-in-one' );
			case 'include':
				/* translators: %d: Anzahl */
				return sprintf( _n( '%d ausgewählte Seite', '%d ausgewählte Seiten', $count, 'mediabees-all-in-one' ), $count );
			case 'exclude':
				/* translators: %d: Anzahl */
				return sprintf( _n( 'Alle außer %d Seite', 'Alle außer %d Seiten', $count, 'mediabees-all-in-one' ), $count );
			default:
				return __( 'Alle Seiten', 'mediabees-all-in-one' );
		}
	}

	/**
	 * Kleines Formular mit einem Button.
	 *
	 * @param string $action  Aktion.
	 * @param int    $id      Snippet-ID.
	 * @param string $label   Sichtbarer Text.
	 * @param string $aria    Beschriftung für Screenreader.
	 * @param string $class   Button-Klassen.
	 * @param string $confirm Rückfrage.
	 */
	private static function row_button( string $action, int $id, string $label, string $aria, string $class, string $confirm = '' ): void {
		?>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>"<?php echo '' !== $confirm ? ' data-mbaio-confirm="' . esc_attr( $confirm ) . '"' : ''; ?>>
			<input type="hidden" name="action" value="<?php echo esc_attr( $action ); ?>" />
			<input type="hidden" name="id" value="<?php echo esc_attr( (string) $id ); ?>" />
			<?php wp_nonce_field( $action ); ?>
			<button type="submit" class="<?php echo esc_attr( $class ); ?>" aria-label="<?php echo esc_attr( $aria ); ?>"><?php echo esc_html( $label ); ?></button>
		</form>
		<?php
	}

	/**
	 * Liste der Snippets.
	 *
	 * @param string $error Fehlermeldung.
	 */
	private function render_list( string $error = '' ): void {
		$snippets = Store::all();
		$labels   = self::labels();
		$can      = Store::can_edit();

		Admin_Ui::page_start(
			__( 'Code Snippets', 'mediabees-all-in-one' ),
			__( 'Eigener HTML-, JavaScript- oder CSS-Code im Kopfbereich oder am Anfang bzw. Ende der Seite – z. B. Tracking-Codes, Pixel, Chat-Widgets oder Meta-Tags. Auf allen Seiten oder nur auf ausgewählten.', 'mediabees-all-in-one' ),
			false
		);
		self::cap_notice();
		if ( '' !== $error ) {
			Admin_Ui::notice( 'warning', $error );
		}
		?>
		<section class="mbaio-card" id="mbaio-snip-list" aria-labelledby="mbaio-snip-list-title">
			<div class="mbaio-snip-head">
				<h2 class="mbaio-card__title" id="mbaio-snip-list-title">
					<?php
					/* translators: %d: Anzahl */
					echo esc_html( sprintf( __( 'Snippets (%d)', 'mediabees-all-in-one' ), count( $snippets ) ) );
					?>
				</h2>
				<?php if ( $can ) : ?>
					<a class="button mbaio-button" href="<?php echo esc_url( self::url( array( 'new' => 1 ) ) ); ?>"><?php esc_html_e( 'Neues Snippet', 'mediabees-all-in-one' ); ?></a>
				<?php endif; ?>
			</div>
			<?php if ( ! $snippets ) : ?>
				<p class="mbaio-card__desc"><?php esc_html_e( 'Noch keine Snippets angelegt.', 'mediabees-all-in-one' ); ?></p>
			<?php else : ?>
				<div class="mbaio-table-wrap">
					<table class="mbaio-table">
						<caption class="screen-reader-text"><?php esc_html_e( 'Code Snippets', 'mediabees-all-in-one' ); ?></caption>
						<thead>
							<tr>
								<th scope="col"><?php esc_html_e( 'Titel', 'mediabees-all-in-one' ); ?></th>
								<th scope="col"><?php esc_html_e( 'Art', 'mediabees-all-in-one' ); ?></th>
								<th scope="col"><?php esc_html_e( 'Position', 'mediabees-all-in-one' ); ?></th>
								<th scope="col"><?php esc_html_e( 'Seiten', 'mediabees-all-in-one' ); ?></th>
								<th scope="col"><?php esc_html_e( 'Status', 'mediabees-all-in-one' ); ?></th>
								<th scope="col" class="mbaio-table__actions"><?php esc_html_e( 'Aktionen', 'mediabees-all-in-one' ); ?></th>
							</tr>
						</thead>
						<tbody>
							<?php foreach ( $snippets as $s ) : ?>
								<tr>
									<td>
										<?php if ( $can ) : ?>
											<a class="mbaio-snip-title" href="<?php echo esc_url( self::url( array( 'edit' => $s['id'] ) ) ); ?>"><?php echo esc_html( $s['title'] ); ?></a>
										<?php else : ?>
											<span class="mbaio-snip-title"><?php echo esc_html( $s['title'] ); ?></span>
										<?php endif; ?>
										<?php if ( '' !== $s['note'] ) : ?>
											<span class="mbaio-snip-note"><?php echo esc_html( $s['note'] ); ?></span>
										<?php endif; ?>
									</td>
									<td><?php echo esc_html( $labels['type'][ $s['type'] ] ); ?></td>
									<td><?php echo esc_html( $labels['location'][ $s['location'] ] ); ?></td>
									<td><?php echo esc_html( self::scope_summary( $s ) ); ?></td>
									<td>
										<?php if ( $s['active'] ) : ?>
											<span class="mbaio-badge mbaio-badge--on"><?php esc_html_e( 'Aktiv', 'mediabees-all-in-one' ); ?></span>
										<?php else : ?>
											<span class="mbaio-badge mbaio-badge--off"><?php esc_html_e( 'Aus', 'mediabees-all-in-one' ); ?></span>
										<?php endif; ?>
									</td>
									<td>
										<?php if ( $can ) : ?>
											<div class="mbaio-snip-actions">
												<a class="mbaio-row-action" href="<?php echo esc_url( self::url( array( 'edit' => $s['id'] ) ) ); ?>" aria-label="<?php echo esc_attr( sprintf( /* translators: %s: Titel */ __( '„%s“ bearbeiten', 'mediabees-all-in-one' ), $s['title'] ) ); ?>"><?php esc_html_e( 'Bearbeiten', 'mediabees-all-in-one' ); ?></a>
												<?php
												self::row_button(
													self::ACTION_TOGGLE,
													$s['id'],
													$s['active'] ? __( 'Ausschalten', 'mediabees-all-in-one' ) : __( 'Einschalten', 'mediabees-all-in-one' ),
													/* translators: %s: Titel */
													sprintf( $s['active'] ? __( '„%s“ ausschalten', 'mediabees-all-in-one' ) : __( '„%s“ einschalten', 'mediabees-all-in-one' ), $s['title'] ),
													'mbaio-row-action'
												);
												self::row_button(
													self::ACTION_DELETE,
													$s['id'],
													__( 'Löschen', 'mediabees-all-in-one' ),
													/* translators: %s: Titel */
													sprintf( __( '„%s“ löschen', 'mediabees-all-in-one' ), $s['title'] ),
													'mbaio-row-action mbaio-row-action--danger',
													/* translators: %s: Titel */
													sprintf( __( 'Snippet „%s“ wirklich löschen?', 'mediabees-all-in-one' ), $s['title'] )
												);
												?>
											</div>
										<?php endif; ?>
									</td>
								</tr>
							<?php endforeach; ?>
						</tbody>
					</table>
				</div>
			<?php endif; ?>
		</section>

		<?php Admin_Ui::card_start( 'mbaio-snip-help', __( 'Gut zu wissen', 'mediabees-all-in-one' ) ); ?>
			<ul class="mbaio-snip-howto">
				<li><?php esc_html_e( 'Tracking- und Marketing-Codes erst nach Einwilligung laden: Die Skripte in Borlabs Cookie als Content-Blocker bzw. Skript-Blocker einrichten.', 'mediabees-all-in-one' ); ?></li>
				<li><?php esc_html_e( '„Anfang des <body>“ braucht ein Theme, das den WordPress-Hook wp_body_open aufruft (z. B. Hello Elementor). Andernfalls erscheinen diese Snippets am Ende der Seite.', 'mediabees-all-in-one' ); ?></li>
				<li><?php esc_html_e( 'Im Elementor-Editor werden keine Snippets geladen – auf der Website und in der normalen Vorschau schon.', 'mediabees-all-in-one' ); ?></li>
				<li><?php esc_html_e( 'Nach dem Speichern wird der Seiten-Cache gängiger Cache-Plugins automatisch geleert.', 'mediabees-all-in-one' ); ?></li>
			</ul>
		<?php Admin_Ui::card_end(); ?>
		<?php
		Admin_Ui::page_end();
	}

	/**
	 * Auswahl-Option (Radio als Karte).
	 *
	 * @param string $name    Feldname.
	 * @param string $value   Wert.
	 * @param string $current Aktueller Wert.
	 * @param string $label   Beschriftung.
	 * @param string $desc    Beschreibung.
	 * @param bool   $disabled Gesperrt.
	 */
	private static function option( string $name, string $value, string $current, string $label, string $desc, bool $disabled ): void {
		$id = 'mbaio-snip-' . sanitize_key( $name ) . '-' . $value;
		?>
		<label class="mbaio-snip-option" for="<?php echo esc_attr( $id ); ?>">
			<input type="radio" id="<?php echo esc_attr( $id ); ?>" name="snippet[<?php echo esc_attr( $name ); ?>]" value="<?php echo esc_attr( $value ); ?>" <?php checked( $current, $value ); ?> <?php disabled( $disabled ); ?> />
			<span>
				<strong><?php echo esc_html( $label ); ?></strong>
				<?php if ( '' !== $desc ) : ?>
					<span><?php echo esc_html( $desc ); ?></span>
				<?php endif; ?>
			</span>
		</label>
		<?php
	}

	/**
	 * Bearbeiten-Ansicht.
	 *
	 * @param array<string, mixed>|null $snippet Snippet oder null (neu).
	 */
	private function render_edit( ?array $snippet ): void {
		$new    = null === $snippet;
		$s      = $new ? array_merge( Store::defaults(), array( 'id' => 0 ) ) : $snippet;
		$labels = self::labels();
		$can    = Store::can_edit();

		Admin_Ui::page_start(
			$new ? __( 'Neues Snippet', 'mediabees-all-in-one' ) : __( 'Snippet bearbeiten', 'mediabees-all-in-one' ),
			'',
			$can
		);
		?>
		<p class="mbaio-back" style="margin-top:0">
			<a class="mbaio-link" href="<?php echo esc_url( self::url() ); ?>"><span aria-hidden="true">←</span> <?php esc_html_e( 'Alle Snippets', 'mediabees-all-in-one' ); ?></a>
		</p>
		<?php
		self::cap_notice();
		if ( ! $new ) {
			// Der Hinweis zu sichtbaren Elementen im <head> erscheint live unter dem Code-Editor.
			foreach ( Store::warnings( $s, ! $can ) as $warning ) {
				Admin_Ui::notice( 'warning', $warning );
			}
		}
		?>
		<form id="<?php echo esc_attr( Admin_Ui::FORM_ID ); ?>" method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<input type="hidden" name="action" value="<?php echo esc_attr( self::ACTION_SAVE ); ?>" />
			<input type="hidden" name="id" value="<?php echo esc_attr( (string) $s['id'] ); ?>" />
			<?php wp_nonce_field( self::ACTION_SAVE ); ?>

			<?php Admin_Ui::card_start( 'mbaio-snip-basics', __( 'Snippet', 'mediabees-all-in-one' ) ); ?>
				<?php
				Admin_Ui::text_field(
					array(
						'id'          => 'mbaio-snip-title',
						'name'        => 'snippet[title]',
						'label'       => __( 'Titel', 'mediabees-all-in-one' ),
						'description' => __( 'Nur für euch sichtbar, z. B. „Google Tag Manager“.', 'mediabees-all-in-one' ),
						'value'       => (string) $s['title'],
						'attrs'       => array_merge( array( 'maxlength' => 150 ), $can ? array() : array( 'disabled' => 'disabled' ) ),
					)
				);
				Admin_Ui::text_field(
					array(
						'id'          => 'mbaio-snip-note',
						'name'        => 'snippet[note]',
						'label'       => __( 'Notiz', 'mediabees-all-in-one' ),
						'description' => __( 'Optional: wofür das Snippet ist, wer es braucht.', 'mediabees-all-in-one' ),
						'value'       => (string) $s['note'],
						'attrs'       => array_merge( array( 'maxlength' => 500 ), $can ? array() : array( 'disabled' => 'disabled' ) ),
					)
				);
				Admin_Ui::toggle(
					array(
						'id'          => 'mbaio-snip-active',
						'name'        => 'snippet[active]',
						'label'       => __( 'Aktiv', 'mediabees-all-in-one' ),
						'description' => __( 'Nur aktive Snippets erscheinen auf der Website. Neue Snippets sind zunächst aus – erst einschalten, wenn der Code geprüft ist.', 'mediabees-all-in-one' ),
						'checked'     => ! empty( $s['active'] ),
					)
				);
				?>
			<?php Admin_Ui::card_end(); ?>

			<?php Admin_Ui::card_start( 'mbaio-snip-codecard', __( 'Code', 'mediabees-all-in-one' ) ); ?>
				<fieldset class="mbaio-field">
					<legend class="mbaio-setting__label"><?php esc_html_e( 'Art', 'mediabees-all-in-one' ); ?></legend>
					<p class="mbaio-setting__desc"><?php esc_html_e( 'Bei JavaScript und CSS werden <script> bzw. <style> automatisch ergänzt, falls sie fehlen. Bei HTML wird der Code genau so ausgegeben, wie er hier steht.', 'mediabees-all-in-one' ); ?></p>
					<div class="mbaio-choices">
						<?php foreach ( $labels['type'] as $value => $label ) : ?>
							<span class="mbaio-choice">
								<input type="radio" id="mbaio-snip-type-<?php echo esc_attr( $value ); ?>" name="snippet[type]" value="<?php echo esc_attr( $value ); ?>" <?php checked( $s['type'], $value ); ?> <?php disabled( ! $can ); ?> />
								<label for="mbaio-snip-type-<?php echo esc_attr( $value ); ?>"><?php echo esc_html( $label ); ?></label>
							</span>
						<?php endforeach; ?>
					</div>
				</fieldset>
				<div class="mbaio-snip-code">
					<label class="mbaio-setting__label" for="mbaio-snip-code"><?php esc_html_e( 'Code', 'mediabees-all-in-one' ); ?></label>
					<p class="mbaio-setting__desc" id="mbaio-snip-code-desc"><?php esc_html_e( 'Tastatur: Im Editor fügt die Tab-Taste einen Einzug ein. Zum Verlassen erst Esc, dann Tab drücken.', 'mediabees-all-in-one' ); ?></p>
					<textarea id="mbaio-snip-code" class="mbaio-snip-textarea" name="snippet[code]" rows="14" spellcheck="false" aria-describedby="mbaio-snip-code-desc" <?php disabled( ! $can ); ?>><?php echo esc_textarea( (string) $s['code'] ); ?></textarea>
					<div class="mbaio-notice mbaio-notice--warning mbaio-snip-warn" id="mbaio-snip-headwarn" role="status" hidden><span class="dashicons dashicons-warning" aria-hidden="true"></span><p></p></div>
				</div>
			<?php Admin_Ui::card_end(); ?>

			<?php Admin_Ui::card_start( 'mbaio-snip-place', __( 'Position', 'mediabees-all-in-one' ) ); ?>
				<fieldset class="mbaio-field">
					<legend class="mbaio-setting__label"><?php esc_html_e( 'Wo im Seitenquelltext?', 'mediabees-all-in-one' ); ?></legend>
					<div class="mbaio-snip-options">
						<?php
						self::option( 'location', 'head', $s['location'], $labels['location']['head'], __( 'Für Tracking-Codes, Meta-Tags, Schriften und CSS. Nur unsichtbare Elemente.', 'mediabees-all-in-one' ), ! $can );
						self::option( 'location', 'body_open', $s['location'], $labels['location']['body_open'], __( 'Direkt nach dem öffnenden <body> – z. B. der <noscript>-Teil des Google Tag Managers.', 'mediabees-all-in-one' ), ! $can );
						self::option( 'location', 'footer', $s['location'], $labels['location']['footer'], __( 'Vor dem schließenden </body> – z. B. Chat-Widgets und Skripte, die nicht sofort nötig sind.', 'mediabees-all-in-one' ), ! $can );
						?>
					</div>
				</fieldset>
				<div class="mbaio-setting mbaio-setting--field">
					<div class="mbaio-setting__text">
						<label class="mbaio-setting__label" for="mbaio-snip-order"><?php esc_html_e( 'Reihenfolge', 'mediabees-all-in-one' ); ?></label>
						<p class="mbaio-setting__desc" id="mbaio-snip-order-desc"><?php esc_html_e( 'Mehrere Snippets an derselben Stelle: kleinere Zahl zuerst (0 bis 999).', 'mediabees-all-in-one' ); ?></p>
					</div>
					<span class="mbaio-snip-order">
						<input type="number" id="mbaio-snip-order" name="snippet[order]" value="<?php echo esc_attr( (string) $s['order'] ); ?>" min="0" max="999" step="1" inputmode="numeric" aria-describedby="mbaio-snip-order-desc" <?php disabled( ! $can ); ?> />
					</span>
				</div>
			<?php Admin_Ui::card_end(); ?>

			<?php Admin_Ui::card_start( 'mbaio-snip-pages', __( 'Seiten', 'mediabees-all-in-one' ) ); ?>
				<fieldset class="mbaio-field">
					<legend class="mbaio-setting__label"><?php esc_html_e( 'Wo soll das Snippet erscheinen?', 'mediabees-all-in-one' ); ?></legend>
					<div class="mbaio-snip-options">
						<?php
						self::option( 'scope', 'all', $s['scope'], $labels['scope']['all'], __( 'Global – inklusive Archiven, Suche und Fehlerseite.', 'mediabees-all-in-one' ), ! $can );
						self::option( 'scope', 'front', $s['scope'], $labels['scope']['front'], '', ! $can );
						self::option( 'scope', 'include', $s['scope'], $labels['scope']['include'], __( 'Seiten, Beiträge oder andere Inhalte unten auswählen.', 'mediabees-all-in-one' ), ! $can );
						self::option( 'scope', 'exclude', $s['scope'], $labels['scope']['exclude'], __( 'Global, aber nicht auf den unten ausgewählten Inhalten.', 'mediabees-all-in-one' ), ! $can );
						?>
					</div>
				</fieldset>
				<div class="mbaio-snip-picker" id="mbaio-snip-picker" <?php echo in_array( $s['scope'], array( 'include', 'exclude' ), true ) ? '' : 'hidden'; ?>>
					<label class="mbaio-setting__label" for="mbaio-snip-q"><?php esc_html_e( 'Seiten suchen und hinzufügen', 'mediabees-all-in-one' ); ?></label>
					<p class="mbaio-setting__desc" id="mbaio-snip-q-desc"><?php esc_html_e( 'Titel eingeben (oder die ID). Ohne Eingabe erscheinen die zuletzt bearbeiteten Inhalte.', 'mediabees-all-in-one' ); ?></p>
					<div class="mbaio-snip-search">
						<input type="search" id="mbaio-snip-q" autocomplete="off" aria-describedby="mbaio-snip-q-desc" aria-controls="mbaio-snip-results" <?php disabled( ! $can ); ?> />
					</div>
					<ul class="mbaio-snip-results" id="mbaio-snip-results" aria-label="<?php esc_attr_e( 'Suchergebnisse', 'mediabees-all-in-one' ); ?>"></ul>
					<p class="screen-reader-text" id="mbaio-snip-status" role="status" aria-live="polite"></p>
					<h3 class="mbaio-setting__label" style="margin:16px 0 0"><?php esc_html_e( 'Ausgewählt', 'mediabees-all-in-one' ); ?></h3>
					<ul class="mbaio-snip-chips" id="mbaio-snip-chips">
						<?php foreach ( $s['posts'] as $post_id ) : ?>
							<?php
							$item  = self::describe( (int) $post_id );
							$title = $item ? $item['title'] : sprintf( /* translators: %d: ID */ __( 'Gelöschter Inhalt (ID %d)', 'mediabees-all-in-one' ), $post_id );
							?>
							<li class="mbaio-snip-chip" data-id="<?php echo esc_attr( (string) $post_id ); ?>">
								<input type="hidden" name="snippet[posts][]" value="<?php echo esc_attr( (string) $post_id ); ?>" />
								<span><?php echo esc_html( $title ); ?></span>
								<?php if ( $item ) : ?>
									<span class="mbaio-snip-meta"><?php echo esc_html( $item['meta'] ); ?></span>
								<?php endif; ?>
								<button type="button" aria-label="<?php echo esc_attr( sprintf( /* translators: %s: Titel */ __( '„%s“ entfernen', 'mediabees-all-in-one' ), $title ) ); ?>"><span class="dashicons dashicons-no-alt" aria-hidden="true"></span></button>
							</li>
						<?php endforeach; ?>
					</ul>
					<p class="mbaio-snip-empty" id="mbaio-snip-none" <?php echo $s['posts'] ? 'hidden' : ''; ?>><?php esc_html_e( 'Noch keine Seite ausgewählt.', 'mediabees-all-in-one' ); ?></p>
				</div>
			<?php Admin_Ui::card_end(); ?>
		</form>
		<?php
		Admin_Ui::page_end();
	}
}
