<?php
/**
 * Medienordner: Datenmodell.
 *
 * Ordner sind virtuell – eine versteckte, hierarchische Taxonomie für Anhänge. Die Dateien
 * bleiben auf dem Server, wo sie sind; Adressen von Bildern ändern sich nie. Jede Datei liegt
 * in höchstens einem Ordner. Die Reihenfolge der Ordner steht als Term-Meta.
 *
 * @package MediaBees\AIO
 */

namespace MediaBees\AIO\Modules\Media_Folders;

use WP_Error;
use WP_Term;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Ordner.
 */
final class Folders {

	/**
	 * Taxonomie.
	 */
	public const TAXONOMY = 'mbaio_media_folder';

	/**
	 * Term-Meta: Position unter Geschwistern.
	 */
	public const ORDER_META = 'mbaio_mf_order';

	/**
	 * Höchstlänge eines Ordnernamens.
	 */
	public const MAX_NAME = 100;

	/**
	 * Wer darf Ordner anlegen, umbenennen, verschieben und löschen (Redakteure und Admins)?
	 */
	public const CAP_MANAGE = 'edit_others_posts';

	/**
	 * Wer darf Dateien einsortieren (alle, die Medien hochladen dürfen)?
	 */
	public const CAP_ASSIGN = 'upload_files';

	/**
	 * Taxonomie registrieren.
	 */
	public static function register_taxonomy(): void {
		if ( taxonomy_exists( self::TAXONOMY ) ) {
			return;
		}
		register_taxonomy(
			self::TAXONOMY,
			'attachment',
			array(
				'labels'                => array(
					'name'          => __( 'Medienordner', 'mediabees-all-in-one' ),
					'singular_name' => __( 'Medienordner', 'mediabees-all-in-one' ),
				),
				'hierarchical'          => true,
				'public'                => false,
				'publicly_queryable'    => false,
				'show_ui'               => false,
				'show_in_menu'          => false,
				'show_in_nav_menus'     => false,
				'show_in_rest'          => false,
				'show_tagcloud'         => false,
				'show_admin_column'     => false,
				'query_var'             => false,
				'rewrite'               => false,
				// Zählt alle Dateien – auch solche, die keiner Seite zugeordnet sind.
				'update_count_callback' => '_update_generic_term_count',
				'capabilities'          => array(
					'manage_terms' => self::CAP_MANAGE,
					'edit_terms'   => self::CAP_MANAGE,
					'delete_terms' => self::CAP_MANAGE,
					'assign_terms' => self::CAP_ASSIGN,
				),
			)
		);
	}

	/**
	 * Darf der aktuelle Benutzer Ordner verwalten?
	 */
	public static function can_manage(): bool {
		return current_user_can( self::CAP_MANAGE );
	}

	/**
	 * Darf der aktuelle Benutzer Dateien einsortieren?
	 */
	public static function can_assign(): bool {
		return current_user_can( self::CAP_ASSIGN );
	}

	/**
	 * Alle Ordner (flach), sortiert nach Position und Name.
	 *
	 * @return array<int, array{id:int, name:string, parent:int, order:int, count:int}>
	 */
	public static function all(): array {
		$terms = get_terms(
			array(
				'taxonomy'               => self::TAXONOMY,
				'hide_empty'             => false,
				'update_term_meta_cache' => true,
			)
		);
		if ( ! is_array( $terms ) ) {
			return array();
		}
		$list = array();
		foreach ( $terms as $term ) {
			if ( ! $term instanceof WP_Term ) {
				continue;
			}
			$list[] = array(
				'id'     => (int) $term->term_id,
				'name'   => html_entity_decode( $term->name, ENT_QUOTES | ENT_HTML5, 'UTF-8' ),
				'parent' => (int) $term->parent,
				'order'  => (int) get_term_meta( $term->term_id, self::ORDER_META, true ),
				'count'  => (int) $term->count,
			);
		}
		usort(
			$list,
			static function ( array $a, array $b ): int {
				return ( $a['order'] <=> $b['order'] ) ?: strnatcasecmp( $a['name'], $b['name'] );
			}
		);
		return $list;
	}

	/**
	 * Ordnerbaum für die Oberfläche: Ordner plus Zähler für „Alle Dateien“ und „Ohne Ordner“.
	 *
	 * @return array{folders:array<int, array<string, mixed>>, total:int, none:int}
	 */
	public static function tree_data(): array {
		global $wpdb;

		$total = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->posts} WHERE post_type = 'attachment' AND post_status <> 'trash'" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$filed = (int) $wpdb->get_var( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$wpdb->prepare(
				"SELECT COUNT(DISTINCT p.ID) FROM {$wpdb->posts} p
				INNER JOIN {$wpdb->term_relationships} tr ON tr.object_id = p.ID
				INNER JOIN {$wpdb->term_taxonomy} tt ON tt.term_taxonomy_id = tr.term_taxonomy_id
				WHERE p.post_type = 'attachment' AND p.post_status <> 'trash' AND tt.taxonomy = %s",
				self::TAXONOMY
			)
		);

		return array(
			'folders' => self::all(),
			'total'   => $total,
			'none'    => max( 0, $total - $filed ),
		);
	}

	/**
	 * Gibt es diesen Ordner?
	 *
	 * @param int $id Ordner-ID.
	 */
	public static function exists( int $id ): bool {
		if ( $id <= 0 ) {
			return false;
		}
		$term = get_term( $id, self::TAXONOMY );
		return $term instanceof WP_Term;
	}

	/**
	 * Ordnernamen bereinigen.
	 *
	 * @param mixed $name Rohwert.
	 */
	public static function sanitize_name( $name ): string {
		$name = is_scalar( $name ) ? sanitize_text_field( (string) $name ) : '';
		return mb_substr( trim( $name ), 0, self::MAX_NAME, 'UTF-8' );
	}

	/**
	 * Gibt es unter diesem Elternordner schon einen Ordner mit dem Namen (Groß-/Kleinschreibung egal)?
	 *
	 * @param string $name    Name.
	 * @param int    $parent  Elternordner (0 = oberste Ebene).
	 * @param int    $exclude Ordner, der nicht mitzählt (beim Umbenennen).
	 */
	public static function name_taken( string $name, int $parent, int $exclude = 0 ): bool {
		$needle = mb_strtolower( $name, 'UTF-8' );
		foreach ( self::all() as $folder ) {
			if ( $folder['parent'] === $parent && $folder['id'] !== $exclude && mb_strtolower( $folder['name'], 'UTF-8' ) === $needle ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * IDs aller Unterordner (beliebig tief).
	 *
	 * @param int $id Ordner-ID.
	 * @return int[]
	 */
	public static function descendants( int $id ): array {
		$children = get_term_children( $id, self::TAXONOMY );
		return is_array( $children ) ? array_map( 'intval', $children ) : array();
	}

	/**
	 * Ordner anlegen (am Ende der Geschwister).
	 *
	 * @param string $name   Name.
	 * @param int    $parent Elternordner.
	 * @return int|WP_Error Neue Ordner-ID.
	 */
	public static function create( string $name, int $parent = 0 ) {
		$parent = max( 0, $parent );
		$name   = self::sanitize_name( $name );
		if ( '' === $name ) {
			return new WP_Error( 'empty', __( 'Bitte einen Namen eingeben.', 'mediabees-all-in-one' ) );
		}
		if ( $parent > 0 && ! self::exists( $parent ) ) {
			return new WP_Error( 'parent', __( 'Der übergeordnete Ordner existiert nicht mehr.', 'mediabees-all-in-one' ) );
		}
		if ( self::name_taken( $name, $parent ) ) {
			return new WP_Error( 'exists', __( 'Hier gibt es schon einen Ordner mit diesem Namen.', 'mediabees-all-in-one' ) );
		}

		$result = wp_insert_term(
			$name,
			self::TAXONOMY,
			array(
				'parent' => $parent,
				// Eindeutiger Slug: gleiche Namen in verschiedenen Ordnern sind erlaubt.
				'slug'   => 'mf-' . strtolower( wp_generate_password( 10, false ) ),
			)
		);
		if ( is_wp_error( $result ) ) {
			return $result;
		}
		$id = (int) $result['term_id'];
		update_term_meta( $id, self::ORDER_META, self::next_order( $parent ) );
		return $id;
	}

	/**
	 * Nächste freie Position unter einem Elternordner.
	 *
	 * @param int $parent Elternordner.
	 */
	private static function next_order( int $parent ): int {
		$max = -1;
		foreach ( self::all() as $folder ) {
			if ( $folder['parent'] === $parent ) {
				$max = max( $max, $folder['order'] );
			}
		}
		return $max + 1;
	}

	/**
	 * Ordner umbenennen.
	 *
	 * @param int    $id   Ordner-ID.
	 * @param string $name Neuer Name.
	 * @return true|WP_Error
	 */
	public static function rename( int $id, string $name ) {
		$term = get_term( $id, self::TAXONOMY );
		if ( ! $term instanceof WP_Term ) {
			return new WP_Error( 'missing', __( 'Den Ordner gibt es nicht mehr.', 'mediabees-all-in-one' ) );
		}
		$name = self::sanitize_name( $name );
		if ( '' === $name ) {
			return new WP_Error( 'empty', __( 'Bitte einen Namen eingeben.', 'mediabees-all-in-one' ) );
		}
		if ( self::name_taken( $name, (int) $term->parent, $id ) ) {
			return new WP_Error( 'exists', __( 'Hier gibt es schon einen Ordner mit diesem Namen.', 'mediabees-all-in-one' ) );
		}
		$result = wp_update_term( $id, self::TAXONOMY, array( 'name' => $name ) );
		return is_wp_error( $result ) ? $result : true;
	}

	/**
	 * Ordner löschen – mitsamt Unterordnern. Die Dateien bleiben erhalten und landen in „Ohne Ordner“.
	 *
	 * @param int $id Ordner-ID.
	 * @return true|WP_Error
	 */
	public static function delete( int $id ) {
		if ( ! self::exists( $id ) ) {
			return new WP_Error( 'missing', __( 'Den Ordner gibt es nicht mehr.', 'mediabees-all-in-one' ) );
		}
		// Tiefste Unterordner zuerst, damit WordPress nichts umhängt.
		$ids = array_reverse( array_merge( array( $id ), self::descendants( $id ) ) );
		foreach ( $ids as $term_id ) {
			self::delete_term( $term_id );
		}
		return true;
	}

	/**
	 * Einen Ordner löschen. Die Zuordnungen werden vorab in einem Rutsch entfernt –
	 * WordPress würde sonst jede Datei einzeln abarbeiten (bei großen Ordnern sehr langsam).
	 *
	 * @param int $term_id Ordner-ID.
	 */
	public static function delete_term( int $term_id ): void {
		global $wpdb;
		$term = get_term( $term_id, self::TAXONOMY );
		if ( ! $term instanceof WP_Term ) {
			return;
		}
		$tt_id   = (int) $term->term_taxonomy_id;
		$objects = array_map( 'intval', (array) $wpdb->get_col( $wpdb->prepare( "SELECT object_id FROM {$wpdb->term_relationships} WHERE term_taxonomy_id = %d", $tt_id ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		if ( $objects ) {
			$wpdb->delete( $wpdb->term_relationships, array( 'term_taxonomy_id' => $tt_id ), array( '%d' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			clean_object_term_cache( $objects, 'attachment' );
		}
		wp_delete_term( $term_id, self::TAXONOMY );
	}

	/**
	 * Ordner verschieben bzw. neu anordnen.
	 *
	 * @param int   $id     Ordner-ID.
	 * @param int   $parent Neuer Elternordner (0 = oberste Ebene).
	 * @param int[] $order  Gewünschte Reihenfolge der Geschwister (IDs, inkl. $id). Leer = ans Ende.
	 * @return true|WP_Error
	 */
	public static function move( int $id, int $parent, array $order = array() ) {
		$parent = max( 0, $parent );
		$term   = get_term( $id, self::TAXONOMY );
		if ( ! $term instanceof WP_Term ) {
			return new WP_Error( 'missing', __( 'Den Ordner gibt es nicht mehr.', 'mediabees-all-in-one' ) );
		}
		if ( $parent > 0 && ! self::exists( $parent ) ) {
			return new WP_Error( 'parent', __( 'Der Zielordner existiert nicht mehr.', 'mediabees-all-in-one' ) );
		}
		if ( $parent === $id || in_array( $parent, self::descendants( $id ), true ) ) {
			return new WP_Error( 'cycle', __( 'Ein Ordner kann nicht in sich selbst oder einen seiner Unterordner verschoben werden.', 'mediabees-all-in-one' ) );
		}
		$name = html_entity_decode( $term->name, ENT_QUOTES | ENT_HTML5, 'UTF-8' );
		if ( (int) $term->parent !== $parent && self::name_taken( $name, $parent, $id ) ) {
			return new WP_Error( 'exists', __( 'Im Zielordner gibt es schon einen Ordner mit diesem Namen.', 'mediabees-all-in-one' ) );
		}

		if ( (int) $term->parent !== $parent ) {
			$result = wp_update_term( $id, self::TAXONOMY, array( 'parent' => $parent ) );
			if ( is_wp_error( $result ) ) {
				return $result;
			}
		}

		// Geschwister in der gewünschten Reihenfolge durchnummerieren; unbekannte IDs ignorieren.
		$siblings = array();
		foreach ( self::all() as $folder ) {
			if ( $folder['parent'] === $parent ) {
				$siblings[] = $folder['id'];
			}
		}
		$wanted = array_values( array_intersect( array_map( 'intval', $order ), $siblings ) );
		if ( ! in_array( $id, $wanted, true ) ) {
			$wanted[] = $id;
		}
		$final = array_merge( $wanted, array_values( array_diff( $siblings, $wanted ) ) );
		foreach ( $final as $position => $folder_id ) {
			update_term_meta( $folder_id, self::ORDER_META, $position );
		}
		return true;
	}

	/**
	 * Dateien einem Ordner zuweisen (0 = „Ohne Ordner“). Jede Datei liegt in höchstens einem Ordner.
	 *
	 * @param int[] $attachment_ids Anhänge.
	 * @param int   $folder         Ordner-ID oder 0.
	 * @return int|WP_Error Anzahl der verschobenen Dateien.
	 */
	public static function assign( array $attachment_ids, int $folder ) {
		if ( $folder > 0 && ! self::exists( $folder ) ) {
			return new WP_Error( 'missing', __( 'Den Ordner gibt es nicht mehr.', 'mediabees-all-in-one' ) );
		}
		$count = 0;
		wp_defer_term_counting( true );
		foreach ( array_unique( array_map( 'intval', $attachment_ids ) ) as $id ) {
			if ( $id <= 0 || 'attachment' !== get_post_type( $id ) ) {
				continue;
			}
			// Nur Dateien, die man auch bearbeiten darf (Autoren: eigene; Redakteure/Admins: alle).
			if ( ! current_user_can( 'edit_post', $id ) ) {
				continue;
			}
			$result = wp_set_object_terms( $id, $folder > 0 ? array( $folder ) : array(), self::TAXONOMY, false );
			if ( ! is_wp_error( $result ) ) {
				++$count;
			}
		}
		wp_defer_term_counting( false );
		return $count;
	}

	/**
	 * Ordner einer Datei (0 = keiner).
	 *
	 * @param int $attachment_id Anhang.
	 */
	public static function folder_of( int $attachment_id ): int {
		// get_the_terms() nutzt den Zwischenspeicher, den Mediathek-Abfragen schon gefüllt haben.
		$terms = get_the_terms( $attachment_id, self::TAXONOMY );
		return is_array( $terms ) && $terms ? (int) $terms[0]->term_id : 0;
	}

	/**
	 * Ordner als eingerückte Liste (für Auswahlfelder), in Baum-Reihenfolge.
	 *
	 * @param int[] $exclude Ordner (samt Unterordnern), die fehlen sollen.
	 * @return array<int, array{id:int, name:string, depth:int}>
	 */
	public static function flat_tree( array $exclude = array() ): array {
		$by_parent = array();
		foreach ( self::all() as $folder ) {
			$by_parent[ $folder['parent'] ][] = $folder;
		}
		$out  = array();
		$walk = static function ( int $parent, int $depth ) use ( &$walk, &$out, $by_parent, $exclude ): void {
			foreach ( $by_parent[ $parent ] ?? array() as $folder ) {
				if ( in_array( $folder['id'], $exclude, true ) ) {
					continue;
				}
				$out[] = array(
					'id'    => $folder['id'],
					'name'  => $folder['name'],
					'depth' => $depth,
				);
				if ( $depth < 50 ) {
					$walk( $folder['id'], $depth + 1 );
				}
			}
		};
		$walk( 0, 0 );
		return $out;
	}

	/**
	 * Optionen für ein Auswahlfeld („— Ohne Ordner —“ plus eingerückte Ordner).
	 *
	 * @param int  $selected  Ausgewählter Ordner.
	 * @param bool $with_none „Ohne Ordner“ anbieten.
	 */
	public static function select_options( int $selected, bool $with_none = true ): string {
		$html = $with_none ? '<option value="0"' . selected( $selected, 0, false ) . '>' . esc_html__( '— Ohne Ordner —', 'mediabees-all-in-one' ) . '</option>' : '';
		foreach ( self::flat_tree() as $folder ) {
			$html .= '<option value="' . esc_attr( (string) $folder['id'] ) . '"' . selected( $selected, $folder['id'], false ) . '>'
				. str_repeat( '&nbsp;&nbsp;&nbsp;', $folder['depth'] ) . esc_html( $folder['name'] ) . '</option>';
		}
		return $html;
	}
}
