<?php
/**
 * Updates über GitHub: Das Plugin fragt die neueste Veröffentlichung (Release) im öffentlichen
 * Repository ab und bietet sie unter „Plugins“ als normales WordPress-Update an.
 *
 * Ablauf einer Veröffentlichung: Auf GitHub ein Release mit Tag „v1.41.0“ anlegen und die
 * Plugin-ZIP (mediabees-all-in-one-1.41.0.zip, Ordner „mediabees-all-in-one/“) als Datei anhängen.
 * Die automatische „Source code“-ZIP von GitHub wird nicht verwendet.
 *
 * Sicherheit: Es wird nur eine ZIP aus genau diesem Repository angenommen. Liefert GitHub eine
 * SHA-256-Prüfsumme, muss die heruntergeladene Datei dazu passen, und die ZIP muss den richtigen
 * Aufbau haben. Sonst bricht das Update ab und die installierte Version bleibt unverändert.
 *
 * @package MediaBees\AIO
 */

namespace MediaBees\AIO;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Update_Checker.
 */
final class Update_Checker {

	/**
	 * Repository (Besitzer/Name).
	 */
	public const REPO = 'MediaBees-Webdesign/MediaBees-All-In-One';

	/**
	 * Adresse des Repositorys (auch „Update URI“ im Plugin-Kopf).
	 */
	public const REPO_URL = 'https://github.com/' . self::REPO;

	/**
	 * Plugin-Slug (Ordnername).
	 */
	public const SLUG = 'mediabees-all-in-one';

	/**
	 * Zwischenspeicher der letzten Abfrage (Site-Transient).
	 */
	private const CACHE = 'mbaio_update_release';

	/**
	 * So lange gilt eine erfolgreiche Abfrage.
	 */
	private const TTL = 12 * HOUR_IN_SECONDS;

	/**
	 * So lange wird nach einem Fehler gewartet (GitHub erlaubt ohne Anmeldung 60 Abfragen pro Stunde und IP).
	 */
	private const ERROR_TTL = HOUR_IN_SECONDS;

	/**
	 * Aktion „Nach Updates suchen“.
	 */
	public const ACTION_CHECK = 'mbaio_check_updates';

	/**
	 * Hooks registrieren.
	 */
	public function register(): void {
		add_filter( 'update_plugins_github.com', array( $this, 'filter_update' ), 10, 3 );
		// Zusätzlich beim Speichern der Update-Liste eintragen: WordPress fragt „Update URI“-Plugins
		// nur ab, wenn wordpress.org erreichbar ist. So kommt das Update auch sonst an.
		add_filter( 'pre_set_site_transient_update_plugins', array( $this, 'inject' ) );
		add_filter( 'plugins_api', array( $this, 'plugin_info' ), 20, 3 );
		add_filter( 'upgrader_pre_download', array( $this, 'pre_download' ), 10, 4 );

		if ( is_admin() ) {
			add_filter( 'plugin_row_meta', array( $this, 'row_meta' ), 10, 3 );
			add_action( 'admin_post_' . self::ACTION_CHECK, array( $this, 'handle_check' ) );
			add_action( 'admin_notices', array( $this, 'check_notice' ) );
			add_action( 'network_admin_notices', array( $this, 'check_notice' ) );
			// „Erneut prüfen“ unter Dashboard → Aktualisierungen fragt auch GitHub neu.
			add_action( 'load-update-core.php', array( $this, 'maybe_force_check' ) );
		}
	}

	/**
	 * Plugin-Datei relativ zum Plugin-Ordner (z. B. mediabees-all-in-one/mediabees-all-in-one.php).
	 */
	public static function basename(): string {
		return plugin_basename( MBAIO_FILE );
	}

	/**
	 * Basis-Adresse der GitHub-API (für Tests per Filter änderbar).
	 */
	private static function api_url(): string {
		/**
		 * Adresse der Release-Abfrage.
		 *
		 * @param string $url Standard: GitHub-API, neuestes Release.
		 */
		return (string) apply_filters( 'mbaio_update_api_url', 'https://api.github.com/repos/' . self::REPO . '/releases/latest' );
	}

	/**
	 * Erlaubter Anfang der Download-Adresse.
	 */
	private static function download_prefix(): string {
		/**
		 * Erlaubter Anfang der Download-Adresse (für Tests per Filter änderbar).
		 *
		 * @param string $prefix Standard: Release-Downloads dieses Repositorys.
		 */
		return (string) apply_filters( 'mbaio_update_download_prefix', self::REPO_URL . '/releases/download/' );
	}

	/* ---------------------------------------------------------------------
	 * Abfrage bei GitHub
	 * ------------------------------------------------------------------- */

	/**
	 * Neueste Veröffentlichung (aus dem Zwischenspeicher oder frisch abgefragt).
	 *
	 * @param bool $force Zwischenspeicher übergehen.
	 * @return array{ok:bool, checked:int, error?:string, version?:string, package?:string, digest?:string, notes?:string, url?:string, published?:string}
	 */
	public static function release( bool $force = false ): array {
		if ( ! $force ) {
			$cached = get_site_transient( self::CACHE );
			if ( is_array( $cached ) && isset( $cached['ok'], $cached['checked'] ) ) {
				return $cached;
			}
		}

		$result = self::fetch();
		set_site_transient( self::CACHE, $result, $result['ok'] ? self::TTL : self::ERROR_TTL );
		return $result;
	}

	/**
	 * Zwischenspeicher ohne neue Abfrage (für die Anzeige).
	 *
	 * @return array<string, mixed>|null
	 */
	public static function cached(): ?array {
		$cached = get_site_transient( self::CACHE );
		return is_array( $cached ) && isset( $cached['ok'] ) ? $cached : null;
	}

	/**
	 * Fragt GitHub ab und prüft die Antwort.
	 *
	 * @return array<string, mixed>
	 */
	private static function fetch(): array {
		$now      = time();
		$response = wp_remote_get(
			self::api_url(),
			array(
				'timeout' => 10,
				'headers' => array(
					'Accept'               => 'application/vnd.github+json',
					'X-GitHub-Api-Version' => '2022-11-28',
					'User-Agent'           => 'MB-All-In-One/' . MBAIO_VERSION . '; ' . home_url( '/' ),
				),
			)
		);

		if ( is_wp_error( $response ) ) {
			return self::error( $now, sprintf( /* translators: %s: Fehlermeldung */ __( 'GitHub ist nicht erreichbar (%s).', 'mediabees-all-in-one' ), $response->get_error_message() ) );
		}

		$code = (int) wp_remote_retrieve_response_code( $response );
		if ( 404 === $code ) {
			return self::error( $now, __( 'Auf GitHub gibt es noch keine Veröffentlichung.', 'mediabees-all-in-one' ) );
		}
		if ( 403 === $code || 429 === $code ) {
			return self::error( $now, __( 'GitHub hat zu viele Abfragen von diesem Server gemeldet. Die nächste Prüfung folgt in einer Stunde.', 'mediabees-all-in-one' ) );
		}
		if ( 200 !== $code ) {
			/* translators: %d: HTTP-Statuscode */
			return self::error( $now, sprintf( __( 'GitHub antwortet mit Fehler %d.', 'mediabees-all-in-one' ), $code ) );
		}

		$data = json_decode( (string) wp_remote_retrieve_body( $response ), true );
		if ( ! is_array( $data ) ) {
			return self::error( $now, __( 'Die Antwort von GitHub ist ungültig.', 'mediabees-all-in-one' ) );
		}

		$tag = is_string( $data['tag_name'] ?? null ) ? $data['tag_name'] : '';
		if ( ! preg_match( '/^v?(\d+\.\d+\.\d+)$/', $tag, $m ) ) {
			/* translators: %s: Tag */
			return self::error( $now, sprintf( __( 'Die neueste Veröffentlichung hat keine gültige Versionsnummer („%s“, erwartet z. B. v1.41.0).', 'mediabees-all-in-one' ), $tag ) );
		}
		$version = $m[1];

		$asset = self::find_asset( (array) ( $data['assets'] ?? array() ), $version );
		if ( null === $asset ) {
			/* translators: %s: Version */
			return self::error( $now, sprintf( __( 'Bei Version %s ist keine Plugin-ZIP angehängt (mediabees-all-in-one-….zip).', 'mediabees-all-in-one' ), $version ), $version );
		}

		$url = is_string( $data['html_url'] ?? null ) ? esc_url_raw( $data['html_url'] ) : self::REPO_URL . '/releases';

		return array(
			'ok'        => true,
			'checked'   => $now,
			'version'   => $version,
			'package'   => $asset['url'],
			'digest'    => $asset['digest'],
			'notes'     => is_string( $data['body'] ?? null ) ? mb_substr( $data['body'], 0, 20000 ) : '',
			'url'       => $url,
			'published' => is_string( $data['published_at'] ?? null ) ? $data['published_at'] : '',
		);
	}

	/**
	 * Fehler-Ergebnis.
	 *
	 * @param int    $now     Zeitpunkt.
	 * @param string $message Meldung.
	 * @param string $version Gefundene Version (falls bekannt).
	 * @return array<string, mixed>
	 */
	private static function error( int $now, string $message, string $version = '' ): array {
		return array(
			'ok'      => false,
			'checked' => $now,
			'error'   => $message,
			'version' => $version,
		);
	}

	/**
	 * Passende Plugin-ZIP unter den angehängten Dateien.
	 *
	 * @param array<int, mixed> $assets  Dateien des Releases.
	 * @param string            $version Version laut Tag.
	 * @return array{url:string, digest:string}|null
	 */
	private static function find_asset( array $assets, string $version ): ?array {
		foreach ( $assets as $asset ) {
			if ( ! is_array( $asset ) ) {
				continue;
			}
			$name = is_string( $asset['name'] ?? null ) ? $asset['name'] : '';
			$url  = is_string( $asset['browser_download_url'] ?? null ) ? $asset['browser_download_url'] : '';
			if ( ! preg_match( '/^mediabees-all-in-one(?:-v?(\d+\.\d+\.\d+))?\.zip$/i', $name, $m ) ) {
				continue;
			}
			// Steht eine Version im Dateinamen, muss sie zum Tag passen.
			if ( ! empty( $m[1] ) && $m[1] !== $version ) {
				continue;
			}
			if ( ! self::is_allowed_package( $url ) ) {
				continue;
			}
			$digest = is_string( $asset['digest'] ?? null ) && preg_match( '/^sha256:([a-f0-9]{64})$/i', $asset['digest'], $d ) ? strtolower( $d[1] ) : '';
			return array(
				'url'    => $url,
				'digest' => $digest,
			);
		}
		return null;
	}

	/**
	 * Stammt die Adresse aus diesem Repository?
	 *
	 * @param string $url Adresse.
	 */
	private static function is_allowed_package( string $url ): bool {
		$prefix = self::download_prefix();
		return '' !== $url && 0 === strncasecmp( $url, $prefix, strlen( $prefix ) );
	}

	/**
	 * Installierte Version, frisch aus dem Kopf der Plugin-Datei gelesen.
	 *
	 * Nicht MBAIO_VERSION: Direkt nach einem Update lässt WordPress im selben Aufruf eine neue
	 * Update-Suche laufen. Dann ist noch der alte Code geladen, und die Konstante nennt die alte
	 * Version – das neue Update würde fälschlich weiter als „verfügbar“ gemeldet.
	 */
	public static function installed_version(): string {
		$data    = get_file_data( MBAIO_FILE, array( 'Version' => 'Version' ) );
		$version = trim( (string) ( $data['Version'] ?? '' ) );
		return preg_match( '/^\d+\.\d+\.\d+/', $version ) ? $version : MBAIO_VERSION;
	}

	/**
	 * Ist die Version auf GitHub neuer als die installierte?
	 *
	 * @param array<string, mixed> $release Ergebnis von release().
	 */
	public static function has_update( array $release ): bool {
		return ! empty( $release['ok'] ) && version_compare( (string) $release['version'], self::installed_version(), '>' );
	}

	/* ---------------------------------------------------------------------
	 * Anbindung an WordPress
	 * ------------------------------------------------------------------- */

	/**
	 * Update-Angaben für „Update URI: https://github.com/…“ (WordPress ab 5.8).
	 *
	 * @param array|false $update      Bisherige Angaben.
	 * @param array       $plugin_data Plugin-Kopf.
	 * @param string      $plugin_file Plugin-Datei.
	 * @return array|false
	 */
	public function filter_update( $update, $plugin_data, $plugin_file ) {
		if ( self::basename() !== $plugin_file ) {
			return $update;
		}
		$release = self::release();
		if ( empty( $release['ok'] ) ) {
			return $update;
		}
		return self::update_data( $release );
	}

	/**
	 * Trägt das Ergebnis beim Speichern der Update-Liste ein.
	 *
	 * @param mixed $transient Update-Liste von WordPress.
	 * @return mixed
	 */
	public function inject( $transient ) {
		if ( ! is_object( $transient ) || ! isset( $transient->last_checked ) ) {
			return $transient;
		}
		$release = self::release();
		if ( empty( $release['ok'] ) ) {
			return $transient;
		}
		return self::apply_release( $transient, $release );
	}

	/**
	 * Release in eine Update-Liste eintragen (als Update oder als „aktuell“).
	 *
	 * @param object               $list    Update-Liste.
	 * @param array<string, mixed> $release Ergebnis von release().
	 * @return object
	 */
	private static function apply_release( object $list, array $release ): object {
		$list->response  = isset( $list->response ) && is_array( $list->response ) ? $list->response : array();
		$list->no_update = isset( $list->no_update ) && is_array( $list->no_update ) ? $list->no_update : array();
		$file            = self::basename();
		$item            = (object) self::update_data( $release );

		unset( $list->response[ $file ], $list->no_update[ $file ] );
		if ( self::has_update( $release ) ) {
			$list->response[ $file ] = $item;
		} else {
			$list->no_update[ $file ] = $item;
		}
		return $list;
	}

	/**
	 * Angaben im Format von WordPress.
	 *
	 * @param array<string, mixed> $release Ergebnis von release().
	 * @return array<string, mixed>
	 */
	private static function update_data( array $release ): array {
		return array(
			'id'           => self::REPO_URL,
			'slug'         => self::SLUG,
			'plugin'       => self::basename(),
			'version'      => (string) $release['version'],
			'new_version'  => (string) $release['version'],
			'url'          => self::REPO_URL,
			'package'      => (string) $release['package'],
			'requires'     => MBAIO_MIN_WP,
			'requires_php' => MBAIO_MIN_PHP,
			'tested'       => self::tested_up_to(),
			'icons'        => self::icons(),
		);
	}

	/**
	 * Plugin-Logo für die Update-Seite (MediaBees-Favicon).
	 *
	 * @return array<string, string>
	 */
	public static function icons(): array {
		return array(
			'1x' => plugins_url( 'assets/icon-128x128.png', MBAIO_FILE ),
			'2x' => plugins_url( 'assets/icon-256x256.png', MBAIO_FILE ),
		);
	}

	/**
	 * „Getestet bis“ aus der readme.txt. Wartungsversionen derselben Hauptversion
	 * (z. B. 7.1.5 bei „Tested up to: 7.1“) gelten wie bei wordpress.org als getestet.
	 */
	public static function tested_up_to(): string {
		static $tested = null;
		if ( null === $tested ) {
			$data   = get_file_data( dirname( MBAIO_FILE ) . '/readme.txt', array( 'tested' => 'Tested up to' ) );
			$tested = preg_match( '/^\d+\.\d+(\.\d+)?$/', trim( (string) $data['tested'] ) ) ? trim( (string) $data['tested'] ) : '';
		}
		$wp = (string) get_bloginfo( 'version' );
		if ( '' !== $tested && 1 === substr_count( $tested, '.' ) && 0 === strpos( $wp . '.', $tested . '.' ) ) {
			return preg_replace( '/-.*$/', '', $wp );
		}
		return $tested;
	}

	/**
	 * Fenster „Details ansehen“ mit den Patchnotes.
	 *
	 * @param false|object|array $result Bisheriges Ergebnis.
	 * @param string             $action Aktion.
	 * @param object             $args   Parameter.
	 * @return false|object|array
	 */
	public function plugin_info( $result, $action, $args ) {
		if ( 'plugin_information' !== $action || ! is_object( $args ) || self::SLUG !== ( $args->slug ?? '' ) ) {
			return $result;
		}
		$release = self::release();
		$version = ! empty( $release['ok'] ) ? (string) $release['version'] : MBAIO_VERSION;
		$notes   = ! empty( $release['ok'] ) ? (string) $release['notes'] : '';
		$changes = '' !== trim( $notes ) ? Markdown::render( $notes, 'mbaio-release', 4 )['html'] : '';
		if ( '' === $changes ) {
			$entry   = Changelog::latest();
			$changes = (string) ( $entry['html'] ?? '' );
		}

		return (object) array(
			'name'          => 'MB All-In-One',
			'slug'          => self::SLUG,
			'version'       => $version,
			'author'        => '<a href="https://mediabees.de/">MediaBees</a>',
			'homepage'      => self::REPO_URL,
			'requires'      => MBAIO_MIN_WP,
			'requires_php'  => MBAIO_MIN_PHP,
			'tested'        => self::tested_up_to(),
			'icons'         => self::icons(),
			'last_updated'  => ! empty( $release['published'] ) ? (string) $release['published'] : '',
			'download_link' => ! empty( $release['ok'] ) ? (string) $release['package'] : '',
			'sections'      => array(
				'description' => '<p>' . esc_html__( 'Erweiterungen und Werkzeuge von MediaBees für diese Website. Bitte nicht deaktivieren oder löschen.', 'mediabees-all-in-one' ) . '</p>',
				/* translators: %s: Version */
				'changelog'   => '<h4>' . esc_html( sprintf( __( 'Version %s', 'mediabees-all-in-one' ), $version ) ) . '</h4>' . $changes,
			),
		);
	}

	/**
	 * Lädt die ZIP selbst herunter und prüft sie, bevor WordPress sie installiert.
	 *
	 * @param bool|string|\WP_Error $reply      Bisheriges Ergebnis.
	 * @param string                $package    Download-Adresse.
	 * @param object                $upgrader   Upgrader.
	 * @param array                 $hook_extra Zusatzangaben.
	 * @return bool|string|\WP_Error
	 */
	public function pre_download( $reply, $package, $upgrader = null, $hook_extra = array() ) {
		if ( false !== $reply ) {
			return $reply;
		}
		$package = (string) $package;
		$ours    = is_array( $hook_extra ) && self::basename() === ( $hook_extra['plugin'] ?? '' );
		$from_gh = self::is_allowed_package( $package );
		if ( ! $ours && ! $from_gh ) {
			return $reply; // Anderes Plugin, andere Quelle.
		}
		if ( $ours && ! $from_gh ) {
			// Ein Update dieses Plugins aus einer fremden Quelle (z. B. manipulierte Update-Angaben) wird nie installiert.
			// Ausnahme: Hochladen einer ZIP von Hand läuft nicht über diesen Weg.
			return new \WP_Error( 'mbaio_update_source', __( 'MB All-In-One: Das Update stammt nicht aus dem MediaBees-Repository und wurde abgebrochen.', 'mediabees-all-in-one' ) );
		}

		if ( ! function_exists( 'download_url' ) ) {
			require_once ABSPATH . 'wp-admin/includes/file.php';
		}
		$file = download_url( $package, 300 );
		if ( is_wp_error( $file ) ) {
			return $file;
		}

		$check = self::verify_file( $file, $package );
		if ( is_wp_error( $check ) ) {
			wp_delete_file( $file );
			return $check;
		}
		return $file;
	}

	/**
	 * Prüfsumme und Aufbau der ZIP.
	 *
	 * @param string $file    Heruntergeladene Datei.
	 * @param string $package Adresse.
	 * @return true|\WP_Error
	 */
	public static function verify_file( string $file, string $package ) {
		$release = self::cached();
		$digest  = is_array( $release ) && ( $release['package'] ?? '' ) === $package ? (string) ( $release['digest'] ?? '' ) : '';
		if ( '' === $digest ) {
			// Zwischenspeicher abgelaufen oder andere Datei: Angaben frisch von GitHub holen.
			$release = self::release( true );
			$digest  = ( $release['package'] ?? '' ) === $package ? (string) ( $release['digest'] ?? '' ) : '';
		}
		// Ohne Prüfsumme wird nicht installiert: Nur so ist sicher, dass die Datei unterwegs nicht verändert wurde.
		if ( '' === $digest ) {
			return new \WP_Error( 'mbaio_update_digest', __( 'MB All-In-One: GitHub hat für diese Update-Datei keine Prüfsumme geliefert. Das Update wurde zur Sicherheit abgebrochen. Bitte später erneut versuchen oder die ZIP von Hand hochladen.', 'mediabees-all-in-one' ) );
		}
		if ( ! hash_equals( $digest, (string) hash_file( 'sha256', $file ) ) ) {
			return new \WP_Error( 'mbaio_update_digest', __( 'MB All-In-One: Die heruntergeladene Datei passt nicht zur Prüfsumme auf GitHub. Das Update wurde abgebrochen.', 'mediabees-all-in-one' ) );
		}

		if ( class_exists( 'ZipArchive' ) ) {
			$zip = new \ZipArchive();
			if ( true !== $zip->open( $file ) ) {
				return new \WP_Error( 'mbaio_update_zip', __( 'MB All-In-One: Die Update-Datei ist keine gültige ZIP.', 'mediabees-all-in-one' ) );
			}
			$main = $zip->locateName( self::SLUG . '/mediabees-all-in-one.php' );
			$zip->close();
			if ( false === $main ) {
				return new \WP_Error( 'mbaio_update_layout', __( 'MB All-In-One: In der Update-ZIP fehlt der Ordner „mediabees-all-in-one“. Wurde auf GitHub die richtige ZIP angehängt?', 'mediabees-all-in-one' ) );
			}
		}
		return true;
	}

	/* ---------------------------------------------------------------------
	 * „Nach Updates suchen“
	 * ------------------------------------------------------------------- */

	/**
	 * Adresse für „Nach Updates suchen“.
	 *
	 * @param string $back Zurück zu: plugins oder settings.
	 */
	public static function check_url( string $back = 'plugins' ): string {
		return wp_nonce_url(
			add_query_arg(
				array(
					'action' => self::ACTION_CHECK,
					'back'   => $back,
				),
				admin_url( 'admin-post.php' )
			),
			self::ACTION_CHECK
		);
	}

	/**
	 * Link in der Plugin-Liste neben „Von MediaBees“ und „Plugin-Webseite aufrufen“.
	 *
	 * Sobald WordPress Update-Angaben kennt, ersetzt es „Plugin-Webseite aufrufen“ durch
	 * „Details ansehen“ – dann wird der Link zur Website hier wieder ergänzt.
	 *
	 * @param string[]             $meta        Links.
	 * @param string               $file        Plugin-Datei.
	 * @param array<string, mixed> $plugin_data Plugin-Angaben.
	 * @return string[]
	 */
	public function row_meta( $meta, $file, $plugin_data = array() ): array {
		$meta = is_array( $meta ) ? $meta : array();
		if ( self::basename() !== $file ) {
			return $meta;
		}
		if ( is_array( $plugin_data ) && isset( $plugin_data['slug'] ) && current_user_can( 'install_plugins' ) ) {
			$meta[] = '<a href="https://mediabees.de/" target="_blank" rel="noopener noreferrer">' . esc_html__( 'Plugin-Webseite aufrufen', 'mediabees-all-in-one' ) . '</a>';
		}
		if ( ! current_user_can( 'update_plugins' ) ) {
			return $meta;
		}
		$meta[] = '<a href="' . esc_url( self::check_url() ) . '">' . esc_html__( 'Nach Updates suchen', 'mediabees-all-in-one' ) . '</a>';
		return $meta;
	}

	/**
	 * Sofort bei GitHub nachfragen und das Ergebnis in die Update-Liste von WordPress eintragen.
	 */
	public function handle_check(): void {
		if ( ! current_user_can( 'update_plugins' ) ) {
			wp_die( esc_html__( 'Du hast keine Berechtigung für diese Aktion.', 'mediabees-all-in-one' ), 403 );
		}
		check_admin_referer( self::ACTION_CHECK );

		$release = self::release( true );
		self::store_in_wp( $release );

		set_transient( 'mbaio_update_check_' . get_current_user_id(), $release, 120 );

		$back = isset( $_GET['back'] ) ? sanitize_key( wp_unslash( $_GET['back'] ) ) : 'plugins';
		$url  = 'settings' === $back ? Admin_Dashboard::page_url( Admin_Dashboard::SETTINGS_SLUG ) : self_admin_url( 'plugins.php' );
		wp_safe_redirect( add_query_arg( 'mbaio-update-checked', '1', $url ) );
		exit;
	}

	/**
	 * Ergebnis direkt in die gespeicherte Update-Liste von WordPress schreiben
	 * (ohne alle anderen Plugins bei wordpress.org neu abzufragen).
	 *
	 * @param array<string, mixed> $release Ergebnis von release().
	 */
	private static function store_in_wp( array $release ): void {
		if ( empty( $release['ok'] ) ) {
			return;
		}
		$current = get_site_transient( 'update_plugins' );
		if ( ! is_object( $current ) ) {
			$current               = new \stdClass();
			$current->last_checked = 0;
		}
		// Speichern löst inject() aus; das trägt das frische Ergebnis aus dem Zwischenspeicher ein.
		set_site_transient( 'update_plugins', self::apply_release( $current, $release ) );
	}

	/**
	 * Meldung nach „Nach Updates suchen“.
	 */
	public function check_notice(): void {
		if ( ! isset( $_GET['mbaio-update-checked'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Nur Anzeige.
			return;
		}
		$key     = 'mbaio_update_check_' . get_current_user_id();
		$release = get_transient( $key );
		if ( ! is_array( $release ) ) {
			return;
		}
		delete_transient( $key );

		if ( empty( $release['ok'] ) ) {
			$type    = 'error';
			$message = __( 'MB All-In-One: Die Suche nach Updates hat nicht geklappt.', 'mediabees-all-in-one' ) . ' ' . (string) ( $release['error'] ?? '' );
		} elseif ( self::has_update( $release ) ) {
			$type = 'warning';
			/* translators: 1: neue Version, 2: installierte Version */
			$message = sprintf( __( 'MB All-In-One: Version %1$s ist verfügbar (installiert: %2$s). Du kannst sie jetzt in der Plugin-Liste aktualisieren.', 'mediabees-all-in-one' ), (string) $release['version'], self::installed_version() );
		} else {
			$type = 'success';
			/* translators: %s: Version */
			$message = sprintf( __( 'MB All-In-One ist auf dem neuesten Stand (Version %s).', 'mediabees-all-in-one' ), self::installed_version() );
		}
		printf( '<div class="notice notice-%1$s is-dismissible"><p>%2$s</p></div>', esc_attr( $type ), esc_html( $message ) );
	}

	/**
	 * „Erneut prüfen“ unter Dashboard → Aktualisierungen: auch GitHub neu fragen.
	 */
	public function maybe_force_check(): void {
		if ( isset( $_GET['force-check'] ) && current_user_can( 'update_plugins' ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- WordPress prüft selbst; hier wird nur der Zwischenspeicher geleert.
			delete_site_transient( self::CACHE );
		}
	}

	/* ---------------------------------------------------------------------
	 * Karte „Updates“ auf der Einstellungsseite
	 * ------------------------------------------------------------------- */

	/**
	 * Karte ausgeben.
	 */
	public static function render_card(): void {
		$release = self::cached();
		Admin_Ui::card_start(
			'mbaio-updates',
			__( 'Updates', 'mediabees-all-in-one' ),
			__( 'Neue Versionen kommen aus dem GitHub-Repository von MediaBees und erscheinen wie gewohnt unter „Plugins“, auch für automatische Updates. Die Website fragt alle 12 Stunden nach.', 'mediabees-all-in-one' )
		);
		?>
		<div class="mbaio-setting">
			<div class="mbaio-setting__text">
				<h3 class="mbaio-setting__label"><?php esc_html_e( 'Versionsstand', 'mediabees-all-in-one' ); ?></h3>
				<p class="mbaio-setting__desc">
					<?php
					/* translators: %s: Version */
					echo esc_html( sprintf( __( 'Installiert: %s', 'mediabees-all-in-one' ), self::installed_version() ) );
					echo ' · ';
					if ( null === $release ) {
						esc_html_e( 'Noch nicht bei GitHub nachgefragt.', 'mediabees-all-in-one' );
					} elseif ( empty( $release['ok'] ) ) {
						echo esc_html( (string) ( $release['error'] ?? '' ) );
					} elseif ( self::has_update( $release ) ) {
						/* translators: %s: Version */
						echo esc_html( sprintf( __( 'Neu verfügbar: %s', 'mediabees-all-in-one' ), (string) $release['version'] ) );
					} else {
						esc_html_e( 'Das ist die neueste Version.', 'mediabees-all-in-one' );
					}
					if ( null !== $release ) {
						echo ' · ';
						/* translators: %s: Datum und Uhrzeit */
						echo esc_html( sprintf( __( 'Zuletzt geprüft: %s', 'mediabees-all-in-one' ), wp_date( 'd.m.Y, H:i', (int) $release['checked'] ) ) );
					}
					?>
				</p>
			</div>
			<div class="mbaio-update-actions">
				<?php if ( current_user_can( 'update_plugins' ) ) : ?>
					<a class="button mbaio-button" href="<?php echo esc_url( self::check_url( 'settings' ) ); ?>"><?php esc_html_e( 'Nach Updates suchen', 'mediabees-all-in-one' ); ?></a>
				<?php endif; ?>
				<a class="mbaio-link" href="<?php echo esc_url( self::REPO_URL . '/releases' ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Alle Versionen auf GitHub', 'mediabees-all-in-one' ); ?><span class="screen-reader-text"> <?php esc_html_e( '(öffnet in neuem Tab)', 'mediabees-all-in-one' ); ?></span></a>
			</div>
		</div>
		<?php
		Admin_Ui::card_end();
	}
}
