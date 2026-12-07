<?php
/**
 * Medien-Prüfung: Ablauf in kleinen Schritten (im Hintergrund per Cron oder bei geöffneter
 * Seite per AJAX).
 *
 * Abschnitte: posts (Beiträge und ihre Felder) → options (Einstellungen) → terms
 * (Begriffs-Felder) → files (Ergebnis je Datei: Stufe, Größe, Art) → fertig.
 *
 * @package MediaBees\AIO
 */

namespace MediaBees\AIO\Modules\Media_Folders;

use WP_Error;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Ablauf der Medien-Prüfung.
 */
final class Check_Scanner {

	public const CRON_WEEKLY = 'mbaio_mc_weekly';
	public const CRON_STEP   = 'mbaio_mc_step';

	/**
	 * Nach dieser Zeit ohne Fortschritt gilt eine Prüfung als abgebrochen.
	 */
	private const STALE = 2 * HOUR_IN_SECONDS;

	/**
	 * Stückgrößen je Abschnitt.
	 */
	private const BATCH = array(
		'posts'   => 25,
		'options' => 200,
		'terms'   => 300,
		'files'   => 200,
	);

	/**
	 * Läuft gerade eine Prüfung?
	 */
	public static function running(): bool {
		$state = Check_Db::state();
		return $state['scan'] > 0 && '' !== $state['phase'] && ( time() - $state['touched'] ) < self::STALE;
	}

	/**
	 * Bedingung für die durchsuchten Beiträge.
	 */
	private static function posts_where(): string {
		$types    = "'" . implode( "','", array_map( 'esc_sql', Check_Finder::SKIP_TYPES ) ) . "'";
		$statuses = "'" . implode( "','", array_map( 'esc_sql', Check_Finder::STATUSES ) ) . "'";
		return "post_type NOT IN ({$types}) AND post_status IN ({$statuses})";
	}

	/**
	 * Bedingung für die durchsuchten Einstellungen.
	 */
	private static function options_where(): string {
		global $wpdb;
		$where = array();
		foreach ( Check_Finder::SKIP_OPTIONS_LIKE as $like ) {
			$where[] = $wpdb->prepare( 'option_name NOT LIKE %s', $like );
		}
		$where[] = "option_name NOT IN ('" . implode( "','", array_map( 'esc_sql', Check_Finder::SKIP_OPTIONS ) ) . "')";
		return implode( ' AND ', $where );
	}

	/**
	 * Prüfung starten.
	 *
	 * @param string $trigger manual oder auto.
	 * @return true|WP_Error
	 */
	public static function start( string $trigger ) {
		global $wpdb;
		Check_Db::maybe_install();
		if ( self::running() ) {
			return true;
		}
		if ( ! Check_Db::lock( 60 ) ) {
			return new WP_Error( 'mbaio_mc_busy', __( 'Es läuft gerade ein Prüfschritt. Bitte in einer Minute noch einmal versuchen.', 'mediabees-all-in-one' ) );
		}
		$total = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->posts} WHERE " . self::posts_where() ) // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared -- Feste Bedingung.
			+ (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->options} WHERE " . self::options_where() ) // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared -- Feste Bedingung.
			+ (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->termmeta}" ) // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			+ (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->posts} WHERE post_type = 'attachment'" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		Check_Db::save_state(
			array(
				'scan'    => Check_Db::next_scan_id(),
				'phase'   => 'posts',
				'cursor'  => 0,
				'done'    => 0,
				'total'   => max( 1, $total ),
				'started' => time(),
				'touched' => time(),
				'trigger' => 'auto' === $trigger ? 'auto' : 'manual',
			)
		);
		Check_Db::unlock();
		self::schedule_step( 'auto' === $trigger ? 5 : 60 );
		return true;
	}

	/**
	 * Ein Stück weiterarbeiten.
	 *
	 * @param float $budget Sekunden.
	 * @return array{running:bool, done:int, total:int, percent:int, text:string}
	 */
	public static function step( float $budget ): array {
		if ( ! self::running() || ! Check_Db::lock( (int) ceil( $budget ) + 60 ) ) {
			return self::progress();
		}
		if ( function_exists( 'set_time_limit' ) ) {
			@set_time_limit( (int) ceil( $budget ) + 60 ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- Nicht überall erlaubt.
		}
		$end   = microtime( true ) + $budget;
		$state = Check_Db::state();
		while ( '' !== $state['phase'] && microtime( true ) < $end ) {
			$state            = self::batch( $state );
			$state['touched'] = time();
			Check_Db::save_state( 'done' === $state['phase'] ? array() : $state );
			if ( 'done' === $state['phase'] ) {
				self::finish( $state['scan'] );
				break;
			}
		}
		Check_Db::unlock();
		return self::progress();
	}

	/**
	 * Ein Stück des aktuellen Abschnitts.
	 *
	 * @param array<string, mixed> $state Zustand.
	 * @return array<string, mixed> Neuer Zustand.
	 */
	private static function batch( array $state ): array {
		global $wpdb;
		$scan   = (int) $state['scan'];
		$cursor = (int) $state['cursor'];
		$phase  = (string) $state['phase'];
		$size   = self::BATCH[ $phase ] ?? 100;
		$next   = array(
			'posts'   => 'options',
			'options' => 'terms',
			'terms'   => 'files',
			'files'   => 'done',
		);

		if ( 'posts' === $phase ) {
			$ids = array_map( 'intval', (array) $wpdb->get_col( $wpdb->prepare( "SELECT ID FROM {$wpdb->posts} WHERE ID > %d AND " . self::posts_where() . ' ORDER BY ID LIMIT %d', $cursor, $size ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared -- Feste Bedingung.
			if ( $ids ) {
				Check_Db::add_refs( $scan, Check_Finder::posts( $ids ) );
				$cursor = (int) end( $ids );
			}
			$count = count( $ids );
		} elseif ( 'options' === $phase ) {
			$rows = (array) $wpdb->get_results( $wpdb->prepare( "SELECT option_id, option_name, option_value FROM {$wpdb->options} WHERE option_id > %d AND " . self::options_where() . ' ORDER BY option_id LIMIT %d', $cursor, $size ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared -- Feste Bedingung.
			if ( $rows ) {
				Check_Db::add_refs( $scan, Check_Finder::options( $rows ) );
				$cursor = (int) end( $rows )['option_id'];
			}
			$count = count( $rows );
		} elseif ( 'terms' === $phase ) {
			$rows = (array) $wpdb->get_results( $wpdb->prepare( "SELECT meta_id, term_id, meta_key, meta_value FROM {$wpdb->termmeta} WHERE meta_id > %d ORDER BY meta_id LIMIT %d", $cursor, $size ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			if ( $rows ) {
				Check_Db::add_refs( $scan, Check_Finder::terms( $rows ) );
				$cursor = (int) end( $rows )['meta_id'];
			}
			$count = count( $rows );
		} else {
			$ids = array_map( 'intval', (array) $wpdb->get_col( $wpdb->prepare( "SELECT ID FROM {$wpdb->posts} WHERE post_type = 'attachment' AND ID > %d ORDER BY ID LIMIT %d", $cursor, $size ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			if ( $ids ) {
				$index  = Check_Index::get();
				$levels = Check_Db::levels( $scan, $ids );
				$rows   = array();
				foreach ( $ids as $id ) {
					$rows[] = array(
						'att'   => $id,
						'level' => $levels[ $id ] ?? Check_Db::UNUSED,
						'bytes' => $index->bytes( $id ),
						'kind'  => $index->kind( $id ),
					);
				}
				Check_Db::add_files( $scan, $rows );
				$cursor = (int) end( $ids );
			}
			$count = count( $ids );
		}

		$state['done'] = min( (int) $state['total'], (int) $state['done'] + $count );
		if ( $count < $size ) {
			$state['phase']  = $next[ $phase ] ?? 'done';
			$state['cursor'] = 0;
		} else {
			$state['cursor'] = $cursor;
		}
		return $state;
	}

	/**
	 * Abschluss: Zahlen speichern, alte Prüfungen löschen.
	 *
	 * @param int $scan Prüfung.
	 */
	private static function finish( int $scan ): void {
		Check_Db::recount( $scan );
		$summary               = Check_Db::summary();
		$summary['finished']   = time();
		$summary['error']      = '';
		$summary['error_time'] = 0;
		Check_Db::save_summary( $summary );
		Check_Db::delete_other_scans( $scan );
		wp_clear_scheduled_hook( self::CRON_STEP );
	}

	/**
	 * Fortschritt.
	 *
	 * @return array{running:bool, done:int, total:int, percent:int, text:string}
	 */
	public static function progress(): array {
		$state   = Check_Db::state();
		$running = self::running();
		$labels  = array(
			'posts'   => __( 'Seiten, Beiträge und Vorlagen werden durchsucht …', 'mediabees-all-in-one' ),
			'options' => __( 'Einstellungen werden durchsucht …', 'mediabees-all-in-one' ),
			'terms'   => __( 'Kategorien werden durchsucht …', 'mediabees-all-in-one' ),
			'files'   => __( 'Dateien werden ausgewertet …', 'mediabees-all-in-one' ),
		);
		return array(
			'running' => $running,
			'done'    => $state['done'],
			'total'   => $state['total'],
			'percent' => $running ? (int) min( 99, max( 3, round( 100 * $state['done'] / max( 1, $state['total'] ) ) ) ) : 0,
			'text'    => $running ? ( $labels[ $state['phase'] ] ?? '' ) : '',
		);
	}

	/**
	 * Nächsten Hintergrundschritt einplanen.
	 *
	 * @param int $delay Sekunden.
	 */
	public static function schedule_step( int $delay ): void {
		if ( ! wp_next_scheduled( self::CRON_STEP ) ) {
			wp_schedule_single_event( time() + $delay, self::CRON_STEP );
		}
	}

	/**
	 * Cron: wöchentlich.
	 */
	public static function cron_weekly(): void {
		if ( ! self::running() ) {
			self::start( 'auto' );
		}
	}

	/**
	 * Cron: nächster Schritt.
	 */
	public static function cron_step(): void {
		self::step( 20.0 );
		if ( self::running() ) {
			self::schedule_step( 10 );
		}
	}

	/**
	 * Wöchentliche Prüfung einplanen (nachts).
	 */
	public static function schedule_weekly(): void {
		if ( wp_next_scheduled( self::CRON_WEEKLY ) ) {
			return;
		}
		$now  = new \DateTimeImmutable( 'now', wp_timezone() );
		$next = $now->setTime( 5, wp_rand( 0, 59 ) );
		if ( $next <= $now ) {
			$next = $next->modify( '+1 day' );
		}
		wp_schedule_event( $next->getTimestamp(), 'weekly', self::CRON_WEEKLY );
	}

	/**
	 * Alle Termine entfernen.
	 */
	public static function unschedule(): void {
		wp_clear_scheduled_hook( self::CRON_WEEKLY );
		wp_clear_scheduled_hook( self::CRON_STEP );
	}

	/* ---------------------------------------------------------------------
	 * Löschen
	 * ------------------------------------------------------------------- */

	/**
	 * Kurz vor dem Löschen noch einmal suchen: steht die Datei (Pfad ohne Endung oder ID als
	 * Beitragsbild) inzwischen irgendwo? Dann nicht löschen.
	 *
	 * @param int $id Datei.
	 */
	public static function still_unused( int $id ): bool {
		global $wpdb;
		$file = (string) get_post_meta( $id, '_wp_attached_file', true );
		if ( '' === $file ) {
			return true;
		}
		if ( (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->postmeta} WHERE meta_key IN ('_thumbnail_id', '_mbaio_seo_og_image') AND meta_value = %s", (string) $id ) ) > 0 ) { // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			return false;
		}
		$base = Check_Index::get()->base_path;
		$stem = (string) preg_replace( '~\.[a-z0-9]+$~i', '', $file );
		$stem = '' !== $base ? basename( $base ) . '/' . $stem : $stem;
		$like = array(
			'%' . $wpdb->esc_like( $stem ) . '%',
			'%' . $wpdb->esc_like( str_replace( '/', '\\/', $stem ) ) . '%',
		);
		$skip  = "'" . implode( "','", array_map( 'esc_sql', Check_Finder::SKIP_TYPES ) ) . "'";
		$found = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->posts} WHERE post_type NOT IN ({$skip}) AND post_status <> 'trash' AND (post_content LIKE %s OR post_content LIKE %s)", $like[0], $like[1] ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Feste Liste.
		if ( $found ) {
			return false;
		}
		$found = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->postmeta} m INNER JOIN {$wpdb->posts} p ON p.ID = m.post_id WHERE p.post_type NOT IN ({$skip}) AND p.post_status <> 'trash' AND (m.meta_value LIKE %s OR m.meta_value LIKE %s)", $like[0], $like[1] ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Feste Liste.
		return 0 === $found;
	}
}
