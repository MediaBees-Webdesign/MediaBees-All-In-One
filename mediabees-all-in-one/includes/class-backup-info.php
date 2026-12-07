<?php
/**
 * Hinweis auf das letzte Backup (WPvivid) vor endgültigen Löschaktionen
 * (Medien-Prüfung, Datenbank aufräumen).
 *
 * @package MediaBees\AIO
 */

namespace MediaBees\AIO;

use MediaBees\AIO\Modules\Enhancements\Dashboard_Card;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Backup-Hinweis.
 */
final class Backup_Info {

	/**
	 * Text und ob gewarnt werden soll (kein oder altes Backup).
	 *
	 * @param string $what Was sich nicht wiederherstellen lässt, z. B. „Gelöschte Dateien“.
	 * @return array{text:string, warn:bool}
	 */
	public static function hint( string $what ): array {
		$wpvivid = defined( 'WPVIVID_PLUGIN_VERSION' ) || class_exists( 'WPvivid' );
		if ( ! $wpvivid || ! class_exists( Dashboard_Card::class ) ) {
			return array(
				/* translators: %s: z. B. „Gelöschte Dateien“ */
				'text' => sprintf( __( '%s lassen sich nicht wiederherstellen. Vorher ein Backup erstellen.', 'mediabees-all-in-one' ), $what ),
				'warn' => true,
			);
		}
		$last = Dashboard_Card::last_backup();
		if ( null === $last ) {
			return array(
				/* translators: %s: z. B. „Gelöschte Dateien“ */
				'text' => sprintf( __( 'Kein Backup gefunden. %s lassen sich nicht wiederherstellen – vorher mit WPvivid ein Backup erstellen.', 'mediabees-all-in-one' ), $what ),
				'warn' => true,
			);
		}
		$old = ( time() - $last['time'] ) > 7 * DAY_IN_SECONDS;
		return array(
			/* translators: 1: Datum und Uhrzeit, 2: z. B. „Gelöschte Dateien“ */
			'text' => sprintf( __( 'Letztes Backup: %1$s. %2$s lassen sich nur aus einem Backup wiederherstellen.', 'mediabees-all-in-one' ), (string) wp_date( get_option( 'date_format' ) . ', ' . get_option( 'time_format' ), $last['time'] ), $what ) . ( $old ? ' ' . __( 'Das ist länger als eine Woche her – besser vorher ein neues erstellen.', 'mediabees-all-in-one' ) : '' ),
			'warn' => $old,
		);
	}
}
