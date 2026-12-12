<?php
/**
 * Statistik: Diagramme als SVG (ohne Bibliothek, ohne Fremdabruf).
 *
 * Aufrufe als Säulen, Besucher als Linie – beide auf einer gemeinsamen Achse (beides Anzahlen).
 * Jede Säule ist per Maus und Tastatur ansteuerbar und zeigt ihre Werte; dazu gibt es die
 * Zahlen als Tabelle.
 *
 * @package MediaBees\AIO
 */

namespace MediaBees\AIO\Modules\Statistics;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Diagramme.
 */
final class Chart {

	/**
	 * „Schöne“ Obergrenze der Achse.
	 *
	 * @param int $max Größter Wert.
	 */
	private static function nice_max( int $max ): int {
		if ( $max <= 4 ) {
			return 4;
		}
		$exp  = (int) floor( log10( $max ) );
		$base = 10 ** $exp;
		foreach ( array( 1, 2, 2.5, 5, 10 ) as $step ) {
			$candidate = (int) ceil( $step * $base );
			if ( $candidate >= $max && 0 === $candidate % 4 ) {
				return $candidate;
			}
			if ( $candidate >= $max ) {
				return (int) ( ceil( $candidate / 4 ) * 4 );
			}
		}
		return (int) ( ceil( $max / 4 ) * 4 );
	}

	/**
	 * Säule mit abgerundetem Ende oben, gerade an der Grundlinie.
	 *
	 * @param float $x Links.
	 * @param float $y Oben.
	 * @param float $w Breite.
	 * @param float $h Höhe.
	 */
	private static function bar_path( float $x, float $y, float $w, float $h ): string {
		if ( $h <= 0 ) {
			return '';
		}
		$r = min( 3.0, $w / 2, $h );
		return sprintf(
			'M%1$.1f %2$.1fV%3$.1fQ%1$.1f %4$.1f %5$.1f %4$.1fH%6$.1fQ%7$.1f %4$.1f %7$.1f %3$.1fV%2$.1fZ',
			$x,
			$y + $h,
			$y + $r,
			$y,
			$x + $r,
			$x + $w - $r,
			$x + $w
		);
	}

	/**
	 * Hauptdiagramm.
	 *
	 * @param array<int, array{short:string, long:string, views:int, visitors:int}> $buckets Werte.
	 * @param string                                                               $title   Überschrift (für Screenreader).
	 */
	public static function main( array $buckets, string $title ): string {
		$w      = 860;
		$h      = 280;
		$left   = 52;
		$right  = 16;
		$top    = 14;
		$bottom = 30;
		$pw     = $w - $left - $right;
		$ph     = $h - $top - $bottom;
		$n      = max( 1, count( $buckets ) );
		$max    = 0;
		foreach ( $buckets as $b ) {
			$max = max( $max, $b['views'], $b['visitors'] );
		}
		$ymax = self::nice_max( $max );
		$slot = $pw / $n;
		$bw   = max( 2.0, min( 28.0, $slot * 0.62 ) );
		$y    = static function ( int $v ) use ( $ymax, $ph, $top ): float {
			return $top + $ph - ( $v / $ymax ) * $ph;
		};

		$svg  = '<svg class="mbaio-st-chart" viewBox="0 0 ' . $w . ' ' . $h . '" role="img" aria-labelledby="mbaio-st-chart-t" focusable="false">';
		$svg .= '<title id="mbaio-st-chart-t">' . esc_html( $title ) . '</title>';

		// Raster und Achsenbeschriftung (zurückhaltend).
		for ( $i = 0; $i <= 4; $i++ ) {
			$val  = (int) round( $ymax / 4 * $i );
			$yy   = $y( $val );
			$svg .= '<line class="mbaio-st-grid" x1="' . $left . '" x2="' . ( $w - $right ) . '" y1="' . round( $yy, 1 ) . '" y2="' . round( $yy, 1 ) . '"/>';
			$svg .= '<text class="mbaio-st-axis" x="' . ( $left - 8 ) . '" y="' . round( $yy + 4, 1 ) . '" text-anchor="end">' . esc_html( number_format_i18n( $val ) ) . '</text>';
		}

		// Beschriftung der x-Achse: höchstens 8 gleichmäßig verteilte.
		$every = max( 1, (int) ceil( $n / 8 ) );
		foreach ( $buckets as $i => $b ) {
			if ( 0 === $i % $every || $i === $n - 1 && 0 !== ( $n - 1 ) % $every && ( $n - 1 ) % $every > $every / 2 ) {
				$cx   = $left + $slot * $i + $slot / 2;
				$svg .= '<text class="mbaio-st-axis" x="' . round( $cx, 1 ) . '" y="' . ( $h - 8 ) . '" text-anchor="middle">' . esc_html( $b['short'] ) . '</text>';
			}
		}

		// Säulen (Aufrufe).
		foreach ( $buckets as $i => $b ) {
			$bh = $ph * ( $b['views'] / $ymax );
			$x  = $left + $slot * $i + ( $slot - $bw ) / 2;
			$d  = self::bar_path( $x, $top + $ph - $bh, $bw, $bh );
			if ( '' !== $d ) {
				$svg .= '<path class="mbaio-st-bar" d="' . $d . '"/>';
			}
		}

		// Linie (Besucher).
		$points = array();
		foreach ( $buckets as $i => $b ) {
			$points[] = round( $left + $slot * $i + $slot / 2, 1 ) . ',' . round( $y( $b['visitors'] ), 1 );
		}
		if ( count( $points ) > 1 ) {
			$svg .= '<polyline class="mbaio-st-line" points="' . implode( ' ', $points ) . '"/>';
		} elseif ( $points ) {
			$svg .= '<circle class="mbaio-st-dot is-visible" r="4" cx="' . explode( ',', $points[0] )[0] . '" cy="' . explode( ',', $points[0] )[1] . '"/>';
		}

		// Ansteuerbare Bereiche je Säule (Maus/Tastatur) mit Fadenkreuz und Punkt.
		foreach ( $buckets as $i => $b ) {
			$x     = $left + $slot * $i;
			$cx    = round( $x + $slot / 2, 1 );
			$label = sprintf(
				/* translators: 1: Datum, 2: Aufrufe, 3: Besucher */
				__( '%1$s: %2$s Aufrufe, %3$s Besucher', 'mediabees-all-in-one' ),
				$b['long'],
				number_format_i18n( $b['views'] ),
				number_format_i18n( $b['visitors'] )
			);
			$svg .= '<g class="mbaio-st-hit" tabindex="0" role="img" aria-label="' . esc_attr( $label ) . '" data-label="' . esc_attr( $b['long'] ) . '" data-views="' . esc_attr( number_format_i18n( $b['views'] ) ) . '" data-visitors="' . esc_attr( number_format_i18n( $b['visitors'] ) ) . '">';
			$svg .= '<rect x="' . round( $x, 1 ) . '" y="' . $top . '" width="' . round( $slot, 1 ) . '" height="' . $ph . '" fill="transparent"/>';
			$svg .= '<line class="mbaio-st-cross" x1="' . $cx . '" x2="' . $cx . '" y1="' . $top . '" y2="' . ( $top + $ph ) . '"/>';
			$svg .= '<circle class="mbaio-st-dot" r="5" cx="' . $cx . '" cy="' . round( $y( $b['visitors'] ), 1 ) . '"/>';
			$svg .= '</g>';
		}

		return $svg . '</svg>';
	}
}
