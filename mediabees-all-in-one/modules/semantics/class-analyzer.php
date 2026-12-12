<?php
/**
 * Semantik: Überschriften bewerten.
 *
 * Überschriften aus Header und Footer (oder solche, die auf fast allen Seiten gleich vorkommen)
 * gelten als „global“: Ihre Funde werden nur einmal gesammelt gemeldet, nicht auf jeder Seite.
 *
 * Fund: [ type, sev (error|hint), idx (Index der Überschrift oder -1), text, msg ].
 *
 * @package MediaBees\AIO
 */

namespace MediaBees\AIO\Modules\Semantics;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Bewertung.
 */
final class Analyzer {

	/**
	 * Ab dieser Länge gilt eine Überschrift als zu lang.
	 */
	public const LONG = 120;

	/**
	 * Lesbare Herkunft.
	 *
	 * @param string $origin Herkunft.
	 */
	public static function origin_label( string $origin ): string {
		switch ( $origin ) {
			case 'header':
				return __( 'Header', 'mediabees-all-in-one' );
			case 'footer':
				return __( 'Footer', 'mediabees-all-in-one' );
			case 'theme':
				return __( 'Theme-Seitentitel', 'mediabees-all-in-one' );
			default:
				return __( 'Inhalt', 'mediabees-all-in-one' );
		}
	}

	/**
	 * Schlüssel einer Überschrift für den Vergleich zwischen Seiten.
	 *
	 * @param array<int, mixed> $h Überschrift.
	 */
	private static function sig( array $h ): string {
		return (int) $h[0] . '|' . strtolower( (string) $h[1] ) . '|' . ( in_array( $h[2], array( 'header', 'footer' ), true ) ? $h[2] : '' );
	}

	/**
	 * Alle Seiten bewerten.
	 *
	 * @param array<int, array<int, array<int, mixed>>> $pages    Seiten-ID => Überschriften.
	 * @param array<int, string>                        $keywords Seiten-ID => Haupt-Keyword ('' = keins).
	 * @return array{pages: array<int, array<int, array<string, mixed>>>, global: array{headings: array<int, array<int, mixed>>, issues: array<int, array<string, mixed>>}, globals: array<string, bool>}
	 */
	public static function run( array $pages, array $keywords = array() ): array {
		// 1. Globale Überschriften: aus Header/Footer oder auf fast allen Seiten gleich.
		$count = array();
		$first = array();
		foreach ( $pages as $id => $list ) {
			$seen = array();
			foreach ( $list as $h ) {
				$sig = self::sig( $h );
				if ( isset( $seen[ $sig ] ) ) {
					continue;
				}
				$seen[ $sig ]  = true;
				$count[ $sig ] = ( $count[ $sig ] ?? 0 ) + 1;
				if ( ! isset( $first[ $sig ] ) ) {
					$first[ $sig ] = $h;
				}
			}
		}
		$total   = count( $pages );
		$min     = max( 3, (int) ceil( $total * 0.6 ) );
		$globals = array();
		foreach ( $count as $sig => $n ) {
			$h = $first[ $sig ];
			if ( in_array( $h[2], array( 'header', 'footer' ), true ) || ( $total >= 3 && $n >= $min && 'theme' !== $h[2] && 1 !== (int) $h[0] ) ) {
				$globals[ $sig ] = true;
			}
		}

		// 2. Globale Überschriften in Reihenfolge (von der Seite mit den meisten davon).
		$global_list = array();
		foreach ( $pages as $list ) {
			$mine = array_values( array_filter( $list, static fn( $h ) => isset( $globals[ self::sig( $h ) ] ) ) );
			if ( count( $mine ) > count( $global_list ) ) {
				$global_list = $mine;
			}
		}
		$global_issues = self::check_global( $global_list, $pages, $globals );

		// 3. Doppelte H1 über Seiten hinweg.
		$h1_pages = array();
		foreach ( $pages as $id => $list ) {
			foreach ( $list as $h ) {
				if ( 1 === (int) $h[0] && ! isset( $globals[ self::sig( $h ) ] ) && '' !== $h[1] ) {
					$h1_pages[ strtolower( (string) $h[1] ) ][ $id ] = true;
				}
			}
		}

		// 4. Jede Seite.
		$result = array();
		foreach ( $pages as $id => $list ) {
			$result[ $id ] = self::check_page( (int) $id, $list, $globals, $h1_pages, (string) ( $keywords[ $id ] ?? '' ) );
		}

		return array(
			'pages'   => $result,
			'global'  => array(
				'headings' => $global_list,
				'issues'   => $global_issues,
			),
			'globals' => $globals,
		);
	}

	/**
	 * Funde in Header/Footer (einmal für alle Seiten).
	 *
	 * @param array<int, array<int, mixed>>             $list    Globale Überschriften.
	 * @param array<int, array<int, array<int, mixed>>> $pages   Alle Seiten.
	 * @param array<string, bool>                       $globals Globale Schlüssel.
	 * @return array<int, array<string, mixed>>
	 */
	private static function check_global( array $list, array $pages, array $globals ): array {
		$issues = array();
		$h1s    = array_values( array_filter( $list, static fn( $h ) => 1 === (int) $h[0] ) );
		if ( $h1s ) {
			$names = implode( ', ', array_map( static fn( $h ) => '„' . $h[1] . '“ (' . self::origin_label( (string) $h[2] ) . ')', $h1s ) );
			// Hat irgendeine Seite zusätzlich eine eigene H1, gibt es dort zwei.
			$others = 0;
			foreach ( $pages as $page ) {
				$own = false;
				$glo = false;
				foreach ( $page as $h ) {
					if ( 1 === (int) $h[0] ) {
						if ( isset( $globals[ self::sig( $h ) ] ) ) {
							$glo = true;
						} else {
							$own = true;
						}
					}
				}
				if ( $own && $glo ) {
					++$others;
				}
			}
			$issues[] = self::issue(
				'global_h1',
				'error',
				(int) array_search( $h1s[0], $list, true ),
				(string) $h1s[0][1],
				$others > 0
					/* translators: 1: Überschriften, 2: Anzahl Seiten */
					? sprintf( _n( 'H1 im Header/Footer: %1$s. Sie steht auf jeder Seite – zusammen mit der H1 der Seite hat %2$d Seite zwei H1. Im Header/Footer besser eine normale Textzeile oder H2–H6 nehmen.', 'H1 im Header/Footer: %1$s. Sie steht auf jeder Seite – zusammen mit der H1 der Seite haben %2$d Seiten zwei H1. Im Header/Footer besser eine normale Textzeile oder H2–H6 nehmen.', $others, 'mediabees-all-in-one' ), $names, $others )
					/* translators: %s: Überschriften */
					: sprintf( __( 'H1 im Header/Footer: %s. Die H1 sollte den Inhalt der jeweiligen Seite beschreiben, nicht auf jeder Seite gleich sein.', 'mediabees-all-in-one' ), $names )
			);
		}
		$prev = array();
		foreach ( $list as $i => $h ) {
			$issues = array_merge( $issues, self::heading_issues( $h, $i, $prev[ $h[2] . '|' . $h[3] ] ?? 0, true ) );
			$prev[ $h[2] . '|' . $h[3] ] = (int) $h[0];
		}
		return $issues;
	}

	/**
	 * Funde einer Seite.
	 *
	 * @param int                                       $id       Seite.
	 * @param array<int, array<int, mixed>>             $list     Überschriften.
	 * @param array<string, bool>                       $globals  Globale Schlüssel.
	 * @param array<string, array<int, bool>>           $h1_pages H1-Text => Seiten.
	 * @param string                                    $keyword  Haupt-Keyword.
	 * @return array<int, array<string, mixed>>
	 */
	private static function check_page( int $id, array $list, array $globals, array $h1_pages, string $keyword ): array {
		$issues = array();
		$local  = array();
		foreach ( $list as $i => $h ) {
			if ( ! isset( $globals[ self::sig( $h ) ] ) ) {
				$local[ $i ] = $h;
			}
		}
		$global_h1 = array_filter( $list, static fn( $h ) => 1 === (int) $h[0] && isset( $globals[ self::sig( $h ) ] ) );
		$h1        = array_filter( $local, static fn( $h ) => 1 === (int) $h[0] );

		if ( ! $h1 && ! $global_h1 ) {
			$issues[] = self::issue( 'no_h1', 'error', -1, '', __( 'Keine H1 auf der Seite. Jede Seite braucht genau eine H1, die sagt, worum es geht.', 'mediabees-all-in-one' ) );
		} elseif ( ! $h1 ) {
			$g        = reset( $global_h1 );
			$issues[] = self::issue(
				'only_global_h1',
				'error',
				-1,
				'',
				/* translators: 1: Text, 2: Herkunft */
				sprintf( __( 'Keine eigene H1 – die einzige H1 ist „%1$s“ aus dem %2$s. Die Seite braucht eine H1 zu ihrem Inhalt.', 'mediabees-all-in-one' ), $g[1], self::origin_label( (string) $g[2] ) )
			);
		} elseif ( count( $h1 ) > 1 ) {
			$names = implode( ', ', array_map( static fn( $h ) => '„' . $h[1] . '“ (' . self::origin_label( (string) $h[2] ) . ( '' !== $h[4] ? ', ' . self::hidden_label( (string) $h[4] ) : '' ) . ')', $h1 ) );
			$keys  = array_keys( $h1 );
			if ( 2 === count( $h1 ) && self::complementary( (string) $h1[ $keys[0] ][4], (string) $h1[ $keys[1] ][4] ) ) {
				/* translators: %s: Überschriften */
				$issues[] = self::issue( 'multi_h1', 'hint', $keys[1], (string) $h1[ $keys[1] ][1], sprintf( __( 'Zwei H1, je eine nur auf bestimmten Geräten sichtbar: %s. Besucher sehen nur eine, im HTML (und für Google) stehen aber beide.', 'mediabees-all-in-one' ), $names ) );
			} else {
				$theme = array_filter( $h1, static fn( $h ) => 'theme' === $h[2] );
				$tip   = $theme ? ' ' . __( 'Tipp: Den Seitentitel des Themes in Elementor unter „Seiteneinstellungen → Titel ausblenden“ ausschalten.', 'mediabees-all-in-one' ) : '';
				/* translators: 1: Anzahl, 2: Überschriften */
				$issues[] = self::issue( 'multi_h1', 'error', $keys[1], (string) $h1[ $keys[1] ][1], sprintf( __( '%1$d × H1: %2$s. Es sollte genau eine geben.', 'mediabees-all-in-one' ), count( $h1 ), $names ) . $tip );
			}
		}

		// H1 nicht am Anfang des Inhalts.
		if ( $h1 ) {
			$first_local = reset( $local );
			$first_key   = (int) key( $local );
			if ( 1 !== (int) $first_local[0] ) {
				/* translators: 1: Ebene, 2: Text */
				$issues[] = self::issue( 'first_not_h1', 'hint', $first_key, (string) $first_local[1], sprintf( __( 'Die erste Überschrift im Inhalt ist eine H%1$d („%2$s“), die H1 kommt erst danach. Üblich ist: H1 zuerst.', 'mediabees-all-in-one' ), (int) $first_local[0], $first_local[1] ) );
			}
		}

		// Einzelne Überschriften.
		$prev = 0;
		foreach ( $local as $i => $h ) {
			$issues = array_merge( $issues, self::heading_issues( $h, $i, $prev, false ) );
			$prev   = (int) $h[0];
		}

		// Gleiche H1 auf anderen Seiten.
		foreach ( $h1 as $i => $h ) {
			$others = array_diff( array_keys( $h1_pages[ strtolower( (string) $h[1] ) ] ?? array() ), array( $id ) );
			if ( $others && '' !== $h[1] ) {
				$titles = array_map( static fn( $o ) => '„' . wp_strip_all_tags( get_the_title( (int) $o ) ) . '“', array_slice( $others, 0, 3 ) );
				$more   = count( $others ) > 3 ? ' ' . sprintf( /* translators: %d: Anzahl */ __( 'und %d weitere', 'mediabees-all-in-one' ), count( $others ) - 3 ) : '';
				/* translators: 1: Text, 2: Seiten */
				$issues[] = self::issue( 'dup_h1', 'hint', $i, (string) $h[1], sprintf( __( 'Die H1 „%1$s“ steht auch auf %2$s. Jede Seite sollte eine eigene H1 haben.', 'mediabees-all-in-one' ), $h[1], implode( ', ', $titles ) . $more ) );
			}
		}

		// Haupt-Keyword in der H1.
		if ( '' !== $keyword && $h1 && class_exists( \MediaBees\AIO\Modules\Seo\Text::class ) ) {
			$found = false;
			foreach ( $h1 as $h ) {
				if ( \MediaBees\AIO\Modules\Seo\Text::contains( (string) $h[1], $keyword ) ) {
					$found = true;
					break;
				}
			}
			if ( ! $found ) {
				$first = reset( $h1 );
				/* translators: %s: Keyword */
				$issues[] = self::issue( 'keyword', 'hint', (int) key( $h1 ), (string) $first[1], sprintf( __( 'Das Haupt-Keyword „%s“ kommt in der H1 nicht vor.', 'mediabees-all-in-one' ), $keyword ) );
			}
		}
		return $issues;
	}

	/**
	 * Funde einer einzelnen Überschrift (leer, zu lang, Ebene übersprungen).
	 *
	 * @param array<int, mixed> $h      Überschrift.
	 * @param int               $i      Index.
	 * @param int               $prev   Ebene der vorigen Überschrift (0 = keine).
	 * @param bool              $global Header/Footer?
	 * @return array<int, array<string, mixed>>
	 */
	private static function heading_issues( array $h, int $i, int $prev, bool $global ): array {
		$out   = array();
		$level = (int) $h[0];
		$text  = (string) $h[1];
		$where = $global ? ' (' . self::origin_label( (string) $h[2] ) . ')' : '';
		if ( '' === $text ) {
			/* translators: 1: Ebene, 2: Herkunft */
			$out[] = self::issue( 'empty', 'error', $i, '', sprintf( __( 'Leere H%1$d%2$s – oft als Abstandshalter benutzt. Screenreader lesen sie trotzdem als Überschrift vor.', 'mediabees-all-in-one' ), $level, $where ) );
		} elseif ( ( function_exists( 'mb_strlen' ) ? mb_strlen( $text ) : strlen( $text ) ) > self::LONG ) {
			/* translators: 1: Ebene, 2: Herkunft, 3: Zeichen */
			$out[] = self::issue( 'long', 'hint', $i, $text, sprintf( __( 'Sehr lange H%1$d%2$s (%3$d Zeichen) – wird hier vielleicht nur zur Gestaltung benutzt? Für längeren Text besser einen Absatz nehmen.', 'mediabees-all-in-one' ), $level, $where, function_exists( 'mb_strlen' ) ? mb_strlen( $text ) : strlen( $text ) ) );
		}
		if ( $prev > 0 && $level > $prev + 1 ) {
			/* translators: 1: vorige Ebene, 2: Ebene, 3: Text, 4: Herkunft */
			$out[] = self::issue( 'skip', 'hint', $i, $text, sprintf( __( 'Ebene übersprungen: H%1$d → H%2$d bei „%3$s“%4$s. Besser H%5$d nehmen (die Größe lässt sich in Elementor trotzdem frei einstellen).', 'mediabees-all-in-one' ), $prev, $level, $text, $where, $prev + 1 ) );
		}
		return $out;
	}

	/**
	 * Sind zwei Überschriften nie gleichzeitig sichtbar (Desktop-/Mobil-Variante)?
	 *
	 * @param string $a Versteckt auf (d/t/m).
	 * @param string $b Versteckt auf (d/t/m).
	 */
	private static function complementary( string $a, string $b ): bool {
		if ( '' === $a || '' === $b ) {
			return false;
		}
		foreach ( array( 'd', 't', 'm' ) as $device ) {
			if ( false === strpos( $a, $device ) && false === strpos( $b, $device ) ) {
				return false;
			}
		}
		return true;
	}

	/**
	 * „nur Mobil“ usw.
	 *
	 * @param string $hide Versteckt auf (d/t/m).
	 */
	public static function hidden_label( string $hide ): string {
		$visible = array();
		foreach ( array( 'd' => __( 'Desktop', 'mediabees-all-in-one' ), 't' => __( 'Tablet', 'mediabees-all-in-one' ), 'm' => __( 'Mobil', 'mediabees-all-in-one' ) ) as $letter => $name ) {
			if ( false === strpos( $hide, $letter ) ) {
				$visible[] = $name;
			}
		}
		/* translators: %s: Geräte */
		return $visible ? sprintf( __( 'nur %s', 'mediabees-all-in-one' ), implode( '/', $visible ) ) : __( 'überall ausgeblendet', 'mediabees-all-in-one' );
	}

	/**
	 * Fund bauen.
	 *
	 * @param string $type Art.
	 * @param string $sev  error oder hint.
	 * @param int    $idx  Index der Überschrift (-1 = Seite).
	 * @param string $text Text der Überschrift.
	 * @param string $msg  Meldung.
	 * @return array{type:string, sev:string, idx:int, text:string, msg:string}
	 */
	private static function issue( string $type, string $sev, int $idx, string $text, string $msg ): array {
		return array(
			'type' => $type,
			'sev'  => $sev,
			'idx'  => $idx,
			'text' => $text,
			'msg'  => $msg,
		);
	}

	/**
	 * Kennung eines Funds (zum Ausblenden).
	 *
	 * @param int                  $post_id Seite (0 = Header/Footer).
	 * @param array<string, mixed> $issue   Fund.
	 */
	public static function hash( int $post_id, array $issue ): string {
		return md5( $post_id . '|' . $issue['type'] . '|' . strtolower( (string) $issue['text'] ) );
	}
}
