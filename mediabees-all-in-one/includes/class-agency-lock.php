<?php
/**
 * Agentur-Sperre: Nur das MediaBees-Konto darf das Plugin einstellen.
 *
 * Alle Plugin-Seiten, Aktionen und AJAX-Aufrufe prüfen die eigene Berechtigung
 * Admin_Dashboard::CAPABILITY („mbaio_manage“). Diese Klasse ordnet sie zu:
 *  - Sperre aus oder noch kein MediaBees-Konto vorhanden → jeder Administrator (manage_options).
 *  - Sperre aktiv → nur Administratoren, deren Benutzername in der Agentur-Liste steht.
 *
 * Zusätzlich, solange die Sperre aktiv ist, für alle anderen Benutzer:
 *  - kein „Deaktivieren“/„Löschen“ für MB All-In-One (Plugin-Liste, Sammelaktionen, REST-API),
 *  - keine Änderungen an den Plugin-Dateien über den Plugin-Datei-Editor,
 *  - das MediaBees-Konto lässt sich nicht bearbeiten, löschen oder herabstufen
 *    (sonst könnte man sein Passwort ändern und sich damit anmelden),
 *  - keine Plugin-Optionen über die WordPress-Seite „options.php“.
 *
 * Notschlüssel in der wp-config.php:
 *  - define( 'MBAIO_AGENCY_LOCK', false );          Sperre abschalten.
 *  - define( 'MBAIO_AGENCY_USERS', 'mediabees,…' ); Andere/zusätzliche Benutzernamen freischalten.
 *
 * Grenzen: Gegen einen Administrator, der es darauf anlegt (z. B. per Dateimanager-Plugin oder
 * FTP), schützt das nicht – es verhindert versehentliche Änderungen und Neugier.
 *
 * @package MediaBees\AIO
 */

namespace MediaBees\AIO;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Agentur-Sperre.
 */
final class Agency_Lock {

	/**
	 * Option: „off“ = von MediaBees ausgeschaltet. Fehlt sie, ist die Sperre an (Standard).
	 * Wird bewusst nicht exportiert: Auf jeder Website ist die Sperre von selbst an.
	 */
	public const OPTION = 'mbaio_agency_lock';

	/**
	 * Standard-Benutzername des MediaBees-Kontos.
	 */
	public const DEFAULT_USER = 'mediabees';

	/**
	 * Konstante zum Abschalten (wp-config.php).
	 */
	public const CONST_LOCK = 'MBAIO_AGENCY_LOCK';

	/**
	 * Konstante mit freigeschalteten Benutzernamen (wp-config.php).
	 */
	public const CONST_USERS = 'MBAIO_AGENCY_USERS';

	/**
	 * Zwischenspeicher: Gibt es ein freigeschaltetes Administratorkonto?
	 *
	 * @var bool|null
	 */
	private static ?bool $present = null;

	/**
	 * Hooks registrieren (früh, vor den Modulen).
	 */
	public static function register(): void {
		add_filter( 'map_meta_cap', array( self::class, 'map_meta_cap' ), 10, 4 );
		// Vorhandensein des Kontos neu ermitteln, wenn sich Benutzer ändern.
		foreach ( array( 'user_register', 'profile_update', 'deleted_user', 'set_user_role' ) as $hook ) {
			add_action( $hook, array( self::class, 'flush' ) );
		}

		if ( ! is_admin() ) {
			add_filter( 'rest_pre_dispatch', array( self::class, 'guard_rest' ), 10, 3 );
			return;
		}
		add_action( 'admin_init', array( self::class, 'guard_requests' ), 1 );
		add_filter( 'upgrader_source_selection', array( self::class, 'block_replace' ), 1, 4 );
		add_filter( 'plugin_action_links_' . plugin_basename( MBAIO_FILE ), array( self::class, 'action_links' ), 99 );
		add_filter( 'network_admin_plugin_action_links_' . plugin_basename( MBAIO_FILE ), array( self::class, 'action_links' ), 99 );
		add_action( 'admin_init', array( self::class, 'register_setting' ) );
	}

	/* ---------------------------------------------------------------------
	 * Zustand
	 * ------------------------------------------------------------------- */

	/**
	 * Freigeschaltete Benutzernamen (klein geschrieben).
	 *
	 * @return string[]
	 */
	public static function logins(): array {
		$raw = defined( self::CONST_USERS ) ? constant( self::CONST_USERS ) : self::DEFAULT_USER;
		if ( is_string( $raw ) ) {
			$raw = explode( ',', $raw );
		}
		$logins = array();
		foreach ( (array) $raw as $login ) {
			$login = is_string( $login ) ? strtolower( trim( $login ) ) : '';
			if ( '' !== $login ) {
				$logins[ $login ] = $login;
			}
		}
		return $logins ? array_values( $logins ) : array( self::DEFAULT_USER );
	}

	/**
	 * Per wp-config.php abgeschaltet?
	 */
	public static function disabled_by_constant(): bool {
		return defined( self::CONST_LOCK ) && ! constant( self::CONST_LOCK );
	}

	/**
	 * Schalter in den Einstellungen an? (Standard: an)
	 */
	public static function switched_on(): bool {
		return 'off' !== get_option( self::OPTION, 'on' );
	}

	/**
	 * Gibt es mindestens ein freigeschaltetes Konto mit Administratorrechten?
	 * Ohne ein solches Konto greift die Sperre nicht – sonst wäre das Plugin für niemanden erreichbar.
	 */
	public static function agency_present(): bool {
		if ( null === self::$present ) {
			self::$present = false;
			foreach ( self::logins() as $login ) {
				$user = get_user_by( 'login', $login );
				if ( $user && user_can( $user, 'manage_options' ) ) {
					self::$present = true;
					break;
				}
			}
		}
		return self::$present;
	}

	/**
	 * Zwischenspeicher leeren.
	 */
	public static function flush(): void {
		self::$present = null;
	}

	/**
	 * Greift die Sperre gerade?
	 */
	public static function active(): bool {
		return ! self::disabled_by_constant() && self::switched_on() && self::agency_present();
	}

	/**
	 * Zustand für die Anzeige: active | waiting | off | constant.
	 */
	public static function state(): string {
		if ( self::disabled_by_constant() ) {
			return 'constant';
		}
		if ( ! self::switched_on() ) {
			return 'off';
		}
		return self::agency_present() ? 'active' : 'waiting';
	}

	/**
	 * Ist der Benutzer ein freigeschaltetes MediaBees-Konto?
	 *
	 * @param int $user_id Benutzer-ID (0 = aktueller Benutzer).
	 */
	public static function is_agency_user( int $user_id = 0 ): bool {
		$user = $user_id > 0 ? get_userdata( $user_id ) : wp_get_current_user();
		if ( ! $user || ! $user->exists() ) {
			return false;
		}
		return in_array( strtolower( (string) $user->user_login ), self::logins(), true );
	}

	/**
	 * Wird der aktuelle Benutzer gerade durch die Sperre ausgeschlossen?
	 */
	public static function locks_out_current_user(): bool {
		return is_user_logged_in() && self::active() && ! self::is_agency_user();
	}

	/* ---------------------------------------------------------------------
	 * Berechtigungen
	 * ------------------------------------------------------------------- */

	/**
	 * Ordnet die Plugin-Berechtigung zu und schützt das MediaBees-Konto.
	 *
	 * @param string[] $caps    Benötigte Grundrechte.
	 * @param string   $cap     Geprüfte Berechtigung.
	 * @param int      $user_id Benutzer.
	 * @param mixed[]  $args    Zusätzliche Angaben (z. B. Ziel-Benutzer).
	 * @return string[]
	 */
	public static function map_meta_cap( $caps, $cap, $user_id, $args ): array {
		$caps    = is_array( $caps ) ? $caps : array();
		$user_id = (int) $user_id;

		if ( Admin_Dashboard::CAPABILITY === $cap ) {
			if ( self::active() && ! self::is_agency_user( $user_id ) ) {
				return array( 'do_not_allow' );
			}
			return array( 'manage_options' );
		}

		// Deaktivieren prüft WordPress überall (Plugin-Liste, AJAX, REST) über dieses Recht. Ein aktives
		// Plugin lässt sich nicht löschen – damit ist auch das Löschen gesperrt.
		if ( 'deactivate_plugin' === $cap && isset( $args[0] ) && plugin_basename( MBAIO_FILE ) === $args[0] && self::active() && ! self::is_agency_user( $user_id ) ) {
			return array( 'do_not_allow' );
		}

		if ( in_array( $cap, array( 'edit_user', 'delete_user', 'remove_user', 'promote_user' ), true ) ) {
			$target = isset( $args[0] ) ? (int) $args[0] : 0;
			if ( $target > 0 && $target !== $user_id && self::is_agency_user( $target ) && ! self::is_agency_user( $user_id ) && self::active() ) {
				$caps[] = 'do_not_allow';
			}
		}

		return $caps;
	}

	/* ---------------------------------------------------------------------
	 * Schutz für Plugin-Liste, Datei-Editor, options.php, REST-API
	 * ------------------------------------------------------------------- */

	/**
	 * Plugin-Formulare über options.php brauchen die Plugin-Berechtigung; gesperrte Benutzer
	 * dürfen MB All-In-One nicht deaktivieren, löschen oder seine Dateien bearbeiten.
	 */
	public static function guard_requests(): void {
		global $pagenow;

		// phpcs:disable WordPress.Security.NonceVerification -- Hier wird nur blockiert, nichts ausgeführt; die Nonces prüft WordPress selbst.
		$option_page = isset( $_POST['option_page'] ) && is_string( $_POST['option_page'] ) ? sanitize_key( wp_unslash( $_POST['option_page'] ) ) : '';
		if ( 0 === strpos( $option_page, 'mbaio_' ) ) {
			add_filter( 'option_page_capability_' . $option_page, static fn() => Admin_Dashboard::CAPABILITY );
		}

		if ( ! self::locks_out_current_user() ) {
			return;
		}

		$own = plugin_basename( MBAIO_FILE );
		$dir = dirname( $own ) . '/';

		if ( 'options.php' === $pagenow && 'options' === $option_page ) {
			$names = isset( $_POST['page_options'] ) && is_string( $_POST['page_options'] ) ? wp_unslash( $_POST['page_options'] ) : '';
			foreach ( preg_split( '/[\s,]+/', $names ) as $name ) {
				if ( self::protected_option( (string) $name ) ) {
					self::deny();
				}
			}
		}

		// Plugin-ZIP hochladen und „Ersetzen“: Das Hochladen selbst ist erlaubt, das Überschreiben
		// dieses Plugins wird in upgrader_source_selection verhindert (siehe block_replace()).

		if ( 'plugins.php' === $pagenow ) {
			$action = self::request_string( 'action' );
			if ( '' === $action || '-1' === $action ) {
				$action = self::request_string( 'action2' );
			}
			$plugin  = self::request_string( 'plugin' );
			$checked = isset( $_REQUEST['checked'] ) ? array_map( 'strval', (array) wp_unslash( $_REQUEST['checked'] ) ) : array();

			if ( in_array( $action, array( 'deactivate', 'delete' ), true ) && $own === $plugin ) {
				self::deny();
			}
			if ( in_array( $action, array( 'deactivate-selected', 'delete-selected' ), true ) && in_array( $own, $checked, true ) ) {
				self::deny();
			}
		}

		$editing = ( 'plugin-editor.php' === $pagenow )
			|| ( wp_doing_ajax() && 'edit-theme-plugin-file' === self::request_string( 'action' ) );
		if ( $editing && ( 0 === strpos( self::request_string( 'plugin' ), $dir ) || 0 === strpos( self::request_string( 'file' ), $dir ) ) ) {
			self::deny();
		}

		if ( wp_doing_ajax() && in_array( self::request_string( 'action' ), array( 'delete-plugin', 'deactivate-plugin' ), true ) && $own === self::request_string( 'plugin' ) ) {
			self::deny();
		}
		// phpcs:enable
	}

	/**
	 * REST-API: Deaktivieren oder Löschen des Plugins blockieren.
	 *
	 * @param mixed            $result  Bisheriges Ergebnis.
	 * @param \WP_REST_Server  $server  Server.
	 * @param \WP_REST_Request $request Anfrage.
	 * @return mixed
	 */
	public static function guard_rest( $result, $server, $request ) {
		if ( null !== $result || ! $request instanceof \WP_REST_Request ) {
			return $result;
		}
		// WordPress löst REST-Adressen ohne Rücksicht auf Groß- und Kleinschreibung auf.
		$own   = strtolower( (string) preg_replace( '/\.php$/', '', plugin_basename( MBAIO_FILE ) ) );
		$route = strtolower( (string) preg_replace( '#/+#', '/', untrailingslashit( (string) $request->get_route() ) ) );
		if ( '/wp/v2/plugins/' . $own !== $route || ! self::locks_out_current_user() ) {
			return $result;
		}
		$method = strtoupper( (string) $request->get_method() );
		$status = $request->get_param( 'status' );
		if ( 'DELETE' === $method || ( in_array( $method, array( 'POST', 'PUT', 'PATCH' ), true ) && null !== $status && 'active' !== $status ) ) {
			return new \WP_Error( 'mbaio_agency_lock', self::message(), array( 'status' => 403 ) );
		}
		return $result;
	}

	/**
	 * Plugin-Liste: „Deaktivieren“ und „Löschen“ für gesperrte Benutzer ausblenden.
	 *
	 * @param string[] $links Links.
	 * @return string[]
	 */
	public static function action_links( $links ): array {
		$links = is_array( $links ) ? $links : array();
		if ( self::locks_out_current_user() ) {
			unset( $links['deactivate'], $links['delete'] );
		}
		return $links;
	}

	/**
	 * Optionen, die gesperrte Benutzer auch über options.php nicht ändern dürfen:
	 * alles von MB All-In-One (mbaio_…, Connector mbc_…) und die Liste der aktiven Plugins.
	 *
	 * @param string $name Optionsname.
	 */
	public static function protected_option( string $name ): bool {
		$name = strtolower( trim( $name ) );
		if ( '' === $name ) {
			return false;
		}
		return 0 === strpos( $name, 'mbaio' )
			|| 0 === strpos( $name, 'mbc_' )
			|| in_array( $name, array( 'active_plugins', 'active_sitewide_plugins', 'recently_activated', 'uninstall_plugins' ), true );
	}

	/**
	 * Überschreiben dieses Plugins durch eine hochgeladene ZIP („Ersetzen“) für gesperrte Benutzer verhindern.
	 * Normale Updates aus dem MediaBees-Repository bleiben erlaubt.
	 *
	 * @param mixed $source        Entpackter Ordner.
	 * @param mixed $remote_source Temporärer Ordner.
	 * @param mixed $upgrader      Upgrader.
	 * @param mixed $hook_extra    Angaben zum Vorgang.
	 * @return mixed
	 */
	public static function block_replace( $source, $remote_source = '', $upgrader = null, $hook_extra = array() ) {
		if ( is_wp_error( $source ) || ! is_string( $source ) || ! self::locks_out_current_user() ) {
			return $source;
		}
		$extra = is_array( $hook_extra ) ? $hook_extra : array();
		if ( 'plugin' !== ( $extra['type'] ?? '' ) || 'install' !== ( $extra['action'] ?? '' ) ) {
			return $source;
		}
		$own = strtolower( dirname( plugin_basename( MBAIO_FILE ) ) );
		if ( strtolower( basename( untrailingslashit( $source ) ) ) === $own || is_file( trailingslashit( $source ) . basename( MBAIO_FILE ) ) ) {
			return new \WP_Error( 'mbaio_agency_lock', self::message() );
		}
		return $source;
	}

	/**
	 * Text für gesperrte Benutzer.
	 */
	public static function message(): string {
		return __( 'MB All-In-One wird von MediaBees betreut und kann nur von MediaBees eingestellt, deaktiviert oder gelöscht werden. Bitte wende dich an MediaBees.', 'mediabees-all-in-one' );
	}

	/**
	 * Abbrechen mit Hinweis.
	 */
	private static function deny(): void {
		wp_die( esc_html( self::message() ), esc_html__( 'Nicht erlaubt', 'mediabees-all-in-one' ), array( 'response' => 403, 'back_link' => true ) );
	}

	/**
	 * Wert aus $_REQUEST als Text.
	 *
	 * @param string $key Schlüssel.
	 */
	private static function request_string( string $key ): string {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Nur Lesen.
		return isset( $_REQUEST[ $key ] ) && is_string( $_REQUEST[ $key ] ) ? sanitize_text_field( wp_unslash( $_REQUEST[ $key ] ) ) : '';
	}

	/* ---------------------------------------------------------------------
	 * Einstellungen
	 * ------------------------------------------------------------------- */

	/**
	 * Schalter im Formular der Seite „Einstellungen“ (gespeichert über „Einstellungen speichern“).
	 */
	public static function register_setting(): void {
		register_setting(
			'mbaio_settings_group',
			self::OPTION,
			array(
				'type'              => 'string',
				'sanitize_callback' => array( self::class, 'sanitize' ),
				'show_in_rest'      => false,
			)
		);
	}

	/**
	 * Schalter bereinigen: angehakt = „on“, sonst „off“.
	 *
	 * @param mixed $value Rohwert.
	 */
	public static function sanitize( $value ): string {
		self::flush();
		return ( ! empty( $value ) && 'off' !== $value ) ? 'on' : 'off';
	}

	/**
	 * Karte „Agentur-Sperre“ auf der Seite Einstellungen (innerhalb des Einstellungsformulars).
	 */
	public static function render_card(): void {
		$state  = self::state();
		$logins = self::logins();
		$names  = '„' . implode( '“, „', $logins ) . '“';

		$status = array(
			/* translators: %s: Benutzername(n) */
			'active'   => array( 'success', sprintf( __( 'Aktiv: Nur %s sieht und ändert dieses Plugin. Andere Administratoren sehen es nicht und können es nicht deaktivieren oder löschen.', 'mediabees-all-in-one' ), $names ) ),
			/* translators: %s: Benutzername(n) */
			'waiting'  => array( 'warning', sprintf( __( 'Wartet: Es gibt noch kein Administratorkonto %s. Bis es angelegt ist, sehen alle Administratoren das Plugin. Danach greift die Sperre sofort.', 'mediabees-all-in-one' ), $names ) ),
			'off'      => array( 'warning', __( 'Ausgeschaltet: Alle Administratoren sehen und ändern das Plugin.', 'mediabees-all-in-one' ) ),
			/* translators: %s: Name der Konstante */
			'constant' => array( 'warning', sprintf( __( 'Über die wp-config.php abgeschaltet (%s). Alle Administratoren sehen und ändern das Plugin.', 'mediabees-all-in-one' ), self::CONST_LOCK ) ),
		);

		Admin_Ui::card_start( 'mbaio-agency', __( 'Agentur-Sperre', 'mediabees-all-in-one' ), __( 'Kunden sind oft selbst Administrator. Mit der Sperre sieht nur MediaBees die Einstellungen des Plugins; Funktionen für Redakteure wie die SEO-Box im Editor, den Lauftext-Text oder die Medienordner nutzen Kunden weiter wie bisher.', 'mediabees-all-in-one' ) );

		Admin_Ui::notice( $status[ $state ][0], $status[ $state ][1] );
		Admin_Ui::toggle(
			array(
				'id'          => 'mbaio-agency-lock',
				'name'        => self::OPTION,
				'value'       => 'on',
				'label'       => __( 'Nur MediaBees darf das Plugin einstellen', 'mediabees-all-in-one' ),
				/* translators: %s: Benutzername(n) */
				'description' => sprintf( __( 'Freigeschaltet: %s. Ist die Sperre aktiv, kann nur dieses Konto sie wieder ausschalten.', 'mediabees-all-in-one' ), $names ),
				'checked'     => self::switched_on(),
			)
		);
		Admin_Ui::card_end();
	}

	/**
	 * Option entfernen (Deinstallation).
	 */
	public static function uninstall(): void {
		delete_option( self::OPTION );
	}
}
