<?php
/**
 * Liefert /llms.txt und /llms-full.txt dynamisch aus (Format nach llmstxt.org).
 *
 * Es wird keine Datei auf den Server geschrieben. Die Ausgabe wird zwischengespeichert
 * und beim Speichern von Seiten/Beiträgen automatisch erneuert.
 *
 * @package MediaBees\AIO
 */

namespace MediaBees\AIO\Modules\Seo;

use WP;
use WP_Post;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * llms.txt.
 */
final class Llms_Txt {

	/**
	 * Query-Variable.
	 */
	public const QUERY_VAR = 'mbaio_llms';

	/**
	 * Transient-Schlüssel.
	 */
	public const CACHE_INDEX = 'mbaio_llms_index';
	public const CACHE_FULL  = 'mbaio_llms_full';

	/**
	 * Letzte fertige llms-full.txt (wird ausgeliefert, solange eine neue erzeugt wird).
	 */
	public const STALE_FULL = 'mbaio_llms_full_stale';

	/**
	 * Sperre, während die llms-full.txt erzeugt wird.
	 */
	private const LOCK_FULL = 'mbaio_llms_full_lock';

	/**
	 * Cron-Ereignis: llms-full.txt im Hintergrund neu erzeugen.
	 */
	public const REBUILD_HOOK = 'mbaio_llms_rebuild';

	/**
	 * Maximale Anzahl Einträge.
	 */
	private const LIMIT_INDEX = 500;
	private const LIMIT_FULL  = 100;

	/**
	 * Größenbegrenzung der llms-full.txt (gesamt und pro Beitrag), damit Erzeugen und Zwischenspeichern sicher bleiben.
	 */
	private const MAX_FULL_BYTES = 3145728;
	private const MAX_POST_BYTES = 102400;

	/**
	 * Rewrite-Regeln.
	 */
	private const RULE_INDEX = '^llms\.txt$';
	private const RULE_FULL  = '^llms-full\.txt$';

	/**
	 * Hooks registrieren.
	 */
	public function register(): void {
		add_action( 'init', array( $this, 'add_rewrite_rules' ) );
		add_filter( 'query_vars', array( $this, 'add_query_var' ) );
		add_action( 'parse_request', array( $this, 'maybe_serve' ), 0 );
		add_filter( 'redirect_canonical', array( $this, 'prevent_trailing_slash' ), 10, 2 );
		add_action( self::REBUILD_HOOK, array( self::class, 'rebuild' ) );

		foreach ( array( 'deleted_post', 'trashed_post', 'untrashed_post' ) as $hook ) {
			add_action( $hook, array( self::class, 'clear_cache' ) );
		}
		foreach ( array( 'blogname', 'blogdescription', 'permalink_structure', 'page_on_front', 'show_on_front' ) as $option ) {
			add_action( 'update_option_' . $option, array( self::class, 'clear_cache' ) );
		}
	}

	/**
	 * Rewrite-Regeln (nur wenn aktiviert).
	 */
	public function add_rewrite_rules(): void {
		$settings = Seo_Module::settings();
		if ( $settings['llms_enabled'] ) {
			add_rewrite_rule( self::RULE_INDEX, 'index.php?' . self::QUERY_VAR . '=index', 'top' );
		}
		if ( $settings['llms_full_enabled'] ) {
			add_rewrite_rule( self::RULE_FULL, 'index.php?' . self::QUERY_VAR . '=full', 'top' );
		}
	}

	/**
	 * Query-Variable bekannt machen.
	 *
	 * @param string[] $vars Variablen.
	 * @return string[]
	 */
	public function add_query_var( $vars ) {
		$vars[] = self::QUERY_VAR;
		return $vars;
	}

	/**
	 * Keine Weiterleitung auf /llms.txt/ (Schrägstrich am Ende).
	 *
	 * @param string|false $redirect_url  Ziel.
	 * @param string       $requested_url Angefragte URL.
	 * @return string|false
	 */
	public function prevent_trailing_slash( $redirect_url, $requested_url ) {
		if ( get_query_var( self::QUERY_VAR ) ) {
			return false;
		}
		return $redirect_url;
	}

	/**
	 * Gibt die Datei aus, wenn sie angefragt wurde.
	 *
	 * @param WP $wp WordPress-Request.
	 */
	public function maybe_serve( $wp ): void {
		if ( ! $wp instanceof WP || empty( $wp->query_vars[ self::QUERY_VAR ] ) ) {
			return;
		}
		// Nur „index“ oder „full“ – alles andere (z. B. ?mbaio_llms[]=…) ist keine Anfrage für uns.
		if ( ! in_array( $wp->query_vars[ self::QUERY_VAR ], array( 'index', 'full' ), true ) ) {
			unset( $wp->query_vars[ self::QUERY_VAR ] );
			return;
		}

		// Mit Permalinks nur über /llms.txt bzw. /llms-full.txt, nicht über ?mbaio_llms= an beliebigen Adressen.
		if ( ! self::plain_permalinks() && ! in_array( (string) $wp->matched_rule, array( self::RULE_INDEX, self::RULE_FULL ), true ) ) {
			unset( $wp->query_vars[ self::QUERY_VAR ] );
			return;
		}

		$type     = (string) $wp->query_vars[ self::QUERY_VAR ];
		$settings = Seo_Module::settings();

		$allowed = ( 'index' === $type && $settings['llms_enabled'] )
			|| ( 'full' === $type && $settings['llms_full_enabled'] );

		// Bei „Suchmaschinen davon abhalten, diese Website zu indexieren" (z. B. Staging) nichts ausliefern.
		if ( ! $allowed || ! self::site_is_public() || Conflict_Detector::has_conflict() ) {
			// Normale 404-Seite von WordPress.
			unset( $wp->query_vars[ self::QUERY_VAR ] );
			$wp->query_vars['error'] = '404';
			return;
		}

		$body = 'full' === $type ? self::full() : self::index();
		$etag = '"' . md5( $body ) . '"';

		header( 'Content-Type: text/plain; charset=utf-8' );
		header( 'X-Content-Type-Options: nosniff' );
		header( 'X-Robots-Tag: noindex, follow' );
		// Browser und Caches fragen jedes Mal nach, ob sich etwas geändert hat (sonst ggf. veraltete Liste).
		header( 'Cache-Control: public, no-cache' );
		header( 'ETag: ' . $etag );

		$if_none_match = isset( $_SERVER['HTTP_IF_NONE_MATCH'] ) ? trim( sanitize_text_field( wp_unslash( $_SERVER['HTTP_IF_NONE_MATCH'] ) ) ) : '';
		if ( $if_none_match === $etag ) {
			status_header( 304 );
			exit;
		}

		status_header( 200 );
		echo $body; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- text/plain, Inhalte wurden beim Erzeugen bereinigt.
		exit;
	}

	/**
	 * Inhalt der llms.txt.
	 */
	public static function index(): string {
		$cached = get_transient( self::CACHE_INDEX );
		if ( is_string( $cached ) && '' !== $cached ) {
			return $cached;
		}

		$out = self::as_guest( array( self::class, 'build_index' ) );
		set_transient( self::CACHE_INDEX, $out, DAY_IN_SECONDS );
		return $out;
	}

	/**
	 * Erzeugt die llms.txt.
	 */
	public static function build_index(): string {
		$settings = Seo_Module::settings();
		$out      = self::header( $settings );

		if ( $settings['llms_full_enabled'] ) {
			$out .= sprintf(
				/* translators: %s: URL */
				__( 'Der vollständige Textinhalt der Website steht unter %s.', 'mediabees-all-in-one' ),
				self::url( 'full' )
			) . "\n\n";
		}

		foreach ( $settings['llms_post_types'] as $post_type ) {
			$posts = self::query( $post_type, self::LIMIT_INDEX );
			if ( ! $posts ) {
				continue;
			}
			$out .= '## ' . self::type_label( $post_type ) . "\n\n";
			foreach ( $posts as $post ) {
				$line = '- [' . Text::escape_markdown( self::title( $post ) ) . '](' . Text::markdown_url( (string) get_permalink( $post ) ) . ')';
				$desc = Meta::effective_description( $post );
				if ( '' !== $desc ) {
					$line .= ': ' . Text::single_line( $desc );
				}
				$out .= $line . "\n";
			}
			$out .= "\n";
		}

		return rtrim( $out ) . "\n";
	}

	/**
	 * Inhalt der llms-full.txt.
	 */
	public static function full(): string {
		$cached = get_transient( self::CACHE_FULL );
		if ( is_string( $cached ) && '' !== $cached ) {
			return $cached;
		}

		// Wird gerade eine neue Fassung erzeugt (Hintergrund oder anderer Aufruf), die letzte
		// ausliefern – so lösen viele gleichzeitige Aufrufe nicht viele teure Neuberechnungen aus.
		$stale = get_option( self::STALE_FULL, '' );
		if ( get_transient( self::LOCK_FULL ) && is_string( $stale ) && '' !== $stale ) {
			return $stale;
		}
		set_transient( self::LOCK_FULL, 1, 2 * MINUTE_IN_SECONDS );

		$out = self::as_guest( array( self::class, 'build_full' ) );
		set_transient( self::CACHE_FULL, $out, DAY_IN_SECONDS );
		update_option( self::STALE_FULL, $out, false );
		delete_transient( self::LOCK_FULL );
		return $out;
	}

	/**
	 * Cron: llms-full.txt neu erzeugen, damit das nicht im Aufruf eines Besuchers passiert.
	 */
	public static function rebuild(): void {
		$settings = Seo_Module::settings();
		if ( ! empty( $settings['llms_full_enabled'] ) && self::site_is_public() ) {
			self::full();
		}
	}

	/**
	 * Erzeugt die llms-full.txt.
	 */
	public static function build_full(): string {
		$settings   = Seo_Module::settings();
		$out        = self::header( $settings );
		$restricted = self::restricted_content_plugin();

		if ( null !== $restricted ) {
			// Mitgliederbereiche schützen Inhalte meist erst bei der Ausgabe – deshalb hier keine Volltexte.
			$out .= __( 'Hinweis: Diese Datei enthält nur Titel, Adressen und Beschreibungen.', 'mediabees-all-in-one' ) . "\n\n";
		}

		foreach ( $settings['llms_post_types'] as $post_type ) {
			foreach ( self::query( $post_type, self::LIMIT_FULL ) as $post ) {
				$entry  = "---\n\n";
				$entry .= '## ' . self::title( $post ) . "\n\n";
				$entry .= 'URL: ' . Text::markdown_url( (string) get_permalink( $post ) ) . "\n";
				$desc   = Meta::effective_description( $post );
				if ( '' !== $desc ) {
					$entry .= __( 'Beschreibung:', 'mediabees-all-in-one' ) . ' ' . Text::single_line( $desc ) . "\n";
				}

				/**
				 * Soll der Volltext eines Beitrags in die llms-full.txt?
				 *
				 * @param bool    $include Standard: true (false, wenn ein Mitglieder-Plugin aktiv ist).
				 * @param WP_Post $post    Beitrag.
				 */
				if ( apply_filters( 'mbaio_seo_llms_full_include_content', null === $restricted, $post ) ) {
					$text = Text::html_to_markdown( Content_Resolver::get_html( $post ) );
					if ( strlen( $text ) > self::MAX_POST_BYTES ) {
						$text = rtrim( mb_strcut( $text, 0, self::MAX_POST_BYTES, 'UTF-8' ) ) . ' …';
					}
					$entry .= "\n" . $text . "\n";
				}

				if ( strlen( $out ) + strlen( $entry ) > self::MAX_FULL_BYTES ) {
					$out .= "---\n\n" . __( '(Weitere Inhalte wurden wegen der Dateigröße ausgelassen.)', 'mediabees-all-in-one' ) . "\n";
					return rtrim( $out ) . "\n";
				}
				$out .= $entry . "\n";
			}
		}

		return rtrim( $out ) . "\n";
	}

	/**
	 * Führt eine Funktion als nicht angemeldeter Besucher aus, damit nichts Benutzerabhängiges
	 * (z. B. Inhalte nur für Angemeldete) in den öffentlichen Zwischenspeicher gelangt.
	 *
	 * @param callable $build Funktion, die den Text erzeugt.
	 */
	private static function as_guest( callable $build ): string {
		$user_id = get_current_user_id();
		wp_set_current_user( 0 );
		try {
			return (string) $build();
		} finally {
			wp_set_current_user( $user_id );
		}
	}

	/**
	 * Name eines aktiven Mitglieder-/Paywall-Plugins oder null.
	 */
	public static function restricted_content_plugin(): ?string {
		$checks = array(
			'MemberPress'             => defined( 'MEPR_VERSION' ),
			'Restrict Content Pro'    => defined( 'RCP_PLUGIN_VERSION' ) || function_exists( 'rcp_user_can_access' ),
			'Paid Memberships Pro'    => defined( 'PMPRO_VERSION' ),
			'WooCommerce Memberships' => function_exists( 'wc_memberships' ),
			'Ultimate Member'         => defined( 'UM_VERSION' ),
			'Simple Membership'       => defined( 'SIMPLE_WP_MEMBERSHIP_VER' ),
			'Members'                 => function_exists( 'members_can_current_user_view_post' ),
		);
		$active = array_keys( array_filter( $checks ) );
		return $active ? $active[0] : null;
	}

	/**
	 * Ist die Website für Suchmaschinen freigegeben?
	 */
	public static function site_is_public(): bool {
		return '0' !== (string) get_option( 'blog_public', '1' );
	}

	/**
	 * Sind die Permalinks auf „Einfach“ gestellt?
	 */
	public static function plain_permalinks(): bool {
		return '' === (string) get_option( 'permalink_structure' );
	}

	/**
	 * Öffentliche Adresse der Datei.
	 *
	 * @param string $type index oder full.
	 */
	public static function url( string $type ): string {
		if ( self::plain_permalinks() ) {
			return home_url( '/?' . self::QUERY_VAR . '=' . ( 'full' === $type ? 'full' : 'index' ) );
		}
		return home_url( 'full' === $type ? '/llms-full.txt' : '/llms.txt' );
	}

	/**
	 * Kopfbereich: Name, Kurzbeschreibung, Einleitung.
	 *
	 * @param array<string, mixed> $settings Einstellungen.
	 */
	private static function header( array $settings ): string {
		$out     = '# ' . Text::single_line( Meta::site_name() ) . "\n\n";
		$tagline = Text::single_line( Meta::tagline() );
		if ( '' !== $tagline ) {
			$out .= '> ' . $tagline . "\n\n";
		}
		$intro = trim( (string) $settings['llms_intro'] );
		if ( '' !== $intro ) {
			// Zeilen, die mit # beginnen, würden als Überschrift gelesen.
			$intro = preg_replace( '/^#+\s*/m', '', $intro ) ?? $intro;
			$out  .= $intro . "\n\n";
		}
		return $out;
	}

	/**
	 * Öffentliche Inhalte ohne noindex/Ausschluss/Passwort.
	 *
	 * @param string $post_type Inhaltstyp.
	 * @param int    $limit     Anzahl.
	 * @return WP_Post[]
	 */
	private static function query( string $post_type, int $limit ): array {
		if ( ! Meta::is_supported_type( $post_type ) ) {
			return array();
		}

		/**
		 * Maximale Anzahl Einträge pro Inhaltstyp.
		 *
		 * @param int    $limit     Anzahl.
		 * @param string $post_type Inhaltstyp.
		 */
		$limit = max( 1, min( 2000, (int) apply_filters( 'mbaio_seo_llms_limit', $limit, $post_type ) ) );

		$posts = get_posts(
			array(
				'post_type'        => $post_type,
				'post_status'      => 'publish',
				'has_password'     => false,
				'posts_per_page'   => $limit,
				'orderby'          => 'page' === $post_type ? array( 'menu_order' => 'ASC', 'title' => 'ASC' ) : array( 'date' => 'DESC' ),
				'no_found_rows'    => true,
				'suppress_filters' => false,
				'meta_query'       => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- Ergebnis wird gecacht.
					'relation' => 'AND',
					array(
						'key'     => Meta::NOINDEX,
						'compare' => 'NOT EXISTS',
					),
					array(
						'key'     => Meta::LLMS_EXCLUDE,
						'compare' => 'NOT EXISTS',
					),
				),
			)
		);

		return array_values(
			array_filter(
				$posts,
				static function ( $post ) {
					return $post instanceof WP_Post && 'publish' === get_post_status( $post ) && is_post_publicly_viewable( $post );
				}
			)
		);
	}

	/**
	 * Titel eines Beitrags (eine Zeile, ohne HTML).
	 *
	 * @param WP_Post $post Beitrag.
	 */
	private static function title( WP_Post $post ): string {
		$title = Text::single_line( html_entity_decode( wp_strip_all_tags( $post->post_title ), ENT_QUOTES | ENT_HTML5, 'UTF-8' ) );
		return '' !== $title ? $title : __( '(ohne Titel)', 'mediabees-all-in-one' );
	}

	/**
	 * Überschrift für einen Inhaltstyp.
	 *
	 * @param string $post_type Inhaltstyp.
	 */
	private static function type_label( string $post_type ): string {
		return 'page' === $post_type ? __( 'Seiten', 'mediabees-all-in-one' ) : __( 'Beiträge', 'mediabees-all-in-one' );
	}

	/**
	 * Zwischenspeicher leeren.
	 */
	public static function clear_cache(): void {
		delete_transient( self::CACHE_INDEX );
		delete_transient( self::CACHE_FULL );
		if ( function_exists( 'wp_next_scheduled' ) && ! wp_next_scheduled( self::REBUILD_HOOK ) ) {
			wp_schedule_single_event( time() + MINUTE_IN_SECONDS, self::REBUILD_HOOK );
		}
	}

	/**
	 * Alles entfernen (Modul aus, Plugin deaktiviert oder gelöscht).
	 */
	public static function purge(): void {
		delete_transient( self::CACHE_INDEX );
		delete_transient( self::CACHE_FULL );
		delete_transient( self::LOCK_FULL );
		delete_option( self::STALE_FULL );
		wp_clear_scheduled_hook( self::REBUILD_HOOK );
	}

	/**
	 * Liegt eine echte llms.txt im Hauptverzeichnis (die dann Vorrang hat)?
	 */
	public static function physical_file_exists(): bool {
		return file_exists( ABSPATH . 'llms.txt' );
	}
}
