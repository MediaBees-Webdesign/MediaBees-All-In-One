<?php
/**
 * Statistik-Übernahme: Burst Statistics.
 *
 * Tabellen: burst_statistics (eine Zeile pro Aufruf, Unix-Zeit in „time“, Besucher über „uid“
 * bzw. ab 3.7 „uid_id“), burst_sessions (Verweis und Gerät der Sitzung; bei alten Versionen
 * stehen sie direkt in burst_statistics), burst_devices (Gerätenamen).
 *
 * @package MediaBees\AIO
 */

namespace MediaBees\AIO\Modules\Statistics;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Quelle Burst Statistics.
 */
final class Import_Burst extends Import_Source {

	/**
	 * {@inheritDoc}
	 */
	public static function id(): string {
		return 'burst';
	}

	/**
	 * {@inheritDoc}
	 */
	public static function label(): string {
		return 'Burst Statistics';
	}

	/**
	 * {@inheritDoc}
	 */
	public function available(): bool {
		return self::table_exists( 'burst_statistics' ) && self::has_column( 'burst_statistics', 'time' ) && self::has_column( 'burst_statistics', 'page_url' );
	}

	/**
	 * Spalte, die einen Besucher kennzeichnet. uid_id ab Burst 3.7 (sobald vollständig
	 * nachgetragen), sonst die alte Spalte uid.
	 */
	private static function visitor_column(): string {
		global $wpdb;
		static $col = null;
		if ( null !== $col ) {
			return $col;
		}
		$has_id  = self::has_column( 'burst_statistics', 'uid_id' );
		$has_uid = self::has_column( 'burst_statistics', 'uid' );
		if ( $has_id && $has_uid ) {
			$missing = (int) $wpdb->get_var( 'SELECT COUNT(*) FROM ' . self::t( 'burst_statistics' ) . ' WHERE uid_id = 0' ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared -- Feste Namen.
			$col     = 0 === $missing ? 's.uid_id' : 's.uid';
		} elseif ( $has_id ) {
			$col = 's.uid_id';
		} else {
			$col = $has_uid ? 's.uid' : 's.ID';
		}
		return $col;
	}

	/**
	 * {@inheritDoc}
	 */
	public function range(): ?array {
		global $wpdb;
		$row = $wpdb->get_row( 'SELECT MIN(time) AS a, MAX(time) AS b FROM ' . self::t( 'burst_statistics' ) . ' WHERE time > 0', ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared -- Feste Namen.
		if ( empty( $row['a'] ) || empty( $row['b'] ) ) {
			return null;
		}
		return array( self::day_of( (int) $row['a'] ), self::day_of( (int) $row['b'] ) );
	}

	/**
	 * {@inheritDoc}
	 */
	public function count_views( string $from, string $to ): int {
		global $wpdb;
		$a = self::bounds( $from )[0];
		$b = self::bounds( $to )[1];
		return (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM ' . self::t( 'burst_statistics' ) . ' WHERE time >= %d AND time < %d', $a, $b ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared -- Feste Namen.
	}

	/**
	 * {@inheritDoc}
	 */
	public function day( string $day ): ?array {
		global $wpdb;
		[ $a, $b ] = self::bounds( $day );
		$stats     = self::t( 'burst_statistics' );
		$vcol      = self::visitor_column();
		$where     = $wpdb->prepare( 's.time >= %d AND s.time < %d', $a, $b );

		$tot = $wpdb->get_row( "SELECT COUNT(*) AS v, COUNT(DISTINCT {$vcol}) AS u FROM {$stats} s WHERE {$where}", ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Feste Namen, Bedingung vorbereitet.
		if ( empty( $tot['v'] ) ) {
			return null;
		}

		$page_id = self::has_column( 'burst_statistics', 'page_id' ) ? 'MAX(s.page_id)' : '0';
		$type    = self::has_column( 'burst_statistics', 'page_type' ) ? 'MAX(s.page_type)' : "''";
		$rows    = $wpdb->get_results( "SELECT s.page_url AS path, {$page_id} AS pid, {$type} AS ptype, COUNT(*) AS v, COUNT(DISTINCT {$vcol}) AS u FROM {$stats} s WHERE {$where} GROUP BY s.page_url", ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Feste Namen, Bedingung vorbereitet.
		$pages   = array();
		foreach ( (array) $rows as $row ) {
			$ptype   = (string) $row['ptype'];
			$pages[] = array(
				'path'     => (string) $row['path'],
				'post_id'  => '' === $ptype || post_type_exists( $ptype ) ? self::post_id( (int) $row['pid'] ) : 0,
				'views'    => (int) $row['v'],
				'visitors' => (int) $row['u'],
			);
		}

		// Herkunft und Geräte: ab Burst 1.5 in der Sitzung, davor in der Aufruftabelle.
		$join = '';
		$ref  = '';
		$dev  = '';
		if ( self::table_exists( 'burst_sessions' ) && self::has_column( 'burst_statistics', 'session_id' ) ) {
			$join = ' LEFT JOIN ' . self::t( 'burst_sessions' ) . ' se ON se.ID = s.session_id';
			$ref  = self::has_column( 'burst_sessions', 'referrer' ) ? 'se.referrer' : '';
			$dev  = self::has_column( 'burst_sessions', 'device_id' ) ? 'se.device_id' : '';
		}
		if ( '' === $ref && self::has_column( 'burst_statistics', 'referrer' ) ) {
			$ref = 's.referrer';
		}
		if ( '' === $dev && self::has_column( 'burst_statistics', 'device_id' ) ) {
			$dev = 's.device_id';
		}
		$dev_name = "''";
		if ( '' !== $dev && self::table_exists( 'burst_devices' ) ) {
			$join    .= ' LEFT JOIN ' . self::t( 'burst_devices' ) . ' dv ON dv.ID = ' . $dev;
			$dev_name = 'dv.name';
		} elseif ( self::has_column( 'burst_statistics', 'device' ) ) {
			$dev_name = 's.device';
		}
		$ref_expr = '' !== $ref ? $ref : "''";

		$sources = array();
		$devices = array();
		$rows    = $wpdb->get_results( "SELECT {$ref_expr} AS r, {$dev_name} AS dn, COUNT(DISTINCT {$vcol}) AS n FROM {$stats} s{$join} WHERE {$where} GROUP BY {$ref_expr}, {$dev_name}", ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Feste Namen, Bedingung vorbereitet.
		foreach ( (array) $rows as $row ) {
			$n   = (int) $row['n'];
			$src = self::map_source( (string) $row['r'] );
			$d   = self::map_device( (string) $row['dn'] );

			$sources[ $src ] = ( $sources[ $src ] ?? 0 ) + $n;
			if ( '' !== $d ) {
				$devices[ $d ] = ( $devices[ $d ] ?? 0 ) + $n;
			}
		}

		return self::result( (int) $tot['v'], (int) $tot['u'], $pages, $sources, $devices );
	}
}
