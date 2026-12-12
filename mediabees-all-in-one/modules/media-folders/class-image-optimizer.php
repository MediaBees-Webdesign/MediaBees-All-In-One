<?php
/**
 * Bildoptimierung beim Hochladen (nur neue Uploads):
 * - JPG/PNG in WebP umwandeln – das Original wird ersetzt.
 * - Zu große Bilder auf eine Maximalgröße verkleinern (ohne dass WordPress zusätzlich ein
 *   riesiges Original aufbewahrt).
 * - Kameradaten (EXIF, GPS) entfernen; die Ausrichtung wird vorher ins Bild übernommen.
 *
 * Läuft lokal mit der Bildbibliothek des Servers (Imagick oder GD), ohne externen Dienst.
 * Geht etwas schief, bleibt die hochgeladene Datei unverändert.
 *
 * @package MediaBees\AIO
 */

namespace MediaBees\AIO\Modules\Media_Folders;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Bildoptimierung.
 */
final class Image_Optimizer {

	/**
	 * Metadaten am Anhang: Größe vorher/nachher.
	 */
	public const META = '_mbaio_optimized';

	/**
	 * Bildtypen, die bearbeitet werden. GIF bleibt unverändert (Animationen).
	 */
	private const TYPES = array( 'image/jpeg', 'image/png', 'image/webp' );

	/**
	 * Einstellungen.
	 *
	 * @var array<string, mixed>
	 */
	private array $settings;

	/**
	 * Ergebnisse dieses Aufrufs (Datei => Daten), bis der Anhang angelegt ist.
	 *
	 * @var array<string, array<string, mixed>>
	 */
	private static array $results = array();

	/**
	 * Beim Ersetzen einer Datei: Typ, den das Ergebnis haben muss (sonst null).
	 *
	 * @var string|null
	 */
	private static ?string $target_type = null;

	/**
	 * Zieltyp für das Ersetzen einer Datei setzen (null = normaler Upload). Ist er WebP,
	 * wird immer umgewandelt; ist er ein anderer Typ, wird nicht umgewandelt.
	 *
	 * @param string|null $type MIME-Typ.
	 */
	public static function target_type( ?string $type ): void {
		self::$target_type = $type;
	}

	/**
	 * Ergebnis für eine Datei abholen (und vergessen).
	 *
	 * @param string $file Datei.
	 * @return array<string, mixed>|null
	 */
	public static function take_result( string $file ): ?array {
		$key = wp_normalize_path( $file );
		if ( ! isset( self::$results[ $key ] ) ) {
			return null;
		}
		$result = self::$results[ $key ];
		unset( self::$results[ $key ] );
		return $result;
	}

	/**
	 * Konstruktor.
	 *
	 * @param array<string, mixed> $settings Einstellungen des Moduls.
	 */
	public function __construct( array $settings ) {
		$this->settings = $settings;
	}

	/**
	 * Hooks registrieren.
	 */
	public function register(): void {
		add_filter( 'wp_handle_upload', array( $this, 'optimize' ), 20, 2 );
		add_action( 'add_attachment', array( $this, 'remember' ) );
		if ( $this->settings['resize'] ) {
			// Das Bild ist schon klein genug – WordPress soll kein „-scaled“ samt Original anlegen.
			add_filter( 'big_image_size_threshold', array( $this, 'threshold' ), 20 );
		}
		if ( is_admin() ) {
			add_filter( 'attachment_fields_to_edit', array( $this, 'field' ), 20, 2 );
		}
	}

	/**
	 * Unterstützt der Server WebP?
	 */
	public static function webp_supported(): bool {
		return function_exists( 'wp_image_editor_supports' ) && wp_image_editor_supports( array( 'mime_type' => 'image/webp' ) );
	}

	/**
	 * Name der Bildbibliothek des Servers (für die Anzeige).
	 */
	public static function editor_name(): string {
		if ( ! function_exists( '_wp_image_editor_choose' ) ) {
			require_once ABSPATH . WPINC . '/media.php';
		}
		$class = _wp_image_editor_choose( array( 'mime_type' => 'image/jpeg' ) );
		if ( ! $class ) {
			return '';
		}
		return false !== stripos( (string) $class, 'imagick' ) ? 'Imagick' : ( false !== stripos( (string) $class, 'gd' ) ? 'GD' : (string) $class );
	}

	/**
	 * Schwelle für das automatische Verkleinern von WordPress.
	 *
	 * @param mixed $threshold Bisheriger Wert.
	 * @return int
	 */
	public function threshold( $threshold ) {
		return (int) $this->settings['max_size'];
	}

	/**
	 * Hochgeladene Datei optimieren.
	 *
	 * @param array<string, string> $upload  file, url, type.
	 * @param string                $context upload oder sideload.
	 * @return array<string, string>
	 */
	public function optimize( $upload, $context = 'upload' ) {
		if ( ! is_array( $upload ) || ! empty( $upload['error'] ) || empty( $upload['file'] ) || empty( $upload['type'] ) ) {
			return $upload;
		}
		$type = (string) $upload['type'];
		$file = (string) $upload['file'];
		if ( ! in_array( $type, self::TYPES, true ) || ! is_file( $file ) ) {
			return $upload;
		}

		/**
		 * Bildoptimierung für eine Datei überspringen.
		 *
		 * @param bool                  $skip   Überspringen?
		 * @param array<string, string> $upload Upload-Daten.
		 */
		if ( apply_filters( 'mbaio_media_skip_optimize', false, $upload ) ) {
			return $upload;
		}

		$s          = $this->settings;
		$to_webp    = $s['webp'] && 'image/webp' !== $type && self::webp_supported() && ( null === self::$target_type || 'image/webp' === self::$target_type );
		$force_webp = $to_webp && 'image/webp' === self::$target_type;
		$size       = function_exists( 'wp_getimagesize' ) ? wp_getimagesize( $file ) : getimagesize( $file );
		$too_big    = $s['resize'] && is_array( $size ) && max( (int) $size[0], (int) $size[1] ) > (int) $s['max_size'];
		$has_exif   = $s['strip_exif'] && 'image/png' !== $type && self::has_metadata( $file );
		if ( ! $to_webp && ! $too_big && ! $has_exif ) {
			return $upload;
		}

		$before = (int) filesize( $file );
		$editor = wp_get_image_editor( $file );
		if ( is_wp_error( $editor ) ) {
			return $upload;
		}
		// Ausrichtung aus den Kameradaten ins Bild übernehmen, bevor sie entfernt werden.
		if ( method_exists( $editor, 'maybe_exif_rotate' ) ) {
			$editor->maybe_exif_rotate();
		}
		if ( $too_big && is_wp_error( $editor->resize( (int) $s['max_size'], (int) $s['max_size'], false ) ) ) {
			$too_big = false;
			if ( ! $to_webp && ! $has_exif ) {
				return $upload;
			}
		}
		// PNG-Grafiken (Logos, Screenshots) vertragen starke Kompression schlecht.
		$editor->set_quality( 'image/png' === $type ? max( 90, (int) $s['quality'] ) : (int) $s['quality'] );

		$target_type = $to_webp ? 'image/webp' : $type;
		$dir         = dirname( $file );
		$name        = pathinfo( $file, PATHINFO_FILENAME );
		$ext         = $to_webp ? 'webp' : pathinfo( $file, PATHINFO_EXTENSION );
		$target      = $to_webp ? $dir . '/' . wp_unique_filename( $dir, $name . '.webp' ) : $dir . '/' . $name . '.mbaio-tmp.' . $ext;

		if ( $s['strip_exif'] ) {
			self::strip_editor_metadata( $editor );
		}
		$saved = $editor->save( $target, $target_type );
		if ( is_wp_error( $saved ) || empty( $saved['path'] ) || ! is_file( $saved['path'] ) ) {
			return $upload;
		}
		// Hat ein anderes Plugin das Ausgabeformat umgebogen, nichts ersetzen.
		if ( isset( $saved['mime-type'] ) && $saved['mime-type'] !== $target_type ) {
			wp_delete_file( $saved['path'] );
			return $upload;
		}
		$after = (int) filesize( $saved['path'] );

		// Nur verwenden, wenn es wirklich kleiner ist (oder verkleinert/bereinigt werden musste).
		if ( ! $too_big && ! $has_exif && ! $force_webp && $after >= $before ) {
			wp_delete_file( $saved['path'] );
			return $upload;
		}

		if ( $to_webp ) {
			wp_delete_file( $file );
			$upload['file'] = $saved['path'];
			$upload['url']  = trailingslashit( dirname( $upload['url'] ) ) . wp_basename( $saved['path'] );
			$upload['type'] = 'image/webp';
		} else {
			// Gleiches Format: Original durch die bereinigte Fassung ersetzen.
			if ( ! @rename( $saved['path'], $file ) ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions.rename_rename -- Fehler wird behandelt.
				wp_delete_file( $saved['path'] );
				return $upload;
			}
			$after = (int) filesize( $file );
		}

		self::$results[ wp_normalize_path( (string) $upload['file'] ) ] = array(
			'before'   => $before,
			'after'    => $after,
			'from'     => $type,
			'resized'  => $too_big,
			'stripped' => $s['strip_exif'],
		);
		return $upload;
	}

	/**
	 * Enthält das Foto Kameradaten (EXIF/GPS/XMP)?
	 *
	 * @param string $file Datei.
	 */
	private static function has_metadata( string $file ): bool {
		$head = (string) file_get_contents( $file, false, null, 0, 65536 ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Lokale Datei.
		return false !== strpos( $head, 'Exif' ) || false !== strpos( $head, 'http://ns.adobe.com/xap' ) || false !== strpos( $head, 'XMP' );
	}

	/**
	 * Kameradaten beim Speichern weglassen. GD speichert sie ohnehin nie mit; bei Imagick
	 * werden sie entfernt, das Farbprofil bleibt erhalten.
	 *
	 * @param \WP_Image_Editor $editor Editor.
	 */
	private static function strip_editor_metadata( $editor ): void {
		if ( ! $editor instanceof \WP_Image_Editor_Imagick ) {
			return;
		}
		try {
			$ref = new \ReflectionProperty( \WP_Image_Editor_Imagick::class, 'image' );
			$ref->setAccessible( true );
			$image = $ref->getValue( $editor );
			if ( $image instanceof \Imagick ) {
				$profiles = $image->getImageProfiles( 'icc', true );
				$image->stripImage();
				if ( ! empty( $profiles['icc'] ) ) {
					$image->profileImage( 'icc', $profiles['icc'] );
				}
			}
		} catch ( \Throwable $e ) { // phpcs:ignore Generic.CodeAnalysis.EmptyStatement.DetectedCatch -- Dann bleibt es beim Standard.
		}
	}

	/**
	 * Ergebnis am Anhang speichern.
	 *
	 * @param int $attachment_id Anhang.
	 */
	public function remember( $attachment_id ): void {
		$file = get_attached_file( (int) $attachment_id );
		$key  = $file ? wp_normalize_path( $file ) : '';
		if ( '' !== $key && isset( self::$results[ $key ] ) ) {
			update_post_meta( (int) $attachment_id, self::META, self::$results[ $key ] );
			unset( self::$results[ $key ] );
		}
	}

	/**
	 * Hinweis in den Datei-Details: vorher/nachher.
	 *
	 * @param array<string, mixed> $fields Felder.
	 * @param \WP_Post             $post   Anhang.
	 * @return array<string, mixed>
	 */
	public function field( $fields, $post ) {
		$data = $post instanceof \WP_Post ? get_post_meta( $post->ID, self::META, true ) : null;
		if ( ! is_array( $data ) || empty( $data['before'] ) ) {
			return $fields;
		}
		$text = sprintf(
			/* translators: 1: Größe vorher, 2: Größe nachher, 3: Prozent */
			__( '%1$s → %2$s (−%3$d %%)', 'mediabees-all-in-one' ),
			size_format( (int) $data['before'], 1 ),
			size_format( (int) $data['after'], 1 ),
			max( 0, (int) round( 100 - 100 * (int) $data['after'] / max( 1, (int) $data['before'] ) ) )
		);
		$fields['mbaio_optimized'] = array(
			'label' => __( 'Optimiert', 'mediabees-all-in-one' ),
			'input' => 'html',
			'html'  => '<span>' . esc_html( $text ) . '</span>',
		);
		return $fields;
	}

	/**
	 * Gesamtersparnis (für die Einstellungsseite).
	 *
	 * @return array{count:int, before:int, after:int}
	 */
	public static function totals(): array {
		global $wpdb;
		$rows  = $wpdb->get_col( $wpdb->prepare( "SELECT meta_value FROM {$wpdb->postmeta} WHERE meta_key = %s", self::META ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$total = array(
			'count'  => 0,
			'before' => 0,
			'after'  => 0,
		);
		foreach ( (array) $rows as $raw ) {
			$data = maybe_unserialize( $raw );
			if ( is_array( $data ) && isset( $data['before'], $data['after'] ) ) {
				++$total['count'];
				$total['before'] += (int) $data['before'];
				$total['after']  += (int) $data['after'];
			}
		}
		return $total;
	}
}
