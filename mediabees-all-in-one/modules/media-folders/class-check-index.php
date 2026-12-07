<?php
/**
 * Medien-Prüfung: Verzeichnis aller Dateien der Mediathek mit allen Varianten
 * (Vorschaubilder, „-scaled“-Original, bearbeitete Fassungen).
 *
 * Gesucht wird nach dem Pfad im Upload-Ordner („2026/11/bild-300x200.jpg“) – so bleiben
 * gleichnamige Dateien aus verschiedenen Monaten auseinander – und ersatzweise nach dem
 * reinen Dateinamen (zählt dann nur als „unsicher“).
 *
 * @package MediaBees\AIO
 */

namespace MediaBees\AIO\Modules\Media_Folders;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Verzeichnis der Mediathek.
 */
final class Check_Index {

	/**
	 * Dateiendungen, nach denen im Text gesucht wird.
	 */
	public const EXT = 'jpe?g|png|gif|webp|avif|svg|bmp|ico|tiff?|heic|pdf|docx?|xlsx?|pptx?|odt|ods|odp|zip|csv|txt|rtf|mp4|m4v|mov|webm|ogv|avi|wmv|mp3|m4a|wav|ogg|flac|json|woff2?|ttf|otf|vtt|srt|epub';

	/**
	 * Pfad (klein) => Datei-ID.
	 *
	 * @var array<string, int>
	 */
	public array $paths = array();

	/**
	 * Dateiname (klein) => Datei-IDs.
	 *
	 * @var array<string, int[]>
	 */
	public array $names = array();

	/**
	 * Datei-ID => [Hauptdatei relativ, alle Dateinamen relativ, MIME-Typ].
	 *
	 * @var array<int, array{file:string, files:string[], mime:string}>
	 */
	public array $atts = array();

	/**
	 * Ordner-Teil der Upload-Adresse ohne führenden Schrägstrich, z. B. „wp-content/uploads“.
	 */
	public string $base_path = '';

	/**
	 * Verzeichnis (einmal pro Aufruf aufgebaut).
	 */
	public static function get(): self {
		static $index = null;
		if ( null === $index ) {
			$index = self::build();
		}
		return $index;
	}

	/**
	 * Verzeichnis aufbauen.
	 */
	private static function build(): self {
		global $wpdb;
		$index            = new self();
		$upload           = wp_upload_dir( null, false );
		$index->base_path = trim( (string) wp_parse_url( (string) $upload['baseurl'], PHP_URL_PATH ), '/' );

		$rows = $wpdb->get_results( "SELECT p.ID, p.post_mime_type, m.meta_value AS file FROM {$wpdb->posts} p LEFT JOIN {$wpdb->postmeta} m ON m.post_id = p.ID AND m.meta_key = '_wp_attached_file' WHERE p.post_type = 'attachment'", ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		foreach ( (array) $rows as $row ) {
			$file                            = ltrim( str_replace( '\\', '/', (string) $row['file'] ), '/' );
			$index->atts[ (int) $row['ID'] ] = array(
				'file'  => $file,
				'files' => '' !== $file ? array( $file ) : array(),
				'mime'  => (string) $row['post_mime_type'],
			);
		}
		// Varianten aus den Metadaten (Vorschaubilder, Original vor „-scaled“) und bearbeitete Fassungen.
		$meta = $wpdb->get_results( "SELECT m.post_id, m.meta_key, m.meta_value FROM {$wpdb->postmeta} m INNER JOIN {$wpdb->posts} p ON p.ID = m.post_id AND p.post_type = 'attachment' WHERE m.meta_key IN ('_wp_attachment_metadata', '_wp_attachment_backup_sizes')", ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		foreach ( (array) $meta as $row ) {
			$id = (int) $row['post_id'];
			if ( ! isset( $index->atts[ $id ] ) || '' === $index->atts[ $id ]['file'] ) {
				continue;
			}
			$data = maybe_unserialize( (string) $row['meta_value'] );
			if ( ! is_array( $data ) ) {
				continue;
			}
			$dir   = dirname( $index->atts[ $id ]['file'] );
			$dir   = '.' === $dir ? '' : $dir . '/';
			$names = array();
			if ( '_wp_attachment_metadata' === $row['meta_key'] ) {
				if ( ! empty( $data['original_image'] ) && is_string( $data['original_image'] ) ) {
					$names[] = $data['original_image'];
				}
				foreach ( (array) ( $data['sizes'] ?? array() ) as $size ) {
					if ( is_array( $size ) && ! empty( $size['file'] ) && is_string( $size['file'] ) ) {
						$names[] = $size['file'];
					}
				}
			} else {
				foreach ( $data as $size ) {
					if ( is_array( $size ) && ! empty( $size['file'] ) && is_string( $size['file'] ) ) {
						$names[] = $size['file'];
					}
				}
			}
			foreach ( $names as $name ) {
				$index->atts[ $id ]['files'][] = $dir . basename( $name );
			}
		}
		foreach ( $index->atts as $id => &$att ) {
			$att['files'] = array_values( array_unique( $att['files'] ) );
			foreach ( $att['files'] as $rel ) {
				$key = strtolower( $rel );
				if ( ! isset( $index->paths[ $key ] ) ) {
					$index->paths[ $key ] = $id;
				}
				$name                   = strtolower( basename( $rel ) );
				$index->names[ $name ][] = $id;
			}
		}
		unset( $att );
		foreach ( $index->names as $name => $ids ) {
			$index->names[ $name ] = array_values( array_unique( $ids ) );
		}
		return $index;
	}

	/**
	 * Gehört die ID zu einer Datei der Mediathek?
	 *
	 * @param int $id ID.
	 */
	public function has( int $id ): bool {
		return isset( $this->atts[ $id ] );
	}

	/**
	 * Größe aller Varianten einer Datei in Bytes.
	 *
	 * @param int $id Datei.
	 */
	public function bytes( int $id ): int {
		static $base = null;
		if ( null === $base ) {
			$base = trailingslashit( (string) wp_upload_dir( null, false )['basedir'] );
		}
		$sum = 0;
		foreach ( $this->atts[ $id ]['files'] ?? array() as $rel ) {
			$size = @filesize( $base . $rel ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- Fehlende Dateien zählen 0.
			$sum += false !== $size ? (int) $size : 0;
		}
		return $sum;
	}

	/**
	 * Art der Datei für Filter und Anzeige.
	 *
	 * @param int $id Datei.
	 */
	public function kind( int $id ): string {
		$mime = $this->atts[ $id ]['mime'] ?? '';
		if ( 0 === strpos( $mime, 'image/' ) ) {
			return 'image';
		}
		if ( 0 === strpos( $mime, 'video/' ) ) {
			return 'video';
		}
		if ( 0 === strpos( $mime, 'audio/' ) ) {
			return 'audio';
		}
		if ( 'application/pdf' === $mime ) {
			return 'pdf';
		}
		return 'other';
	}
}
