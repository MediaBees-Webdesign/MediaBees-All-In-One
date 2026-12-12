<?php
/**
 * Aktivitätsprotokoll: Tabelle, Schreiben, Abfragen, Aufräumen.
 *
 * @package MediaBees\AIO
 */

namespace MediaBees\AIO\Modules\Activity_Log;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Datenbank.
 */
final class Db {

	/**
	 * Version der Tabellenstruktur.
	 */
	private const VERSION = '1';

	/**
	 * Option mit der installierten Version.
	 */
	public const VERSION_OPTION = 'mbaio_activity_db';

	/**
	 * Zeitfenster, in dem gleiche Ereignisse zusammengefasst werden (Sekunden).
	 */
	private const COLLAPSE_WINDOW = 600;

	/**
	 * Tabellenname.
	 */
	public static function table(): string {
		global $wpdb;
		return $wpdb->prefix . 'mbaio_activity';
	}

	/**
	 * Tabelle anlegen bzw. aktualisieren.
	 */
	public static function maybe_install(): void {
		if ( self::VERSION === get_option( self::VERSION_OPTION ) ) {
			return;
		}
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		$c = $wpdb->get_charset_collate();
		dbDelta(
			'CREATE TABLE ' . self::table() . " (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  created datetime NOT NULL,
  user_id bigint(20) unsigned NOT NULL DEFAULT 0,
  user_login varchar(60) NOT NULL DEFAULT '',
  user_role varchar(60) NOT NULL DEFAULT '',
  area varchar(20) NOT NULL,
  action varchar(30) NOT NULL,
  object_type varchar(40) NOT NULL DEFAULT '',
  object_id bigint(20) unsigned NOT NULL DEFAULT 0,
  title varchar(200) NOT NULL DEFAULT '',
  details varchar(255) NOT NULL DEFAULT '',
  ip varchar(45) NOT NULL DEFAULT '',
  hits int(10) unsigned NOT NULL DEFAULT 1,
  ckey varchar(120) NOT NULL DEFAULT '',
  PRIMARY KEY  (id),
  KEY created (created),
  KEY user_id (user_id),
  KEY area (area),
  KEY ckey (ckey)
) {$c};"
		);
		update_option( self::VERSION_OPTION, self::VERSION, false );
	}

	/**
	 * Bereinigt ältere Einträge „Anmeldung fehlgeschlagen“ (vor 1.40.1): Unbekannte Eingaben
	 * im Benutzerfeld werden entfernt, E-Mail-Adressen bestehender Konten durch den Benutzernamen ersetzt.
	 *
	 * @return int Anzahl geänderter Einträge.
	 */
	public static function scrub_failed_logins(): int {
		if ( ! get_option( self::VERSION_OPTION ) ) {
			return 0; // Tabelle wurde nie angelegt.
		}
		global $wpdb;
		$table  = self::table();
		$titles = $wpdb->get_col( $wpdb->prepare( 'SELECT DISTINCT title FROM ' . $table . " WHERE action = %s AND title <> ''", 'login_failed' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared -- Fester Tabellenname.
		$count  = 0;
		foreach ( (array) $titles as $title ) {
			$title = (string) $title;
			$known = Logger::known_login( $title );
			if ( $known === $title ) {
				continue;
			}
			$count += (int) $wpdb->update( $table, array( 'title' => $known ), array( 'action' => 'login_failed', 'title' => $title ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		}
		return $count;
	}

	/**
	 * Tabelle und Version entfernen.
	 */
	public static function drop(): void {
		global $wpdb;
		$wpdb->query( 'DROP TABLE IF EXISTS ' . self::table() ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared -- Fester Tabellenname.
		delete_option( self::VERSION_OPTION );
	}

	/**
	 * Beim Löschen einer Website im Netzwerk die Tabelle mit entfernen.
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
	 * Eintrag schreiben. Mit $ckey werden gleiche Ereignisse innerhalb von zehn Minuten
	 * zusammengefasst (z. B. mehrfaches Speichern derselben Seite).
	 *
	 * @param array<string, mixed> $row Werte.
	 */
	public static function insert( array $row ): void {
		global $wpdb;
		if ( self::VERSION !== get_option( self::VERSION_OPTION ) ) {
			self::maybe_install();
		}
		$now  = gmdate( 'Y-m-d H:i:s' );
		$ckey = substr( (string) ( $row['ckey'] ?? '' ), 0, 120 );
		if ( '' !== $ckey ) {
			$since = gmdate( 'Y-m-d H:i:s', time() - self::COLLAPSE_WINDOW );
			$last  = $wpdb->get_row( $wpdb->prepare( 'SELECT id, details FROM ' . self::table() . ' WHERE ckey = %s AND created >= %s ORDER BY id DESC LIMIT 1', $ckey, $since ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared -- Fester Tabellenname.
			if ( is_array( $last ) && (int) $last['id'] > 0 ) {
				// Bei „alt → neu“ den ersten alten und den letzten neuen Wert zeigen.
				$details = (string) ( $row['details'] ?? '' );
				$sep     = ' → ';
				if ( false !== strpos( (string) $last['details'], $sep ) && false !== strpos( $details, $sep ) ) {
					$details = explode( $sep, (string) $last['details'], 2 )[0] . $sep . explode( $sep, $details, 2 )[1];
				}
				$wpdb->query( $wpdb->prepare( 'UPDATE ' . self::table() . ' SET created = %s, hits = hits + 1, title = %s, details = %s, ip = %s WHERE id = %d', $now, self::cut( (string) ( $row['title'] ?? '' ), 200 ), self::cut( $details, 255 ), self::cut( (string) ( $row['ip'] ?? '' ), 45 ), (int) $last['id'] ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared -- Fester Tabellenname.
				return;
			}
		}
		$wpdb->insert( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			self::table(),
			array(
				'created'     => $now,
				'user_id'     => (int) ( $row['user_id'] ?? 0 ),
				'user_login'  => self::cut( (string) ( $row['user_login'] ?? '' ), 60 ),
				'user_role'   => self::cut( (string) ( $row['user_role'] ?? '' ), 60 ),
				'area'        => self::cut( (string) $row['area'], 20 ),
				'action'      => self::cut( (string) $row['action'], 30 ),
				'object_type' => self::cut( (string) ( $row['object_type'] ?? '' ), 40 ),
				'object_id'   => (int) ( $row['object_id'] ?? 0 ),
				'title'       => self::cut( (string) ( $row['title'] ?? '' ), 200 ),
				'details'     => self::cut( (string) ( $row['details'] ?? '' ), 255 ),
				'ip'          => self::cut( (string) ( $row['ip'] ?? '' ), 45 ),
				'hits'        => 1,
				'ckey'        => $ckey,
			),
			array( '%s', '%d', '%s', '%s', '%s', '%s', '%s', '%d', '%s', '%s', '%s', '%d', '%s' )
		);
	}

	/**
	 * Text kürzen (Zeichen, nicht Bytes).
	 *
	 * @param string $text Text.
	 * @param int    $max  Höchstlänge.
	 */
	private static function cut( string $text, int $max ): string {
		$text = trim( wp_strip_all_tags( $text ) );
		return mb_strlen( $text, 'UTF-8' ) > $max ? mb_substr( $text, 0, $max - 1, 'UTF-8' ) . '…' : $text;
	}

	/**
	 * WHERE-Teil für die Filter.
	 *
	 * @param array<string, mixed> $filter user, area, since (Unix-Zeit), q.
	 * @return array{0:string, 1:array<int, mixed>}
	 */
	private static function where( array $filter ): array {
		global $wpdb;
		$sql  = array( '1=1' );
		$args = array();
		if ( ! empty( $filter['user'] ) ) {
			$sql[]  = 'user_login = %s';
			$args[] = (string) $filter['user'];
		}
		if ( ! empty( $filter['area'] ) ) {
			$sql[]  = 'area = %s';
			$args[] = (string) $filter['area'];
		}
		if ( ! empty( $filter['since'] ) ) {
			$sql[]  = 'created >= %s';
			$args[] = gmdate( 'Y-m-d H:i:s', (int) $filter['since'] );
		}
		if ( isset( $filter['q'] ) && '' !== $filter['q'] ) {
			$like   = '%' . $wpdb->esc_like( (string) $filter['q'] ) . '%';
			$sql[]  = '(title LIKE %s OR details LIKE %s OR user_login LIKE %s)';
			$args[] = $like;
			$args[] = $like;
			$args[] = $like;
		}
		return array( implode( ' AND ', $sql ), $args );
	}

	/**
	 * Einträge (neueste zuerst).
	 *
	 * @param array<string, mixed> $filter Filter.
	 * @param int                  $limit  Anzahl.
	 * @param int                  $offset Versatz.
	 * @return array<int, array<string, mixed>>
	 */
	public static function rows( array $filter, int $limit, int $offset = 0 ): array {
		global $wpdb;
		list( $where, $args ) = self::where( $filter );
		$args[]               = $limit;
		$args[]               = $offset;
		$rows                 = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM ' . self::table() . " WHERE {$where} ORDER BY created DESC, id DESC LIMIT %d OFFSET %d", $args ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Fester Tabellenname, Bedingungen mit Platzhaltern.
		return is_array( $rows ) ? $rows : array();
	}

	/**
	 * Anzahl der Einträge.
	 *
	 * @param array<string, mixed> $filter Filter.
	 */
	public static function count( array $filter ): int {
		global $wpdb;
		list( $where, $args ) = self::where( $filter );
		$sql                  = 'SELECT COUNT(*) FROM ' . self::table() . " WHERE {$where}";
		return (int) ( $args ? $wpdb->get_var( $wpdb->prepare( $sql, $args ) ) : $wpdb->get_var( $sql ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared -- Fester Tabellenname, Bedingungen mit Platzhaltern.
	}

	/**
	 * Benutzernamen, die im Protokoll vorkommen.
	 *
	 * @return string[]
	 */
	public static function users(): array {
		global $wpdb;
		$list = $wpdb->get_col( 'SELECT DISTINCT user_login FROM ' . self::table() . " WHERE user_login <> '' ORDER BY user_login ASC LIMIT 200" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared -- Fester Tabellenname.
		return array_map( 'strval', (array) $list );
	}

	/**
	 * Einträge älter als $days Tage löschen.
	 *
	 * @param int $days Tage.
	 */
	public static function purge( int $days ): void {
		global $wpdb;
		$wpdb->query( $wpdb->prepare( 'DELETE FROM ' . self::table() . ' WHERE created < %s', gmdate( 'Y-m-d H:i:s', time() - $days * DAY_IN_SECONDS ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared -- Fester Tabellenname.
	}

	/**
	 * Alle Einträge löschen.
	 */
	public static function truncate(): void {
		global $wpdb;
		$wpdb->query( 'DELETE FROM ' . self::table() ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared -- Fester Tabellenname.
	}
}
