<?php
/**
 * Spamschutz für Elementor-Pro-Formulare: Prüfung beim Absenden und das kleine
 * Skript im Frontend (Honigtopf-Feld und JavaScript-Nachweis).
 *
 * Ablauf beim Absenden (Hook „elementor_pro/forms/validation“):
 * 1. Bot-Merkmale – Honigtopf gefüllt, kein gültiger Nachweis, zu schnell abgeschickt:
 *    Antwort „erfolgreich“, aber keine Aktion (E-Mail usw.) wird ausgeführt.
 * 2. Inhaltsregeln – zu viele Links, Link im Namensfeld, fremde Schriftzeichen,
 *    Sperrwörter: sichtbare Fehlermeldung.
 * 3. Sendebremse – zu viele Nachrichten pro Stunde: sichtbare Fehlermeldung.
 *
 * @package MediaBees\AIO
 */

namespace MediaBees\AIO\Modules\Spam_Protection;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Prüfung der Formulare.
 */
final class Guard {

	/**
	 * Namen der zusätzlichen Felder (neutral, damit Browser sie nicht automatisch ausfüllen).
	 */
	public const TOKEN_FIELD = 'mbaio_sp_t';
	public const HONEY_FIELD = 'mbaio_sp_c7';

	/**
	 * AJAX-Aktion für den Nachweis.
	 */
	public const TOKEN_ACTION = 'mbaio_spam_token';

	/**
	 * Gültigkeit eines Nachweises (Sekunden).
	 */
	private const TOKEN_TTL = 6 * HOUR_IN_SECONDS;

	/**
	 * Einstellungen (erst bei Bedarf geladen – Übersetzungen sind beim Start noch nicht bereit).
	 *
	 * @var array<string, mixed>|null
	 */
	private ?array $settings;

	/**
	 * Konstruktor.
	 *
	 * @param array<string, mixed>|null $settings Einstellungen (für Tests), sonst aus der Datenbank.
	 */
	public function __construct( ?array $settings = null ) {
		$this->settings = $settings;
	}

	/**
	 * Einstellungen.
	 *
	 * @return array<string, mixed>
	 */
	private function s(): array {
		if ( null === $this->settings ) {
			$this->settings = Spam_Protection_Module::settings();
		}
		return $this->settings;
	}

	/**
	 * Ist Elementor Pro aktiv?
	 */
	public static function elementor_pro_active(): bool {
		return defined( 'ELEMENTOR_PRO_VERSION' );
	}

	/**
	 * Hooks registrieren.
	 */
	public function register(): void {
		add_action( 'wp_ajax_' . self::TOKEN_ACTION, array( $this, 'ajax_token' ) );
		add_action( 'wp_ajax_nopriv_' . self::TOKEN_ACTION, array( $this, 'ajax_token' ) );
		add_action( 'wp_enqueue_scripts', array( $this, 'enqueue' ) );
		// Skript nur auf Seiten, auf denen ein Elementor-Formular ausgegeben wird (auch in Popups,
		// Kopf-/Fußbereich und Vorlagen). Zweiter Haken als Absicherung.
		add_action( 'elementor/frontend/widget/before_render', array( $this, 'enqueue_for_widget' ) );
		add_filter( 'elementor/widget/render_content', array( $this, 'filter_widget_content' ), 10, 2 );
		// Früh prüfen, vor anderen Validierungen.
		add_action( 'elementor_pro/forms/validation', array( $this, 'validate' ), 1, 2 );
	}

	/* ---------------------------------------------------------------------
	 * Frontend
	 * ------------------------------------------------------------------- */

	/**
	 * Wird das Skript überhaupt gebraucht?
	 */
	private function needed(): bool {
		return self::elementor_pro_active() && ( $this->s()['js_check'] || $this->s()['honeypot'] || $this->s()['time_check'] );
	}

	/**
	 * Skript bereitstellen; geladen wird es erst, wenn ein Formular erscheint.
	 */
	public function enqueue(): void {
		if ( ! $this->needed() ) {
			return;
		}
		$this->register_script();
		/**
		 * Spamschutz-Skript auf allen Seiten laden (z. B. wenn Formulare auf anderem Weg als
		 * über das Elementor-Formular-Widget in die Seite kommen).
		 *
		 * @param bool $everywhere Überall laden?
		 */
		if ( apply_filters( 'mbaio_spam_load_everywhere', false ) ) {
			wp_enqueue_script( 'mbaio-spam-guard' );
		}
	}

	/**
	 * Elementor gibt ein Widget aus: bei einem Formular das Skript laden.
	 *
	 * @param mixed $widget Widget.
	 */
	public function enqueue_for_widget( $widget ): void {
		if ( is_object( $widget ) && method_exists( $widget, 'get_name' ) && 'form' === $widget->get_name() && $this->needed() ) {
			$this->register_script();
			wp_enqueue_script( 'mbaio-spam-guard' );
		}
	}

	/**
	 * Absicherung über den Inhalt des Widgets (gleiche Prüfung).
	 *
	 * @param mixed $content Inhalt.
	 * @param mixed $widget  Widget.
	 * @return mixed
	 */
	public function filter_widget_content( $content, $widget = null ) {
		$this->enqueue_for_widget( $widget );
		return $content;
	}

	/**
	 * Skript und Einstellungen registrieren (einmal).
	 */
	private function register_script(): void {
		if ( wp_script_is( 'mbaio-spam-guard', 'registered' ) ) {
			return;
		}
		wp_register_script(
			'mbaio-spam-guard',
			MBAIO_URL . 'modules/spam-protection/assets/spam-guard.js',
			array(),
			MBAIO_VERSION,
			array(
				'in_footer' => true,
				'strategy'  => 'defer',
			)
		);
		wp_add_inline_script(
			'mbaio-spam-guard',
			'window.mbaioSpam = ' . wp_json_encode(
				array(
					'ajaxUrl'  => admin_url( 'admin-ajax.php' ),
					'action'   => self::TOKEN_ACTION,
					'token'    => self::TOKEN_FIELD,
					'honey'    => $this->s()['honeypot'] ? self::HONEY_FIELD : '',
					'needsJs'  => $this->s()['js_check'] || $this->s()['time_check'],
				)
			) . ';',
			'before'
		);
	}

	/**
	 * Nachweis ausgeben (Zeitpunkt + Signatur). Nicht zwischenspeicherbar.
	 */
	public function ajax_token(): void {
		nocache_headers();
		wp_send_json_success( array( 'token' => self::make_token( time() ) ) );
	}

	/**
	 * Signatur für einen Zeitpunkt.
	 *
	 * @param int $time Zeitpunkt.
	 */
	private static function sign( int $time ): string {
		return substr( hash_hmac( 'sha256', $time . '|mbaio-spam', wp_salt( 'nonce' ) ), 0, 24 );
	}

	/**
	 * Nachweis erzeugen.
	 *
	 * @param int $time Zeitpunkt.
	 */
	public static function make_token( int $time ): string {
		return $time . '.' . self::sign( $time );
	}

	/**
	 * Nachweis prüfen. Gibt den Zeitpunkt zurück oder 0.
	 *
	 * @param mixed $token Nachweis.
	 */
	public static function token_time( $token ): int {
		if ( ! is_string( $token ) || ! preg_match( '/^(\d{9,11})\.([a-f0-9]{24})$/', $token, $m ) ) {
			return 0;
		}
		$time = (int) $m[1];
		$now  = time();
		if ( $time > $now + 60 || $time < $now - self::TOKEN_TTL ) {
			return 0;
		}
		return hash_equals( self::sign( $time ), $m[2] ) ? $time : 0;
	}

	/* ---------------------------------------------------------------------
	 * Prüfung
	 * ------------------------------------------------------------------- */

	/**
	 * Formular prüfen (Elementor Pro).
	 *
	 * @param object $record       Formulardaten (ElementorPro\Modules\Forms\Classes\Form_Record).
	 * @param object $ajax_handler Antwort (ElementorPro\Modules\Forms\Classes\Ajax_Handler).
	 */
	public function validate( $record, $ajax_handler ): void {
		if ( ! is_object( $record ) || ! is_object( $ajax_handler ) || ! method_exists( $record, 'get' ) ) {
			return;
		}
		if ( $this->s()['skip_logged_in'] && is_user_logged_in() && current_user_can( 'edit_posts' ) ) {
			return;
		}

		$fields = self::fields( $record );
		$result = $this->check( $fields, $_POST ); // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Formular von Elementor (eigene Prüfung); hier nur Lesen.
		if ( null === $result ) {
			$this->count_submission();
			return;
		}

		self::block( $record, $fields, $result, $this->s() );

		if ( 'silent' === $result['mode'] ) {
			self::respond_success( $ajax_handler );
			return;
		}
		if ( 'nofetch' === $result['reason'] ) {
			$message = __( 'Die Sicherheitsprüfung des Formulars konnte nicht geladen werden. Bitte lade die Seite neu und sende die Nachricht dann noch einmal ab.', 'mediabees-all-in-one' );
		} else {
			$message = 'rate' === $result['reason'] ? (string) $this->s()['message_rate'] : (string) $this->s()['message_content'];
		}
		self::respond_error( $ajax_handler, $message );
	}

	/**
	 * Felder des Formulars als einfache Liste.
	 *
	 * @param object $record Formulardaten.
	 * @return array<int, array{id:string, type:string, label:string, value:string}>
	 */
	private static function fields( $record ): array {
		$raw = $record->get( 'fields' );
		$out = array();
		if ( ! is_array( $raw ) ) {
			return $out;
		}
		foreach ( $raw as $id => $field ) {
			if ( ! is_array( $field ) ) {
				continue;
			}
			$value = $field['value'] ?? ( $field['raw_value'] ?? '' );
			if ( is_array( $value ) ) {
				$value = implode( ', ', array_filter( array_map( 'strval', array_filter( $value, 'is_scalar' ) ) ) );
			}
			$out[] = array(
				'id'    => (string) ( $field['id'] ?? $id ),
				'type'  => (string) ( $field['type'] ?? '' ),
				'label' => (string) ( $field['title'] ?? $field['id'] ?? $id ),
				'value' => is_scalar( $value ) ? (string) $value : '',
			);
		}
		return $out;
	}

	/**
	 * Prüft eine Einsendung. Gibt null zurück (in Ordnung) oder Grund, Detail und Modus.
	 *
	 * @param array<int, array{id:string, type:string, label:string, value:string}> $fields Felder.
	 * @param array<string, mixed>                                                    $post   Rohdaten ($_POST).
	 * @return array{reason:string, detail:string, mode:string}|null
	 */
	public function check( array $fields, array $post ): ?array {
		$s = $this->s();

		// 1. Bot-Merkmale (still).
		if ( $s['honeypot'] && isset( $post[ self::HONEY_FIELD ] ) && is_string( $post[ self::HONEY_FIELD ] ) && '' !== trim( $post[ self::HONEY_FIELD ] ) ) {
			return self::result( 'honeypot', '', 'silent' );
		}
		if ( $s['js_check'] || $s['time_check'] ) {
			$token = isset( $post[ self::TOKEN_FIELD ] ) && is_string( $post[ self::TOKEN_FIELD ] ) ? trim( wp_unslash( $post[ self::TOKEN_FIELD ] ) ) : '';
			// „nofetch“: Das Skript lief, konnte den Nachweis aber auch nach mehreren Versuchen nicht
			// abholen (z. B. Netzwerk). Das kann jeder Bot ebenso senden – deshalb kein Freibrief:
			// sichtbare Bitte um Neuladen. Die Nachricht steht im Spam-Protokoll und lässt sich zustellen.
			if ( 'nofetch' === $token ) {
				if ( $s['js_check'] ) {
					return self::result( 'nofetch', '', 'visible' );
				}
			} else {
				$time = self::token_time( $token );
				if ( 0 === $time && $s['js_check'] ) {
					return self::result( 'no_js', '' === $token ? '' : __( 'ungültig oder abgelaufen', 'mediabees-all-in-one' ), 'silent' );
				}
				if ( $time > 0 && $s['time_check'] && ( time() - $time ) < (int) $s['min_seconds'] ) {
					/* translators: %d: Sekunden */
					return self::result( 'too_fast', sprintf( __( 'nach %d s', 'mediabees-all-in-one' ), max( 0, time() - $time ) ), 'silent' );
				}
			}
		}

		// 2. Inhaltsregeln (sichtbare Fehlermeldung).
		$texts = array();
		foreach ( $fields as $field ) {
			if ( in_array( $field['type'], array( 'hidden', 'honeypot', 'recaptcha', 'recaptcha_v3', 'step', 'html' ), true ) ) {
				continue;
			}
			$texts[] = $field['value'];
		}
		$all = implode( "\n", $texts );

		if ( $s['name_links'] ) {
			foreach ( $fields as $field ) {
				$is_name = in_array( $field['type'], array( 'text', '' ), true ) && preg_match( '/(^|[^a-z])(name|vorname|nachname|firstname|lastname|full_?name)([^a-z]|$)/i', $field['id'] . ' ' . $field['label'] );
				if ( $is_name && self::count_links( $field['value'] ) > 0 ) {
					return self::result( 'name_link', $field['label'], 'visible' );
				}
			}
		}
		if ( $s['link_limit'] ) {
			$links = self::count_links( $all );
			if ( $links > (int) $s['max_links'] ) {
				/* translators: %d: Anzahl Links */
				return self::result( 'links', sprintf( _n( '%d Link', '%d Links', $links, 'mediabees-all-in-one' ), $links ), 'visible' );
			}
		}
		if ( $s['foreign_scripts'] && preg_match( '/[\p{Cyrillic}\p{Han}\p{Hiragana}\p{Katakana}\p{Hangul}]/u', $all, $m ) ) {
			return self::result( 'script', self::script_name( $m[0] ), 'visible' );
		}
		if ( $s['words_enabled'] ) {
			$word = self::find_word( $all, (array) $s['words'] );
			if ( '' !== $word ) {
				return self::result( 'word', $word, 'visible' );
			}
		}

		// 3. Sendebremse.
		if ( $s['rate_limit'] && self::sent_last_hour() >= (int) $s['rate_per_hour'] ) {
			/* translators: %d: Anzahl */
			return self::result( 'rate', sprintf( __( 'mehr als %d pro Stunde', 'mediabees-all-in-one' ), (int) $s['rate_per_hour'] ), 'visible' );
		}
		return null;
	}

	/**
	 * Ergebnis-Array.
	 *
	 * @param string $reason Grund.
	 * @param string $detail Detail.
	 * @param string $mode   silent oder visible.
	 * @return array{reason:string, detail:string, mode:string}
	 */
	private static function result( string $reason, string $detail, string $mode ): array {
		return array(
			'reason' => $reason,
			'detail' => $detail,
			'mode'   => $mode,
		);
	}

	/**
	 * Links zählen (http://, https://, www., [url=).
	 *
	 * @param string $text Text.
	 */
	public static function count_links( string $text ): int {
		return (int) preg_match_all( '~(?:https?://|\bwww\.|\[url=)~i', $text );
	}

	/**
	 * Name der gefundenen Schrift.
	 *
	 * @param string $char Zeichen.
	 */
	private static function script_name( string $char ): string {
		if ( preg_match( '/\p{Cyrillic}/u', $char ) ) {
			return __( 'kyrillische Zeichen', 'mediabees-all-in-one' );
		}
		if ( preg_match( '/\p{Hangul}/u', $char ) ) {
			return __( 'koreanische Zeichen', 'mediabees-all-in-one' );
		}
		if ( preg_match( '/[\p{Hiragana}\p{Katakana}]/u', $char ) ) {
			return __( 'japanische Zeichen', 'mediabees-all-in-one' );
		}
		return __( 'chinesische Zeichen', 'mediabees-all-in-one' );
	}

	/**
	 * Erstes gefundenes Sperrwort (als ganzes Wort bzw. ganze Wortfolge) oder ''.
	 *
	 * Verglichen werden nur Buchstaben und Ziffern: Satzzeichen, Leerzeichen und Zeilenumbrüche
	 * zwischen den Wörtern zählen alle gleich („Hallo, wir bieten SEO!“ = „hallo wir bieten seo“).
	 * Unsichtbare Zeichen (z. B. Nullbreite-Leerzeichen, weiches Trennzeichen) werden vorher
	 * entfernt, damit versteckte Zeichen im Wort nicht durchrutschen. Einträge ganz ohne Buchstaben und Ziffern
	 * (z. B. „€€€“) werden wörtlich gesucht.
	 *
	 * @param string   $text  Text.
	 * @param string[] $words Sperrwörter.
	 */
	public static function find_word( string $text, array $words ): string {
		$text = mb_strtolower( preg_replace( '/\p{Cf}+/u', '', $text ) ?? $text, 'UTF-8' );
		foreach ( $words as $word ) {
			$word = trim( (string) $word );
			if ( '' === $word ) {
				continue;
			}
			$needle = mb_strtolower( preg_replace( '/\p{Cf}+/u', '', $word ) ?? $word, 'UTF-8' );
			$parts  = preg_split( '/[^\p{L}\p{M}\p{N}]+/u', $needle, -1, PREG_SPLIT_NO_EMPTY ) ?: array();
			if ( ! $parts ) {
				if ( '' !== $needle && str_contains( $text, $needle ) ) {
					return $word;
				}
				continue;
			}
			$parts   = array_map( static fn( $part ) => preg_quote( $part, '/' ), $parts );
			$pattern = '/(?<![\p{L}\p{M}\p{N}])' . implode( '[^\p{L}\p{M}\p{N}]+', $parts ) . '(?![\p{L}\p{M}\p{N}])/u';
			if ( preg_match( $pattern, $text ) ) {
				return $word;
			}
		}
		return '';
	}

	/* ---------------------------------------------------------------------
	 * Sendebremse
	 * ------------------------------------------------------------------- */

	/**
	 * Schlüssel für den Absender: Hash aus IP-Adresse und geheimem Salz (die IP selbst wird nicht gespeichert).
	 * Die IP kommt aus Client_Ip, damit hinter Cloudflare oder einem Proxy jeder Besucher
	 * seinen eigenen Zähler hat (wie beim Login-Schutz).
	 */
	private static function sender_key(): string {
		$ip = \MediaBees\AIO\Client_Ip::get();
		return 'mbaio_sp_' . substr( hash_hmac( 'sha256', $ip, wp_salt( 'auth' ) ), 0, 32 );
	}

	/**
	 * Einsendungen dieses Absenders in der letzten Stunde.
	 */
	private static function sent_last_hour(): int {
		$times = get_transient( self::sender_key() );
		if ( ! is_array( $times ) ) {
			return 0;
		}
		$cutoff = time() - HOUR_IN_SECONDS;
		return count( array_filter( $times, static fn( $t ) => is_int( $t ) && $t > $cutoff ) );
	}

	/**
	 * Erfolgreiche Einsendung für die Sendebremse merken.
	 */
	private function count_submission(): void {
		if ( ! $this->s()['rate_limit'] ) {
			return;
		}
		$key    = self::sender_key();
		$times  = get_transient( $key );
		$times  = is_array( $times ) ? $times : array();
		$cutoff = time() - HOUR_IN_SECONDS;
		$times  = array_values( array_filter( $times, static fn( $t ) => is_int( $t ) && $t > $cutoff ) );
		$times[] = time();
		set_transient( $key, array_slice( $times, -100 ), HOUR_IN_SECONDS );
	}

	/* ---------------------------------------------------------------------
	 * Antworten
	 * ------------------------------------------------------------------- */

	/**
	 * Blockierte Nachricht zählen und protokollieren.
	 *
	 * @param object                                                                   $record   Formulardaten.
	 * @param array<int, array{id:string, type:string, label:string, value:string}> $fields   Felder.
	 * @param array{reason:string, detail:string, mode:string}                       $result   Ergebnis.
	 * @param array<string, mixed>                                                    $settings Einstellungen.
	 */
	private static function block( $record, array $fields, array $result, array $settings ): void {
		Spam_Protection_Module::count_blocked();
		if ( empty( $settings['log_enabled'] ) ) {
			return;
		}
		$form_settings = method_exists( $record, 'get' ) ? $record->get( 'form_settings' ) : array();
		$form_settings = is_array( $form_settings ) ? $form_settings : array();
		$meta          = method_exists( $record, 'get' ) ? $record->get( 'meta' ) : array();
		$page_url      = '';
		if ( is_array( $meta ) && isset( $meta['page_url']['value'] ) && is_string( $meta['page_url']['value'] ) ) {
			$page_url = $meta['page_url']['value'];
		} elseif ( isset( $_POST['referrer'] ) && is_string( $_POST['referrer'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Nur Protokoll.
			$page_url = esc_url_raw( wp_unslash( $_POST['referrer'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Nur Protokoll.
		} else {
			$page_url = (string) wp_get_referer();
		}

		$log_fields = array();
		foreach ( $fields as $field ) {
			if ( in_array( $field['type'], array( 'honeypot', 'recaptcha', 'recaptcha_v3', 'step', 'html' ), true ) ) {
				continue;
			}
			$log_fields[] = array(
				'label' => $field['label'],
				'value' => $field['value'],
			);
		}

		Spam_Log::add(
			array(
				'form_name' => (string) ( $form_settings['form_name'] ?? '' ),
				'post_id'   => isset( $_POST['post_id'] ) ? absint( wp_unslash( $_POST['post_id'] ) ) : 0, // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Nur Protokoll.
				'page_url'  => $page_url,
				'reason'    => $result['reason'],
				'detail'    => $result['detail'],
				'email_to'  => is_string( $form_settings['email_to'] ?? null ) ? $form_settings['email_to'] : '',
			),
			$log_fields
		);
	}

	/**
	 * „Erfolgreich“ antworten, ohne dass Aktionen (E-Mail usw.) ausgeführt werden.
	 *
	 * @param object $ajax_handler Antwort.
	 */
	private static function respond_success( $ajax_handler ): void {
		if ( method_exists( $ajax_handler, 'send' ) && property_exists( $ajax_handler, 'is_success' ) ) {
			$ajax_handler->is_success = true;
			$ajax_handler->send(); // Beendet die Anfrage mit der Erfolgsmeldung des Formulars.
		}
		wp_send_json_success(
			array(
				'message' => __( 'Vielen Dank, Ihre Nachricht wurde gesendet.', 'mediabees-all-in-one' ),
				'data'    => array(),
			)
		);
	}

	/**
	 * Mit Fehlermeldung antworten.
	 *
	 * @param object $ajax_handler Antwort.
	 * @param string $message      Meldung.
	 */
	private static function respond_error( $ajax_handler, string $message ): void {
		if ( method_exists( $ajax_handler, 'add_error_message' ) && method_exists( $ajax_handler, 'send' ) && property_exists( $ajax_handler, 'is_success' ) ) {
			$ajax_handler->add_error_message( esc_html( $message ) );
			$ajax_handler->is_success = false;
			$ajax_handler->send();
		}
		wp_send_json_error(
			array(
				'message' => esc_html( $message ),
				'errors'  => array(),
				'data'    => array(),
			)
		);
	}
}
