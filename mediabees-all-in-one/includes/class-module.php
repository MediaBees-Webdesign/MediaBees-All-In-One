<?php
/**
 * Bauplan für alle Module.
 *
 * Neues Modul anlegen:
 * 1. Ordner modules/<id>/ mit Klasse Modules\<Id>\<Id>_Module erstellen, die diese Klasse erweitert.
 * 2. Klasse in Module_Registry::MODULES eintragen.
 * 3. In uninstall() alle Daten des Moduls entfernen.
 *
 * @package MediaBees\AIO
 */

namespace MediaBees\AIO;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Basisklasse für Module.
 */
abstract class Module {

	/**
	 * Eindeutige ID (nur a–z, 0–9, Bindestrich).
	 */
	abstract public static function id(): string;

	/**
	 * Anzeigename im Dashboard.
	 */
	abstract public function name(): string;

	/**
	 * Kurze Beschreibung im Dashboard.
	 */
	abstract public function description(): string;

	/**
	 * Wird nur aufgerufen, wenn das Modul eingeschaltet ist. Hier alle Hooks registrieren.
	 */
	abstract public function boot(): void;

	/**
	 * Registriert nur die Einstellungsseite (ohne die eigentlichen Funktionen).
	 *
	 * Wird für ausgeschaltete Module aufgerufen, damit man sie vorab einrichten kann,
	 * und von boot() für eingeschaltete. Nur im Admin-Bereich.
	 */
	public function register_admin_page(): void {
	}

	/**
	 * Dashicon für die Modul-Karte (z. B. dashicons-search).
	 */
	public function icon(): string {
		return 'dashicons-admin-plugins';
	}

	/**
	 * Zusätzliche Suchbegriffe für die Modulsuche (z. B. Namen der enthaltenen Funktionen).
	 *
	 * @return string[]
	 */
	public function keywords(): array {
		return array();
	}

	/**
	 * Ist das Modul nach der ersten Installation eingeschaltet?
	 */
	public static function default_enabled(): bool {
		return false;
	}

	/**
	 * Standardwerte anlegen (bei Installation und Updates). Bestehende Werte nicht überschreiben.
	 */
	public static function install_defaults(): void {
	}

	/**
	 * Hooks, die immer gelten – auch wenn das Modul ausgeschaltet ist (z. B. Aufräumen).
	 */
	public static function register_global_hooks(): void {
	}

	/**
	 * Wird aufgerufen, wenn das Modul im Dashboard eingeschaltet wird.
	 */
	public function on_enable(): void {
	}

	/**
	 * Wird aufgerufen, wenn das Modul im Dashboard ausgeschaltet wird.
	 */
	public function on_disable(): void {
	}

	/**
	 * Wird beim Deaktivieren des gesamten Plugins aufgerufen (Zwischenspeicher leeren o. Ä.).
	 */
	public static function on_plugin_deactivate(): void {
	}

	/**
	 * Optionen, die beim Export/Import übertragen werden (Option => Bereinigungsfunktion).
	 * Inhalte einzelner Seiten (z. B. SEO-Angaben) gehören nicht dazu.
	 *
	 * @return array<string, callable>
	 */
	public static function exportable_options(): array {
		return array();
	}

	/**
	 * Entfernt alle Daten des Moduls. Wird von uninstall.php aufgerufen.
	 */
	public static function uninstall(): void {
	}

	/**
	 * URL der Einstellungsseite oder null.
	 */
	public function settings_url(): ?string {
		return null;
	}

	/**
	 * Optionaler Statushinweis für die Modul-Karte im Dashboard (reiner Text).
	 */
	public function status_notice(): ?string {
		return null;
	}

	/**
	 * Optionale Markierung in der Modul-Leiste (nur für eingeschaltete Module):
	 * eine Zahl (z. B. defekte Links) oder ein Warnpunkt.
	 *
	 * @return array{type:string, count?:int, label:string}|null type „count“ oder „warning“.
	 */
	public function nav_badge(): ?array {
		return null;
	}
}
