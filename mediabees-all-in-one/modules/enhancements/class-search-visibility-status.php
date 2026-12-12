<?php
/**
 * Zeigt in der Werkzeugleiste (Admin-Bar) einen deutlichen Hinweis, wenn unter
 * Einstellungen → Lesen „Suchmaschinen davon abhalten, diese Website zu indexieren“ aktiv ist.
 *
 * @package MediaBees\AIO
 */

namespace MediaBees\AIO\Modules\Enhancements;

use WP_Admin_Bar;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Status der Suchmaschinensichtbarkeit.
 */
final class Search_Visibility_Status {

	/**
	 * ID des Eintrags in der Werkzeugleiste.
	 */
	private const NODE_ID = 'mbaio-search-visibility';

	/**
	 * Hooks registrieren.
	 */
	public function register(): void {
		add_action( 'admin_bar_menu', array( $this, 'add_node' ), 100 );
		add_action( 'wp_enqueue_scripts', array( $this, 'add_style' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'add_style' ) );
	}

	/**
	 * Werden Suchmaschinen blockiert?
	 */
	public static function is_discouraged(): bool {
		return '0' === (string) get_option( 'blog_public', '1' );
	}

	/**
	 * Eintrag hinzufügen.
	 *
	 * @param WP_Admin_Bar $admin_bar Werkzeugleiste.
	 */
	public function add_node( $admin_bar ): void {
		if ( ! $admin_bar instanceof WP_Admin_Bar || ! self::is_discouraged() || ! current_user_can( 'edit_posts' ) ) {
			return;
		}

		$label = __( 'Suchmaschinen blockiert', 'mediabees-all-in-one' );

		$admin_bar->add_node(
			array(
				'id'     => self::NODE_ID,
				'parent' => 'top-secondary',
				'title'  => '<span class="ab-icon dashicons dashicons-hidden" aria-hidden="true"></span><span class="ab-label">' . esc_html( $label ) . '</span>',
				'href'   => current_user_can( 'manage_options' ) ? admin_url( 'options-reading.php' ) : false,
				'meta'   => array(
					'title' => __( 'Suchmaschinen werden gebeten, diese Website nicht zu indexieren (Einstellungen → Lesen).', 'mediabees-all-in-one' ),
				),
			)
		);
	}

	/**
	 * Auffällige, kontrastreiche Darstellung im MediaBees-Gelb (fast schwarz auf gelb, ca. 12 : 1).
	 */
	public function add_style(): void {
		if ( ! is_admin_bar_showing() || ! self::is_discouraged() ) {
			return;
		}
		$node = '#wpadminbar #wp-admin-bar-' . self::NODE_ID;
		$css  = $node . ' > .ab-item{background:#f7c508;color:#111315;font-weight:600}'
			. $node . ' > .ab-item:hover,' . $node . ' > .ab-item:focus,' . $node . '.hover > .ab-item{background:#ffd633;color:#111315}'
			. $node . ' .ab-icon:before,' . $node . ' > .ab-item:hover .ab-icon:before,' . $node . ' > .ab-item:focus .ab-icon:before,' . $node . '.hover .ab-icon:before{color:#111315;top:2px}'
			. '#wpadminbar > #wp-toolbar #wp-admin-bar-' . self::NODE_ID . ' span.ab-label,#wpadminbar > #wp-toolbar #wp-admin-bar-' . self::NODE_ID . ':hover span.ab-label,#wpadminbar > #wp-toolbar #wp-admin-bar-' . self::NODE_ID . '.hover span.ab-label,#wpadminbar > #wp-toolbar #wp-admin-bar-' . self::NODE_ID . ' > .ab-item:focus span.ab-label{color:#111315}'
			. $node . ' > .ab-item:focus{outline:2px solid #111315;outline-offset:-4px}'
			. '@media screen and (max-width:782px){' . $node . '{display:block}' . $node . ' .ab-label{display:none}}';
		wp_add_inline_style( 'admin-bar', $css );
	}
}
