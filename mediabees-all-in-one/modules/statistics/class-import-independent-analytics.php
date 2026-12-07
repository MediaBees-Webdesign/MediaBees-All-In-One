<?php
/**
 * Statistik-Übernahme: Independent Analytics (kostenlos und Pro, gleiche Tabellen).
 *
 * Tabellen (Präfix independent_analytics_): views (eine Zeile pro Aufruf, viewed_at in UTC),
 * sessions (visitor_id, referrer_id, device_type_id), resources (Seite: cached_url, resource,
 * singular_id), referrers (domain), device_types (device_type).
 *
 * @package MediaBees\AIO
 */

namespace MediaBees\AIO\Modules\Statistics;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Quelle Independent Analytics.
 */
final class Import_Independent_Analytics extends Import_Source {

	/**
	 * Tabellen-Präfix des Plugins.
	 */
	private const P = 'independent_analytics_';

	/**
	 * {@inheritDoc}
	 */
	public static function id(): string {
		return 'independent-analytics';
	}

	/**
	 * {@inheritDoc}
	 */
	public static function label(): string {
		return 'Independent Analytics';
	}

	/**
	 * {@inheritDoc}
	 */
	public function available(): bool {
		foreach ( array( 'views', 'sessions', 'resources' ) as $name ) {
			if ( ! self::table_exists( self::P . $name ) ) {
				return false;
			}
		}
		return true;
	}

	/**
	 * {@inheritDoc}
	 */
	public function range(): ?array {
		global $wpdb;
		$row = $wpdb->get_row( 'SELECT MIN(viewed_at) AS a, MAX(viewed_at) AS b FROM ' . self::t( self::P . 'views' ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared -- Feste Namen.
		if ( empty( $row['a'] ) || empty( $row['b'] ) ) {
			return null;
		}
		$a = self::day_of_utc( (string) $row['a'] );
		$b = self::day_of_utc( (string) $row['b'] );
		return '' !== $a && '' !== $b ? array( $a, $b ) : null;
	}

	/**
	 * {@inheritDoc}
	 */
	public function count_views( string $from, string $to ): int {
		global $wpdb;
		$a = self::utc_bounds( $from )[0];
		$b = self::utc_bounds( $to )[1];
		return (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM ' . self::t( self::P . 'views' ) . ' WHERE viewed_at >= %s AND viewed_at < %s', $a, $b ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared -- Feste Namen.
	}

	/**
	 * {@inheritDoc}
	 */
	public function day( string $day ): ?array {
		global $wpdb;
		[ $a, $b ] = self::utc_bounds( $day );
		$views     = self::t( self::P . 'views' );
		$sessions  = self::t( self::P . 'sessions' );
		$base      = "FROM {$views} v JOIN {$sessions} se ON se.session_id = v.session_id";
		$where     = $wpdb->prepare( 'v.viewed_at >= %s AND v.viewed_at < %s', $a, $b );

		$tot = $wpdb->get_row( "SELECT COUNT(DISTINCT v.id) AS v, COUNT(DISTINCT se.visitor_id) AS u {$base} WHERE {$where}", ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Feste Namen, Bedingung vorbereitet.
		if ( empty( $tot['v'] ) ) {
			return null;
		}

		$res   = self::t( self::P . 'resources' );
		$rows  = $wpdb->get_results( "SELECT MAX(r.cached_url) AS path, MAX(r.resource) AS kind, MAX(r.singular_id) AS pid, COUNT(DISTINCT v.id) AS v, COUNT(DISTINCT se.visitor_id) AS u {$base} JOIN {$res} r ON r.id = v.resource_id WHERE {$where} GROUP BY r.id", ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Feste Namen, Bedingung vorbereitet.
		$pages = array();
		foreach ( (array) $rows as $row ) {
			$pages[] = array(
				'path'     => (string) $row['path'],
				'post_id'  => 'singular' === (string) $row['kind'] ? self::post_id( (int) $row['pid'] ) : 0,
				'views'    => (int) $row['v'],
				'visitors' => (int) $row['u'],
			);
		}

		$join = '';
		$ref  = "''";
		$dev  = "''";
		if ( self::table_exists( self::P . 'referrers' ) && self::has_column( self::P . 'sessions', 'referrer_id' ) ) {
			$join .= ' LEFT JOIN ' . self::t( self::P . 'referrers' ) . ' rf ON rf.id = se.referrer_id';
			$ref   = 'rf.domain';
		}
		if ( self::table_exists( self::P . 'device_types' ) && self::has_column( self::P . 'sessions', 'device_type_id' ) ) {
			$key   = self::has_column( self::P . 'device_types', 'device_type_id' ) ? 'device_type_id' : 'id';
			$join .= ' LEFT JOIN ' . self::t( self::P . 'device_types' ) . ' dt ON dt.' . $key . ' = se.device_type_id';
			$dev   = self::has_column( self::P . 'device_types', 'device_type' ) ? 'dt.device_type' : "''";
		}
		$sources = array();
		$devices = array();
		$rows    = $wpdb->get_results( "SELECT {$ref} AS r, {$dev} AS dn, COUNT(DISTINCT se.visitor_id) AS n {$base}{$join} WHERE {$where} GROUP BY {$ref}, {$dev}", ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Feste Namen, Bedingung vorbereitet.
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
