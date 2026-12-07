<?php
/**
 * 404-Protokoll: welche Adressen laufen ins Leere?
 *
 * Datenschutz: Gespeichert werden nur die aufgerufene Adresse (ohne Tracking-Parameter),
 * die Anzahl, erster und letzter Aufruf sowie die verweisende Seite ohne Parameter –
 * keine IP-Adressen, keine Browser-Kennungen. Alte Einträge werden automatisch gelöscht.
 *
 * @package MediaBees\AIO
 */

namespace MediaBees\AIO\Modules\Redirects;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * 404-Protokoll.
 */
final class Log {

	/**
	 * Höchstzahl an Einträgen (Schutz vor Überflutung durch Bots).
	 */
	public const MAX_ROWS = 10000;

	/**
	 * Zwischenspeicher „Protokoll voll?“.
	 */
	public const FULL_TRANSIENT = 'mbaio_404_log_full';

	/**
	 * Aufrufe dieser Art werden nicht protokolliert: typische Angriffs-Scans nach
	 * versteckten Dateien, Sicherungskopien und WordPress-Systemdateien.
	 */
	private const SKIP = '#(?:^|/)\.|^/(?:wp-admin|wp-includes|wp-content/(?:plugins|themes|uploads/(?:[^/]+/)*[^/]+\.php))(?:/|$)|\.(?:sql|bak|old|orig|save|swp|ini|log|env|git|svn|sh|cgi)(?:$|\?)#i';

	/**
	 * Einen 404-Aufruf protokollieren.
	 *
	 * @param string $url      Aufgerufene Adresse (vereinheitlicht, ohne Tracking-Parameter).
	 * @param string $referrer Verweisende Seite (roh).
	 */
	public static function record( string $url, string $referrer ): void {
		global $wpdb;

		// Vereinheitlichen (ändert bereits vereinheitlichte Adressen nicht), damit der
		// Eintrag zur Weiterleitung passt, die später daraus angelegt wird.
		$parts = explode( '?', $url, 2 );
		$url   = Path::normalize( $parts[0], $parts[1] ?? '', false );

		if ( '' === $url || preg_match( self::SKIP, $url ) ) {
			return;
		}

		/**
		 * Einzelne 404-Aufrufe vom Protokoll ausnehmen.
		 *
		 * @param bool   $skip Nicht protokollieren?
		 * @param string $url  Aufgerufene Adresse.
		 */
		if ( apply_filters( 'mbaio_404_log_skip', false, $url ) ) {
			return;
		}

		$now      = current_time( 'mysql', true );
		$referrer = self::clean_referrer( $referrer );
		$table    = Store::log_table();
		$key      = Path::key( $url );

		// Verweisende Seite nur überschreiben, wenn eine bekannt ist.
		$ref_sql  = '' !== $referrer ? ', referrer = %s' : '';
		$ref_args = '' !== $referrer ? array( $referrer ) : array();

		// Ist das Protokoll voll (z. B. durch Bots mit zufälligen Adressen), werden nur noch
		// vorhandene Einträge hochgezählt – so verdrängen Bots keine echten Einträge.
		if ( self::is_full() ) {
			$wpdb->query( $wpdb->prepare( "UPDATE {$table} SET hits = hits + 1, last_seen = %s{$ref_sql} WHERE url_hash = %s", array_merge( array( $now ), $ref_args, array( $key ) ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Fester Tabellenname und feste SQL-Teile.
			return;
		}

		// Ein Eintrag pro Adresse: neu anlegen oder Zähler erhöhen. Werte werden erneut
		// gebunden statt VALUES() zu nutzen (in MySQL 8 veraltet).
		$wpdb->query( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$wpdb->prepare(
				"INSERT INTO {$table} (url_hash, url, referrer, hits, first_seen, last_seen) VALUES (%s, %s, %s, 1, %s, %s) ON DUPLICATE KEY UPDATE hits = hits + 1, last_seen = %s{$ref_sql}", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Fester Tabellenname und feste SQL-Teile.
				array_merge( array( $key, $url, $referrer, $now, $now, $now ), $ref_args )
			)
		);

		// Gelegentlich aufräumen, damit die Tabelle auch bei vielen Bot-Aufrufen klein bleibt.
		if ( 1 === wp_rand( 1, 200 ) ) {
			self::cap();
		}
	}

	/**
	 * Hat das Protokoll die Höchstzahl erreicht? (10 Minuten zwischengespeichert)
	 */
	private static function is_full(): bool {
		global $wpdb;
		$state = get_transient( self::FULL_TRANSIENT );
		if ( false === $state ) {
			$count = (int) $wpdb->get_var( 'SELECT COUNT(*) FROM ' . Store::log_table() ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared -- Fester Tabellenname.
			$state = $count >= self::MAX_ROWS ? 'yes' : 'no';
			set_transient( self::FULL_TRANSIENT, $state, 10 * MINUTE_IN_SECONDS );
		}
		return 'yes' === $state;
	}

	/**
	 * Verweisende Seite ohne Parameter (können persönliche Daten enthalten).
	 *
	 * @param string $referrer Roh.
	 */
	public static function clean_referrer( string $referrer ): string {
		$referrer = trim( $referrer );
		if ( '' === $referrer ) {
			return '';
		}
		$parts = wp_parse_url( $referrer );
		if ( ! is_array( $parts ) || empty( $parts['host'] ) || ! in_array( strtolower( (string) ( $parts['scheme'] ?? '' ) ), array( 'http', 'https' ), true ) ) {
			return '';
		}
		$url = strtolower( (string) $parts['scheme'] ) . '://' . strtolower( (string) $parts['host'] ) . ( isset( $parts['port'] ) ? ':' . (int) $parts['port'] : '' ) . ( $parts['path'] ?? '/' );
		$url = esc_url_raw( $url, array( 'http', 'https' ) );
		return mb_substr( $url, 0, 255, 'UTF-8' );
	}

	/**
	 * Alte Einträge löschen und die Höchstzahl einhalten.
	 *
	 * @param int $days Aufbewahrungsdauer in Tagen.
	 */
	public static function prune( int $days ): void {
		global $wpdb;
		$days   = max( 1, $days );
		$cutoff = gmdate( 'Y-m-d H:i:s', time() - $days * DAY_IN_SECONDS );
		$wpdb->query( $wpdb->prepare( 'DELETE FROM ' . Store::log_table() . ' WHERE last_seen < %s', $cutoff ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared -- Fester Tabellenname.
		self::cap();
	}

	/**
	 * Höchstzahl einhalten: die am längsten nicht mehr aufgerufenen Einträge löschen.
	 */
	public static function cap(): void {
		global $wpdb;
		$table = Store::log_table();
		$limit = $wpdb->get_var( $wpdb->prepare( "SELECT last_seen FROM {$table} ORDER BY last_seen DESC LIMIT 1 OFFSET %d", self::MAX_ROWS ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Fester Tabellenname.
		if ( null !== $limit ) {
			$wpdb->query( $wpdb->prepare( "DELETE FROM {$table} WHERE last_seen <= %s", $limit ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Fester Tabellenname.
		}
		delete_transient( self::FULL_TRANSIENT );
	}

	/**
	 * Eintrag zu einer Adresse löschen (z. B. nachdem eine Weiterleitung angelegt wurde).
	 *
	 * @param string $key Vergleichsschlüssel.
	 */
	public static function delete_by_key( string $key ): void {
		global $wpdb;
		$wpdb->delete( Store::log_table(), array( 'url_hash' => $key ), array( '%s' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	}

	/**
	 * Einträge löschen.
	 *
	 * @param int[] $ids IDs.
	 * @return int Anzahl.
	 */
	public static function delete( array $ids ): int {
		global $wpdb;
		$ids = array_values( array_unique( array_filter( array_map( 'absint', $ids ) ) ) );
		if ( ! $ids ) {
			return 0;
		}
		$placeholders = implode( ',', array_fill( 0, count( $ids ), '%d' ) );
		return (int) $wpdb->query( $wpdb->prepare( 'DELETE FROM ' . Store::log_table() . " WHERE id IN ({$placeholders})", $ids ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- Platzhalter werden oben erzeugt.
	}

	/**
	 * Protokoll leeren.
	 */
	public static function clear(): void {
		global $wpdb;
		$wpdb->query( 'DELETE FROM ' . Store::log_table() ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared -- Fester Tabellenname.
		delete_transient( self::FULL_TRANSIENT );
	}

	/**
	 * Ein Eintrag anhand der ID.
	 *
	 * @param int $id ID.
	 * @return array<string, mixed>|null
	 */
	public static function get( int $id ): ?array {
		global $wpdb;
		$row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . Store::log_table() . ' WHERE id = %d', $id ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared -- Fester Tabellenname.
		return is_array( $row ) ? $row : null;
	}

	/**
	 * Liste für die Verwaltung.
	 *
	 * @param string $orderby  hits oder last_seen.
	 * @param int    $page     Seite (ab 1).
	 * @param int    $per_page Einträge pro Seite.
	 * @return array{rows:array<int, array<string, mixed>>, total:int}
	 */
	public static function query( string $orderby, int $page, int $per_page ): array {
		global $wpdb;
		$table = Store::log_table();
		$order = 'last_seen' === $orderby ? 'last_seen DESC, hits DESC' : 'hits DESC, last_seen DESC';
		$total = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$table}" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Fester Tabellenname.
		$rows  = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$table} ORDER BY {$order} LIMIT %d OFFSET %d", $per_page, max( 0, ( $page - 1 ) * $per_page ) ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Fester Tabellenname, feste Sortierung.
		return array(
			'rows'  => is_array( $rows ) ? $rows : array(),
			'total' => $total,
		);
	}
}
