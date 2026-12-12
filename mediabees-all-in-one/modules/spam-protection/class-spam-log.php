<?php
/**
 * Spam-Protokoll: blockierte Formular-Nachrichten mit Grund und Inhalt, damit
 * versehentlich blockierte echte Anfragen nachträglich zugestellt werden können.
 * Keine IP-Adressen. Einträge werden nach der eingestellten Zeit automatisch gelöscht.
 *
 * @package MediaBees\AIO
 */

namespace MediaBees\AIO\Modules\Spam_Protection;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Spam-Protokoll.
 */
final class Spam_Log {

	/**
	 * Version des Tabellenaufbaus.
	 */
	public const DB_VERSION = '1';

	/**
	 * Option mit der installierten Tabellen-Version.
	 */
	public const DB_OPTION = 'mbaio_spam_log_db';

	/**
	 * Höchstzahl an Einträgen.
	 */
	public const MAX_ROWS = 5000;

	/**
	 * Höchstgröße der gespeicherten Felder (Bytes).
	 */
	private const MAX_FIELDS_BYTES = 20000;

	/**
	 * Tabellenname.
	 */
	public static function table(): string {
		global $wpdb;
		return $wpdb->prefix . 'mbaio_spam_log';
	}

	/**
	 * Tabelle anlegen, falls nötig.
	 */
	public static function maybe_install(): void {
		if ( self::DB_VERSION === get_option( self::DB_OPTION ) ) {
			return;
		}
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		$table   = self::table();
		$charset = $wpdb->get_charset_collate();
		dbDelta(
			"CREATE TABLE {$table} (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  created_at datetime NOT NULL,
  form_name varchar(190) NOT NULL DEFAULT '',
  post_id bigint(20) unsigned NOT NULL DEFAULT 0,
  page_url varchar(500) NOT NULL DEFAULT '',
  reason varchar(20) NOT NULL DEFAULT '',
  detail varchar(255) NOT NULL DEFAULT '',
  fields longtext NOT NULL,
  email_to varchar(255) NOT NULL DEFAULT '',
  status varchar(10) NOT NULL DEFAULT 'blocked',
  PRIMARY KEY  (id),
  KEY created_at (created_at)
) {$charset};"
		);
		update_option( self::DB_OPTION, self::DB_VERSION, true );
	}

	/**
	 * Tabelle entfernen (Deinstallation).
	 */
	public static function drop(): void {
		global $wpdb;
		$wpdb->query( 'DROP TABLE IF EXISTS ' . self::table() ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared -- Fester Tabellenname.
		delete_option( self::DB_OPTION );
	}

	/**
	 * Multisite: Tabelle beim Löschen einer Website mit entfernen.
	 *
	 * @param string[] $tables Tabellen.
	 * @return string[]
	 */
	public static function drop_tables_on_site_delete( $tables ): array {
		$tables   = is_array( $tables ) ? $tables : array();
		$tables[] = self::table();
		return $tables;
	}

	/**
	 * Text auf eine Zeile bringen und kürzen.
	 *
	 * @param mixed $text Text.
	 * @param int   $max  Höchstlänge.
	 */
	private static function clip( $text, int $max ): string {
		$text = is_scalar( $text ) ? (string) $text : '';
		$text = wp_check_invalid_utf8( (string) preg_replace( '/[\x00-\x1F\x7F]+/', ' ', $text ) );
		return mb_substr( trim( $text ), 0, $max, 'UTF-8' );
	}

	/**
	 * Blockierte Nachricht speichern.
	 *
	 * @param array<string, mixed>               $meta   form_name, post_id, page_url, reason, detail, email_to.
	 * @param array<int, array{label:string, value:string}> $fields Feldbeschriftung und Wert.
	 */
	public static function add( array $meta, array $fields ): void {
		global $wpdb;
		$clean = array();
		foreach ( $fields as $field ) {
			$clean[] = array(
				'label' => self::clip( $field['label'] ?? '', 190 ),
				'value' => mb_substr( wp_check_invalid_utf8( (string) ( $field['value'] ?? '' ) ), 0, 5000, 'UTF-8' ),
			);
		}
		$json = (string) wp_json_encode( $clean, JSON_UNESCAPED_UNICODE );
		if ( strlen( $json ) > self::MAX_FIELDS_BYTES ) {
			$json = (string) wp_json_encode( array( array( 'label' => '', 'value' => mb_strcut( $json, 0, self::MAX_FIELDS_BYTES - 100, 'UTF-8' ) ) ), JSON_UNESCAPED_UNICODE );
		}

		$suppress = $wpdb->suppress_errors( true );
		$wpdb->insert( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			self::table(),
			array(
				'created_at' => current_time( 'mysql', true ),
				'form_name'  => self::clip( $meta['form_name'] ?? '', 190 ),
				'post_id'    => absint( $meta['post_id'] ?? 0 ),
				'page_url'   => self::clip( esc_url_raw( (string) ( $meta['page_url'] ?? '' ) ), 500 ),
				'reason'     => self::clip( $meta['reason'] ?? '', 20 ),
				'detail'     => self::clip( $meta['detail'] ?? '', 255 ),
				'fields'     => $json,
				'email_to'   => self::clip( $meta['email_to'] ?? '', 255 ),
				'status'     => 'blocked',
			),
			array( '%s', '%s', '%d', '%s', '%s', '%s', '%s', '%s', '%s' )
		);
		$wpdb->suppress_errors( $suppress );
		if ( 1 === wp_rand( 1, 50 ) ) {
			self::cap();
		}
	}

	/**
	 * Einen Eintrag lesen.
	 *
	 * @param int $id ID.
	 * @return array<string, mixed>|null
	 */
	public static function get( int $id ): ?array {
		global $wpdb;
		$row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . self::table() . ' WHERE id = %d', $id ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared -- Fester Tabellenname.
		return is_array( $row ) ? $row : null;
	}

	/**
	 * Felder eines Eintrags.
	 *
	 * @param array<string, mixed> $row Eintrag.
	 * @return array<int, array{label:string, value:string}>
	 */
	public static function fields( array $row ): array {
		$data = json_decode( (string) ( $row['fields'] ?? '' ), true );
		if ( ! is_array( $data ) ) {
			return array();
		}
		$out = array();
		foreach ( $data as $field ) {
			if ( is_array( $field ) ) {
				$out[] = array(
					'label' => (string) ( $field['label'] ?? '' ),
					'value' => (string) ( $field['value'] ?? '' ),
				);
			}
		}
		return $out;
	}

	/**
	 * Als zugestellt markieren.
	 *
	 * @param int $id ID.
	 */
	public static function mark_delivered( int $id ): void {
		global $wpdb;
		$wpdb->update( self::table(), array( 'status' => 'delivered' ), array( 'id' => $id ), array( '%s' ), array( '%d' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	}

	/**
	 * Einen Eintrag löschen.
	 *
	 * @param int $id ID.
	 */
	public static function delete( int $id ): void {
		global $wpdb;
		$wpdb->delete( self::table(), array( 'id' => $id ), array( '%d' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	}

	/**
	 * Protokoll leeren.
	 */
	public static function clear(): void {
		global $wpdb;
		$wpdb->query( 'DELETE FROM ' . self::table() ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared -- Fester Tabellenname.
	}

	/**
	 * Alte Einträge löschen.
	 *
	 * @param int $days Aufbewahrung in Tagen.
	 */
	public static function prune( int $days ): void {
		global $wpdb;
		$cutoff = gmdate( 'Y-m-d H:i:s', time() - max( 1, $days ) * DAY_IN_SECONDS );
		$wpdb->query( $wpdb->prepare( 'DELETE FROM ' . self::table() . ' WHERE created_at < %s', $cutoff ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared -- Fester Tabellenname.
		self::cap();
	}

	/**
	 * Höchstzahl einhalten.
	 */
	public static function cap(): void {
		global $wpdb;
		$table = self::table();
		$limit = $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$table} ORDER BY id DESC LIMIT 1 OFFSET %d", self::MAX_ROWS ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Fester Tabellenname.
		if ( null !== $limit ) {
			$wpdb->query( $wpdb->prepare( "DELETE FROM {$table} WHERE id <= %d", (int) $limit ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Fester Tabellenname.
		}
	}

	/**
	 * Liste für die Verwaltung.
	 *
	 * @param int $page     Seite (ab 1).
	 * @param int $per_page Pro Seite.
	 * @return array{rows:array<int, array<string, mixed>>, total:int}
	 */
	public static function query( int $page, int $per_page ): array {
		global $wpdb;
		$table = self::table();
		$total = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$table}" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Fester Tabellenname.
		$rows  = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$table} ORDER BY id DESC LIMIT %d OFFSET %d", $per_page, max( 0, ( $page - 1 ) * $per_page ) ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Fester Tabellenname.
		return array(
			'rows'  => is_array( $rows ) ? $rows : array(),
			'total' => $total,
		);
	}
}
