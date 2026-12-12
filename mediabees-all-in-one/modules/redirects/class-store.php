<?php
/**
 * Datenbank-Tabellen des Moduls „Weiterleitungen“ und Zugriff auf die Weiterleitungen.
 *
 * Eigene Tabellen statt Optionen, damit auch tausende Weiterleitungen (z. B. nach einem
 * Relaunch) ohne Ladezeit-Einbußen funktionieren: pro Seitenaufruf genügt eine Abfrage
 * über einen Index.
 *
 * @package MediaBees\AIO
 */

namespace MediaBees\AIO\Modules\Redirects;

use WP_Error;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Speicher für Weiterleitungen.
 */
final class Store {

	/**
	 * Version des Tabellenaufbaus.
	 */
	public const DB_VERSION = '1';

	/**
	 * Option mit der installierten Tabellen-Version.
	 */
	public const DB_OPTION = 'mbaio_redirects_db';

	/**
	 * Option mit der Anzahl der Weiterleitungen (spart Abfragen, wenn es keine gibt).
	 */
	public const COUNT_OPTION = 'mbaio_redirects_count';

	/**
	 * Cache-Gruppe.
	 */
	private const CACHE_GROUP = 'mbaio_redirects';

	/**
	 * Erlaubte Arten.
	 */
	public const TYPES = array( 301, 302, 410 );

	/**
	 * Name der Tabelle mit den Weiterleitungen.
	 */
	public static function table(): string {
		global $wpdb;
		return $wpdb->prefix . 'mbaio_redirects';
	}

	/**
	 * Name der Tabelle mit dem 404-Protokoll.
	 */
	public static function log_table(): string {
		global $wpdb;
		return $wpdb->prefix . 'mbaio_404_log';
	}

	/**
	 * Beschriftungen der Arten.
	 *
	 * @return array<int, string>
	 */
	public static function type_labels(): array {
		return array(
			301 => __( '301 – dauerhaft verschoben', 'mediabees-all-in-one' ),
			302 => __( '302 – vorübergehend verschoben', 'mediabees-all-in-one' ),
			410 => __( '410 – endgültig gelöscht', 'mediabees-all-in-one' ),
		);
	}

	/**
	 * Legt die Tabellen an, falls sie fehlen oder veraltet sind.
	 */
	public static function maybe_install(): void {
		if ( self::DB_VERSION === get_option( self::DB_OPTION ) ) {
			return;
		}
		self::install();
	}

	/**
	 * Tabellen anlegen bzw. aktualisieren (dbDelta).
	 */
	public static function install(): void {
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';

		$charset   = $wpdb->get_charset_collate();
		$redirects = self::table();
		$log       = self::log_table();

		// dbDelta verlangt genau dieses Format (zwei Leerzeichen nach PRIMARY KEY).
		dbDelta(
			"CREATE TABLE {$redirects} (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  source_hash char(32) NOT NULL,
  source text NOT NULL,
  target text NOT NULL,
  type smallint(3) unsigned NOT NULL DEFAULT 301,
  hits bigint(20) unsigned NOT NULL DEFAULT 0,
  last_hit datetime DEFAULT NULL,
  created datetime NOT NULL,
  PRIMARY KEY  (id),
  UNIQUE KEY source_hash (source_hash)
) {$charset};
CREATE TABLE {$log} (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  url_hash char(32) NOT NULL,
  url text NOT NULL,
  referrer varchar(255) NOT NULL DEFAULT '',
  hits bigint(20) unsigned NOT NULL DEFAULT 1,
  first_seen datetime NOT NULL,
  last_seen datetime NOT NULL,
  PRIMARY KEY  (id),
  UNIQUE KEY url_hash (url_hash),
  KEY last_seen (last_seen),
  KEY hits (hits)
) {$charset};"
		);

		update_option( self::DB_OPTION, self::DB_VERSION, true );
		self::refresh_count();
	}

	/**
	 * Multisite: Tabellen beim Löschen einer Website mit entfernen.
	 *
	 * @param string[] $tables Tabellen, die WordPress löscht.
	 * @return string[]
	 */
	public static function drop_tables_on_site_delete( $tables ): array {
		$tables   = is_array( $tables ) ? $tables : array();
		$tables[] = self::table();
		$tables[] = self::log_table();
		return $tables;
	}

	/**
	 * Tabellen und Optionen entfernen (Deinstallation).
	 */
	public static function drop(): void {
		global $wpdb;
		$wpdb->query( 'DROP TABLE IF EXISTS ' . self::table() ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared -- Fester Tabellenname.
		$wpdb->query( 'DROP TABLE IF EXISTS ' . self::log_table() ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared -- Fester Tabellenname.
		delete_option( self::DB_OPTION );
		delete_option( self::COUNT_OPTION );
		delete_transient( Log::FULL_TRANSIENT );
	}

	/**
	 * Anzahl der Weiterleitungen (aus der Option, ohne Datenbankabfrage).
	 */
	public static function count(): int {
		return max( 0, (int) get_option( self::COUNT_OPTION, 0 ) );
	}

	/**
	 * Anzahl neu zählen und Cache ungültig machen.
	 */
	public static function refresh_count(): void {
		global $wpdb;
		$count = (int) $wpdb->get_var( 'SELECT COUNT(*) FROM ' . self::table() ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared -- Fester Tabellenname.
		update_option( self::COUNT_OPTION, $count, true );
		wp_cache_set_last_changed( self::CACHE_GROUP );
	}

	/**
	 * Passende Weiterleitung für einen Schlüssel (mit Objekt-Cache).
	 *
	 * @param string $key Vergleichsschlüssel (Path::key()).
	 * @return array<string, mixed>|null
	 */
	public static function find_by_key( string $key ): ?array {
		global $wpdb;
		$cache_key = $key . ':' . wp_cache_get_last_changed( self::CACHE_GROUP );
		$cached    = wp_cache_get( $cache_key, self::CACHE_GROUP );
		if ( is_array( $cached ) ) {
			return $cached['row'];
		}

		$row = $wpdb->get_row( $wpdb->prepare( 'SELECT id, source, target, type FROM ' . self::table() . ' WHERE source_hash = %s LIMIT 1', $key ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared -- Fester Tabellenname.
		$row = is_array( $row ) ? $row : null;
		// Treffer länger, Fehlanzeigen kürzer zwischenspeichern (viele zufällige Adressen von Bots).
		wp_cache_set( $cache_key, array( 'row' => $row ), self::CACHE_GROUP, null === $row ? 10 * MINUTE_IN_SECONDS : HOUR_IN_SECONDS );
		return $row;
	}

	/**
	 * Eine Weiterleitung anhand der ID.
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
	 * Aufruf zählen.
	 *
	 * @param int $id ID.
	 */
	public static function record_hit( int $id ): void {
		global $wpdb;
		$wpdb->query( $wpdb->prepare( 'UPDATE ' . self::table() . ' SET hits = hits + 1, last_hit = %s WHERE id = %d', current_time( 'mysql', true ), $id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared -- Fester Tabellenname.
	}

	/**
	 * Prüft und speichert eine Weiterleitung (neu oder geändert).
	 *
	 * @param mixed $source_input Alte Adresse.
	 * @param mixed $target_input Ziel.
	 * @param mixed $type_input   Art (301, 302, 410).
	 * @param int   $id           ID beim Bearbeiten, 0 für neu.
	 * @param bool  $overwrite    Vorhandene Weiterleitung mit gleicher alter Adresse überschreiben (CSV-Import).
	 * @param bool  $refresh      Anzahl/Cache danach aktualisieren (beim CSV-Import erst am Ende).
	 * @return array{id:int, created:bool}|WP_Error
	 */
	public static function save( $source_input, $target_input, $type_input, int $id = 0, bool $overwrite = false, bool $refresh = true ) {
		global $wpdb;

		$type = (int) ( is_scalar( $type_input ) && '' !== trim( (string) $type_input ) ? trim( (string) $type_input ) : 301 );
		if ( ! in_array( $type, self::TYPES, true ) ) {
			return new WP_Error( 'mbaio_type', __( 'Die Art muss 301, 302 oder 410 sein.', 'mediabees-all-in-one' ) );
		}

		$source = Path::source_from_input( $source_input );
		if ( is_wp_error( $source ) ) {
			return $source;
		}
		$key = Path::key( $source );

		$target = '';
		if ( 410 !== $type ) {
			$target = Path::target_from_input( $target_input );
			if ( is_wp_error( $target ) ) {
				return $target;
			}
			$target_key = Path::internal_target_key( $target );
			if ( $target_key === $key ) {
				return new WP_Error( 'mbaio_loop', __( 'Alte Adresse und Ziel sind gleich – das würde eine Endlosschleife erzeugen.', 'mediabees-all-in-one' ) );
			}
			if ( '' !== $target_key ) {
				// Schleife A → B → A verhindern.
				$back = $wpdb->get_row( $wpdb->prepare( 'SELECT id, target, type FROM ' . self::table() . ' WHERE source_hash = %s', $target_key ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared -- Fester Tabellenname.
				if ( is_array( $back ) && (int) $back['id'] !== $id && 410 !== (int) $back['type'] && Path::internal_target_key( (string) $back['target'] ) === $key ) {
					return new WP_Error( 'mbaio_loop', __( 'Für das Ziel gibt es bereits eine Weiterleitung zurück auf die alte Adresse – das würde eine Endlosschleife erzeugen.', 'mediabees-all-in-one' ) );
				}
			}
		}

		$existing = $wpdb->get_var( $wpdb->prepare( 'SELECT id FROM ' . self::table() . ' WHERE source_hash = %s', $key ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared -- Fester Tabellenname.
		$existing = null === $existing ? 0 : (int) $existing;

		if ( $existing && $existing !== $id ) {
			if ( ! $overwrite ) {
				return new WP_Error( 'mbaio_duplicate', __( 'Für diese alte Adresse gibt es bereits eine Weiterleitung. Bearbeite bitte die vorhandene.', 'mediabees-all-in-one' ) );
			}
			$id = $existing;
		}

		$data    = array(
			'source_hash' => $key,
			'source'      => $source,
			'target'      => $target,
			'type'        => $type,
		);
		$created = false;

		if ( $id > 0 ) {
			$ok = $wpdb->update( self::table(), $data, array( 'id' => $id ), array( '%s', '%s', '%s', '%d' ), array( '%d' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		} else {
			$data['created'] = current_time( 'mysql', true );
			$ok              = $wpdb->insert( self::table(), $data, array( '%s', '%s', '%s', '%d', '%s' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$id              = (int) $wpdb->insert_id;
			$created         = true;
		}

		if ( false === $ok ) {
			return new WP_Error( 'mbaio_db', __( 'Die Weiterleitung konnte nicht gespeichert werden.', 'mediabees-all-in-one' ) );
		}

		// Erledigt: Eintrag aus dem 404-Protokoll entfernen.
		Log::delete_by_key( $key );

		if ( $refresh ) {
			self::refresh_count();
		}
		return array(
			'id'      => $id,
			'created' => $created,
		);
	}

	/**
	 * Weiterleitungen löschen.
	 *
	 * @param int[] $ids IDs.
	 * @return int Anzahl gelöschter Einträge.
	 */
	public static function delete( array $ids ): int {
		global $wpdb;
		$ids = array_values( array_unique( array_filter( array_map( 'absint', $ids ) ) ) );
		if ( ! $ids ) {
			return 0;
		}
		$placeholders = implode( ',', array_fill( 0, count( $ids ), '%d' ) );
		$deleted      = (int) $wpdb->query( $wpdb->prepare( 'DELETE FROM ' . self::table() . " WHERE id IN ({$placeholders})", $ids ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- Platzhalter werden oben erzeugt.
		self::refresh_count();
		return $deleted;
	}

	/**
	 * Liste für die Verwaltung.
	 *
	 * @param string $search   Suchbegriff (alte Adresse oder Ziel).
	 * @param int    $page     Seite (ab 1).
	 * @param int    $per_page Einträge pro Seite.
	 * @return array{rows:array<int, array<string, mixed>>, total:int}
	 */
	public static function query( string $search, int $page, int $per_page ): array {
		global $wpdb;
		$table  = self::table();
		$where  = '';
		$params = array();
		if ( '' !== $search ) {
			$like   = '%' . $wpdb->esc_like( $search ) . '%';
			$where  = 'WHERE source LIKE %s OR target LIKE %s';
			$params = array( $like, $like );
		}

		$count_sql = "SELECT COUNT(*) FROM {$table} {$where}";
		$total     = (int) ( $params ? $wpdb->get_var( $wpdb->prepare( $count_sql, $params ) ) : $wpdb->get_var( $count_sql ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared -- Fester Tabellenname, Werte vorbereitet.

		$offset = max( 0, ( $page - 1 ) * $per_page );
		$sql    = "SELECT * FROM {$table} {$where} ORDER BY id DESC LIMIT %d OFFSET %d";
		$rows   = $wpdb->get_results( $wpdb->prepare( $sql, array_merge( $params, array( $per_page, $offset ) ) ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared -- Fester Tabellenname, Werte vorbereitet.

		return array(
			'rows'  => is_array( $rows ) ? $rows : array(),
			'total' => $total,
		);
	}

	/**
	 * Alle Weiterleitungen in Blöcken (für den CSV-Export, speicherschonend).
	 *
	 * @param callable $callback Wird pro Zeile aufgerufen.
	 */
	public static function each( callable $callback ): void {
		global $wpdb;
		$last = 0;
		do {
			$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT id, source, target, type FROM ' . self::table() . ' WHERE id > %d ORDER BY id ASC LIMIT 500', $last ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared -- Fester Tabellenname.
			$rows = is_array( $rows ) ? $rows : array();
			foreach ( $rows as $row ) {
				$callback( $row );
				$last = (int) $row['id'];
			}
		} while ( count( $rows ) === 500 );
	}
}
