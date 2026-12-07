<?php
/**
 * Spalte „Letzte Anmeldung“ in der Benutzerliste (sortierbar).
 *
 * Gezählt wird ab dem Einschalten. Ist das Aktivitätsprotokoll vorhanden, übernimmt das
 * Plugin einmalig die letzte dort erfasste Anmeldung jedes Benutzers.
 *
 * @package MediaBees\AIO
 */

namespace MediaBees\AIO\Modules\Enhancements;

use WP_User;
use WP_User_Query;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Letzte Anmeldung.
 */
final class Last_Login {

	/**
	 * Benutzer-Meta mit dem Zeitpunkt (Unix-Zeit).
	 */
	public const META = 'mbaio_last_login';

	/**
	 * Option: Übernahme aus dem Aktivitätsprotokoll erledigt.
	 */
	public const BACKFILL_OPTION = 'mbaio_last_login_backfilled';

	/**
	 * Spalte.
	 */
	private const COLUMN = 'mbaio_last_login';

	/**
	 * Hooks registrieren.
	 */
	public function register(): void {
		add_action( 'wp_login', array( self::class, 'record' ), 10, 2 );
		if ( ! is_admin() ) {
			return;
		}
		add_filter( 'manage_users_columns', array( self::class, 'column' ) );
		add_filter( 'manage_users_custom_column', array( self::class, 'cell' ), 10, 3 );
		add_filter( 'manage_users_sortable_columns', array( self::class, 'sortable' ) );
		add_action( 'pre_get_users', array( self::class, 'order' ) );
		add_action( 'load-users.php', array( self::class, 'backfill' ) );
		add_action( 'admin_head-users.php', array( self::class, 'css' ) );
	}

	/**
	 * Anmeldung speichern.
	 *
	 * @param string  $login Benutzername.
	 * @param WP_User $user  Benutzer.
	 */
	public static function record( $login, $user = null ): void {
		if ( $user instanceof WP_User ) {
			update_user_meta( $user->ID, self::META, time() );
		}
	}

	/**
	 * Spalte anlegen.
	 *
	 * @param array<string, string> $columns Spalten.
	 * @return array<string, string>
	 */
	public static function column( $columns ): array {
		$columns                 = is_array( $columns ) ? $columns : array();
		$columns[ self::COLUMN ] = __( 'Letzte Anmeldung', 'mediabees-all-in-one' );
		return $columns;
	}

	/**
	 * Zelle ausgeben.
	 *
	 * @param string $output  Bisherige Ausgabe.
	 * @param string $column  Spalte.
	 * @param int    $user_id Benutzer.
	 */
	public static function cell( $output, $column, $user_id ): string {
		if ( self::COLUMN !== $column ) {
			return (string) $output;
		}
		$time = (int) get_user_meta( (int) $user_id, self::META, true );
		if ( $time <= 0 ) {
			return '<span aria-hidden="true">–</span><span class="screen-reader-text">' . esc_html__( 'Noch nicht erfasst', 'mediabees-all-in-one' ) . '</span>';
		}
		$date = wp_date( get_option( 'date_format' ) . ', ' . get_option( 'time_format' ), $time );
		/* translators: %s: Zeitspanne, z. B. „3 Tagen“ */
		$ago = sprintf( __( 'vor %s', 'mediabees-all-in-one' ), human_time_diff( $time ) );
		return '<time datetime="' . esc_attr( gmdate( 'c', $time ) ) . '" title="' . esc_attr( (string) $date ) . '">' . esc_html( (string) $date ) . '</time><br><span class="mbaio-last-login__ago">' . esc_html( $ago ) . '</span>';
	}

	/**
	 * Spalte sortierbar machen.
	 *
	 * @param array<string, string> $columns Spalten.
	 * @return array<string, string>
	 */
	public static function sortable( $columns ): array {
		$columns                 = is_array( $columns ) ? $columns : array();
		$columns[ self::COLUMN ] = self::COLUMN;
		return $columns;
	}

	/**
	 * Sortierung: Benutzer ohne Angabe bleiben in der Liste (am Ende bzw. Anfang).
	 *
	 * @param WP_User_Query $query Abfrage.
	 */
	public static function order( $query ): void {
		if ( ! $query instanceof WP_User_Query || self::COLUMN !== $query->get( 'orderby' ) ) {
			return;
		}
		$query->set(
			'meta_query',
			array(
				'relation'       => 'OR',
				'mbaio_ll_has'   => array(
					'key'     => self::META,
					'compare' => 'EXISTS',
					'type'    => 'NUMERIC',
				),
				'mbaio_ll_empty' => array(
					'key'     => self::META,
					'compare' => 'NOT EXISTS',
				),
			)
		);
		$query->set( 'orderby', 'mbaio_ll_has' );
	}

	/**
	 * Einmalig die letzte Anmeldung aus dem Aktivitätsprotokoll übernehmen.
	 */
	public static function backfill(): void {
		global $wpdb;
		if ( get_option( self::BACKFILL_OPTION ) ) {
			return;
		}
		$table = $wpdb->prefix . 'mbaio_activity';
		if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table ) ) ) !== $table ) { // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			return; // Aktivitätsprotokoll (noch) nicht vorhanden – beim nächsten Aufruf erneut prüfen.
		}
		update_option( self::BACKFILL_OPTION, 1, false );
		$rows = $wpdb->get_results( "SELECT user_id, MAX(created) AS last FROM {$table} WHERE area = 'login' AND action = 'login' AND user_id > 0 GROUP BY user_id", ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Fester Tabellenname.
		foreach ( (array) $rows as $row ) {
			$time = strtotime( (string) $row['last'] . ' UTC' );
			$id   = (int) $row['user_id'];
			if ( $time && get_userdata( $id ) && (int) get_user_meta( $id, self::META, true ) < $time ) {
				update_user_meta( $id, self::META, $time );
			}
		}
	}

	/**
	 * Spaltenbreite.
	 */
	public static function css(): void {
		echo '<style>.column-' . esc_attr( self::COLUMN ) . '{width:11rem}.mbaio-last-login__ago{color:#646970;font-size:12px}</style>';
	}

	/**
	 * Gespeicherte Angaben löschen (Deinstallation).
	 */
	public static function uninstall(): void {
		delete_metadata( 'user', 0, self::META, '', true );
		delete_option( self::BACKFILL_OPTION );
	}
}
