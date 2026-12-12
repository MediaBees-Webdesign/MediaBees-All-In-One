<?php
/**
 * Kommentare vollständig deaktivieren.
 *
 * Vorhandene Kommentare werden nicht gelöscht, sondern nur ausgeblendet.
 * Wird die Funktion wieder ausgeschaltet, ist alles wie vorher.
 *
 * @package MediaBees\AIO
 */

namespace MediaBees\AIO\Modules\Enhancements;

use WP_Admin_Bar;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Kommentare aus.
 */
final class Disable_Comments {

	/**
	 * Admin-Seiten, die auf das Dashboard umgeleitet werden.
	 */
	private const BLOCKED_ADMIN_PAGES = array( 'edit-comments.php', 'comment.php', 'options-discussion.php' );

	/**
	 * Hooks registrieren.
	 */
	public function register(): void {
		// Inhaltstypen: Kommentar-Unterstützung entfernen (blendet auch Spalten und Meta-Boxen aus).
		add_action( 'init', array( $this, 'remove_post_type_support' ), 100 );

		// Frontend: geschlossen und ausgeblendet.
		add_filter( 'comments_open', '__return_false', 20 );
		add_filter( 'pings_open', '__return_false', 20 );
		add_filter( 'comments_array', '__return_empty_array', 20 );
		add_filter( 'get_comments_number', '__return_zero', 20 );
		add_filter( 'feed_links_show_comments_feed', '__return_false' );
		add_action( 'template_redirect', array( $this, 'block_comment_feeds' ), 9 );
		add_action( 'wp_enqueue_scripts', array( $this, 'dequeue_reply_script' ), 100 );
		add_filter( 'wp_headers', array( $this, 'remove_pingback_header' ) );
		add_action( 'widgets_init', array( $this, 'unregister_widget' ) );

		// Schnittstellen.
		add_filter( 'rest_endpoints', array( $this, 'remove_rest_endpoints' ) );
		add_filter( 'xmlrpc_methods', array( $this, 'remove_xmlrpc_methods' ) );

		// Admin: Menü, Seiten, Werkzeugleiste, Dashboard.
		add_action( 'admin_menu', array( $this, 'remove_menu' ), 999 );
		add_action( 'admin_init', array( $this, 'redirect_admin_pages' ) );
		add_action( 'admin_bar_menu', array( $this, 'remove_admin_bar_node' ), 999 );
		add_action( 'wp_dashboard_setup', array( $this, 'remove_dashboard_widget' ), 999 );
		add_action( 'add_meta_boxes', array( $this, 'remove_edit_boxes' ), 999 );
	}

	/**
	 * Boxen „Kommentare“ und „Diskussion“ im Editor entfernen (WordPress zeigt „Kommentare“
	 * bei veröffentlichten Beiträgen mit vorhandenen Kommentaren sonst weiterhin an).
	 *
	 * @param string $post_type Inhaltstyp.
	 */
	public function remove_edit_boxes( $post_type ): void {
		remove_meta_box( 'commentsdiv', (string) $post_type, 'normal' );
		remove_meta_box( 'commentstatusdiv', (string) $post_type, 'normal' );
		remove_meta_box( 'trackbacksdiv', (string) $post_type, 'normal' );
	}

	/**
	 * Entfernt die Kommentar-Unterstützung bei allen Inhaltstypen.
	 */
	public function remove_post_type_support(): void {
		foreach ( get_post_types() as $post_type ) {
			if ( post_type_supports( $post_type, 'comments' ) ) {
				remove_post_type_support( $post_type, 'comments' );
			}
			if ( post_type_supports( $post_type, 'trackbacks' ) ) {
				remove_post_type_support( $post_type, 'trackbacks' );
			}
		}
	}

	/**
	 * Kommentar-Feeds liefern 404.
	 */
	public function block_comment_feeds(): void {
		if ( is_comment_feed() ) {
			global $wp_query;
			$wp_query->set_404();
			status_header( 404 );
		}
	}

	/**
	 * Antwort-Skript wird nicht gebraucht.
	 */
	public function dequeue_reply_script(): void {
		wp_dequeue_script( 'comment-reply' );
	}

	/**
	 * X-Pingback-Header entfernen.
	 *
	 * @param array<string, string> $headers Header.
	 * @return array<string, string>
	 */
	public function remove_pingback_header( $headers ) {
		if ( is_array( $headers ) ) {
			unset( $headers['X-Pingback'] );
		}
		return $headers;
	}

	/**
	 * Widget „Neueste Kommentare“ entfernen.
	 */
	public function unregister_widget(): void {
		unregister_widget( 'WP_Widget_Recent_Comments' );
	}

	/**
	 * Kommentar-Endpunkte der REST-API entfernen.
	 *
	 * @param array<string, mixed> $endpoints Endpunkte.
	 * @return array<string, mixed>
	 */
	public function remove_rest_endpoints( $endpoints ) {
		if ( ! is_array( $endpoints ) ) {
			return $endpoints;
		}
		foreach ( array_keys( $endpoints ) as $route ) {
			if ( 0 === strpos( (string) $route, '/wp/v2/comments' ) ) {
				unset( $endpoints[ $route ] );
			}
		}
		return $endpoints;
	}

	/**
	 * Kommentar-Methoden von XML-RPC entfernen.
	 *
	 * @param array<string, mixed> $methods Methoden.
	 * @return array<string, mixed>
	 */
	public function remove_xmlrpc_methods( $methods ) {
		if ( ! is_array( $methods ) ) {
			return $methods;
		}
		foreach ( array( 'wp.newComment', 'wp.editComment', 'wp.deleteComment', 'wp.getComment', 'wp.getComments', 'wp.getCommentCount', 'wp.getCommentStatusList', 'pingback.ping', 'pingback.extensions.getPingbacks' ) as $method ) {
			unset( $methods[ $method ] );
		}
		return $methods;
	}

	/**
	 * Menüpunkte „Kommentare“ und „Einstellungen → Diskussion“ entfernen.
	 */
	public function remove_menu(): void {
		remove_menu_page( 'edit-comments.php' );
		remove_submenu_page( 'options-general.php', 'options-discussion.php' );
	}

	/**
	 * Direkte Aufrufe der Kommentar-Seiten auf das Dashboard umleiten.
	 */
	public function redirect_admin_pages(): void {
		global $pagenow;
		if ( in_array( $pagenow, self::BLOCKED_ADMIN_PAGES, true ) && ! wp_doing_ajax() ) {
			wp_safe_redirect( admin_url() );
			exit;
		}
	}

	/**
	 * Kommentar-Symbol aus der Werkzeugleiste entfernen.
	 *
	 * @param WP_Admin_Bar $admin_bar Werkzeugleiste.
	 */
	public function remove_admin_bar_node( $admin_bar ): void {
		if ( $admin_bar instanceof WP_Admin_Bar ) {
			$admin_bar->remove_node( 'comments' );
		}
	}

	/**
	 * Dashboard-Widget „Neueste Kommentare“ (falls vorhanden) entfernen.
	 */
	public function remove_dashboard_widget(): void {
		remove_meta_box( 'dashboard_recent_comments', 'dashboard', 'normal' );
	}
}
