<?php
/**
 * Backup-Status (WPvivid).
 *
 * @package MediaBees\AIO
 */

namespace MediaBees\AIO\Modules\Connector;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Backups.
 */
final class Backups {

	/**
	 * Alle gefundenen Backups (pro Aufruf zwischengespeichert).
	 *
	 * @var array<int, array<string, mixed>>|null
	 */
	private static ?array $cache = null;

	/**
	 * Daten sammeln.
	 *
	 * @return array<string, mixed>
	 */
	public static function collect(): array {
		self::$cache = null;
		return array(
			'wpvivid_installed'  => self::is_wpvivid_installed(),
			'wpvivid_active'     => self::is_wpvivid_active(),
			'backup_dir'         => self::backup_dir(),
			'last_backup'        => self::last_backup(),
			'last_backup_human'  => self::last_backup_human(),
			'backups_this_month' => self::count_in_month( gmdate( 'Y-m' ) ),
			'backups_last_month' => self::count_in_month( gmdate( 'Y-m', (int) strtotime( 'first day of last month' ) ) ),
			'backup_destination' => self::destination(),
			'backup_list'        => self::backup_list( 10 ),
			'collected_at'       => current_time( 'c' ),
		);
	}

	/**
	 * WPvivid installiert?
	 */
	public static function is_wpvivid_installed(): bool {
		return file_exists( WP_PLUGIN_DIR . '/wpvivid-backuprestore/wpvivid-backuprestore.php' )
			|| file_exists( WP_PLUGIN_DIR . '/wpvivid-backup-pro/wpvivid.php' );
	}

	/**
	 * WPvivid aktiv?
	 */
	public static function is_wpvivid_active(): bool {
		if ( ! function_exists( 'is_plugin_active' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}
		return is_plugin_active( 'wpvivid-backuprestore/wpvivid-backuprestore.php' )
			|| is_plugin_active( 'wpvivid-backup-pro/wpvivid.php' );
	}

	/**
	 * Backup-Ordner von WPvivid (Standard: wp-content/wpvividbackups/, einstellbar).
	 */
	private static function backup_dir(): ?string {
		$setting = get_option( 'wpvivid_backup_setting', array() );
		if ( is_array( $setting ) && ! empty( $setting['backup_dir'] ) && is_string( $setting['backup_dir'] ) && is_dir( $setting['backup_dir'] ) ) {
			return $setting['backup_dir'];
		}
		$setting2 = get_option( 'wpvivid_setting', array() );
		if ( is_array( $setting2 ) && ! empty( $setting2['backup_to'] ) && is_string( $setting2['backup_to'] ) && is_dir( $setting2['backup_to'] ) ) {
			return $setting2['backup_to'];
		}
		foreach ( array( WP_CONTENT_DIR . '/wpvividbackups', WP_CONTENT_DIR . '/wpvivid' ) as $dir ) {
			if ( is_dir( $dir ) ) {
				return $dir;
			}
		}
		$uploads = wp_upload_dir( null, false );
		$path    = $uploads['basedir'] . '/wpvividbackups';
		return is_dir( $path ) ? $path : null;
	}

	/**
	 * Alle Backups (neueste zuerst): Unterordner im Backup-Ordner plus Einträge aus der WPvivid-Datenbank.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private static function all_backups(): array {
		if ( null !== self::$cache ) {
			return self::$cache;
		}
		$backups = array();
		$dir     = self::backup_dir();
		$items   = $dir ? scandir( $dir ) : false;

		if ( is_array( $items ) ) {
			foreach ( $items as $item ) {
				if ( '.' === $item || '..' === $item ) {
					continue;
				}
				$full_path = $dir . '/' . $item;
				if ( ! is_dir( $full_path ) ) {
					continue;
				}

				$ts   = null;
				$type = 'manual';

				$info_file = $full_path . '/info.json';
				if ( is_readable( $info_file ) ) {
					$info = json_decode( (string) file_get_contents( $info_file ), true ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Lokale Datei.
					if ( is_array( $info ) ) {
						$ts   = $info['backup_time'] ?? $info['time'] ?? null;
						$type = $info['type'] ?? $info['backup_type'] ?? 'manual';
					}
				}

				// Ordnername enthält oft das Datum, z. B. „wpvivid_backup_20260608_1953“.
				if ( ! $ts ) {
					if ( preg_match( '/(\d{4})(\d{2})(\d{2})_(\d{2})(\d{2})/', $item, $m ) ) {
						$ts = gmmktime( (int) $m[4], (int) $m[5], 0, (int) $m[2], (int) $m[3], (int) $m[1] );
					} elseif ( preg_match( '/(\d{4})-(\d{2})-(\d{2})/', $item, $m ) ) {
						$ts = gmmktime( 0, 0, 0, (int) $m[2], (int) $m[3], (int) $m[1] );
					}
				}
				if ( ! $ts ) {
					$ts = filemtime( $full_path );
				}

				if ( $ts && is_numeric( $ts ) ) {
					$backups[] = array(
						'timestamp' => (int) $ts,
						'type'      => strtolower( is_scalar( $type ) ? (string) $type : 'manual' ),
						'folder'    => $item,
						'remote'    => false,
					);
				}
			}
		}

		foreach ( array( 'wpvivid_backup_task_list', 'wpvivid_backup_list' ) as $option ) {
			$tasks = get_option( $option, array() );
			if ( ! is_array( $tasks ) ) {
				continue;
			}
			foreach ( $tasks as $task ) {
				if ( ! is_array( $task ) ) {
					continue;
				}
				$ts   = $task['data']['backup_time'] ?? $task['time'] ?? 0;
				$type = $task['data']['type'] ?? $task['type'] ?? 'manual';
				if ( $ts && is_numeric( $ts ) && ! self::timestamp_exists( $backups, (int) $ts ) ) {
					$backups[] = array(
						'timestamp' => (int) $ts,
						'type'      => strtolower( is_scalar( $type ) ? (string) $type : 'manual' ),
						'folder'    => '',
						'remote'    => ! empty( $task['data']['remote'] ),
					);
				}
			}
		}

		usort(
			$backups,
			static function ( array $a, array $b ): int {
				return $b['timestamp'] <=> $a['timestamp'];
			}
		);
		self::$cache = $backups;
		return $backups;
	}

	/**
	 * Gibt es schon ein Backup zu dieser Zeit (weniger als eine Minute Abstand)?
	 *
	 * @param array<int, array<string, mixed>> $backups Backups.
	 * @param int                              $ts      Zeitstempel.
	 */
	private static function timestamp_exists( array $backups, int $ts ): bool {
		foreach ( $backups as $b ) {
			if ( abs( $b['timestamp'] - $ts ) < 60 ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Letztes Backup (ISO 8601).
	 */
	private static function last_backup(): ?string {
		$backups = self::all_backups();
		return $backups ? gmdate( 'c', $backups[0]['timestamp'] ) : null;
	}

	/**
	 * Letztes Backup als „vor … “.
	 */
	private static function last_backup_human(): ?string {
		$last = self::last_backup();
		if ( ! $last ) {
			return null;
		}
		$diff = time() - (int) strtotime( $last );
		if ( $diff < HOUR_IN_SECONDS ) {
			return 'vor weniger als 1 Stunde';
		}
		if ( $diff < DAY_IN_SECONDS ) {
			return 'vor ' . round( $diff / HOUR_IN_SECONDS ) . ' Stunden';
		}
		if ( $diff < WEEK_IN_SECONDS ) {
			return 'vor ' . round( $diff / DAY_IN_SECONDS ) . ' Tagen';
		}
		return 'vor ' . round( $diff / WEEK_IN_SECONDS ) . ' Wochen';
	}

	/**
	 * Anzahl Backups in einem Monat.
	 *
	 * @param string $year_month JJJJ-MM.
	 */
	private static function count_in_month( string $year_month ): int {
		$count = 0;
		foreach ( self::all_backups() as $b ) {
			if ( gmdate( 'Y-m', $b['timestamp'] ) === $year_month ) {
				++$count;
			}
		}
		return $count;
	}

	/**
	 * Liste der letzten Backups.
	 *
	 * @param int $limit Anzahl.
	 * @return array<int, array<string, mixed>>
	 */
	private static function backup_list( int $limit ): array {
		$result = array();
		foreach ( array_slice( self::all_backups(), 0, $limit ) as $b ) {
			$result[] = array(
				'date'   => gmdate( 'd.m.Y H:i', $b['timestamp'] ),
				'type'   => ucfirst( (string) $b['type'] ),
				'remote' => (bool) $b['remote'],
			);
		}
		return $result;
	}

	/**
	 * Backup-Ziel.
	 */
	private static function destination(): ?string {
		if ( ! self::is_wpvivid_installed() ) {
			return null;
		}
		$options = get_option( 'wpvivid_remote_storage', array() );
		if ( empty( $options ) || ! is_array( $options ) ) {
			return 'lokal';
		}
		foreach ( $options as $key => $storage ) {
			if ( is_array( $storage ) && ! empty( $storage['enable'] ) ) {
				return (string) $key;
			}
		}
		return 'lokal';
	}
}
