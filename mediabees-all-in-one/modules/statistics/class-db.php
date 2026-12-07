<?php
/**
 * Statistik: Datenbank.
 *
 * Gespeichert werden nur Tagessummen (gesamt, je Seite, je Herkunft/Gerät) – keine einzelnen
 * Aufrufe, keine IP-Adressen. Für das Zählen der Besucher eines Tages liegt kurzzeitig ein
 * verschlüsselter Tageswert vor, der nach dem Folgetag gelöscht wird.
 *
 * @package MediaBees\AIO
 */

namespace MediaBees\AIO\Modules\Statistics;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Datenbank.
 */
final class Db {

	/**
	 * Version des Tabellenaufbaus.
	 */
	public const VERSION = '1';

	/**
	 * Option mit der installierten Version.
	 */
	public const VERSION_OPTION = 'mbaio_stats_db';

	/**
	 * Aufbewahrung in Monaten.
	 */
	public const RETENTION_MONTHS = 25;

	/**
	 * Tabellennamen.
	 *
	 * @param string $name days, pages, dims oder seen.
	 */
	public static function table( string $name ): string {
		global $wpdb;
		return $wpdb->prefix . 'mbaio_stats_' . $name;
	}

	/**
	 * Tabellen anlegen, falls nötig.
	 */
	public static function maybe_install(): void {
		if ( self::VERSION === get_option( self::VERSION_OPTION ) ) {
			return;
		}
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		$c = $wpdb->get_charset_collate();
		dbDelta(
			'CREATE TABLE ' . self::table( 'days' ) . " (
  day date NOT NULL,
  views int(10) unsigned NOT NULL DEFAULT 0,
  visitors int(10) unsigned NOT NULL DEFAULT 0,
  PRIMARY KEY  (day)
) {$c};"
		);
		dbDelta(
			'CREATE TABLE ' . self::table( 'pages' ) . " (
  day date NOT NULL,
  path_hash char(32) NOT NULL,
  post_id bigint(20) unsigned NOT NULL DEFAULT 0,
  path varchar(255) NOT NULL DEFAULT '',
  views int(10) unsigned NOT NULL DEFAULT 0,
  visitors int(10) unsigned NOT NULL DEFAULT 0,
  PRIMARY KEY  (day,path_hash),
  KEY path_hash (path_hash)
) {$c};"
		);
		dbDelta(
			'CREATE TABLE ' . self::table( 'dims' ) . " (
  day date NOT NULL,
  dim varchar(10) NOT NULL,
  value varchar(100) NOT NULL,
  hits int(10) unsigned NOT NULL DEFAULT 0,
  PRIMARY KEY  (day,dim,value)
) {$c};"
		);
		dbDelta(
			'CREATE TABLE ' . self::table( 'seen' ) . " (
  day date NOT NULL,
  vhash char(16) NOT NULL,
  path_hash char(32) NOT NULL DEFAULT '',
  PRIMARY KEY  (day,vhash,path_hash)
) {$c};"
		);
		update_option( self::VERSION_OPTION, self::VERSION, true );
	}

	/**
	 * Tabellen entfernen.
	 */
	public static function drop(): void {
		global $wpdb;
		foreach ( array( 'days', 'pages', 'dims', 'seen' ) as $name ) {
			$wpdb->query( 'DROP TABLE IF EXISTS ' . self::table( $name ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared -- Fester Tabellenname.
		}
		delete_option( self::VERSION_OPTION );
	}

	/**
	 * Multisite: Tabellen beim Löschen einer Website mit entfernen.
	 *
	 * @param string[] $tables Tabellen.
	 * @return string[]
	 */
	public static function drop_tables_on_site_delete( $tables ): array {
		$tables = is_array( $tables ) ? $tables : array();
		foreach ( array( 'days', 'pages', 'dims', 'seen' ) as $name ) {
			$tables[] = self::table( $name );
		}
		return $tables;
	}

	/**
	 * Alle Zahlen löschen (Tabellen bleiben).
	 */
	public static function clear(): void {
		global $wpdb;
		foreach ( array( 'days', 'pages', 'dims', 'seen' ) as $name ) {
			$wpdb->query( 'DELETE FROM ' . self::table( $name ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared -- Fester Tabellenname.
		}
	}

	/**
	 * Einen Aufruf zählen.
	 *
	 * @param string $day     Tag (JJJJ-MM-TT, Zeitzone der Website).
	 * @param string $vhash   Verschlüsselter Tageswert des Besuchers.
	 * @param string $path    Pfad der Seite.
	 * @param int    $post_id Beitrags-ID oder 0.
	 * @param string $source  Herkunft (nur beim ersten Aufruf des Tages gezählt).
	 * @param string $device  Gerät (nur beim ersten Aufruf des Tages gezählt).
	 */
	public static function record( string $day, string $vhash, string $path, int $post_id, string $source, string $device ): void {
		global $wpdb;
		$seen      = self::table( 'seen' );
		$path_hash = md5( $path );
		$suppress  = $wpdb->suppress_errors( true );

		// Neuer Besucher heute? Neuer Besucher dieser Seite heute?
		$new_visitor = 1 === (int) $wpdb->query( $wpdb->prepare( "INSERT IGNORE INTO {$seen} (day, vhash, path_hash) VALUES (%s, %s, '')", $day, $vhash ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Fester Tabellenname.
		$new_page    = 1 === (int) $wpdb->query( $wpdb->prepare( "INSERT IGNORE INTO {$seen} (day, vhash, path_hash) VALUES (%s, %s, %s)", $day, $vhash, $path_hash ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Fester Tabellenname.
		$add_v       = $new_visitor ? 1 : 0;
		$add_p       = $new_page ? 1 : 0;

		$days  = self::table( 'days' );
		$pages = self::table( 'pages' );
		$wpdb->query( $wpdb->prepare( "INSERT INTO {$days} (day, views, visitors) VALUES (%s, 1, %d) ON DUPLICATE KEY UPDATE views = views + 1, visitors = visitors + %d", $day, $add_v, $add_v ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Fester Tabellenname.
		$wpdb->query( $wpdb->prepare( "INSERT INTO {$pages} (day, path_hash, post_id, path, views, visitors) VALUES (%s, %s, %d, %s, 1, %d) ON DUPLICATE KEY UPDATE views = views + 1, visitors = visitors + %d, post_id = %d", $day, $path_hash, $post_id, $path, $add_p, $add_p, $post_id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Fester Tabellenname.

		if ( $new_visitor ) {
			$dims   = self::table( 'dims' );
			$source = self::limit_sources( $day, $source );
			foreach ( array( 'source' => $source, 'device' => $device ) as $dim => $value ) {
				$wpdb->query( $wpdb->prepare( "INSERT INTO {$dims} (day, dim, value, hits) VALUES (%s, %s, %s, 1) ON DUPLICATE KEY UPDATE hits = hits + 1", $day, $dim, $value ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Fester Tabellenname.
			}
		}
		$wpdb->suppress_errors( $suppress );
	}

	/**
	 * Übernommene Tageswerte speichern – nur, wenn es für den Tag noch keine Zahlen gibt.
	 *
	 * @param string                                                                                                                                                                     $day  Tag.
	 * @param array{views:int, visitors:int, pages:array<int, array{path:string, post_id:int, views:int, visitors:int}>, sources:array<string, int>, devices:array<string, int>} $data Werte.
	 * @return bool Gespeichert?
	 */
	public static function import_day( string $day, array $data ): bool {
		global $wpdb;
		$days = self::table( 'days' );
		if ( 1 !== (int) $wpdb->query( $wpdb->prepare( "INSERT IGNORE INTO {$days} (day, views, visitors) VALUES (%s, %d, %d)", $day, $data['views'], $data['visitors'] ) ) ) { // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Fester Tabellenname.
			return false;
		}
		$pages = self::table( 'pages' );
		foreach ( $data['pages'] as $page ) {
			$wpdb->query( $wpdb->prepare( "INSERT INTO {$pages} (day, path_hash, post_id, path, views, visitors) VALUES (%s, %s, %d, %s, %d, %d) ON DUPLICATE KEY UPDATE views = views + %d, visitors = visitors + %d", $day, md5( $page['path'] ), $page['post_id'], $page['path'], $page['views'], $page['visitors'], $page['views'], $page['visitors'] ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Fester Tabellenname.
		}
		$dims = self::table( 'dims' );
		foreach ( array( 'source' => $data['sources'], 'device' => $data['devices'] ) as $dim => $values ) {
			foreach ( $values as $value => $hits ) {
				$wpdb->query( $wpdb->prepare( "INSERT INTO {$dims} (day, dim, value, hits) VALUES (%s, %s, %s, %d) ON DUPLICATE KEY UPDATE hits = hits + %d", $day, $dim, mb_substr( (string) $value, 0, 100 ), $hits, $hits ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Fester Tabellenname.
			}
		}
		return true;
	}

	/**
	 * Gibt es für den Tag schon Zahlen?
	 *
	 * @param string $day Tag.
	 */
	public static function has_day( string $day ): bool {
		global $wpdb;
		return (bool) $wpdb->get_var( $wpdb->prepare( 'SELECT 1 FROM ' . self::table( 'days' ) . ' WHERE day = %s', $day ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared -- Fester Tabellenname.
	}

	/**
	 * Höchstzahl verschiedener anderer Websites pro Tag. Jede weitere zählt als „Weitere Websites“,
	 * damit gefälschte Herkunftsangaben die Tabelle nicht unbegrenzt wachsen lassen.
	 */
	public const MAX_SITE_SOURCES = 100;

	/**
	 * Herkunft begrenzen: neue „site:…“-Werte nur, solange die Tagesgrenze nicht erreicht ist.
	 *
	 * @param string $day    Tag.
	 * @param string $source Herkunft.
	 */
	private static function limit_sources( string $day, string $source ): string {
		if ( 0 !== strpos( $source, 'site:' ) || 'site:*' === $source ) {
			return $source;
		}
		global $wpdb;
		$dims = self::table( 'dims' );
		$has  = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$dims} WHERE day = %s AND dim = 'source' AND value = %s", $day, $source ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Fester Tabellenname.
		if ( $has > 0 ) {
			return $source;
		}
		$count = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$dims} WHERE day = %s AND dim = 'source' AND value LIKE %s", $day, $wpdb->esc_like( 'site:' ) . '%' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Fester Tabellenname.
		return $count >= self::MAX_SITE_SOURCES ? 'site:*' : $source;
	}

	/**
	 * Erster Tag, der noch aufbewahrt wird (Monatsanfang vor 25 Monaten).
	 */
	public static function retention_start(): string {
		$today = current_time( 'Y-m-d' );
		return gmdate( 'Y-m-01', (int) strtotime( substr( $today, 0, 7 ) . '-01 -' . self::RETENTION_MONTHS . ' months' ) );
	}

	/**
	 * Aufräumen: Tagesschlüssel und Tageswerte der Besucher vom Vortag löschen, Zahlen nach 25 Monaten.
	 */
	public static function cleanup(): void {
		global $wpdb;
		Tracker::forget( current_time( 'Y-m-d' ) );
		foreach ( array( 'days', 'pages', 'dims' ) as $name ) {
			$wpdb->query( $wpdb->prepare( 'DELETE FROM ' . self::table( $name ) . ' WHERE day < %s', self::retention_start() ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared -- Fester Tabellenname.
		}
	}

	/**
	 * Tageswerte der Besucher löschen (alle oder alle vor einem Tag).
	 *
	 * @param string $keep_day Tag, der bleibt, oder ''.
	 */
	public static function forget_visitors( string $keep_day = '' ): void {
		global $wpdb;
		$suppress = $wpdb->suppress_errors( true );
		if ( '' === $keep_day ) {
			$wpdb->query( 'DELETE FROM ' . self::table( 'seen' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared -- Fester Tabellenname.
		} else {
			$wpdb->query( $wpdb->prepare( 'DELETE FROM ' . self::table( 'seen' ) . ' WHERE day < %s', $keep_day ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared -- Fester Tabellenname.
		}
		$wpdb->suppress_errors( $suppress );
	}

	/* ---------------------------------------------------------------------
	 * Abfragen
	 * ------------------------------------------------------------------- */

	/**
	 * Summen eines Zeitraums.
	 *
	 * @param string $from Erster Tag.
	 * @param string $to   Letzter Tag.
	 * @return array{views:int, visitors:int}
	 */
	public static function totals( string $from, string $to ): array {
		global $wpdb;
		$row = $wpdb->get_row( $wpdb->prepare( 'SELECT COALESCE(SUM(views),0) AS views, COALESCE(SUM(visitors),0) AS visitors FROM ' . self::table( 'days' ) . ' WHERE day BETWEEN %s AND %s', $from, $to ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared -- Fester Tabellenname.
		return array(
			'views'    => (int) ( $row['views'] ?? 0 ),
			'visitors' => (int) ( $row['visitors'] ?? 0 ),
		);
	}

	/**
	 * Tageswerte eines Zeitraums (fehlende Tage mit 0 aufgefüllt).
	 *
	 * @param string $from Erster Tag.
	 * @param string $to   Letzter Tag.
	 * @return array<string, array{views:int, visitors:int}> Tag => Werte.
	 */
	public static function daily( string $from, string $to ): array {
		global $wpdb;
		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT day, views, visitors FROM ' . self::table( 'days' ) . ' WHERE day BETWEEN %s AND %s', $from, $to ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared -- Fester Tabellenname.
		$map  = array();
		foreach ( (array) $rows as $row ) {
			$map[ substr( (string) $row['day'], 0, 10 ) ] = array(
				'views'    => (int) $row['views'],
				'visitors' => (int) $row['visitors'],
			);
		}
		$out = array();
		$ts  = strtotime( $from . ' 00:00:00 UTC' );
		$end = strtotime( $to . ' 00:00:00 UTC' );
		$i   = 0;
		while ( $ts <= $end && $i++ < 800 ) {
			$day         = gmdate( 'Y-m-d', $ts );
			$out[ $day ] = $map[ $day ] ?? array(
				'views'    => 0,
				'visitors' => 0,
			);
			$ts         += DAY_IN_SECONDS;
		}
		return $out;
	}

	/**
	 * Meistbesuchte Seiten.
	 *
	 * @param string $from  Erster Tag.
	 * @param string $to    Letzter Tag.
	 * @param int    $limit Anzahl (0 = alle).
	 * @return array<int, array{path:string, post_id:int, views:int, visitors:int}>
	 */
	public static function pages( string $from, string $to, int $limit = 25 ): array {
		global $wpdb;
		$sql = 'SELECT path_hash, MAX(path) AS path, MAX(post_id) AS post_id, SUM(views) AS views, SUM(visitors) AS visitors FROM ' . self::table( 'pages' ) . ' WHERE day BETWEEN %s AND %s GROUP BY path_hash ORDER BY views DESC, visitors DESC';
		if ( $limit > 0 ) {
			$sql .= ' LIMIT ' . (int) $limit;
		}
		$rows = $wpdb->get_results( $wpdb->prepare( $sql, $from, $to ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared -- Fester Tabellenname, Grenze als Ganzzahl.
		$out  = array();
		foreach ( (array) $rows as $row ) {
			$out[] = array(
				'path'     => (string) $row['path'],
				'post_id'  => (int) $row['post_id'],
				'views'    => (int) $row['views'],
				'visitors' => (int) $row['visitors'],
			);
		}
		return $out;
	}

	/**
	 * Herkunft oder Geräte.
	 *
	 * @param string $dim  source oder device.
	 * @param string $from Erster Tag.
	 * @param string $to   Letzter Tag.
	 * @return array<string, int> Wert => Anzahl (absteigend).
	 */
	public static function dims( string $dim, string $from, string $to ): array {
		global $wpdb;
		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT value, SUM(hits) AS hits FROM ' . self::table( 'dims' ) . ' WHERE dim = %s AND day BETWEEN %s AND %s GROUP BY value ORDER BY hits DESC', $dim, $from, $to ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared -- Fester Tabellenname.
		$out  = array();
		foreach ( (array) $rows as $row ) {
			$out[ (string) $row['value'] ] = (int) $row['hits'];
		}
		return $out;
	}

	/**
	 * Erster Tag mit Daten (oder leer).
	 */
	public static function first_day(): string {
		global $wpdb;
		return (string) $wpdb->get_var( 'SELECT MIN(day) FROM ' . self::table( 'days' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared -- Fester Tabellenname.
	}
}
