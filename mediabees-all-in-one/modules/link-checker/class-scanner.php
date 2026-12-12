<?php
/**
 * Link-Prüfung: Ablauf einer Prüfung in kleinen Schritten.
 *
 * 1. Inhalte durchsuchen (Beiträge/Seiten/Elementor-Vorlagen, danach Menüs).
 * 2. Jede gefundene Adresse einmal prüfen.
 * 3. Ergebnis speichern, ältere Prüfungen löschen.
 *
 * Die Schritte laufen im Hintergrund über WP-Cron oder – nach „Jetzt prüfen“ – direkt aus
 * der Einstellungsseite heraus. Eine Sperre verhindert, dass zwei Schritte gleichzeitig laufen.
 *
 * @package MediaBees\AIO
 */

namespace MediaBees\AIO\Modules\Link_Checker;

use WP_Error;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Ablauf.
 */
final class Scanner {

	/**
	 * WP-Cron: wöchentliche Prüfung und Folgeschritte.
	 */
	public const CRON_WEEKLY = 'mbaio_lc_weekly';
	public const CRON_STEP   = 'mbaio_lc_step';

	/**
	 * Beiträge je Durchgang beim Durchsuchen.
	 */
	private const POST_BATCH = 25;

	/**
	 * Nach so langer Zeit ohne Fortschritt gilt eine Prüfung als hängengeblieben.
	 */
	private const STALE = 2 * HOUR_IN_SECONDS;

	/**
	 * Läuft gerade eine Prüfung?
	 */
	public static function running(): bool {
		$state = Db::state();
		return $state['scan'] > 0 && '' !== $state['phase'] && ( time() - (int) $state['touched'] ) < self::STALE;
	}

	/**
	 * Neue Prüfung beginnen (eine laufende wird ersetzt).
	 *
	 * @param string $trigger manual oder auto.
	 * @return true|WP_Error
	 */
	public static function start( string $trigger ) {
		Db::maybe_install();
		if ( ! Db::lock( 120 ) ) {
			return new WP_Error( 'mbaio_lc_busy', __( 'Es läuft gerade ein Prüfschritt. Bitte in einer Minute noch einmal versuchen.', 'mediabees-all-in-one' ) );
		}
		$old = Db::state();
		if ( $old['scan'] > 0 ) {
			Db::delete_scan( (int) $old['scan'] );
		}
		$preflight = Checker::preflight();
		if ( is_wp_error( $preflight ) ) {
			Db::save_state( array() );
			$summary               = Db::summary();
			$summary['error']      = $preflight->get_error_message();
			$summary['error_time'] = time();
			Db::save_summary( $summary );
			Db::unlock();
			return $preflight;
		}
		Db::save_state(
			array(
				'scan'    => Db::next_scan_id(),
				'phase'   => 'posts',
				'cursor'  => 0,
				'started' => time(),
				'touched' => time(),
				'trigger' => 'auto' === $trigger ? 'auto' : 'manual',
			)
		);
		Db::unlock();
		self::schedule_step( 'auto' === $trigger ? 5 : 90 );
		return true;
	}

	/**
	 * Arbeiten, bis die Zeit um ist.
	 *
	 * @param float $budget Sekunden.
	 * @return array<string, mixed> Fortschritt.
	 */
	public static function step( float $budget ): array {
		if ( ! self::running() ) {
			return self::progress();
		}
		if ( ! Db::lock( (int) ceil( $budget ) + 60 ) ) {
			return self::progress();
		}
		$end = microtime( true ) + $budget;
		if ( function_exists( 'set_time_limit' ) ) {
			@set_time_limit( (int) ceil( $budget ) + 60 ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- Nicht überall erlaubt.
		}
		do {
			$state = Db::state();
			if ( 'posts' === $state['phase'] ) {
				self::collect_posts( $state );
			} elseif ( 'menus' === $state['phase'] ) {
				self::collect_menus( $state );
			} elseif ( 'check' === $state['phase'] ) {
				if ( ! self::check_batch( $state, $end ) ) {
					self::finish( $state );
					break;
				}
			} else {
				break;
			}
		} while ( microtime( true ) < $end );
		Db::unlock();
		return self::progress();
	}

	/**
	 * Beiträge durchsuchen (ein Paket).
	 *
	 * @param array<string, mixed> $state Zustand.
	 */
	private static function collect_posts( array $state ): void {
		global $wpdb;
		$types = Extractor::post_types();
		$ids   = array();
		if ( $types ) {
			$in   = implode( ',', array_fill( 0, count( $types ), '%s' ) );
			$args = array_merge( array( (int) $state['cursor'] ), $types, array( self::POST_BATCH ) );
			$ids  = $wpdb->get_col( $wpdb->prepare( "SELECT ID FROM {$wpdb->posts} WHERE ID > %d AND post_status = 'publish' AND post_type IN ({$in}) ORDER BY ID ASC LIMIT %d", $args ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- Platzhalter für IN.
		}
		if ( ! $ids ) {
			$state['phase']  = 'menus';
			$state['cursor'] = 0;
		} else {
			foreach ( $ids as $id ) {
				Db::add( (int) $state['scan'], 'post', (int) $id, Extractor::from_post( (int) $id ) );
				$state['cursor'] = (int) $id;
			}
		}
		$state['touched'] = time();
		Db::save_state( $state );
	}

	/**
	 * Menüs durchsuchen.
	 *
	 * @param array<string, mixed> $state Zustand.
	 */
	private static function collect_menus( array $state ): void {
		foreach ( Extractor::from_menus() as $item_id => $items ) {
			Db::add( (int) $state['scan'], 'menu', (int) $item_id, $items );
		}
		$state['phase']   = 'check';
		$state['touched'] = time();
		Db::save_state( $state );
	}

	/**
	 * Adressen prüfen, bis die Zeit um ist.
	 *
	 * @param array<string, mixed> $state Zustand.
	 * @param float                $end   Ende (microtime).
	 * @return bool Gibt es noch offene Adressen?
	 */
	private static function check_batch( array $state, float $end ): bool {
		$rows = Db::pending( (int) $state['scan'], 5 );
		if ( ! $rows ) {
			return false;
		}
		foreach ( $rows as $row ) {
			Db::save_result( (int) $row['id'], Checker::check( (string) $row['url'] ) );
			$state['touched'] = time();
			if ( microtime( true ) >= $end ) {
				break;
			}
		}
		Db::save_state( $state );
		return true;
	}

	/**
	 * Prüfung abschließen.
	 *
	 * @param array<string, mixed> $state Zustand.
	 */
	private static function finish( array $state ): void {
		$scan = (int) $state['scan'];
		Db::delete_other_scans( $scan );
		$counts = Db::counts( $scan );
		Db::save_summary(
			array(
				'scan'       => $scan,
				'finished'   => time(),
				'total'      => $counts['total'],
				'broken'     => $counts['broken'],
				'hints'      => $counts['hints'],
				'error'      => '',
				'error_time' => 0,
			)
		);
		Db::save_state( array() );
		wp_clear_scheduled_hook( self::CRON_STEP );
	}

	/**
	 * Zahlen neu berechnen (nach dem Aus- oder Einblenden).
	 */
	public static function recount(): void {
		$summary = Db::summary();
		if ( $summary['scan'] > 0 ) {
			$counts            = Db::counts( $summary['scan'] );
			$summary['total']  = $counts['total'];
			$summary['broken'] = $counts['broken'];
			$summary['hints']  = $counts['hints'];
			Db::save_summary( $summary );
		}
	}

	/**
	 * Fortschritt (für Anzeige und AJAX).
	 *
	 * @return array<string, mixed>
	 */
	public static function progress(): array {
		$state   = Db::state();
		$running = self::running();
		$out     = array(
			'running' => $running,
			'phase'   => $running ? (string) $state['phase'] : '',
			'done'    => 0,
			'total'   => 0,
			'percent' => 0,
			'text'    => '',
		);
		if ( ! $running ) {
			return $out;
		}
		if ( 'check' !== $state['phase'] ) {
			$out['percent'] = 5;
			$out['text']    = __( 'Inhalte werden durchsucht …', 'mediabees-all-in-one' );
			return $out;
		}
		$p              = Db::progress( (int) $state['scan'] );
		$out['done']    = $p['done'];
		$out['total']   = $p['total'];
		$out['percent'] = $p['total'] ? (int) min( 99, max( 5, round( 5 + 95 * $p['done'] / $p['total'] ) ) ) : 99;
		/* translators: 1: geprüfte Adressen, 2: alle Adressen */
		$out['text'] = sprintf( __( '%1$s von %2$s Adressen geprüft …', 'mediabees-all-in-one' ), number_format_i18n( $p['done'] ), number_format_i18n( $p['total'] ) );
		return $out;
	}

	/**
	 * Folgeschritt über WP-Cron einplanen.
	 *
	 * @param int $delay Sekunden.
	 */
	public static function schedule_step( int $delay ): void {
		if ( ! wp_next_scheduled( self::CRON_STEP ) ) {
			wp_schedule_single_event( time() + $delay, self::CRON_STEP );
		}
	}

	/**
	 * WP-Cron: wöchentliche Prüfung.
	 */
	public static function cron_weekly(): void {
		if ( ! self::running() ) {
			self::start( 'auto' );
		}
	}

	/**
	 * WP-Cron: Folgeschritt.
	 */
	public static function cron_step(): void {
		self::step( 20.0 );
		if ( self::running() ) {
			self::schedule_step( 10 );
		}
	}

	/**
	 * Wöchentliche Prüfung einplanen (nachts, 3 Uhr Ortszeit der Website + Zufallsminute).
	 */
	public static function schedule_weekly(): void {
		if ( wp_next_scheduled( self::CRON_WEEKLY ) ) {
			return;
		}
		$now  = new \DateTimeImmutable( 'now', wp_timezone() );
		$next = $now->setTime( 3, wp_rand( 0, 59 ) );
		if ( $next <= $now ) {
			$next = $next->modify( '+1 day' );
		}
		wp_schedule_event( $next->getTimestamp(), 'weekly', self::CRON_WEEKLY );
	}

	/**
	 * Geplante Aufgaben entfernen.
	 */
	public static function unschedule(): void {
		wp_clear_scheduled_hook( self::CRON_WEEKLY );
		wp_clear_scheduled_hook( self::CRON_STEP );
	}
}
