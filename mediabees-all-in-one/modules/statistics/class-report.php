<?php
/**
 * Statistik: Zeiträume, Beschriftungen und Aufbereitung der Zahlen.
 *
 * @package MediaBees\AIO
 */

namespace MediaBees\AIO\Modules\Statistics;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Auswertung.
 */
final class Report {

	/**
	 * Zeiträume.
	 *
	 * @return array<string, string>
	 */
	public static function ranges(): array {
		return array(
			'today'      => __( 'Heute', 'mediabees-all-in-one' ),
			'yesterday'  => __( 'Gestern', 'mediabees-all-in-one' ),
			'7d'         => __( '7 Tage', 'mediabees-all-in-one' ),
			'30d'        => __( '30 Tage', 'mediabees-all-in-one' ),
			'this_month' => __( 'Dieser Monat', 'mediabees-all-in-one' ),
			'last_month' => __( 'Letzter Monat', 'mediabees-all-in-one' ),
			'this_year'  => __( 'Dieses Jahr', 'mediabees-all-in-one' ),
			'12m'        => __( '12 Monate', 'mediabees-all-in-one' ),
		);
	}

	/**
	 * Gültiges Datum (JJJJ-MM-TT)?
	 *
	 * @param mixed $value Wert.
	 */
	private static function valid_date( $value ): bool {
		return is_string( $value ) && preg_match( '/^\d{4}-\d{2}-\d{2}$/', $value ) && checkdate( (int) substr( $value, 5, 2 ), (int) substr( $value, 8, 2 ), (int) substr( $value, 0, 4 ) );
	}

	/**
	 * Tag um n Tage verschieben.
	 *
	 * @param string $day  Tag.
	 * @param int    $days Tage.
	 */
	public static function shift( string $day, int $days ): string {
		return gmdate( 'Y-m-d', (int) strtotime( $day . ' 00:00:00 UTC' ) + $days * DAY_IN_SECONDS );
	}

	/**
	 * Anzahl Tage eines Zeitraums.
	 *
	 * @param string $from Erster Tag.
	 * @param string $to   Letzter Tag.
	 */
	public static function length( string $from, string $to ): int {
		return (int) round( ( strtotime( $to . ' 00:00:00 UTC' ) - strtotime( $from . ' 00:00:00 UTC' ) ) / DAY_IN_SECONDS ) + 1;
	}

	/**
	 * Zeitraum aus der Anfrage.
	 *
	 * @param string $key  Schlüssel (oder „custom“).
	 * @param string $from Eigener Beginn.
	 * @param string $to   Eigenes Ende.
	 * @return array{key:string, from:string, to:string, label:string}
	 */
	public static function resolve( string $key, string $from = '', string $to = '' ): array {
		$today = current_time( 'Y-m-d' );
		$y     = (int) substr( $today, 0, 4 );
		$m     = (int) substr( $today, 5, 2 );
		switch ( $key ) {
			case 'today':
				$range = array( $today, $today );
				break;
			case 'yesterday':
				$day   = self::shift( $today, -1 );
				$range = array( $day, $day );
				break;
			case '7d':
				$range = array( self::shift( $today, -6 ), $today );
				break;
			case 'this_month':
				$range = array( sprintf( '%04d-%02d-01', $y, $m ), $today );
				break;
			case 'last_month':
				$first = gmdate( 'Y-m-01', (int) strtotime( sprintf( '%04d-%02d-01', $y, $m ) . ' -1 month' ) );
				$range = array( $first, gmdate( 'Y-m-t', (int) strtotime( $first ) ) );
				break;
			case 'this_year':
				$range = array( sprintf( '%04d-01-01', $y ), $today );
				break;
			case '12m':
				$range = array( gmdate( 'Y-m-01', (int) strtotime( sprintf( '%04d-%02d-01', $y, $m ) . ' -11 months' ) ), $today );
				break;
			case 'custom':
				if ( self::valid_date( $from ) && self::valid_date( $to ) ) {
					if ( $from > $to ) {
						[ $from, $to ] = array( $to, $from );
					}
					$to    = min( $to, $today );
					$from  = max( $from, Db::retention_start() );
					$range = array( min( $from, $to ), $to );
					break;
				}
				$key = '30d';
				// Weiter mit 30 Tagen.
			default:
				$key   = '30d';
				$range = array( self::shift( $today, -29 ), $today );
		}
		$labels = self::ranges();
		return array(
			'key'   => $key,
			'from'  => $range[0],
			'to'    => $range[1],
			'label' => $labels[ $key ] ?? self::format_day( $range[0] ) . ' – ' . self::format_day( $range[1] ),
		);
	}

	/**
	 * Vorheriger Zeitraum gleicher Länge.
	 *
	 * @param string $from Erster Tag.
	 * @param string $to   Letzter Tag.
	 * @return array{0:string, 1:string}
	 */
	public static function previous( string $from, string $to ): array {
		$len = self::length( $from, $to );
		return array( self::shift( $from, -$len ), self::shift( $from, -1 ) );
	}

	/**
	 * Datum für die Anzeige.
	 *
	 * @param string $day    Tag.
	 * @param string $format Format.
	 */
	public static function format_day( string $day, string $format = 'd.m.Y' ): string {
		return wp_date( $format, (int) strtotime( $day . ' 12:00:00 UTC' ), new \DateTimeZone( 'UTC' ) );
	}

	/**
	 * Veränderung zum Vorzeitraum als Text.
	 *
	 * @param int $current  Aktuell.
	 * @param int $previous Vorher.
	 * @return array{text:string, dir:string}|null
	 */
	public static function delta( int $current, int $previous ): ?array {
		if ( $previous <= 0 ) {
			return null;
		}
		$pct = (int) round( ( $current - $previous ) / $previous * 100 );
		$dir = $pct > 0 ? 'up' : ( $pct < 0 ? 'down' : 'same' );
		/* translators: %s: Prozentwert mit Vorzeichen */
		$text = sprintf( __( '%s zum Vorzeitraum', 'mediabees-all-in-one' ), ( $pct > 0 ? '+' : ( $pct < 0 ? '−' : '±' ) ) . number_format_i18n( abs( $pct ) ) . ' %' );
		return array(
			'text' => $text,
			'dir'  => $dir,
		);
	}

	/**
	 * Werte für das Diagramm: bis 92 Tage je Tag, sonst je Monat.
	 *
	 * @param array<string, array{views:int, visitors:int}> $daily Tageswerte.
	 * @return array<int, array{short:string, long:string, views:int, visitors:int}>
	 */
	public static function buckets( array $daily ): array {
		$out = array();
		if ( count( $daily ) <= 92 ) {
			foreach ( $daily as $day => $v ) {
				$out[] = array(
					'short'    => self::format_day( $day, 'j.n.' ),
					'long'     => self::format_day( $day, 'D, j. F Y' ),
					'views'    => $v['views'],
					'visitors' => $v['visitors'],
				);
			}
			return $out;
		}
		$months = array();
		foreach ( $daily as $day => $v ) {
			$key = substr( $day, 0, 7 );
			if ( ! isset( $months[ $key ] ) ) {
				$months[ $key ] = array(
					'short'    => self::format_day( $key . '-01', 'M y' ),
					'long'     => self::format_day( $key . '-01', 'F Y' ),
					'views'    => 0,
					'visitors' => 0,
				);
			}
			$months[ $key ]['views']    += $v['views'];
			$months[ $key ]['visitors'] += $v['visitors'];
		}
		return array_values( $months );
	}

	/**
	 * Name einer Seite (Titel des Inhalts, sonst Pfad).
	 *
	 * @param array{path:string, post_id:int} $row Zeile.
	 * @return array{title:string, url:string}
	 */
	public static function page_label( array $row ): array {
		$url = home_url( $row['path'] );
		if ( '/' === $row['path'] || untrailingslashit( (string) wp_parse_url( home_url( '/' ), PHP_URL_PATH ) ) . '/' === $row['path'] ) {
			return array(
				'title' => __( 'Startseite', 'mediabees-all-in-one' ),
				'url'   => home_url( '/' ),
			);
		}
		if ( $row['post_id'] > 0 ) {
			$title = get_the_title( $row['post_id'] );
			if ( '' !== $title ) {
				return array(
					'title' => html_entity_decode( $title, ENT_QUOTES | ENT_HTML5, 'UTF-8' ),
					'url'   => (string) ( get_permalink( $row['post_id'] ) ?: $url ),
				);
			}
		}
		return array(
			'title' => $row['path'],
			'url'   => $url,
		);
	}

	/**
	 * Gruppen der Herkunft.
	 *
	 * @return array<string, string>
	 */
	public static function source_groups(): array {
		return array(
			'search' => __( 'Suchmaschinen', 'mediabees-all-in-one' ),
			'social' => __( 'Soziale Netzwerke', 'mediabees-all-in-one' ),
			'site'   => __( 'Andere Websites', 'mediabees-all-in-one' ),
			'direct' => __( 'Direkt / unbekannt', 'mediabees-all-in-one' ),
		);
	}

	/**
	 * Gruppe einer Herkunft.
	 *
	 * @param string $value Gespeicherter Wert.
	 */
	public static function source_group( string $value ): string {
		$group = explode( ':', $value, 2 )[0];
		return isset( self::source_groups()[ $group ] ) ? $group : 'direct';
	}

	/**
	 * Name einer Herkunft.
	 *
	 * @param string $value Gespeicherter Wert.
	 */
	public static function source_label( string $value ): string {
		$names = array(
			'google'     => 'Google',
			'bing'       => 'Bing',
			'duckduckgo' => 'DuckDuckGo',
			'ecosia'     => 'Ecosia',
			'yahoo'      => 'Yahoo',
			'startpage'  => 'Startpage',
			'qwant'      => 'Qwant',
			'yandex'     => 'Yandex',
			'baidu'      => 'Baidu',
			'brave'      => 'Brave Search',
			'facebook'   => 'Facebook',
			'instagram'  => 'Instagram',
			'linkedin'   => 'LinkedIn',
			'x'          => 'X (Twitter)',
			'youtube'    => 'YouTube',
			'pinterest'  => 'Pinterest',
			'tiktok'     => 'TikTok',
			'xing'       => 'XING',
			'reddit'     => 'Reddit',
			'threads'    => 'Threads',
			'whatsapp'   => 'WhatsApp',
		);
		if ( 'direct' === $value ) {
			return __( 'Direkt / unbekannt', 'mediabees-all-in-one' );
		}
		if ( 'site:*' === $value ) {
			return __( 'Weitere Websites', 'mediabees-all-in-one' );
		}
		$parts = explode( ':', $value, 2 );
		$key   = $parts[1] ?? $value;
		return $names[ $key ] ?? $key;
	}

	/**
	 * Geräte.
	 *
	 * @return array<string, string>
	 */
	public static function devices(): array {
		return array(
			'desktop' => __( 'Desktop', 'mediabees-all-in-one' ),
			'mobile'  => __( 'Smartphone', 'mediabees-all-in-one' ),
			'tablet'  => __( 'Tablet', 'mediabees-all-in-one' ),
		);
	}

	/**
	 * Prozent (gerundet).
	 *
	 * @param int $part  Teil.
	 * @param int $total Gesamt.
	 */
	public static function percent( int $part, int $total ): int {
		return $total > 0 ? (int) round( $part / $total * 100 ) : 0;
	}
}
