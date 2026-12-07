<?php
/**
 * Feeds abschalten: RSS, Atom und RDF für Beiträge, Kategorien, Schlagwörter,
 * Kommentare, Autoren und Suche. Feed-Adressen werden dauerhaft (301) auf die
 * passende Seite weitergeleitet, die Feed-Links verschwinden aus dem Seitenkopf.
 *
 * @package MediaBees\AIO
 */

namespace MediaBees\AIO\Modules\Security;

use WP_Term;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Feeds aus.
 */
final class Disable_Feeds {

	/**
	 * Hooks registrieren.
	 */
	public function register(): void {
		// Links im Seitenkopf (Beiträge, Kommentare, Kategorien usw.).
		remove_action( 'wp_head', 'feed_links', 2 );
		remove_action( 'wp_head', 'feed_links_extra', 3 );
		add_filter( 'feed_links_show_posts_feed', '__return_false', 999 );
		add_filter( 'feed_links_show_comments_feed', '__return_false', 999 );

		// Nach eigenen Weiterleitungen (Modul „Weiterleitungen“, Priorität 1).
		add_action( 'template_redirect', array( $this, 'redirect_feed' ), 2 );
	}

	/**
	 * Feed-Aufruf auf die passende Seite umleiten.
	 */
	public function redirect_feed(): void {
		if ( ! is_feed() ) {
			return;
		}
		$target = self::target();
		if ( '' === $target ) {
			$target = home_url( '/' );
		}
		nocache_headers();
		wp_safe_redirect( $target, 301, 'MB All-In-One' );
		exit;
	}

	/**
	 * Seite, zu der der Feed gehört (Beitrag, Kategorie, Autor, Suche … oder Startseite).
	 */
	private static function target(): string {
		$url = '';
		if ( is_singular() ) {
			$url = get_permalink( get_queried_object_id() );
		} elseif ( is_category() || is_tag() || is_tax() ) {
			$term = get_queried_object();
			$url  = $term instanceof WP_Term ? get_term_link( $term ) : '';
		} elseif ( is_author() ) {
			$url = get_author_posts_url( (int) get_queried_object_id() );
		} elseif ( is_post_type_archive() ) {
			$type = get_query_var( 'post_type' );
			$type = is_array( $type ) ? reset( $type ) : $type;
			$url  = is_string( $type ) ? get_post_type_archive_link( $type ) : '';
		} elseif ( is_search() ) {
			$url = get_search_link();
		}
		return is_string( $url ) ? $url : '';
	}
}
