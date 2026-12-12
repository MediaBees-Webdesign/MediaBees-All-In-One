<?php
/**
 * SEO-Übersicht: alle Seiten und Beiträge in einer Tabelle. SEO-Titel, Beschreibung und
 * Fokus-Keyword lassen sich direkt bearbeiten und werden sofort gespeichert.
 *
 * @package MediaBees\AIO
 */

namespace MediaBees\AIO\Modules\Seo;

use MediaBees\AIO\Admin_Dashboard;
use MediaBees\AIO\Admin_Ui;
use WP_Post;
use WP_Query;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * SEO-Übersicht.
 */
final class Overview_Page {

	/**
	 * Seiten-Slug.
	 */
	public const SLUG = 'mbaio-seo-overview';

	/**
	 * AJAX-Aktion „Feld speichern“.
	 */
	public const AJAX_SAVE = 'mbaio_seo_overview_save';

	/**
	 * Einträge pro Seite.
	 */
	private const PER_PAGE = 25;

	/**
	 * Höchstzahl der Einträge, die für die Längen-Filter durchgesehen werden.
	 */
	private const SCAN_LIMIT = 3000;

	/**
	 * Angezeigte Beitragsstatus.
	 */
	private const STATUSES = array( 'publish', 'future', 'draft', 'pending', 'private' );

	/**
	 * Bearbeitbare Felder.
	 */
	private const FIELDS = array( 'title', 'description', 'keyword' );

	/**
	 * Hooks registrieren.
	 */
	public function register(): void {
		add_action( 'admin_menu', array( $this, 'add_page' ), 20 );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue' ), 20 );
		add_action( 'wp_ajax_' . self::AJAX_SAVE, array( $this, 'ajax_save' ) );
	}

	/**
	 * Untermenüpunkt (versteckt, erreichbar über das SEO-Modul).
	 */
	public function add_page(): void {
		add_submenu_page(
			Admin_Dashboard::HIDDEN_PARENT,
			__( 'SEO-Übersicht – MB All-In-One', 'mediabees-all-in-one' ),
			__( 'SEO-Übersicht', 'mediabees-all-in-one' ),
			Admin_Dashboard::CAPABILITY,
			self::SLUG,
			array( $this, 'render' )
		);
	}

	/**
	 * Adresse der Seite.
	 *
	 * @param array<string, string|int> $args Parameter.
	 */
	public static function url( array $args = array() ): string {
		return add_query_arg( array_merge( array( 'page' => self::SLUG ), $args ), admin_url( Admin_Dashboard::HIDDEN_PARENT ) );
	}

	/**
	 * Umschalter zwischen „Einstellungen“ und „SEO-Übersicht“.
	 *
	 * @param string $current Aktueller Seiten-Slug.
	 */
	public static function subnav( string $current ): void {
		$items = array(
			Settings_Page::SLUG => array( __( 'Einstellungen', 'mediabees-all-in-one' ), Admin_Dashboard::page_url( Settings_Page::SLUG ) ),
			self::SLUG          => array( __( 'SEO-Übersicht', 'mediabees-all-in-one' ), self::url() ),
		);
		?>
		<nav class="mbaio-subnav" aria-label="<?php esc_attr_e( 'Bereiche des SEO-Moduls', 'mediabees-all-in-one' ); ?>">
			<?php foreach ( $items as $slug => $item ) : ?>
				<a class="mbaio-subnav__link" href="<?php echo esc_url( $item[1] ); ?>" <?php echo $slug === $current ? 'aria-current="page"' : ''; ?>><?php echo esc_html( $item[0] ); ?></a>
			<?php endforeach; ?>
		</nav>
		<?php
	}

	/**
	 * Skript nur auf dieser Seite.
	 */
	public function enqueue(): void {
		$page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Nur Lesen.
		if ( self::SLUG !== $page ) {
			return;
		}
		wp_enqueue_script( 'mbaio-seo-overview', MBAIO_URL . 'modules/seo/assets/seo-overview.js', array(), MBAIO_VERSION, true );
		wp_localize_script(
			'mbaio-seo-overview',
			'mbaioSeoOverview',
			array(
				'ajaxUrl' => admin_url( 'admin-ajax.php' ),
				'action'  => self::AJAX_SAVE,
				'nonce'   => wp_create_nonce( self::AJAX_SAVE ),
				'i18n'    => array(
					'saving'  => __( 'Speichert …', 'mediabees-all-in-one' ),
					'saved'   => __( 'Gespeichert', 'mediabees-all-in-one' ),
					'failed'  => __( 'Nicht gespeichert', 'mediabees-all-in-one' ),
					'unsaved' => __( 'Es gibt noch nicht gespeicherte Änderungen.', 'mediabees-all-in-one' ),
					'chars'   => __( '%d Zeichen', 'mediabees-all-in-one' ),
					'auto'    => __( 'automatisch', 'mediabees-all-in-one' ),
					'states'  => self::state_labels(),
				),
			)
		);
	}

	/* ---------------------------------------------------------------------
	 * Längenprüfung (wie in der Analyse der SEO-Box)
	 * ------------------------------------------------------------------- */

	/**
	 * Bezeichnungen der Längen-Bewertung.
	 *
	 * @return array<string, string>
	 */
	private static function state_labels(): array {
		return array(
			'good'      => __( 'passt', 'mediabees-all-in-one' ),
			'short'     => __( 'etwas kurz', 'mediabees-all-in-one' ),
			'too_short' => __( 'zu kurz', 'mediabees-all-in-one' ),
			'long'      => __( 'etwas lang', 'mediabees-all-in-one' ),
			'too_long'  => __( 'zu lang', 'mediabees-all-in-one' ),
			'missing'   => __( 'fehlt', 'mediabees-all-in-one' ),
		);
	}

	/**
	 * Bewertung einer Länge: Titel 30–60 Zeichen, Beschreibung 120–160 Zeichen.
	 *
	 * @param string $field title oder description.
	 * @param int    $len   Zeichenzahl.
	 * @return string good|short|too_short|long|too_long|missing
	 */
	public static function length_state( string $field, int $len ): string {
		if ( 0 === $len ) {
			return 'missing';
		}
		$limits = 'title' === $field ? array( 20, 30, 60, 70 ) : array( 70, 120, 160, 200 );
		if ( $len < $limits[0] ) {
			return 'too_short';
		}
		if ( $len < $limits[1] ) {
			return 'short';
		}
		if ( $len <= $limits[2] ) {
			return 'good';
		}
		return $len <= $limits[3] ? 'long' : 'too_long';
	}

	/**
	 * Ampelfarbe einer Bewertung.
	 *
	 * @param string $state Bewertung.
	 */
	private static function tone( string $state ): string {
		if ( 'good' === $state ) {
			return 'good';
		}
		return in_array( $state, array( 'short', 'long' ), true ) ? 'ok' : 'bad';
	}

	/* ---------------------------------------------------------------------
	 * Daten
	 * ------------------------------------------------------------------- */

	/**
	 * Filter.
	 *
	 * @return array<string, string>
	 */
	private static function filters(): array {
		return array(
			''             => __( 'Alle', 'mediabees-all-in-one' ),
			'no_seo'       => __( 'Ohne Beschreibung oder Fokus-Keyword', 'mediabees-all-in-one' ),
			'no_title'     => __( 'Ohne eigenen SEO-Titel', 'mediabees-all-in-one' ),
			'no_desc'      => __( 'Ohne eigene Beschreibung', 'mediabees-all-in-one' ),
			'no_keyword'   => __( 'Ohne Fokus-Keyword', 'mediabees-all-in-one' ),
			'title_length' => __( 'Titel zu kurz oder zu lang', 'mediabees-all-in-one' ),
			'desc_length'  => __( 'Beschreibung zu kurz oder zu lang', 'mediabees-all-in-one' ),
			'noindex'      => __( 'Auf „noindex“ gesetzt', 'mediabees-all-in-one' ),
		);
	}

	/**
	 * Inhaltstypen mit Beschriftung.
	 *
	 * @return array<string, string>
	 */
	private static function types(): array {
		return Meta::type_labels();
	}

	/**
	 * Spaltenüberschrift für einen Eintrag des Inhaltstyps (Einzahl).
	 *
	 * @param string $type Inhaltstyp.
	 */
	private static function singular( string $type ): string {
		if ( 'page' === $type ) {
			return __( 'Seite', 'mediabees-all-in-one' );
		}
		if ( 'post' === $type ) {
			return __( 'Beitrag', 'mediabees-all-in-one' );
		}
		$object = get_post_type_object( $type );
		return $object ? (string) $object->labels->singular_name : $type;
	}

	/**
	 * Anzahl der Einträge eines Inhaltstyps.
	 *
	 * @param string $type Inhaltstyp.
	 */
	private static function count_type( string $type ): int {
		$counts = wp_count_posts( $type );
		$total  = 0;
		foreach ( self::STATUSES as $status ) {
			$total += isset( $counts->$status ) ? (int) $counts->$status : 0;
		}
		return $total;
	}

	/**
	 * Einträge für Tabelle und Seitennavigation.
	 *
	 * @param string $type   Inhaltstyp.
	 * @param string $search Suchbegriff (Titel).
	 * @param string $filter Filter.
	 * @param int    $page   Seite.
	 * @return array{posts: WP_Post[], total: int, capped: bool}
	 */
	private static function query( string $type, string $search, string $filter, int $page ): array {
		$args = array(
			'post_type'              => $type,
			'post_status'            => self::STATUSES,
			'orderby'                => is_post_type_hierarchical( $type ) ? array(
				'menu_order' => 'ASC',
				'title'      => 'ASC',
			) : array( 'date' => 'DESC' ),
			'ignore_sticky_posts'    => true,
			'update_post_term_cache' => false,
			'suppress_filters'       => false,
		);
		if ( '' !== $search ) {
			$args['s']              = $search;
			$args['search_columns'] = array( 'post_title' );
		}

		$meta = array(
			'no_title'   => array( Meta::TITLE, 'NOT EXISTS' ),
			'no_desc'    => array( Meta::DESCRIPTION, 'NOT EXISTS' ),
			'no_keyword' => array( Meta::KEYWORDS, 'NOT EXISTS' ),
			'noindex'    => array( Meta::NOINDEX, 'EXISTS' ),
		);
		if ( 'no_seo' === $filter ) {
			$args['meta_query'] = array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- Nur im Backend, mit Seitennavigation.
				'relation' => 'OR',
				array(
					'key'     => Meta::DESCRIPTION,
					'compare' => 'NOT EXISTS',
				),
				array(
					'key'     => Meta::KEYWORDS,
					'compare' => 'NOT EXISTS',
				),
			);
		} elseif ( isset( $meta[ $filter ] ) ) {
			$args['meta_query'] = array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- Nur im Backend, mit Seitennavigation.
				array(
					'key'     => $meta[ $filter ][0],
					'compare' => $meta[ $filter ][1],
				),
			);
		}

		if ( 'title_length' !== $filter && 'desc_length' !== $filter ) {
			$args['posts_per_page'] = self::PER_PAGE;
			$args['paged']          = $page;
			$query                  = new WP_Query( $args );
			return array(
				'posts'  => array_values( array_filter( $query->posts, static fn( $p ) => $p instanceof WP_Post ) ),
				'total'  => (int) $query->found_posts,
				'capped' => false,
			);
		}

		// Die Länge hängt am automatischen Titel bzw. an der eigenen Beschreibung – das
		// lässt sich nicht in SQL prüfen, darum hier in Paketen durchsehen.
		$args['posts_per_page'] = self::SCAN_LIMIT;
		$args['fields']         = 'ids';
		$args['no_found_rows']  = true;
		if ( 'desc_length' === $filter ) {
			$args['meta_query'] = array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- Nur im Backend.
				array(
					'key'     => Meta::DESCRIPTION,
					'compare' => 'EXISTS',
				),
			);
		}
		$ids     = array_map( 'intval', ( new WP_Query( $args ) )->posts );
		$capped  = count( $ids ) >= self::SCAN_LIMIT;
		$matches = array();
		foreach ( array_chunk( $ids, 200 ) as $chunk ) {
			_prime_post_caches( $chunk, false, true );
			foreach ( $chunk as $id ) {
				$post = get_post( $id );
				if ( ! $post instanceof WP_Post ) {
					continue;
				}
				if ( 'title_length' === $filter ) {
					$len = mb_strlen( Meta::effective_title( $post ), 'UTF-8' );
					$bad = 'good' !== self::length_state( 'title', $len );
				} else {
					$len = mb_strlen( Meta::get_description( $id ), 'UTF-8' );
					$bad = $len > 0 && 'good' !== self::length_state( 'description', $len );
				}
				if ( $bad ) {
					$matches[] = $id;
				}
			}
		}
		$total = count( $matches );
		$slice = array_slice( $matches, ( $page - 1 ) * self::PER_PAGE, self::PER_PAGE );
		$posts = array();
		foreach ( $slice as $id ) {
			$post = get_post( $id );
			if ( $post instanceof WP_Post ) {
				$posts[] = $post;
			}
		}
		return array(
			'posts'  => $posts,
			'total'  => $total,
			'capped' => $capped,
		);
	}

	/* ---------------------------------------------------------------------
	 * Seite
	 * ------------------------------------------------------------------- */

	/**
	 * Seite ausgeben.
	 */
	public function render(): void {
		if ( ! current_user_can( Admin_Dashboard::CAPABILITY ) ) {
			wp_die( esc_html__( 'Du hast keine Berechtigung für diese Seite.', 'mediabees-all-in-one' ), 403 );
		}
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Nur Lesen (Filter und Seitenzahl).
		$type   = isset( $_GET['type'] ) ? sanitize_key( wp_unslash( $_GET['type'] ) ) : 'page';
		$search = isset( $_GET['q'] ) ? sanitize_text_field( wp_unslash( $_GET['q'] ) ) : '';
		$filter = isset( $_GET['show'] ) ? sanitize_key( wp_unslash( $_GET['show'] ) ) : '';
		$page   = isset( $_GET['paged'] ) ? max( 1, absint( $_GET['paged'] ) ) : 1;
		// phpcs:enable
		$types   = self::types();
		$type    = isset( $types[ $type ] ) ? $type : 'page';
		$filters = self::filters();
		$filter  = isset( $filters[ $filter ] ) ? $filter : '';
		$search  = mb_substr( $search, 0, 100 );

		Admin_Ui::page_start(
			__( 'SEO-Übersicht', 'mediabees-all-in-one' ),
			__( 'Alle Seiten, Beiträge und weiteren Inhaltstypen auf einen Blick. SEO-Titel, Beschreibung und Fokus-Keyword lassen sich direkt hier ändern – gespeichert wird sofort, sobald du ein Feld verlässt. Leere Felder zeigen grau, was Google automatisch bekommt.', 'mediabees-all-in-one' ),
			false
		);
		self::subnav( self::SLUG );

		$conflict = Conflict_Detector::message();
		if ( $conflict ) {
			Admin_Ui::notice( 'warning', $conflict );
		}

		$data = self::query( $type, $search, $filter, $page );

		Admin_Ui::card_start( 'mbaio-sov', __( 'SEO-Angaben', 'mediabees-all-in-one' ) );
		?>
		<nav class="mbaio-sov-tabs" aria-label="<?php esc_attr_e( 'Inhaltstyp', 'mediabees-all-in-one' ); ?>">
			<?php foreach ( $types as $key => $label ) : ?>
				<a class="mbaio-sov-tabs__link" href="<?php echo esc_url( self::url( array( 'type' => $key ) ) ); ?>" <?php echo $key === $type ? 'aria-current="page"' : ''; ?>>
					<?php echo esc_html( $label ); ?>
					<span class="mbaio-sov-tabs__count"><?php echo esc_html( number_format_i18n( self::count_type( $key ) ) ); ?></span>
				</a>
			<?php endforeach; ?>
		</nav>

		<form class="mbaio-table-search mbaio-sov-filter" method="get" action="<?php echo esc_url( admin_url( Admin_Dashboard::HIDDEN_PARENT ) ); ?>" role="search">
			<input type="hidden" name="page" value="<?php echo esc_attr( self::SLUG ); ?>" />
			<input type="hidden" name="type" value="<?php echo esc_attr( $type ); ?>" />
			<label class="screen-reader-text" for="mbaio-sov-q"><?php esc_html_e( 'Nach Titel suchen', 'mediabees-all-in-one' ); ?></label>
			<input type="search" id="mbaio-sov-q" name="q" value="<?php echo esc_attr( $search ); ?>" maxlength="100" placeholder="<?php esc_attr_e( 'Titel suchen …', 'mediabees-all-in-one' ); ?>" />
			<label class="screen-reader-text" for="mbaio-sov-show"><?php esc_html_e( 'Anzeigen', 'mediabees-all-in-one' ); ?></label>
			<select id="mbaio-sov-show" class="mbaio-select" name="show">
				<?php foreach ( $filters as $key => $label ) : ?>
					<option value="<?php echo esc_attr( $key ); ?>" <?php selected( $filter, $key ); ?>><?php echo esc_html( $label ); ?></option>
				<?php endforeach; ?>
			</select>
			<button type="submit" class="button mbaio-button-ghost"><?php esc_html_e( 'Anzeigen', 'mediabees-all-in-one' ); ?></button>
			<?php if ( '' !== $search || '' !== $filter ) : ?>
				<a class="mbaio-link" href="<?php echo esc_url( self::url( array( 'type' => $type ) ) ); ?>"><?php esc_html_e( 'Zurücksetzen', 'mediabees-all-in-one' ); ?></a>
			<?php endif; ?>
		</form>

		<?php if ( ! $data['posts'] ) : ?>
			<p class="mbaio-card__desc" role="status">
				<?php echo esc_html( ( '' !== $search || '' !== $filter ) ? __( 'Keine passenden Einträge gefunden.', 'mediabees-all-in-one' ) : __( 'Noch keine Einträge vorhanden.', 'mediabees-all-in-one' ) ); ?>
			</p>
		<?php else : ?>
			<p class="mbaio-sov-total" role="status">
				<?php
				/* translators: %s: Anzahl */
				echo esc_html( sprintf( _n( '%s Eintrag', '%s Einträge', $data['total'], 'mediabees-all-in-one' ), number_format_i18n( $data['total'] ) ) );
				?>
			</p>
			<div class="mbaio-table-wrap">
				<table class="mbaio-table mbaio-sov-table">
					<caption class="screen-reader-text"><?php echo esc_html( sprintf( /* translators: %s: Seiten/Beiträge */ __( 'SEO-Angaben: %s', 'mediabees-all-in-one' ), $types[ $type ] ) ); ?></caption>
					<thead>
						<tr>
							<th scope="col" class="mbaio-sov-col-page"><?php echo esc_html( self::singular( $type ) ); ?></th>
							<th scope="col" class="mbaio-sov-col-title"><?php esc_html_e( 'SEO-Titel', 'mediabees-all-in-one' ); ?></th>
							<th scope="col" class="mbaio-sov-col-desc"><?php esc_html_e( 'Beschreibung', 'mediabees-all-in-one' ); ?></th>
							<th scope="col" class="mbaio-sov-col-kw"><?php esc_html_e( 'Fokus-Keyword', 'mediabees-all-in-one' ); ?></th>
						</tr>
					</thead>
					<tbody>
						<?php
						foreach ( $data['posts'] as $post ) {
							$this->render_row( $post );
						}
						?>
					</tbody>
				</table>
			</div>
			<?php if ( $data['capped'] ) : ?>
				<?php /* translators: %s: Anzahl */ ?>
				<p class="mbaio-card__desc"><?php echo esc_html( sprintf( __( 'Für diesen Filter wurden die ersten %s Einträge durchgesehen.', 'mediabees-all-in-one' ), number_format_i18n( self::SCAN_LIMIT ) ) ); ?></p>
			<?php endif; ?>
			<?php
			self::pagination(
				$data['total'],
				$page,
				array(
					'type' => $type,
					'q'    => $search,
					'show' => $filter,
				)
			);
		endif;
		Admin_Ui::card_end();
		Admin_Ui::page_end();
	}

	/**
	 * Eine Tabellenzeile.
	 *
	 * @param WP_Post $post Beitrag.
	 */
	private function render_row( WP_Post $post ): void {
		$id       = (int) $post->ID;
		$name     = trim( wp_strip_all_tags( html_entity_decode( (string) $post->post_title, ENT_QUOTES | ENT_HTML5, 'UTF-8' ) ) );
		$name     = '' !== $name ? $name : __( '(ohne Titel)', 'mediabees-all-in-one' );
		$title    = Meta::get_title( $id );
		$desc     = Meta::get_description( $id );
		$keywords = Meta::get_keywords( $id );
		$auto_t   = Meta::fallback_title( $post );
		$auto_d   = post_password_required( $post ) ? '' : Meta::fallback_description( $post );
		$score    = (string) get_post_meta( $id, Meta::SCORE, true );
		$score    = '' !== $score ? $score : Analysis::NONE;
		$status   = get_post_status_object( (string) $post->post_status );
		$edit     = get_edit_post_link( $id, 'raw' );
		$view     = 'publish' === $post->post_status ? get_permalink( $post ) : get_preview_post_link( $post );
		$new_tab  = __( '(öffnet in neuem Tab)', 'mediabees-all-in-one' );
		$base     = 'mbaio-sov-' . $id;
		?>
		<tr data-mbaio-sov-row="<?php echo esc_attr( (string) $id ); ?>">
			<th scope="row" class="mbaio-sov-page">
				<span class="mbaio-sov-page__name" id="<?php echo esc_attr( $base ); ?>-name"><?php echo esc_html( $name ); ?></span>
				<span class="mbaio-sov-page__meta">
					<?php if ( Meta::is_front_page( $post ) ) : ?>
						<span class="mbaio-sov-tag"><?php esc_html_e( 'Startseite', 'mediabees-all-in-one' ); ?></span>
					<?php endif; ?>
					<?php if ( 'publish' !== $post->post_status && $status ) : ?>
						<span class="mbaio-sov-tag"><?php echo esc_html( (string) $status->label ); ?></span>
					<?php endif; ?>
					<?php if ( Meta::get_flag( $id, Meta::NOINDEX ) ) : ?>
						<span class="mbaio-sov-tag mbaio-sov-tag--warn"><?php esc_html_e( 'noindex', 'mediabees-all-in-one' ); ?></span>
					<?php endif; ?>
				</span>
				<span class="mbaio-sov-page__links">
					<?php if ( $edit ) : ?>
						<a class="mbaio-link" href="<?php echo esc_url( $edit ); ?>"><?php esc_html_e( 'Bearbeiten', 'mediabees-all-in-one' ); ?><span class="screen-reader-text">: <?php echo esc_html( $name ); ?></span></a>
					<?php endif; ?>
					<?php if ( $view ) : ?>
						<a class="mbaio-link" href="<?php echo esc_url( $view ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'Ansehen', 'mediabees-all-in-one' ); ?><span class="screen-reader-text">: <?php echo esc_html( $name . ' ' . $new_tab ); ?></span></a>
					<?php endif; ?>
				</span>
				<span class="mbaio-sov-saved" id="<?php echo esc_attr( $base ); ?>-status" role="status" aria-live="polite"></span>
			</th>
			<td data-label="<?php esc_attr_e( 'SEO-Titel', 'mediabees-all-in-one' ); ?>">
				<label class="screen-reader-text" for="<?php echo esc_attr( $base ); ?>-title"><?php echo esc_html( sprintf( /* translators: %s: Seitentitel */ __( 'SEO-Titel für „%s“', 'mediabees-all-in-one' ), $name ) ); ?></label>
				<input type="text" id="<?php echo esc_attr( $base ); ?>-title" class="mbaio-sov-input" value="<?php echo esc_attr( $title ); ?>" placeholder="<?php echo esc_attr( $auto_t ); ?>" maxlength="<?php echo esc_attr( (string) Meta::MAX_TITLE_LENGTH ); ?>" data-mbaio-sov="title" data-id="<?php echo esc_attr( (string) $id ); ?>" aria-describedby="<?php echo esc_attr( $base ); ?>-title-count" autocomplete="off" />
				<?php self::counter( $base . '-title-count', 'title', $title, $auto_t ); ?>
			</td>
			<td data-label="<?php esc_attr_e( 'Beschreibung', 'mediabees-all-in-one' ); ?>">
				<label class="screen-reader-text" for="<?php echo esc_attr( $base ); ?>-desc"><?php echo esc_html( sprintf( /* translators: %s: Seitentitel */ __( 'Beschreibung für „%s“', 'mediabees-all-in-one' ), $name ) ); ?></label>
				<textarea id="<?php echo esc_attr( $base ); ?>-desc" class="mbaio-sov-input mbaio-sov-input--desc" rows="3" placeholder="<?php echo esc_attr( $auto_d ); ?>" maxlength="<?php echo esc_attr( (string) Meta::MAX_DESC_LENGTH ); ?>" data-mbaio-sov="description" data-id="<?php echo esc_attr( (string) $id ); ?>" aria-describedby="<?php echo esc_attr( $base ); ?>-desc-count"><?php echo esc_textarea( $desc ); ?></textarea>
				<?php self::counter( $base . '-desc-count', 'description', $desc, $auto_d ); ?>
			</td>
			<td data-label="<?php esc_attr_e( 'Fokus-Keyword', 'mediabees-all-in-one' ); ?>">
				<label class="screen-reader-text" for="<?php echo esc_attr( $base ); ?>-kw"><?php echo esc_html( sprintf( /* translators: %s: Seitentitel */ __( 'Fokus-Keyword für „%s“', 'mediabees-all-in-one' ), $name ) ); ?></label>
				<input type="text" id="<?php echo esc_attr( $base ); ?>-kw" class="mbaio-sov-input" value="<?php echo esc_attr( $keywords[0] ?? '' ); ?>" maxlength="<?php echo esc_attr( (string) Meta::MAX_KEYWORD_LENGTH ); ?>" data-mbaio-sov="keyword" data-id="<?php echo esc_attr( (string) $id ); ?>" aria-describedby="<?php echo esc_attr( $base ); ?>-kw-more" autocomplete="off" />
				<span class="mbaio-sov-more" id="<?php echo esc_attr( $base ); ?>-kw-more"><?php echo esc_html( self::more_keywords( count( $keywords ) ) ); ?></span>
				<span class="mbaio-sov-score" data-mbaio-sov-score><?php echo Analysis_View::badge( $score ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- badge() maskiert. ?></span>
			</td>
		</tr>
		<?php
	}

	/**
	 * Hinweis auf weitere Keywords (nur in der SEO-Box bearbeitbar).
	 *
	 * @param int $count Anzahl aller Keywords.
	 */
	private static function more_keywords( int $count ): string {
		if ( $count < 2 ) {
			return '';
		}
		/* translators: %d: Anzahl */
		return sprintf( _n( '+ %d weiteres in der SEO-Box', '+ %d weitere in der SEO-Box', $count - 1, 'mediabees-all-in-one' ), $count - 1 );
	}

	/**
	 * Zeichenzähler mit Bewertung (Text und Farbe).
	 *
	 * @param string $id     ID.
	 * @param string $field  title oder description.
	 * @param string $value  Eigener Wert.
	 * @param string $auto   Automatischer Wert.
	 */
	private static function counter( string $id, string $field, string $value, string $auto ): void {
		$own   = '' !== $value;
		$text  = $own ? $value : $auto;
		$len   = mb_strlen( $text, 'UTF-8' );
		$state = self::length_state( $field, $len );
		$tone  = self::tone( $state );
		// Eine automatische Beschreibung ist nie „gut“ – eine eigene ist besser (wie in der Analyse).
		if ( ! $own && 'description' === $field && $len > 0 ) {
			$tone = 'ok';
		}
		$labels = self::state_labels();
		$parts  = array();
		if ( $len > 0 ) {
			/* translators: %d: Zeichenzahl */
			$parts[] = sprintf( __( '%d Zeichen', 'mediabees-all-in-one' ), $len );
		}
		if ( ! $own && $len > 0 ) {
			$parts[] = __( 'automatisch', 'mediabees-all-in-one' );
		}
		$parts[] = $labels[ $state ];
		?>
		<span class="mbaio-sov-count mbaio-sov-count--<?php echo esc_attr( $tone ); ?>" id="<?php echo esc_attr( $id ); ?>" data-auto-length="<?php echo esc_attr( (string) mb_strlen( $auto, 'UTF-8' ) ); ?>">
			<span class="mbaio-sov-count__dot" aria-hidden="true"></span><span class="mbaio-sov-count__text"><?php echo esc_html( implode( ' · ', $parts ) ); ?></span>
		</span>
		<?php
	}

	/**
	 * Seitennavigation.
	 *
	 * @param int                   $total Gesamtzahl.
	 * @param int                   $page  Aktuelle Seite.
	 * @param array<string, string> $keep  Weitere Parameter.
	 */
	private static function pagination( int $total, int $page, array $keep ): void {
		$pages = (int) ceil( $total / self::PER_PAGE );
		if ( $pages <= 1 ) {
			return;
		}
		$keep = array_filter( $keep, 'strlen' );
		?>
		<nav class="mbaio-pagination mbaio-table-footer" aria-label="<?php esc_attr_e( 'Seiten der SEO-Übersicht', 'mediabees-all-in-one' ); ?>">
			<?php if ( $page > 1 ) : ?>
				<a class="mbaio-link" href="<?php echo esc_url( self::url( array_merge( $keep, array( 'paged' => $page - 1 ) ) ) ); ?>"><?php esc_html_e( '← Zurück', 'mediabees-all-in-one' ); ?></a>
			<?php endif; ?>
			<span>
				<?php
				/* translators: 1: Seite, 2: Seiten */
				echo esc_html( sprintf( __( 'Seite %1$d von %2$d', 'mediabees-all-in-one' ), $page, $pages ) );
				?>
			</span>
			<?php if ( $page < $pages ) : ?>
				<a class="mbaio-link" href="<?php echo esc_url( self::url( array_merge( $keep, array( 'paged' => $page + 1 ) ) ) ); ?>"><?php esc_html_e( 'Weiter →', 'mediabees-all-in-one' ); ?></a>
			<?php endif; ?>
		</nav>
		<?php
	}

	/* ---------------------------------------------------------------------
	 * Speichern
	 * ------------------------------------------------------------------- */

	/**
	 * Zwischengespeicherte Seite in gängigen Cache-Plugins leeren, damit der neue Titel bzw. die
	 * neue Beschreibung sofort im Quelltext steht. (Beim Speichern im Editor erledigen die
	 * Cache-Plugins das selbst; hier wird nur das SEO-Feld geändert.)
	 *
	 * @param int $id Seiten-ID.
	 */
	private static function purge_page_cache( int $id ): void {
		// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Hooks und Funktionen der Cache-Plugins.
		do_action( 'litespeed_purge_post', $id );
		if ( function_exists( 'rocket_clean_post' ) ) {
			rocket_clean_post( $id );
		}
		if ( function_exists( 'w3tc_flush_post' ) ) {
			w3tc_flush_post( $id );
		}
		if ( function_exists( 'wp_cache_post_change' ) ) {
			wp_cache_post_change( $id );
		}
		if ( function_exists( 'sg_cachepress_purge_cache' ) ) {
			$url = get_permalink( $id );
			if ( is_string( $url ) && '' !== $url ) {
				sg_cachepress_purge_cache( $url );
			}
		}
		if ( function_exists( 'wpfc_clear_post_cache_by_id' ) ) {
			wpfc_clear_post_cache_by_id( $id );
		}
		/**
		 * Eigene Cache-Leerung für eine Seite ergänzen.
		 *
		 * @param int $id Seiten-ID.
		 */
		do_action( 'mbaio_seo_purge_post', $id );
		// phpcs:enable
	}

	/**
	 * Ein Feld speichern (AJAX).
	 */
	public function ajax_save(): void {
		if ( ! check_ajax_referer( self::AJAX_SAVE, 'nonce', false ) ) {
			wp_send_json_error( array( 'message' => __( 'Die Sitzung ist abgelaufen. Bitte die Seite neu laden.', 'mediabees-all-in-one' ) ), 403 );
		}
		if ( ! current_user_can( Admin_Dashboard::CAPABILITY ) ) {
			wp_send_json_error( array( 'message' => __( 'Keine Berechtigung.', 'mediabees-all-in-one' ) ), 403 );
		}
		$id    = isset( $_POST['id'] ) ? absint( $_POST['id'] ) : 0;
		$field = isset( $_POST['field'] ) ? sanitize_key( wp_unslash( $_POST['field'] ) ) : '';
		$raw   = isset( $_POST['value'] ) && is_string( $_POST['value'] ) ? wp_unslash( $_POST['value'] ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Wird je nach Feld unten bereinigt.
		$post  = $id > 0 ? get_post( $id ) : null;

		if ( ! $post instanceof WP_Post || ! Meta::is_supported_type( $post->post_type ) || ! in_array( $field, self::FIELDS, true ) ) {
			wp_send_json_error( array( 'message' => __( 'Ungültige Anfrage.', 'mediabees-all-in-one' ) ), 400 );
		}
		if ( ! current_user_can( 'edit_post', $id ) ) {
			wp_send_json_error( array( 'message' => __( 'Keine Berechtigung für diesen Eintrag.', 'mediabees-all-in-one' ) ), 403 );
		}

		$keywords = Meta::get_keywords( $id );
		if ( 'title' === $field ) {
			$value = Meta::sanitize_title( $raw );
			Meta::set( $id, Meta::TITLE, $value );
		} elseif ( 'description' === $field ) {
			$value = Meta::sanitize_description( $raw );
			Meta::set( $id, Meta::DESCRIPTION, $value );
		} else {
			$value = Meta::sanitize_keywords( array( $raw ) )[0] ?? '';
			if ( '' === $value ) {
				array_shift( $keywords );
			} elseif ( $keywords ) {
				$keywords[0] = $value;
			} else {
				$keywords = array( $value );
			}
			$keywords = Meta::sanitize_keywords( $keywords );
			Meta::set( $id, Meta::KEYWORDS, $keywords );
			Meta::set( $id, Meta::MAIN_KEYWORD, isset( $keywords[0] ) ? Text::normalize( $keywords[0] ) : '' );
			$value = $keywords[0] ?? '';
		}

		clean_post_cache( $id );
		$post = get_post( $id );
		if ( $post instanceof WP_Post ) {
			Analysis::store( $post );
		}
		Llms_Txt::clear_cache();
		self::purge_page_cache( $id );

		$score = (string) get_post_meta( $id, Meta::SCORE, true );
		wp_send_json_success(
			array(
				'value' => $value,
				'score' => Analysis_View::badge( '' !== $score ? $score : Analysis::NONE ),
				'more'  => self::more_keywords( count( Meta::get_keywords( $id ) ) ),
			)
		);
	}
}
