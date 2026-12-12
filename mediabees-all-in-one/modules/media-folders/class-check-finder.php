<?php
/**
 * Medien-Prüfung: Fundstellen von Dateien suchen.
 *
 * Verwendet (Stufe 2):
 * - Beiträge aller Arten außer Revisionen (veröffentlicht, geplant, Entwurf, ausstehend, privat):
 *   Inhalt (Adressen, Block-IDs, wp-image-123, [gallery ids]), Elementor-Daten und
 *   -Seiteneinstellungen (Bild-/Video-/Icon-/Galerie-Felder mit ID, alle Adressen),
 *   Beitragsbild, Produktgalerie, SEO-Bild, ACF-Felder, Menüpunkte, jede volle Upload-Adresse in
 *   einem Feld des Beitrags.
 * - Website-Icon, Theme (Logo, Kopfbild, Hintergrund), Widgets, eigene Einstellungen, Elementor-Einstellungen,
 *   WooCommerce-Platzhalter, Kategoriebilder.
 * Unsicher (Stufe 1): volle Upload-Adresse in Einstellungen anderer Plugins, reiner Dateiname
 * irgendwo (ohne Pfad).
 *
 * @package MediaBees\AIO
 */

namespace MediaBees\AIO\Modules\Media_Folders;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Suche nach Fundstellen.
 */
final class Check_Finder {

	/**
	 * Beitragsstatus, die als „in Gebrauch“ gelten.
	 */
	public const STATUSES = array( 'publish', 'future', 'draft', 'pending', 'private' );

	/**
	 * Beitragsarten, die nicht durchsucht werden.
	 */
	public const SKIP_TYPES = array( 'attachment', 'revision', 'customize_changeset', 'oembed_cache', 'user_request' );

	/**
	 * Felder ohne Dateibezug.
	 */
	private const SKIP_META = array( '_edit_lock', '_edit_last', '_wp_old_slug', '_wp_old_date', '_encloseme', '_pingme', '_wp_trash_meta_status', '_wp_trash_meta_time', '_wp_desired_post_slug', '_wp_page_template', '_elementor_version', '_elementor_pro_version', '_elementor_edit_mode', '_elementor_template_type', '_elementor_controls_usage', '_elementor_css', '_mbaio_sem', '_mbaio_sem_scan' );

	/**
	 * Einstellungen, die nicht durchsucht werden.
	 */
	public const SKIP_OPTIONS_LIKE = array( '\_transient\_%', '\_site\_transient\_%', 'mbaio\_mc\_%' );
	public const SKIP_OPTIONS      = array( 'cron', 'rewrite_rules', 'recently_edited', 'uninstall_plugins', 'active_plugins' );

	/**
	 * Schlüssel, deren Zahl in bekannten Einstellungen eine Datei-ID ist.
	 */
	private const ID_KEYS = '~(?:^|_)(?:image|logo|icon|attachment_id|attachment|media|img|bild|custom_logo|thumbnail_id)(?:_id)?$~i';

	/* ---------------------------------------------------------------------
	 * Text
	 * ------------------------------------------------------------------- */

	/**
	 * Dateien in einem Text (Adressen und reine Dateinamen).
	 *
	 * @param string      $text  Text (HTML, JSON, serialisiert …).
	 * @param Check_Index $index Verzeichnis.
	 * @return array{0:int[], 1:int[]} [über den Pfad gefunden, nur über den Namen gefunden].
	 */
	public static function scan_text( string $text, Check_Index $index ): array {
		if ( '' === $text || false === strpos( $text, '.' ) ) {
			return array( array(), array() );
		}
		$text = str_replace( '\\/', '/', $text );
		if ( false !== strpos( $text, '%' ) ) {
			$text = rawurldecode( $text );
		}
		$paths = array();
		if ( '' !== $index->base_path && false !== stripos( $text, $index->base_path . '/' ) ) {
			$re = '~' . preg_quote( $index->base_path, '~' ) . '/([^\s"\'<>()\\\\?#;,|]+?\.(?:' . Check_Index::EXT . '))(?![a-z0-9])~i';
			if ( preg_match_all( $re, $text, $m ) ) {
				foreach ( $m[1] as $rel ) {
					$id = self::lookup_path( $rel, $index );
					if ( $id ) {
						$paths[ $id ] = $id;
					}
				}
				// Gefundene Pfade entfernen, damit gleichnamige Dateien anderer Monate nicht über den Namen passen.
				$text = (string) preg_replace( $re, ' ', $text );
			}
		}
		$names = array();
		if ( preg_match_all( '~(?<![\pL\pN_%.+-])([\pL\pN][\pL\pN_.+-]*\.(?:' . Check_Index::EXT . '))(?![\pL\pN])~iu', $text, $m ) ) {
			foreach ( $m[1] as $name ) {
				foreach ( $index->names[ strtolower( $name ) ] ?? array() as $id ) {
					if ( ! isset( $paths[ $id ] ) ) {
						$names[ $id ] = $id;
					}
				}
			}
		}
		return array( array_values( $paths ), array_values( $names ) );
	}

	/**
	 * Pfad im Upload-Ordner → Datei. Auch Größen, die nicht in den Metadaten stehen
	 * (z. B. „-1024x768“, „-scaled“, bearbeitete „-e1712345678“, angehängtes „.webp“).
	 *
	 * @param string      $rel   Pfad.
	 * @param Check_Index $index Verzeichnis.
	 */
	private static function lookup_path( string $rel, Check_Index $index ): int {
		$key = strtolower( ltrim( $rel, '/' ) );
		if ( isset( $index->paths[ $key ] ) ) {
			return $index->paths[ $key ];
		}
		$try = array(
			(string) preg_replace( '~\.(?:webp|avif)$~', '', $key ),
			(string) preg_replace( '~-(?:\d+x\d+|scaled|rotated|e\d{10,})(?=\.[a-z0-9]+$)~', '', $key ),
		);
		$try[] = (string) preg_replace( '~-(?:\d+x\d+|scaled|rotated|e\d{10,})(?=\.[a-z0-9]+$)~', '', $try[0] );
		foreach ( $try as $candidate ) {
			if ( isset( $index->paths[ $candidate ] ) ) {
				return $index->paths[ $candidate ];
			}
		}
		return 0;
	}

	/**
	 * Datei-IDs im Beitragsinhalt (Block-Editor, klassischer Editor, Galerie-Shortcode).
	 *
	 * @param string $content Inhalt.
	 * @return int[]
	 */
	public static function content_ids( string $content ): array {
		$ids = array();
		if ( preg_match_all( '~\bwp-image-(\d+)~', $content, $m ) ) {
			array_push( $ids, ...array_map( 'intval', $m[1] ) );
		}
		if ( false !== strpos( $content, '<!-- wp:' ) && preg_match_all( '~<!--\s+wp:(?:core/)?(image|gallery|cover|media-text|video|audio|file)\s+(\{.*?\})\s+/?-->~s', $content, $m, PREG_SET_ORDER ) ) {
			foreach ( $m as $block ) {
				$attrs = json_decode( $block[2], true );
				if ( ! is_array( $attrs ) ) {
					continue;
				}
				foreach ( array( 'id', 'mediaId' ) as $key ) {
					if ( isset( $attrs[ $key ] ) && is_numeric( $attrs[ $key ] ) ) {
						$ids[] = (int) $attrs[ $key ];
					}
				}
				if ( isset( $attrs['ids'] ) && is_array( $attrs['ids'] ) ) {
					array_push( $ids, ...array_map( 'intval', $attrs['ids'] ) );
				}
			}
		}
		if ( preg_match_all( '~\[gallery[^\]]*\bids\s*=\s*["\']?([\d,\s]+)~i', $content, $m ) ) {
			foreach ( $m[1] as $list ) {
				array_push( $ids, ...array_map( 'intval', explode( ',', $list ) ) );
			}
		}
		return array_values( array_unique( array_filter( $ids ) ) );
	}

	/**
	 * Datei-IDs in Elementor-Daten: jedes Feld mit „id“ und „url“ (Bild, Hintergrund,
	 * Galerie, Video aus der Mediathek, eigenes SVG-Icon, Lottie …).
	 *
	 * @param mixed $node Daten.
	 * @param int[] $ids  Gefundene IDs.
	 */
	public static function elementor_ids( $node, array &$ids ): void {
		if ( ! is_array( $node ) ) {
			return;
		}
		if ( isset( $node['id'], $node['url'] ) && is_numeric( $node['id'] ) && is_string( $node['url'] ) ) {
			$ids[] = (int) $node['id'];
		}
		foreach ( $node as $child ) {
			if ( is_array( $child ) ) {
				self::elementor_ids( $child, $ids );
			}
		}
	}

	/**
	 * Zahlen aus einem Feldwert (Zahl, Liste „1,2,3“, serialisiertes Array).
	 *
	 * @param mixed $value Wert.
	 * @return int[]
	 */
	private static function ints( $value ): array {
		$value = maybe_unserialize( $value );
		$out   = array();
		if ( is_array( $value ) ) {
			array_walk_recursive(
				$value,
				static function ( $v ) use ( &$out ) {
					if ( is_numeric( $v ) ) {
						$out[] = (int) $v;
					}
				}
			);
		} elseif ( is_scalar( $value ) ) {
			foreach ( explode( ',', (string) $value ) as $part ) {
				if ( is_numeric( trim( $part ) ) ) {
					$out[] = (int) trim( $part );
				}
			}
		}
		return array_values( array_filter( $out ) );
	}

	/**
	 * Datei-IDs unter typischen Schlüsseln (Logo, Bild, Icon …) in bekannten Einstellungen.
	 *
	 * @param mixed $data Daten.
	 * @param int[] $ids  Gefundene IDs.
	 * @param int   $depth Tiefe.
	 */
	private static function keyed_ids( $data, array &$ids, int $depth = 0 ): void {
		if ( ! is_array( $data ) || $depth > 8 ) {
			return;
		}
		foreach ( $data as $key => $value ) {
			if ( is_array( $value ) ) {
				self::keyed_ids( $value, $ids, $depth + 1 );
			} elseif ( is_string( $key ) && is_numeric( $value ) && (int) $value > 0 && preg_match( self::ID_KEYS, $key ) ) {
				$ids[] = (int) $value;
			}
		}
	}

	/* ---------------------------------------------------------------------
	 * Quellen
	 * ------------------------------------------------------------------- */

	/**
	 * Fundstellen in Beiträgen.
	 *
	 * @param int[] $post_ids Beiträge.
	 * @return array<int, array{att:int, src:string, src_id:int, src_key:string, level:int}>
	 */
	public static function posts( array $post_ids ): array {
		global $wpdb;
		$post_ids = array_values( array_filter( array_map( 'intval', $post_ids ) ) );
		if ( ! $post_ids ) {
			return array();
		}
		$index = Check_Index::get();
		$in    = implode( ',', $post_ids );
		$posts = $wpdb->get_results( "SELECT ID, post_type, post_content FROM {$wpdb->posts} WHERE ID IN ({$in})", ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- IDs als Ganzzahlen.
		$rows  = $wpdb->get_results( "SELECT post_id, meta_key, meta_value FROM {$wpdb->postmeta} WHERE post_id IN ({$in})", ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- IDs als Ganzzahlen.
		$meta  = array();
		foreach ( (array) $rows as $row ) {
			$meta[ (int) $row['post_id'] ][ (string) $row['meta_key'] ][] = (string) $row['meta_value'];
		}

		$refs = array();
		foreach ( (array) $posts as $post ) {
			$pid = (int) $post['ID'];
			$add = static function ( int $att, string $key, int $level ) use ( &$refs, $pid, $index ): void {
				if ( $index->has( $att ) ) {
					$refs[ $att . '|' . $key ] = array(
						'att'     => $att,
						'src'     => 'post',
						'src_id'  => $pid,
						'src_key' => $key,
						'level'   => max( $level, $refs[ $att . '|' . $key ]['level'] ?? 0 ),
					);
				}
			};

			$content     = (string) $post['post_content'];
			[ $p, $n ]   = self::scan_text( $content, $index );
			array_map( static fn( $id ) => $add( $id, 'content', Check_Db::USED ), $p );
			array_map( static fn( $id ) => $add( $id, 'content', Check_Db::UNCERTAIN ), $n );
			array_map( static fn( $id ) => $add( $id, 'content', Check_Db::USED ), self::content_ids( $content ) );

			$pm = $meta[ $pid ] ?? array();
			foreach ( $pm as $key => $values ) {
				if ( in_array( $key, self::SKIP_META, true ) ) {
					continue;
				}
				foreach ( $values as $value ) {
					$label = $key;
					if ( '_thumbnail_id' === $key ) {
						$add( (int) $value, 'thumbnail', Check_Db::USED );
						continue;
					}
					if ( '_product_image_gallery' === $key ) {
						array_map( static fn( $id ) => $add( $id, 'gallery', Check_Db::USED ), self::ints( $value ) );
						continue;
					}
					if ( '_mbaio_seo_og_image' === $key ) {
						$add( (int) $value, 'seo', Check_Db::USED );
						continue;
					}
					if ( 'nav_menu_item' === $post['post_type'] && 0 === strpos( $key, '_menu_item_' ) ) {
						if ( '_menu_item_object_id' === $key && 'attachment' === ( $pm['_menu_item_object'][0] ?? '' ) ) {
							$add( (int) $value, 'menu', Check_Db::USED );
						}
						$label = 'menu';
					}
					// ACF: zu jedem Feld gibt es „_feldname“ mit dem Feldschlüssel.
					if ( '_' !== $key[0] && 0 === strpos( (string) ( $pm[ '_' . $key ][0] ?? '' ), 'field_' ) ) {
						array_map( static fn( $id ) => $add( $id, 'acf:' . $key, Check_Db::USED ), self::ints( $value ) );
						$label = 'acf:' . $key;
					}
					if ( 0 === strpos( $key, '_elementor' ) ) {
						$label = 'elementor';
						$data  = '' !== $value && ( '[' === $value[0] || '{' === $value[0] ) ? json_decode( $value, true ) : maybe_unserialize( $value );
						$ids   = array();
						self::elementor_ids( $data, $ids );
						array_map( static fn( $id ) => $add( $id, 'elementor', Check_Db::USED ), $ids );
					}
					[ $p, $n ] = self::scan_text( $value, $index );
					array_map( static fn( $id ) => $add( $id, $label, Check_Db::USED ), $p );
					array_map( static fn( $id ) => $add( $id, $label, Check_Db::UNCERTAIN ), $n );
				}
			}
		}
		return array_values( $refs );
	}

	/**
	 * Gilt die Einstellung als bekannt (Fund = verwendet)?
	 *
	 * @param string $name Name.
	 */
	public static function known_option( string $name ): bool {
		return in_array( $name, array( 'site_icon', 'site_logo', 'woocommerce_placeholder_image', 'woocommerce_email_header_image' ), true )
			|| (bool) preg_match( '~^(?:theme_mods_|widget_|mbaio_|elementor_|sidebars_widgets$)~', $name );
	}

	/**
	 * Fundstellen in Einstellungen.
	 *
	 * @param array<int, array{option_id:int|string, option_name:string, option_value:string}> $rows Einstellungen.
	 * @return array<int, array{att:int, src:string, src_id:int, src_key:string, level:int}>
	 */
	public static function options( array $rows ): array {
		$index = Check_Index::get();
		$refs  = array();
		foreach ( $rows as $row ) {
			$name  = (string) $row['option_name'];
			$value = (string) $row['option_value'];
			$known = self::known_option( $name );
			$add   = static function ( int $att, int $level ) use ( &$refs, $name, $index, $row ): void {
				if ( $index->has( $att ) ) {
					$refs[ $att . '|' . $name ] = array(
						'att'     => $att,
						'src'     => 'option',
						'src_id'  => (int) $row['option_id'],
						'src_key' => $name,
						'level'   => max( $level, $refs[ $att . '|' . $name ]['level'] ?? 0 ),
					);
				}
			};
			if ( in_array( $name, array( 'site_icon', 'site_logo', 'woocommerce_placeholder_image' ), true ) && is_numeric( $value ) ) {
				$add( (int) $value, Check_Db::USED );
			}
			if ( $known && is_serialized( $value ) ) {
				$ids = array();
				self::keyed_ids( maybe_unserialize( $value ), $ids );
				array_map( static fn( $id ) => $add( $id, Check_Db::USED ), $ids );
			}
			[ $p, $n ] = self::scan_text( $value, $index );
			array_map( static fn( $id ) => $add( $id, $known ? Check_Db::USED : Check_Db::UNCERTAIN ), $p );
			array_map( static fn( $id ) => $add( $id, Check_Db::UNCERTAIN ), $n );
		}
		return array_values( $refs );
	}

	/**
	 * Fundstellen in Begriffs-Feldern (z. B. Kategoriebilder).
	 *
	 * @param array<int, array{term_id:int|string, meta_key:string, meta_value:string}> $rows Felder.
	 * @return array<int, array{att:int, src:string, src_id:int, src_key:string, level:int}>
	 */
	public static function terms( array $rows ): array {
		$index = Check_Index::get();
		$refs  = array();
		foreach ( $rows as $row ) {
			$tid   = (int) $row['term_id'];
			$key   = (string) $row['meta_key'];
			$value = (string) $row['meta_value'];
			$add   = static function ( int $att, int $level ) use ( &$refs, $tid, $key, $index ): void {
				if ( $index->has( $att ) ) {
					$refs[ $att . '|' . $tid . '|' . $key ] = array(
						'att'     => $att,
						'src'     => 'term',
						'src_id'  => $tid,
						'src_key' => $key,
						'level'   => max( $level, $refs[ $att . '|' . $tid . '|' . $key ]['level'] ?? 0 ),
					);
				}
			};
			if ( preg_match( self::ID_KEYS, $key ) && is_numeric( $value ) ) {
				$add( (int) $value, Check_Db::USED );
			}
			[ $p, $n ] = self::scan_text( $value, $index );
			array_map( static fn( $id ) => $add( $id, Check_Db::USED ), $p );
			array_map( static fn( $id ) => $add( $id, Check_Db::UNCERTAIN ), $n );
		}
		return array_values( $refs );
	}
}
