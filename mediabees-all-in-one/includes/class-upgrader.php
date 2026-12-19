<?php
/**
 * Installation und Datenmigration zwischen Plugin-Versionen.
 *
 * @package MediaBees\AIO
 */

namespace MediaBees\AIO;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Upgrader.
 */
final class Upgrader {

	/**
	 * Option mit der zuletzt installierten Version.
	 */
	public const OPTION = 'mbaio_db_version';

	/**
	 * Optionen, die migriert werden (als Text, damit keine Modulklasse geladen werden muss).
	 */
	private const ENHANCEMENTS_OPTION   = 'mbaio_enhancements_settings';
	private const REDIRECTS_OPTION      = 'mbaio_redirects_settings';
	private const CLASSIC_EDITOR_OPTION = 'mbaio_classic_editor_settings';

	/**
	 * Funktionen der Optimierungen (Stand 1.7), die beim Umzug des Classic Editors aus
	 * bleiben, wenn die Optimierungen vorher ausgeschaltet waren.
	 */
	private const ENHANCEMENT_FEATURES = array( 'disable_comments', 'disable_gravatar', 'disable_emojis', 'duplicate', 'search_status', 'admin_menu', 'admin_bar' );

	/**
	 * Führt Installation/Migrationen aus, wenn sich die Version geändert hat.
	 */
	public static function maybe_upgrade(): void {
		$installed = (string) get_option( self::OPTION, '0' );

		if ( version_compare( $installed, MBAIO_VERSION, '>=' ) ) {
			return;
		}

		// Migrationen vor den Standardwerten, damit übernommene Werte nicht überschrieben werden.
		if ( '0' !== $installed && version_compare( $installed, '1.8.0', '<' ) ) {
			self::migrate_stored_options();
		}

		self::install_defaults();

		// 1.37.0: URL-Prüfung der SEO-Analyse ist lockerer – Bewertungen im Hintergrund neu berechnen.
		if ( '0' !== $installed && version_compare( $installed, '1.37.0', '<' ) ) {
			Modules\Seo\Reanalyze::schedule();
		}

		// 1.40.1: Fehlanmeldungen speichern keine unbekannten Eingaben mehr – alte Einträge bereinigen.
		if ( '0' !== $installed && version_compare( $installed, '1.40.1', '<' ) ) {
			Modules\Activity_Log\Db::scrub_failed_logins();
		}

		// 1.48.0: Alte Standardfarben werden zu „automatisch: Elementor-Primärfarbe“, eigene Farben bleiben.
		if ( '0' !== $installed && version_compare( $installed, '1.48.0', '<' ) ) {
			self::colors_to_auto(
				Modules\Back_To_Top\Back_To_Top_Module::SETTINGS_OPTION,
				array(
					'icon_color'     => '#111111',
					'progress_color' => '#111111',
				)
			);
			self::colors_to_auto(
				Modules\Accessibility\Accessibility_Module::SETTINGS_OPTION,
				array(
					'bg_color'   => '#1d4ed8',
					'icon_color' => '#ffffff',
				)
			);
		}

		// 1.49.0: Modul Firmendaten entfällt – Angaben zurück in die Firmenangaben des SEO-Moduls.
		if ( '0' !== $installed && version_compare( $installed, '1.49.0', '<' ) ) {
			self::company_data_to_seo();
		}

		// 1.60.0: Neuer Standard-Sperrsatz gegen Anfrage-Spam – auch auf bestehenden Websites ergänzen.
		if ( '0' !== $installed && version_compare( $installed, '1.60.0', '<' ) ) {
			Modules\Spam_Protection\Spam_Protection_Module::add_default_word( Modules\Spam_Protection\Spam_Protection_Module::PHRASE_160 );
		}

		// 1.67.0: Modernes Login-Design ist jetzt Standard – einmalig auf allen Websites einschalten
		// (Entscheidung Pascal: auch dort, wo es aus war; das Modul Optimierungen selbst bleibt, wie es ist).
		if ( '0' !== $installed && version_compare( $installed, '1.67.0', '<' ) ) {
			self::enable_login_modern();
		}

		// 1.70.0: „Update-Mails abschalten“ ist jetzt Standard – einmalig auf allen Websites einschalten
		// (wie beim Login-Design: auch dort, wo es aus war; das Modul Optimierungen bleibt, wie es ist).
		if ( '0' !== $installed && version_compare( $installed, '1.70.0', '<' ) ) {
			self::enable_enhancement( 'mute_update_mails' );
		}

		// 1.75.0: „E-Mail-Adressen verschleiern“ (Spamschutz) einmalig auf allen Websites einschalten
		// (Entscheidung Pascal; das Modul Spamschutz selbst bleibt, wie es ist). Neuinstallationen: Standard aus.
		if ( '0' !== $installed && version_compare( $installed, '1.75.0', '<' ) ) {
			self::enable_setting( Modules\Spam_Protection\Spam_Protection_Module::SETTINGS_OPTION, 'obfuscate_emails', true );
		}

		update_option( self::OPTION, MBAIO_VERSION );

		// Nach Updates können sich Rewrite-Regeln geändert haben.
		Plugin::schedule_rewrite_flush();
	}

	/**
	 * Modernes Login-Design in den Optimierungen einschalten (Farbe und übrige Einstellungen bleiben).
	 */
	private static function enable_login_modern(): void {
		self::enable_enhancement( 'login_modern' );
	}

	/**
	 * Eine Funktion der Optimierungen einschalten (übrige Einstellungen bleiben).
	 *
	 * @param string $key Schlüssel in mbaio_enhancements_settings.
	 */
	private static function enable_enhancement( string $key ): void {
		self::enable_setting( Modules\Enhancements\Enhancements_Module::SETTINGS_OPTION, $key );
	}

	/**
	 * Einen Schalter in einer Modul-Option einschalten (übrige Einstellungen bleiben).
	 *
	 * @param string $option        Option.
	 * @param string $key           Schlüssel.
	 * @param bool   $create_if_new Auch anlegen, wenn die Option nie gespeichert wurde
	 *                              (nötig, wenn der Standard „aus“ bleibt).
	 */
	private static function enable_setting( string $option, string $key, bool $create_if_new = false ): void {
		$settings = get_option( $option, null );
		if ( ! is_array( $settings ) ) {
			if ( ! $create_if_new ) {
				return; // Nie gespeichert: der neue Standard gilt ohnehin.
			}
			$settings = array();
		}
		if ( ! empty( $settings[ $key ] ) ) {
			return;
		}
		$settings[ $key ] = true;
		update_option( $option, $settings );
	}

	/**
	 * Wendet migrate_options() auf die gespeicherten Optionen an.
	 */
	private static function migrate_stored_options(): void {
		$names   = array( Module_Registry::OPTION, self::ENHANCEMENTS_OPTION, self::REDIRECTS_OPTION, self::CLASSIC_EDITOR_OPTION );
		$current = array();
		foreach ( $names as $name ) {
			$value = get_option( $name, null );
			if ( null !== $value ) {
				$current[ $name ] = $value;
			}
		}
		$migrated = self::migrate_options( $current );
		foreach ( $migrated as $name => $value ) {
			if ( ! array_key_exists( $name, $current ) || $current[ $name ] !== $value ) {
				update_option( $name, $value );
			}
		}
		// Optionen, die es nicht mehr gibt (z. B. des alten Moduls „Classic Editor“).
		foreach ( array_diff( array_keys( $current ), array_keys( $migrated ) ) as $name ) {
			delete_option( $name );
		}
	}

	/**
	 * Überträgt Werte aus älteren Versionen in den aktuellen Aufbau.
	 * Wird beim Update und beim Import älterer Exportdateien verwendet.
	 *
	 * 1.7.0: „404-Seiten auf die Startseite umleiten“ ist aus „Optimierungen“ in das neue
	 * Modul „Weiterleitungen“ umgezogen. War die Funktion aktiv, wird das neue Modul
	 * eingeschaltet. (Seit 1.34.0 gibt es die Umleitung selbst nicht mehr; das Modul liefert
	 * dann nur noch das 404-Protokoll, der übernommene Schalter wird ignoriert.)
	 *
	 * 1.8.0: Das Modul „Classic Editor“ ist in „Optimierungen“ aufgegangen (siehe
	 * migrate_classic_editor()).
	 *
	 * @param array<string, mixed> $options Option => Wert.
	 * @return array<string, mixed>
	 */
	public static function migrate_options( array $options ): array {
		// Reihenfolge wichtig: zuerst mit der ursprünglichen Modulliste.
		$options = self::migrate_redirect_404( $options );
		return self::migrate_classic_editor( $options );
	}

	/**
	 * 1.7.0: 404-Weiterleitung aus „Optimierungen“ in „Weiterleitungen“.
	 *
	 * @param array<string, mixed> $options Option => Wert.
	 * @return array<string, mixed>
	 */
	private static function migrate_redirect_404( array $options ): array {
		$enh = $options[ self::ENHANCEMENTS_OPTION ] ?? null;
		if ( ! is_array( $enh ) || ! array_key_exists( 'redirect_404', $enh ) ) {
			return $options;
		}

		$was_on = ! empty( $enh['redirect_404'] );
		unset( $enh['redirect_404'] );
		$options[ self::ENHANCEMENTS_OPTION ] = $enh;

		$modules = $options[ Module_Registry::OPTION ] ?? null;
		if ( ! $was_on || ! is_array( $modules ) || ! in_array( 'enhancements', $modules, true ) ) {
			return $options;
		}

		// Ausgangswerte: aus den Daten, sonst die vorhandenen Einstellungen der Website,
		// sonst die Standards – damit z. B. das 404-Protokoll nicht versehentlich ausgeht.
		$redirects = $options[ self::REDIRECTS_OPTION ] ?? get_option( self::REDIRECTS_OPTION, null );
		if ( ! is_array( $redirects ) ) {
			$redirects = array(
				'log_404'        => true,
				'retention_days' => 30,
			);
		}
		$redirects['redirect_404']         = true;
		$options[ self::REDIRECTS_OPTION ] = $redirects;

		if ( ! in_array( 'redirects', $modules, true ) ) {
			$modules[]                          = 'redirects';
			$options[ Module_Registry::OPTION ] = $modules;
		}
		return $options;
	}

	/**
	 * 1.8.0: Modul „Classic Editor“ → Funktion „Block-Editor deaktivieren“ in „Optimierungen“.
	 * War das Modul eingeschaltet, wird die Funktion eingeschaltet (mit den bisherigen
	 * Unteroptionen). Waren die Optimierungen ausgeschaltet, werden sie eingeschaltet –
	 * aber nur mit dieser einen Funktion, damit sich sonst nichts an der Website ändert.
	 *
	 * @param array<string, mixed> $options Option => Wert.
	 * @return array<string, mixed>
	 */
	private static function migrate_classic_editor( array $options ): array {
		$ce_raw = $options[ self::CLASSIC_EDITOR_OPTION ] ?? null;
		unset( $options[ self::CLASSIC_EDITOR_OPTION ] );

		$modules = $options[ Module_Registry::OPTION ] ?? null;
		if ( ! is_array( $modules ) || ! in_array( 'classic-editor', $modules, true ) ) {
			return $options;
		}
		$modules = array_values( array_diff( $modules, array( 'classic-editor' ) ) );

		$ce = is_array( $ce_raw ) ? $ce_raw : get_option( self::CLASSIC_EDITOR_OPTION, array() );
		$ce = is_array( $ce ) ? $ce : array();

		if ( in_array( 'enhancements', $modules, true ) ) {
			$enh = $options[ self::ENHANCEMENTS_OPTION ] ?? get_option( self::ENHANCEMENTS_OPTION, array() );
			$enh = is_array( $enh ) ? $enh : array();
		} else {
			$enh       = array_fill_keys( self::ENHANCEMENT_FEATURES, false );
			$modules[] = 'enhancements';
		}

		$enh['classic_editor']      = true;
		$enh['classic_widgets']     = array_key_exists( 'classic_widgets', $ce ) ? ! empty( $ce['classic_widgets'] ) : true;
		$enh['remove_block_styles'] = ! empty( $ce['remove_block_styles'] );

		$options[ self::ENHANCEMENTS_OPTION ] = $enh;
		$options[ Module_Registry::OPTION ]   = $modules;
		return $options;
	}

	/**
	 * Legt fehlende Standardwerte an, ohne vorhandene zu überschreiben.
	 */
	private static function install_defaults(): void {
		add_option( Settings::OPTION, Settings::defaults() );

		if ( null === get_option( Module_Registry::OPTION, null ) ) {
			add_option( Module_Registry::OPTION, Module_Registry::default_enabled_ids() );
		}

		foreach ( Module_Registry::module_classes() as $class ) {
			$class::install_defaults();
		}
	}

	/**
	 * Gespeicherte Farben, die noch dem alten Standard entsprechen, auf „automatisch“ ('') setzen.
	 *
	 * @param string                $option Option des Moduls.
	 * @param array<string, string> $old    Schlüssel => alter Standardwert.
	 */
	private static function colors_to_auto( string $option, array $old ): void {
		$value = get_option( $option, null );
		if ( ! is_array( $value ) ) {
			return;
		}
		$changed = false;
		foreach ( $old as $key => $default ) {
			if ( isset( $value[ $key ] ) && is_string( $value[ $key ] ) && strtolower( $value[ $key ] ) === $default ) {
				$value[ $key ] = '';
				$changed       = true;
			}
		}
		if ( $changed ) {
			update_option( $option, $value );
		}
	}

	/**
	 * Modul „Firmendaten“ (1.44–1.48) auflösen. War es eingeschaltet, waren seine Angaben die
	 * Quelle für die strukturierten Daten – sie wandern deshalb in die SEO-Firmenangaben
	 * (Name, Logo, Telefon, E-Mail, Adresse, Öffnungszeiten; Social-Media-Profile werden mit
	 * den vorhandenen Profilen zusammengeführt). Danach werden Option und Modul-Eintrag entfernt.
	 */
	private static function company_data_to_seo(): void {
		$company = get_option( 'mbaio_company_data', null );
		$modules = get_option( Module_Registry::OPTION, array() );
		$modules = is_array( $modules ) ? $modules : array();

		if ( is_array( $company ) && in_array( 'company-data', $modules, true ) ) {
			$seo = get_option( Modules\Seo\Seo_Module::SETTINGS_OPTION, array() );
			$seo = is_array( $seo ) ? $seo : array();
			$org = isset( $seo['org'] ) && is_array( $seo['org'] ) ? $seo['org'] : array();
			foreach ( array( 'name', 'logo', 'phone', 'email', 'street', 'postal_code', 'city', 'country', 'hours' ) as $key ) {
				if ( ! empty( $company[ $key ] ) ) {
					$org[ $key ] = $company[ $key ];
				}
			}
			$profiles = array();
			$social   = isset( $company['social'] ) && is_array( $company['social'] ) ? array_values( $company['social'] ) : array();
			$existing = isset( $org['profiles'] ) && is_array( $org['profiles'] ) ? $org['profiles'] : array();
			foreach ( array_merge( $social, $existing ) as $url ) {
				if ( is_string( $url ) && '' !== $url ) {
					$profiles[ strtolower( untrailingslashit( $url ) ) ] = $url;
				}
			}
			$org['profiles'] = array_values( array_slice( $profiles, 0, Modules\Seo\Schema::MAX_PROFILES ) );
			$seo['org']      = $org;
			update_option( Modules\Seo\Seo_Module::SETTINGS_OPTION, $seo );
		}

		if ( in_array( 'company-data', $modules, true ) ) {
			update_option( Module_Registry::OPTION, array_values( array_diff( $modules, array( 'company-data' ) ) ) );
		}
		delete_option( 'mbaio_company_data' );
	}
}
