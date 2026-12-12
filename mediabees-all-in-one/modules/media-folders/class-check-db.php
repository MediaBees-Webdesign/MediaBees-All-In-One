<?php
/**
 * Medien-Prüfung: Speicher (zwei eigene Tabellen, Zustand und Ergebnis als Optionen).
 *
 * Tabelle „refs“: Fundstellen je Datei (Beitrag, Einstellung, Begriff) mit Stufe
 * 2 = verwendet, 1 = unsicher. Tabelle „files“: Ergebnis je Datei mit Stufe
 * (0 = nirgends gefunden, 1 = unsicher, 2 = verwendet), Größe und Art.
 *
 * @package MediaBees\AIO
 */

namespace MediaBees\AIO\Modules\Media_Folders;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Speicher der Medien-Prüfung.
 */
final class Check_Db {

	public const DB_VERSION     = '1';
	public const DB_OPTION      = 'mbaio_mc_db';
	public const STATE_OPTION   = 'mbaio_mc_state';
	public const SUMMARY_OPTION = 'mbaio_mc_summary';
	public const SEQ_OPTION     = 'mbaio_mc_seq';
	public const LOCK_OPTION    = 'mbaio_mc_lock';

	/**
	 * Stufen.
	 */
	public const UNUSED    = 0;
	public const UNCERTAIN = 1;
	public const USED      = 2;

	/**
	 * Tabellenname.
	 *
	 * @param string $name refs oder files.
	 */
	public static function table( string $name ): string {
		global $wpdb;
		return $wpdb->prefix . 'mbaio_mc_' . ( 'refs' === $name ? 'refs' : 'files' );
	}

	/**
	 * Tabellen anlegen (einmal pro Version).
	 */
	public static function maybe_install(): void {
		if ( self::DB_VERSION === get_option( self::DB_OPTION ) ) {
			return;
		}
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		$c = $wpdb->get_charset_collate();
		dbDelta(
			'CREATE TABLE ' . self::table( 'refs' ) . " (
  scan int(10) unsigned NOT NULL,
  att bigint(20) unsigned NOT NULL,
  src varchar(10) NOT NULL,
  src_id bigint(20) unsigned NOT NULL DEFAULT 0,
  src_key varchar(100) NOT NULL DEFAULT '',
  level tinyint(3) unsigned NOT NULL DEFAULT 2,
  PRIMARY KEY  (scan,att,src,src_id,src_key)
) {$c};"
		);
		dbDelta(
			'CREATE TABLE ' . self::table( 'files' ) . " (
  scan int(10) unsigned NOT NULL,
  att bigint(20) unsigned NOT NULL,
  level tinyint(3) unsigned NOT NULL DEFAULT 0,
  bytes bigint(20) unsigned NOT NULL DEFAULT 0,
  kind varchar(10) NOT NULL DEFAULT '',
  PRIMARY KEY  (scan,att),
  KEY scan_level (scan,level)
) {$c};"
		);
		update_option( self::DB_OPTION, self::DB_VERSION, false );
	}

	/**
	 * Alles entfernen (Deinstallation).
	 */
	public static function drop(): void {
		global $wpdb;
		foreach ( array( 'refs', 'files' ) as $name ) {
			$wpdb->query( 'DROP TABLE IF EXISTS ' . self::table( $name ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared -- Fester Tabellenname.
		}
		foreach ( array( self::DB_OPTION, self::STATE_OPTION, self::SUMMARY_OPTION, self::SEQ_OPTION, self::LOCK_OPTION ) as $option ) {
			delete_option( $option );
		}
	}

	/**
	 * Multisite: Tabellen beim Löschen einer Website mit entfernen.
	 *
	 * @param string[] $tables Tabellen.
	 * @return string[]
	 */
	public static function drop_tables_on_site_delete( $tables ): array {
		$tables   = is_array( $tables ) ? $tables : array();
		$tables[] = self::table( 'refs' );
		$tables[] = self::table( 'files' );
		return $tables;
	}

	/* ---------------------------------------------------------------------
	 * Zustand
	 * ------------------------------------------------------------------- */

	/**
	 * Zustand der laufenden Prüfung.
	 *
	 * @return array{scan:int, phase:string, cursor:int, done:int, total:int, started:int, touched:int, trigger:string}
	 */
	public static function state(): array {
		$raw = get_option( self::STATE_OPTION, array() );
		$raw = is_array( $raw ) ? $raw : array();
		return array(
			'scan'    => (int) ( $raw['scan'] ?? 0 ),
			'phase'   => (string) ( $raw['phase'] ?? '' ),
			'cursor'  => (int) ( $raw['cursor'] ?? 0 ),
			'done'    => (int) ( $raw['done'] ?? 0 ),
			'total'   => (int) ( $raw['total'] ?? 0 ),
			'started' => (int) ( $raw['started'] ?? 0 ),
			'touched' => (int) ( $raw['touched'] ?? 0 ),
			'trigger' => (string) ( $raw['trigger'] ?? '' ),
		);
	}

	/**
	 * Zustand speichern (leer = keine Prüfung).
	 *
	 * @param array<string, mixed> $state Zustand.
	 */
	public static function save_state( array $state ): void {
		update_option( self::STATE_OPTION, $state, false );
	}

	/**
	 * Ergebnis der letzten fertigen Prüfung.
	 *
	 * @return array{scan:int, finished:int, files:int, counts:array<int, int>, bytes:array<int, int>, error:string, error_time:int}
	 */
	public static function summary(): array {
		$raw    = get_option( self::SUMMARY_OPTION, array() );
		$raw    = is_array( $raw ) ? $raw : array();
		$counts = array();
		$bytes  = array();
		foreach ( array( self::UNUSED, self::UNCERTAIN, self::USED ) as $level ) {
			$counts[ $level ] = (int) ( $raw['counts'][ $level ] ?? 0 );
			$bytes[ $level ]  = (int) ( $raw['bytes'][ $level ] ?? 0 );
		}
		return array(
			'scan'       => (int) ( $raw['scan'] ?? 0 ),
			'finished'   => (int) ( $raw['finished'] ?? 0 ),
			'files'      => (int) ( $raw['files'] ?? 0 ),
			'counts'     => $counts,
			'bytes'      => $bytes,
			'error'      => (string) ( $raw['error'] ?? '' ),
			'error_time' => (int) ( $raw['error_time'] ?? 0 ),
		);
	}

	/**
	 * Ergebnis speichern.
	 *
	 * @param array<string, mixed> $summary Ergebnis.
	 */
	public static function save_summary( array $summary ): void {
		update_option( self::SUMMARY_OPTION, $summary, false );
	}

	/**
	 * Zahlen des Ergebnisses neu berechnen (nach der Prüfung und nach dem Löschen).
	 *
	 * @param int $scan Prüfung.
	 */
	public static function recount( int $scan ): void {
		global $wpdb;
		$rows    = $wpdb->get_results( $wpdb->prepare( 'SELECT level, COUNT(*) AS n, COALESCE(SUM(bytes),0) AS b FROM ' . self::table( 'files' ) . ' WHERE scan = %d GROUP BY level', $scan ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared -- Fester Tabellenname.
		$summary = self::summary();
		$counts  = array_fill_keys( array( self::UNUSED, self::UNCERTAIN, self::USED ), 0 );
		$bytes   = $counts;
		foreach ( (array) $rows as $row ) {
			$level = (int) $row['level'];
			if ( isset( $counts[ $level ] ) ) {
				$counts[ $level ] = (int) $row['n'];
				$bytes[ $level ]  = (int) $row['b'];
			}
		}
		$summary['scan']   = $scan;
		$summary['files']  = array_sum( $counts );
		$summary['counts'] = $counts;
		$summary['bytes']  = $bytes;
		self::save_summary( $summary );
	}

	/**
	 * Nächste Prüfungsnummer.
	 */
	public static function next_scan_id(): int {
		$next = (int) get_option( self::SEQ_OPTION, 0 ) + 1;
		update_option( self::SEQ_OPTION, $next, false );
		return $next;
	}

	/**
	 * Sperre, damit nicht zwei Schritte gleichzeitig laufen.
	 *
	 * @param int $seconds Dauer.
	 */
	public static function lock( int $seconds = 90 ): bool {
		$now  = time();
		$lock = (int) get_option( self::LOCK_OPTION, 0 );
		if ( $lock > $now ) {
			return false;
		}
		update_option( self::LOCK_OPTION, $now + $seconds, false );
		return true;
	}

	/**
	 * Sperre lösen.
	 */
	public static function unlock(): void {
		delete_option( self::LOCK_OPTION );
	}

	/* ---------------------------------------------------------------------
	 * Schreiben
	 * ------------------------------------------------------------------- */

	/**
	 * Fundstellen speichern.
	 *
	 * @param int                                                                    $scan Prüfung.
	 * @param array<int, array{att:int, src:string, src_id:int, src_key:string, level:int}> $refs Fundstellen.
	 */
	public static function add_refs( int $scan, array $refs ): void {
		global $wpdb;
		if ( ! $refs ) {
			return;
		}
		$table = self::table( 'refs' );
		foreach ( array_chunk( $refs, 100 ) as $chunk ) {
			$values = array();
			$args   = array();
			foreach ( $chunk as $ref ) {
				$values[] = '(%d, %d, %s, %d, %s, %d)';
				array_push( $args, $scan, $ref['att'], $ref['src'], $ref['src_id'], mb_substr( $ref['src_key'], 0, 100 ), $ref['level'] );
			}
			$wpdb->query( $wpdb->prepare( "INSERT IGNORE INTO {$table} (scan, att, src, src_id, src_key, level) VALUES " . implode( ', ', $values ), $args ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared -- Fester Tabellenname, Platzhalter vorbereitet.
		}
	}

	/**
	 * Höchste Stufe je Datei (aus den Fundstellen).
	 *
	 * @param int   $scan Prüfung.
	 * @param int[] $ids  Dateien.
	 * @return array<int, int> Datei => Stufe.
	 */
	public static function levels( int $scan, array $ids ): array {
		global $wpdb;
		$ids = array_values( array_filter( array_map( 'intval', $ids ) ) );
		if ( ! $ids ) {
			return array();
		}
		$in   = implode( ',', $ids );
		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT att, MAX(level) AS lvl FROM ' . self::table( 'refs' ) . " WHERE scan = %d AND att IN ({$in}) GROUP BY att", $scan ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared -- Fester Tabellenname, IDs als Ganzzahlen.
		$out  = array();
		foreach ( (array) $rows as $row ) {
			$out[ (int) $row['att'] ] = (int) $row['lvl'];
		}
		return $out;
	}

	/**
	 * Ergebnis je Datei speichern.
	 *
	 * @param int                                                       $scan Prüfung.
	 * @param array<int, array{att:int, level:int, bytes:int, kind:string}> $rows Zeilen.
	 */
	public static function add_files( int $scan, array $rows ): void {
		global $wpdb;
		$table = self::table( 'files' );
		foreach ( array_chunk( $rows, 100 ) as $chunk ) {
			$values = array();
			$args   = array();
			foreach ( $chunk as $row ) {
				$values[] = '(%d, %d, %d, %d, %s)';
				array_push( $args, $scan, $row['att'], $row['level'], $row['bytes'], $row['kind'] );
			}
			$wpdb->query( $wpdb->prepare( "INSERT IGNORE INTO {$table} (scan, att, level, bytes, kind) VALUES " . implode( ', ', $values ), $args ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared -- Fester Tabellenname, Platzhalter vorbereitet.
		}
	}

	/**
	 * Daten anderer Prüfungen löschen (0 = alle).
	 *
	 * @param int $keep Prüfung, die bleibt.
	 */
	public static function delete_other_scans( int $keep ): void {
		global $wpdb;
		foreach ( array( 'refs', 'files' ) as $name ) {
			$wpdb->query( $wpdb->prepare( 'DELETE FROM ' . self::table( $name ) . ' WHERE scan <> %d', $keep ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared -- Fester Tabellenname.
		}
	}

	/**
	 * Eine Datei aus dem Ergebnis entfernen (nach dem Löschen).
	 *
	 * @param int $scan Prüfung.
	 * @param int $att  Datei.
	 */
	public static function forget( int $scan, int $att ): void {
		global $wpdb;
		foreach ( array( 'refs', 'files' ) as $name ) {
			$wpdb->query( $wpdb->prepare( 'DELETE FROM ' . self::table( $name ) . ' WHERE scan = %d AND att = %d', $scan, $att ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared -- Fester Tabellenname.
		}
	}

	/* ---------------------------------------------------------------------
	 * Lesen
	 * ------------------------------------------------------------------- */

	/**
	 * Dateien einer Stufe (mit Titel und Datum).
	 *
	 * @param int    $scan   Prüfung.
	 * @param int    $level  Stufe.
	 * @param string $kind   Art oder ''.
	 * @param string $order  size oder date.
	 * @param int    $limit  Anzahl.
	 * @param int    $offset Versatz.
	 * @return array<int, array{att:int, level:int, bytes:int, kind:string, title:string, date:string}>
	 */
	public static function files( int $scan, int $level, string $kind, string $order, int $limit, int $offset ): array {
		global $wpdb;
		$where = $wpdb->prepare( 'f.scan = %d AND f.level = %d', $scan, $level );
		if ( '' !== $kind ) {
			$where .= $wpdb->prepare( ' AND f.kind = %s', $kind );
		}
		$sort = 'date' === $order ? 'p.post_date DESC, f.att DESC' : 'f.bytes DESC, f.att DESC';
		$rows = $wpdb->get_results( 'SELECT f.att, f.level, f.bytes, f.kind, p.post_title AS title, p.post_date AS date FROM ' . self::table( 'files' ) . " f INNER JOIN {$wpdb->posts} p ON p.ID = f.att WHERE {$where} ORDER BY {$sort} LIMIT " . (int) $limit . ' OFFSET ' . (int) $offset, ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared -- Bedingung vorbereitet, Sortierung fest.
		$out  = array();
		foreach ( (array) $rows as $row ) {
			$out[] = array(
				'att'   => (int) $row['att'],
				'level' => (int) $row['level'],
				'bytes' => (int) $row['bytes'],
				'kind'  => (string) $row['kind'],
				'title' => (string) $row['title'],
				'date'  => (string) $row['date'],
			);
		}
		return $out;
	}

	/**
	 * Anzahl und Größe einer Stufe (optional nach Art).
	 *
	 * @param int    $scan  Prüfung.
	 * @param int    $level Stufe.
	 * @param string $kind  Art oder ''.
	 * @return array{n:int, bytes:int}
	 */
	public static function count( int $scan, int $level, string $kind = '' ): array {
		global $wpdb;
		$where = $wpdb->prepare( 'scan = %d AND level = %d', $scan, $level );
		if ( '' !== $kind ) {
			$where .= $wpdb->prepare( ' AND kind = %s', $kind );
		}
		$row = $wpdb->get_row( 'SELECT COUNT(*) AS n, COALESCE(SUM(bytes),0) AS b FROM ' . self::table( 'files' ) . " WHERE {$where}", ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared -- Bedingung vorbereitet.
		return array(
			'n'     => (int) ( $row['n'] ?? 0 ),
			'bytes' => (int) ( $row['b'] ?? 0 ),
		);
	}

	/**
	 * Ergebnis einer Datei.
	 *
	 * @param int $scan Prüfung.
	 * @param int $att  Datei.
	 * @return array{level:int, bytes:int}|null
	 */
	public static function file( int $scan, int $att ): ?array {
		global $wpdb;
		$row = $wpdb->get_row( $wpdb->prepare( 'SELECT level, bytes FROM ' . self::table( 'files' ) . ' WHERE scan = %d AND att = %d', $scan, $att ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared -- Fester Tabellenname.
		return $row ? array(
			'level' => (int) $row['level'],
			'bytes' => (int) $row['bytes'],
		) : null;
	}

	/**
	 * Fundstellen mehrerer Dateien.
	 *
	 * @param int   $scan Prüfung.
	 * @param int[] $ids  Dateien.
	 * @return array<int, array<int, array{src:string, src_id:int, src_key:string, level:int}>>
	 */
	public static function refs( int $scan, array $ids ): array {
		global $wpdb;
		$ids = array_values( array_filter( array_map( 'intval', $ids ) ) );
		if ( ! $ids ) {
			return array();
		}
		$in   = implode( ',', $ids );
		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT att, src, src_id, src_key, level FROM ' . self::table( 'refs' ) . " WHERE scan = %d AND att IN ({$in}) ORDER BY level DESC, src, src_id", $scan ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared -- Fester Tabellenname, IDs als Ganzzahlen.
		$out  = array();
		foreach ( (array) $rows as $row ) {
			$out[ (int) $row['att'] ][] = array(
				'src'     => (string) $row['src'],
				'src_id'  => (int) $row['src_id'],
				'src_key' => (string) $row['src_key'],
				'level'   => (int) $row['level'],
			);
		}
		return $out;
	}
}
