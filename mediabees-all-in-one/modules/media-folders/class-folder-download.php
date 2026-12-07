<?php
/**
 * Ordner als ZIP herunterladen (mit Unterordnern, Originaldateien).
 *
 * „Originale“: Hat WordPress ein großes Foto beim Hochladen verkleinert („-scaled“), kommt die
 * hochgeladene Originaldatei ins ZIP. Vorschaubilder kommen nicht mit. Wurde ein Bild beim
 * Hochladen in WebP umgewandelt, gibt es nur noch die WebP-Datei.
 *
 * Das ZIP entsteht als temporäre Datei, wird ausgeliefert und sofort gelöscht. Bilder werden
 * ohne erneute Kompression gespeichert (sie sind schon komprimiert) – das geht schneller.
 *
 * @package MediaBees\AIO
 */

namespace MediaBees\AIO\Modules\Media_Folders;

use WP_Error;
use ZipArchive;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Ordner-Download.
 */
final class Folder_Download {

	/**
	 * admin-post-Aktion und Nonce.
	 */
	public const ACTION = 'mbaio_mf_download';

	/**
	 * Höchstzahl Dateien pro ZIP.
	 */
	public const MAX_FILES = 1000;

	/**
	 * Höchstgröße aller Dateien zusammen (Bytes), Standard 1 GB.
	 */
	public const MAX_BYTES = 1073741824;

	/**
	 * Hooks registrieren.
	 */
	public function register(): void {
		add_action( 'admin_post_' . self::ACTION, array( $this, 'handle' ) );
	}

	/**
	 * Wer darf herunterladen? Wer Dateien hochladen darf.
	 */
	public static function can(): bool {
		return current_user_can( Folders::CAP_ASSIGN );
	}

	/**
	 * Adresse ohne Ordner-ID (für das Skript; die ID wird angehängt).
	 */
	public static function base_url(): string {
		return add_query_arg(
			array(
				'action'   => self::ACTION,
				'_wpnonce' => wp_create_nonce( self::ACTION ),
			),
			admin_url( 'admin-post.php' )
		);
	}

	/**
	 * Anfrage bearbeiten.
	 */
	public function handle(): void {
		if ( ! self::can() ) {
			wp_die( esc_html__( 'Dafür fehlt dir die Berechtigung.', 'mediabees-all-in-one' ), 403 );
		}
		check_admin_referer( self::ACTION );
		$folder = isset( $_GET['folder'] ) ? absint( wp_unslash( $_GET['folder'] ) ) : 0;

		$files = self::collect( $folder );
		if ( is_wp_error( $files ) ) {
			wp_die( esc_html( $files->get_error_message() ), esc_html__( 'Herunterladen nicht möglich', 'mediabees-all-in-one' ), array( 'response' => 400, 'back_link' => true ) );
		}
		$zip = self::build( $files );
		if ( is_wp_error( $zip ) ) {
			wp_die( esc_html( $zip->get_error_message() ), esc_html__( 'Herunterladen nicht möglich', 'mediabees-all-in-one' ), array( 'response' => 500, 'back_link' => true ) );
		}
		self::send( $zip, self::zip_name( $folder ) );
	}

	/**
	 * Dateien eines Ordners samt Unterordnern (Pfad im ZIP => Datei auf dem Server).
	 *
	 * @param int $folder Ordner.
	 * @return array<string, string>|WP_Error
	 */
	public static function collect( int $folder ) {
		if ( ! Folders::exists( $folder ) ) {
			return new WP_Error( 'mbaio_mf_missing', __( 'Den Ordner gibt es nicht (mehr).', 'mediabees-all-in-one' ) );
		}
		$uploads = wp_get_upload_dir();
		$base    = realpath( (string) $uploads['basedir'] );
		if ( false === $base ) {
			return new WP_Error( 'mbaio_mf_uploads', __( 'Der Upload-Ordner der Website wurde nicht gefunden.', 'mediabees-all-in-one' ) );
		}

		$files = array();
		$bytes = 0;
		foreach ( self::folder_paths( $folder ) as $term_id => $dir ) {
			$ids = get_posts(
				array(
					'post_type'              => 'attachment',
					'post_status'            => 'inherit',
					'posts_per_page'         => self::MAX_FILES + 1,
					'fields'                 => 'ids',
					'orderby'                => 'ID',
					'order'                  => 'ASC',
					'no_found_rows'          => true,
					'update_post_term_cache' => false,
					'tax_query'              => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query -- Ordner sind eine Taxonomie.
						array(
							'taxonomy'         => Folders::TAXONOMY,
							'field'            => 'term_id',
							'terms'            => array( $term_id ),
							'include_children' => false,
						),
					),
				)
			);
			foreach ( $ids as $id ) {
				// Nur Dateien, die man auch bearbeiten darf (Autoren: eigene; Redakteure/Admins: alle).
				if ( ! current_user_can( 'edit_post', (int) $id ) ) {
					continue;
				}
				$path = self::original_path( (int) $id );
				$real = '' !== $path ? realpath( $path ) : false;
				// Nur Dateien aus dem Upload-Ordner – nichts anderes vom Server.
				if ( false === $real || 0 !== strpos( $real, $base . DIRECTORY_SEPARATOR ) || ! is_readable( $real ) ) {
					continue;
				}
				$bytes += (int) filesize( $real );
				$name   = self::unique( $files, $dir . sanitize_file_name( wp_basename( $real ) ) );
				$files[ $name ] = $real;
				if ( count( $files ) > self::MAX_FILES ) {
					/* translators: %d: Höchstzahl */
					return new WP_Error( 'mbaio_mf_many', sprintf( __( 'Der Ordner enthält mit Unterordnern mehr als %d Dateien. Bitte einen kleineren Ordner herunterladen.', 'mediabees-all-in-one' ), self::MAX_FILES ) );
				}
				if ( $bytes > (int) apply_filters( 'mbaio_mf_download_max_bytes', self::MAX_BYTES ) ) {
					/* translators: %s: Größe, z. B. „1 GB“ */
					return new WP_Error( 'mbaio_mf_big', sprintf( __( 'Die Dateien sind zusammen größer als %s. Bitte einen kleineren Ordner herunterladen.', 'mediabees-all-in-one' ), size_format( (int) apply_filters( 'mbaio_mf_download_max_bytes', self::MAX_BYTES ) ) ) );
				}
			}
		}
		if ( ! $files ) {
			return new WP_Error( 'mbaio_mf_empty', __( 'In diesem Ordner (und seinen Unterordnern) liegen keine Dateien.', 'mediabees-all-in-one' ) );
		}
		return $files;
	}

	/**
	 * Ordner und alle Unterordner mit ihrem Pfad im ZIP („Projekt/Fotos/“).
	 *
	 * @param int $folder Ordner.
	 * @return array<int, string>
	 */
	public static function folder_paths( int $folder ): array {
		$all    = array();
		$childs = array();
		foreach ( Folders::all() as $f ) {
			$all[ $f['id'] ]        = $f;
			$childs[ $f['parent'] ][] = $f['id'];
		}
		$paths = array();
		$walk  = static function ( int $id, string $prefix ) use ( &$walk, &$paths, $all, $childs ): void {
			$name = sanitize_file_name( (string) ( $all[ $id ]['name'] ?? '' ) );
			$path = $prefix . ( '' !== $name ? $name : 'ordner-' . $id ) . '/';
			// Gleich benannte Geschwister-Ordner bekommen eine Nummer.
			$base = $path;
			$n    = 2;
			while ( in_array( $path, $paths, true ) ) {
				$path = substr( $base, 0, -1 ) . '-' . $n++ . '/';
			}
			$paths[ $id ] = $path;
			foreach ( $childs[ $id ] ?? array() as $child ) {
				$walk( (int) $child, $path );
			}
		};
		$walk( $folder, '' );
		return $paths;
	}

	/**
	 * Originaldatei eines Anhangs (bei verkleinerten Fotos die hochgeladene Fassung).
	 *
	 * @param int $id Anhang.
	 */
	public static function original_path( int $id ): string {
		if ( function_exists( 'wp_get_original_image_path' ) && wp_attachment_is_image( $id ) ) {
			$original = wp_get_original_image_path( $id );
			if ( is_string( $original ) && '' !== $original && file_exists( $original ) ) {
				return $original;
			}
		}
		$file = get_attached_file( $id );
		return is_string( $file ) ? $file : '';
	}

	/**
	 * Eindeutiger Name im ZIP („bild.jpg“, „bild-2.jpg“ …).
	 *
	 * @param array<string, string> $files Bisherige Dateien.
	 * @param string                $name  Wunschname.
	 */
	private static function unique( array $files, string $name ): string {
		if ( ! isset( $files[ $name ] ) ) {
			return $name;
		}
		$dot  = strrpos( $name, '.' );
		$stem = false !== $dot && $dot > strrpos( $name, '/' ) ? substr( $name, 0, $dot ) : $name;
		$ext  = false !== $dot && $dot > strrpos( $name, '/' ) ? substr( $name, $dot ) : '';
		$n    = 2;
		while ( isset( $files[ $stem . '-' . $n . $ext ] ) ) {
			++$n;
		}
		return $stem . '-' . $n . $ext;
	}

	/**
	 * ZIP als temporäre Datei bauen.
	 *
	 * @param array<string, string> $files Pfad im ZIP => Datei.
	 * @return string|WP_Error Pfad der ZIP-Datei.
	 */
	public static function build( array $files ) {
		if ( ! class_exists( ZipArchive::class ) ) {
			return new WP_Error( 'mbaio_mf_nozip', __( 'Auf diesem Server fehlt die PHP-Erweiterung „zip“. Bitte den Hoster bitten, sie zu aktivieren.', 'mediabees-all-in-one' ) );
		}
		if ( function_exists( 'set_time_limit' ) ) {
			@set_time_limit( 300 ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- Nicht überall erlaubt.
		}
		if ( ! function_exists( 'wp_tempnam' ) ) {
			require_once ABSPATH . 'wp-admin/includes/file.php';
		}
		$path = wp_tempnam( 'mbaio-ordner.zip' );
		$zip  = new ZipArchive();
		if ( true !== $zip->open( $path, ZipArchive::CREATE | ZipArchive::OVERWRITE ) ) {
			wp_delete_file( $path );
			return new WP_Error( 'mbaio_mf_zip', __( 'Das ZIP konnte nicht angelegt werden.', 'mediabees-all-in-one' ) );
		}
		foreach ( $files as $name => $file ) {
			$zip->addFile( $file, $name );
			if ( method_exists( $zip, 'setCompressionName' ) && preg_match( '/\.(jpe?g|png|gif|webp|avif|heic|mp4|mov|webm|mp3|zip|pdf)$/i', $name ) ) {
				$zip->setCompressionName( $name, ZipArchive::CM_STORE );
			}
		}
		if ( ! $zip->close() ) {
			wp_delete_file( $path );
			return new WP_Error( 'mbaio_mf_zip', __( 'Das ZIP konnte nicht angelegt werden.', 'mediabees-all-in-one' ) );
		}
		return $path;
	}

	/**
	 * Dateiname des ZIP: „ordnername-2026-11-03.zip“.
	 *
	 * @param int $folder Ordner.
	 */
	public static function zip_name( int $folder ): string {
		$term = get_term( $folder, Folders::TAXONOMY );
		$name = $term && ! is_wp_error( $term ) ? sanitize_title( html_entity_decode( $term->name, ENT_QUOTES | ENT_HTML5, 'UTF-8' ) ) : '';
		return ( '' !== $name ? $name : 'ordner' ) . '-' . wp_date( 'Y-m-d' ) . '.zip';
	}

	/**
	 * ZIP ausliefern und löschen.
	 *
	 * @param string $path ZIP-Datei.
	 * @param string $name Dateiname für den Download.
	 */
	private static function send( string $path, string $name ): void {
		while ( ob_get_level() > 0 ) {
			ob_end_clean();
		}
		ignore_user_abort( true ); // Auch bei Abbruch die temporäre Datei löschen.
		nocache_headers();
		header( 'Content-Type: application/zip' );
		header( 'Content-Disposition: attachment; filename="' . $name . '"' );
		header( 'Content-Length: ' . (string) filesize( $path ) );
		header( 'X-Content-Type-Options: nosniff' );
		readfile( $path ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_readfile -- Temporäre Datei ausliefern.
		wp_delete_file( $path );
		exit;
	}
}
