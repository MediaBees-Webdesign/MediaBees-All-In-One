<?php
/**
 * Ein-Klick-Login aus dem Cockpit.
 *
 * Ablauf: Das Cockpit (selbst mit 2FA) fordert über den Connector (Token im Header) einen
 * Einmal-Link an. Das Plugin erzeugt einen zufälligen Code (60 Sekunden gültig, nur einmal
 * nutzbar, nur für das Agentur-Konto) und gibt die Adresse zurück. Das Cockpit öffnet sie im
 * Browser, das Plugin meldet das Agentur-Konto an und leitet ins Backend weiter.
 *
 * Gespeichert wird nur ein Hash des Codes. Der Code selbst ist 256 Bit zufällig und lässt sich
 * nicht erraten.
 *
 * @package MediaBees\AIO
 */

namespace MediaBees\AIO\Modules\Connector;

use MediaBees\AIO\Agency_Lock;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;
use WP_User;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Ein-Klick-Login.
 */
final class Sso {

	public const ACTION = 'mbaio_sso';

	/**
	 * Gültigkeit eines Links in Sekunden.
	 */
	public const TTL = 60;

	/**
	 * Präfix der Transients (danach der SHA-256 des Codes).
	 */
	private const PREFIX = 'mbaio_sso_';

	/**
	 * Hooks registrieren (Anmeldung über wp-login.php?action=mbaio_sso).
	 */
	public static function register(): void {
		add_action( 'login_form_' . self::ACTION, array( self::class, 'handle_login' ) );
	}

	/**
	 * Erlaubt die Website den Ein-Klick-Login? Liefert den Grund, wenn nicht.
	 *
	 * @return array{available:bool, reason:string, user:string}
	 */
	public static function availability(): array {
		$user = self::agency_user();
		if ( empty( Settings::get( 'sso_enabled', true ) ) ) {
			$reason = 'disabled';
		} elseif ( ! self::https_ok() ) {
			$reason = 'https_required';
		} elseif ( ! $user instanceof WP_User ) {
			$reason = 'no_agency_user';
		} else {
			$reason = '';
		}
		return array(
			'available' => '' === $reason,
			'reason'    => $reason,
			'user'      => $user instanceof WP_User ? (string) $user->user_login : '',
		);
	}

	/**
	 * Läuft die Anmeldeseite über HTTPS? (Filter für Testumgebungen.)
	 */
	private static function https_ok(): bool {
		if ( ! (bool) apply_filters( 'mbaio_sso_require_https', true ) ) {
			return true;
		}
		return 'https' === strtolower( (string) wp_parse_url( site_url( 'wp-login.php', 'login' ), PHP_URL_SCHEME ) );
	}

	/**
	 * Das Agentur-Konto: erster freigeschalteter Benutzername, der als Administrator existiert.
	 */
	public static function agency_user(): ?WP_User {
		foreach ( Agency_Lock::logins() as $login ) {
			$user = get_user_by( 'login', $login );
			if ( $user instanceof WP_User && user_can( $user, 'manage_options' ) ) {
				return $user;
			}
		}
		return null;
	}

	/**
	 * REST: Einmal-Link anfordern (POST /login-link).
	 *
	 * Body (JSON, alles optional): cockpit_user (wer im Cockpit geklickt hat, fürs Protokoll),
	 * redirect (Ziel im Backend, z. B. „plugins.php“ oder „options-general.php?page=mbaio“).
	 *
	 * @param WP_REST_Request $request Anfrage.
	 */
	public static function create_link( WP_REST_Request $request ): WP_REST_Response {
		$state = self::availability();
		if ( ! $state['available'] ) {
			$messages = array(
				'disabled'       => 'Der Ein-Klick-Login ist auf dieser Website ausgeschaltet.',
				'https_required' => 'Der Ein-Klick-Login geht nur, wenn die Website über HTTPS läuft.',
				'no_agency_user' => 'Auf dieser Website gibt es kein Administrator-Konto „mediabees“.',
			);
			return new WP_REST_Response(
				array(
					'success' => false,
					'error'   => $state['reason'],
					'message' => $messages[ $state['reason'] ] ?? '',
				),
				'no_agency_user' === $state['reason'] ? 404 : 403
			);
		}

		$body     = json_decode( (string) $request->get_body(), true );
		$body     = is_array( $body ) ? $body : array();
		$cockpit  = is_scalar( $body['cockpit_user'] ?? null ) ? sanitize_text_field( (string) $body['cockpit_user'] ) : '';
		$cockpit  = function_exists( 'mb_substr' ) ? mb_substr( $cockpit, 0, 100 ) : substr( $cockpit, 0, 100 );
		$redirect = self::sanitize_redirect( $body['redirect'] ?? '' );
		$user     = self::agency_user();

		$code = bin2hex( random_bytes( 32 ) );
		set_transient(
			self::key( $code ),
			array(
				'user_id' => (int) $user->ID,
				'cockpit' => $cockpit,
				'to'      => $redirect,
				'expires' => time() + self::TTL,
			),
			self::TTL
		);

		Logger::log( 'Ein-Klick-Login angefordert' . ( '' !== $cockpit ? ' (' . $cockpit . ')' : '' ) );

		return new WP_REST_Response(
			array(
				'success'    => true,
				'url'        => add_query_arg(
					array(
						'action' => self::ACTION,
						'code'   => $code,
					),
					site_url( 'wp-login.php', 'login' )
				),
				'expires_in' => self::TTL,
				'user'       => (string) $user->user_login,
			),
			200
		);
	}

	/**
	 * Ziel im Backend prüfen: nur relative Admin-Pfade wie „plugins.php“ oder „admin.php?page=x“.
	 *
	 * @param mixed $value Rohwert.
	 */
	public static function sanitize_redirect( $value ): string {
		$value = is_string( $value ) ? trim( $value ) : '';
		if ( '' === $value || 1 !== preg_match( '#^[a-z0-9_-]+\.php(\?[A-Za-z0-9_=&%.+-]*)?$#', $value ) ) {
			return '';
		}
		return $value;
	}

	/**
	 * Transient-Schlüssel zu einem Code.
	 *
	 * @param string $code Code.
	 */
	private static function key( string $code ): string {
		return self::PREFIX . hash( 'sha256', $code );
	}

	/**
	 * Einmal-Link einlösen (wp-login.php?action=mbaio_sso&code=…).
	 */
	public static function handle_login(): void {
		nocache_headers();
		if ( ! headers_sent() ) {
			header( 'Referrer-Policy: no-referrer' );
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Der Einmal-Code ist der Nachweis.
		$code = isset( $_GET['code'] ) ? (string) wp_unslash( $_GET['code'] ) : '';
		$data = null;
		if ( 1 === preg_match( '/^[a-f0-9]{64}$/', $code ) ) {
			$key  = self::key( $code );
			$data = get_transient( $key );
			delete_transient( $key ); // Nur einmal nutzbar – auch bei Fehlern.
		}

		$user = is_array( $data ) ? get_user_by( 'id', (int) ( $data['user_id'] ?? 0 ) ) : false;
		$ok   = is_array( $data )
			&& (int) ( $data['expires'] ?? 0 ) >= time()
			&& self::availability()['available']
			&& $user instanceof WP_User
			&& user_can( $user, 'manage_options' )
			&& in_array( strtolower( $user->user_login ), Agency_Lock::logins(), true );

		if ( ! $ok ) {
			Logger::log( 'Ein-Klick-Login abgelehnt (Link ungültig, abgelaufen oder schon benutzt)', 'warning' );
			wp_die(
				esc_html__( 'Dieser Anmeldelink ist abgelaufen oder wurde schon benutzt. Bitte im Cockpit noch einmal auf „Einloggen“ klicken.', 'mediabees-all-in-one' ),
				esc_html__( 'Anmeldung nicht möglich', 'mediabees-all-in-one' ),
				array(
					'response'  => 403,
					'link_url'  => esc_url( wp_login_url() ),
					'link_text' => esc_html__( 'Zur normalen Anmeldung', 'mediabees-all-in-one' ),
				)
			);
		}

		wp_clear_auth_cookie();
		wp_set_current_user( (int) $user->ID );
		wp_set_auth_cookie( (int) $user->ID, false, is_ssl() );

		// Aktivitätsprotokoll: „Angemeldet über das Cockpit“ statt „Angemeldet“.
		$cockpit = (string) ( $data['cockpit'] ?? '' );
		if ( class_exists( \MediaBees\AIO\Modules\Activity_Log\Logger::class ) ) {
			\MediaBees\AIO\Modules\Activity_Log\Logger::$via_cockpit = $cockpit;
		}
		do_action( 'wp_login', $user->user_login, $user ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WordPress-Hook (letzte Anmeldung, Protokoll).
		if ( class_exists( \MediaBees\AIO\Modules\Activity_Log\Logger::class ) ) {
			\MediaBees\AIO\Modules\Activity_Log\Logger::$via_cockpit = null;
		}
		Logger::log( 'Ein-Klick-Login erfolgreich' . ( '' !== $cockpit ? ' (' . $cockpit . ')' : '' ) );

		wp_safe_redirect( admin_url( (string) ( $data['to'] ?? '' ) ) );
		exit;
	}

	/**
	 * Alle offenen Einmal-Links löschen (z. B. beim Ausschalten).
	 */
	public static function purge(): void {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s", $wpdb->esc_like( '_transient_' . self::PREFIX ) . '%', $wpdb->esc_like( '_transient_timeout_' . self::PREFIX ) . '%' ) );
	}
}
