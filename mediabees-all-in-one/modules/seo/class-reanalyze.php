<?php
/**
 * Bewertungen nach einer Änderung der Analyse neu berechnen – im Hintergrund, in kleinen
 * Paketen per WP-Cron, damit das Update die Website nicht ausbremst.
 *
 * @package MediaBees\AIO
 */

namespace MediaBees\AIO\Modules\Seo;

use WP_Post;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Neuberechnung im Hintergrund.
 */
final class Reanalyze {

	/**
	 * Cron-Hook.
	 */
	public const HOOK = 'mbaio_seo_reanalyze';

	/**
	 * Option mit der zuletzt bearbeiteten Beitrags-ID.
	 */
	public const OPTION = 'mbaio_seo_reanalyze_from';

	/**
	 * Einträge pro Paket.
	 */
	private const BATCH = 20;

	/**
	 * Neuberechnung einplanen (z. B. beim Update).
	 */
	public static function schedule(): void {
		update_option( self::OPTION, 0, false );
		if ( ! wp_next_scheduled( self::HOOK ) ) {
			wp_schedule_single_event( time() + 60, self::HOOK );
		}
	}

	/**
	 * Hook registrieren.
	 */
	public static function register(): void {
		add_action( self::HOOK, array( self::class, 'run' ) );
	}

	/**
	 * Ein Paket: Seiten und Beiträge mit Fokus-Keyword neu bewerten.
	 */
	public static function run(): void {
		$from = get_option( self::OPTION, null );
		if ( null === $from || false === $from ) {
			return;
		}
		global $wpdb;
		$ids = $wpdb->get_col( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Einmalige Neuberechnung in Paketen.
			$wpdb->prepare(
				"SELECT DISTINCT p.ID FROM {$wpdb->posts} p INNER JOIN {$wpdb->postmeta} m ON m.post_id = p.ID AND m.meta_key = %s
				WHERE p.ID > %d AND p.post_type IN ('page','post') AND p.post_status NOT IN ('trash','auto-draft','inherit')
				ORDER BY p.ID ASC LIMIT %d",
				Meta::KEYWORDS,
				(int) $from,
				self::BATCH
			)
		);
		$last = (int) $from;
		foreach ( array_map( 'intval', (array) $ids ) as $id ) {
			$post = get_post( $id );
			if ( $post instanceof WP_Post ) {
				Analysis::store( $post );
			}
			$last = $id;
		}
		if ( count( (array) $ids ) < self::BATCH ) {
			delete_option( self::OPTION );
			return;
		}
		update_option( self::OPTION, $last, false );
		wp_schedule_single_event( time() + 30, self::HOOK );
	}

	/**
	 * Aufräumen (Deinstallation).
	 */
	public static function clear(): void {
		delete_option( self::OPTION );
		wp_clear_scheduled_hook( self::HOOK );
	}
}
