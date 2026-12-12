<?php
/**
 * Spalte „SEO“ in den Listen von Seiten und Beiträgen.
 *
 * @package MediaBees\AIO
 */

namespace MediaBees\AIO\Modules\Seo;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Listen-Spalte.
 */
final class Admin_Columns {

	/**
	 * Spalten-Schlüssel.
	 */
	private const COLUMN = 'mbaio_seo';

	/**
	 * Hooks registrieren.
	 */
	public function register(): void {
		// Erst auf admin_init: Dann sind auch eigene Inhaltstypen (ACF, CPT UI …) registriert.
		add_action( 'admin_init', array( $this, 'register_columns' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue' ) );
	}

	/**
	 * Spalte für alle unterstützten Inhaltstypen anmelden.
	 */
	public function register_columns(): void {
		foreach ( Meta::post_types() as $post_type ) {
			add_filter( 'manage_' . $post_type . '_posts_columns', array( $this, 'add_column' ) );
			add_action( 'manage_' . $post_type . '_posts_custom_column', array( $this, 'render_column' ), 10, 2 );
		}
	}

	/**
	 * Spalte hinzufügen (vor „Datum“).
	 *
	 * @param array<string, string> $columns Spalten.
	 * @return array<string, string>
	 */
	public function add_column( $columns ): array {
		$columns = is_array( $columns ) ? $columns : array();
		$result  = array();
		foreach ( $columns as $key => $label ) {
			if ( 'date' === $key ) {
				$result[ self::COLUMN ] = __( 'SEO', 'mediabees-all-in-one' );
			}
			$result[ $key ] = $label;
		}
		if ( ! isset( $result[ self::COLUMN ] ) ) {
			$result[ self::COLUMN ] = __( 'SEO', 'mediabees-all-in-one' );
		}
		return $result;
	}

	/**
	 * Inhalt der Spalte.
	 *
	 * @param string $column  Spalte.
	 * @param int    $post_id Beitrags-ID.
	 */
	public function render_column( $column, $post_id ): void {
		if ( self::COLUMN !== $column ) {
			return;
		}
		$score = (string) get_post_meta( (int) $post_id, Meta::SCORE, true );
		if ( '' === $score ) {
			$score = Analysis::NONE;
		}
		echo Analysis_View::badge( $score ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- badge() escaped.

		if ( Meta::get_flag( (int) $post_id, Meta::NOINDEX ) ) {
			echo '<br><span class="mbaio-column-note">' . esc_html__( 'noindex', 'mediabees-all-in-one' ) . '</span>';
		}
	}

	/**
	 * CSS für die Statusmarken in der Liste.
	 *
	 * @param string $hook_suffix Admin-Seite.
	 */
	public function enqueue( $hook_suffix ): void {
		if ( 'edit.php' !== $hook_suffix ) {
			return;
		}
		$screen = get_current_screen();
		if ( ! $screen || ! Meta::is_supported_type( (string) $screen->post_type ) ) {
			return;
		}
		wp_enqueue_style( 'mbaio-seo-admin', MBAIO_URL . 'modules/seo/assets/seo-admin.css', array(), MBAIO_VERSION );
	}
}
