<?php
/**
 * Semantik: Prüfung in kleinen Schritten (Abruf jeder Seite wie ein Besucher).
 *
 * Ablauf: start() legt die Liste der Seiten an, step() ruft Seiten ab und speichert die
 * Überschriften, am Ende bewertet finish() alle Seiten zusammen (für Header/Footer und
 * doppelte H1 braucht es den Vergleich über alle Seiten).
 *
 * @package MediaBees\AIO
 */

namespace MediaBees\AIO\Modules\Semantics;

use MediaBees\AIO\Modules\Link_Checker\Checker;
use WP_Error;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Prüfung.
 */
final class Scanner {

	public const CRON_WEEKLY = 'mbaio_sem_weekly';
	public const CRON_STEP   = 'mbaio_sem_step';

	/**
	 * Höchstzahl Seiten je Prüfung.
	 */
	private const MAX_PAGES = 1000;

	/**
	 * Nach dieser Zeit ohne Fortschritt gilt eine Prüfung als abgebrochen.
	 */
	private const STALE = 2 * HOUR_IN_SECONDS;

	/**
	 * Läuft gerade eine Prüfung?
	 */
	public static function running(): bool {
		$state = Store::state();
		return $state['scan'] > 0 && '' !== $state['phase'] && ( time() - $state['touched'] ) < self::STALE;
	}

	/**
	 * Inhaltstypen, die geprüft werden.
	 *
	 * @return string[]
	 */
	public static function post_types(): array {
		$types = array( 'page' );
		if ( Semantics_Module::settings()['posts'] ) {
			$types[] = 'post';
		}
		return $types;
	}

	/**
	 * Prüfung starten.
	 *
	 * @param string $trigger manual oder auto.
	 * @return true|WP_Error
	 */
	public static function start( string $trigger ) {
		if ( ! Store::lock( 120 ) ) {
			return new WP_Error( 'mbaio_sem_busy', __( 'Es läuft gerade ein Prüfschritt. Bitte in einer Minute noch einmal versuchen.', 'mediabees-all-in-one' ) );
		}
		$preflight = Checker::preflight();
		if ( is_wp_error( $preflight ) ) {
			Store::save_state( array() );
			$summary               = Store::summary();
			$summary['error']      = $preflight->get_error_message();
			$summary['error_time'] = time();
			Store::save_summary( $summary );
			Store::unlock();
			return $preflight;
		}
		$ids = get_posts(
			array(
				'post_type'        => self::post_types(),
				'post_status'      => 'publish',
				'has_password'     => false,
				'posts_per_page'   => self::MAX_PAGES,
				'orderby'          => 'menu_order title',
				'order'            => 'ASC',
				'fields'           => 'ids',
				'no_found_rows'    => true,
				'suppress_filters' => true,
			)
		);
		// Startseite zuerst.
		$front = (int) get_option( 'page_on_front', 0 );
		$ids   = array_map( 'intval', (array) $ids );
		if ( $front > 0 && in_array( $front, $ids, true ) ) {
			$ids = array_merge( array( $front ), array_values( array_diff( $ids, array( $front ) ) ) );
		}
		Store::save_state(
			array(
				'scan'    => Store::next_scan_id(),
				'phase'   => 'fetch',
				'queue'   => $ids,
				'pos'     => 0,
				'started' => time(),
				'touched' => time(),
				'trigger' => 'auto' === $trigger ? 'auto' : 'manual',
			)
		);
		Store::unlock();
		self::schedule_step( 'auto' === $trigger ? 5 : 90 );
		return true;
	}

	/**
	 * Ein Stück weiterarbeiten.
	 *
	 * @param float $budget Sekunden.
	 * @return array<string, mixed> Fortschritt.
	 */
	public static function step( float $budget ): array {
		if ( ! self::running() || ! Store::lock( (int) ceil( $budget ) + 60 ) ) {
			return self::progress();
		}
		if ( function_exists( 'set_time_limit' ) ) {
			@set_time_limit( (int) ceil( $budget ) + 60 ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- Nicht überall erlaubt.
		}
		$end   = microtime( true ) + $budget;
		$state = Store::state();
		while ( $state['pos'] < count( $state['queue'] ) && microtime( true ) < $end ) {
			$id = $state['queue'][ $state['pos'] ];
			self::fetch_page( $id, $state['scan'] );
			++$state['pos'];
			$state['touched'] = time();
			Store::save_state( $state );
		}
		if ( $state['pos'] >= count( $state['queue'] ) ) {
			self::finish( $state );
		}
		Store::unlock();
		return self::progress();
	}

	/**
	 * Eine Seite abrufen und die Überschriften speichern.
	 *
	 * @param int $id   Seite.
	 * @param int $scan Prüfung.
	 */
	public static function fetch_page( int $id, int $scan ): void {
		$url = get_permalink( $id );
		if ( ! $url ) {
			return;
		}
		$response = wp_remote_get(
			$url,
			array(
				'timeout'             => 20,
				'redirection'         => 3,
				'limit_response_size' => 3 * MB_IN_BYTES,
				'sslverify'           => (bool) apply_filters( 'https_local_ssl_verify', false ),
				'user-agent'          => 'Mozilla/5.0 (compatible; MediaBees-Semantik)',
				'headers'             => array(
					Checker::HEADER => Checker::token(),
					'Cache-Control' => 'no-cache',
				),
			)
		);
		if ( is_wp_error( $response ) ) {
			Store::save_page(
				$id,
				$scan,
				array(
					't'    => time(),
					'code' => 0,
					'err'  => $response->get_error_message(),
					'h'    => array(),
					'i'    => array(),
				)
			);
			return;
		}
		$code = (int) wp_remote_retrieve_response_code( $response );
		$type = (string) wp_remote_retrieve_header( $response, 'content-type' );
		$data = array(
			't'    => time(),
			'code' => $code,
			'err'  => '',
			'h'    => array(),
			'i'    => array(),
		);
		if ( $code >= 200 && $code < 300 && ( '' === $type || false !== stripos( $type, 'html' ) ) ) {
			$data['h'] = Parser::headings( (string) wp_remote_retrieve_body( $response ) );
		}
		Store::save_page( $id, $scan, $data );
	}

	/**
	 * Alle Seiten bewerten und das Ergebnis speichern.
	 *
	 * @param array<string, mixed> $state Zustand.
	 */
	private static function finish( array $state ): void {
		$scan = (int) $state['scan'];
		self::analyze( $scan );
		Store::delete_other_scans( $scan );
		Store::save_state( array() );
		wp_clear_scheduled_hook( self::CRON_STEP );
	}

	/**
	 * Bewertung (auch nach dem Aus-/Einblenden für die Zahlen).
	 *
	 * @param int $scan Prüfung.
	 */
	public static function analyze( int $scan ): void {
		$pages    = array();
		$failed   = array();
		$keywords = array();
		$seo      = \MediaBees\AIO\Plugin::instance()->registry()->is_enabled( 'seo' ) && class_exists( \MediaBees\AIO\Modules\Seo\Meta::class );
		foreach ( Store::pages_of( $scan ) as $id ) {
			$data = Store::page( $id );
			if ( null === $data ) {
				continue;
			}
			if ( $data['code'] < 200 || $data['code'] >= 300 ) {
				$failed[] = array(
					'id'      => $id,
					'code'    => $data['code'],
					'message' => (string) ( get_post_meta( $id, Store::META, true )['err'] ?? '' ),
				);
				continue;
			}
			$pages[ $id ] = $data['h'];
			if ( $seo ) {
				$list            = \MediaBees\AIO\Modules\Seo\Meta::get_keywords( $id );
				$keywords[ $id ] = (string) ( $list[0] ?? '' );
			}
		}
		$result  = Analyzer::run( $pages, $keywords );
		$ignored = Store::ignored();
		$counts  = array(
			'pages_error' => 0,
			'pages_hint'  => 0,
			'errors'      => 0,
			'hints'       => 0,
		);
		foreach ( $result['pages'] as $id => $issues ) {
			$data      = Store::page( (int) $id );
			$data['i'] = $issues;
			Store::save_page( (int) $id, $scan, $data );
			$err  = 0;
			$hint = 0;
			foreach ( $issues as $issue ) {
				if ( isset( $ignored[ Analyzer::hash( (int) $id, $issue ) ] ) ) {
					continue;
				}
				'error' === $issue['sev'] ? ++$err : ++$hint;
			}
			$counts['errors'] += $err;
			$counts['hints']  += $hint;
			if ( $err ) {
				++$counts['pages_error'];
			} elseif ( $hint ) {
				++$counts['pages_hint'];
			}
		}
		$global_errors = 0;
		foreach ( $result['global']['issues'] as $issue ) {
			if ( isset( $ignored[ Analyzer::hash( 0, $issue ) ] ) ) {
				continue;
			}
			if ( 'error' === $issue['sev'] ) {
				++$global_errors;
				++$counts['errors'];
			} else {
				++$counts['hints'];
			}
		}
		$old = Store::summary();
		Store::save_summary(
			array(
				'scan'          => $scan,
				'finished'      => $old['scan'] === $scan && $old['finished'] ? $old['finished'] : time(),
				'pages'         => count( $pages ),
				'failed'        => $failed,
				'pages_error'   => $counts['pages_error'],
				'pages_hint'    => $counts['pages_hint'],
				'errors'        => $counts['errors'],
				'hints'         => $counts['hints'],
				'global_errors' => $global_errors,
				'global'        => $result['global'],
				'error'         => '',
				'error_time'    => 0,
			)
		);
	}

	/**
	 * Fortschritt.
	 *
	 * @return array{running:bool, done:int, total:int, percent:int, text:string}
	 */
	public static function progress(): array {
		$state   = Store::state();
		$running = self::running();
		$total   = count( $state['queue'] );
		$done    = min( $total, $state['pos'] );
		return array(
			'running' => $running,
			'done'    => $done,
			'total'   => $total,
			'percent' => $running ? ( $total ? (int) min( 99, max( 3, round( 100 * $done / $total ) ) ) : 99 ) : 0,
			/* translators: 1: geprüfte Seiten, 2: alle Seiten */
			'text'    => $running ? sprintf( __( '%1$s von %2$s Seiten geprüft …', 'mediabees-all-in-one' ), number_format_i18n( $done ), number_format_i18n( $total ) ) : '',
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
	 * Wöchentliche Prüfung einplanen (nachts, eine Stunde nach der Link-Prüfung).
	 */
	public static function schedule_weekly(): void {
		if ( wp_next_scheduled( self::CRON_WEEKLY ) ) {
			return;
		}
		$now  = new \DateTimeImmutable( 'now', wp_timezone() );
		$next = $now->setTime( 4, wp_rand( 0, 59 ) );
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
}
