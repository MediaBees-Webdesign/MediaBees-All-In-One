<?php
/**
 * Statistik: Basis für die Übernahme von Daten anderer Statistik-Plugins.
 *
 * Jede Quelle liest nur aus den Tabellen des anderen Plugins (nie schreibend) und liefert
 * Tageswerte im Format des eigenen Moduls: Aufrufe, Besucher, Seiten, Herkunft, Geräte.
 *
 * @package MediaBees\AIO
 */

namespace MediaBees\AIO\Modules\Statistics;

use DateTimeImmutable;
use DateTimeZone;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Quelle einer Übernahme.
 */
abstract class Import_Source {

	/**
	 * Schlüssel der Quelle (z. B. wp-statistics).
	 */
	abstract public static function id(): string;

	/**
	 * Name des Plugins.
	 */
	abstract public static function label(): string;

	/**
	 * Sind die nötigen Tabellen vorhanden?
	 */
	abstract public function available(): bool;

	/**
	 * Erster und letzter Tag mit Daten (Zeitzone der Website) oder null.
	 *
	 * @return array{0:string, 1:string}|null
	 */
	abstract public function range(): ?array;

	/**
	 * Ungefähre Zahl der Aufrufe in einem Zeitraum (für die Vorschau).
	 *
	 * @param string $from Erster Tag.
	 * @param string $to   Letzter Tag.
	 */
	abstract public function count_views( string $from, string $to ): int;

	/**
	 * Werte eines Tages oder null, wenn es keine gibt.
	 *
	 * @param string $day Tag (JJJJ-MM-TT, Zeitzone der Website).
	 * @return array{views:int, visitors:int, pages:array<int, array{path:string, post_id:int, views:int, visitors:int}>, sources:array<string, int>, devices:array<string, int>}|null
	 */
	abstract public function day( string $day ): ?array;

	/* ---------------------------------------------------------------------
	 * Hilfen
	 * ------------------------------------------------------------------- */

	/**
	 * Vollständiger Tabellenname.
	 *
	 * @param string $name Name ohne Präfix.
	 */
	protected static function t( string $name ): string {
		global $wpdb;
		return $wpdb->prefix . $name;
	}

	/**
	 * Gibt es die Tabelle?
	 *
	 * @param string $name Name ohne Präfix.
	 */
	protected static function table_exists( string $name ): bool {
		global $wpdb;
		$table    = self::t( $name );
		$suppress = $wpdb->suppress_errors( true );
		$found    = $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$wpdb->suppress_errors( $suppress );
		return is_string( $found ) && strtolower( $found ) === strtolower( $table );
	}

	/**
	 * Spalten einer Tabelle (klein geschrieben).
	 *
	 * @param string $name Name ohne Präfix.
	 * @return string[]
	 */
	protected static function columns( string $name ): array {
		global $wpdb;
		static $cache = array();
		if ( isset( $cache[ $name ] ) ) {
			return $cache[ $name ];
		}
		$suppress = $wpdb->suppress_errors( true );
		$cols     = $wpdb->get_col( 'SHOW COLUMNS FROM `' . esc_sql( self::t( $name ) ) . '`' ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared -- Tabellenname aus festem Präfix.
		$wpdb->suppress_errors( $suppress );
		$cache[ $name ] = array_map( 'strtolower', array_map( 'strval', (array) $cols ) );
		return $cache[ $name ];
	}

	/**
	 * Hat die Tabelle diese Spalte?
	 *
	 * @param string $name   Name ohne Präfix.
	 * @param string $column Spalte.
	 */
	protected static function has_column( string $name, string $column ): bool {
		return in_array( strtolower( $column ), self::columns( $name ), true );
	}

	/**
	 * Beginn und Ende eines Tages als Unix-Zeit (Zeitzone der Website, Sommerzeit berücksichtigt).
	 *
	 * @param string $day Tag.
	 * @return array{0:int, 1:int}
	 */
	protected static function bounds( string $day ): array {
		$start = new DateTimeImmutable( $day . ' 00:00:00', wp_timezone() );
		return array( $start->getTimestamp(), $start->modify( '+1 day' )->getTimestamp() );
	}

	/**
	 * Beginn und Ende eines Tages als UTC-Datum (JJJJ-MM-TT HH:MM:SS).
	 *
	 * @param string $day Tag.
	 * @return array{0:string, 1:string}
	 */
	protected static function utc_bounds( string $day ): array {
		[ $a, $b ] = self::bounds( $day );
		return array( gmdate( 'Y-m-d H:i:s', $a ), gmdate( 'Y-m-d H:i:s', $b ) );
	}

	/**
	 * Unix-Zeit → Tag in der Zeitzone der Website.
	 *
	 * @param int $ts Zeitpunkt.
	 */
	protected static function day_of( int $ts ): string {
		return wp_date( 'Y-m-d', $ts );
	}

	/**
	 * UTC-Datum → Tag in der Zeitzone der Website.
	 *
	 * @param string $utc Datum.
	 */
	protected static function day_of_utc( string $utc ): string {
		try {
			$dt = new DateTimeImmutable( $utc, new DateTimeZone( 'UTC' ) );
		} catch ( \Exception $e ) {
			return '';
		}
		return $dt->setTimezone( wp_timezone() )->format( 'Y-m-d' );
	}

	/**
	 * Gerät eines anderen Plugins → mobile, tablet, desktop oder '' (unbekannt).
	 *
	 * @param string $name Bezeichnung.
	 */
	public static function map_device( string $name ): string {
		$name = strtolower( trim( $name ) );
		if ( '' === $name ) {
			return '';
		}
		if ( false !== strpos( $name, 'tablet' ) ) {
			return 'tablet';
		}
		if ( preg_match( '/mobile|phone|phablet/', $name ) ) {
			return 'mobile';
		}
		if ( preg_match( '/desktop|computer|pc/', $name ) ) {
			return 'desktop';
		}
		return '';
	}

	/**
	 * Verweis (Adresse oder Domain) → Herkunft im Format des Moduls.
	 *
	 * @param string $referrer Verweis.
	 */
	public static function map_source( string $referrer ): string {
		$referrer = trim( $referrer );
		if ( '' === $referrer ) {
			return 'direct';
		}
		if ( false === strpos( $referrer, '://' ) ) {
			$referrer = 'https://' . ltrim( $referrer, '/' );
		}
		return Tracker::classify_referrer( $referrer );
	}

	/**
	 * Beitrags-ID nur übernehmen, wenn es den Beitrag gibt.
	 *
	 * @param int $id ID.
	 */
	protected static function post_id( int $id ): int {
		return $id > 0 && false !== get_post_type( $id ) ? $id : 0;
	}

	/**
	 * Tageswerte zusammenführen und begrenzen: Seiten mit gleichem Pfad addieren, höchstens
	 * Db::MAX_SITE_SOURCES andere Websites (Rest „Weitere Websites“), nur bekannte Geräte.
	 *
	 * @param int                                                                   $views    Aufrufe.
	 * @param int                                                                   $visitors Besucher.
	 * @param array<int, array{path:string, post_id:int, views:int, visitors:int}> $pages    Seiten (Pfad roh).
	 * @param array<string, int>                                                    $sources  Herkunft.
	 * @param array<string, int>                                                    $devices  Geräte.
	 * @return array{views:int, visitors:int, pages:array<int, array{path:string, post_id:int, views:int, visitors:int}>, sources:array<string, int>, devices:array<string, int>}|null
	 */
	protected static function result( int $views, int $visitors, array $pages, array $sources, array $devices ): ?array {
		if ( $views <= 0 ) {
			return null;
		}
		$merged = array();
		foreach ( $pages as $page ) {
			$path = Tracker::clean_path( (string) $page['path'] );
			if ( '' === $path || (int) $page['views'] <= 0 ) {
				continue;
			}
			if ( ! isset( $merged[ $path ] ) ) {
				$merged[ $path ] = array(
					'path'     => $path,
					'post_id'  => 0,
					'views'    => 0,
					'visitors' => 0,
				);
			}
			$merged[ $path ]['views']    += (int) $page['views'];
			$merged[ $path ]['visitors'] += max( 0, (int) $page['visitors'] );
			if ( (int) $page['post_id'] > 0 ) {
				$merged[ $path ]['post_id'] = (int) $page['post_id'];
			}
		}
		foreach ( $merged as &$page ) {
			$page['visitors'] = min( $page['visitors'], $page['views'] );
		}
		unset( $page );

		$sources = array_filter( array_map( 'intval', $sources ) );
		arsort( $sources );
		$out   = array();
		$sites = 0;
		foreach ( $sources as $value => $hits ) {
			$value = (string) $value;
			if ( 0 === strpos( $value, 'site:' ) && 'site:*' !== $value && ++$sites > Db::MAX_SITE_SOURCES ) {
				$value = 'site:*';
			}
			$out[ $value ] = ( $out[ $value ] ?? 0 ) + $hits;
		}

		$devs = array();
		foreach ( $devices as $name => $hits ) {
			if ( in_array( $name, array( 'mobile', 'tablet', 'desktop' ), true ) && (int) $hits > 0 ) {
				$devs[ $name ] = (int) $hits;
			}
		}

		return array(
			'views'    => $views,
			'visitors' => max( 0, $visitors ),
			'pages'    => array_values( $merged ),
			'sources'  => $out,
			'devices'  => $devs,
		);
	}
}
