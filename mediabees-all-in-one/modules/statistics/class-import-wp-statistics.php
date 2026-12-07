<?php
/**
 * Statistik-Übernahme: WP Statistics (Version 13 und 14).
 *
 * Tabellen: statistics_visitor (eine Zeile pro Besucher und Tag, Spalte hits), statistics_pages
 * (Aufrufe pro Adresse und Tag), statistics_summary_totals (Tagessummen, bleiben auch nach dem
 * Aufräumen alter Besucherdaten), statistics_visitor_relationships (Besucher pro Seite),
 * bei Version 13 zusätzlich statistics_visit (Aufrufe pro Tag). Datumswerte sind Tage der Website.
 *
 * @package MediaBees\AIO
 */

namespace MediaBees\AIO\Modules\Statistics;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Quelle WP Statistics.
 */
final class Import_Wp_Statistics extends Import_Source {

	/**
	 * {@inheritDoc}
	 */
	public static function id(): string {
		return 'wp-statistics';
	}

	/**
	 * {@inheritDoc}
	 */
	public static function label(): string {
		return 'WP Statistics';
	}

	/**
	 * {@inheritDoc}
	 */
	public function available(): bool {
		return self::table_exists( 'statistics_visitor' ) || self::table_exists( 'statistics_summary_totals' ) || self::table_exists( 'statistics_pages' );
	}

	/**
	 * Vorhandene Tabellen mit ihrer Datumsspalte.
	 *
	 * @return array<string, string>
	 */
	private static function dated_tables(): array {
		$out = array();
		foreach ( array(
			'statistics_visitor'        => 'last_counter',
			'statistics_summary_totals' => 'date',
			'statistics_pages'          => 'date',
			'statistics_visit'          => 'last_counter',
		) as $table => $col ) {
			if ( self::table_exists( $table ) ) {
				$out[ $table ] = $col;
			}
		}
		return $out;
	}

	/**
	 * {@inheritDoc}
	 */
	public function range(): ?array {
		global $wpdb;
		$min = '';
		$max = '';
		foreach ( self::dated_tables() as $table => $col ) {
			$row = $wpdb->get_row( 'SELECT MIN(' . $col . ') AS a, MAX(' . $col . ') AS b FROM ' . self::t( $table ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared -- Feste Namen.
			$a   = substr( (string) ( $row['a'] ?? '' ), 0, 10 );
			$b   = substr( (string) ( $row['b'] ?? '' ), 0, 10 );
			if ( preg_match( '/^\d{4}-\d\d-\d\d$/', $a ) && '0000-00-00' !== $a ) {
				$min = '' === $min || $a < $min ? $a : $min;
			}
			if ( preg_match( '/^\d{4}-\d\d-\d\d$/', $b ) && '0000-00-00' !== $b ) {
				$max = '' === $max || $b > $max ? $b : $max;
			}
		}
		return '' !== $min && '' !== $max ? array( $min, $max ) : null;
	}

	/**
	 * Tagessummen eines Zeitraums. Reihenfolge je Tag: Besuchertabelle, Tagessummen,
	 * alte Aufrufe-Tabelle (Version 13), Summe der Seitenaufrufe.
	 *
	 * @param string $from Erster Tag.
	 * @param string $to   Letzter Tag.
	 * @return array<string, array{views:int, visitors:int}>
	 */
	private static function daily( string $from, string $to ): array {
		global $wpdb;
		$tables = self::dated_tables();
		$out    = array();

		if ( isset( $tables['statistics_visitor'] ) ) {
			$hits = self::has_column( 'statistics_visitor', 'hits' ) ? 'COALESCE(SUM(hits),0)' : '0';
			$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT last_counter AS d, COUNT(*) AS u, ' . $hits . ' AS v FROM ' . self::t( 'statistics_visitor' ) . ' WHERE last_counter BETWEEN %s AND %s GROUP BY last_counter', $from, $to ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared -- Feste Namen.
			foreach ( (array) $rows as $row ) {
				$out[ substr( (string) $row['d'], 0, 10 ) ] = array(
					'views'    => (int) $row['v'],
					'visitors' => (int) $row['u'],
				);
			}
		}
		if ( isset( $tables['statistics_summary_totals'] ) ) {
			$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT date AS d, visitors AS u, views AS v FROM ' . self::t( 'statistics_summary_totals' ) . ' WHERE date BETWEEN %s AND %s', $from, $to ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared -- Feste Namen.
			foreach ( (array) $rows as $row ) {
				$d = substr( (string) $row['d'], 0, 10 );
				if ( empty( $out[ $d ]['views'] ) && (int) $row['v'] > 0 ) {
					$out[ $d ] = array(
						'views'    => (int) $row['v'],
						'visitors' => max( (int) $row['u'], (int) ( $out[ $d ]['visitors'] ?? 0 ) ),
					);
				}
			}
		}
		if ( isset( $tables['statistics_visit'] ) ) {
			$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT last_counter AS d, SUM(visit) AS v FROM ' . self::t( 'statistics_visit' ) . ' WHERE last_counter BETWEEN %s AND %s GROUP BY last_counter', $from, $to ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared -- Feste Namen.
			foreach ( (array) $rows as $row ) {
				$d = substr( (string) $row['d'], 0, 10 );
				if ( empty( $out[ $d ]['views'] ) && (int) $row['v'] > 0 ) {
					$out[ $d ] = array(
						'views'    => (int) $row['v'],
						'visitors' => (int) ( $out[ $d ]['visitors'] ?? 0 ),
					);
				}
			}
		}
		if ( isset( $tables['statistics_pages'] ) ) {
			$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT date AS d, SUM(count) AS v FROM ' . self::t( 'statistics_pages' ) . ' WHERE date BETWEEN %s AND %s GROUP BY date', $from, $to ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared -- Feste Namen.
			foreach ( (array) $rows as $row ) {
				$d = substr( (string) $row['d'], 0, 10 );
				if ( empty( $out[ $d ]['views'] ) && (int) $row['v'] > 0 ) {
					$out[ $d ] = array(
						'views'    => (int) $row['v'],
						'visitors' => (int) ( $out[ $d ]['visitors'] ?? 0 ),
					);
				}
			}
		}
		return $out;
	}

	/**
	 * {@inheritDoc}
	 */
	public function count_views( string $from, string $to ): int {
		return (int) array_sum( array_column( self::daily( $from, $to ), 'views' ) );
	}

	/**
	 * {@inheritDoc}
	 */
	public function day( string $day ): ?array {
		global $wpdb;
		$totals = self::daily( $day, $day )[ $day ] ?? null;
		if ( ! $totals || $totals['views'] <= 0 ) {
			return null;
		}

		// Seiten (Besucher pro Seite aus den Beziehungen, sonst höchstens die Aufrufe).
		$pages = array();
		if ( self::table_exists( 'statistics_pages' ) ) {
			$per_page = array();
			if ( self::table_exists( 'statistics_visitor_relationships' ) ) {
				$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT page_id AS p, COUNT(DISTINCT visitor_id) AS u FROM ' . self::t( 'statistics_visitor_relationships' ) . ' WHERE date >= %s AND date < %s GROUP BY page_id', $day . ' 00:00:00', gmdate( 'Y-m-d', (int) strtotime( $day . ' 00:00:00 UTC +1 day' ) ) . ' 00:00:00' ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared -- Feste Namen.
				foreach ( (array) $rows as $row ) {
					$per_page[ (int) $row['p'] ] = (int) $row['u'];
				}
			}
			$key  = self::has_column( 'statistics_pages', 'page_id' ) ? 'page_id' : '0';
			$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT ' . $key . ' AS pk, uri, type, id, count FROM ' . self::t( 'statistics_pages' ) . ' WHERE date = %s', $day ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared -- Feste Namen.
			foreach ( (array) $rows as $row ) {
				$type    = (string) $row['type'];
				$is_post = in_array( $type, array( 'post', 'page', 'product', 'attachment', 'home' ), true ) || 0 === strpos( $type, 'post_type_' );
				$views   = (int) $row['count'];
				$pages[] = array(
					'path'     => (string) $row['uri'],
					'post_id'  => $is_post ? self::post_id( (int) $row['id'] ) : 0,
					'views'    => $views,
					'visitors' => $per_page ? (int) ( $per_page[ (int) $row['pk'] ] ?? 0 ) : $views,
				);
			}
		}

		// Herkunft und Geräte aus der Besuchertabelle.
		$sources = array();
		$devices = array();
		if ( self::table_exists( 'statistics_visitor' ) ) {
			$dev  = self::has_column( 'statistics_visitor', 'device' ) ? 'device' : "''";
			$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT referred AS r, ' . $dev . ' AS dv, COUNT(*) AS n FROM ' . self::t( 'statistics_visitor' ) . ' WHERE last_counter = %s GROUP BY referred, ' . $dev, $day ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared -- Feste Namen.
			foreach ( (array) $rows as $row ) {
				$n   = (int) $row['n'];
				$src = self::map_source( (string) $row['r'] );
				$d   = self::map_device( (string) $row['dv'] );

				$sources[ $src ] = ( $sources[ $src ] ?? 0 ) + $n;
				if ( '' !== $d ) {
					$devices[ $d ] = ( $devices[ $d ] ?? 0 ) + $n;
				}
			}
		}

		return self::result( $totals['views'], $totals['visitors'], $pages, $sources, $devices );
	}
}
