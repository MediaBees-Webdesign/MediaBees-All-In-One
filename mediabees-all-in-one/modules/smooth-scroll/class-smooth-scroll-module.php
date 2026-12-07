<?php
/**
 * Modul „Smooth Scroll“: weiches Scrollen mit Mausrad, Touchpad und Tastatur (Lenis).
 *
 * @package MediaBees\AIO
 */

namespace MediaBees\AIO\Modules\Smooth_Scroll;

use MediaBees\AIO\Admin_Dashboard;
use MediaBees\AIO\Module;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Smooth-Scroll-Modul.
 */
final class Smooth_Scroll_Module extends Module {

	/**
	 * Modul-ID.
	 */
	public const ID = 'smooth-scroll';

	/**
	 * Option mit den Einstellungen.
	 */
	public const SETTINGS_OPTION = 'mbaio_smooth_scroll_settings';

	/**
	 * Mitgelieferte Version von Lenis.
	 */
	public const LENIS_VERSION = '1.3.26';

	/**
	 * Grenzen der Zahlenwerte (min, max, Standard).
	 */
	public const LIMITS = array(
		'lerp'             => array( 0.01, 1.0, 0.2 ),
		'duration'         => array( 0.1, 5.0, 1.2 ),
		'wheel_multiplier' => array( 0.1, 5.0, 1.0 ),
	);

	/**
	 * {@inheritDoc}
	 */
	public static function id(): string {
		return self::ID;
	}

	/**
	 * {@inheritDoc}
	 */
	public function name(): string {
		return __( 'Smooth Scroll', 'mediabees-all-in-one' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function description(): string {
		return __( 'Weiches Scrollen mit Mausrad, Touchpad und Tastatur – auf Mobilgeräten nativ.', 'mediabees-all-in-one' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function icon(): string {
		return 'dashicons-arrow-down-alt';
	}

	/**
	 * {@inheritDoc}
	 */
	public function keywords(): array {
		return array( __( 'Smooth Scroll weich scrollen Lenis Mausrad Touchpad Tastatur Pfeiltasten Anker Easing Animation', 'mediabees-all-in-one' ) );
	}

	/**
	 * {@inheritDoc}
	 */
	public function boot(): void {
		if ( is_admin() ) {
			$this->register_admin_page();
			return;
		}
		( new Frontend() )->register();
	}

	/**
	 * {@inheritDoc}
	 */
	public function register_admin_page(): void {
		( new Settings_Page() )->register();
	}

	/**
	 * {@inheritDoc}
	 */
	public static function install_defaults(): void {
		add_option( self::SETTINGS_OPTION, self::default_settings() );
	}

	/**
	 * {@inheritDoc}
	 */
	public static function uninstall(): void {
		delete_option( self::SETTINGS_OPTION );
	}

	/**
	 * {@inheritDoc}
	 */
	public static function exportable_options(): array {
		return array( self::SETTINGS_OPTION => array( self::class, 'sanitize_settings' ) );
	}

	/**
	 * {@inheritDoc}
	 */
	public function settings_url(): ?string {
		return Admin_Dashboard::page_url( Settings_Page::SLUG );
	}

	/**
	 * Easing-Kurven (Schlüssel => Beschriftung). Die Formeln stehen fest im Skript –
	 * es wird kein eingegebener Code ausgeführt.
	 *
	 * @return array<string, string>
	 */
	public static function easings(): array {
		return array(
			'easeOutExpo'    => __( 'easeOutExpo – schnell los, sehr sanft auslaufend (Standard)', 'mediabees-all-in-one' ),
			'easeOutQuart'   => __( 'easeOutQuart – schnell los, sanft auslaufend', 'mediabees-all-in-one' ),
			'easeOutCubic'   => __( 'easeOutCubic – ausgewogen auslaufend', 'mediabees-all-in-one' ),
			'easeOutQuad'    => __( 'easeOutQuad – leicht auslaufend', 'mediabees-all-in-one' ),
			'easeOutSine'    => __( 'easeOutSine – sehr dezent auslaufend', 'mediabees-all-in-one' ),
			'easeOutCirc'    => __( 'easeOutCirc – kräftig los, kurz auslaufend', 'mediabees-all-in-one' ),
			'easeInOutCubic' => __( 'easeInOutCubic – sanft an- und auslaufend', 'mediabees-all-in-one' ),
			'easeInOutQuart' => __( 'easeInOutQuart – deutlich sanft an- und auslaufend', 'mediabees-all-in-one' ),
			'easeInOutSine'  => __( 'easeInOutSine – dezent an- und auslaufend', 'mediabees-all-in-one' ),
			'linear'         => __( 'linear – gleichmäßig', 'mediabees-all-in-one' ),
		);
	}

	/**
	 * Standardeinstellungen (wie die Standardwerte von Lenis).
	 *
	 * @return array{library:string, mode:string, lerp:float, duration:float, easing:string, wheel_multiplier:float, keyboard:bool, anchors:bool, exclude_ids:int[]}
	 */
	public static function default_settings(): array {
		return array(
			'library'          => 'lenis',
			'mode'             => 'lerp',
			'lerp'             => 0.2,
			'duration'         => 1.2,
			'easing'           => 'easeOutExpo',
			'wheel_multiplier' => 1.0,
			'keyboard'         => true,
			'anchors'          => true,
			'exclude_ids'      => array(),
		);
	}

	/**
	 * Aktuelle Einstellungen.
	 *
	 * @return array{library:string, mode:string, lerp:float, duration:float, easing:string, wheel_multiplier:float, keyboard:bool, anchors:bool, exclude_ids:int[]}
	 */
	public static function settings(): array {
		$value = get_option( self::SETTINGS_OPTION, array() );
		if ( ! is_array( $value ) ) {
			$value = array();
		}
		return self::sanitize_settings( array_merge( self::default_settings(), $value ) );
	}

	/**
	 * Bereinigt die Einstellungen.
	 *
	 * @param mixed $value Rohwert.
	 * @return array{library:string, mode:string, lerp:float, duration:float, easing:string, wheel_multiplier:float, keyboard:bool, anchors:bool, exclude_ids:int[]}
	 */
	public static function sanitize_settings( $value ): array {
		$value    = is_array( $value ) ? $value : array();
		$defaults = self::default_settings();

		$result = array(
			'mode'   => isset( $value['mode'] ) && 'duration' === $value['mode'] ? 'duration' : 'lerp',
			'easing' => isset( $value['easing'] ) && is_string( $value['easing'] ) && array_key_exists( $value['easing'], self::easings() ) ? $value['easing'] : $defaults['easing'],
		);

		foreach ( self::LIMITS as $key => $limit ) {
			$result[ $key ] = self::number( $value[ $key ] ?? null, $limit[0], $limit[1], $limit[2] );
		}

		$result['keyboard']    = ! empty( $value['keyboard'] );
		$result['anchors']     = ! empty( $value['anchors'] );
		$result['exclude_ids'] = self::ids( $value['exclude_ids'] ?? array() );

		return array(
			'library'          => 'lenis',
			'mode'             => $result['mode'],
			'lerp'             => $result['lerp'],
			'duration'         => $result['duration'],
			'easing'           => $result['easing'],
			'wheel_multiplier' => $result['wheel_multiplier'],
			'keyboard'         => $result['keyboard'],
			'anchors'          => $result['anchors'],
			'exclude_ids'      => $result['exclude_ids'],
		);
	}

	/**
	 * Zahl aus einer Eingabe (Komma oder Punkt), begrenzt auf min/max.
	 *
	 * @param mixed $raw     Eingabe.
	 * @param float $min     Minimum.
	 * @param float $max     Maximum.
	 * @param float $default Standard bei ungültiger Eingabe.
	 */
	private static function number( $raw, float $min, float $max, float $default ): float {
		if ( is_string( $raw ) ) {
			$raw = str_replace( ',', '.', trim( $raw ) );
		}
		if ( ! is_numeric( $raw ) ) {
			return $default;
		}
		$number = (float) $raw;
		if ( ! is_finite( $number ) ) {
			return $default;
		}
		return round( min( $max, max( $min, $number ) ), 3 );
	}

	/**
	 * Seiten-IDs aus Text („12, 345“) oder Liste.
	 *
	 * @param mixed $raw Eingabe.
	 * @return int[]
	 */
	private static function ids( $raw ): array {
		if ( is_string( $raw ) ) {
			$raw = preg_split( '/[\s,;]+/', $raw );
		}
		if ( ! is_array( $raw ) ) {
			return array();
		}
		$ids = array();
		foreach ( $raw as $id ) {
			if ( is_scalar( $id ) && preg_match( '/^\d{1,19}$/', trim( (string) $id ) ) ) {
				$id = absint( $id );
				if ( $id > 0 ) {
					$ids[ $id ] = $id;
				}
			}
		}
		return array_slice( array_values( $ids ), 0, 200 );
	}
}
