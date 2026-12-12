<?php
/**
 * Datenbank: Übersicht (Größe, Tabellen, automatisch geladene Optionen) und Tabellen optimieren.
 *
 * Tabellen anderer Plugins werden nur angezeigt. Optimiert werden nur WordPress-eigene Tabellen
 * und die von MB All-In-One.
 *
 * @package MediaBees\AIO
 */

namespace MediaBees\AIO\Modules\Database;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Übersicht.
 */
final class Overview {

	/**
	 * Läuft WordPress mit SQLite (z. B. Testumgebung)?
	 */
	public static function is_sqlite(): bool {
		return defined( 'DB_ENGINE' ) && 'sqlite' === DB_ENGINE;
	}

	/**
	 * Alle Tabellen der Website mit Größe und Herkunft.
	 *
	 * @return array<int, array{name:string, rows:int, bytes:int, free:int, origin:string}> origin: core, mbaio, other.
	 */
	public static function tables(): array {
		global $wpdb;
		if ( self::is_sqlite() ) {
			return array();
		}
		$core   = array_flip( array_values( $wpdb->tables( 'all', true ) ) );
		$rows   = $wpdb->get_results( $wpdb->prepare( 'SHOW TABLE STATUS LIKE %s', $wpdb->esc_like( $wpdb->prefix ) . '%' ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$out    = array();
		foreach ( (array) $rows as $row ) {
			$name = (string) $row['Name'];
			if ( is_multisite() && preg_match( '~^' . preg_quote( $wpdb->base_prefix, '~' ) . '\d+_~', $name ) && 0 !== strpos( $name, $wpdb->prefix ) ) {
				continue;
			}
			$origin = isset( $core[ $name ] ) ? 'core' : ( 0 === strpos( $name, $wpdb->prefix . 'mbaio_' ) ? 'mbaio' : 'other' );
			$out[]  = array(
				'name'   => $name,
				'rows'   => (int) $row['Rows'],
				'bytes'  => (int) $row['Data_length'] + (int) $row['Index_length'],
				'free'   => (int) $row['Data_free'],
				'origin' => $origin,
			);
		}
		usort( $out, static fn( $a, $b ) => $b['bytes'] <=> $a['bytes'] );
		return $out;
	}

	/**
	 * Größe der Datenbank in Bytes (SQLite: Größe der Datei).
	 */
	public static function size(): int {
		if ( self::is_sqlite() ) {
			$file = defined( 'FQDB' ) ? FQDB : ( defined( 'DB_DIR' ) && defined( 'DB_FILE' ) ? DB_DIR . DB_FILE : '' );
			$size = '' !== $file ? @filesize( $file ) : false; // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- Datei fehlt evtl.
			return false !== $size ? (int) $size : 0;
		}
		return (int) array_sum( array_column( self::tables(), 'bytes' ) );
	}

	/**
	 * Werte der Spalte „autoload“, die bei jedem Seitenaufruf geladen werden.
	 *
	 * @return string[]
	 */
	private static function autoload_values(): array {
		return function_exists( 'wp_autoload_values_to_autoload' ) ? wp_autoload_values_to_autoload() : array( 'yes' );
	}

	/**
	 * Automatisch geladene Optionen: Summe und die größten.
	 *
	 * @param int $limit Anzahl der größten.
	 * @return array{bytes:int, count:int, top:array<int, array{name:string, bytes:int}>}
	 */
	public static function autoload( int $limit = 10 ): array {
		global $wpdb;
		$in  = "'" . implode( "','", array_map( 'esc_sql', self::autoload_values() ) ) . "'";
		$sum = $wpdb->get_row( "SELECT COUNT(*) AS n, COALESCE(SUM(LENGTH(option_value)),0) AS b FROM {$wpdb->options} WHERE autoload IN ({$in})", ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Feste Werte.
		$top = $wpdb->get_results( "SELECT option_name AS name, LENGTH(option_value) AS b FROM {$wpdb->options} WHERE autoload IN ({$in}) ORDER BY b DESC LIMIT " . (int) $limit, ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared -- Feste Werte.
		return array(
			'bytes' => (int) ( $sum['b'] ?? 0 ),
			'count' => (int) ( $sum['n'] ?? 0 ),
			'top'   => array_map(
				static fn( $r ) => array(
					'name'  => (string) $r['name'],
					'bytes' => (int) $r['b'],
				),
				(array) $top
			),
		);
	}

	/**
	 * Freigebbarer Platz der optimierbaren Tabellen (WordPress und MB All-In-One).
	 *
	 * @return array{tables:int, free:int}
	 */
	public static function optimizable(): array {
		$tables = array_filter( self::tables(), static fn( $t ) => 'other' !== $t['origin'] && $t['free'] > 0 );
		return array(
			'tables' => count( $tables ),
			'free'   => (int) array_sum( array_column( $tables, 'free' ) ),
		);
	}

	/**
	 * Tabellen optimieren (nur WordPress-eigene und eigene).
	 *
	 * @return array{tables:int, freed:int}
	 */
	public static function optimize(): array {
		global $wpdb;
		if ( self::is_sqlite() ) {
			return array(
				'tables' => 0,
				'freed'  => 0,
			);
		}
		if ( function_exists( 'set_time_limit' ) ) {
			@set_time_limit( 300 ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- Nicht überall erlaubt.
		}
		$before = self::optimizable();
		$count  = 0;
		foreach ( self::tables() as $table ) {
			if ( 'other' === $table['origin'] || $table['free'] <= 0 ) {
				continue;
			}
			$wpdb->query( 'OPTIMIZE TABLE `' . esc_sql( $table['name'] ) . '`' ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared -- Name aus SHOW TABLE STATUS.
			++$count;
		}
		$after = self::optimizable();
		return array(
			'tables' => $count,
			'freed'  => max( 0, $before['free'] - $after['free'] ),
		);
	}
}
