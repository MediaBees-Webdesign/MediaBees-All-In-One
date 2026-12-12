<?php
/**
 * SEO-Modul: SEO-Titel, Meta-Description, Fokus-Keywords mit Analyse,
 * Canonical, noindex/nofollow, Social-Media-Vorschau (Open Graph), strukturierte
 * Firmenangaben, Verifizierungs-Tags, llms.txt, Archive/Sonderseiten und SEO-Übersicht.
 *
 * @package MediaBees\AIO
 */

namespace MediaBees\AIO\Modules\Seo;

use MediaBees\AIO\Module;
use MediaBees\AIO\Plugin;
use WP_Post;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * SEO-Modul.
 */
final class Seo_Module extends Module {

	/**
	 * Modul-ID.
	 */
	public const ID = 'seo';

	/**
	 * Option mit den Moduleinstellungen.
	 */
	public const SETTINGS_OPTION = 'mbaio_seo_settings';

	/**
	 * Erlaubte Titel-Trennzeichen.
	 */
	public const SEPARATORS = array( '|', '–', '—', '-', '·', '•', '»', '/' );

	/**
	 * Bereinigte Einstellungen für den aktuellen Request.
	 *
	 * @var array<string, mixed>|null
	 */
	private static ?array $settings_cache = null;

	/**
	 * {@inheritDoc}
	 */
	public static function id(): string {
		return self::ID;
	}

	/**
	 * {@inheritDoc}
	 */
	public function name(): string {
		return __( 'SEO', 'mediabees-all-in-one' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function description(): string {
		return __( 'Titel, Beschreibung, Keyword-Analyse, Social-Media-Vorschau, Firmenangaben für Google und llms.txt.', 'mediabees-all-in-one' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function icon(): string {
		return 'dashicons-search';
	}

	/**
	 * {@inheritDoc}
	 */
	public function keywords(): array {
		return array(
			'Meta Title Description Keywords Fokus-Keyword Canonical noindex nofollow Sitemap llms.txt KI Google-Vorschau Snippet Analyse',
			__( 'Open Graph Social Media Vorschau Facebook LinkedIn WhatsApp Teilen Bild og:image', 'mediabees-all-in-one' ),
			__( 'Strukturierte Daten Schema JSON-LD Organization LocalBusiness Firma Adresse Öffnungszeiten Logo Google Maps', 'mediabees-all-in-one' ),
			__( 'Verifizierung Search Console Bing Webmaster Pinterest Bestätigung', 'mediabees-all-in-one' ),
			__( 'Übernahme Import Umstieg Yoast SEO Rank Math übernehmen Export Wechsel vorbereiten', 'mediabees-all-in-one' ),
			__( 'Archive Kategorien Schlagwörter Tags Autor Autorenarchiv Datumsarchiv Anhangseiten Medienseiten Elementor-Vorlagen Landingpages', 'mediabees-all-in-one' ),
			__( 'SEO-Übersicht Tabelle alle Seiten Titel Beschreibungen bearbeiten fehlende Beschreibung Massenbearbeitung', 'mediabees-all-in-one' ),
		);
	}

	/**
	 * Seit 1.71.2 wie alle Module standardmäßig aus (Entscheidung Pascal).
	 */
	public static function default_enabled(): bool {
		return false;
	}

	/**
	 * {@inheritDoc}
	 */
	/**
	 * Hooks, die auch bei ausgeschaltetem Modul laufen: JPG-Kopien fürs Teilen mit dem Anhang löschen.
	 */
	public static function register_global_hooks(): void {
		Share_Image::register();
	}

	public function boot(): void {
		// Spät, damit auch Inhaltstypen aus ACF & Co. schon registriert sind.
		add_action( 'init', array( Meta::class, 'register' ), 99 );
		add_action( 'save_post', array( self::class, 'on_save_post' ), 30, 2 );
		add_action( 'update_option_' . self::SETTINGS_OPTION, array( self::class, 'on_settings_updated' ) );
		add_action( 'add_option_' . self::SETTINGS_OPTION, array( self::class, 'on_settings_updated' ) );

		( new Frontend() )->register();
		( new Archives() )->register();
		Reanalyze::register();
		( new Open_Graph() )->register();
		( new Schema() )->register();
		( new Llms_Txt() )->register();

		if ( is_admin() ) {
			( new Meta_Box() )->register();
			( new Admin_Columns() )->register();
			$this->register_admin_page();
			add_action( 'admin_notices', array( Conflict_Detector::class, 'admin_notice' ) );
		}
	}

	/**
	 * {@inheritDoc}
	 */
	public function register_admin_page(): void {
		( new Settings_Page() )->register();
		( new Overview_Page() )->register();
	}

	/**
	 * {@inheritDoc}
	 */
	public static function install_defaults(): void {
		add_option( self::SETTINGS_OPTION, self::default_settings() );
	}

	/**
	 * {@inheritDoc}
	 */
	public function on_enable(): void {
		Plugin::schedule_rewrite_flush();
		Llms_Txt::clear_cache();
	}

	/**
	 * {@inheritDoc}
	 */
	public function on_disable(): void {
		Plugin::schedule_rewrite_flush();
		Llms_Txt::purge();
	}

	/**
	 * {@inheritDoc}
	 */
	public static function on_plugin_deactivate(): void {
		Llms_Txt::purge();
		wp_clear_scheduled_hook( Reanalyze::HOOK );
	}

	/**
	 * {@inheritDoc}
	 */
	public static function uninstall(): void {
		foreach ( Meta::all_keys() as $key ) {
			delete_post_meta_by_key( $key );
		}
		Share_Image::delete_all();
		delete_option( self::SETTINGS_OPTION );
		Llms_Txt::purge();
		Reanalyze::clear();
	}

	/**
	 * {@inheritDoc}
	 */
	public static function exportable_options(): array {
		return array( self::SETTINGS_OPTION => array( self::class, 'sanitize_settings' ) );
	}

	/**
	 * {@inheritDoc}
	 */
	public function settings_url(): ?string {
		return \MediaBees\AIO\Admin_Dashboard::page_url( Settings_Page::SLUG );
	}

	/**
	 * {@inheritDoc}
	 */
	public function status_notice(): ?string {
		return Conflict_Detector::message();
	}

	/**
	 * Standardeinstellungen.
	 *
	 * @return array<string, mixed>
	 */
	public static function default_settings(): array {
		return array(
			'separator'         => '|',
			'llms_enabled'      => true,
			'llms_full_enabled' => true,
			'llms_intro'        => '',
			'llms_post_types'   => array( 'page', 'post' ),
			'og_enabled'        => true,
			'og_image'          => 0,
			'verify_google'     => '',
			'verify_bing'       => '',
			'verify_pinterest'  => '',
			'schema_type'       => '',
			'org'               => Schema::default_org(),
			'archives'          => Archives::defaults(),
		);
	}

	/**
	 * Aktuelle Einstellungen (mit Standardwerten ergänzt).
	 *
	 * @return array<string, mixed>
	 */
	public static function settings(): array {
		if ( null !== self::$settings_cache ) {
			return self::$settings_cache;
		}
		$value = get_option( self::SETTINGS_OPTION, array() );
		if ( ! is_array( $value ) ) {
			$value = array();
		}
		$settings = self::sanitize_settings( array_merge( self::default_settings(), $value ) );
		// Erst zwischenspeichern, wenn alles geladen ist (Bild-Prüfungen brauchen die Datenbank, und
		// eigene Inhaltstypen aus ACF & Co. sind erst nach „init“ registriert – sonst fielen sie aus
		// der llms.txt-Auswahl).
		if ( did_action( 'wp_loaded' ) ) {
			self::$settings_cache = $settings;
		}
		return $settings;
	}

	/**
	 * Bereinigt die Einstellungen.
	 *
	 * @param mixed $value Rohwert.
	 * @return array<string, mixed>
	 */
	public static function sanitize_settings( $value ): array {
		$value = is_array( $value ) ? $value : array();

		$separator = isset( $value['separator'] ) && is_string( $value['separator'] ) ? $value['separator'] : '|';
		if ( ! in_array( $separator, self::SEPARATORS, true ) ) {
			$separator = '|';
		}

		$types = array();
		if ( isset( $value['llms_post_types'] ) && is_array( $value['llms_post_types'] ) ) {
			$types = array_values( array_intersect( Meta::post_types(), array_map( 'strval', $value['llms_post_types'] ) ) );
		}

		$intro = isset( $value['llms_intro'] ) && is_string( $value['llms_intro'] ) ? sanitize_textarea_field( $value['llms_intro'] ) : '';
		$intro = mb_substr( $intro, 0, 2000 );

		return array(
			'separator'         => $separator,
			'llms_enabled'      => ! empty( $value['llms_enabled'] ),
			'llms_full_enabled' => ! empty( $value['llms_full_enabled'] ),
			'llms_intro'        => $intro,
			'llms_post_types'   => $types,
			'og_enabled'        => ! empty( $value['og_enabled'] ),
			'og_image'          => Meta::sanitize_image( $value['og_image'] ?? 0 ),
			'verify_google'     => Open_Graph::sanitize_code( $value['verify_google'] ?? '' ),
			'verify_bing'       => Open_Graph::sanitize_code( $value['verify_bing'] ?? '' ),
			'verify_pinterest'  => Open_Graph::sanitize_code( $value['verify_pinterest'] ?? '' ),
			'schema_type'       => Schema::sanitize_type( $value['schema_type'] ?? '' ),
			'org'               => Schema::sanitize_org( $value['org'] ?? array() ),
			'archives'          => Archives::sanitize( $value['archives'] ?? null ),
		);
	}

	/**
	 * Nach dem Speichern eines Beitrags: Analyse aktualisieren, llms.txt-Zwischenspeicher leeren.
	 *
	 * @param int     $post_id Beitrags-ID.
	 * @param WP_Post $post    Beitrag.
	 */
	public static function on_save_post( $post_id, $post ): void {
		if ( ! $post instanceof WP_Post || ! Meta::is_supported_type( $post->post_type ) ) {
			return;
		}
		if ( wp_is_post_revision( $post ) || wp_is_post_autosave( $post ) ) {
			return;
		}

		Llms_Txt::clear_cache();

		if ( in_array( $post->post_status, array( 'auto-draft', 'trash', 'inherit' ), true ) ) {
			return;
		}
		// Bei Importen und Cron-Läufen keine Analyse (spart Zeit bei vielen Beiträgen).
		if ( wp_doing_cron() || ( defined( 'WP_IMPORTING' ) && WP_IMPORTING ) ) {
			return;
		}

		Analysis::store( $post );
	}

	/**
	 * Einstellungen wurden geändert.
	 */
	public static function on_settings_updated(): void {
		self::$settings_cache = null;
		Plugin::schedule_rewrite_flush();
		Llms_Txt::clear_cache();
	}
}
