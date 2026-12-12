<?php
/**
 * Sicherheitsnetz für die Module.
 *
 * - Stürzt ein Modul ab (beim Start oder später in einem seiner Hooks), wird nur dieses Modul
 *   ausgeschaltet. Die übrigen Module laufen weiter; im Backend erscheint ein Hinweis mit
 *   „Wieder einschalten“.
 * - Notschalter in der wp-config.php, wenn das Backend nicht erreichbar ist:
 *   define( 'MBAIO_DISABLE_MODULES', 'seo,redirects' );
 *
 * @package MediaBees\AIO
 */

namespace MediaBees\AIO;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Modul-Absicherung.
 */
final class Module_Guard {

	/**
	 * Option mit den abgestürzten Modulen (ID => Angaben).
	 */
	public const OPTION = 'mbaio_module_crashes';

	/**
	 * Name der Konstante für den Notschalter.
	 */
	public const CONSTANT = 'MBAIO_DISABLE_MODULES';

	/**
	 * admin-post-Aktionen.
	 */
	public const ACTION_REENABLE = 'mbaio_module_reenable';
	public const ACTION_DISMISS  = 'mbaio_module_crash_dismiss';

	/**
	 * Schutzmodule: werden nur bei einem Fehler beim Start abgeschaltet.
	 */
	private const PROTECTIVE = array( 'security', 'spam-protection' );

	/**
	 * Fehlerarten, die eine Seite abbrechen.
	 */
	private const FATAL = array( E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR, E_USER_ERROR, E_RECOVERABLE_ERROR );

	/**
	 * Höchstlänge der gespeicherten Fehlermeldung.
	 */
	private const MAX_MESSAGE = 400;

	/**
	 * Schon behandelt (nicht doppelt speichern)?
	 *
	 * @var bool
	 */
	private static bool $handled = false;

	/* ---------------------------------------------------------------------
	 * Notschalter
	 * ------------------------------------------------------------------- */

	/**
	 * Per wp-config.php abgeschaltete Module.
	 *
	 * @return string[]
	 */
	public static function forced_off(): array {
		if ( ! defined( self::CONSTANT ) ) {
			return array();
		}
		$raw   = constant( self::CONSTANT );
		$parts = is_array( $raw ) ? $raw : explode( ',', (string) $raw );
		$ids   = array();
		foreach ( $parts as $part ) {
			$id = sanitize_key( trim( (string) $part ) );
			if ( '' !== $id ) {
				$ids[ $id ] = $id;
			}
		}
		return array_values( array_intersect( array_keys( Module_Registry::module_classes() ), $ids ) );
	}

	/**
	 * Ist das Modul per Notschalter aus?
	 *
	 * @param string $id Modul-ID.
	 */
	public static function is_forced_off( string $id ): bool {
		return in_array( $id, self::forced_off(), true );
	}

	/* ---------------------------------------------------------------------
	 * Abstürze erkennen
	 * ------------------------------------------------------------------- */

	/**
	 * Fehlerbehandlung einrichten (so früh wie möglich).
	 */
	public static function register(): void {
		// WordPress meldet schwere Fehler über diesen Filter, bevor es „Kritischer Fehler“ zeigt.
		add_filter( 'wp_should_handle_php_error', array( self::class, 'on_wp_fatal' ), 1, 2 );
		// Falls die Fehlerbehandlung von WordPress abgeschaltet ist.
		register_shutdown_function( array( self::class, 'on_shutdown' ) );
	}

	/**
	 * Schwerer Fehler, von WordPress gemeldet.
	 *
	 * @param mixed $should_handle Bisheriger Wert.
	 * @param mixed $error         Fehler aus error_get_last().
	 * @return mixed
	 */
	public static function on_wp_fatal( $should_handle, $error ) {
		if ( is_array( $error ) ) {
			self::handle_error( $error );
		}
		return $should_handle;
	}

	/**
	 * Ende des Aufrufs: schweren Fehler prüfen.
	 */
	public static function on_shutdown(): void {
		$error = error_get_last();
		if ( is_array( $error ) ) {
			self::handle_error( $error );
		}
	}

	/**
	 * Fehler einem Modul zuordnen und dieses ausschalten.
	 *
	 * @param array<string, mixed> $error Fehler.
	 */
	private static function handle_error( array $error ): void {
		if ( self::$handled || ! in_array( (int) ( $error['type'] ?? 0 ), self::FATAL, true ) ) {
			return;
		}
		// Zeit- und Speicherlimit sagen nichts über einen Fehler im Modul (Server ausgelastet,
		// große Anfrage) – deshalb wird dafür nichts ausgeschaltet.
		if ( preg_match( '/Maximum execution time|Allowed memory size|Out of memory/i', (string) ( $error['message'] ?? '' ) ) ) {
			return;
		}
		$id = self::module_for_error( (string) ( $error['file'] ?? '' ), (string) ( $error['message'] ?? '' ) );
		if ( null === $id ) {
			return;
		}
		// Schutzmodule werden nur bei einem Fehler beim Start abgeschaltet (boot_failed), nicht wegen
		// eines Fehlers in einer einzelnen Anfrage – sonst könnte der Schutz unbemerkt ausgehen.
		// Für solche Fehler greift der Wiederherstellungsmodus von WordPress.
		if ( in_array( $id, self::PROTECTIVE, true ) ) {
			return;
		}
		self::$handled = true;
		self::record( $id, (string) ( $error['message'] ?? '' ), (string) ( $error['file'] ?? '' ), (int) ( $error['line'] ?? 0 ) );
	}

	/**
	 * Absturz beim Start eines Moduls (vom Registry abgefangen).
	 *
	 * @param string     $id Modul-ID.
	 * @param \Throwable $e  Fehler.
	 */
	public static function boot_failed( string $id, \Throwable $e ): void {
		self::record( $id, $e->getMessage(), $e->getFile(), $e->getLine() );
	}

	/**
	 * Zu welchem Modul gehört die Datei bzw. die Fehlermeldung (Stack-Trace)?
	 *
	 * @param string $file    Datei.
	 * @param string $message Meldung.
	 */
	public static function module_for_error( string $file, string $message ): ?string {
		$base  = wp_normalize_path( MBAIO_PATH . 'modules/' );
		$file  = wp_normalize_path( $file );
		$found = null;
		if ( 0 === strpos( $file, $base ) ) {
			$found = strtok( substr( $file, strlen( $base ) ), '/' );
		} else {
			// Fehler in fremdem Code, aber von einem Modul aufgerufen: erster Modulpfad im Stack-Trace.
			$pos = strpos( wp_normalize_path( $message ), $base );
			if ( false !== $pos ) {
				$found = strtok( substr( wp_normalize_path( $message ), $pos + strlen( $base ) ), '/' );
			}
		}
		if ( ! is_string( $found ) || '' === $found ) {
			return null;
		}
		foreach ( Module_Registry::module_classes() as $id => $class ) {
			if ( self::dir_of( $class ) === $found ) {
				return $id;
			}
		}
		return null;
	}

	/**
	 * Ordner eines Moduls (wie im Autoloader).
	 *
	 * @param string $class Klassenname.
	 */
	private static function dir_of( string $class ): string {
		$parts = explode( '\\', $class );
		return isset( $parts[3] ) ? strtolower( str_replace( '_', '-', $parts[3] ) ) : '';
	}

	/**
	 * Absturz speichern und das Modul ausschalten (ohne dessen Code noch einmal aufzurufen).
	 *
	 * @param string $id      Modul-ID.
	 * @param string $message Meldung.
	 * @param string $file    Datei.
	 * @param int    $line    Zeile.
	 */
	public static function record( string $id, string $message, string $file, int $line ): void {
		// Während eines Updates passen geladener Code und Dateien nicht zusammen (z. B. fehlt eine
		// Datei, die es in der neuen Version nicht mehr gibt). Das ist kein Fehler im Modul.
		if ( self::updating() ) {
			return;
		}
		// Pfade kürzen (Plugin-Ordner bzw. WordPress-Ordner weglassen).
		$strip   = array( trailingslashit( wp_normalize_path( dirname( MBAIO_PATH ) ) ), wp_normalize_path( ABSPATH ), ABSPATH );
		$message = (string) strtok( $message, "\n" );
		$message = str_replace( $strip, '', wp_normalize_path( $message ) );
		$file    = str_replace( $strip, '', wp_normalize_path( $file ) );

		$crashes        = self::crashes();
		$crashes[ $id ] = array(
			'message' => function_exists( 'mb_substr' ) ? mb_substr( $message, 0, self::MAX_MESSAGE ) : substr( $message, 0, self::MAX_MESSAGE ),
			'file'    => $file,
			'line'    => $line,
			'time'    => time(),
			'version' => MBAIO_VERSION,
		);
		update_option( self::OPTION, $crashes );
		Plugin::instance()->registry()->disable_silently( $id );
		do_action( 'mbaio_module_crashed', $id, $crashes[ $id ] );
	}

	/**
	 * Läuft gerade ein Update? Erkennbar am Wartungsmodus von WordPress oder daran, dass die
	 * Plugin-Datei auf der Festplatte fehlt bzw. eine andere Version hat als der geladene Code.
	 */
	public static function updating(): bool {
		if ( file_exists( ABSPATH . '.maintenance' ) ) {
			return true;
		}
		clearstatcache( true, MBAIO_FILE );
		if ( ! is_readable( MBAIO_FILE ) ) {
			return true;
		}
		$head = file_get_contents( MBAIO_FILE, false, null, 0, 4096 ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Eigene, lokale Datei.
		if ( ! is_string( $head ) || ! preg_match( '/^[ \t\/*#@]*Version:\s*([0-9][0-9A-Za-z.\-]*)/mi', $head, $m ) ) {
			return true;
		}
		return trim( $m[1] ) !== MBAIO_VERSION;
	}

	/**
	 * Nach einem Update: Module wieder einschalten, die nur wegen des Updates ausgegangen sind
	 * (fehlende Klasse oder Datei, gemeldet von einer älteren Version).
	 */
	public static function heal_after_update(): void {
		$crashes = self::crashes();
		if ( ! $crashes ) {
			return;
		}
		$registry = Plugin::instance()->registry();
		foreach ( $crashes as $id => $crash ) {
			if ( '' === $crash['version'] || $crash['version'] === MBAIO_VERSION || self::is_forced_off( $id ) ) {
				continue;
			}
			if ( ! preg_match( '/(Class|Interface|Trait|Enum) "?[^"]*"? not found|Failed opening required|Failed to open stream|No such file or directory/i', $crash['message'] ) ) {
				continue;
			}
			self::clear( $id );
			$registry->set_enabled( $id, true );
		}
	}

	/**
	 * Gespeicherte Abstürze.
	 *
	 * @return array<string, array{message:string, file:string, line:int, time:int, version:string}>
	 */
	public static function crashes(): array {
		$value = get_option( self::OPTION, array() );
		if ( ! is_array( $value ) ) {
			return array();
		}
		$known = Module_Registry::module_classes();
		$out   = array();
		foreach ( $value as $id => $row ) {
			if ( is_string( $id ) && isset( $known[ $id ] ) && is_array( $row ) ) {
				$out[ $id ] = array(
					'message' => (string) ( $row['message'] ?? '' ),
					'file'    => (string) ( $row['file'] ?? '' ),
					'line'    => (int) ( $row['line'] ?? 0 ),
					'time'    => (int) ( $row['time'] ?? 0 ),
					'version' => (string) ( $row['version'] ?? '' ),
				);
			}
		}
		return $out;
	}

	/**
	 * Eintrag entfernen.
	 *
	 * @param string $id Modul-ID.
	 */
	public static function clear( string $id ): void {
		$crashes = self::crashes();
		if ( isset( $crashes[ $id ] ) ) {
			unset( $crashes[ $id ] );
			if ( $crashes ) {
				update_option( self::OPTION, $crashes );
			} else {
				delete_option( self::OPTION );
			}
		}
	}

	/**
	 * Kurzer Stand für das Cockpit (Connector).
	 *
	 * @return array{crashed: array<string, array{message:string, time:int, version:string}>, forced_off: string[]}
	 */
	public static function report(): array {
		$crashed = array();
		foreach ( self::crashes() as $id => $crash ) {
			$crashed[ $id ] = array(
				'message' => $crash['message'],
				'time'    => $crash['time'],
				'version' => $crash['version'],
			);
		}
		return array(
			'crashed'    => $crashed,
			'forced_off' => self::forced_off(),
		);
	}

	/* ---------------------------------------------------------------------
	 * Backend
	 * ------------------------------------------------------------------- */

	/**
	 * Hinweise und Aktionen im Backend.
	 */
	public static function register_admin(): void {
		add_action( 'admin_notices', array( self::class, 'admin_notices' ) );
		add_action( 'admin_post_' . self::ACTION_REENABLE, array( self::class, 'handle_reenable' ) );
		add_action( 'admin_post_' . self::ACTION_DISMISS, array( self::class, 'handle_dismiss' ) );
	}

	/**
	 * Hinweise: abgestürzte Module und Notschalter.
	 */
	public static function admin_notices(): void {
		if ( ! current_user_can( Admin_Dashboard::CAPABILITY ) ) {
			return;
		}
		$registry = Plugin::instance()->registry();

		foreach ( self::crashes() as $id => $crash ) {
			$module = $registry->get( $id );
			if ( ! $module ) {
				continue;
			}
			?>
			<div class="notice notice-error mbaio-crash-notice" data-module="<?php echo esc_attr( $id ); ?>">
				<p>
					<strong>
						<?php
						/* translators: %s: Modulname */
						echo esc_html( sprintf( __( 'MB All-In-One: Das Modul „%s“ wurde nach einem Fehler automatisch ausgeschaltet.', 'mediabees-all-in-one' ), $module->name() ) );
						?>
					</strong>
					<?php esc_html_e( 'Alle anderen Module laufen weiter. Bitte das Modul erst wieder einschalten, wenn die Ursache behoben ist (z. B. nach einem Update).', 'mediabees-all-in-one' ); ?>
				</p>
				<p>
					<?php
					/* translators: 1: Datum, 2: Plugin-Version */
					echo esc_html( sprintf( __( 'Am %1$s mit Version %2$s:', 'mediabees-all-in-one' ), wp_date( 'd.m.Y, H:i', $crash['time'] ), $crash['version'] ) );
					?>
					<code><?php echo esc_html( $crash['message'] . ( '' !== $crash['file'] && false === strpos( $crash['message'], $crash['file'] ) ? ' (' . $crash['file'] . ':' . $crash['line'] . ')' : '' ) ); ?></code>
				</p>
				<div style="display:flex;flex-wrap:wrap;gap:8px;margin:0 0 10px">
					<?php if ( ! self::is_forced_off( $id ) ) : ?>
						<?php self::action_button( self::ACTION_REENABLE, $id, __( 'Wieder einschalten', 'mediabees-all-in-one' ), true ); ?>
					<?php endif; ?>
					<?php self::action_button( self::ACTION_DISMISS, $id, __( 'Hinweis ausblenden (Modul bleibt aus)', 'mediabees-all-in-one' ), false ); ?>
				</div>
			</div>
			<?php
		}

		$forced = self::forced_off();
		if ( $forced ) {
			$names = array();
			foreach ( $forced as $id ) {
				$module  = $registry->get( $id );
				$names[] = $module ? $module->name() : $id;
			}
			?>
			<div class="notice notice-warning mbaio-forced-notice">
				<p>
					<strong><?php esc_html_e( 'MB All-In-One: Notschalter aktiv.', 'mediabees-all-in-one' ); ?></strong>
					<?php
					/* translators: 1: Liste der Module, 2: Name der Konstante */
					echo esc_html( sprintf( __( 'Diese Module sind über die wp-config.php abgeschaltet: %1$s. Zum Wiedereinschalten den Eintrag „%2$s“ dort entfernen.', 'mediabees-all-in-one' ), implode( ', ', $names ), self::CONSTANT ) );
					?>
				</p>
			</div>
			<?php
		}
	}

	/**
	 * Kleines Formular mit Button.
	 *
	 * @param string $action  Aktion.
	 * @param string $id      Modul-ID.
	 * @param string $label   Beschriftung.
	 * @param bool   $primary Hauptbutton?
	 */
	private static function action_button( string $action, string $id, string $label, bool $primary ): void {
		?>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="margin:0">
			<input type="hidden" name="action" value="<?php echo esc_attr( $action ); ?>" />
			<input type="hidden" name="module" value="<?php echo esc_attr( $id ); ?>" />
			<?php wp_nonce_field( $action . '_' . $id ); ?>
			<button type="submit" class="button<?php echo $primary ? ' button-primary' : ''; ?>"><?php echo esc_html( $label ); ?></button>
		</form>
		<?php
	}

	/**
	 * Modul-ID aus dem Formular prüfen.
	 *
	 * @param string $action Aktion.
	 */
	private static function verified_module( string $action ): string {
		if ( ! current_user_can( Admin_Dashboard::CAPABILITY ) ) {
			wp_die( esc_html__( 'Du hast keine Berechtigung für diese Aktion.', 'mediabees-all-in-one' ), 403 );
		}
		$id = isset( $_POST['module'] ) && is_string( $_POST['module'] ) ? sanitize_key( wp_unslash( $_POST['module'] ) ) : '';
		check_admin_referer( $action . '_' . $id );
		if ( ! isset( Module_Registry::module_classes()[ $id ] ) ) {
			wp_die( esc_html__( 'Unbekanntes Modul.', 'mediabees-all-in-one' ), 400 );
		}
		return $id;
	}

	/**
	 * „Wieder einschalten“.
	 */
	public static function handle_reenable(): void {
		$id = self::verified_module( self::ACTION_REENABLE );
		self::clear( $id );
		Plugin::instance()->registry()->set_enabled( $id, true );
		wp_safe_redirect( wp_get_referer() ? wp_get_referer() : Admin_Dashboard::url() );
		exit;
	}

	/**
	 * „Hinweis ausblenden“ – das Modul bleibt aus.
	 */
	public static function handle_dismiss(): void {
		$id = self::verified_module( self::ACTION_DISMISS );
		self::clear( $id );
		wp_safe_redirect( wp_get_referer() ? wp_get_referer() : Admin_Dashboard::url() );
		exit;
	}
}
