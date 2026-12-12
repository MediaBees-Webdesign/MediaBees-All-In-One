<?php
/**
 * Lauftext: Einstellungen, Prüfung, Status, Zeitplan und Übernahme aus den
 * Einzel-Plugins „MediaBees Lauftext“ und „Hinweisleiste“.
 *
 * @package MediaBees\AIO
 */

namespace MediaBees\AIO\Modules\Lauftext;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Einstellungen des Lauftexts.
 */
final class Config {

	/**
	 * Option mit Texten und Einstellungen.
	 */
	public const OPTION = 'mbaio_lauftext_settings';

	/**
	 * Optionen der Einzel-Plugins (werden nur gelesen, nie verändert).
	 */
	public const STANDALONE_OPTION = 'mbl_settings';
	public const LEGACY_OPTION     = 'gzhl_settings';

	/**
	 * Hauptdateien der Einzel-Plugins (Ordnername kann abweichen).
	 */
	public const STANDALONE_FILES = array( 'mediabees-lauftext.php', 'gz-hinweisleiste.php' );

	/**
	 * Einmaliger WP-Cron-Termin zu jedem Start-/Endzeitpunkt (leert den Seiten-Cache).
	 */
	public const CRON_HOOK = 'mbaio_lauftext_boundary';

	/**
	 * Grenzen.
	 */
	public const MAX_MESSAGES = 20;
	public const MAX_TEXT     = 500;
	public const MAX_LINK     = 2048;
	public const MAX_BADGE    = 30;

	/**
	 * Zwischenspeicher für den aktuellen Request.
	 *
	 * @var array<string, mixed>|null
	 */
	private static ?array $cache = null;

	/**
	 * Standardwerte.
	 *
	 * @return array<string, mixed>
	 */
	public static function defaults(): array {
		return array(
			'enabled'        => false,
			'mode'           => 'laufband', // laufband | fest.
			'color_mode'     => 'auto',     // auto (Website-Farben) | custom.
			'colors'         => array(
				'bg'       => '',
				'fg'       => '',
				'badge_bg' => '',
				'badge_fg' => '',
			),
			'font_mode'      => 'auto',     // auto | custom.
			'font_family'    => '',
			'badge'          => 'Hinweis',
			'speed'          => 'normal',   // langsam | normal | schnell.
			'dismissible'    => false,
			'schedule_start' => '',         // Ortszeit der Website, z. B. 2026-10-03T08:00.
			'schedule_end'   => '',
			'placement'      => 'auto',     // auto | shortcode.
			'messages'       => array(),
		);
	}

	/**
	 * Aktuelle Einstellungen.
	 *
	 * @return array<string, mixed>
	 */
	public static function get(): array {
		if ( null !== self::$cache ) {
			return self::$cache;
		}
		$saved = get_option( self::OPTION, array() );
		$saved = is_array( $saved ) ? $saved : array();
		// Gespeicherte Werte sind bereits geprüft; erneut prüfen schadet nicht (z. B. nach Import).
		self::$cache = self::sanitize( $saved, $saved, true );
		return self::$cache;
	}

	/**
	 * Einstellungen speichern (bereits geprüft).
	 *
	 * @param array<string, mixed> $settings Einstellungen.
	 */
	public static function save( array $settings ): void {
		update_option( self::OPTION, $settings );
		self::$cache = null;
		self::schedule_boundaries( $settings );
		self::purge_caches();
	}

	/**
	 * Zwischenspeicher verwerfen (z. B. nach einem Import).
	 */
	public static function flush(): void {
		self::$cache = null;
	}

	/**
	 * Wer den Lauftext bearbeiten darf. Standard: Redakteure und Administratoren.
	 */
	public static function capability(): string {
		$cap = apply_filters( 'mbaio_lauftext_capability', 'edit_pages' );
		return is_string( $cap ) && '' !== $cap ? $cap : 'edit_pages';
	}

	/**
	 * Darf der aktuelle Nutzer die Platzierung ändern?
	 */
	public static function can_manage_placement(): bool {
		return current_user_can( \MediaBees\AIO\Admin_Dashboard::CAPABILITY );
	}

	/**
	 * Geschwindigkeiten des Laufbands.
	 *
	 * @return array<string, array{label:string, px:int}>
	 */
	public static function speeds(): array {
		return array(
			'langsam' => array(
				'label' => __( 'Langsam', 'mediabees-all-in-one' ),
				'px'    => 40,
			),
			'normal'  => array(
				'label' => __( 'Normal', 'mediabees-all-in-one' ),
				'px'    => 60,
			),
			'schnell' => array(
				'label' => __( 'Schnell', 'mediabees-all-in-one' ),
				'px'    => 90,
			),
		);
	}

	/**
	 * Erlaubtes HTML im Text.
	 *
	 * @return array<string, array<string, bool>>
	 */
	public static function allowed_html(): array {
		return array(
			'strong' => array(),
			'b'      => array(),
			'em'     => array(),
			'i'      => array(),
		);
	}

	/* ---------------------------------------------------------------------
	 * Prüfung
	 * ------------------------------------------------------------------- */

	/**
	 * Prüft und bereinigt alle Einstellungen (Speichern, Import, Übernahme alter Daten).
	 *
	 * @param mixed                $in              Rohdaten.
	 * @param array<string, mixed> $old             Bisherige Einstellungen (für die Platzierung).
	 * @param bool                 $allow_placement Darf die Platzierung geändert werden?
	 * @return array<string, mixed>
	 */
	public static function sanitize( $in, array $old, bool $allow_placement ): array {
		$in  = is_array( $in ) ? $in : array();
		$new = self::defaults();
		$str = static function ( $arr, string $key ): string {
			return ( is_array( $arr ) && isset( $arr[ $key ] ) && is_string( $arr[ $key ] ) ) ? $arr[ $key ] : '';
		};

		$new['enabled']    = ! empty( $in['enabled'] );
		$new['mode']       = 'fest' === $str( $in, 'mode' ) ? 'fest' : 'laufband';
		$new['color_mode'] = 'custom' === $str( $in, 'color_mode' ) ? 'custom' : 'auto';
		$colors_in         = isset( $in['colors'] ) && is_array( $in['colors'] ) ? $in['colors'] : array();
		foreach ( array_keys( $new['colors'] ) as $key ) {
			$new['colors'][ $key ] = Design::hex( $str( $colors_in, $key ) );
		}
		$new['font_mode']   = 'custom' === $str( $in, 'font_mode' ) ? 'custom' : 'auto';
		$new['font_family'] = Design::clean_font( $str( $in, 'font_family' ) );
		$new['speed']       = array_key_exists( $str( $in, 'speed' ), self::speeds() ) ? $str( $in, 'speed' ) : 'normal';
		$new['badge']       = mb_substr( sanitize_text_field( $str( $in, 'badge' ) ), 0, self::MAX_BADGE );
		$new['dismissible'] = ! empty( $in['dismissible'] );

		$new['placement'] = ( isset( $old['placement'] ) && 'shortcode' === $old['placement'] ) ? 'shortcode' : 'auto';
		if ( $allow_placement && '' !== $str( $in, 'placement' ) ) {
			$new['placement'] = 'shortcode' === $str( $in, 'placement' ) ? 'shortcode' : 'auto';
		}

		$new['schedule_start'] = self::date( $str( $in, 'schedule_start' ) );
		$new['schedule_end']   = self::date( $str( $in, 'schedule_end' ) );

		$messages = isset( $in['messages'] ) && is_array( $in['messages'] ) ? $in['messages'] : array();
		foreach ( $messages as $m ) {
			if ( count( $new['messages'] ) >= self::MAX_MESSAGES ) {
				break;
			}
			if ( ! is_array( $m ) ) {
				continue;
			}
			$raw  = mb_substr( $str( $m, 'text' ), 0, self::MAX_TEXT * 2 );
			$raw  = (string) preg_replace( '/\s+/u', ' ', $raw );
			$text = trim( force_balance_tags( wp_kses( $raw, self::allowed_html() ) ) );
			if ( '' === $text ) {
				continue;
			}
			if ( mb_strlen( wp_strip_all_tags( $text ) ) > self::MAX_TEXT ) {
				$text = trim( wp_kses( mb_substr( wp_strip_all_tags( $text ), 0, self::MAX_TEXT ), array() ) );
			}
			$new['messages'][] = array(
				'text'   => $text,
				'link'   => esc_url_raw( trim( mb_substr( $str( $m, 'link' ), 0, self::MAX_LINK ) ), array( 'http', 'https', 'mailto', 'tel' ) ),
				'active' => ! empty( $m['active'] ),
				'start'  => self::date( $str( $m, 'start' ) ),
				'end'    => self::date( $str( $m, 'end' ) ),
			);
		}
		return $new;
	}

	/**
	 * Für den Einstellungs-Import (Platzierung darf übernommen werden).
	 *
	 * @param mixed $value Rohwert.
	 * @return array<string, mixed>
	 */
	public static function sanitize_import( $value ): array {
		$result = self::sanitize( $value, array(), true );
		self::$cache = null;
		return $result;
	}

	/**
	 * Datumsfeld „2026-10-03T08:00“ oder ''.
	 *
	 * @param string $value Eingabe.
	 */
	private static function date( string $value ): string {
		$value = trim( $value );
		// Manche Browser senden Sekunden mit.
		if ( preg_match( '/^(\d{4}-\d{2}-\d{2}T\d{2}:\d{2})(?::\d{2}(?:\.\d+)?)?$/', $value, $m ) && false !== date_create_immutable_from_format( 'Y-m-d\TH:i', $m[1] ) ) {
			return $m[1];
		}
		return '';
	}

	/* ---------------------------------------------------------------------
	 * Status und Zeitplan
	 * ------------------------------------------------------------------- */

	/**
	 * Aktuelle Uhrzeit der Website im Format der Datumsfelder.
	 */
	public static function now(): string {
		return current_time( 'Y-m-d\TH:i' );
	}

	/**
	 * Status eines Textes: live | aus | geplant | abgelaufen.
	 *
	 * @param array<string, mixed> $m   Text.
	 * @param string|null          $now Zeitpunkt.
	 */
	public static function message_status( array $m, ?string $now = null ): string {
		$now = $now ?? self::now();
		if ( empty( $m['active'] ) || '' === trim( (string) ( $m['text'] ?? '' ) ) ) {
			return 'aus';
		}
		if ( ! empty( $m['start'] ) && $now < $m['start'] ) {
			return 'geplant';
		}
		if ( ! empty( $m['end'] ) && $now >= $m['end'] ) {
			return 'abgelaufen';
		}
		return 'live';
	}

	/**
	 * Texte, die gerade angezeigt werden.
	 *
	 * @param array<string, mixed>|null $settings Einstellungen.
	 * @return array<int, array<string, mixed>>
	 */
	public static function visible_messages( ?array $settings = null ): array {
		$settings = $settings ?? self::get();
		$now      = self::now();
		$out      = array();
		foreach ( $settings['messages'] as $m ) {
			if ( 'live' === self::message_status( $m, $now ) ) {
				$out[] = $m;
			}
		}
		return $out;
	}

	/**
	 * Zustand der ganzen Leiste: aus | geplant | abgelaufen | an.
	 *
	 * @param array<string, mixed>|null $settings Einstellungen.
	 */
	public static function bar_status( ?array $settings = null ): string {
		$settings = $settings ?? self::get();
		$now      = self::now();
		if ( empty( $settings['enabled'] ) ) {
			return 'aus';
		}
		if ( '' !== $settings['schedule_start'] && $now < $settings['schedule_start'] ) {
			return 'geplant';
		}
		if ( '' !== $settings['schedule_end'] && $now >= $settings['schedule_end'] ) {
			return 'abgelaufen';
		}
		return 'an';
	}

	/**
	 * Leiste ist an, im Zeitplan und mindestens ein Text ist aktiv.
	 *
	 * @param array<string, mixed>|null $settings Einstellungen.
	 */
	public static function is_live( ?array $settings = null ): bool {
		$settings = $settings ?? self::get();
		return 'an' === self::bar_status( $settings ) && count( self::visible_messages( $settings ) ) > 0;
	}

	/**
	 * Datumsfeld (Ortszeit der Website) als Unix-Zeitstempel, 0 wenn leer.
	 *
	 * @param mixed $value Datumsfeld.
	 */
	public static function to_ts( $value ): int {
		if ( ! is_string( $value ) || '' === $value ) {
			return 0;
		}
		$dt = date_create_immutable_from_format( 'Y-m-d\TH:i', $value, wp_timezone() );
		return $dt ? $dt->getTimestamp() : 0;
	}

	/**
	 * Datum lesbar: „03.10.2026, 08:00“.
	 *
	 * @param mixed $value Datumsfeld.
	 */
	public static function fmt_date( $value ): string {
		$ts = self::to_ts( $value );
		return $ts ? (string) wp_date( 'd.m.Y, H:i', $ts ) : '';
	}

	/**
	 * Zu jedem künftigen Start-/Endzeitpunkt einen einmaligen WP-Cron-Termin setzen,
	 * der den Seiten-Cache leert – damit die Leiste pünktlich erscheint bzw. verschwindet.
	 *
	 * @param array<string, mixed>|null $settings Einstellungen.
	 */
	public static function schedule_boundaries( ?array $settings = null ): void {
		$settings = $settings ?? self::get();
		wp_unschedule_hook( self::CRON_HOOK );
		$times = array( $settings['schedule_start'], $settings['schedule_end'] );
		foreach ( $settings['messages'] as $m ) {
			$times[] = $m['start'] ?? '';
			$times[] = $m['end'] ?? '';
		}
		$now = time();
		$ts  = array();
		foreach ( $times as $time ) {
			$time = self::to_ts( $time );
			if ( $time > $now ) {
				$ts[ $time ] = $time;
			}
		}
		sort( $ts );
		foreach ( array_slice( $ts, 0, 50 ) as $time ) {
			wp_schedule_single_event( $time + 5, self::CRON_HOOK, array( $time ) );
		}
	}

	/**
	 * Seiten-Cache gängiger Cache-Plugins leeren.
	 */
	public static function purge_caches(): void {
		if ( function_exists( 'rocket_clean_domain' ) ) {
			rocket_clean_domain();
		}
		if ( function_exists( 'w3tc_flush_all' ) ) {
			w3tc_flush_all();
		}
		if ( function_exists( 'wp_cache_clear_cache' ) ) {
			wp_cache_clear_cache();
		}
		if ( function_exists( 'sg_cachepress_purge_cache' ) ) {
			sg_cachepress_purge_cache();
		}
		do_action( 'litespeed_purge_all' );
		do_action( 'breeze_clear_all_cache' );
		if ( class_exists( 'autoptimizeCache' ) && method_exists( 'autoptimizeCache', 'clearall' ) ) {
			\autoptimizeCache::clearall();
		}
		/**
		 * Eigene Cache-Leerung ergänzen.
		 */
		do_action( 'mbaio_lauftext_purge_caches' );
	}

	/* ---------------------------------------------------------------------
	 * Übernahme aus den Einzel-Plugins
	 * ------------------------------------------------------------------- */

	/**
	 * Legt die Einstellungen an – beim ersten Mal mit Texten und Einstellungen aus
	 * „MediaBees Lauftext“ bzw. „Hinweisleiste“. Gibt zurück, woher die Daten stammen.
	 */
	public static function maybe_import(): string {
		if ( false !== get_option( self::OPTION, false ) ) {
			return '';
		}
		$source = '';
		$new    = self::defaults();

		$standalone = get_option( self::STANDALONE_OPTION, false );
		$legacy     = get_option( self::LEGACY_OPTION, false );
		if ( is_array( $standalone ) ) {
			$new    = self::sanitize( $standalone, $standalone, true );
			$source = 'MediaBees Lauftext';
		} elseif ( is_array( $legacy ) ) {
			$new       = self::sanitize( $legacy, $legacy, true );
			$old_style = isset( $legacy['style'] ) && is_string( $legacy['style'] ) ? $legacy['style'] : '';
			$presets   = Design::presets();
			if ( isset( $presets[ $old_style ] ) && 'rot' !== $old_style ) {
				$new['color_mode'] = 'custom';
				$new['colors']     = array_intersect_key( $presets[ $old_style ], $new['colors'] );
			}
			$source = 'Hinweisleiste';
		}

		add_option( self::OPTION, $new );
		self::$cache = null;
		self::schedule_boundaries( $new );
		return $source;
	}

	/**
	 * Aktive Einzel-Plugins (Pfade relativ zum Plugin-Ordner).
	 *
	 * @return string[]
	 */
	public static function active_standalone_plugins(): array {
		$active = (array) get_option( 'active_plugins', array() );
		$found  = array();
		foreach ( $active as $file ) {
			if ( is_string( $file ) && in_array( basename( $file ), self::STANDALONE_FILES, true ) ) {
				$found[] = $file;
			}
		}
		return $found;
	}
}
