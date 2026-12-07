<?php
/**
 * Medienordner: Übernahme aus anderen Ordner-Plugins.
 *
 * Liest die Daten direkt aus der Datenbank – die Plugins müssen dafür nicht aktiv sein.
 * Unterstützt: FileBird, Real Media Library (auch Lite), HappyFiles, WP Media Folder, Folders (Premio).
 * Die Übernahme ist wiederholbar: Vorhandene Ordner gleichen Namens werden weiterverwendet,
 * Dateien, die schon in einem Ordner liegen, bleiben dort.
 *
 * @package MediaBees\AIO
 */

namespace MediaBees\AIO\Modules\Media_Folders;

use WP_Term;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Übernahme.
 */
final class Importer {

	/**
	 * Unterstützte Quellen: Schlüssel => [Name, Art, Details].
	 */
	private const SOURCES = array(
		'filebird'    => array( 'FileBird', 'filebird', '' ),
		'rml'         => array( 'Real Media Library', 'rml', '' ),
		'happyfiles'  => array( 'HappyFiles', 'taxonomy', 'happyfiles_category' ),
		'wpmf'        => array( 'WP Media Folder', 'taxonomy', 'wpmf-category' ),
		'premio'      => array( 'Folders (Premio)', 'taxonomy', 'media_folder' ),
	);

	/**
	 * Term-Meta für die Reihenfolge je Quelle.
	 */
	private const ORDER_META = array(
		'happyfiles' => 'happyfiles_position',
		'premio'     => 'wcp_custom_order',
	);

	/**
	 * Gibt es die Tabelle?
	 *
	 * @param string $table Tabellenname.
	 */
	private static function table_exists( string $table ): bool {
		global $wpdb;
		return $table === $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	}

	/**
	 * Gefundene Quellen mit Anzahl Ordner und Zuordnungen.
	 *
	 * @return array<string, array{name:string, folders:int, files:int}>
	 */
	public static function detect(): array {
		$found = array();
		foreach ( array_keys( self::SOURCES ) as $key ) {
			$data = self::read( $key );
			if ( $data && $data['folders'] ) {
				$found[ $key ] = array(
					'name'    => self::SOURCES[ $key ][0],
					'folders' => count( $data['folders'] ),
					'files'   => count( $data['files'] ),
				);
			}
		}
		return $found;
	}

	/**
	 * Daten einer Quelle lesen.
	 *
	 * @param string $key Quelle.
	 * @return array{folders:array<int, array{id:int, parent:int, name:string, order:int}>, files:array<int, int>}|null
	 *         files: Anhang-ID => Ordner-ID der Quelle.
	 */
	private static function read( string $key ): ?array {
		global $wpdb;
		if ( ! isset( self::SOURCES[ $key ] ) ) {
			return null;
		}
		[ , $type, $taxonomy ] = self::SOURCES[ $key ];
		$folders = array();
		$files   = array();

		if ( 'filebird' === $type ) {
			$t_folders = $wpdb->prefix . 'fbv';
			$t_files   = $wpdb->prefix . 'fbv_attachment_folder';
			if ( ! self::table_exists( $t_folders ) || ! self::table_exists( $t_files ) ) {
				return null;
			}
			$rows = $wpdb->get_results( "SELECT id, name, parent, ord FROM {$t_folders}", ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Fester Tabellenname.
			foreach ( (array) $rows as $row ) {
				$folders[] = array(
					'id'     => (int) $row['id'],
					'parent' => max( 0, (int) $row['parent'] ),
					'name'   => (string) $row['name'],
					'order'  => (int) $row['ord'],
				);
			}
			$rows = $wpdb->get_results( "SELECT attachment_id, folder_id FROM {$t_files}", ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Fester Tabellenname.
			foreach ( (array) $rows as $row ) {
				$files[ (int) $row['attachment_id'] ] ??= (int) $row['folder_id'];
			}
		} elseif ( 'rml' === $type ) {
			$t_folders = $wpdb->prefix . 'realmedialibrary';
			$t_files   = $wpdb->prefix . 'realmedialibrary_posts';
			if ( ! self::table_exists( $t_folders ) || ! self::table_exists( $t_files ) ) {
				return null;
			}
			// Nur echte Ordner (type 0); Sammlungen/Galerien sind keine Ordner.
			$rows = $wpdb->get_results( "SELECT id, name, parent, ord FROM {$t_folders} WHERE type = 0", ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Fester Tabellenname.
			foreach ( (array) $rows as $row ) {
				$folders[] = array(
					'id'     => (int) $row['id'],
					'parent' => max( 0, (int) $row['parent'] ),
					'name'   => (string) $row['name'],
					'order'  => (int) $row['ord'],
				);
			}
			// Echte Zuordnung vor Verknüpfungen (Shortcuts).
			$rows = $wpdb->get_results( "SELECT attachment, fid FROM {$t_files} ORDER BY isShortcut ASC", ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Fester Tabellenname.
			foreach ( (array) $rows as $row ) {
				$files[ (int) $row['attachment'] ] ??= (int) $row['fid'];
			}
		} else {
			$rows = $wpdb->get_results( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
				$wpdb->prepare(
					"SELECT t.term_id, t.name, tt.parent, tt.term_taxonomy_id FROM {$wpdb->terms} t
					INNER JOIN {$wpdb->term_taxonomy} tt ON tt.term_id = t.term_id
					WHERE tt.taxonomy = %s",
					$taxonomy
				),
				ARRAY_A
			);
			if ( ! $rows ) {
				return null;
			}
			$order_key = self::ORDER_META[ $key ] ?? '';
			$root      = 'wpmf' === $key ? (int) get_option( 'wpmf_folder_root_id', 0 ) : 0;
			$tt_map    = array();
			foreach ( $rows as $row ) {
				$id = (int) $row['term_id'];
				if ( $root && $id === $root ) {
					continue; // Wurzelordner von WP Media Folder ist kein eigener Ordner.
				}
				$parent    = (int) $row['parent'];
				$folders[] = array(
					'id'     => $id,
					'parent' => $parent === $root ? 0 : $parent,
					'name'   => html_entity_decode( (string) $row['name'], ENT_QUOTES | ENT_HTML5, 'UTF-8' ),
					'order'  => '' !== $order_key ? (int) get_term_meta( $id, $order_key, true ) : 0,
				);
				$tt_map[ (int) $row['term_taxonomy_id'] ] = $id;
			}
			if ( $tt_map ) {
				$placeholders = implode( ',', array_fill( 0, count( $tt_map ), '%d' ) );
				$rel          = $wpdb->get_results( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
					$wpdb->prepare( "SELECT object_id, term_taxonomy_id FROM {$wpdb->term_relationships} WHERE term_taxonomy_id IN ({$placeholders}) ORDER BY object_id, term_order", array_keys( $tt_map ) ), // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- Platzhalter dynamisch.
					ARRAY_A
				);
				foreach ( (array) $rel as $row ) {
					$files[ (int) $row['object_id'] ] ??= $tt_map[ (int) $row['term_taxonomy_id'] ];
				}
			}
		}

		// Nur Zuordnungen zu bekannten Ordnern und zu existierenden Anhängen.
		$known = array_flip( array_column( $folders, 'id' ) );
		$files = array_filter(
			$files,
			static function ( int $folder ) use ( $known ): bool {
				return isset( $known[ $folder ] );
			}
		);
		if ( $files ) {
			$ids      = array_map( 'intval', array_keys( $files ) );
			$existing = array();
			foreach ( array_chunk( $ids, 1000 ) as $chunk ) {
				$placeholders = implode( ',', array_fill( 0, count( $chunk ), '%d' ) );
				$existing     = array_merge(
					$existing,
					array_map(
						'intval',
						(array) $wpdb->get_col( $wpdb->prepare( "SELECT ID FROM {$wpdb->posts} WHERE post_type = 'attachment' AND ID IN ({$placeholders})", $chunk ) ) // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- Platzhalter dynamisch.
					)
				);
			}
			$files = array_intersect_key( $files, array_flip( $existing ) );
		}

		return array(
			'folders' => $folders,
			'files'   => $files,
		);
	}

	/**
	 * Übernahme ausführen.
	 *
	 * @param string $key Quelle.
	 * @return array{folders:int, files:int}|null Neu angelegte Ordner und einsortierte Dateien.
	 */
	public static function run( string $key ): ?array {
		$data = self::read( $key );
		if ( null === $data ) {
			return null;
		}
		if ( function_exists( 'set_time_limit' ) ) {
			@set_time_limit( 300 ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- Nicht überall erlaubt.
		}

		// Ordner ohne vorhandenen Elternordner (Reste in der Quelle) auf die oberste Ebene.
		$known = array_flip( array_column( $data['folders'], 'id' ) );
		foreach ( $data['folders'] as &$item ) {
			if ( $item['parent'] && ( ! isset( $known[ $item['parent'] ] ) || $item['parent'] === $item['id'] ) ) {
				$item['parent'] = 0;
			}
		}
		unset( $item );

		// Ordner: Eltern vor Kindern, Geschwister nach Reihenfolge.
		$by_parent = array();
		foreach ( $data['folders'] as $folder ) {
			$by_parent[ $folder['parent'] ][] = $folder;
		}
		foreach ( $by_parent as &$children ) {
			usort(
				$children,
				static function ( array $a, array $b ): int {
					return ( $a['order'] <=> $b['order'] ) ?: strnatcasecmp( $a['name'], $b['name'] );
				}
			);
		}
		unset( $children );

		$map     = array();
		$created = 0;
		$walk    = static function ( int $source_parent, int $target_parent, int $depth ) use ( &$walk, &$map, &$created, $by_parent ): void {
			foreach ( $by_parent[ $source_parent ] ?? array() as $folder ) {
				$name = Folders::sanitize_name( $folder['name'] );
				if ( '' === $name || isset( $map[ $folder['id'] ] ) ) {
					continue;
				}
				$existing = self::find_child( $name, $target_parent );
				if ( $existing ) {
					$map[ $folder['id'] ] = $existing;
				} else {
					$id = Folders::create( $name, $target_parent );
					if ( is_wp_error( $id ) ) {
						continue;
					}
					$map[ $folder['id'] ] = $id;
					++$created;
				}
				if ( $depth < 50 ) {
					$walk( $folder['id'], $map[ $folder['id'] ], $depth + 1 );
				}
			}
		};
		$walk( 0, 0, 0 );

		// Dateien: nur solche, die noch in keinem Ordner liegen.
		$filed = array_flip( self::filed_attachments() );
		$moved = 0;
		wp_defer_term_counting( true );
		foreach ( $data['files'] as $attachment => $source_folder ) {
			if ( isset( $filed[ $attachment ] ) || ! isset( $map[ $source_folder ] ) ) {
				continue;
			}
			$result = wp_set_object_terms( $attachment, array( $map[ $source_folder ] ), Folders::TAXONOMY, false );
			if ( ! is_wp_error( $result ) ) {
				++$moved;
			}
		}
		wp_defer_term_counting( false );

		return array(
			'folders' => $created,
			'files'   => $moved,
		);
	}

	/**
	 * Vorhandenen Ordner mit diesem Namen unter dem Elternordner finden.
	 *
	 * @param string $name   Name.
	 * @param int    $parent Elternordner.
	 */
	private static function find_child( string $name, int $parent ): int {
		$needle = mb_strtolower( $name, 'UTF-8' );
		foreach ( Folders::all() as $folder ) {
			if ( $folder['parent'] === $parent && mb_strtolower( $folder['name'], 'UTF-8' ) === $needle ) {
				return $folder['id'];
			}
		}
		return 0;
	}

	/**
	 * Anhänge, die schon in einem Ordner liegen.
	 *
	 * @return int[]
	 */
	private static function filed_attachments(): array {
		global $wpdb;
		return array_map(
			'intval',
			(array) $wpdb->get_col( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
				$wpdb->prepare(
					"SELECT DISTINCT tr.object_id FROM {$wpdb->term_relationships} tr
					INNER JOIN {$wpdb->term_taxonomy} tt ON tt.term_taxonomy_id = tr.term_taxonomy_id
					WHERE tt.taxonomy = %s",
					Folders::TAXONOMY
				)
			)
		);
	}

	/**
	 * Name einer Quelle.
	 *
	 * @param string $key Quelle.
	 */
	public static function name( string $key ): string {
		return self::SOURCES[ $key ][0] ?? '';
	}
}
