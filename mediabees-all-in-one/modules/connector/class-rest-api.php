<?php
/**
 * REST-Endpunkte, über die das Cockpit Daten live abruft und SEO-Angaben bearbeitet.
 *
 * Namespace, Routen, Authentifizierung (Header X-MBC-Token) und Antworten entsprechen dem
 * Einzel-Plugin „MediaBees Connector“, damit das Cockpit unverändert weiterarbeitet.
 *
 * @package MediaBees\AIO
 */

namespace MediaBees\AIO\Modules\Connector;

use MediaBees\AIO\Modules\Smtp\Smtp_Module;
use MediaBees\AIO\Plugin;
use WP_Post;
use WP_Query;
use WP_REST_Request;
use WP_REST_Response;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * REST-API.
 */
final class Rest_Api {

	/**
	 * Namespace (unverändert).
	 */
	public const NAMESPACE = 'mediabees-connector/v1';

	/**
	 * Hooks registrieren.
	 */
	public function register(): void {
		add_action( 'rest_api_init', array( $this, 'register_routes' ) );
		// Startet ein vorbereitetes WPvivid-Backup im Hintergrund (siehe start_backup()).
		add_action( self::CRON_RUN_BACKUP, array( self::class, 'cron_run_backup' ), 10, 2 );
		// Viele Websites sperren die REST-API für nicht angemeldete Besucher. Für den eigenen
		// Namespace wird die Sperre aufgehoben – aber nur mit gültigem Token.
		add_filter( 'rest_authentication_errors', array( self::class, 'allow_own_namespace' ), PHP_INT_MAX );
	}

	/**
	 * Hebt eine REST-Sperre für den eigenen Namespace auf, wenn ein gültiger X-MBC-Token anliegt.
	 *
	 * @param mixed $result Bisheriges Ergebnis.
	 * @return mixed
	 */
	public static function allow_own_namespace( $result ) {
		if ( ! is_wp_error( $result ) && false !== $result ) {
			return $result;
		}
		if ( ! self::is_own_route( self::current_route() ) ) {
			return $result;
		}
		$token = isset( $_SERVER['HTTP_X_MBC_TOKEN'] ) ? trim( (string) wp_unslash( $_SERVER['HTTP_X_MBC_TOKEN'] ) ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Nur Vergleich per hash_equals.
		return self::token_valid( $token ) ? true : $result;
	}

	/**
	 * Route der aktuellen REST-Anfrage (z. B. „/mediabees-connector/v1/status“).
	 */
	private static function current_route(): string {
		if ( isset( $GLOBALS['wp'] ) && is_object( $GLOBALS['wp'] ) && ! empty( $GLOBALS['wp']->query_vars['rest_route'] ) ) {
			return '/' . ltrim( (string) $GLOBALS['wp']->query_vars['rest_route'], '/' );
		}
		if ( isset( $_GET['rest_route'] ) && is_string( $_GET['rest_route'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Nur Vergleich.
			return '/' . ltrim( sanitize_text_field( wp_unslash( $_GET['rest_route'] ) ), '/' ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Nur Vergleich.
		}
		$path   = isset( $_SERVER['REQUEST_URI'] ) ? (string) wp_parse_url( (string) wp_unslash( $_SERVER['REQUEST_URI'] ), PHP_URL_PATH ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Nur Vergleich.
		$prefix = '/' . trim( rest_get_url_prefix(), '/' ) . '/';
		$pos    = strpos( $path, $prefix );
		return false !== $pos ? '/' . substr( $path, $pos + strlen( $prefix ) ) : '';
	}

	/**
	 * Gehört die Route zum eigenen Namespace (nicht nur „enthält den Text“)?
	 *
	 * @param string $route Route.
	 */
	private static function is_own_route( string $route ): bool {
		return 1 === preg_match( '#^/' . preg_quote( self::NAMESPACE, '#' ) . '(/|$)#', $route );
	}

	/**
	 * Token prüfen (zeitkonstanter Vergleich).
	 *
	 * @param string $token Übermittelter Token.
	 */
	private static function token_valid( string $token ): bool {
		$stored = (string) Settings::get( 'api_token', '' );
		return '' !== $token && '' !== $stored && hash_equals( $stored, $token );
	}

	/**
	 * Berechtigung: nur über den Header X-MBC-Token. Seit 1.62.1 nicht mehr über den
	 * Parameter „token“ in der Adresse – dort landete der Schlüssel ggf. in Server-Logs.
	 * Das Cockpit schickt ihn ohnehin nur im Header.
	 *
	 * @param WP_REST_Request $request Anfrage.
	 */
	public static function authenticate( WP_REST_Request $request ) {
		$blocked = self::throttled();
		if ( $blocked ) {
			return new \WP_Error( 'mbaio_rate_limited', 'Zu viele fehlgeschlagene Anfragen. Bitte später erneut versuchen.', array( 'status' => 429 ) );
		}
		$token = $request->get_header( 'x-mbc-token' );
		$valid = self::token_valid( trim( (string) $token ) );
		if ( ! $valid ) {
			self::count_failure();
		}
		return $valid;
	}

	/**
	 * Bremse: nach so vielen falschen Tokens …
	 */
	public const FAIL_LIMIT = 20;

	/**
	 * … in diesem Zeitraum (Sekunden) wird die IP für diesen Zeitraum gesperrt.
	 */
	public const FAIL_WINDOW = 15 * MINUTE_IN_SECONDS;

	/**
	 * Transient-Schlüssel der Fehlversuche einer IP.
	 */
	private static function fail_key(): string {
		return 'mbaio_con_fail_' . md5( \MediaBees\AIO\Client_Ip::get() );
	}

	/**
	 * Ist die anfragende IP gerade gesperrt?
	 */
	private static function throttled(): bool {
		$fails = get_transient( self::fail_key() );
		return is_array( $fails ) && (int) ( $fails['count'] ?? 0 ) >= self::FAIL_LIMIT;
	}

	/**
	 * Falschen Token zählen (Zeitraum läuft ab dem ersten Fehlversuch).
	 */
	private static function count_failure(): void {
		$key   = self::fail_key();
		$fails = get_transient( $key );
		$fails = is_array( $fails ) ? $fails : array(
			'count' => 0,
			'since' => time(),
		);
		++$fails['count'];
		$left = max( 60, self::FAIL_WINDOW - ( time() - (int) $fails['since'] ) );
		if ( (int) $fails['count'] >= self::FAIL_LIMIT ) {
			$left = self::FAIL_WINDOW; // Sperre gilt ab jetzt für den ganzen Zeitraum.
			if ( (int) $fails['count'] === self::FAIL_LIMIT ) {
				Logger::log( 'Connector: zu viele falsche Tokens von ' . \MediaBees\AIO\Client_Ip::get() . ' – für 15 Minuten gesperrt', 'warning' );
			}
		}
		set_transient( $key, $fails, $left );
	}

	/**
	 * Routen registrieren.
	 */
	public function register_routes(): void {
		$auth = array( self::class, 'authenticate' );
		$ns   = self::NAMESPACE;

		register_rest_route(
			$ns,
			'/status',
			array(
				'methods'             => 'GET',
				'callback'            => array( self::class, 'get_status' ),
				'permission_callback' => $auth,
			)
		);
		register_rest_route(
			$ns,
			'/ping',
			array(
				'methods'             => 'GET',
				'callback'            => array( self::class, 'ping' ),
				'permission_callback' => '__return_true',
			)
		);
		register_rest_route(
			$ns,
			'/update-media',
			array(
				'methods'             => 'POST',
				'callback'            => array( self::class, 'update_media' ),
				'permission_callback' => $auth,
			)
		);
		register_rest_route(
			$ns,
			'/update-seo',
			array(
				'methods'             => 'POST',
				'callback'            => array( self::class, 'update_seo' ),
				'permission_callback' => $auth,
			)
		);
		register_rest_route(
			$ns,
			'/media',
			array(
				'methods'             => 'GET',
				'callback'            => array( self::class, 'get_media' ),
				'permission_callback' => $auth,
			)
		);
		register_rest_route(
			$ns,
			'/pages',
			array(
				'methods'             => 'GET',
				'callback'            => array( self::class, 'get_pages' ),
				'permission_callback' => $auth,
			)
		);
		register_rest_route(
			$ns,
			'/verify-file',
			array(
				'methods'             => 'POST',
				'callback'            => array( self::class, 'verify_file' ),
				'permission_callback' => $auth,
			)
		);
		register_rest_route(
			$ns,
			'/flush-sitemap',
			array(
				'methods'             => 'POST',
				'callback'            => array( self::class, 'flush_sitemap' ),
				'permission_callback' => $auth,
			)
		);
		register_rest_route(
			$ns,
			'/backup-policy',
			array(
				array(
					'methods'             => 'GET',
					'callback'            => array( self::class, 'get_backup_policy' ),
					'permission_callback' => $auth,
				),
				array(
					'methods'             => 'POST',
					'callback'            => array( self::class, 'set_backup_policy' ),
					'permission_callback' => $auth,
				),
			)
		);
		register_rest_route(
			$ns,
			'/login-link',
			array(
				'methods'             => 'POST',
				'callback'            => array( Sso::class, 'create_link' ),
				'permission_callback' => $auth,
			)
		);
		register_rest_route(
			$ns,
			'/backup-remote',
			array(
				array(
					'methods'             => 'GET',
					'callback'            => array( self::class, 'get_backup_remote' ),
					'permission_callback' => $auth,
				),
				array(
					'methods'             => 'POST',
					'callback'            => array( self::class, 'set_backup_remote' ),
					'permission_callback' => $auth,
				),
			)
		);
		register_rest_route(
			$ns,
			'/backup-start',
			array(
				array(
					'methods'             => 'GET',
					'callback'            => array( self::class, 'get_backup_start' ),
					'permission_callback' => $auth,
				),
				array(
					'methods'             => 'POST',
					'callback'            => array( self::class, 'start_backup' ),
					'permission_callback' => $auth,
				),
			)
		);
		register_rest_route(
			$ns,
			'/mail-relay',
			array(
				array(
					'methods'             => 'GET',
					'callback'            => array( self::class, 'get_mail_relay' ),
					'permission_callback' => $auth,
				),
				array(
					'methods'             => 'POST',
					'callback'            => array( self::class, 'set_mail_relay' ),
					'permission_callback' => $auth,
				),
			)
		);
	}

	/**
	 * JSON-Body der Anfrage.
	 *
	 * @param WP_REST_Request $request Anfrage.
	 * @return array<string, mixed>
	 */
	private static function body( WP_REST_Request $request ): array {
		$body = json_decode( (string) $request->get_body(), true );
		return is_array( $body ) ? $body : array();
	}

	/**
	 * Wert aus Body oder Parameter.
	 *
	 * @param array<string, mixed> $body    Body.
	 * @param WP_REST_Request      $request Anfrage.
	 * @param string               $key     Schlüssel.
	 * @return mixed
	 */
	private static function input( array $body, WP_REST_Request $request, string $key ) {
		return $body[ $key ] ?? $request->get_param( $key );
	}

	/**
	 * Text-Eingabe.
	 *
	 * @param mixed $value Wert.
	 */
	private static function text( $value ): string {
		return is_scalar( $value ) ? sanitize_text_field( (string) $value ) : '';
	}

	/**
	 * Erreichbarkeit prüfen.
	 */
	public static function ping(): WP_REST_Response {
		return new WP_REST_Response(
			array(
				'ok'      => true,
				'version' => Connector_Module::VERSION,
			),
			200
		);
	}

	/**
	 * Alle aktuellen Daten – live. Werden zusätzlich ans Cockpit gesendet.
	 */
	public static function get_status(): WP_REST_Response {
		$data = array(
			'site_url'       => get_site_url(),
			'plugin_version' => Connector_Module::VERSION,
			'aio_version'    => MBAIO_VERSION,
			'collected_at'   => current_time( 'c' ),
			'health'         => Health::collect(),
			'updates'        => Updates::collect(),
			'seo'            => Seo_Info::collect(),
			'backups'        => Backups::collect(),
			'security'       => Security_Info::collect(),
			'site_state'     => self::site_state(),
			'login_link'     => Sso::availability(),
		);

		if ( Settings::is_connected() ) {
			Api_Client::send_reports();
		}
		return new WP_REST_Response( $data, 200 );
	}

	/**
	 * Zustand der Website wie im Dashboard „Zustand der Website“ (seit 1.63.0).
	 *
	 * @return array<string, mixed>|null
	 */
	private static function site_state(): ?array {
		try {
			return \MediaBees\AIO\Overview::report();
		} catch ( \Throwable $e ) {
			return null;
		}
	}

	/* ---------------------------------------------------------------------
	 * Mail-Relay: im All-In-One-Plugin nicht enthalten (Versand über das Modul „SMTP“).
	 * Die Route bleibt, damit das Cockpit den Status weiter abfragen kann.
	 * ------------------------------------------------------------------- */

	/**
	 * Aktives SMTP-/Mailer-Plugin erkennen (auch unser Modul „SMTP“).
	 */
	private static function detect_smtp_plugin(): ?string {
		$registry = Plugin::instance()->registry();
		if ( $registry->is_enabled( 'smtp' ) && class_exists( Smtp_Module::class ) && '' !== (string) ( Smtp_Module::server()['host'] ?? '' ) ) {
			return 'MB All-In-One SMTP';
		}
		if ( ! function_exists( 'get_plugins' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}
		$active = (array) get_option( 'active_plugins', array() );
		$all    = get_plugins();
		$keys   = array( 'smtp', 'sendinblue', 'brevo', 'sendgrid', 'mailgun', 'amazon-ses', 'wp-ses', 'mailpoet', 'mailjet', 'sparkpost', 'site-mailer', 'post-smtp', 'elastic-email' );
		foreach ( $active as $slug ) {
			if ( ! is_string( $slug ) || 0 === strpos( $slug, plugin_basename( MBAIO_FILE ) ) ) {
				continue;
			}
			$name = (string) ( $all[ $slug ]['Name'] ?? '' );
			$hay  = strtolower( $slug . ' ' . $name );
			foreach ( $keys as $k ) {
				if ( false !== strpos( $hay, $k ) ) {
					return '' !== $name ? $name : $slug;
				}
			}
		}
		return null;
	}

	/**
	 * Mail-Relay-Status: immer aus.
	 */
	public static function get_mail_relay(): WP_REST_Response {
		return new WP_REST_Response(
			array(
				'success'     => true,
				'enabled'     => false,
				'available'   => false,
				'from'        => (string) get_option( 'admin_email' ),
				'smtp_plugin' => self::detect_smtp_plugin(),
			),
			200
		);
	}

	/**
	 * Mail-Relay schalten: nicht möglich.
	 *
	 * @param WP_REST_Request $request Anfrage.
	 */
	public static function set_mail_relay( WP_REST_Request $request ): WP_REST_Response {
		$raw     = self::input( self::body( $request ), $request, 'enabled' );
		$enabled = filter_var( $raw, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE );
		if ( null === $enabled ) {
			return new WP_REST_Response(
				array(
					'success' => false,
					'error'   => 'Parameter "enabled" (true/false) fehlt.',
				),
				400
			);
		}
		return new WP_REST_Response(
			array(
				'success'     => ! $enabled,
				'enabled'     => false,
				'available'   => false,
				'smtp_plugin' => self::detect_smtp_plugin(),
				'error'       => $enabled ? 'Mail-Relay ist im MediaBees All-In-One Connector nicht enthalten. E-Mails laufen über das Modul „SMTP“.' : null,
			),
			200
		);
	}

	/* ---------------------------------------------------------------------
	 * Backup-Policy (WPvivid)
	 * ------------------------------------------------------------------- */

	/**
	 * WPvivid geladen und steuerbar?
	 */
	private static function wpvivid_ready(): bool {
		return class_exists( 'WPvivid_Setting' ) && class_exists( 'WPvivid_Schedule' );
	}

	/**
	 * Antwort mit dem aktuellen Zeitplan.
	 *
	 * @param array<string, mixed> $extra Zusätzliche Felder.
	 */
	private static function policy_response( array $extra = array() ): WP_REST_Response {
		$sched = \WPvivid_Schedule::get_schedule();
		$sched = is_array( $sched ) ? $sched : array();
		return new WP_REST_Response(
			array_merge(
				array(
					'success'          => true,
					'wpvivid'          => true,
					'max_backups'      => (int) \WPvivid_Setting::get_max_backup_count(),
					'schedule_enabled' => ! empty( $sched['enable'] ),
					'recurrence'       => $sched['recurrence'] ?? null,
					'next_start'       => ! empty( $sched['next_start'] ) ? gmdate( 'c', (int) $sched['next_start'] ) : null,
				),
				$extra
			),
			200
		);
	}

	/**
	 * Backup-Policy lesen.
	 */
	public static function get_backup_policy(): WP_REST_Response {
		if ( ! self::wpvivid_ready() ) {
			return new WP_REST_Response(
				array(
					'success' => false,
					'wpvivid' => false,
					'error'   => 'WPvivid nicht aktiv.',
				),
				200
			);
		}
		return self::policy_response();
	}

	/**
	 * Backup-Policy setzen: Aufbewahrung und Zeitplan (über WPvivids eigene Methoden).
	 *
	 * @param WP_REST_Request $request Anfrage.
	 */
	public static function set_backup_policy( WP_REST_Request $request ): WP_REST_Response {
		if ( ! self::wpvivid_ready() ) {
			return new WP_REST_Response(
				array(
					'success' => false,
					'wpvivid' => false,
					'error'   => 'WPvivid nicht installiert/aktiv.',
				),
				200
			);
		}
		$body = self::body( $request );

		$max = self::input( $body, $request, 'max_backups' );
		$max = is_numeric( $max ) ? (int) $max : 7;
		$max = min( 100, max( 1, $max ) );

		$freq = self::text( $body['frequency'] ?? 'wpvivid_weekly' );
		if ( ! in_array( $freq, array( 'wpvivid_12hours', 'wpvivid_daily', 'wpvivid_weekly', 'wpvivid_fortnightly', 'wpvivid_monthly' ), true ) ) {
			$freq = 'wpvivid_weekly';
		}
		$backup_type = self::text( $body['backup_type'] ?? 'files+db' );
		if ( ! in_array( $backup_type, array( 'files+db', 'files', 'db' ), true ) ) {
			$backup_type = 'files+db';
		}
		$save = self::text( $body['save'] ?? 'local' );
		if ( ! in_array( $save, array( 'local', 'remote' ), true ) ) {
			$save = 'local';
		}

		\WPvivid_Setting::set_max_backup_count( $max );
		$res = \WPvivid_Schedule::set_schedule_ex(
			array(
				'enable'            => 1,
				'recurrence'        => $freq,
				'backup_type'       => $backup_type,
				'save_local_remote' => $save,
				'lock'              => 0,
			)
		);
		$res = is_array( $res ) ? $res : array();

		return self::policy_response(
			array(
				'success' => 'success' === ( $res['result'] ?? '' ),
				'result'  => $res['result'] ?? null,
				'error'   => $res['error'] ?? null,
			)
		);
	}

	/* ---------------------------------------------------------------------
	 * Backup-Ziel (SFTP-Speicher in WPvivid), seit 1.71.0
	 * ------------------------------------------------------------------- */

	/**
	 * Name, unter dem das Cockpit seinen Speicher in WPvivid anlegt.
	 */
	public const REMOTE_NAME = 'MediaBees Storage Box';

	/**
	 * Name des WebDAV-Speichers (WPvivid Pro, Port 443), seit 1.74.0. Für Hoster, die den SFTP-Port 23 sperren.
	 */
	public const REMOTE_NAME_WEBDAV = 'MediaBees Storage Box WebDAV';

	/**
	 * Erlaubte Ziel-Server. Verhindert, dass ein gestohlener Token die Backups an einen
	 * fremden Server umleiten kann. Per Filter erweiterbar.
	 *
	 * @param string $host Server.
	 */
	private static function remote_host_allowed( string $host ): bool {
		$pattern = (string) apply_filters( 'mbaio_backup_remote_host_pattern', '/^[a-z0-9-]+\.your-storagebox\.de$/' );
		return 1 === preg_match( $pattern, strtolower( $host ) );
	}

	/**
	 * WPvivids Speicher-Verwaltung (wird bei plugins_loaded angelegt).
	 *
	 * @return object|null
	 */
	private static function remote_collection() {
		global $wpvivid_plugin;
		if ( is_object( $wpvivid_plugin ) && isset( $wpvivid_plugin->remote_collection ) && is_object( $wpvivid_plugin->remote_collection ) ) {
			return $wpvivid_plugin->remote_collection;
		}
		if ( defined( 'WPVIVID_PLUGIN_DIR' ) && ! class_exists( 'WPvivid_Remote_collection' ) ) {
			include_once WPVIVID_PLUGIN_DIR . '/includes/class-wpvivid-remote-collection.php';
		}
		return class_exists( 'WPvivid_Remote_collection' ) ? new \WPvivid_Remote_collection() : null;
	}

	/**
	 * WPvivid Pro lädt seine Speicher-Typen nur im Admin-Bereich. Bei einem REST-Aufruf fehlt WebDAV deshalb,
	 * hier wird die Klasse nachgeladen und angemeldet.
	 */
	private static function load_pro_webdav(): bool {
		if ( class_exists( 'WPvivid_WebDav_addon' ) && defined( 'WPVIVID_INIT_STORAGE_TAB_WEBDAV' ) ) {
			return true;
		}
		if ( ! defined( 'WPVIVID_BACKUP_PRO_PLUGIN_DIR' ) ) {
			return false;
		}
		$dir = WPVIVID_BACKUP_PRO_PLUGIN_DIR;
		if ( ! class_exists( 'WPvivid_Remote_addon' ) && is_readable( $dir . 'includes/class-wpvivid-remote-addon.php' ) ) {
			include_once $dir . 'includes/class-wpvivid-remote-addon.php';
		}
		if ( ! class_exists( 'WPvivid_WebDav_addon' ) && is_readable( $dir . 'addons2/backup_pro/class-wpvivid-webdav-addon.php' ) ) {
			include_once $dir . 'addons2/backup_pro/class-wpvivid-webdav-addon.php';
		}
		if ( ! class_exists( 'WPvivid_WebDav_addon' ) ) {
			return false;
		}
		new \WPvivid_WebDav_addon(); // meldet den Typ „webdav“ per Filter an.
		return true;
	}

	/**
	 * Prüft, ob ein TCP-Port des Ziel-Servers von dieser Website aus erreichbar ist.
	 *
	 * @param string $host    Server.
	 * @param int    $port    Port.
	 * @param int    $timeout Sekunden.
	 */
	private static function port_open( string $host, int $port, int $timeout = 6 ): bool {
		// phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
		$fp = @fsockopen( $host, $port, $errno, $errstr, $timeout );
		if ( ! is_resource( $fp ) ) {
			return false;
		}
		fclose( $fp ); // phpcs:ignore WordPress.WP_SystemFunctions.NotUsingWPFilesystem
		return true;
	}

	/**
	 * Alle SFTP-Speicher in WPvivid, ohne Passwörter.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private static function sftp_remotes(): array {
		$all      = \WPvivid_Setting::get_all_remote_options();
		$selected = (array) ( $all['remote_selected'] ?? array() );
		$out      = array();
		foreach ( (array) $all as $id => $remote ) {
			if ( ! is_array( $remote ) || ! in_array( $remote['type'] ?? '', array( 'sftp', 'webdav' ), true ) ) {
				continue;
			}
			$out[] = array(
				'id'       => (string) $id,
				'type'     => (string) $remote['type'],
				'name'     => (string) ( $remote['name'] ?? '' ),
				'host'     => (string) ( $remote['host'] ?? '' ),
				'port'     => (string) ( $remote['port'] ?? '' ),
				'username' => (string) ( $remote['username'] ?? '' ),
				'path'     => (string) ( $remote['path'] ?? '' ),
				'default'  => in_array( (string) $id, array_map( 'strval', $selected ), true ),
			);
		}
		return $out;
	}

	/**
	 * Antwort mit Speichern und Zeitplan.
	 *
	 * @param array<string, mixed> $extra Zusätzliche Felder.
	 */
	private static function remote_response( array $extra = array() ): WP_REST_Response {
		$sched = \WPvivid_Setting::get_option( 'wpvivid_schedule_setting' );
		$sched = is_array( $sched ) ? $sched : array();
		return new WP_REST_Response(
			array_merge(
				array(
					'success'          => true,
					'wpvivid'          => true,
					'wpvivid_version'  => defined( 'WPVIVID_PLUGIN_VERSION' ) ? WPVIVID_PLUGIN_VERSION : null,
					'wpvivid_pro'      => class_exists( 'WPvivid_backup_pro' ) || defined( 'WPVIVID_BACKUP_PRO_VERSION' ),
					'remotes'          => self::sftp_remotes(),
					'schedule_enabled' => ! empty( $sched['enable'] ),
					'schedule_remote'  => ! empty( $sched['backup']['remote'] ),
					'schedule_local'   => ! empty( $sched['backup']['local'] ),
				),
				$extra
			),
			200
		);
	}

	/**
	 * Backup-Ziel lesen.
	 */
	public static function get_backup_remote(): WP_REST_Response {
		return self::guard_wpvivid( static fn(): WP_REST_Response => self::read_backup_remote() );
	}

	/**
	 * Backup-Ziel lesen (ohne Absicherung, siehe get_backup_remote()).
	 */
	private static function read_backup_remote(): WP_REST_Response {
		if ( ! self::wpvivid_ready() ) {
			return new WP_REST_Response(
				array(
					'success' => false,
					'wpvivid' => false,
					'error'   => 'WPvivid nicht aktiv.',
				),
				200
			);
		}
		return self::remote_response();
	}

	/**
	 * Backup-Ziel setzen: SFTP-Speicher „MediaBees Storage Box“ anlegen oder aktualisieren,
	 * Verbindung testen (WPvivid legt dabei den Zielordner an), als Standard setzen und
	 * geplante Sicherungen an den Speicher senden.
	 *
	 * Body: host, port, username, password, path (absolut, z. B. /home/domain.de).
	 *
	 * @param WP_REST_Request $request Anfrage.
	 */
	public static function set_backup_remote( WP_REST_Request $request ): WP_REST_Response {
		return self::guard_wpvivid( static fn(): WP_REST_Response => self::write_backup_remote( $request ) );
	}

	/**
	 * WPvivid-Aufrufe absichern: Wirft WPvivid (z. B. bei SFTP-Problemen) eine Ausnahme, kommt eine
	 * Fehlerantwort zurück statt eines Absturzes. Sonst stünde der Connector-Pfad im Stack-Trace und
	 * der Absturzschutz (Module_Guard) würde das Modul Connector abschalten – die Website wäre dann
	 * vom Cockpit getrennt.
	 *
	 * @param callable(): WP_REST_Response $callback Eigentliche Arbeit.
	 */
	private static function guard_wpvivid( callable $callback ): WP_REST_Response {
		try {
			return $callback();
		} catch ( \Throwable $e ) {
			$message = wp_strip_all_tags( $e->getMessage() );
			$message = function_exists( 'mb_substr' ) ? mb_substr( $message, 0, 300 ) : substr( $message, 0, 300 );
			return new WP_REST_Response(
				array(
					'success' => false,
					'wpvivid' => self::wpvivid_ready(),
					'error'   => 'WPvivid-Fehler: ' . ( '' !== $message ? $message : get_class( $e ) ),
				),
				200
			);
		}
	}

	/**
	 * Backup-Ziel setzen (ohne Absicherung, siehe set_backup_remote()).
	 *
	 * @param WP_REST_Request $request Anfrage.
	 */
	private static function write_backup_remote( WP_REST_Request $request ): WP_REST_Response {
		if ( ! self::wpvivid_ready() ) {
			return new WP_REST_Response(
				array(
					'success' => false,
					'wpvivid' => false,
					'error'   => 'WPvivid nicht installiert/aktiv.',
				),
				200
			);
		}
		$body     = self::body( $request );
		$host     = strtolower( self::text( $body['host'] ?? '' ) );
		$port     = (int) ( $body['port'] ?? ( 'webdav' === ( $body['type'] ?? '' ) ? 443 : 23 ) );
		$username = self::text( $body['username'] ?? '' );
		$password = is_string( $body['password'] ?? null ) ? (string) $body['password'] : '';
		$path     = self::text( $body['path'] ?? '' );
		$type     = in_array( $body['type'] ?? 'auto', array( 'sftp', 'webdav' ), true ) ? (string) $body['type'] : 'auto';
		$probe    = null;

		$error = null;
		if ( 'webdav' === $type && ! ( class_exists( 'WPvivid_backup_pro' ) || defined( 'WPVIVID_BACKUP_PRO_VERSION' ) ) ) {
			$error = 'WebDAV braucht WPvivid Pro.';
		} elseif ( ! self::remote_host_allowed( $host ) ) {
			$error = 'Server nicht erlaubt.';
		} elseif ( $port < 1 || $port > 65535 ) {
			$error = 'Port ungültig.';
		} elseif ( '' === $username || '' === $password ) {
			$error = 'Benutzer oder Passwort fehlt.';
		} elseif ( 1 !== preg_match( '#^/[A-Za-z0-9._/-]+$#', $path ) || str_contains( $path, '..' ) ) {
			$error = 'Pfad ungültig.';
		}
		$pro = class_exists( 'WPvivid_backup_pro' ) || defined( 'WPVIVID_BACKUP_PRO_VERSION' );
		if ( null === $error && 'auto' === $type ) {
			// Port-Test: Sperrt der Hoster den SFTP-Port (z. B. 23), geht es nur per WebDAV (HTTPS, Port 443).
			$probe = self::port_open( $host, $port );
			$type  = $probe ? 'sftp' : 'webdav';
			if ( ! $probe && ! $pro ) {
				return new WP_REST_Response(
					array(
						'success'   => false,
						'wpvivid'   => true,
						'needs_pro' => true,
						'port_open' => false,
						'error'     => sprintf( 'Port %d ist bei diesem Hoster gesperrt. Für den Weg über WebDAV (Port 443) wird WPvivid Pro gebraucht.', $port ),
					),
					200
				);
			}
			if ( 'webdav' === $type ) {
				$port = 443;
			}
		}
		if ( null === $error && 'webdav' === $type && 1 === preg_match( '/^u\d+-sub\d+$/', strtolower( $username ) ) ) {
			// WebDAV-Unterzugänge haben einen eigenen Host: <Benutzer>.your-storagebox.de.
			$host = strtolower( $username ) . '.your-storagebox.de';
		}
		if ( null === $error && 'webdav' === $type && ! self::load_pro_webdav() ) {
			$error = 'WPvivid-Pro-WebDAV nicht gefunden.';
		}
		// WebDAV: frische Speicherverwaltung, damit sie den eben geladenen WebDAV-Typ kennt.
		$collection = null === $error ? ( 'webdav' === $type && class_exists( 'WPvivid_Remote_collection' ) ? new \WPvivid_Remote_collection() : self::remote_collection() ) : null;
		if ( null === $error && null === $collection ) {
			$error = 'WPvivid-Speicherverwaltung nicht gefunden.';
		}
		if ( null !== $error ) {
			return new WP_REST_Response(
				array(
					'success' => false,
					'wpvivid' => true,
					'error'   => $error,
				),
				400
			);
		}

		$name = 'webdav' === $type ? self::REMOTE_NAME_WEBDAV : self::REMOTE_NAME;
		if ( 'webdav' === $type ) {
			// WebDAV (WPvivid Pro): Elternordner + Unterordner, HTTPS an.
			// WebDAV startet im Home des Unterzugangs: Ordner wpvivid/<Domain> statt /home/<Domain>.
			$parts  = array( 'wpvivid', basename( $path ) );
			$option = array(
				'type'       => 'webdav',
				'name'       => $name,
				'host'       => $host,
				'port'       => (string) $port,
				'username'   => $username,
				'password'   => $password,
				'root_path'  => $parts[0],
				'path'       => $parts[1] ?? '',
				'ssl'        => 1,
				// Keine eigene Aufbewahrungsregel am Speicher (use_remote_retention 0). WPvivid Pro verlangt die Felder trotzdem gefüllt.
				'use_remote_retention'      => 0,
				'backup_retain'             => 3,
				'backup_db_retain'          => 3,
				'backup_incremental_retain' => 3,
				'backup_rollback_retain'    => 3,
				'chunk_size' => 3,
				'default'    => 1,
			);
		} else {
			$option = array(
				'type'     => 'sftp',
				'name'     => $name,
				'host'     => $host,
				'port'     => (string) $port,
				'username' => $username,
				'password' => $password,
				'path'     => rtrim( $path, '/' ),
				'default'  => 1,
			);
		}

		// Vorhandenen Speicher des Cockpits wiederverwenden (gleicher Name).
		$existing = null;
		foreach ( self::sftp_remotes() as $remote ) {
			if ( $name === $remote['name'] ) {
				$existing = $remote['id'];
				break;
			}
		}

		$res = null === $existing ? $collection->add_remote( $option ) : $collection->update_remote( $existing, $option );
		$res = is_array( $res ) ? $res : array();
		if ( 'success' !== ( $res['result'] ?? '' ) ) {
			return self::remote_response(
				array(
					'success' => false,
					'error'   => (string) ( $res['error'] ?? 'Verbindung oder Schreibtest fehlgeschlagen.' ),
				)
			);
		}

		// Als Standard setzen und geplante Sicherungen an den Speicher senden.
		$id = $existing;
		if ( null === $id ) {
			foreach ( self::sftp_remotes() as $remote ) {
				if ( $name === $remote['name'] ) {
					$id = $remote['id'];
					break;
				}
			}
		}
		if ( null !== $id ) {
			\WPvivid_Setting::update_user_history( 'remote_selected', array( $id ) );
		}
		$sched = \WPvivid_Setting::get_option( 'wpvivid_schedule_setting' );
		if ( is_array( $sched ) && ! empty( $sched['enable'] ) ) {
			$sched['backup']['local']  = 0;
			$sched['backup']['remote'] = 1;
			\WPvivid_Setting::update_option( 'wpvivid_schedule_setting', $sched );
		}

		return self::remote_response(
			array(
				'success'   => true,
				'remote_id' => $id,
				'created'   => null === $existing,
				'type'      => $type,
				'port_open' => $probe,
			)
		);
	}

	/* ---------------------------------------------------------------------
	 * Backup jetzt starten (WPvivid), seit 1.75.0
	 * ------------------------------------------------------------------- */

	/**
	 * Cron-Ereignis, das ein vorbereitetes Backup ausführt.
	 */
	public const CRON_RUN_BACKUP = 'mbaio_run_wpvivid_backup';

	/**
	 * Namen der Speicher, die das Cockpit in WPvivid anlegt.
	 *
	 * @return string[]
	 */
	private static function cockpit_remote_names(): array {
		return array( self::REMOTE_NAME, self::REMOTE_NAME_WEBDAV, 'MediaBees S3 Storage' );
	}

	/**
	 * Den vom Cockpit angelegten Speicher suchen (SFTP bevorzugt, sonst WebDAV/S3).
	 *
	 * @return array{id:string, name:string, type:string}|null
	 */
	private static function find_cockpit_remote(): ?array {
		$all   = \WPvivid_Setting::get_option( 'wpvivid_upload_setting' );
		$found = array();
		foreach ( (array) $all as $id => $remote ) {
			if ( ! is_array( $remote ) || ! in_array( $remote['name'] ?? '', self::cockpit_remote_names(), true ) ) {
				continue;
			}
			$found[ (string) $remote['name'] ] = array(
				'id'   => (string) $id,
				'name' => (string) $remote['name'],
				'type' => (string) ( $remote['type'] ?? '' ),
			);
		}
		foreach ( self::cockpit_remote_names() as $name ) {
			if ( isset( $found[ $name ] ) ) {
				return $found[ $name ];
			}
		}
		return null;
	}

	/**
	 * Zeitplan so lesen, wie WPvivid ihn wirklich ausführt (WP-Cron-Ereignis, nicht nur die Option).
	 *
	 * @return array<string, mixed>
	 */
	private static function schedule_state(): array {
		if ( self::pro_active() ) {
			$pro = self::pro_schedule_state();
			if ( null !== $pro ) {
				return $pro;
			}
		}
		$sched = \WPvivid_Schedule::get_schedule();
		$sched = is_array( $sched ) ? $sched : array();
		$back  = isset( $sched['backup'] ) && is_array( $sched['backup'] ) ? $sched['backup'] : array();
		return array(
			'enabled'    => ! empty( $sched['enable'] ),
			'recurrence' => $sched['recurrence'] ?? null,
			'next_start' => ! empty( $sched['next_start'] ) ? gmdate( 'c', (int) $sched['next_start'] ) : null,
			'remote'     => ! empty( $back['remote'] ),
			'local'      => ! empty( $back['local'] ),
			'type'       => $back['backup_files'] ?? null,
		);
	}

	/**
	 * Letztes Backup (laufende Aufgabe oder letzte Meldung von WPvivid).
	 *
	 * @return array<string, mixed>|null
	 */
	private static function latest_backup_task(): ?array {
		$best = null;
		foreach ( (array) \WPvivid_Setting::get_tasks() as $task ) {
			if ( ! is_array( $task ) || 'backup' !== ( $task['action'] ?? '' ) ) {
				continue;
			}
			if ( null === $best || (int) ( $task['status']['start_time'] ?? 0 ) > (int) ( $best['status']['start_time'] ?? 0 ) ) {
				$best = $task;
			}
		}
		if ( null !== $best ) {
			$state = (string) ( $best['status']['str'] ?? '' );
			return array(
				'id'         => (string) ( $best['id'] ?? '' ),
				'type'       => (string) ( $best['type'] ?? '' ),
				'state'      => $state,
				'running'    => in_array( $state, array( 'running', 'no_responds', 'wait_resume' ), true ),
				'started_at' => ! empty( $best['status']['start_time'] ) ? gmdate( 'c', (int) $best['status']['start_time'] ) : null,
				'progress'   => (int) ( $best['data']['backup']['progress'] ?? 0 ),
				'upload'     => (int) ( $best['data']['upload']['progress'] ?? 0 ),
				'error'      => ! empty( $best['status']['error'] ) ? self::short_text( (string) $best['status']['error'] ) : null,
			);
		}
		$last = \WPvivid_Setting::get_last_backup_message( 'wpvivid_last_msg' );
		if ( is_array( $last ) && ! empty( $last['id'] ) ) {
			$status = isset( $last['status'] ) && is_array( $last['status'] ) ? $last['status'] : array();
			return array(
				'id'         => (string) $last['id'],
				'type'       => '',
				'state'      => (string) ( $status['str'] ?? '' ),
				'running'    => false,
				'started_at' => null,
				'started'    => $status['start_time'] ?? null,
				'progress'   => 100,
				'upload'     => 100,
				'error'      => ! empty( $status['error'] ) ? self::short_text( (string) $status['error'] ) : null,
			);
		}
		return null;
	}

	/**
	 * Text kürzen und von Tags befreien.
	 *
	 * @param string $text Text.
	 */
	private static function short_text( string $text ): string {
		$text = wp_strip_all_tags( $text );
		return function_exists( 'mb_substr' ) ? mb_substr( $text, 0, 300 ) : substr( $text, 0, 300 );
	}


	/**
	 * WPvivid-Zeitplan selbst festschreiben (1.77.1): Ziel nur Speicher, Startzeit vom Cockpit.
	 *
	 * WPvivid setzt die Startzeit immer auf Montag 00:00 (plus Zufall), dann feuern alle Seiten
	 * gleichzeitig. Das Cockpit schickt je Seite einen eigenen Zeitpunkt (start_at, Unix-Zeit des
	 * naechsten Laufs). Die Option wird geprueft, nachdem sie gespeichert ist (direkt aus der
	 * Datenbank), und der Cron-Eintrag mit Fehlermeldung angelegt.
	 *
	 * @param string $freq     WPvivid-Rhythmus.
	 * @param int    $start_at Unix-Zeit des naechsten Laufs (0 = WPvivids Standard lassen).
	 * @return array{ok:bool, error:?string}
	 */
	private static function apply_schedule( string $freq, int $start_at ): array {
		global $wpdb;
		$hook  = defined( 'WPVIVID_MAIN_SCHEDULE_EVENT' ) ? WPVIVID_MAIN_SCHEDULE_EVENT : 'wpvivid_main_schedule_event';
		$sched = get_option( 'wpvivid_schedule_setting', array() );
		$sched = is_array( $sched ) ? $sched : array();
		if ( $start_at < time() + 60 ) {
			$start_at = ! empty( $sched['start_time'] ) && (int) $sched['start_time'] > time() ? (int) $sched['start_time'] : time() + HOUR_IN_SECONDS;
		}
		$sched['enable']                 = 1;
		$sched['type']                   = $freq;
		$sched['event']                  = $hook;
		$sched['start_time']             = $start_at;
		$sched['backup']                 = is_array( $sched['backup'] ?? null ) ? $sched['backup'] : array();
		$sched['backup']['backup_files'] = 'files+db';
		$sched['backup']['local']        = 0;
		$sched['backup']['remote']       = 1;
		$sched['backup']['ismerge']      = 1;
		$sched['backup']['lock']         = 0;

		update_option( 'wpvivid_schedule_setting', $sched, 'no' );
		wp_cache_delete( 'wpvivid_schedule_setting', 'options' );
		wp_cache_delete( 'alloptions', 'options' );
		$raw    = $wpdb->get_var( $wpdb->prepare( "SELECT option_value FROM {$wpdb->options} WHERE option_name = %s", 'wpvivid_schedule_setting' ) );
		$stored = is_string( $raw ) ? maybe_unserialize( $raw ) : null;
		if ( ! is_array( $stored ) || empty( $stored['backup']['remote'] ) || (int) ( $stored['start_time'] ?? 0 ) !== $start_at ) {
			$err = $wpdb->last_error ? $wpdb->last_error : 'Option wpvivid_schedule_setting wurde nicht gespeichert';
			return array( 'ok' => false, 'error' => self::short_text( 'Zeitplan nicht gespeichert: ' . $err ) );
		}

		wp_clear_scheduled_hook( $hook );
		$r = wp_schedule_event( $start_at, $freq, $hook, array(), true );
		if ( is_wp_error( $r ) ) {
			return array( 'ok' => false, 'error' => self::short_text( 'Cron: ' . $r->get_error_message() ) );
		}
		if ( ! $r ) {
			return array( 'ok' => false, 'error' => 'Cron-Eintrag liess sich nicht anlegen.' );
		}
		$next = wp_next_scheduled( $hook );
		if ( (int) $next !== $start_at ) {
			return array( 'ok' => false, 'error' => 'Cron-Eintrag steht auf ' . ( $next ? gmdate( 'c', (int) $next ) : 'nichts' ) . ' statt ' . gmdate( 'c', $start_at ) . '.' );
		}
		return array( 'ok' => true, 'error' => null );
	}

	/** Ist WPvivid Pro aktiv (eigene Zeitplaene, Free-Zeitplan wird von Pro abgeschaltet)? */
	private static function pro_active(): bool {
		return class_exists( 'WPvivid_Schedule_addon' ) || defined( 'WPVIVID_BACKUP_PRO_PLUGIN_DIR' );
	}

	/** Feste ID unseres Pro-Zeitplans (Praefix wie bei Pro, damit Pro ihn wie seine eigenen behandelt). */
	const PRO_SCHEDULE_ID = 'wpvivid_schedule_event_mbaio';

	/**
	 * Wochenplan in WPvivid Pro anlegen bzw. aktualisieren: Dateien + Datenbank, nur auf den Cockpit-Speicher.
	 * Aufbau wie WPvivid_Schedule_addon_Display::add_schedule (Option wpvivid_schedule_addon_setting,
	 * Cron-Hook = Zeitplan-ID mit sich selbst als Argument). Wie in Pro schaltet ein aktiver Normal-Zeitplan
	 * die inkrementellen Zeitplaene ab (Pro kennt nur das eine oder das andere).
	 *
	 * @return array{ok:bool, error:?string}
	 */
	private static function apply_pro_schedule( string $freq, int $start_at, string $remote_id ): array {
		global $wpdb;
		$id = self::PRO_SCHEDULE_ID;
		if ( $start_at < time() + 60 ) {
			$start_at = time() + HOUR_IN_SECONDS;
		}
		$local = ( new \DateTime( '@' . $start_at ) )->setTimezone( wp_timezone() );

		// Hat jemand in Pro schon einen aktiven Plan Dateien + Datenbank auf einen Speicher angelegt, gilt der.
		// Unser eigener Plan wuerde nur doppelt sichern und wird dann entfernt.
		$all = get_option( 'wpvivid_schedule_addon_setting', array() );
		$all = is_array( $all ) ? $all : array();
		foreach ( $all as $sid => $sch ) {
			if ( $sid === $id || ! is_array( $sch ) || 'Active' !== ( $sch['status'] ?? '' ) ) {
				continue;
			}
			$b = is_array( $sch['backup'] ?? null ) ? $sch['backup'] : array();
			if ( ! empty( $b['remote'] ) && 'files+db' === ( $b['backup_files'] ?? '' ) && wp_next_scheduled( (string) $sid, array( (string) $sid ) ) ) {
				if ( isset( $all[ $id ] ) ) {
					unset( $all[ $id ] );
					update_option( 'wpvivid_schedule_addon_setting', $all, 'no' );
					wp_clear_scheduled_hook( $id, array( $id ) );
				}
				return array( 'ok' => true, 'error' => null, 'existing' => (string) $sid );
			}
		}

		$data = array(
			'id'          => $id,
			'status'      => 'Active',
			'type'        => $freq,
			'week'        => strtolower( $local->format( 'D' ) ),
			'day'         => $local->format( 'd' ),
			'current_day' => $local->format( 'H:i' ),
			'start_time'  => $start_at,
			'backup'      => array(
				'backup_files' => 'files+db',
				'local'        => 0,
				'remote'       => 1,
				'remote_id'    => $remote_id,
				'ismerge'      => 1,
				'lock'         => 0,
			),
		);

		$all[ $id ] = array_merge( is_array( $all[ $id ] ?? null ) ? $all[ $id ] : array(), $data );
		update_option( 'wpvivid_schedule_addon_setting', $all, 'no' );
		wp_cache_delete( 'wpvivid_schedule_addon_setting', 'options' );
		wp_cache_delete( 'alloptions', 'options' );

		$raw    = $wpdb->get_var( $wpdb->prepare( "SELECT option_value FROM {$wpdb->options} WHERE option_name = %s", 'wpvivid_schedule_addon_setting' ) );
		$stored = is_string( $raw ) ? maybe_unserialize( $raw ) : null;
		if ( ! is_array( $stored ) || empty( $stored[ $id ]['backup']['remote'] ) || (int) ( $stored[ $id ]['start_time'] ?? 0 ) !== $start_at ) {
			$err = $wpdb->last_error ? $wpdb->last_error : 'Option wpvivid_schedule_addon_setting wurde nicht gespeichert';
			return array( 'ok' => false, 'error' => self::short_text( 'Pro-Zeitplan nicht gespeichert: ' . $err ) );
		}

		// Inkrementelle Zeitplaene abschalten (wie Pro beim Aktivieren eines normalen Zeitplans).
		foreach ( (array) _get_cron_array() as $hooks ) {
			foreach ( (array) $hooks as $hook_name => $events ) {
				if ( preg_match( '#^wpvivid_incremental_#', (string) $hook_name ) ) {
					foreach ( (array) $events as $ev ) {
						wp_clear_scheduled_hook( $hook_name, (array) ( $ev['args'] ?? array() ) );
					}
				}
			}
		}
		update_option( 'wpvivid_enable_incremental_schedules', false, 'no' );

		wp_clear_scheduled_hook( $id, array( $id ) );
		$r = wp_schedule_event( $start_at, $freq, $id, array( $id ), true );
		if ( is_wp_error( $r ) ) {
			return array( 'ok' => false, 'error' => self::short_text( 'Cron (Pro): ' . $r->get_error_message() ) );
		}
		if ( (int) wp_next_scheduled( $id, array( $id ) ) !== $start_at ) {
			return array( 'ok' => false, 'error' => 'Cron-Eintrag fuer den Pro-Zeitplan fehlt.' );
		}
		return array( 'ok' => true, 'error' => null );
	}

	/** Stand unseres Pro-Zeitplans im selben Format wie schedule_state(). */
	private static function pro_schedule_state(): ?array {
		$all = get_option( 'wpvivid_schedule_addon_setting', array() );
		$all = is_array( $all ) ? $all : array();
		$sid = isset( $all[ self::PRO_SCHEDULE_ID ] ) ? self::PRO_SCHEDULE_ID : null;
		if ( null === $sid ) {
			// sonst den naechsten aktiven Pro-Plan mit Speicher-Ziel melden
			$best = null;
			foreach ( $all as $k => $sch ) {
				$n = is_array( $sch ) && 'Active' === ( $sch['status'] ?? '' ) && ! empty( $sch['backup']['remote'] ) ? wp_next_scheduled( (string) $k, array( (string) $k ) ) : false;
				if ( $n && ( null === $best || $n < $best ) ) {
					$best = $n;
					$sid  = (string) $k;
				}
			}
		}
		$s = null !== $sid ? ( $all[ $sid ] ?? null ) : null;
		if ( ! is_array( $s ) ) {
			return null;
		}
		$next = wp_next_scheduled( $sid, array( $sid ) );
		$back = is_array( $s['backup'] ?? null ) ? $s['backup'] : array();
		return array(
			'enabled'    => 'Active' === ( $s['status'] ?? '' ) && (bool) $next,
			'recurrence' => $s['type'] ?? null,
			'next_start' => $next ? gmdate( 'c', (int) $next ) : null,
			'remote'     => ! empty( $back['remote'] ),
			'local'      => ! empty( $back['local'] ),
			'type'       => $back['backup_files'] ?? null,
			'pro'        => true,
		);
	}

	/**
	 * Diagnose fuer das Cockpit: was steht wirklich in der Datenbank (ohne Cache)?
	 *
	 * @return array<string, mixed>
	 */
	private static function backup_diag(): array {
		global $wpdb;
		$read = static function ( string $name ) use ( $wpdb ) {
			$raw = $wpdb->get_var( $wpdb->prepare( "SELECT option_value FROM {$wpdb->options} WHERE option_name = %s", $name ) );
			return is_string( $raw ) ? maybe_unserialize( $raw ) : null;
		};
		$upload  = $read( 'wpvivid_upload_setting' );
		$names   = array();
		foreach ( (array) $upload as $id => $r ) {
			if ( is_array( $r ) && isset( $r['name'] ) ) {
				$names[] = $r['name'] . ' (' . ( $r['type'] ?? '?' ) . ')';
			}
		}
		$sched   = $read( 'wpvivid_schedule_setting' );
		$history = $read( 'wpvivid_user_history' );
		$hook    = defined( 'WPVIVID_MAIN_SCHEDULE_EVENT' ) ? WPVIVID_MAIN_SCHEDULE_EVENT : 'wpvivid_main_schedule_event';
		$next    = wp_next_scheduled( $hook );
		return array(
			'object_cache'    => (bool) wp_using_ext_object_cache(),
			'wp_cron_off'     => defined( 'DISABLE_WP_CRON' ) && DISABLE_WP_CRON,
			'db_remotes'      => $names,
			'db_selected'     => is_array( $history ) ? ( $history['remote_selected'] ?? null ) : null,
			'db_sched_remote' => is_array( $sched ) ? ! empty( $sched['backup']['remote'] ) : null,
			'db_sched_start'  => is_array( $sched ) && ! empty( $sched['start_time'] ) ? gmdate( 'c', (int) $sched['start_time'] ) : null,
			'cron_next'       => $next ? gmdate( 'c', (int) $next ) : null,
			'cron_schedule'   => wp_get_schedule( $hook ),
			'pro'             => self::pro_active(),
			'pro_incremental' => (bool) get_option( 'wpvivid_enable_incremental_schedules', false ),
			'pro_schedule'    => self::pro_active() ? self::pro_schedule_state() : null,
		);
	}

	/**
	 * Antwort für /backup-start: Zeitplan, Speicher und letztes Backup.
	 *
	 * @param array<string, mixed> $extra Zusätzliche Felder.
	 */
	private static function start_response( array $extra = array() ): WP_REST_Response {
		$remote = self::find_cockpit_remote();
		return new WP_REST_Response(
			array_merge(
				array(
					'success'         => true,
					'wpvivid'         => true,
					'wpvivid_version' => defined( 'WPVIVID_PLUGIN_VERSION' ) ? WPVIVID_PLUGIN_VERSION : null,
					'remote'          => $remote,
					'schedule'        => self::schedule_state(),
					'task'            => self::latest_backup_task(),
					'diag'            => self::backup_diag(),
				),
				$extra
			),
			200
		);
	}

	/**
	 * Zustand lesen: Zeitplan (an/aus, Rhythmus, Ziel), Speicher, letztes oder laufendes Backup.
	 */
	public static function get_backup_start(): WP_REST_Response {
		return self::guard_wpvivid(
			static function (): WP_REST_Response {
				if ( ! self::wpvivid_ready() ) {
					return new WP_REST_Response(
						array(
							'success' => false,
							'wpvivid' => false,
							'error'   => 'WPvivid nicht aktiv.',
						),
						200
					);
				}
				return self::start_response();
			}
		);
	}

	/**
	 * Backup (Dateien + Datenbank) jetzt starten, gespeichert nur auf dem Speicher „MediaBees Storage Box“.
	 *
	 * Arbeitet direkt mit WPvivids PHP-Klassen, nicht mit dessen Admin-Oberfläche (die auf manchen
	 * Websites ihr JavaScript nicht lädt). Die Aufgabe wird hier nur angelegt und per WP-Cron im
	 * Hintergrund gestartet, die Antwort kommt sofort.
	 *
	 * Body (alles optional): set_schedule (bool) schaltet zusätzlich den Zeitplan ein
	 * (wöchentlich, Dateien + Datenbank, nur Speicher), frequency (WPvivid-Rhythmus), start (bool, Standard true).
	 *
	 * @param WP_REST_Request $request Anfrage.
	 */
	public static function start_backup( WP_REST_Request $request ): WP_REST_Response {
		return self::guard_wpvivid( static fn(): WP_REST_Response => self::run_start_backup( $request ) );
	}

	/**
	 * Backup starten (ohne Absicherung, siehe start_backup()).
	 *
	 * @param WP_REST_Request $request Anfrage.
	 */
	private static function run_start_backup( WP_REST_Request $request ): WP_REST_Response {
		if ( ! self::wpvivid_ready() ) {
			return new WP_REST_Response(
				array(
					'success' => false,
					'wpvivid' => false,
					'error'   => 'WPvivid nicht installiert/aktiv.',
				),
				200
			);
		}
		global $wpvivid_plugin;
		if ( ! is_object( $wpvivid_plugin ) || ! class_exists( 'WPvivid_taskmanager' ) ) {
			return self::start_response(
				array(
					'success' => false,
					'error'   => 'WPvivid ist nicht vollständig geladen.',
				)
			);
		}

		$remote = self::find_cockpit_remote();
		if ( null === $remote ) {
			return self::start_response(
				array(
					'success'   => false,
					'no_remote' => true,
					'error'     => 'Kein Backup-Ziel „MediaBees Storage Box“ eingerichtet. Erst „Auf den Seiten einrichten“ ausführen.',
				)
			);
		}

		$body = self::body( $request );

		// Das Cockpit-Ziel als Standard setzen (sonst geht ein „nur Speicher“-Backup ins Leere).
		\WPvivid_Setting::update_user_history( 'remote_selected', array( $remote['id'] ) );

		$schedule_set = null;
		$schedule_err = null;
		if ( ! empty( $body['set_schedule'] ) ) {
			$freq = self::text( $body['frequency'] ?? 'wpvivid_weekly' );
			if ( ! in_array( $freq, array( 'wpvivid_12hours', 'wpvivid_daily', 'wpvivid_weekly', 'wpvivid_fortnightly', 'wpvivid_monthly' ), true ) ) {
				$freq = 'wpvivid_weekly';
			}
			$res          = \WPvivid_Schedule::set_schedule_ex(
				array(
					'enable'            => 1,
					'recurrence'        => $freq,
					'backup_type'       => 'files+db',
					'save_local_remote' => 'remote',
					'lock'              => 0,
				)
			);
			$schedule_set = is_array( $res ) && 'success' === ( $res['result'] ?? '' );
			$start_at     = isset( $body['start_at'] ) ? (int) $body['start_at'] : 0;
			// Mit WPvivid Pro loescht Pro den Free-Zeitplan sofort wieder (disable_original_schedule):
			// dort einen eigenen Pro-Zeitplan anlegen.
			$own          = self::pro_active() ? self::apply_pro_schedule( $freq, $start_at, $remote['id'] ) : self::apply_schedule( $freq, $start_at );
			$schedule_set = $own['ok'];
			$schedule_err = $own['error'];
		}

		if ( isset( $body['start'] ) && ! $body['start'] ) {
			return self::start_response( array( 'schedule_set' => $schedule_set, 'schedule_error' => $schedule_err ) );
		}

		if ( \WPvivid_taskmanager::is_tasks_backup_running() ) {
			return self::start_response(
				array(
					'success'      => false,
					'already'      => true,
					'schedule_set' => $schedule_set,
					'schedule_error' => $schedule_err,
					'error'        => 'Auf dieser Website läuft schon ein Backup.',
				)
			);
		}

		$options = array(
			'backup_files'   => 'files+db',
			'local'          => '0',
			'remote'         => '1',
			'remote_options' => array( $remote['id'] => \WPvivid_Setting::get_option( 'wpvivid_upload_setting' )[ $remote['id'] ] ),
			'ismerge'        => '1',
			'lock'           => '0',
			'type'           => 'Manual',
			'action'         => 'backup',
		);
		$engine = self::wpvivid_new_engine() ? '2' : '1';
		if ( '2' === $engine ) {
			// Neue Backup-Engine (WPvivid 0.9.1xx): so legt auch WPvivids Oberfläche Aufgaben an.
			$ret = ( new \WPvivid_Backup_Task_2() )->new_backup_task( $options, $wpvivid_plugin->backup2->get_backup_settings( $options ) );
		} else {
			$check = $wpvivid_plugin->check_backup_option( $options, 'Manual' );
			if ( ( $check['result'] ?? '' ) !== 'success' ) {
				return self::start_response(
					array(
						'success'      => false,
						'schedule_set' => $schedule_set,
						'schedule_error' => $schedule_err,
						'error'        => self::short_text( (string) ( $check['error'] ?? 'Backup-Einstellungen ungültig.' ) ),
					)
				);
			}
			$ret = $wpvivid_plugin->pre_backup( $options );
		}
		if ( ( $ret['result'] ?? '' ) !== 'success' || empty( $ret['task_id'] ) ) {
			return self::start_response(
				array(
					'success'      => false,
					'schedule_set' => $schedule_set,
					'schedule_error' => $schedule_err,
					'error'        => self::short_text( (string) ( $ret['error'] ?? 'Backup konnte nicht angelegt werden.' ) ),
				)
			);
		}

		$task_id = sanitize_key( (string) $ret['task_id'] );
		wp_schedule_single_event( time(), self::CRON_RUN_BACKUP, array( $task_id, $engine ) );
		if ( function_exists( 'spawn_cron' ) ) {
			spawn_cron();
		}

		return self::start_response(
			array(
				'success'      => true,
				'started'      => true,
				'task_id'      => $task_id,
				'engine'       => $engine,
				'schedule_set' => $schedule_set,
				'schedule_error' => $schedule_err,
			)
		);
	}

	/**
	 * Gibt es WPvivids neue Backup-Engine (Backup2 + Task_2)? Sie wird seit 0.9.1xx von der Oberfläche benutzt.
	 */
	private static function wpvivid_new_engine(): bool {
		global $wpvivid_plugin;
		return is_object( $wpvivid_plugin )
			&& isset( $wpvivid_plugin->backup2 )
			&& is_object( $wpvivid_plugin->backup2 )
			&& class_exists( 'WPvivid_Backup_Task_2' )
			&& method_exists( $wpvivid_plugin->backup2, 'backup' )
			&& method_exists( $wpvivid_plugin->backup2, 'upload' );
	}

	/**
	 * Führt das vorbereitete Backup aus (läuft im WP-Cron, nicht im REST-Aufruf).
	 *
	 * @param string $task_id WPvivid-Aufgabe.
	 * @param string $engine  '2' = neue Engine, sonst alte (Aufgaben aus 1.75.0 haben kein zweites Argument).
	 */
	public static function cron_run_backup( $task_id, $engine = '1' ): void {
		global $wpvivid_plugin;
		if ( ! self::wpvivid_ready() || ! is_object( $wpvivid_plugin ) || ! class_exists( 'WPvivid_taskmanager' ) ) {
			return;
		}
		$task_id = sanitize_key( (string) $task_id );
		$task    = \WPvivid_taskmanager::get_task( $task_id );
		if ( empty( $task ) ) {
			return;
		}
		try {
			if ( '2' === (string) $engine && self::wpvivid_new_engine() ) {
				self::run_backup_new_engine( $task_id );
				return;
			}
			if ( \WPvivid_taskmanager::is_tasks_backup_running() ) {
				return;
			}
			$wpvivid_plugin->update_last_backup_time( $task );
			$wpvivid_plugin->backup( $task_id ); // Endet mit die(), wie bei WPvivids eigenem Zeitplan.
		} catch ( \Throwable $e ) {
			// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
			error_log( 'MB AIO backup-start: ' . $e->getMessage() );
		}
	}

	/**
	 * Backup mit WPvivids neuer Engine ausführen (Ablauf wie WPvivids Oberfläche und Zeitplan:
	 * Dateien und Datenbank packen, danach zum Remote-Speicher hochladen).
	 *
	 * @param string $task_id WPvivid-Aufgabe.
	 */
	private static function run_backup_new_engine( string $task_id ): void {
		global $wpvivid_plugin;
		$b2 = $wpvivid_plugin->backup2;
		if ( $b2->is_tasks_backup_running( $task_id ) ) {
			return;
		}
		$b2->update_backup_task_status( $task_id, true, 'running' );
		$wpvivid_plugin->flush( $task_id, true );
		$b2->add_monitor_event( $task_id );
		$b2->task = new \WPvivid_Backup_Task_2( $task_id );
		$b2->task->set_memory_limit();
		$b2->task->set_time_limit();

		$wpvivid_plugin->wpvivid_log->OpenLogFile( $b2->task->task['options']['log_file_name'] );
		$wpvivid_plugin->wpvivid_log->WriteLog( 'Start backing up.', 'notice' );
		$wpvivid_plugin->wpvivid_log->WriteLogHander();

		if ( ! $b2->task->is_backup_finished() ) {
			$ret = $b2->backup();
			$b2->task->clear_cache();
			if ( 'success' !== ( $ret['result'] ?? '' ) ) {
				$wpvivid_plugin->wpvivid_log->WriteLog( 'Backup the file ends with an error ' . ( $ret['error'] ?? '' ), 'error' );
				$b2->task->update_backup_task_status( false, 'error', false, false, $ret['error'] ?? '' );
				do_action( 'wpvivid_handle_backup_2_failed', $task_id );
				$b2->clear_monitor_schedule( $task_id );
				return;
			}
		}

		if ( $b2->task->need_upload() ) {
			$ret = $b2->upload( $task_id );
			if ( defined( 'WPVIVID_SUCCESS' ) && WPVIVID_SUCCESS === ( $ret['result'] ?? '' ) ) {
				do_action( 'wpvivid_handle_backup_2_succeed', $task_id );
				$b2->update_backup_task_status( $task_id, false, 'completed' );
			} else {
				$wpvivid_plugin->wpvivid_log->WriteLog( 'Uploading the file ends with an error ' . ( $ret['error'] ?? '' ), 'error' );
				do_action( 'wpvivid_handle_backup_2_failed', $task_id );
			}
		} else {
			$wpvivid_plugin->wpvivid_log->WriteLog( 'Backup completed.', 'notice' );
			do_action( 'wpvivid_handle_backup_2_succeed', $task_id );
			$b2->update_backup_task_status( $task_id, false, 'completed' );
		}
		$b2->clear_monitor_schedule( $task_id );
	}

	/* ---------------------------------------------------------------------
	 * SEO-Tools
	 * ------------------------------------------------------------------- */

	/**
	 * Medien-Liste (Bilder, 50 pro Seite).
	 *
	 * @param WP_REST_Request $request Anfrage.
	 */
	public static function get_media( WP_REST_Request $request ): WP_REST_Response {
		$page  = max( 1, (int) $request->get_param( 'page' ) );
		$query = new WP_Query(
			array(
				'post_type'      => 'attachment',
				'post_mime_type' => 'image',
				'post_status'    => 'inherit',
				'posts_per_page' => 50,
				'paged'          => $page,
				'orderby'        => 'date',
				'order'          => 'DESC',
			)
		);

		$items = array();
		foreach ( $query->posts as $post ) {
			if ( ! $post instanceof WP_Post ) {
				continue;
			}
			$alt     = (string) get_post_meta( $post->ID, '_wp_attachment_image_alt', true );
			$file    = get_attached_file( $post->ID );
			$items[] = array(
				'id'          => $post->ID,
				'url'         => wp_get_attachment_url( $post->ID ),
				'thumb'       => wp_get_attachment_image_url( $post->ID, 'thumbnail' ) ?: wp_get_attachment_url( $post->ID ),
				'title'       => $post->post_title,
				'alt_text'    => $alt,
				'description' => $post->post_content,
				'filename'    => $file ? basename( $file ) : '',
				'missing_alt' => '' === $alt,
			);
		}

		return new WP_REST_Response(
			array(
				'success'     => true,
				'items'       => $items,
				'count'       => count( $items ),
				'missing_alt' => count( array_filter( array_column( $items, 'missing_alt' ) ) ),
				'total'       => (int) $query->found_posts,
			),
			200
		);
	}

	/**
	 * Seiten oder Beiträge mit SEO-Angaben (unser SEO-Modul, Yoast oder Rank Math).
	 *
	 * @param WP_REST_Request $request Anfrage.
	 */
	public static function get_pages( WP_REST_Request $request ): WP_REST_Response {
		$type  = in_array( $request->get_param( 'type' ), array( 'page', 'post' ), true ) ? (string) $request->get_param( 'type' ) : 'page';
		$query = new WP_Query(
			array(
				'post_type'      => $type,
				'post_status'    => 'publish',
				'posts_per_page' => 50,
				'orderby'        => 'modified',
				'order'          => 'DESC',
			)
		);

		$pages = array();
		foreach ( $query->posts as $post ) {
			if ( ! $post instanceof WP_Post ) {
				continue;
			}
			$values = array(
				'seo_title'     => '',
				'meta_desc'     => '',
				'focus_keyword' => '',
			);
			if ( Seo_Info::handles( $post ) ) {
				$values = Seo_Info::read( $post->ID );
			}
			$fallbacks = array(
				'seo_title'     => array( '_yoast_wpseo_title', 'rank_math_title' ),
				'meta_desc'     => array( '_yoast_wpseo_metadesc', 'rank_math_description' ),
				'focus_keyword' => array( '_yoast_wpseo_focuskw', 'rank_math_focus_keyword' ),
			);
			foreach ( $fallbacks as $field => $keys ) {
				foreach ( $keys as $key ) {
					if ( '' === $values[ $field ] ) {
						$values[ $field ] = (string) get_post_meta( $post->ID, $key, true );
					}
				}
			}

			$pages[] = array(
				'id'            => $post->ID,
				'title'         => get_the_title( $post ),
				'url'           => get_permalink( $post ),
				'seo_title'     => $values['seo_title'],
				'meta_desc'     => $values['meta_desc'],
				'focus_keyword' => $values['focus_keyword'],
				'has_seo'       => '' !== $values['meta_desc'],
			);
		}

		return new WP_REST_Response(
			array(
				'success'     => true,
				'pages'       => $pages,
				'count'       => count( $pages ),
				'missing_seo' => count( array_filter( $pages, static fn( $p ) => ! $p['has_seo'] ) ),
			),
			200
		);
	}

	/**
	 * Alt-Text, Titel und Beschreibung eines Bildes speichern.
	 *
	 * @param WP_REST_Request $request Anfrage.
	 */
	public static function update_media( WP_REST_Request $request ): WP_REST_Response {
		$body        = self::body( $request );
		$media_id    = absint( self::input( $body, $request, 'media_id' ) );
		$alt_text    = self::text( self::input( $body, $request, 'alt_text' ) );
		$title       = self::text( self::input( $body, $request, 'title' ) );
		$raw_desc    = self::input( $body, $request, 'description' );
		$description = is_scalar( $raw_desc ) ? wp_kses_post( (string) $raw_desc ) : '';

		if ( ! $media_id ) {
			return new WP_REST_Response( array( 'error' => 'media_id fehlt.' ), 400 );
		}
		$post = get_post( $media_id );
		if ( ! $post || 'attachment' !== $post->post_type ) {
			return new WP_REST_Response( array( 'error' => "Medium $media_id nicht gefunden." ), 404 );
		}

		// delete + add, damit der Wert auch bei Gleichheit neu gesetzt wird.
		delete_post_meta( $media_id, '_wp_attachment_image_alt' );
		add_post_meta( $media_id, '_wp_attachment_image_alt', wp_slash( $alt_text ), true );

		$update = array( 'ID' => $media_id );
		if ( '' !== $title ) {
			$update['post_title'] = $title;
		}
		if ( '' !== $description ) {
			$update['post_content'] = $description;
		}
		if ( count( $update ) > 1 ) {
			wp_update_post( wp_slash( $update ) );
		}

		$saved_alt = (string) get_post_meta( $media_id, '_wp_attachment_image_alt', true );
		return new WP_REST_Response(
			array(
				'success'   => true,
				'media_id'  => $media_id,
				'saved_alt' => $saved_alt,
				'match'     => $saved_alt === $alt_text,
			),
			200
		);
	}

	/**
	 * SEO-Titel, Beschreibung und Fokus-Keyword speichern.
	 * Unser SEO-Modul (falls eingeschaltet), sonst bzw. zusätzlich Yoast und Rank Math.
	 *
	 * @param WP_REST_Request $request Anfrage.
	 */
	public static function update_seo( WP_REST_Request $request ): WP_REST_Response {
		$body          = self::body( $request );
		$post_id       = absint( self::input( $body, $request, 'post_id' ) );
		$seo_title     = self::text( self::input( $body, $request, 'seo_title' ) );
		$meta_desc     = self::text( self::input( $body, $request, 'meta_desc' ) );
		$focus_keyword = self::text( self::input( $body, $request, 'focus_keyword' ) );

		if ( ! $post_id ) {
			return new WP_REST_Response( array( 'error' => 'post_id fehlt.' ), 400 );
		}
		$post = get_post( $post_id );
		if ( ! $post instanceof WP_Post ) {
			return new WP_REST_Response( array( 'error' => "Beitrag $post_id nicht gefunden." ), 404 );
		}

		$saved  = array();
		$mb     = Seo_Info::handles( $post );
		$verify = array();

		if ( $mb ) {
			$saved = Seo_Info::write( $post, $seo_title, $meta_desc, $focus_keyword );
			$read  = Seo_Info::read( $post_id );
			$verify = array(
				'title_check' => $read['seo_title'],
				'desc_check'  => $read['meta_desc'],
			);
		}

		// Yoast: wie im Einzel-Plugin – immer, wenn unser SEO-Modul die Seite nicht verwaltet,
		// sonst nur, wenn Yoast tatsächlich installiert ist.
		if ( ! $mb || defined( 'WPSEO_VERSION' ) ) {
			$yoast = array(
				'yoast_title' => array( '_yoast_wpseo_title', $seo_title ),
				'yoast_desc'  => array( '_yoast_wpseo_metadesc', $meta_desc ),
				'yoast_kw'    => array( '_yoast_wpseo_focuskw', $focus_keyword ),
			);
			foreach ( $yoast as $field => [ $key, $value ] ) {
				if ( '' === $value ) {
					continue;
				}
				delete_post_meta( $post_id, $key );
				$saved[ $field ] = false !== add_post_meta( $post_id, $key, wp_slash( $value ), true ) ? 'ok' : 'failed';
			}
			if ( ! $mb ) {
				$verify = array(
					'title_check' => (string) get_post_meta( $post_id, '_yoast_wpseo_title', true ),
					'desc_check'  => (string) get_post_meta( $post_id, '_yoast_wpseo_metadesc', true ),
				);
			}
		}

		// Gleiche Schlüssel wie bisher, falls das Cockpit sie auswertet.
		if ( $mb && ! defined( 'WPSEO_VERSION' ) ) {
			foreach ( array( 'mb_title' => 'yoast_title', 'mb_desc' => 'yoast_desc', 'mb_kw' => 'yoast_kw' ) as $from => $to ) {
				if ( isset( $saved[ $from ] ) ) {
					$saved[ $to ] = $saved[ $from ];
				}
			}
		}

		if ( defined( 'RANK_MATH_VERSION' ) ) {
			if ( '' !== $seo_title ) {
				update_post_meta( $post_id, 'rank_math_title', wp_slash( $seo_title ) );
			}
			if ( '' !== $meta_desc ) {
				update_post_meta( $post_id, 'rank_math_description', wp_slash( $meta_desc ) );
			}
			if ( '' !== $focus_keyword ) {
				update_post_meta( $post_id, 'rank_math_focus_keyword', wp_slash( $focus_keyword ) );
			}
		}

		$failed = array_keys( array_filter( $saved, static fn( $v ) => 'failed' === $v ) );
		return new WP_REST_Response(
			array(
				'success' => ! $failed,
				'post_id' => $post_id,
				'saved'   => $saved,
				'verify'  => $verify,
				'error'   => $failed ? 'Einige Felder konnten nicht gespeichert werden: ' . implode( ', ', $failed ) : null,
			),
			$failed ? 500 : 200
		);
	}

	/**
	 * Google-Search-Console: Bestätigungsdatei im Web-Root anlegen oder löschen.
	 * Erlaubt sind ausschließlich Dateien „google<hex>.html“ mit dem Google-Inhalt.
	 *
	 * @param WP_REST_Request $request Anfrage.
	 */
	public static function verify_file( WP_REST_Request $request ): WP_REST_Response {
		$body    = self::body( $request );
		$action  = self::text( $body['action'] ?? 'create' );
		$fname   = sanitize_file_name( self::text( $body['filename'] ?? '' ) );
		$content = is_scalar( $body['content'] ?? null ) ? (string) $body['content'] : '';

		if ( '' === $fname ) {
			return new WP_REST_Response(
				array(
					'success' => false,
					'error'   => 'filename fehlt.',
				),
				400
			);
		}
		if ( ! preg_match( '/^google[0-9a-f]+\.html$/i', $fname ) ) {
			return new WP_REST_Response(
				array(
					'success' => false,
					'error'   => 'Nur google<hex>.html erlaubt.',
				),
				400
			);
		}

		$path = trailingslashit( ABSPATH ) . $fname;

		if ( 'delete' === $action ) {
			if ( file_exists( $path ) ) {
				wp_delete_file( $path );
			}
			return new WP_REST_Response( array( 'success' => ! file_exists( $path ) ), 200 );
		}

		// Nur der von Google vorgegebene Inhalt – kein beliebiges HTML im Web-Root.
		if ( '' === trim( $content ) ) {
			$content = 'google-site-verification: ' . $fname;
		}
		if ( ! preg_match( '/^google-site-verification:\s*google[0-9a-f]+\.html\s*$/i', $content ) ) {
			return new WP_REST_Response(
				array(
					'success' => false,
					'error'   => 'Ungültiger Inhalt – erwartet wird „google-site-verification: google<hex>.html“.',
				),
				400
			);
		}

		$ok = false !== file_put_contents( $path, $content ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- Kleine Bestätigungsdatei im Web-Root.
		return new WP_REST_Response(
			array(
				'success' => $ok,
				'file'    => $ok ? $fname : null,
			),
			$ok ? 200 : 500
		);
	}

	/**
	 * Caches leeren und Sitemaps neu erzeugen lassen.
	 */
	public static function flush_sitemap(): WP_REST_Response {
		if ( function_exists( 'wp_cache_flush' ) ) {
			wp_cache_flush();
		}
		if ( function_exists( 'w3tc_flush_all' ) ) {
			w3tc_flush_all();
		}
		if ( function_exists( 'rocket_clean_domain' ) ) {
			rocket_clean_domain();
		}
		if ( class_exists( 'LiteSpeed_Cache_API' ) && method_exists( 'LiteSpeed_Cache_API', 'purge_all' ) ) {
			\LiteSpeed_Cache_API::purge_all();
		}
		if ( class_exists( 'WPSEO_Sitemaps' ) ) {
			do_action( 'wpseo_sitemap_index_links' ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Yoast-Hook.
		}
		if ( Seo_Info::mb_seo_active() && class_exists( \MediaBees\AIO\Modules\Seo\Llms_Txt::class ) ) {
			\MediaBees\AIO\Modules\Seo\Llms_Txt::clear_cache();
		}
		return new WP_REST_Response( array( 'success' => true ), 200 );
	}
}
