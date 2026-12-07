<?php
/**
 * Wechsel zu Yoast SEO oder Rank Math: schreibt die SEO-Angaben der Seiten in die Felder,
 * die das andere Plugin nutzt. Installiert man es danach, sind die Angaben sofort da.
 * Vorhandene Angaben des anderen Plugins bleiben unverändert.
 *
 * @package MediaBees\AIO
 */

namespace MediaBees\AIO\Modules\Seo;

use WP_Error;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Export für Yoast SEO / Rank Math.
 */
final class Exporter {

	/**
	 * Einträge pro Abfrage.
	 */
	private const BATCH = 200;

	/**
	 * Export ausführen.
	 *
	 * @param string $target yoast oder rankmath.
	 * @return array<string, int>|WP_Error Anzahl pro Feld und „posts“.
	 */
	public static function run( string $target ) {
		if ( ! in_array( $target, Importer::SOURCES, true ) ) {
			return new WP_Error( 'mbaio_target', __( 'Unbekanntes Ziel.', 'mediabees-all-in-one' ) );
		}
		$keys  = Importer::keys( $target );
		$stats = array(
			'posts'       => 0,
			'title'       => 0,
			'description' => 0,
			'keywords'    => 0,
			'canonical'   => 0,
			'robots'      => 0,
			'social'      => 0,
		);

		// Eine einfache Abfrage statt vieler Meta-Verknüpfungen (schnell auch bei vielen Seiten).
		global $wpdb;
		$meta_keys = array( Meta::TITLE, Meta::DESCRIPTION, Meta::KEYWORDS, Meta::CANONICAL, Meta::NOINDEX, Meta::NOFOLLOW, Meta::OG_TITLE, Meta::OG_DESC, Meta::OG_IMAGE );
		$types     = Meta::post_types();
		$statuses  = array( 'publish', 'future', 'draft', 'pending', 'private' );
		$last      = 0;
		do {
			$ids = $wpdb->get_col( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Einmalige Aktion im Backend.
				$wpdb->prepare(
					"SELECT DISTINCT p.ID FROM {$wpdb->posts} p INNER JOIN {$wpdb->postmeta} m ON m.post_id = p.ID
					WHERE p.ID > %d AND m.meta_key IN (" . implode( ',', array_fill( 0, count( $meta_keys ), '%s' ) ) . ')
					AND p.post_type IN (' . implode( ',', array_fill( 0, count( $types ), '%s' ) ) . ')
					AND p.post_status IN (' . implode( ',', array_fill( 0, count( $statuses ), '%s' ) ) . ')
					ORDER BY p.ID ASC LIMIT %d',
					array_merge( array( $last ), $meta_keys, $types, $statuses, array( self::BATCH ) )
				)
			);
			$ids = array_map( 'intval', (array) $ids );
			foreach ( $ids as $id ) {
				if ( self::export_post( $id, $target, $keys, $stats ) ) {
					++$stats['posts'];
				}
				$last = $id;
			}
		} while ( count( $ids ) === self::BATCH );

		return $stats;
	}

	/**
	 * Ein Beitrag.
	 *
	 * @param int                   $id     Beitrags-ID.
	 * @param string                $target Ziel.
	 * @param array<string, string> $keys   Feldnamen des Ziels.
	 * @param array<string, int>    $stats  Zähler.
	 * @return bool Wurde etwas geschrieben?
	 */
	private static function export_post( int $id, string $target, array $keys, array &$stats ): bool {
		$keywords = Meta::get_keywords( $id );
		$done     = array();

		// Schreibt nur, wenn das Feld beim Ziel noch leer ist; merkt sich die Gruppe für die Zählung.
		$write = static function ( string $key, $value, string $group ) use ( $id, &$done ): void {
			if ( '' === $value || array() === $value || null === $value ) {
				return;
			}
			$current = get_post_meta( $id, $key, true );
			if ( '' !== $current && array() !== $current && false !== $current && null !== $current ) {
				return;
			}
			update_post_meta( $id, $key, wp_slash( $value ) );
			$done[ $group ] = true;
		};

		$write( $keys['title'], Meta::get_title( $id ), 'title' );
		$write( $keys['desc'], Meta::get_description( $id ), 'description' );
		$write( $keys['canonical'], Meta::get_canonical( $id ), 'canonical' );

		$noindex  = Meta::get_flag( $id, Meta::NOINDEX );
		$nofollow = Meta::get_flag( $id, Meta::NOFOLLOW );

		if ( 'yoast' === $target ) {
			if ( $keywords ) {
				$write( $keys['kw'], $keywords[0], 'keywords' );
				$more = array();
				foreach ( array_slice( $keywords, 1 ) as $keyword ) {
					$more[] = array(
						'keyword' => $keyword,
						'score'   => 0,
					);
				}
				if ( $more ) {
					// Weitere Keywords nutzt nur Yoast Premium – in der Gratisversion stört das Feld nicht.
					$write( $keys['kws'], (string) wp_json_encode( $more, JSON_UNESCAPED_UNICODE ), 'keywords' );
				}
			}
			if ( $noindex ) {
				$write( $keys['noindex'], '1', 'robots' );
			}
			if ( $nofollow ) {
				$write( $keys['nofollow'], '1', 'robots' );
			}
		} else {
			if ( $keywords ) {
				$write( $keys['kw'], implode( ',', array_map( static fn( $k ) => str_replace( ',', ' ', $k ), $keywords ) ), 'keywords' );
			}
			if ( $noindex || $nofollow ) {
				$robots = array( $noindex ? 'noindex' : 'index' );
				if ( $nofollow ) {
					$robots[] = 'nofollow';
				}
				$write( $keys['robots'], $robots, 'robots' );
			}
		}

		$write( $keys['og_title'], Meta::get_og_title( $id ), 'social' );
		$write( $keys['og_desc'], Meta::get_og_description( $id ), 'social' );
		$image = Meta::get_og_image( $id );
		if ( $image > 0 ) {
			$url = wp_get_attachment_url( $image );
			if ( is_string( $url ) && '' !== $url ) {
				$write( $keys['og_image'], $url, 'social' );
				$write( $keys['og_img_id'], (string) $image, 'social' );
			}
		}

		foreach ( array_keys( $done ) as $group ) {
			++$stats[ $group ];
		}
		return (bool) $done;
	}
}
