<?php
/**
 * JPG-Fassung des Vorschaubilds fürs Teilen (og:image).
 *
 * Das Medien-Modul wandelt Uploads in WebP um. Nicht jede App zeigt WebP-Vorschaubilder
 * an (z. B. manche Versionen von Teams oder älteren Messengern). Ist das Vorschaubild
 * einer Seite ein WebP (oder AVIF), legt das Plugin daneben eine JPG-Kopie an und nutzt
 * sie nur für og:image/twitter:image. Überall sonst bleibt das WebP.
 *
 * Die Kopie wird nicht zugeschnitten, nur auf höchstens 1200 px Breite verkleinert.
 * Transparente Flächen werden weiß. Sie entsteht beim ersten Bedarf, wird bei geänderter
 * Quelldatei neu erstellt und mit dem Anhang gelöscht.
 *
 * @package MediaBees\AIO
 */

namespace MediaBees\AIO\Modules\Seo;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * JPG-Kopie fürs Teilen.
 */
final class Share_Image {

	/**
	 * Post-Meta am Anhang: Angaben zur Kopie.
	 */
	public const META = '_mbaio_og_jpg';

	/**
	 * Höchstbreite der Kopie.
	 */
	public const MAX_WIDTH = 1200;

	/**
	 * Typen, für die eine Kopie angelegt wird.
	 */
	private const TYPES = array( 'image/webp', 'image/avif' );

	/**
	 * Hooks (immer, auch wenn das SEO-Modul gerade aus ist: Kopien sollen mit dem Anhang verschwinden).
	 */
	public static function register(): void {
		add_action( 'delete_attachment', array( self::class, 'delete' ) );
	}

	/**
	 * Braucht dieser Typ eine JPG-Kopie?
	 *
	 * @param string $mime MIME-Typ.
	 */
	public static function needs_copy( string $mime ): bool {
		return in_array( $mime, self::TYPES, true );
	}

	/**
	 * JPG-Kopie für einen Anhang (und die gewählte Größe) liefern, bei Bedarf anlegen.
	 *
	 * @param int    $id   Anhang-ID.
	 * @param string $size Bildgröße ('full' oder Name einer Zwischengröße).
	 * @return array{url:string, width:int, height:int}|null
	 */
	public static function get( int $id, string $size = 'full' ): ?array {
		$source = self::source_path( $id, $size );
		if ( null === $source || ! is_readable( $source ) ) {
			return null;
		}
		$sig    = (string) filesize( $source ) . '-' . (string) filemtime( $source );
		$target = self::target_path( $source );
		$meta   = get_post_meta( $id, self::META, true );

		if ( is_array( $meta ) && ( $meta['sig'] ?? '' ) === $sig && ( $meta['file'] ?? '' ) === basename( $target ) && file_exists( $target ) ) {
			return self::result( $target, (int) $meta['w'], (int) $meta['h'] );
		}
		if ( get_transient( 'mbaio_og_jpg_lock_' . $id ) ) {
			return null;
		}
		set_transient( 'mbaio_og_jpg_lock_' . $id, 1, MINUTE_IN_SECONDS );

		// Alte Kopie (andere Größe/Datei) entfernen.
		if ( is_array( $meta ) && ! empty( $meta['file'] ) ) {
			$old = dirname( $source ) . '/' . basename( (string) $meta['file'] );
			if ( $old !== $target && file_exists( $old ) ) {
				wp_delete_file( $old );
			}
		}

		$made = self::convert( $source, $target );
		delete_transient( 'mbaio_og_jpg_lock_' . $id );
		if ( null === $made ) {
			return null;
		}
		update_post_meta(
			$id,
			self::META,
			array(
				'sig'  => $sig,
				'file' => basename( $target ),
				'w'    => $made[0],
				'h'    => $made[1],
			)
		);
		return self::result( $target, $made[0], $made[1] );
	}

	/**
	 * Kopie und Angaben eines Anhangs löschen.
	 *
	 * @param int $id Anhang-ID.
	 */
	public static function delete( $id ): void {
		$id   = (int) $id;
		$meta = get_post_meta( $id, self::META, true );
		if ( is_array( $meta ) && ! empty( $meta['file'] ) ) {
			$file = get_attached_file( $id );
			if ( is_string( $file ) && '' !== $file ) {
				$path = dirname( $file ) . '/' . basename( (string) $meta['file'] );
				if ( file_exists( $path ) ) {
					wp_delete_file( $path );
				}
			}
		}
		delete_post_meta( $id, self::META );
	}

	/**
	 * Alle Kopien löschen (Deinstallation).
	 */
	public static function delete_all(): void {
		$ids = get_posts(
			array(
				'post_type'   => 'attachment',
				'post_status' => 'any',
				'numberposts' => -1,
				'fields'      => 'ids',
				'meta_key'    => self::META, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- Nur bei der Deinstallation.
			)
		);
		foreach ( $ids as $id ) {
			self::delete( (int) $id );
		}
	}

	/**
	 * Pfad der Quelldatei für die Größe.
	 *
	 * @param int    $id   Anhang-ID.
	 * @param string $size Größe.
	 */
	private static function source_path( int $id, string $size ): ?string {
		$file = get_attached_file( $id );
		if ( ! is_string( $file ) || '' === $file ) {
			return null;
		}
		if ( 'full' === $size ) {
			return $file;
		}
		$meta = wp_get_attachment_metadata( $id );
		if ( is_array( $meta ) && isset( $meta['sizes'][ $size ]['file'] ) ) {
			return dirname( $file ) . '/' . basename( (string) $meta['sizes'][ $size ]['file'] );
		}
		return $file;
	}

	/**
	 * Zielpfad: neben der Quelle, z. B. „bild-1200x800-teilen.jpg“.
	 *
	 * @param string $source Quelle.
	 */
	private static function target_path( string $source ): string {
		return dirname( $source ) . '/' . pathinfo( $source, PATHINFO_FILENAME ) . '-teilen.jpg';
	}

	/**
	 * Rückgabe mit Adresse.
	 *
	 * @param string $path Pfad.
	 * @param int    $w    Breite.
	 * @param int    $h    Höhe.
	 * @return array{url:string, width:int, height:int}|null
	 */
	private static function result( string $path, int $w, int $h ): ?array {
		$uploads = wp_get_upload_dir();
		$base    = wp_normalize_path( (string) $uploads['basedir'] );
		$path    = wp_normalize_path( $path );
		if ( 0 !== strpos( $path, $base . '/' ) ) {
			return null;
		}
		$rel = substr( $path, strlen( $base ) + 1 );
		return array(
			'url'    => trailingslashit( (string) $uploads['baseurl'] ) . implode( '/', array_map( 'rawurlencode', explode( '/', $rel ) ) ),
			'width'  => $w,
			'height' => $h,
		);
	}

	/**
	 * Umwandeln (weißer Hintergrund, höchstens 1200 px breit, Qualität 85).
	 *
	 * @param string $source Quelle.
	 * @param string $target Ziel.
	 * @return array{0:int, 1:int}|null Breite und Höhe.
	 */
	private static function convert( string $source, string $target ): ?array {
		/**
		 * Filter für Tests: Umwandlung mit „gd“ oder „imagick“ erzwingen.
		 *
		 * @param string $engine '' = automatisch.
		 */
		$engine = (string) apply_filters( 'mbaio_og_jpg_engine', '' );
		if ( 'gd' !== $engine && class_exists( 'Imagick' ) ) {
			$result = self::with_imagick( $source, $target );
			if ( null !== $result || 'imagick' === $engine ) {
				return $result;
			}
		}
		return self::with_gd( $source, $target );
	}

	/**
	 * Mit Imagick.
	 *
	 * @param string $source Quelle.
	 * @param string $target Ziel.
	 * @return array{0:int, 1:int}|null
	 */
	private static function with_imagick( string $source, string $target ): ?array {
		try {
			$im = new \Imagick( $source );
			$im->setImageBackgroundColor( 'white' );
			$im = $im->mergeImageLayers( \Imagick::LAYERMETHOD_FLATTEN );
			if ( $im->getImageWidth() > self::MAX_WIDTH ) {
				$im->resizeImage( self::MAX_WIDTH, 0, \Imagick::FILTER_LANCZOS, 1 );
			}
			$im->setImageFormat( 'jpeg' );
			$im->setImageCompressionQuality( 85 );
			$im->stripImage();
			$im->setInterlaceScheme( \Imagick::INTERLACE_PLANE );
			$ok   = $im->writeImage( $target );
			$size = array( (int) $im->getImageWidth(), (int) $im->getImageHeight() );
			$im->clear();
			return $ok && file_exists( $target ) ? $size : null;
		} catch ( \Throwable $e ) {
			return null;
		}
	}

	/**
	 * Mit GD.
	 *
	 * @param string $source Quelle.
	 * @param string $target Ziel.
	 * @return array{0:int, 1:int}|null
	 */
	private static function with_gd( string $source, string $target ): ?array {
		$type = wp_check_filetype( $source );
		$img  = false;
		if ( 'image/webp' === $type['type'] && function_exists( 'imagecreatefromwebp' ) ) {
			$img = @imagecreatefromwebp( $source ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- Kaputte Datei → null.
		} elseif ( 'image/avif' === $type['type'] && function_exists( 'imagecreatefromavif' ) ) {
			$img = @imagecreatefromavif( $source ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- Kaputte Datei → null.
		}
		if ( ! $img ) {
			return null;
		}
		$w  = imagesx( $img );
		$h  = imagesy( $img );
		$nw = min( $w, self::MAX_WIDTH );
		$nh = max( 1, (int) round( $h * $nw / max( 1, $w ) ) );
		$out = imagecreatetruecolor( $nw, $nh );
		imagefill( $out, 0, 0, imagecolorallocate( $out, 255, 255, 255 ) );
		imagecopyresampled( $out, $img, 0, 0, 0, 0, $nw, $nh, $w, $h );
		imageinterlace( $out, true );
		$ok = imagejpeg( $out, $target, 85 );
		imagedestroy( $img );
		imagedestroy( $out );
		return $ok && file_exists( $target ) ? array( $nw, $nh ) : null;
	}
}
