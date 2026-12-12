<?php
/**
 * Menüs duplizieren: Knopf „Menü duplizieren“ unter Design → Menüs.
 *
 * Die Kopie heißt „Name (Kopie)“, enthält alle Einträge mit Reihenfolge, Unterpunkten,
 * CSS-Klassen, Link-Zielen und den Zusatzangaben anderer Plugins (z. B. Icons), ist aber
 * keinem Menü-Bereich zugeordnet. Kopien bleiben ganz normale Menüs – auch wenn die
 * Funktion später ausgeschaltet wird.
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
 * Menü-Kopie.
 */
final class Menu_Duplicator {

	/**
	 * admin-post-Aktion.
	 */
	public const ACTION = 'mbaio_duplicate_menu';

	/**
	 * Hooks registrieren.
	 */
	public function register(): void {
		if ( ! is_admin() ) {
			return;
		}
		add_action( 'admin_post_' . self::ACTION, array( $this, 'handle' ) );
		add_action( 'admin_footer-nav-menus.php', array( $this, 'button' ) );
		add_action( 'admin_notices', array( $this, 'notice' ) );
	}

	/**
	 * Knopf neben „Menü speichern“ einfügen (nur beim Bearbeiten eines vorhandenen Menüs).
	 */
	public function button(): void {
		global $nav_menu_selected_id;
		$menu_id = (int) $nav_menu_selected_id;
		if ( $menu_id <= 0 || ! current_user_can( 'edit_theme_options' ) || ! is_nav_menu( $menu_id ) ) {
			return;
		}
		// Adresse ohne HTML-Maskierung (&amp;), da sie per JavaScript gesetzt wird.
		$url = add_query_arg(
			array(
				'action'   => self::ACTION,
				'menu'     => $menu_id,
				'_wpnonce' => wp_create_nonce( self::ACTION . '_' . $menu_id ),
			),
			admin_url( 'admin-post.php' )
		);
		?>
		<script>
		( function () {
			var target = document.querySelector( '#nav-menu-footer .major-publishing-actions' ) || document.querySelector( '#nav-menu-header .major-publishing-actions' );
			if ( ! target ) {
				return;
			}
			var link = document.createElement( 'a' );
			link.className = 'button mbaio-duplicate-menu';
			link.href = <?php echo wp_json_encode( $url ); ?>;
			link.textContent = <?php echo wp_json_encode( __( 'Menü duplizieren', 'mediabees-all-in-one' ) ); ?>;
			link.style.marginInlineStart = '8px';
			var save = target.querySelector( '.publishing-action' );
			( save || target ).appendChild( link );
		}() );
		</script>
		<?php
	}

	/**
	 * Kopie anlegen und zum neuen Menü springen.
	 */
	public function handle(): void {
		$menu_id = isset( $_GET['menu'] ) ? absint( wp_unslash( $_GET['menu'] ) ) : 0;
		if ( ! current_user_can( 'edit_theme_options' ) ) {
			wp_die( esc_html__( 'Du hast keine Berechtigung, Menüs zu bearbeiten.', 'mediabees-all-in-one' ), 403 );
		}
		check_admin_referer( self::ACTION . '_' . $menu_id );

		$new = self::duplicate( $menu_id );
		if ( is_wp_error( $new ) ) {
			wp_die( esc_html( $new->get_error_message() ), '', array( 'back_link' => true ) );
		}
		wp_safe_redirect(
			add_query_arg(
				array(
					'action'          => 'edit',
					'menu'            => $new,
					'mbaio-menu-copy' => 1,
				),
				admin_url( 'nav-menus.php' )
			)
		);
		exit;
	}

	/**
	 * Menü kopieren.
	 *
	 * @param int $menu_id Menü.
	 * @return int|WP_Error ID der Kopie.
	 */
	public static function duplicate( int $menu_id ) {
		$menu = wp_get_nav_menu_object( $menu_id );
		if ( ! $menu ) {
			return new WP_Error( 'mbaio_menu_missing', __( 'Das Menü gibt es nicht (mehr).', 'mediabees-all-in-one' ) );
		}

		/* translators: %s: Menüname */
		$base = sprintf( __( '%s (Kopie)', 'mediabees-all-in-one' ), $menu->name );
		$name = $base;
		$n    = 2;
		while ( wp_get_nav_menu_object( $name ) ) {
			/* translators: 1: Menüname, 2: Nummer */
			$name = sprintf( __( '%1$s (Kopie %2$d)', 'mediabees-all-in-one' ), $menu->name, $n++ );
		}
		$new_id = wp_create_nav_menu( $name );
		if ( is_wp_error( $new_id ) ) {
			return $new_id;
		}

		$items = wp_get_nav_menu_items( $menu->term_id, array( 'post_status' => 'publish' ) );
		$items = is_array( $items ) ? $items : array();
		usort( $items, static fn( $a, $b ) => (int) $a->menu_order <=> (int) $b->menu_order );

		$map = array();
		foreach ( $items as $item ) {
			if ( ! $item instanceof WP_Post ) {
				continue;
			}
			$new_item = wp_update_nav_menu_item(
				(int) $new_id,
				0,
				array(
					'menu-item-object-id'   => (int) $item->object_id,
					'menu-item-object'      => (string) $item->object,
					'menu-item-type'        => (string) $item->type,
					'menu-item-title'       => (string) $item->post_title,
					'menu-item-url'         => (string) $item->url,
					'menu-item-description' => (string) $item->post_content,
					'menu-item-attr-title'  => (string) $item->post_excerpt,
					'menu-item-target'      => (string) $item->target,
					'menu-item-classes'     => implode( ' ', array_filter( (array) $item->classes ) ),
					'menu-item-xfn'         => (string) $item->xfn,
					'menu-item-position'    => (int) $item->menu_order,
					'menu-item-status'      => 'publish',
				)
			);
			if ( is_wp_error( $new_item ) || ! $new_item ) {
				continue;
			}
			$map[ (int) $item->ID ] = (int) $new_item;
			self::copy_meta( (int) $item->ID, (int) $new_item );
		}

		// Unterpunkte erst danach zuordnen – so spielt die Reihenfolge keine Rolle.
		foreach ( $items as $item ) {
			$parent = (int) $item->menu_item_parent;
			if ( $parent > 0 && isset( $map[ (int) $item->ID ], $map[ $parent ] ) ) {
				update_post_meta( $map[ (int) $item->ID ], '_menu_item_menu_item_parent', (string) $map[ $parent ] );
			}
		}
		return (int) $new_id;
	}

	/**
	 * Zusatzangaben anderer Plugins übernehmen (z. B. Icons, Mega-Menü-Einstellungen).
	 *
	 * @param int $from Eintrag.
	 * @param int $to   Kopie.
	 */
	private static function copy_meta( int $from, int $to ): void {
		foreach ( (array) get_post_meta( $from ) as $key => $values ) {
			if ( 0 === strpos( (string) $key, '_menu_item_' ) || in_array( $key, array( '_edit_lock', '_edit_last', '_wp_old_slug' ), true ) ) {
				continue;
			}
			foreach ( (array) $values as $value ) {
				add_post_meta( $to, (string) $key, maybe_unserialize( $value ) );
			}
		}
	}

	/**
	 * Hinweis nach dem Duplizieren.
	 */
	public function notice(): void {
		global $pagenow;
		if ( 'nav-menus.php' !== $pagenow || empty( $_GET['mbaio-menu-copy'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Nur Anzeige.
			return;
		}
		echo '<div class="notice notice-success is-dismissible"><p>' . esc_html__( 'Menü dupliziert. Die Kopie ist noch keinem Menü-Bereich zugeordnet – das kannst du unten unter „Menü-Einstellungen“ ändern.', 'mediabees-all-in-one' ) . '</p></div>';
	}
}
