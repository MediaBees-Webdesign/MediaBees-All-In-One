<?php
/**
 * Verwaltung der Module: welche existieren, welche sind eingeschaltet.
 *
 * @package MediaBees\AIO
 */

namespace MediaBees\AIO;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Modul-Registry.
 */
final class Module_Registry {

	/**
	 * Option mit der Liste der eingeschalteten Modul-IDs.
	 */
	public const OPTION = 'mbaio_modules';

	/**
	 * Feste Liste aller Module (ID => Klasse).
	 *
	 * Module werden ausschließlich aus dieser Liste geladen – niemals anhand
	 * von Werten aus der Datenbank oder aus Anfragen.
	 */
	private const MODULES = array(
		'seo'             => Modules\Seo\Seo_Module::class,
		'enhancements'    => Modules\Enhancements\Enhancements_Module::class,
		'redirects'       => Modules\Redirects\Redirects_Module::class,
		'smooth-scroll'   => Modules\Smooth_Scroll\Smooth_Scroll_Module::class,
		'back-to-top'     => Modules\Back_To_Top\Back_To_Top_Module::class,
		'smtp'            => Modules\Smtp\Smtp_Module::class,
		'root-files'      => Modules\Root_Files\Root_Files_Module::class,
		'security'        => Modules\Security\Security_Module::class,
		'lauftext'        => Modules\Lauftext\Lauftext_Module::class,
		'spam-protection' => Modules\Spam_Protection\Spam_Protection_Module::class,
		'connector'       => Modules\Connector\Connector_Module::class,
		'media-folders'   => Modules\Media_Folders\Media_Folders_Module::class,
		'database'        => Modules\Database\Database_Module::class,
		'code-snippets'   => Modules\Code_Snippets\Code_Snippets_Module::class,
		'statistics'      => Modules\Statistics\Statistics_Module::class,
		'accessibility'   => Modules\Accessibility\Accessibility_Module::class,
		'link-checker'    => Modules\Link_Checker\Link_Checker_Module::class,
		'semantics'       => Modules\Semantics\Semantics_Module::class,
		'activity-log'    => Modules\Activity_Log\Activity_Log_Module::class,
	);

	/**
	 * Erzeugte Modul-Instanzen.
	 *
	 * @var array<string, Module>
	 */
	private array $instances = array();

	/**
	 * Bereits gestartete Module.
	 *
	 * @var array<string, bool>
	 */
	private array $booted = array();

	/**
	 * Alle Modul-Klassen.
	 *
	 * @return array<string, class-string<Module>>
	 */
	public static function module_classes(): array {
		return self::MODULES;
	}

	/**
	 * IDs der Module, die nach der Installation eingeschaltet sind.
	 *
	 * @return string[]
	 */
	public static function default_enabled_ids(): array {
		$ids = array();
		foreach ( self::MODULES as $id => $class ) {
			if ( $class::default_enabled() ) {
				$ids[] = $id;
			}
		}
		return $ids;
	}

	/**
	 * Alle Module als Instanzen.
	 *
	 * @return array<string, Module>
	 */
	public function all(): array {
		$all = array();
		foreach ( array_keys( self::MODULES ) as $id ) {
			$module = $this->get( $id );
			if ( $module ) {
				$all[ $id ] = $module;
			}
		}
		return $all;
	}

	/**
	 * Ein Modul anhand der ID.
	 *
	 * @param string $id Modul-ID.
	 */
	public function get( string $id ): ?Module {
		if ( ! isset( self::MODULES[ $id ] ) ) {
			return null;
		}
		if ( ! isset( $this->instances[ $id ] ) ) {
			$class                   = self::MODULES[ $id ];
			$this->instances[ $id ] = new $class();
		}
		return $this->instances[ $id ];
	}

	/**
	 * Beim Ausschalten nach einem Absturz: on_disable() nicht aufrufen.
	 *
	 * @var bool
	 */
	private bool $silent = false;

	/**
	 * IDs der gespeichert eingeschalteten Module (ohne Notschalter).
	 *
	 * @return string[]
	 */
	public function stored_ids(): array {
		$value = get_option( self::OPTION, null );
		if ( null === $value ) {
			return self::default_enabled_ids();
		}
		return self::sanitize( $value );
	}

	/**
	 * IDs der eingeschalteten Module. Per Notschalter (wp-config.php) abgeschaltete
	 * Module zählen nicht, bleiben aber gespeichert.
	 *
	 * @return string[]
	 */
	public function enabled_ids(): array {
		return array_values( array_diff( $this->stored_ids(), Module_Guard::forced_off() ) );
	}

	/**
	 * Ist das Modul eingeschaltet?
	 *
	 * @param string $id Modul-ID.
	 */
	public function is_enabled( string $id ): bool {
		return in_array( $id, $this->enabled_ids(), true );
	}

	/**
	 * Startet alle eingeschalteten Module.
	 */
	public function boot_enabled(): void {
		foreach ( $this->enabled_ids() as $id ) {
			if ( ! empty( $this->booted[ $id ] ) ) {
				continue;
			}
			try {
				$module = $this->get( $id );
				if ( $module ) {
					$this->booted[ $id ] = true;
					$module->boot();
				}
			} catch ( \Throwable $e ) {
				// Nur dieses Modul ausschalten, die anderen starten weiter.
				unset( $this->booted[ $id ] );
				Module_Guard::boot_failed( $id, $e );
			}
		}
	}

	/**
	 * Einstellungsseiten der ausgeschalteten Module registrieren (nur im Admin-Bereich),
	 * damit sie vom Dashboard aus erreichbar sind. Ihre Funktionen bleiben aus.
	 */
	public function register_disabled_admin_pages(): void {
		foreach ( array_keys( self::MODULES ) as $id ) {
			if ( ! empty( $this->booted[ $id ] ) ) {
				continue;
			}
			$module = $this->get( $id );
			if ( $module ) {
				$module->register_admin_page();
			}
		}
	}

	/**
	 * Wurde das Modul in diesem Aufruf gestartet (also mit allen Funktionen)?
	 *
	 * @param string $id Modul-ID.
	 */
	public function is_booted( string $id ): bool {
		return ! empty( $this->booted[ $id ] );
	}

	/**
	 * Modul, zu dem eine Einstellungsseite gehört.
	 *
	 * @param string $slug Seiten-Slug (page=…).
	 */
	public function module_for_page( string $slug ): ?Module {
		if ( '' === $slug ) {
			return null;
		}
		$url = Admin_Dashboard::page_url( $slug );
		foreach ( $this->all() as $module ) {
			if ( $module->settings_url() === $url ) {
				return $module;
			}
		}
		return null;
	}

	/**
	 * Ein Modul ein- oder ausschalten (löst on_enable()/on_disable() aus).
	 *
	 * @param string $id Modul-ID.
	 * @param bool   $on Einschalten?
	 */
	public function set_enabled( string $id, bool $on ): bool {
		if ( ! isset( self::MODULES[ $id ] ) ) {
			return false;
		}
		$ids = array_values( array_diff( $this->stored_ids(), array( $id ) ) );
		if ( $on ) {
			$ids[] = $id;
		}
		// In der festen Reihenfolge speichern.
		$ids = array_values( array_intersect( array_keys( self::MODULES ), $ids ) );
		update_option( self::OPTION, $ids );
		return in_array( $id, $this->stored_ids(), true ) === $on;
	}

	/**
	 * Modul nach einem Absturz ausschalten, ohne dessen Code (on_disable) aufzurufen.
	 *
	 * @param string $id Modul-ID.
	 */
	public function disable_silently( string $id ): void {
		if ( ! in_array( $id, $this->stored_ids(), true ) ) {
			return;
		}
		$this->silent = true;
		update_option( self::OPTION, array_values( array_diff( $this->stored_ids(), array( $id ) ) ) );
		$this->silent = false;
	}

	/**
	 * Hooks, die auf Änderungen an den Modul-Schaltern reagieren.
	 */
	public function register_hooks(): void {
		foreach ( self::MODULES as $class ) {
			$class::register_global_hooks();
		}
		add_action( 'update_option_' . self::OPTION, array( $this, 'on_option_updated' ), 10, 2 );
		add_action( 'add_option_' . self::OPTION, array( $this, 'on_option_added' ), 10, 2 );
	}

	/**
	 * Option wurde geändert.
	 *
	 * @param mixed $old_value Alter Wert.
	 * @param mixed $new_value Neuer Wert.
	 */
	public function on_option_updated( $old_value, $new_value ): void {
		$this->apply_changes( self::sanitize( $old_value ), self::sanitize( $new_value ) );
	}

	/**
	 * Option wurde neu angelegt.
	 *
	 * @param string $option Name der Option.
	 * @param mixed  $value  Wert.
	 */
	public function on_option_added( $option, $value ): void {
		$this->apply_changes( array(), self::sanitize( $value ) );
	}

	/**
	 * Ruft on_enable()/on_disable() für geänderte Module auf.
	 *
	 * @param string[] $old IDs vorher.
	 * @param string[] $new IDs nachher.
	 */
	private function apply_changes( array $old, array $new ): void {
		if ( $this->silent ) {
			return;
		}
		foreach ( array_diff( $new, $old ) as $id ) {
			$module = $this->get( $id );
			if ( $module ) {
				$module->on_enable();
			}
		}
		foreach ( array_diff( $old, $new ) as $id ) {
			$module = $this->get( $id );
			if ( $module ) {
				$module->on_disable();
			}
		}
	}

	/**
	 * Bereinigt die Liste: nur bekannte Modul-IDs, keine Duplikate.
	 *
	 * @param mixed $value Rohwert (Formular oder Datenbank).
	 * @return string[]
	 */
	public static function sanitize( $value ): array {
		if ( ! is_array( $value ) ) {
			return array();
		}
		$ids = array();
		foreach ( $value as $id ) {
			if ( is_string( $id ) && isset( self::MODULES[ $id ] ) ) {
				$ids[ $id ] = $id;
			}
		}
		return array_values( $ids );
	}
}
