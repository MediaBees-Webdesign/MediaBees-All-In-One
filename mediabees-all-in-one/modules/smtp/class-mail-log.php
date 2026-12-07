<?php
/**
 * Versandprotokoll: Datum, Empfänger, Betreff, Status – ohne Inhalt und Anhänge.
 *
 * @package MediaBees\AIO
 */

namespace MediaBees\AIO\Modules\Smtp;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Versandprotokoll.
 */
final class Mail_Log {

	/**
	 * Version des Tabellenaufbaus.
	 */
	public const DB_VERSION = '1';

	/**
	 * Option mit der installierten Tabellen-Version.
	 */
	public const DB_OPTION = 'mbaio_mail_log_db';

	/**
	 * Höchstzahl an Einträgen.
	 */
	public const MAX_ROWS = 5000;

	/**
	 * Tabellenname.
	 */
	public static function table(): string {
		global $wpdb;
		return $wpdb->prefix . 'mbaio_mail_log';
	}

	/**
	 * Tabelle anlegen, falls nötig.
	 */
	public static function maybe_install(): void {
		if ( self::DB_VERSION === get_option( self::DB_OPTION ) ) {
			return;
		}
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		$table   = self::table();
		$charset = $wpdb->get_charset_collate();
		dbDelta(
			"CREATE TABLE {$table} (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  sent_at datetime NOT NULL,
  recipients varchar(255) NOT NULL DEFAULT '',
  subject varchar(255) NOT NULL DEFAULT '',
  status varchar(10) NOT NULL DEFAULT 'sent',
  error varchar(255) NOT NULL DEFAULT '',
  PRIMARY KEY  (id),
  KEY sent_at (sent_at),
  KEY status (status)
) {$charset};"
		);
		update_option( self::DB_OPTION, self::DB_VERSION, true );
	}

	/**
	 * Ist die zuletzt protokollierte E-Mail fehlgeschlagen?
	 */
	public static function last_failed(): bool {
		global $wpdb;
		if ( self::DB_VERSION !== get_option( self::DB_OPTION ) ) {
			return false;
		}
		$suppress = $wpdb->suppress_errors( true );
		$status   = $wpdb->get_var( 'SELECT status FROM ' . self::table() . ' ORDER BY id DESC LIMIT 1' ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared -- Fester Tabellenname.
		$wpdb->suppress_errors( $suppress );
		return 'failed' === $status;
	}

	/**
	 * Tabelle entfernen (Deinstallation).
	 */
	public static function drop(): void {
		global $wpdb;
		$wpdb->query( 'DROP TABLE IF EXISTS ' . self::table() ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared -- Fester Tabellenname.
		delete_option( self::DB_OPTION );
	}

	/**
	 * Multisite: Tabelle beim Löschen einer Website mit entfernen.
	 *
	 * @param string[] $tables Tabellen.
	 * @return string[]
	 */
	public static function drop_tables_on_site_delete( $tables ): array {
		$tables   = is_array( $tables ) ? $tables : array();
		$tables[] = self::table();
		return $tables;
	}

	/**
	 * Erfolgreicher Versand (wp_mail_succeeded).
	 *
	 * @param array<string, mixed> $mail Daten der E-Mail.
	 */
	public static function on_success( $mail ): void {
		$mail = is_array( $mail ) ? $mail : array();
		self::add( $mail['to'] ?? '', $mail['subject'] ?? '', 'sent', '' );
	}

	/**
	 * Fehlgeschlagener Versand (wp_mail_failed).
	 *
	 * @param \WP_Error $error Fehler.
	 */
	public static function on_failure( $error ): void {
		if ( ! $error instanceof \WP_Error ) {
			return;
		}
		$data = $error->get_error_data();
		$data = is_array( $data ) ? $data : array();
		self::add( $data['to'] ?? '', $data['subject'] ?? '', 'failed', $error->get_error_message() );
	}

	/**
	 * Eintrag speichern.
	 *
	 * @param mixed  $to      Empfänger (Text oder Liste).
	 * @param mixed  $subject Betreff.
	 * @param string $status  sent oder failed.
	 * @param string $error   Fehlermeldung.
	 */
	public static function add( $to, $subject, string $status, string $error ): void {
		global $wpdb;
		if ( is_array( $to ) ) {
			$to = implode( ', ', array_filter( array_map( 'strval', array_filter( $to, 'is_scalar' ) ) ) );
		}
		$clip = static function ( $text, int $max ): string {
			$text = is_scalar( $text ) ? (string) $text : '';
			$text = wp_check_invalid_utf8( (string) preg_replace( '/[\x00-\x1F\x7F]+/', ' ', $text ) );
			return mb_substr( trim( $text ), 0, $max, 'UTF-8' );
		};
		// Fehler leise behandeln (z. B. switch_to_blog() auf eine Website ohne Tabelle).
		$suppress = $wpdb->suppress_errors( true );
		$wpdb->insert( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			self::table(),
			array(
				'sent_at'    => current_time( 'mysql', true ),
				'recipients' => $clip( $to, 255 ),
				'subject'    => $clip( $subject, 255 ),
				'status'     => 'failed' === $status ? 'failed' : 'sent',
				'error'      => $clip( $error, 255 ),
			),
			array( '%s', '%s', '%s', '%s', '%s' )
		);
		$wpdb->suppress_errors( $suppress );
		if ( 1 === wp_rand( 1, 100 ) ) {
			self::cap();
		}
	}

	/**
	 * Alte Einträge löschen.
	 *
	 * @param int $days Aufbewahrung in Tagen.
	 */
	public static function prune( int $days ): void {
		global $wpdb;
		$cutoff = gmdate( 'Y-m-d H:i:s', time() - max( 1, $days ) * DAY_IN_SECONDS );
		$wpdb->query( $wpdb->prepare( 'DELETE FROM ' . self::table() . ' WHERE sent_at < %s', $cutoff ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared -- Fester Tabellenname.
		self::cap();
	}

	/**
	 * Höchstzahl einhalten.
	 */
	public static function cap(): void {
		global $wpdb;
		$table = self::table();
		$limit = $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$table} ORDER BY id DESC LIMIT 1 OFFSET %d", self::MAX_ROWS ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Fester Tabellenname.
		if ( null !== $limit ) {
			$wpdb->query( $wpdb->prepare( "DELETE FROM {$table} WHERE id <= %d", (int) $limit ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Fester Tabellenname.
		}
	}

	/**
	 * Protokoll leeren.
	 */
	public static function clear(): void {
		global $wpdb;
		$wpdb->query( 'DELETE FROM ' . self::table() ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared -- Fester Tabellenname.
	}

	/**
	 * Liste für die Verwaltung.
	 *
	 * @param bool $only_failed Nur Fehler.
	 * @param int  $page        Seite (ab 1).
	 * @param int  $per_page    Pro Seite.
	 * @return array{rows:array<int, array<string, mixed>>, total:int, failed:int}
	 */
	public static function query( bool $only_failed, int $page, int $per_page ): array {
		global $wpdb;
		$table  = self::table();
		$where  = $only_failed ? "WHERE status = 'failed'" : '';
		$total  = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$table} {$where}" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Fester Tabellenname, feste Bedingung.
		$failed = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$table} WHERE status = 'failed'" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Fester Tabellenname.
		$rows   = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$table} {$where} ORDER BY id DESC LIMIT %d OFFSET %d", $per_page, max( 0, ( $page - 1 ) * $per_page ) ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Fester Tabellenname, feste Bedingung.
		return array(
			'rows'   => is_array( $rows ) ? $rows : array(),
			'total'  => $total,
			'failed' => $failed,
		);
	}
}
