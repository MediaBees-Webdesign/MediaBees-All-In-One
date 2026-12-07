<?php
/**
 * Semantik: Speicher (Zustand der Prüfung, Ergebnis, Ergebnis je Seite, ausgeblendete Funde).
 *
 * Das Ergebnis je Seite liegt als Post-Meta an der Seite selbst (_mbaio_sem), so braucht das
 * Modul keine eigene Tabelle. Die Kennung der Prüfung (_mbaio_sem_scan) zeigt, ob es aktuell ist.
 *
 * @package MediaBees\AIO
 */

namespace MediaBees\AIO\Modules\Semantics;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Speicher.
 */
final class Store {

	public const STATE_OPTION   = 'mbaio_sem_state';
	public const SUMMARY_OPTION = 'mbaio_sem_summary';
	public const IGNORED_OPTION = 'mbaio_sem_ignored';
	public const SEQ_OPTION     = 'mbaio_sem_seq';
	public const LOCK_OPTION    = 'mbaio_sem_lock';
	public const META           = '_mbaio_sem';
	public const META_SCAN      = '_mbaio_sem_scan';

	/**
	 * Höchstzahl ausgeblendeter Funde.
	 */
	public const MAX_IGNORED = 500;

	/**
	 * Zustand der laufenden Prüfung.
	 *
	 * @return array{scan:int, phase:string, queue:array<int,int>, pos:int, started:int, touched:int, trigger:string}
	 */
	public static function state(): array {
		$state = get_option( self::STATE_OPTION, array() );
		$state = is_array( $state ) ? $state : array();
		return array(
			'scan'    => (int) ( $state['scan'] ?? 0 ),
			'phase'   => (string) ( $state['phase'] ?? '' ),
			'queue'   => array_values( array_map( 'intval', (array) ( $state['queue'] ?? array() ) ) ),
			'pos'     => (int) ( $state['pos'] ?? 0 ),
			'started' => (int) ( $state['started'] ?? 0 ),
			'touched' => (int) ( $state['touched'] ?? 0 ),
			'trigger' => (string) ( $state['trigger'] ?? '' ),
		);
	}

	/**
	 * Zustand speichern.
	 *
	 * @param array<string, mixed> $state Zustand.
	 */
	public static function save_state( array $state ): void {
		update_option( self::STATE_OPTION, $state, false );
	}

	/**
	 * Nächste Nummer einer Prüfung.
	 */
	public static function next_scan_id(): int {
		$next = (int) get_option( self::SEQ_OPTION, 0 ) + 1;
		update_option( self::SEQ_OPTION, $next, false );
		return $next;
	}

	/**
	 * Ergebnis der letzten fertigen Prüfung.
	 *
	 * @return array{scan:int, finished:int, pages:int, failed:array<int,array{id:int,code:int,message:string}>, pages_error:int, pages_hint:int, errors:int, hints:int, global:array<string,mixed>, error:string, error_time:int}
	 */
	public static function summary(): array {
		$s = get_option( self::SUMMARY_OPTION, array() );
		$s = is_array( $s ) ? $s : array();
		return array(
			'scan'        => (int) ( $s['scan'] ?? 0 ),
			'finished'    => (int) ( $s['finished'] ?? 0 ),
			'pages'       => (int) ( $s['pages'] ?? 0 ),
			'failed'      => is_array( $s['failed'] ?? null ) ? $s['failed'] : array(),
			'pages_error' => (int) ( $s['pages_error'] ?? 0 ),
			'pages_hint'  => (int) ( $s['pages_hint'] ?? 0 ),
			'errors'      => (int) ( $s['errors'] ?? 0 ),
			'hints'       => (int) ( $s['hints'] ?? 0 ),
			'global'      => is_array( $s['global'] ?? null ) ? $s['global'] : array(
				'headings' => array(),
				'issues'   => array(),
			),
			'error'       => (string) ( $s['error'] ?? '' ),
			'error_time'  => (int) ( $s['error_time'] ?? 0 ),
		);
	}

	/**
	 * Ergebnis speichern.
	 *
	 * @param array<string, mixed> $summary Ergebnis.
	 */
	public static function save_summary( array $summary ): void {
		update_option( self::SUMMARY_OPTION, $summary, true );
	}

	/**
	 * Ergebnis einer Seite oder null.
	 *
	 * @param int $post_id Seite.
	 * @return array{t:int, code:int, h:array<int,array<int,mixed>>, i:array<int,array<string,mixed>>}|null
	 */
	public static function page( int $post_id ): ?array {
		$data = get_post_meta( $post_id, self::META, true );
		if ( ! is_array( $data ) || ! isset( $data['h'] ) ) {
			return null;
		}
		return array(
			't'    => (int) ( $data['t'] ?? 0 ),
			'code' => (int) ( $data['code'] ?? 0 ),
			'h'    => is_array( $data['h'] ) ? $data['h'] : array(),
			'i'    => is_array( $data['i'] ?? null ) ? $data['i'] : array(),
		);
	}

	/**
	 * Ergebnis einer Seite speichern.
	 *
	 * @param int                  $post_id Seite.
	 * @param int                  $scan    Prüfung.
	 * @param array<string, mixed> $data    Daten.
	 */
	public static function save_page( int $post_id, int $scan, array $data ): void {
		update_post_meta( $post_id, self::META, $data );
		update_post_meta( $post_id, self::META_SCAN, $scan );
	}

	/**
	 * Seiten mit Ergebnis der Prüfung.
	 *
	 * @param int $scan Prüfung.
	 * @return int[]
	 */
	public static function pages_of( int $scan ): array {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$ids = $wpdb->get_col( $wpdb->prepare( "SELECT post_id FROM {$wpdb->postmeta} WHERE meta_key = %s AND meta_value = %s ORDER BY post_id ASC", self::META_SCAN, (string) $scan ) );
		return array_map( 'intval', (array) $ids );
	}

	/**
	 * Ergebnisse älterer Prüfungen entfernen.
	 *
	 * @param int $keep Aktuelle Prüfung (0 = alle löschen).
	 */
	public static function delete_other_scans( int $keep ): void {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$ids = $wpdb->get_col( $wpdb->prepare( "SELECT post_id FROM {$wpdb->postmeta} WHERE meta_key = %s AND meta_value <> %s", self::META_SCAN, (string) $keep ) );
		foreach ( (array) $ids as $id ) {
			delete_post_meta( (int) $id, self::META );
			delete_post_meta( (int) $id, self::META_SCAN );
		}
	}

	/**
	 * Ausgeblendete Funde (Kennung => Beschreibung).
	 *
	 * @return array<string, string>
	 */
	public static function ignored(): array {
		$list = get_option( self::IGNORED_OPTION, array() );
		$out  = array();
		foreach ( is_array( $list ) ? $list : array() as $hash => $label ) {
			if ( is_string( $hash ) && preg_match( '/^[a-f0-9]{32}$/', $hash ) && is_string( $label ) ) {
				$out[ $hash ] = $label;
			}
		}
		return $out;
	}

	/**
	 * Fund aus- oder einblenden.
	 *
	 * @param string $hash   Kennung.
	 * @param string $label  Beschreibung.
	 * @param bool   $ignore Ausblenden?
	 */
	public static function set_ignored( string $hash, string $label, bool $ignore ): bool {
		$list = self::ignored();
		if ( $ignore ) {
			if ( ! isset( $list[ $hash ] ) && count( $list ) >= self::MAX_IGNORED ) {
				return false;
			}
			$list[ $hash ] = $label;
		} else {
			unset( $list[ $hash ] );
		}
		update_option( self::IGNORED_OPTION, $list, false );
		return true;
	}

	/**
	 * Sperre gegen doppelte Schritte.
	 *
	 * @param int $seconds Dauer.
	 */
	public static function lock( int $seconds = 90 ): bool {
		$now  = time();
		$lock = (int) get_option( self::LOCK_OPTION, 0 );
		if ( $lock > $now ) {
			return false;
		}
		update_option( self::LOCK_OPTION, $now + $seconds, false );
		return true;
	}

	/**
	 * Sperre lösen.
	 */
	public static function unlock(): void {
		delete_option( self::LOCK_OPTION );
	}

	/**
	 * Alles entfernen.
	 */
	public static function drop(): void {
		self::delete_other_scans( 0 );
		foreach ( array( self::STATE_OPTION, self::SUMMARY_OPTION, self::IGNORED_OPTION, self::SEQ_OPTION, self::LOCK_OPTION ) as $option ) {
			delete_option( $option );
		}
	}
}
