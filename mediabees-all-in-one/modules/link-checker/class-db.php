<?php
/**
 * Link-Prüfung: Datenbank und gespeicherter Zustand.
 *
 * Je Prüfung (scan_id) gibt es eine Liste der gefundenen Adressen (urls) und ihrer
 * Fundstellen (links). Nach einer abgeschlossenen Prüfung werden ältere Prüfungen gelöscht –
 * bis dahin bleibt das letzte Ergebnis sichtbar.
 *
 * @package MediaBees\AIO
 */

namespace MediaBees\AIO\Modules\Link_Checker;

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
	 * Optionen.
	 */
	public const VERSION_OPTION = 'mbaio_lc_db';
	public const STATE_OPTION   = 'mbaio_lc_state';
	public const SUMMARY_OPTION = 'mbaio_lc_summary';
	public const IGNORED_OPTION = 'mbaio_lc_ignored';
	public const SEQ_OPTION     = 'mbaio_lc_seq';
	public const LOCK_OPTION    = 'mbaio_lc_lock';

	/**
	 * Höchstzahl ausgeblendeter Adressen.
	 */
	public const MAX_IGNORED = 500;

	/**
	 * Status, die als „defekt“ zählen bzw. als „Hinweis“.
	 */
	public const BROKEN = array( 'broken' );
	public const HINTS  = array( 'redirect', 'unknown', 'format' );

	/**
	 * Tabellenname.
	 *
	 * @param string $name urls oder links.
	 */
	public static function table( string $name ): string {
		global $wpdb;
		return $wpdb->prefix . 'mbaio_lc_' . $name;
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
			'CREATE TABLE ' . self::table( 'urls' ) . " (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  scan_id int(10) unsigned NOT NULL,
  url_hash char(32) NOT NULL,
  url text NOT NULL,
  status varchar(10) NOT NULL DEFAULT 'pending',
  code smallint(5) unsigned NOT NULL DEFAULT 0,
  final_url text NULL,
  message varchar(190) NOT NULL DEFAULT '',
  checked_at datetime NULL,
  PRIMARY KEY  (id),
  UNIQUE KEY scan_hash (scan_id,url_hash),
  KEY scan_status (scan_id,status)
) {$c};"
		);
		dbDelta(
			'CREATE TABLE ' . self::table( 'links' ) . " (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  scan_id int(10) unsigned NOT NULL,
  url_id bigint(20) unsigned NOT NULL,
  source_type varchar(10) NOT NULL,
  source_id bigint(20) unsigned NOT NULL,
  kind varchar(10) NOT NULL DEFAULT 'link',
  anchor varchar(190) NOT NULL DEFAULT '',
  PRIMARY KEY  (id),
  UNIQUE KEY occurrence (scan_id,url_id,source_type,source_id,kind),
  KEY url_id (url_id)
) {$c};"
		);
		update_option( self::VERSION_OPTION, self::VERSION, false );
	}

	/**
	 * Tabellen und Daten entfernen.
	 */
	public static function drop(): void {
		global $wpdb;
		foreach ( array( 'urls', 'links' ) as $name ) {
			$wpdb->query( 'DROP TABLE IF EXISTS ' . self::table( $name ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared -- Fester Tabellenname.
		}
		foreach ( array( self::VERSION_OPTION, self::STATE_OPTION, self::SUMMARY_OPTION, self::IGNORED_OPTION, self::SEQ_OPTION, self::LOCK_OPTION ) as $option ) {
			delete_option( $option );
		}
	}

	/**
	 * Multisite: Tabellen beim Löschen einer Website mit entfernen.
	 *
	 * @param mixed $tables Tabellen.
	 * @return array<int, string>
	 */
	public static function drop_tables_on_site_delete( $tables ): array {
		$tables   = is_array( $tables ) ? $tables : array();
		$tables[] = self::table( 'urls' );
		$tables[] = self::table( 'links' );
		return $tables;
	}

	/**
	 * Nächste Nummer für eine Prüfung.
	 */
	public static function next_scan_id(): int {
		$next = (int) get_option( self::SEQ_OPTION, 0 ) + 1;
		update_option( self::SEQ_OPTION, $next, false );
		return $next;
	}

	/**
	 * Fundstellen einer Quelle speichern.
	 *
	 * @param int                                                  $scan        Prüfung.
	 * @param string                                               $source_type post oder menu.
	 * @param int                                                  $source_id   ID der Quelle.
	 * @param array<int, array{url:string, kind:string, text:string}> $items    Gefundene Adressen.
	 */
	public static function add( int $scan, string $source_type, int $source_id, array $items ): void {
		if ( ! $items ) {
			return;
		}
		global $wpdb;
		$urls     = self::table( 'urls' );
		$links    = self::table( 'links' );
		$suppress = $wpdb->suppress_errors( true );
		foreach ( $items as $item ) {
			$hash = md5( $item['url'] );
			$wpdb->query( $wpdb->prepare( "INSERT IGNORE INTO {$urls} (scan_id, url_hash, url) VALUES (%d, %s, %s)", $scan, $hash, $item['url'] ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Fester Tabellenname.
			$url_id = (int) $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$urls} WHERE scan_id = %d AND url_hash = %s", $scan, $hash ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Fester Tabellenname.
			if ( $url_id ) {
				$wpdb->query( $wpdb->prepare( "INSERT IGNORE INTO {$links} (scan_id, url_id, source_type, source_id, kind, anchor) VALUES (%d, %d, %s, %d, %s, %s)", $scan, $url_id, $source_type, $source_id, $item['kind'], self::cut( $item['text'], 190 ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Fester Tabellenname.
			}
		}
		$wpdb->suppress_errors( $suppress );
	}

	/**
	 * Text kürzen (Zeichen, nicht Bytes).
	 *
	 * @param string $text Text.
	 * @param int    $max  Länge.
	 */
	public static function cut( string $text, int $max ): string {
		return function_exists( 'mb_substr' ) ? mb_substr( $text, 0, $max ) : substr( $text, 0, $max );
	}

	/**
	 * Noch nicht geprüfte Adressen.
	 *
	 * @param int $scan  Prüfung.
	 * @param int $limit Anzahl.
	 * @return array<int, array{id:string, url:string}>
	 */
	public static function pending( int $scan, int $limit ): array {
		global $wpdb;
		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT id, url FROM ' . self::table( 'urls' ) . " WHERE scan_id = %d AND status = 'pending' ORDER BY id ASC LIMIT %d", $scan, $limit ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared -- Fester Tabellenname.
		return is_array( $rows ) ? $rows : array();
	}

	/**
	 * Ergebnis einer Adresse speichern.
	 *
	 * @param int                                                   $id     Adresse.
	 * @param array{status:string, code:int, final:string, message:string} $result Ergebnis.
	 */
	public static function save_result( int $id, array $result ): void {
		global $wpdb;
		$wpdb->update( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			self::table( 'urls' ),
			array(
				'status'     => $result['status'],
				'code'       => max( 0, min( 999, $result['code'] ) ),
				'final_url'  => $result['final'],
				'message'    => self::cut( $result['message'], 190 ),
				'checked_at' => current_time( 'mysql', true ),
			),
			array( 'id' => $id ),
			array( '%s', '%d', '%s', '%s', '%s' ),
			array( '%d' )
		);
	}

	/**
	 * Anzahl Adressen einer Prüfung (gesamt und geprüft).
	 *
	 * @param int $scan Prüfung.
	 * @return array{total:int, done:int}
	 */
	public static function progress( int $scan ): array {
		global $wpdb;
		$table = self::table( 'urls' );
		$total = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$table} WHERE scan_id = %d", $scan ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Fester Tabellenname.
		$open  = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$table} WHERE scan_id = %d AND status = 'pending'", $scan ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Fester Tabellenname.
		return array(
			'total' => $total,
			'done'  => $total - $open,
		);
	}

	/**
	 * Zahlen einer Prüfung (ausgeblendete Adressen zählen nicht mit).
	 *
	 * @param int $scan Prüfung.
	 * @return array{total:int, broken:int, hints:int}
	 */
	public static function counts( int $scan ): array {
		global $wpdb;
		$ignored = self::ignored();
		$rows    = $wpdb->get_results( $wpdb->prepare( 'SELECT url_hash, status FROM ' . self::table( 'urls' ) . ' WHERE scan_id = %d', $scan ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared -- Fester Tabellenname.
		$counts  = array(
			'total'  => 0,
			'broken' => 0,
			'hints'  => 0,
		);
		foreach ( (array) $rows as $row ) {
			++$counts['total'];
			if ( isset( $ignored[ $row['url_hash'] ] ) ) {
				continue;
			}
			if ( in_array( $row['status'], self::BROKEN, true ) ) {
				++$counts['broken'];
			} elseif ( in_array( $row['status'], self::HINTS, true ) ) {
				++$counts['hints'];
			}
		}
		return $counts;
	}

	/**
	 * Funde zu Telefon und E-Mail (ausgeblendete zählen nicht mit).
	 *
	 * @param int $scan Prüfung.
	 * @return array{broken:int, hints:int}
	 */
	public static function contact_counts( int $scan ): array {
		global $wpdb;
		$ignored = self::ignored();
		$rows    = $wpdb->get_results( $wpdb->prepare( 'SELECT url, url_hash, status FROM ' . self::table( 'urls' ) . " WHERE scan_id = %d AND status <> 'ok' AND status <> 'pending'", $scan ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared -- Fester Tabellenname.
		$counts  = array(
			'broken' => 0,
			'hints'  => 0,
		);
		foreach ( (array) $rows as $row ) {
			if ( isset( $ignored[ $row['url_hash'] ] ) || ! Contact::handles( (string) $row['url'] ) ) {
				continue;
			}
			if ( in_array( $row['status'], self::BROKEN, true ) ) {
				++$counts['broken'];
			} elseif ( in_array( $row['status'], self::HINTS, true ) ) {
				++$counts['hints'];
			}
		}
		return $counts;
	}

	/**
	 * Adressen einer Prüfung mit bestimmtem Status.
	 *
	 * @param int      $scan     Prüfung.
	 * @param string[] $statuses Status.
	 * @param int      $limit    Höchstzahl.
	 * @return array<int, array<string, string>>
	 */
	public static function results( int $scan, array $statuses, int $limit = 300 ): array {
		global $wpdb;
		$statuses = array_values( array_intersect( $statuses, array_merge( self::BROKEN, self::HINTS, array( 'ok' ) ) ) );
		if ( ! $statuses ) {
			return array();
		}
		$in   = implode( ',', array_fill( 0, count( $statuses ), '%s' ) );
		$args = array_merge( array( $scan ), $statuses, array( $limit ) );
		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT id, url, url_hash, status, code, final_url, message FROM ' . self::table( 'urls' ) . " WHERE scan_id = %d AND status IN ({$in}) ORDER BY url ASC LIMIT %d", $args ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- Fester Tabellenname, Platzhalter für IN.
		return is_array( $rows ) ? $rows : array();
	}

	/**
	 * Adressen anhand ihrer Kennungen (für „Ausgeblendet“).
	 *
	 * @param int      $scan   Prüfung.
	 * @param string[] $hashes Kennungen.
	 * @return array<int, array<string, string>>
	 */
	public static function by_hashes( int $scan, array $hashes ): array {
		global $wpdb;
		$hashes = array_values( array_filter( $hashes, static fn( $h ) => is_string( $h ) && preg_match( '/^[a-f0-9]{32}$/', $h ) ) );
		if ( ! $hashes ) {
			return array();
		}
		$in   = implode( ',', array_fill( 0, count( $hashes ), '%s' ) );
		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT id, url, url_hash, status, code, final_url, message FROM ' . self::table( 'urls' ) . " WHERE scan_id = %d AND url_hash IN ({$in}) ORDER BY url ASC", array_merge( array( $scan ), $hashes ) ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- Fester Tabellenname, Platzhalter für IN.
		return is_array( $rows ) ? $rows : array();
	}

	/**
	 * Fundstellen zu Adressen.
	 *
	 * @param int   $scan Prüfung.
	 * @param int[] $ids  Adressen.
	 * @return array<int, array<int, array<string, string>>> url_id => Fundstellen.
	 */
	public static function sources( int $scan, array $ids ): array {
		global $wpdb;
		$ids = array_values( array_filter( array_map( 'intval', $ids ) ) );
		if ( ! $ids ) {
			return array();
		}
		$in   = implode( ',', array_fill( 0, count( $ids ), '%d' ) );
		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT url_id, source_type, source_id, kind, anchor FROM ' . self::table( 'links' ) . " WHERE scan_id = %d AND url_id IN ({$in}) ORDER BY source_type ASC, source_id ASC", array_merge( array( $scan ), $ids ) ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- Fester Tabellenname, Platzhalter für IN.
		$map  = array();
		foreach ( (array) $rows as $row ) {
			$map[ (int) $row['url_id'] ][] = $row;
		}
		return $map;
	}

	/**
	 * Alle Prüfungen außer einer löschen.
	 *
	 * @param int $keep Prüfung, die bleibt (0 = alle löschen).
	 */
	public static function delete_other_scans( int $keep ): void {
		global $wpdb;
		foreach ( array( 'urls', 'links' ) as $name ) {
			$wpdb->query( $wpdb->prepare( 'DELETE FROM ' . self::table( $name ) . ' WHERE scan_id <> %d', $keep ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared -- Fester Tabellenname.
		}
	}

	/**
	 * Eine Prüfung löschen.
	 *
	 * @param int $scan Prüfung.
	 */
	public static function delete_scan( int $scan ): void {
		global $wpdb;
		foreach ( array( 'urls', 'links' ) as $name ) {
			$wpdb->query( $wpdb->prepare( 'DELETE FROM ' . self::table( $name ) . ' WHERE scan_id = %d', $scan ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared -- Fester Tabellenname.
		}
	}

	/**
	 * Laufende Prüfung.
	 *
	 * @return array<string, mixed>
	 */
	public static function state(): array {
		$state = get_option( self::STATE_OPTION, array() );
		$state = is_array( $state ) ? $state : array();
		return array_merge(
			array(
				'scan'    => 0,
				'phase'   => '',
				'cursor'  => 0,
				'started' => 0,
				'touched' => 0,
				'trigger' => '',
			),
			$state
		);
	}

	/**
	 * Zustand speichern.
	 *
	 * @param array<string, mixed> $state Zustand.
	 */
	public static function save_state( array $state ): void {
		update_option( self::STATE_OPTION, $state, false );
	}

	/**
	 * Ergebnis der letzten abgeschlossenen Prüfung (für Dashboard und Menü).
	 *
	 * @return array{scan:int, finished:int, total:int, broken:int, hints:int, error:string, error_time:int}
	 */
	public static function summary(): array {
		$summary = get_option( self::SUMMARY_OPTION, array() );
		$summary = is_array( $summary ) ? $summary : array();
		return array(
			'scan'       => (int) ( $summary['scan'] ?? 0 ),
			'finished'   => (int) ( $summary['finished'] ?? 0 ),
			'total'      => (int) ( $summary['total'] ?? 0 ),
			'broken'     => (int) ( $summary['broken'] ?? 0 ),
			'hints'      => (int) ( $summary['hints'] ?? 0 ),
			'error'      => (string) ( $summary['error'] ?? '' ),
			'error_time' => (int) ( $summary['error_time'] ?? 0 ),
		);
	}

	/**
	 * Ergebnis speichern.
	 *
	 * @param array<string, mixed> $summary Ergebnis.
	 */
	public static function save_summary( array $summary ): void {
		update_option( self::SUMMARY_OPTION, $summary, true );
	}

	/**
	 * Ausgeblendete Adressen (Kennung => Adresse).
	 *
	 * @return array<string, string>
	 */
	public static function ignored(): array {
		$list = get_option( self::IGNORED_OPTION, array() );
		$out  = array();
		foreach ( is_array( $list ) ? $list : array() as $hash => $url ) {
			if ( is_string( $hash ) && preg_match( '/^[a-f0-9]{32}$/', $hash ) && is_string( $url ) ) {
				$out[ $hash ] = $url;
			}
		}
		return $out;
	}

	/**
	 * Adresse aus- oder wieder einblenden.
	 *
	 * @param string $hash   Kennung.
	 * @param string $url    Adresse.
	 * @param bool   $ignore Ausblenden?
	 */
	public static function set_ignored( string $hash, string $url, bool $ignore ): bool {
		$list = self::ignored();
		if ( $ignore ) {
			if ( ! isset( $list[ $hash ] ) && count( $list ) >= self::MAX_IGNORED ) {
				return false;
			}
			$list[ $hash ] = $url;
		} else {
			unset( $list[ $hash ] );
		}
		update_option( self::IGNORED_OPTION, $list, false );
		return true;
	}

	/**
	 * Sperre setzen, damit nicht zwei Schritte gleichzeitig laufen.
	 *
	 * @param int $seconds Gültigkeit.
	 */
	public static function lock( int $seconds = 90 ): bool {
		if ( add_option( self::LOCK_OPTION, time() + $seconds, '', false ) ) {
			return true;
		}
		$until = (int) get_option( self::LOCK_OPTION, 0 );
		if ( $until < time() ) {
			delete_option( self::LOCK_OPTION );
			return add_option( self::LOCK_OPTION, time() + $seconds, '', false );
		}
		return false;
	}

	/**
	 * Sperre aufheben.
	 */
	public static function unlock(): void {
		delete_option( self::LOCK_OPTION );
	}
}
