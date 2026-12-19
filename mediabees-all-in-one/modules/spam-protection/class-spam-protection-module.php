<?php
/**
 * Modul „Spamschutz“: schützt Elementor-Pro-Formulare vor Spam – ohne Captcha,
 * ohne externe Dienste, ohne Cookies.
 *
 * Unsichtbare Prüfungen (Honigtopf, JavaScript-Nachweis, Mindestzeit) erkennen Bots;
 * sie bekommen „Danke“, verschickt wird nichts. Inhaltsregeln (Links, Sperrwörter,
 * fremde Schriftzeichen) und die Sendebremse zeigen eine Fehlermeldung, damit echte
 * Menschen ihre Nachricht anpassen können. Blockierte Nachrichten landen im Protokoll
 * und lassen sich bei Bedarf nachträglich zustellen.
 *
 * @package MediaBees\AIO
 */

namespace MediaBees\AIO\Modules\Spam_Protection;

use MediaBees\AIO\Admin_Dashboard;
use MediaBees\AIO\Module;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Spamschutz-Modul.
 */
final class Spam_Protection_Module extends Module {

	/**
	 * Modul-ID.
	 */
	public const ID = 'spam-protection';

	/**
	 * Option mit den Einstellungen.
	 */
	public const SETTINGS_OPTION = 'mbaio_spam_settings';

	/**
	 * Option mit dem Zähler abgewehrter Nachrichten.
	 */
	public const STATS_OPTION = 'mbaio_spam_stats';

	/**
	 * Täglicher Aufräum-Job.
	 */
	public const CRON_HOOK = 'mbaio_spam_daily';

	/**
	 * Zahlenwerte: Minimum, Maximum, Standard.
	 */
	public const LIMITS = array(
		'min_seconds'    => array( 1, 30, 3 ),
		'max_links'      => array( 0, 20, 2 ),
		'rate_per_hour'  => array( 1, 100, 5 ),
		'retention_days' => array( 1, 365, 30 ),
	);

	/**
	 * Höchstzahl an Sperrwörtern.
	 */
	public const MAX_WORDS = 300;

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
		return __( 'Spamschutz', 'mediabees-all-in-one' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function description(): string {
		return __( 'Schützt Elementor-Formulare vor Spam – unsichtbar, ohne Captcha und ohne externe Dienste.', 'mediabees-all-in-one' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function icon(): string {
		return 'dashicons-shield-alt';
	}

	/**
	 * {@inheritDoc}
	 */
	public function keywords(): array {
		return array( __( 'Spam Spamschutz Formular Kontaktformular Elementor Pro Honeypot Honigtopf Captcha Bots Links Sperrwörter Protokoll', 'mediabees-all-in-one' ) );
	}

	/**
	 * {@inheritDoc}
	 */
	public function boot(): void {
		Spam_Log::maybe_install();
		add_action( self::CRON_HOOK, array( self::class, 'daily_cleanup' ) );
		add_action( 'init', array( self::class, 'schedule' ) );

		( new Guard() )->register();
		// Rohwert lesen: settings() lädt Übersetzungen, boot() läuft vor „init“.
		$raw = get_option( self::SETTINGS_OPTION, array() );
		if ( is_array( $raw ) && ! empty( $raw['obfuscate_emails'] ) && ! is_admin() ) {
			Email_Obfuscator::register();
		}

		if ( is_admin() ) {
			$this->register_admin_page();
		}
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
	public static function register_global_hooks(): void {
		if ( is_multisite() ) {
			add_filter( 'wpmu_drop_tables', array( Spam_Log::class, 'drop_tables_on_site_delete' ) );
		}
	}

	/**
	 * {@inheritDoc}
	 */
	public static function install_defaults(): void {
		// Ohne übersetzte Texte: Läuft beim Update vor „init“ – Übersetzungen wären hier zu früh.
		// Die Standard-Fehlermeldungen ergänzt settings() beim Lesen.
		if ( false === get_option( self::SETTINGS_OPTION, false ) ) {
			add_option( self::SETTINGS_OPTION, self::base_settings() );
		}
	}

	/**
	 * {@inheritDoc}
	 */
	public function on_enable(): void {
		Spam_Log::maybe_install();
		self::schedule();
	}

	/**
	 * {@inheritDoc}
	 */
	public function on_disable(): void {
		wp_clear_scheduled_hook( self::CRON_HOOK );
	}

	/**
	 * {@inheritDoc}
	 */
	public static function on_plugin_deactivate(): void {
		wp_clear_scheduled_hook( self::CRON_HOOK );
	}

	/**
	 * {@inheritDoc}
	 */
	public static function uninstall(): void {
		wp_clear_scheduled_hook( self::CRON_HOOK );
		delete_option( self::SETTINGS_OPTION );
		delete_option( self::STATS_OPTION );
		Spam_Log::drop();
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
	 * {@inheritDoc}
	 */
	public function status_notice(): ?string {
		if ( ! Guard::elementor_pro_active() ) {
			return __( 'Elementor Pro ist nicht aktiv – es gibt keine Formulare, die geschützt werden können.', 'mediabees-all-in-one' );
		}
		return null;
	}

	/**
	 * Täglichen Aufräum-Job einplanen.
	 */
	public static function schedule(): void {
		if ( ! wp_next_scheduled( self::CRON_HOOK ) ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', self::CRON_HOOK );
		}
	}

	/**
	 * Alte Protokolleinträge löschen.
	 */
	public static function daily_cleanup(): void {
		Spam_Log::maybe_install();
		Spam_Log::prune( (int) self::settings()['retention_days'] );
	}

	/**
	 * Vorbelegte Sperrwörter (typischer Werbe- und Betrugsspam).
	 *
	 * @return string[]
	 */
	public static function default_words(): array {
		return array(
			'seo services',
			'seo service',
			'backlinks',
			'link building',
			'guest post',
			'first page of google',
			'rank your website',
			'increase your traffic',
			'web traffic',
			'crypto',
			'bitcoin',
			'forex',
			'binary options',
			'casino',
			'viagra',
			'cialis',
			'porn',
			'onlyfans',
			'loan offer',
			self::PHRASE_160,
		);
	}

	/**
	 * Satz aus typischen Anfrage-Spam-Nachrichten (seit 1.60.0 vorbelegt).
	 */
	public const PHRASE_160 = 'ich wünsche weitere informationen. bitte kontaktieren sie mich per e-mail';

	/**
	 * Ergänzt einen neuen Standard-Sperrsatz in den gespeicherten Einstellungen (Update).
	 * Steht er schon drin oder ist die Liste voll, bleibt alles, wie es ist.
	 *
	 * @param string $phrase Sperrsatz (klein geschrieben).
	 */
	public static function add_default_word( string $phrase ): void {
		$value = get_option( self::SETTINGS_OPTION, null );
		if ( ! is_array( $value ) ) {
			return;
		}
		$words = isset( $value['words'] ) && is_array( $value['words'] ) ? array_values( $value['words'] ) : array();
		if ( in_array( $phrase, $words, true ) || count( $words ) >= self::MAX_WORDS ) {
			return;
		}
		$words[]        = $phrase;
		$value['words'] = $words;
		update_option( self::SETTINGS_OPTION, $value );
	}

	/**
	 * Standardeinstellungen.
	 *
	 * @return array<string, mixed>
	 */
	public static function default_settings(): array {
		return array_merge(
			self::base_settings(),
			array(
				'message_content' => __( 'Ihre Nachricht konnte nicht gesendet werden, weil sie wie Werbung wirkt (z. B. viele Links). Bitte passen Sie den Text an und versuchen Sie es erneut.', 'mediabees-all-in-one' ),
				'message_rate'    => __( 'Sie haben in kurzer Zeit sehr viele Nachrichten gesendet. Bitte versuchen Sie es später erneut.', 'mediabees-all-in-one' ),
			)
		);
	}

	/**
	 * Standardeinstellungen ohne übersetzte Texte (Fehlermeldungen leer = Standardtext).
	 *
	 * @return array<string, mixed>
	 */
	private static function base_settings(): array {
		return array(
			'honeypot'        => true,
			'js_check'        => true,
			'time_check'      => true,
			'min_seconds'     => 3,
			'link_limit'      => true,
			'max_links'       => 2,
			'name_links'      => true,
			'foreign_scripts' => true,
			'words_enabled'   => true,
			'words'           => self::default_words(),
			'message_content' => '',
			'rate_limit'      => true,
			'rate_per_hour'   => 5,
			'message_rate'    => '',
			'skip_logged_in'  => true,
			'log_enabled'     => true,
			'retention_days'  => 30,
			// Seit 1.75.0: E-Mail-Adressen im Seiteninhalt verschleiern (Standard aus; Upgrader schaltet es einmalig ein).
			'obfuscate_emails' => false,
		);
	}

	/**
	 * Aktuelle Einstellungen.
	 *
	 * @return array<string, mixed>
	 */
	public static function settings(): array {
		$value = get_option( self::SETTINGS_OPTION, array() );
		if ( ! is_array( $value ) ) {
			$value = array();
		}
		return self::sanitize_settings( array_merge( self::default_settings(), $value ) );
	}

	/**
	 * Bereinigt die Einstellungen (idempotent).
	 *
	 * @param mixed $value Rohwert.
	 * @return array<string, mixed>
	 */
	public static function sanitize_settings( $value ): array {
		$value    = is_array( $value ) ? $value : array();
		$defaults = self::default_settings();
		$result   = array();

		foreach ( array( 'honeypot', 'js_check', 'time_check', 'link_limit', 'name_links', 'foreign_scripts', 'words_enabled', 'rate_limit', 'skip_logged_in', 'log_enabled', 'obfuscate_emails' ) as $key ) {
			$result[ $key ] = ! empty( $value[ $key ] );
		}
		foreach ( self::LIMITS as $key => $limit ) {
			$raw            = $value[ $key ] ?? null;
			$number         = is_scalar( $raw ) && is_numeric( $raw ) ? (int) $raw : $limit[2];
			$result[ $key ] = min( $limit[1], max( $limit[0], $number ) );
		}
		$result['words'] = self::sanitize_words( $value['words'] ?? array() );
		foreach ( array( 'message_content', 'message_rate' ) as $key ) {
			$text           = isset( $value[ $key ] ) && is_string( $value[ $key ] ) ? trim( sanitize_text_field( $value[ $key ] ) ) : '';
			$result[ $key ] = '' !== $text ? mb_substr( $text, 0, 300 ) : $defaults[ $key ];
		}
		return $result;
	}

	/**
	 * Sperrwörter: eine Angabe pro Zeile (oder Liste), klein geschrieben, ohne Duplikate.
	 *
	 * @param mixed $raw Eingabe.
	 * @return string[]
	 */
	public static function sanitize_words( $raw ): array {
		if ( is_string( $raw ) ) {
			$raw = preg_split( '/[\r\n]+/', $raw );
		}
		if ( ! is_array( $raw ) ) {
			return array();
		}
		$words = array();
		foreach ( $raw as $word ) {
			if ( ! is_string( $word ) ) {
				continue;
			}
			$word = mb_strtolower( trim( preg_replace( '/\s+/u', ' ', sanitize_text_field( $word ) ) ?? '' ), 'UTF-8' );
			if ( '' === $word || mb_strlen( $word ) < 2 ) {
				continue;
			}
			$words[ $word ] = mb_substr( $word, 0, 100 );
			if ( count( $words ) >= self::MAX_WORDS ) {
				break;
			}
		}
		return array_values( $words );
	}

	/**
	 * Abgewehrte Nachrichten zählen.
	 */
	public static function count_blocked(): void {
		$stats = get_option( self::STATS_OPTION, array() );
		$stats = is_array( $stats ) ? $stats : array();
		$stats['count'] = (int) ( $stats['count'] ?? 0 ) + 1;
		if ( empty( $stats['since'] ) ) {
			$stats['since'] = time();
		}
		// Tageszähler (Tag der Website) für die Dashboard-Karte, höchstens 14 Tage.
		$days         = isset( $stats['days'] ) && is_array( $stats['days'] ) ? $stats['days'] : array();
		$today        = current_time( 'Y-m-d' );
		$days[ $today ] = (int) ( $days[ $today ] ?? 0 ) + 1;
		ksort( $days );
		$stats['days'] = array_slice( $days, -14, null, true );
		update_option( self::STATS_OPTION, $stats, false );
	}

	/**
	 * Abgewehrte Nachrichten der letzten Tage (einschließlich heute).
	 *
	 * @param int $days Anzahl Tage.
	 */
	public static function blocked_recent( int $days = 7 ): int {
		$stats = get_option( self::STATS_OPTION, array() );
		$list  = is_array( $stats ) && isset( $stats['days'] ) && is_array( $stats['days'] ) ? $stats['days'] : array();
		$from  = gmdate( 'Y-m-d', (int) strtotime( current_time( 'Y-m-d' ) . ' 00:00:00 UTC -' . max( 0, $days - 1 ) . ' days' ) );
		$sum   = 0;
		foreach ( $list as $day => $count ) {
			if ( (string) $day >= $from ) {
				$sum += (int) $count;
			}
		}
		return $sum;
	}

	/**
	 * Zähler lesen.
	 *
	 * @return array{count:int, since:int}
	 */
	public static function stats(): array {
		$stats = get_option( self::STATS_OPTION, array() );
		$stats = is_array( $stats ) ? $stats : array();
		return array(
			'count' => (int) ( $stats['count'] ?? 0 ),
			'since' => (int) ( $stats['since'] ?? 0 ),
		);
	}
}
