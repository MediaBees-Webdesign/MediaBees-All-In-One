<?php
/**
 * Modul „Medien“: Ordner in der Mediathek, Bildoptimierung beim Hochladen, Datei ersetzen,
 * SVG-Upload mit Sicherheitsprüfung und Medien-Prüfung (ungenutzte Dateien finden). (Intern weiter „media-folders“, damit bestehende Ordner und
 * Einstellungen erhalten bleiben.)
 *
 * @package MediaBees\AIO
 */

namespace MediaBees\AIO\Modules\Media_Folders;

use MediaBees\AIO\Admin_Dashboard;
use MediaBees\AIO\Module;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Medien-Modul.
 */
final class Media_Folders_Module extends Module {

	/**
	 * Modul-ID.
	 */
	public const ID = 'media-folders';

	/**
	 * Option mit den Einstellungen.
	 */
	public const SETTINGS_OPTION = 'mbaio_media_settings';

	/**
	 * Zahlen (min, max, Standard).
	 */
	public const LIMITS = array(
		'quality'  => array( 40, 100, 82 ),
		'max_size' => array( 800, 8000, 2560 ),
	);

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
		return __( 'Medien', 'mediabees-all-in-one' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function description(): string {
		return __( 'Ordner in der Mediathek, Bildoptimierung beim Hochladen (WebP, Größe, Kameradaten), Datei ersetzen, SVG-Upload mit Sicherheitsprüfung und Medien-Prüfung für ungenutzte Dateien.', 'mediabees-all-in-one' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function icon(): string {
		return 'dashicons-admin-media';
	}

	/**
	 * {@inheritDoc}
	 */
	public function keywords(): array {
		return array(
			__( 'Medienordner Ordner Unterordner Mediathek Medien Bilder sortieren Drag Drop Elementor FileBird Real Media Library HappyFiles Folders', 'mediabees-all-in-one' ),
			__( 'Bildoptimierung WebP komprimieren verkleinern Bildgröße Pagespeed EXIF GPS Kameradaten Qualität', 'mediabees-all-in-one' ),
			__( 'SVG hochladen Upload Vektor Logo Icons Sicherheit bereinigen', 'mediabees-all-in-one' ),
			__( 'Datei ersetzen austauschen neue Version aktualisieren Bild PDF gleiche Adresse URL Enable Media Replace', 'mediabees-all-in-one' ),
			__( 'Medien-Prüfung ungenutzte unbenutzte Medien Dateien aufräumen löschen Speicher sparen Media Cleaner verwaist', 'mediabees-all-in-one' ),
		);
	}

	/**
	 * {@inheritDoc}
	 */
	public function boot(): void {
		$settings = self::settings();
		if ( $settings['folders'] ) {
			add_action( 'init', array( Folders::class, 'register_taxonomy' ), 5 );
			( new Library() )->register();
			if ( is_admin() ) {
				( new Ajax() )->register();
				if ( $settings['download'] ) {
					( new Folder_Download() )->register();
				}
			}
		}
		if ( $settings['webp'] || $settings['resize'] || $settings['strip_exif'] ) {
			( new Image_Optimizer( $settings ) )->register();
		}
		if ( $settings['svg'] ) {
			( new Svg_Support( $settings ) )->register();
		}
		if ( $settings['replace'] && is_admin() ) {
			( new File_Replace( $settings ) )->register();
		}
		if ( $settings['check'] ) {
			add_action( Check_Scanner::CRON_WEEKLY, array( Check_Scanner::class, 'cron_weekly' ) );
			add_action( Check_Scanner::CRON_STEP, array( Check_Scanner::class, 'cron_step' ) );
			if ( is_admin() ) {
				( new Check_Page() )->register();
			}
			if ( $settings['check_weekly'] ) {
				add_action( 'init', array( Check_Scanner::class, 'schedule_weekly' ) );
			}
		}
		if ( ( ! $settings['check'] || ! $settings['check_weekly'] ) && wp_next_scheduled( Check_Scanner::CRON_WEEKLY ) ) {
			wp_clear_scheduled_hook( Check_Scanner::CRON_WEEKLY );
		}
		if ( $settings['infinite'] ) {
			// Rasteransicht lädt beim Scrollen weiter statt „Mehr laden“ (seit WordPress 5.8 Standard).
			add_filter( 'media_library_infinite_scrolling', '__return_true' );
		}
		$this->register_admin_page();
	}

	/**
	 * {@inheritDoc}
	 */
	public function register_admin_page(): void {
		if ( is_admin() ) {
			( new Settings_Page() )->register();
		}
	}

	/**
	 * {@inheritDoc}
	 */
	public static function register_global_hooks(): void {
		if ( is_multisite() ) {
			add_filter( 'wpmu_drop_tables', array( Check_Db::class, 'drop_tables_on_site_delete' ) );
		}
	}

	/**
	 * {@inheritDoc}
	 */
	public function on_disable(): void {
		Check_Scanner::unschedule();
	}

	/**
	 * {@inheritDoc}
	 */
	public static function on_plugin_deactivate(): void {
		Check_Scanner::unschedule();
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
	public static function exportable_options(): array {
		return array( self::SETTINGS_OPTION => array( self::class, 'sanitize_settings' ) );
	}

	/**
	 * {@inheritDoc}
	 */
	public static function uninstall(): void {
		// Nur die Ordner entfernen – die Dateien bleiben selbstverständlich erhalten.
		Folders::register_taxonomy();
		$ids = get_terms(
			array(
				'taxonomy'   => Folders::TAXONOMY,
				'hide_empty' => false,
				'fields'     => 'ids',
			)
		);
		if ( is_array( $ids ) ) {
			foreach ( $ids as $id ) {
				Folders::delete_term( (int) $id );
			}
		}
		delete_option( self::SETTINGS_OPTION );
		Check_Scanner::unschedule();
		Check_Db::drop();
		delete_post_meta_by_key( Image_Optimizer::META );
		delete_post_meta_by_key( File_Replace::META );
	}

	/**
	 * {@inheritDoc}
	 */
	public function settings_url(): ?string {
		return Admin_Dashboard::page_url( Settings_Page::SLUG );
	}

	/**
	 * Standardeinstellungen. Ordner bleiben wie bisher an; die neuen Funktionen sind aus,
	 * damit sich nach dem Update nichts ungefragt ändert.
	 *
	 * @return array<string, mixed>
	 */
	public static function default_settings(): array {
		return array(
			'folders'      => true,
			'webp'         => false,
			'quality'      => self::LIMITS['quality'][2],
			'resize'       => false,
			'max_size'     => self::LIMITS['max_size'][2],
			'strip_exif'   => false,
			'svg'          => false,
			'svg_roles'    => array( 'administrator' ),
			'replace'      => false,
			'infinite'     => false,
			'download'     => false,
			'check'        => false,
			'check_weekly' => false,
		);
	}

	/**
	 * Aktuelle Einstellungen.
	 *
	 * @return array<string, mixed>
	 */
	public static function settings(): array {
		$value = get_option( self::SETTINGS_OPTION, array() );
		if ( ! is_array( $value ) ) {
			$value = array();
		}
		return self::sanitize_settings( array_merge( self::default_settings(), $value ) );
	}

	/**
	 * Bereinigt die Einstellungen.
	 *
	 * @param mixed $value Rohwert.
	 * @return array<string, mixed>
	 */
	public static function sanitize_settings( $value ): array {
		$value  = is_array( $value ) ? $value : array();
		$result = array();
		foreach ( array( 'folders', 'webp', 'resize', 'strip_exif', 'svg', 'replace', 'infinite', 'download', 'check', 'check_weekly' ) as $key ) {
			$result[ $key ] = ! empty( $value[ $key ] );
		}
		foreach ( self::LIMITS as $key => $limit ) {
			$raw            = $value[ $key ] ?? null;
			$result[ $key ] = is_numeric( $raw ) ? (int) min( $limit[1], max( $limit[0], (int) round( (float) $raw ) ) ) : $limit[2];
		}
		$roles = array();
		if ( isset( $value['svg_roles'] ) && is_array( $value['svg_roles'] ) ) {
			foreach ( $value['svg_roles'] as $role ) {
				if ( is_string( $role ) && preg_match( '/^[a-z0-9_-]{1,60}$/', $role ) && ! in_array( $role, $roles, true ) ) {
					$roles[] = $role;
				}
			}
		}
		$result['svg_roles'] = $roles;
		return $result;
	}
}
