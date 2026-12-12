<?php
/**
 * Seiten, Beiträge und andere Inhalte duplizieren – inklusive Elementor-Daten,
 * Beitragsbild, Kategorien/Schlagwörter und SEO-Angaben. Die Kopie ist immer ein Entwurf.
 *
 * @package MediaBees\AIO
 */

namespace MediaBees\AIO\Modules\Enhancements;

use WP_Error;
use WP_Post;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Duplizieren.
 */
final class Duplicate_Content {

	/**
	 * Aktion (admin.php?action=…).
	 */
	public const ACTION = 'mbaio_duplicate';

	/**
	 * Inhaltstypen, die nie dupliziert werden.
	 * WooCommerce bringt für Produkte eine eigene, vollständige Funktion mit.
	 */
	private const EXCLUDED_TYPES = array( 'attachment', 'revision', 'nav_menu_item', 'custom_css', 'customize_changeset', 'oembed_cache', 'user_request', 'product', 'product_variation', 'shop_order', 'shop_order_refund', 'shop_coupon' );

	/**
	 * Metadaten, die nicht kopiert werden (werden neu erzeugt oder gehören nur zum Original).
	 */
	private const EXCLUDED_META = array( '_edit_lock', '_edit_last', '_wp_old_slug', '_wp_old_date', '_wp_trash_meta_status', '_wp_trash_meta_time', '_wp_desired_post_slug', '_elementor_css', '_elementor_element_cache', '_encloseme', '_pingme' );

	/**
	 * Hooks registrieren.
	 */
	public function register(): void {
		add_filter( 'post_row_actions', array( $this, 'row_action' ), 10, 2 );
		add_filter( 'page_row_actions', array( $this, 'row_action' ), 10, 2 );
		add_action( 'admin_action_' . self::ACTION, array( $this, 'handle_single' ) );
		add_action( 'post_submitbox_misc_actions', array( $this, 'submitbox_link' ) );
		add_action( 'current_screen', array( $this, 'register_bulk_action' ) );
		add_action( 'admin_notices', array( $this, 'notice' ) );
	}

	/**
	 * Kann dieser Inhaltstyp dupliziert werden?
	 *
	 * @param string $post_type Inhaltstyp.
	 */
	public static function is_supported_type( string $post_type ): bool {
		if ( in_array( $post_type, self::EXCLUDED_TYPES, true ) || 0 === strpos( $post_type, 'wp_' ) ) {
			return false;
		}
		$object = get_post_type_object( $post_type );
		return $object && $object->show_ui;
	}

	/**
	 * Darf der aktuelle Benutzer diesen Inhalt duplizieren?
	 * Er muss das Original bearbeiten und neue Inhalte dieses Typs anlegen dürfen.
	 *
	 * @param WP_Post $post Original.
	 */
	public static function can_duplicate( WP_Post $post ): bool {
		if ( ! self::is_supported_type( $post->post_type ) || in_array( $post->post_status, array( 'auto-draft', 'trash' ), true ) ) {
			return false;
		}
		$object = get_post_type_object( $post->post_type );
		return $object
			&& current_user_can( 'edit_post', $post->ID )
			&& current_user_can( $object->cap->create_posts );
	}

	/**
	 * Sichere URL zum Duplizieren (mit Nonce).
	 *
	 * @param WP_Post $post Original.
	 */
	public static function url( WP_Post $post ): string {
		return wp_nonce_url(
			add_query_arg(
				array(
					'action' => self::ACTION,
					'post'   => $post->ID,
				),
				admin_url( 'admin.php' )
			),
			self::ACTION . '_' . $post->ID
		);
	}

	/**
	 * Link „Duplizieren“ in der Liste.
	 *
	 * @param array<string, string> $actions Aktionen.
	 * @param WP_Post               $post    Beitrag.
	 * @return array<string, string>
	 */
	public function row_action( $actions, $post ) {
		if ( ! is_array( $actions ) || ! $post instanceof WP_Post || ! self::can_duplicate( $post ) ) {
			return $actions;
		}
		$title = '' !== $post->post_title ? $post->post_title : __( '(ohne Titel)', 'mediabees-all-in-one' );

		$actions['mbaio_duplicate'] = sprintf(
			'<a href="%1$s" aria-label="%2$s">%3$s</a>',
			esc_url( self::url( $post ) ),
			/* translators: %s: Titel */
			esc_attr( sprintf( __( '„%s“ duplizieren', 'mediabees-all-in-one' ), wp_strip_all_tags( $title ) ) ),
			esc_html__( 'Duplizieren', 'mediabees-all-in-one' )
		);
		return $actions;
	}

	/**
	 * Link im Veröffentlichen-Kasten des Classic Editors.
	 *
	 * @param WP_Post $post Beitrag.
	 */
	public function submitbox_link( $post ): void {
		if ( ! $post instanceof WP_Post || ! self::can_duplicate( $post ) ) {
			return;
		}
		echo '<div class="misc-pub-section mbaio-duplicate-link"><span class="dashicons dashicons-admin-page" aria-hidden="true"></span> ';
		echo '<a href="' . esc_url( self::url( $post ) ) . '">' . esc_html__( 'Als Entwurf duplizieren', 'mediabees-all-in-one' ) . '</a></div>';
	}

	/**
	 * Mehrfachaktion „Duplizieren“ für die aktuelle Liste registrieren.
	 *
	 * @param \WP_Screen $screen Bildschirm.
	 */
	public function register_bulk_action( $screen ): void {
		if ( ! is_object( $screen ) || 'edit' !== $screen->base || ! self::is_supported_type( (string) $screen->post_type ) ) {
			return;
		}
		add_filter( 'bulk_actions-' . $screen->id, array( $this, 'add_bulk_action' ) );
		add_filter( 'handle_bulk_actions-' . $screen->id, array( $this, 'handle_bulk' ), 10, 3 );
	}

	/**
	 * Eintrag im Auswahlfeld „Mehrfachaktionen“.
	 *
	 * @param array<string, string> $actions Aktionen.
	 * @return array<string, string>
	 */
	public function add_bulk_action( $actions ) {
		if ( is_array( $actions ) ) {
			$actions[ self::ACTION ] = __( 'Duplizieren', 'mediabees-all-in-one' );
		}
		return $actions;
	}

	/**
	 * Mehrfachaktion ausführen. WordPress hat die Nonce (bulk-posts) bereits geprüft.
	 *
	 * @param string $redirect_to Ziel.
	 * @param string $action      Aktion.
	 * @param int[]  $post_ids    IDs.
	 * @return string
	 */
	public function handle_bulk( $redirect_to, $action, $post_ids ) {
		if ( self::ACTION !== $action || ! is_array( $post_ids ) ) {
			return $redirect_to;
		}
		$count = 0;
		foreach ( array_slice( array_map( 'absint', $post_ids ), 0, 50 ) as $post_id ) {
			$post = get_post( $post_id );
			if ( $post instanceof WP_Post && self::can_duplicate( $post ) && ! is_wp_error( self::duplicate( $post ) ) ) {
				++$count;
			}
		}
		return add_query_arg( 'mbaio_duplicated', $count, remove_query_arg( array( 'mbaio_duplicated', 'mbaio_copy' ), $redirect_to ) );
	}

	/**
	 * Einzelnes Duplizieren über den Link.
	 */
	public function handle_single(): void {
		$post_id = isset( $_GET['post'] ) ? absint( wp_unslash( $_GET['post'] ) ) : 0;
		check_admin_referer( self::ACTION . '_' . $post_id );

		$post = get_post( $post_id );
		if ( ! $post instanceof WP_Post || ! self::can_duplicate( $post ) ) {
			wp_die( esc_html__( 'Du darfst diesen Inhalt nicht duplizieren.', 'mediabees-all-in-one' ), 403 );
		}

		$new_id = self::duplicate( $post );
		if ( is_wp_error( $new_id ) ) {
			wp_die( esc_html( $new_id->get_error_message() ), 500 );
		}

		$list = 'post' === $post->post_type ? admin_url( 'edit.php' ) : add_query_arg( 'post_type', $post->post_type, admin_url( 'edit.php' ) );
		wp_safe_redirect(
			add_query_arg(
				array(
					'mbaio_duplicated' => 1,
					'mbaio_copy'       => $new_id,
				),
				$list
			)
		);
		exit;
	}

	/**
	 * Erstellt die Kopie als Entwurf.
	 *
	 * @param WP_Post $post Original.
	 * @return int|WP_Error Neue ID oder Fehler.
	 */
	public static function duplicate( WP_Post $post ) {
		$data = array(
			'post_type'      => $post->post_type,
			/* translators: %s: Originaltitel */
			'post_title'     => sprintf( __( '%s (Kopie)', 'mediabees-all-in-one' ), $post->post_title ),
			'post_content'   => $post->post_content,
			'post_excerpt'   => $post->post_excerpt,
			'post_status'    => 'draft',
			'post_author'    => get_current_user_id(),
			'post_parent'    => $post->post_parent,
			'menu_order'     => $post->menu_order,
			'post_password'  => $post->post_password,
			'comment_status' => $post->comment_status,
			'ping_status'    => $post->ping_status,
			'post_mime_type' => $post->post_mime_type,
		);

		// wp_insert_post() entfernt Backslashes – deshalb maskieren.
		$new_id = wp_insert_post( wp_slash( $data ), true );
		if ( is_wp_error( $new_id ) ) {
			return $new_id;
		}
		$new_id = (int) $new_id;

		self::copy_terms( $post, $new_id );
		self::copy_meta( $post, $new_id );

		clean_post_cache( $new_id );

		/**
		 * Nach dem Duplizieren.
		 *
		 * @param int     $new_id Neue ID.
		 * @param WP_Post $post   Original.
		 */
		do_action( 'mbaio_after_duplicate', $new_id, $post );

		return $new_id;
	}

	/**
	 * Kategorien, Schlagwörter und andere Taxonomien übernehmen.
	 *
	 * @param WP_Post $post   Original.
	 * @param int     $new_id Kopie.
	 */
	private static function copy_terms( WP_Post $post, int $new_id ): void {
		foreach ( get_object_taxonomies( $post->post_type ) as $taxonomy ) {
			$terms = wp_get_object_terms( $post->ID, $taxonomy, array( 'fields' => 'ids' ) );
			if ( ! is_wp_error( $terms ) && $terms ) {
				wp_set_object_terms( $new_id, array_map( 'intval', $terms ), $taxonomy );
			}
		}
	}

	/**
	 * Metadaten übernehmen (Elementor, Beitragsbild, SEO usw.).
	 *
	 * @param WP_Post $post   Original.
	 * @param int     $new_id Kopie.
	 */
	private static function copy_meta( WP_Post $post, int $new_id ): void {
		/**
		 * Metadaten, die nicht kopiert werden.
		 *
		 * @param string[] $excluded Schlüssel.
		 * @param WP_Post  $post     Original.
		 */
		$excluded = (array) apply_filters( 'mbaio_duplicate_excluded_meta', self::EXCLUDED_META, $post );
		$all      = get_post_meta( $post->ID );

		if ( ! is_array( $all ) ) {
			return;
		}

		foreach ( $all as $key => $values ) {
			$key = (string) $key;
			if ( in_array( $key, $excluded, true ) || 0 === strpos( $key, '_wp_trash_' ) ) {
				continue;
			}
			// Werte, die beim Anlegen schon automatisch gesetzt wurden, ersetzen statt doppelt anlegen.
			delete_post_meta( $new_id, $key );
			foreach ( (array) $values as $value ) {
				// Elementor speichert JSON mit Backslashes – ohne wp_slash() ginge das Layout kaputt.
				add_post_meta( $new_id, $key, wp_slash( maybe_unserialize( $value ) ) );
			}
		}
	}

	/**
	 * Erfolgsmeldung in der Liste.
	 */
	public function notice(): void {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Nur Anzeige.
		if ( ! isset( $_GET['mbaio_duplicated'] ) ) {
			return;
		}
		$count   = absint( wp_unslash( $_GET['mbaio_duplicated'] ) );
		$copy_id = isset( $_GET['mbaio_copy'] ) ? absint( wp_unslash( $_GET['mbaio_copy'] ) ) : 0;
		// phpcs:enable

		if ( 0 === $count ) {
			echo '<div class="notice notice-warning is-dismissible"><p>' . esc_html__( 'Es wurde nichts dupliziert.', 'mediabees-all-in-one' ) . '</p></div>';
			return;
		}

		$message = sprintf(
			/* translators: %d: Anzahl */
			_n( '%d Kopie wurde als Entwurf erstellt.', '%d Kopien wurden als Entwurf erstellt.', $count, 'mediabees-all-in-one' ),
			$count
		);

		echo '<div class="notice notice-success is-dismissible"><p>' . esc_html( $message );
		if ( $copy_id && current_user_can( 'edit_post', $copy_id ) ) {
			$link = get_edit_post_link( $copy_id );
			if ( $link ) {
				echo ' <a href="' . esc_url( $link ) . '">' . esc_html__( 'Kopie bearbeiten', 'mediabees-all-in-one' ) . '</a>';
			}
		}
		echo '</p></div>';
	}
}
