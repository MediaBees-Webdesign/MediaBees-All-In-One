<?php
/**
 * SVG-Upload für ausgewählte Rollen – jede Datei wird vor dem Speichern bereinigt.
 * Dazu Vorschau und Maße in Mediathek, Block-Editor und Elementor.
 *
 * @package MediaBees\AIO
 */

namespace MediaBees\AIO\Modules\Media_Folders;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * SVG-Unterstützung.
 */
final class Svg_Support {

	/**
	 * Einstellungen.
	 *
	 * @var array<string, mixed>
	 */
	private array $settings;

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
		add_filter( 'upload_mimes', array( $this, 'mimes' ) );
		add_filter( 'wp_check_filetype_and_ext', array( $this, 'check_filetype' ), 10, 5 );
		add_filter( 'wp_handle_upload_prefilter', array( $this, 'prefilter' ) );
		add_filter( 'wp_handle_sideload_prefilter', array( $this, 'prefilter' ) );
		add_filter( 'wp_generate_attachment_metadata', array( $this, 'metadata' ), 10, 2 );
		add_filter( 'wp_prepare_attachment_for_js', array( $this, 'prepare_js' ), 10, 2 );
		add_filter( 'image_downsize', array( $this, 'downsize' ), 10, 3 );
		// wp_upload_bits (z. B. XML-RPC) umgeht die Prüfung – SVGs dort ablehnen.
		add_filter( 'wp_upload_bits', array( $this, 'block_upload_bits' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'admin_css' ), 20 );
	}

	/**
	 * Darf der aktuelle Benutzer SVGs hochladen?
	 */
	public function user_allowed(): bool {
		$user = wp_get_current_user();
		if ( ! $user || ! $user->exists() || ! user_can( $user, 'upload_files' ) ) {
			return false;
		}
		return (bool) array_intersect( (array) $user->roles, (array) $this->settings['svg_roles'] );
	}

	/**
	 * SVG als erlaubten Dateityp eintragen (nur für berechtigte Rollen).
	 *
	 * @param mixed $mimes Erlaubte Typen.
	 * @return mixed
	 */
	public function mimes( $mimes ) {
		if ( is_array( $mimes ) && $this->user_allowed() ) {
			$mimes['svg'] = 'image/svg+xml';
		}
		return $mimes;
	}

	/**
	 * SVG über wp_upload_bits ablehnen (dort lässt sich der Inhalt nicht bereinigen).
	 *
	 * @param mixed $data name, bits, time.
	 * @return mixed
	 */
	public function block_upload_bits( $data ) {
		if ( is_array( $data ) && isset( $data['name'] ) && 'svg' === strtolower( pathinfo( (string) $data['name'], PATHINFO_EXTENSION ) ) ) {
			return __( 'SVG-Dateien können auf diesem Weg nicht hochgeladen werden. Bitte die Mediathek verwenden.', 'mediabees-all-in-one' );
		}
		return $data;
	}

	/**
	 * Dateityp-Prüfung von WordPress: SVGs werden je nach Server als text/plain o. Ä. erkannt.
	 *
	 * @param mixed  $data      Ergebnis.
	 * @param string $file      Pfad.
	 * @param string $filename  Dateiname.
	 * @param mixed  $mimes     Erlaubte Typen.
	 * @param mixed  $real_mime Erkannter Typ.
	 * @return mixed
	 */
	public function check_filetype( $data, $file, $filename, $mimes, $real_mime = '' ) {
		if ( ! is_array( $data ) || 'svg' !== strtolower( pathinfo( (string) $filename, PATHINFO_EXTENSION ) ) || ! $this->user_allowed() ) {
			return $data;
		}
		// Hat ein anderes Plugin die erlaubten Typen eingeschränkt (ohne SVG), bleibt es dabei.
		if ( is_array( $mimes ) && ! in_array( 'image/svg+xml', $mimes, true ) ) {
			return $data;
		}
		$head = is_readable( (string) $file ) ? (string) file_get_contents( (string) $file, false, null, 0, 4096 ) : ''; // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Lokale Datei.
		if ( false === stripos( $head, '<svg' ) ) {
			return $data;
		}
		$data['ext']  = 'svg';
		$data['type'] = 'image/svg+xml';
		return $data;
	}

	/**
	 * Vor dem Speichern: SVG bereinigen oder ablehnen.
	 *
	 * @param array<string, mixed> $file Upload ($_FILES-Eintrag).
	 * @return array<string, mixed>
	 */
	public function prefilter( $file ) {
		if ( ! is_array( $file ) || empty( $file['name'] ) || 'svg' !== strtolower( pathinfo( (string) $file['name'], PATHINFO_EXTENSION ) ) ) {
			return $file;
		}
		if ( ! $this->user_allowed() ) {
			$file['error'] = __( 'Du darfst keine SVG-Dateien hochladen.', 'mediabees-all-in-one' );
			return $file;
		}
		$tmp = isset( $file['tmp_name'] ) ? (string) $file['tmp_name'] : '';
		if ( '' === $tmp || ! is_readable( $tmp ) ) {
			return $file;
		}
		$raw   = (string) file_get_contents( $tmp ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Hochgeladene Datei.
		$clean = Svg_Sanitizer::sanitize( $raw );
		if ( null === $clean ) {
			$file['error'] = __( 'Diese SVG-Datei konnte nicht sicher geprüft werden und wurde abgelehnt (ungültig, zu groß, komprimiert oder mit unerlaubten Bestandteilen).', 'mediabees-all-in-one' );
			return $file;
		}
		if ( false === file_put_contents( $tmp, $clean ) ) { // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- Temporäre Upload-Datei.
			$file['error'] = __( 'Die SVG-Datei konnte nicht gespeichert werden.', 'mediabees-all-in-one' );
			return $file;
		}
		$file['size'] = strlen( $clean );
		return $file;
	}

	/**
	 * Ist der Anhang ein SVG?
	 *
	 * @param int $id Anhang.
	 */
	private static function is_svg( int $id ): bool {
		return 'image/svg+xml' === get_post_mime_type( $id );
	}

	/**
	 * Maße eines SVG-Anhangs.
	 *
	 * @param int $id Anhang.
	 * @return array{0:int, 1:int}
	 */
	private static function size_of( int $id ): array {
		$meta = wp_get_attachment_metadata( $id );
		if ( is_array( $meta ) && ! empty( $meta['width'] ) && ! empty( $meta['height'] ) ) {
			return array( (int) $meta['width'], (int) $meta['height'] );
		}
		$file = get_attached_file( $id );
		$svg  = $file && is_readable( $file ) ? (string) file_get_contents( $file, false, null, 0, 8192 ) : ''; // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Lokale Datei.
		return Svg_Sanitizer::dimensions( $svg );
	}

	/**
	 * Metadaten (Breite/Höhe) für SVGs anlegen.
	 *
	 * @param mixed $metadata      Metadaten.
	 * @param int   $attachment_id Anhang.
	 * @return mixed
	 */
	public function metadata( $metadata, $attachment_id ) {
		if ( ! self::is_svg( (int) $attachment_id ) ) {
			return $metadata;
		}
		$file = get_attached_file( (int) $attachment_id );
		$svg  = $file && is_readable( $file ) ? (string) file_get_contents( $file, false, null, 0, 8192 ) : ''; // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Lokale Datei.
		[ $w, $h ] = Svg_Sanitizer::dimensions( $svg );
		$metadata  = is_array( $metadata ) ? $metadata : array();
		$metadata['width']  = $w ? $w : 512;
		$metadata['height'] = $h ? $h : 512;
		$metadata['file']   = _wp_relative_upload_path( (string) $file );
		$metadata['sizes']  = array();
		return $metadata;
	}

	/**
	 * Vorschau in der Mediathek (sonst nur ein Dokument-Symbol).
	 *
	 * @param array<string, mixed> $response Daten für JavaScript.
	 * @param \WP_Post             $attachment Anhang.
	 * @return array<string, mixed>
	 */
	public function prepare_js( $response, $attachment ) {
		if ( ! is_array( $response ) || ! $attachment instanceof \WP_Post || 'image/svg+xml' !== $attachment->post_mime_type ) {
			return $response;
		}
		[ $w, $h ] = self::size_of( $attachment->ID );
		$w         = $w ? $w : 512;
		$h         = $h ? $h : 512;
		$url       = (string) wp_get_attachment_url( $attachment->ID );
		$size      = array(
			'url'         => $url,
			'width'       => $w,
			'height'      => $h,
			'orientation' => $h > $w ? 'portrait' : 'landscape',
		);
		$response['image']  = array(
			'src'    => $url,
			'width'  => $w,
			'height' => $h,
		);
		$response['thumb']  = array(
			'src'    => $url,
			'width'  => $w,
			'height' => $h,
		);
		$response['width']  = $w;
		$response['height'] = $h;
		$response['sizes']  = array(
			'full'      => $size,
			'medium'    => $size,
			'thumbnail' => $size,
		);
		$response['orientation'] = $size['orientation'];
		return $response;
	}

	/**
	 * Bildadresse und Maße für SVG (z. B. für wp_get_attachment_image und Elementor).
	 *
	 * @param mixed        $out  Bisheriges Ergebnis.
	 * @param int          $id   Anhang.
	 * @param string|int[] $size Größe.
	 * @return mixed
	 */
	public function downsize( $out, $id, $size ) {
		if ( false !== $out || ! self::is_svg( (int) $id ) ) {
			return $out;
		}
		[ $w, $h ] = self::size_of( (int) $id );
		if ( is_array( $size ) && isset( $size[0] ) && (int) $size[0] > 0 && $w ) {
			$h = (int) round( $h * (int) $size[0] / $w );
			$w = (int) $size[0];
		}
		return array( (string) wp_get_attachment_url( (int) $id ), $w, $h, false );
	}

	/**
	 * SVG-Vorschauen in der Mediathek sauber skalieren.
	 */
	public function admin_css(): void {
		wp_register_style( 'mbaio-svg', false, array(), MBAIO_VERSION );
		wp_enqueue_style( 'mbaio-svg' );
		wp_add_inline_style( 'mbaio-svg', '.attachment-preview .thumbnail img[src$=".svg"],.media-frame img.details-image[src$=".svg"],table.media .column-title .media-icon img[src$=".svg"]{width:100%;height:auto;max-height:100%;object-fit:contain}.attachment-preview .thumbnail img[src$=".svg"]{padding:8px;box-sizing:border-box}' );
	}
}
