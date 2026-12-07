<?php
/**
 * Login-Schutz: sperrt eine IP-Adresse nach zu vielen falschen Anmeldeversuchen.
 *
 * - Zählt Fehlversuche je IP (IPv6: je /64-Netz) in einem Zeitfenster.
 * - Sperrt für eine einstellbare Zeit, nach mehreren Sperren innerhalb von 24 Stunden länger.
 * - Gilt für wp-login.php (auch unter eigener Login-Adresse), Anmelde-Formulare von
 *   Plugins (wp_signon), XML-RPC und App-Passwörter (REST-API).
 * - Neutrale Fehlermeldung: verrät nicht, ob ein Benutzername existiert.
 * - Freigabeliste für eigene IP-Adressen; Notbremse per wp-config.php.
 *
 * Gespeichert werden IP-Adresse, Zeitpunkt und eingegebener Benutzername fehlgeschlagener
 * Anmeldungen – das Protokoll höchstens 30 Tage.
 *
 * @package MediaBees\AIO
 */

namespace MediaBees\AIO\Modules\Security;

use MediaBees\AIO\Client_Ip;
use WP_Error;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Login-Schutz.
 */
final class Login_Guard {

	/**
	 * Datenbank-Version der Tabellen.
	 */
	public const DB_VERSION = '1';

	/**
	 * Option mit der Datenbank-Version.
	 */
	public const DB_OPTION = 'mbaio_login_guard_db';

	/**
	 * Tage, die das Protokoll aufbewahrt wird.
	 */
	public const LOG_DAYS = 30;

	/**
	 * Fehlercodes, die als falsche Anmeldung zählen.
	 */
	private const FAIL_CODES = array( 'invalid_username', 'invalid_email', 'incorrect_password', 'mbaio_invalid' );

	/**
	 * Einstellungen.
	 *
	 * @var array<string, mixed>
	 */
	private array $settings;

	/**
	 * Konstruktor.
	 *
	 * @param array<string, mixed> $settings Einstellungen des Moduls.
	 */
	public function __construct( array $settings ) {
		$this->settings = $settings;
	}

	/**
	 * Per wp-config.php abgeschaltet (Notbremse)?
	 */
	public static function disabled_by_constant(): bool {
		return defined( 'MBAIO_DISABLE_LOGIN_GUARD' ) && MBAIO_DISABLE_LOGIN_GUARD;
	}

	/**
	 * Hooks registrieren.
	 */
	public function register(): void {
		if ( self::disabled_by_constant() ) {
			return;
		}
		add_filter( 'authenticate', array( $this, 'early' ), 1, 3 );
		add_filter( 'authenticate', array( $this, 'authenticate' ), 99, 3 );
		add_filter( 'login_message', array( $this, 'login_message' ) );
		add_action( 'wp_authenticate_application_password_errors', array( $this, 'app_password_check' ), 10, 1 );
		add_action( 'application_password_failed_authentication', array( $this, 'app_password_failed' ), 10, 1 );
	}

	/* ---------------------------------------------------------------------
	 * Tabellen
	 * ------------------------------------------------------------------- */

	/**
	 * Tabellenname.
	 *
	 * @param string $name ips|log.
	 */
	public static function table( string $name ): string {
		global $wpdb;
		return $wpdb->prefix . 'mbaio_login_' . ( 'log' === $name ? 'log' : 'ips' );
	}

	/**
	 * Tabellen anlegen bzw. aktualisieren.
	 */
	public static function maybe_install(): void {
		if ( self::DB_VERSION === get_option( self::DB_OPTION ) ) {
			return;
		}
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		$charset = $wpdb->get_charset_collate();
		$ips     = self::table( 'ips' );
		$log     = self::table( 'log' );
		dbDelta(
			"CREATE TABLE {$ips} (
  ip varchar(45) NOT NULL,
  fails smallint unsigned NOT NULL DEFAULT 0,
  window_start int unsigned NOT NULL DEFAULT 0,
  lockouts smallint unsigned NOT NULL DEFAULT 0,
  lockouts_start int unsigned NOT NULL DEFAULT 0,
  locked_until int unsigned NOT NULL DEFAULT 0,
  last_user varchar(60) NOT NULL DEFAULT '',
  PRIMARY KEY  (ip),
  KEY locked_until (locked_until)
) {$charset};"
		);
		dbDelta(
			"CREATE TABLE {$log} (
  id bigint unsigned NOT NULL AUTO_INCREMENT,
  time int unsigned NOT NULL DEFAULT 0,
  ip varchar(45) NOT NULL DEFAULT '',
  username varchar(60) NOT NULL DEFAULT '',
  event varchar(12) NOT NULL DEFAULT '',
  PRIMARY KEY  (id),
  KEY time (time)
) {$charset};"
		);
		update_option( self::DB_OPTION, self::DB_VERSION, true );
	}

	/**
	 * Tabellen löschen (Deinstallation).
	 */
	public static function drop(): void {
		global $wpdb;
		$wpdb->query( 'DROP TABLE IF EXISTS ' . self::table( 'ips' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared -- Fester Tabellenname.
		$wpdb->query( 'DROP TABLE IF EXISTS ' . self::table( 'log' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared -- Fester Tabellenname.
		delete_option( self::DB_OPTION );
	}

	/**
	 * Tabellen beim Löschen einer Multisite-Website mitlöschen.
	 *
	 * @param mixed $tables Tabellen.
	 * @return array<int, string>
	 */
	public static function drop_tables_on_site_delete( $tables ): array {
		$tables   = is_array( $tables ) ? $tables : array();
		$tables[] = self::table( 'ips' );
		$tables[] = self::table( 'log' );
		return $tables;
	}

	/* ---------------------------------------------------------------------
	 * Zustand je IP
	 * ------------------------------------------------------------------- */

	/**
	 * Schlüssel der aktuellen Anfrage (IPv6: /64-Netz) oder ''.
	 */
	public static function current_key(): string {
		return Client_Ip::network( Client_Ip::get() );
	}

	/**
	 * Steht die IP auf der Freigabeliste?
	 *
	 * @param string $ip IP-Adresse.
	 */
	private function allowed( string $ip ): bool {
		$raw = Client_Ip::get();
		$ips = array_filter( array( $raw, $ip ) );
		foreach ( $ips as $candidate ) {
			if ( Client_Ip::in_ranges( $candidate, (array) $this->settings['login_allowlist'] ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Datensatz einer IP.
	 *
	 * @param string $ip IP-Schlüssel.
	 * @return array<string, mixed>|null
	 */
	private static function row( string $ip ): ?array {
		global $wpdb;
		$row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . self::table( 'ips' ) . ' WHERE ip = %s', $ip ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared -- Fester Tabellenname.
		return is_array( $row ) ? $row : null;
	}

	/**
	 * Bis wann ist die IP gesperrt (Unix-Zeit, 0 = nicht gesperrt)?
	 *
	 * @param string $ip IP-Schlüssel.
	 */
	public static function locked_until( string $ip ): int {
		if ( '' === $ip || self::DB_VERSION !== get_option( self::DB_OPTION ) ) {
			return 0;
		}
		$row   = self::row( $ip );
		$until = $row ? (int) $row['locked_until'] : 0;
		return $until > time() ? $until : 0;
	}

	/**
	 * Fehlversuch zählen. Gibt den neuen Zustand zurück.
	 *
	 * @param string $ip       IP-Schlüssel.
	 * @param string $username Eingegebener Benutzername.
	 * @return array{locked_until:int, remaining:int}
	 */
	private function record_failure( string $ip, string $username ): array {
		global $wpdb;
		self::maybe_install();
		$now      = time();
		$s        = $this->settings;
		$table    = self::table( 'ips' );
		$username = mb_substr( sanitize_user( $username, false ), 0, 60 );
		$expired  = $now - (int) $s['login_window'] * MINUTE_IN_SECONDS;

		// Pro Anfrage nur einmal zählen (z. B. XML-RPC prüft App-Passwort und Passwort).
		static $counted = array();
		if ( isset( $counted[ $ip ] ) ) {
			return $counted[ $ip ];
		}

		// Atomar hochzählen – auch bei vielen gleichzeitigen Anfragen geht nichts verloren.
		$wpdb->query( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$wpdb->prepare(
				"INSERT INTO {$table} (ip, fails, window_start, lockouts, lockouts_start, locked_until, last_user) VALUES (%s, 1, %d, 0, 0, 0, %s) ON DUPLICATE KEY UPDATE fails = CASE WHEN window_start < %d THEN 1 ELSE fails + 1 END, window_start = CASE WHEN window_start < %d THEN %d ELSE window_start END, last_user = %s", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Fester Tabellenname.
				$ip,
				$now,
				$username,
				$expired,
				$expired,
				$now,
				$username
			)
		);
		self::log( $ip, $username, 'failed' );

		$row          = self::row( $ip );
		$fails        = $row ? (int) $row['fails'] : 1;
		$locked_until = $row ? (int) $row['locked_until'] : 0;

		if ( $locked_until > $now ) {
			// Bereits gesperrt: Sperre bleibt unverändert.
			$counted[ $ip ] = array(
				'locked_until' => $locked_until,
				'remaining'    => 0,
			);
			return $counted[ $ip ];
		}

		if ( $fails >= (int) $s['login_attempts'] ) {
			$lockouts       = $row ? (int) $row['lockouts'] : 0;
			$lockouts_start = $row ? (int) $row['lockouts_start'] : 0;
			if ( $now - $lockouts_start > DAY_IN_SECONDS ) {
				$lockouts       = 0;
				$lockouts_start = $now;
			}
			++$lockouts;
			$long  = $lockouts >= (int) $s['login_long_after'];
			$until = $now + ( $long ? (int) $s['login_long_hours'] * HOUR_IN_SECONDS : (int) $s['login_lockout'] * MINUTE_IN_SECONDS );
			// Nur eine gleichzeitige Anfrage setzt die Sperre.
			$won = $wpdb->query( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
				$wpdb->prepare(
					"UPDATE {$table} SET fails = 0, window_start = %d, lockouts = %d, lockouts_start = %d, locked_until = %d WHERE ip = %s AND locked_until <= %d", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Fester Tabellenname.
					$now,
					$lockouts,
					$lockouts_start,
					$until,
					$ip,
					$now
				)
			);
			if ( $won ) {
				self::log( $ip, $username, $long ? 'lockout_long' : 'lockout' );
			} else {
				$until = self::locked_until( $ip );
			}
			$counted[ $ip ] = array(
				'locked_until' => $until,
				'remaining'    => 0,
			);
			return $counted[ $ip ];
		}

		$counted[ $ip ] = array(
			'locked_until' => 0,
			'remaining'    => max( 0, (int) $s['login_attempts'] - $fails ),
		);
		return $counted[ $ip ];
	}

	/**
	 * Eintrag ins Protokoll (mit gelegentlichem Aufräumen).
	 *
	 * @param string $ip       IP.
	 * @param string $username Benutzername.
	 * @param string $event    failed|lockout|lockout_long|blocked|unlocked.
	 */
	public static function log( string $ip, string $username, string $event ): void {
		global $wpdb;
		$wpdb->insert( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			self::table( 'log' ),
			array(
				'time'     => time(),
				'ip'       => mb_substr( $ip, 0, 45 ),
				'username' => mb_substr( $username, 0, 60 ),
				'event'    => mb_substr( $event, 0, 12 ),
			),
			array( '%d', '%s', '%s', '%s' )
		);
		if ( 1 === wp_rand( 1, 50 ) ) {
			self::cleanup();
		}
	}

	/**
	 * Abgewehrte Anmeldeversuche (falsches Passwort, unbekannter Benutzer oder während einer
	 * Sperre) der letzten Tage.
	 *
	 * @param int $days Anzahl Tage.
	 */
	public static function recent_attempts( int $days = 7 ): int {
		global $wpdb;
		if ( self::DB_VERSION !== get_option( self::DB_OPTION ) ) {
			return 0;
		}
		$log      = self::table( 'log' );
		$suppress = $wpdb->suppress_errors( true );
		$count    = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$log} WHERE time >= %d AND event IN ('failed','blocked')", time() - $days * DAY_IN_SECONDS ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Fester Tabellenname.
		$wpdb->suppress_errors( $suppress );
		return $count;
	}

	/**
	 * Alte Einträge löschen: Protokoll nach 30 Tagen (höchstens 5000 Zeilen), abgelaufene
	 * IP-Datensätze nach 24 Stunden.
	 */
	public static function cleanup(): void {
		global $wpdb;
		$log = self::table( 'log' );
		$ips = self::table( 'ips' );
		$wpdb->query( $wpdb->prepare( "DELETE FROM {$log} WHERE time < %d", time() - self::LOG_DAYS * DAY_IN_SECONDS ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Fester Tabellenname.
		$keep = (int) $wpdb->get_var( "SELECT id FROM {$log} ORDER BY id DESC LIMIT 1 OFFSET 5000" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Fester Tabellenname.
		if ( $keep > 0 ) {
			$wpdb->query( $wpdb->prepare( "DELETE FROM {$log} WHERE id <= %d", $keep ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Fester Tabellenname.
		}
		$old = time() - DAY_IN_SECONDS;
		$wpdb->query( $wpdb->prepare( "DELETE FROM {$ips} WHERE locked_until < %d AND window_start < %d AND lockouts_start < %d", time(), $old, $old ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Fester Tabellenname.
	}

	/* ---------------------------------------------------------------------
	 * Anmeldung
	 * ------------------------------------------------------------------- */

	/**
	 * Meldung „gesperrt“ mit verbleibender Zeit.
	 *
	 * @param int $until Unix-Zeit.
	 */
	public static function locked_message( int $until ): string {
		$minutes = max( 1, (int) ceil( ( $until - time() ) / MINUTE_IN_SECONDS ) );
		if ( $minutes >= 120 ) {
			/* translators: %d: Stunden */
			$wait = sprintf( _n( '%d Stunde', '%d Stunden', (int) ceil( $minutes / 60 ), 'mediabees-all-in-one' ), (int) ceil( $minutes / 60 ) );
		} else {
			/* translators: %d: Minuten */
			$wait = sprintf( _n( '%d Minute', '%d Minuten', $minutes, 'mediabees-all-in-one' ), $minutes );
		}
		/* translators: %s: Wartezeit, z. B. „30 Minuten“ */
		return sprintf( __( 'Zu viele fehlgeschlagene Anmeldeversuche. Bitte versuche es in %s erneut.', 'mediabees-all-in-one' ), $wait );
	}

	/**
	 * Anmeldung prüfen: gesperrte IPs abweisen, Fehlversuche zählen, neutrale Meldung.
	 *
	 * @param mixed  $user     Ergebnis der bisherigen Prüfung.
	 * @param string $username Benutzername.
	 * @param string $password Passwort.
	 * @return mixed
	 */
	public function authenticate( $user, $username = '', $password = '' ) {
		$ip = self::current_key();
		if ( '' === $ip || $this->allowed( $ip ) ) {
			return $user;
		}

		$until = self::locked_until( $ip );
		if ( $until ) {
			// Auch mit richtigem Passwort keine Anmeldung, solange die Sperre läuft.
			if ( '' === (string) $username && '' === (string) $password && ! $user instanceof \WP_User ) {
				return $user;
			}
			self::log( $ip, mb_substr( sanitize_user( (string) $username, false ), 0, 60 ), 'blocked' );
			return new WP_Error( 'mbaio_locked', '<strong>' . esc_html__( 'Fehler:', 'mediabees-all-in-one' ) . '</strong> ' . esc_html( self::locked_message( $until ) ) );
		}

		if ( ! is_wp_error( $user ) || ! array_intersect( $user->get_error_codes(), self::FAIL_CODES ) ) {
			return $user;
		}

		$state = $this->record_failure( $ip, (string) $username );
		if ( $state['locked_until'] ) {
			return new WP_Error( 'mbaio_locked', '<strong>' . esc_html__( 'Fehler:', 'mediabees-all-in-one' ) . '</strong> ' . esc_html( self::locked_message( $state['locked_until'] ) ) );
		}

		// Neutral: verrät nicht, ob der Benutzername existiert.
		$message = '<strong>' . esc_html__( 'Fehler:', 'mediabees-all-in-one' ) . '</strong> '
			. esc_html__( 'Benutzername oder Passwort ist falsch.', 'mediabees-all-in-one' )
			. ' <a href="' . esc_url( wp_lostpassword_url() ) . '">' . esc_html__( 'Passwort vergessen?', 'mediabees-all-in-one' ) . '</a>';
		if ( $state['remaining'] <= 2 ) {
			/* translators: %d: verbleibende Versuche */
			$message .= '<br />' . esc_html( sprintf( _n( 'Noch %d Versuch bis zur vorübergehenden Sperre.', 'Noch %d Versuche bis zur vorübergehenden Sperre.', $state['remaining'], 'mediabees-all-in-one' ), $state['remaining'] ) );
		}
		return new WP_Error( 'mbaio_invalid', $message );
	}

	/**
	 * Gesperrte IP: Passwort gar nicht erst prüfen (spart Rechenzeit unter Angriff).
	 * Die Meldung kommt dann aus authenticate() (Priorität 99).
	 *
	 * @param mixed  $user     Bisheriges Ergebnis.
	 * @param string $username Benutzername.
	 * @param string $password Passwort.
	 * @return mixed
	 */
	public function early( $user, $username = '', $password = '' ) {
		$ip = self::current_key();
		// Nur bei echten Anmeldeversuchen (WordPress ruft die Prüfung auch beim Laden der Seite auf).
		if ( '' === (string) $username || '' === (string) $password ) {
			return $user;
		}
		if ( '' !== $ip && ! $this->allowed( $ip ) && self::locked_until( $ip ) ) {
			remove_filter( 'authenticate', 'wp_authenticate_username_password', 20 );
			remove_filter( 'authenticate', 'wp_authenticate_email_password', 20 );
			remove_filter( 'authenticate', 'wp_authenticate_application_password', 20 );
		}
		return $user;
	}

	/**
	 * Hinweis auf der Anmeldeseite, solange die IP gesperrt ist.
	 *
	 * @param string $message Bisherige Meldung.
	 */
	public function login_message( $message ) {
		// Nach einem Anmeldeversuch zeigt WordPress den Fehler schon selbst an.
		if ( 'POST' === ( $_SERVER['REQUEST_METHOD'] ?? '' ) ) { // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- Nur Vergleich.
			return $message;
		}
		$ip = self::current_key();
		if ( '' === $ip || $this->allowed( $ip ) ) {
			return $message;
		}
		$until = self::locked_until( $ip );
		if ( ! $until ) {
			return $message;
		}
		return (string) $message . '<div id="mbaio-login-locked" class="notice notice-error" role="alert"><p>' . esc_html( self::locked_message( $until ) ) . '</p></div>';
	}

	/**
	 * App-Passwörter (REST-API): gesperrte IPs abweisen.
	 *
	 * @param WP_Error $error Fehlerobjekt (wird ergänzt).
	 */
	public function app_password_check( $error ): void {
		$ip = self::current_key();
		if ( ! $error instanceof WP_Error || '' === $ip || $this->allowed( $ip ) ) {
			return;
		}
		$until = self::locked_until( $ip );
		if ( $until ) {
			$error->add( 'mbaio_locked', self::locked_message( $until ) );
		}
	}

	/**
	 * App-Passwörter: Fehlversuch zählen.
	 *
	 * @param WP_Error $error Fehler.
	 */
	public function app_password_failed( $error ): void {
		$ip = self::current_key();
		if ( '' === $ip || $this->allowed( $ip ) ) {
			return;
		}
		if ( $error instanceof WP_Error && in_array( 'mbaio_locked', $error->get_error_codes(), true ) ) {
			return;
		}
		if ( self::locked_until( $ip ) ) {
			return;
		}
		$user = isset( $_SERVER['PHP_AUTH_USER'] ) && is_string( $_SERVER['PHP_AUTH_USER'] ) ? sanitize_user( wp_unslash( $_SERVER['PHP_AUTH_USER'] ), false ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- sanitize_user().
		$this->record_failure( $ip, $user );
	}

	/* ---------------------------------------------------------------------
	 * Verwaltung
	 * ------------------------------------------------------------------- */

	/**
	 * Aktuell gesperrte IPs.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	public static function locked(): array {
		if ( self::DB_VERSION !== get_option( self::DB_OPTION ) ) {
			return array();
		}
		global $wpdb;
		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM ' . self::table( 'ips' ) . ' WHERE locked_until > %d ORDER BY locked_until DESC LIMIT 200', time() ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared -- Fester Tabellenname.
		return is_array( $rows ) ? $rows : array();
	}

	/**
	 * Letzte Protokolleinträge.
	 *
	 * @param int $limit Anzahl.
	 * @return array<int, array<string, mixed>>
	 */
	public static function recent( int $limit = 50 ): array {
		if ( self::DB_VERSION !== get_option( self::DB_OPTION ) ) {
			return array();
		}
		global $wpdb;
		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM ' . self::table( 'log' ) . ' ORDER BY id DESC LIMIT %d', max( 1, min( 500, $limit ) ) ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared -- Fester Tabellenname.
		return is_array( $rows ) ? $rows : array();
	}

	/**
	 * Fehlversuche der letzten 24 Stunden.
	 */
	public static function failures_24h(): int {
		if ( self::DB_VERSION !== get_option( self::DB_OPTION ) ) {
			return 0;
		}
		global $wpdb;
		return (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM ' . self::table( 'log' ) . " WHERE event = 'failed' AND time >= %d", time() - DAY_IN_SECONDS ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared -- Fester Tabellenname.
	}

	/**
	 * Sperre einer IP aufheben (Zähler und Sperr-Historie zurücksetzen).
	 *
	 * @param string $ip IP-Schlüssel.
	 */
	public static function unlock( string $ip ): void {
		global $wpdb;
		$wpdb->delete( self::table( 'ips' ), array( 'ip' => $ip ), array( '%s' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		self::log( $ip, '', 'unlocked' );
	}

	/**
	 * Protokoll leeren.
	 */
	public static function clear_log(): void {
		global $wpdb;
		$wpdb->query( 'DELETE FROM ' . self::table( 'log' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared -- Fester Tabellenname.
	}
}
