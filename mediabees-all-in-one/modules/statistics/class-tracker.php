<?php
/**
 * Statistik: Zählen der Seitenaufrufe.
 *
 * Ein winziges Skript am Seitenende meldet den Aufruf per sendBeacon an den eigenen Server –
 * so wird auch gezählt, wenn die Seite aus einem Seiten-Cache kommt. Keine Cookies, kein
 * Speicher im Browser, keine IP-Adressen in der Datenbank: Besucher werden pro Tag über einen
 * verschlüsselten Wert aus IP und Browser mit täglich wechselndem Schlüssel gezählt. Im Browser
 * liest das Skript nur die Herkunftsseite; die Geräteart erkennt der Server an der Browserkennung.
 *
 * @package MediaBees\AIO
 */

namespace MediaBees\AIO\Modules\Statistics;

use MediaBees\AIO\Client_Ip;
use WP_Post;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Zähler.
 */
final class Tracker {

	/**
	 * AJAX-Aktion.
	 */
	public const ACTION = 'mbaio_stat';

	/**
	 * Option mit dem Schlüssel für die Signatur.
	 */
	public const KEY_OPTION = 'mbaio_stats_key';

	/**
	 * Präfix der Option mit dem Tagesschlüssel (eine Option pro Tag, ältere werden gelöscht).
	 */
	public const SALT_OPTION = 'mbaio_stats_salt';

	/**
	 * Suchmaschinen (Teil des Hostnamens => Schlüssel).
	 */
	public const SEARCH = array(
		'google.'     => 'google',
		'bing.'       => 'bing',
		'duckduckgo.' => 'duckduckgo',
		'ecosia.'     => 'ecosia',
		'yahoo.'      => 'yahoo',
		'startpage.'  => 'startpage',
		'qwant.'      => 'qwant',
		'yandex.'     => 'yandex',
		'baidu.'      => 'baidu',
		'brave.'      => 'brave',
	);

	/**
	 * Soziale Netzwerke (Teil des Hostnamens => Schlüssel).
	 */
	public const SOCIAL = array(
		'facebook.'  => 'facebook',
		'fb.me'      => 'facebook',
		'instagram.' => 'instagram',
		'linkedin.'  => 'linkedin',
		'lnkd.in'    => 'linkedin',
		't.co'       => 'x',
		'twitter.'   => 'x',
		'x.com'      => 'x',
		'youtube.'   => 'youtube',
		'youtu.be'   => 'youtube',
		'pinterest.' => 'pinterest',
		'tiktok.'    => 'tiktok',
		'xing.'      => 'xing',
		'reddit.'    => 'reddit',
		'threads.'   => 'threads',
		'whatsapp.'  => 'whatsapp',
	);

	/**
	 * Hooks registrieren.
	 */
	public function register(): void {
		add_action( 'wp_ajax_nopriv_' . self::ACTION, array( $this, 'handle' ) );
		add_action( 'wp_ajax_' . self::ACTION, array( $this, 'handle' ) );
		if ( ! is_admin() ) {
			add_action( 'wp_footer', array( $this, 'print_script' ), 99 );
			// WP Rocket „JavaScript verzögern“: sonst zählt die Seite erst nach der ersten Interaktion
			// (wer ohne Klick oder Scrollen wieder geht, fehlt in der Statistik).
			add_filter( 'rocket_delay_js_exclusions', array( self::class, 'rocket_exclusions' ) );
			add_filter( 'rocket_exclude_defer_js', array( self::class, 'rocket_exclusions' ) );
		}
	}

	/**
	 * Wird auf dieser Seite gezählt?
	 */
	private static function should_track(): bool {
		if ( is_user_logged_in() || is_404() || is_feed() || is_preview() || is_customize_preview() || is_embed() || is_robots() ) {
			return false;
		}
		if ( isset( $_GET['elementor-preview'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Nur Erkennung.
			return false;
		}
		/**
		 * Zählung auf einzelnen Seiten unterdrücken.
		 *
		 * @param bool $track Zählen?
		 */
		return (bool) apply_filters( 'mbaio_stats_track', true );
	}

	/**
	 * Zähl-Skript am Seitenende (inline, unter 1 KB, kein eigener Datei-Abruf).
	 */
	public function print_script(): void {
		if ( ! self::should_track() ) {
			return;
		}
		$path = self::clean_path( isset( $_SERVER['REQUEST_URI'] ) && is_string( $_SERVER['REQUEST_URI'] ) ? wp_unslash( $_SERVER['REQUEST_URI'] ) : '' ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- clean_path() bereinigt.
		if ( '' === $path ) {
			return;
		}
		$object  = get_queried_object();
		$post_id = $object instanceof WP_Post ? (int) $object->ID : 0;
		$config  = wp_json_encode(
			array(
				'u' => admin_url( 'admin-ajax.php' ),
				'a' => self::ACTION,
				'p' => $post_id,
				'l' => $path,
				'k' => self::sign( $path, $post_id ),
			),
			JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_SLASHES
		);
		$js = '(function(c){'
			. 'function s(){var f=new FormData();'
			. 'f.append("action",c.a);f.append("p",c.p);f.append("u",c.l);f.append("k",c.k);f.append("r",document.referrer||"");'
			. 'if(navigator.sendBeacon){navigator.sendBeacon(c.u,f);}else{fetch(c.u,{method:"POST",body:f,keepalive:true,credentials:"same-origin"});}}'
			. 'if(document.prerendering){document.addEventListener("prerenderingchange",s,{once:true});}else{s();}'
			. '})(' . $config . ');';
		wp_print_inline_script_tag(
			$js,
			array(
				'id'               => 'mbaio-stats',
				'data-no-optimize' => '1',
				'data-no-defer'    => '1',
				'data-cfasync'     => 'false',
				'nowprocket'       => true,
			)
		);
	}

	/**
	 * Ausnahmen für WP Rocket.
	 *
	 * @param mixed $list Bisherige Liste.
	 * @return array<int, string>
	 */
	public static function rocket_exclusions( $list ): array {
		$list   = is_array( $list ) ? $list : array();
		$list[] = 'mbaio-stats';
		return $list;
	}

	/**
	 * Aufruf entgegennehmen.
	 */
	public function handle(): void {
		nocache_headers();
		if ( is_user_logged_in() || 'POST' !== ( $_SERVER['REQUEST_METHOD'] ?? '' ) ) { // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- Nur Vergleich.
			self::done();
		}
		$ua = isset( $_SERVER['HTTP_USER_AGENT'] ) ? substr( sanitize_text_field( wp_unslash( $_SERVER['HTTP_USER_AGENT'] ) ), 0, 500 ) : '';
		if ( '' === $ua || self::is_bot( $ua ) ) {
			self::done();
		}

		// Nur Aufrufe von der eigenen Website (Browser senden Sec-Fetch-Site mit).
		$fetch_site = isset( $_SERVER['HTTP_SEC_FETCH_SITE'] ) && is_string( $_SERVER['HTTP_SEC_FETCH_SITE'] ) ? sanitize_key( wp_unslash( $_SERVER['HTTP_SEC_FETCH_SITE'] ) ) : '';
		if ( 'cross-site' === $fetch_site ) {
			self::done();
		}

		// phpcs:disable WordPress.Security.NonceVerification.Missing -- Öffentlicher Zähler ohne Sitzung; Pfad und Seiten-ID sind vom Server signiert.
		$path    = isset( $_POST['u'] ) && is_string( $_POST['u'] ) ? wp_unslash( $_POST['u'] ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Nur mit gültiger Signatur verwendet (stammt aus clean_path()).
		$post_id = isset( $_POST['p'] ) && is_scalar( $_POST['p'] ) ? absint( $_POST['p'] ) : 0;
		$sig     = isset( $_POST['k'] ) && is_string( $_POST['k'] ) ? sanitize_key( wp_unslash( $_POST['k'] ) ) : '';
		// Signatur: Es lassen sich nur Seiten zählen, die die Website selbst ausgeliefert hat.
		if ( '' === $path || strlen( $path ) > 1024 || '' === $sig || ! self::valid_signature( $path, $post_id, $sig ) ) {
			self::done();
		}
		if ( $post_id > 0 ) {
			$post = get_post( $post_id );
			if ( ! $post || 'publish' !== $post->post_status || ! is_post_type_viewable( $post->post_type ) || post_password_required( $post ) ) {
				$post_id = 0;
			}
		}
		$referrer = isset( $_POST['r'] ) && is_string( $_POST['r'] ) ? esc_url_raw( wp_unslash( $_POST['r'] ) ) : '';
		// phpcs:enable WordPress.Security.NonceVerification.Missing

		Db::maybe_install();
		$day = current_time( 'Y-m-d' );
		Db::record(
			$day,
			self::visitor_hash( $day, $ua ),
			$path,
			$post_id,
			self::classify_referrer( $referrer ),
			self::device( $ua )
		);
		self::done();
	}

	/**
	 * Geräteart aus der Browserkennung (serverseitig, ohne Auslesen im Browser).
	 * iPads mit Desktop-Kennung (iPadOS-Standard) zählen dabei als Desktop.
	 *
	 * @param string $ua Browserkennung.
	 * @return string mobile, tablet oder desktop.
	 */
	public static function device( string $ua ): string {
		if ( 1 === preg_match( '/iPad|Tablet|PlayBook|Kindle|Silk/i', $ua ) || ( 1 === preg_match( '/Android/i', $ua ) && 1 !== preg_match( '/Mobile/i', $ua ) ) ) {
			return 'tablet';
		}
		if ( 1 === preg_match( '/Mobi|iPhone|iPod|Android|Windows Phone/i', $ua ) ) {
			return 'mobile';
		}
		return 'desktop';
	}

	/**
	 * Leere Antwort und Ende.
	 */
	private static function done(): void {
		status_header( 204 );
		exit;
	}

	/**
	 * Signatur für Pfad und Seiten-ID (bleibt gleich, damit Seiten-Caches funktionieren).
	 *
	 * @param string $path    Bereinigter Pfad.
	 * @param int    $post_id Seiten-ID.
	 */
	public static function sign( string $path, int $post_id ): string {
		return substr( hash_hmac( 'sha256', 'mbaio-stats|' . $path . '|' . $post_id, self::key() ), 0, 20 );
	}

	/**
	 * Signatur prüfen. Bis 1.44.0 hing sie an den WordPress-Salts – solche Seiten aus dem
	 * Seiten-Cache zählen weiter, bis der Cache erneuert ist.
	 *
	 * @param string $path    Bereinigter Pfad.
	 * @param int    $post_id Seiten-ID.
	 * @param string $sig     Gesendete Signatur.
	 */
	public static function valid_signature( string $path, int $post_id, string $sig ): bool {
		if ( hash_equals( self::sign( $path, $post_id ), $sig ) ) {
			return true;
		}
		$legacy = substr( hash_hmac( 'sha256', 'mbaio-stats|' . $path . '|' . $post_id, wp_salt( 'nonce' ) ), 0, 20 );
		return hash_equals( $legacy, $sig );
	}

	/**
	 * Eigener, dauerhafter Schlüssel für die Signatur. Unabhängig von den WordPress-Salts,
	 * damit neue Salts (z. B. nach einem Sicherheits-Plugin) keine Seiten aus dem Cache
	 * vom Zählen ausschließen.
	 */
	private static function key(): string {
		$key = get_option( self::KEY_OPTION, '' );
		if ( ! is_string( $key ) || strlen( $key ) < 32 ) {
			$key = wp_generate_password( 64, true, true );
			update_option( self::KEY_OPTION, $key, true );
		}
		return $key;
	}

	/**
	 * Bots und Messwerkzeuge erkennen (z. B. PageSpeed/Lighthouse).
	 *
	 * @param string $ua User-Agent.
	 */
	public static function is_bot( string $ua ): bool {
		return 1 === preg_match( '/bot|crawl|spider|slurp|headless|lighthouse|pagespeed|gtmetrix|pingdom|uptime|monitor|preview|facebookexternalhit|embedly|curl|wget|python|java\/|httpclient|phantom|scrapy|semrush|ahrefs|mj12|dataprovider/i', $ua );
	}

	/**
	 * Pfad bereinigen: nur der Pfad (ohne Parameter – dort stehen manchmal persönliche Daten).
	 *
	 * @param string $raw Pfad.
	 */
	public static function clean_path( string $raw ): string {
		$path = (string) wp_parse_url( $raw, PHP_URL_PATH );
		$path = rawurldecode( $path );
		$path = wp_check_invalid_utf8( (string) preg_replace( '/[\x00-\x1F\x7F<>"\']/', '', $path ) );
		if ( '' === $path || '/' !== $path[0] ) {
			return '';
		}
		if ( preg_match( '#^/(wp-admin|wp-json|wp-login|wp-content|wp-includes)(/|\.|$)#i', $path ) ) {
			return '';
		}
		return mb_substr( $path, 0, 255, 'UTF-8' );
	}

	/**
	 * Herkunft bestimmen: Suchmaschine, soziales Netzwerk, andere Website oder „direkt“.
	 * Gespeichert wird höchstens der Name der Website, nie die vollständige Adresse.
	 *
	 * @param string $referrer Verweisende Adresse.
	 */
	public static function classify_referrer( string $referrer ): string {
		$host = strtolower( (string) wp_parse_url( $referrer, PHP_URL_HOST ) );
		$host = (string) preg_replace( '/^(www\.|m\.|l\.|lm\.)/', '', $host );
		$own  = strtolower( (string) preg_replace( '/^www\./', '', (string) wp_parse_url( home_url(), PHP_URL_HOST ) ) );
		if ( '' === $host || $host === $own ) {
			return 'direct';
		}
		foreach ( self::SEARCH as $needle => $key ) {
			if ( self::host_matches( $host, $needle ) ) {
				return 'search:' . $key;
			}
		}
		foreach ( self::SOCIAL as $needle => $key ) {
			if ( self::host_matches( $host, $needle ) ) {
				return 'social:' . $key;
			}
		}
		return 'site:' . substr( (string) preg_replace( '/[^a-z0-9.\-]/', '', $host ), 0, 90 );
	}

	/**
	 * Passt der Hostname? „google.“ = beliebige Endung (google.de, news.google.com),
	 * „t.co“ = genau diese Domain oder eine Subdomain davon.
	 *
	 * @param string $host   Hostname.
	 * @param string $needle Muster.
	 */
	private static function host_matches( string $host, string $needle ): bool {
		if ( '.' === substr( $needle, -1 ) ) {
			return 1 === preg_match( '/(^|\.)' . preg_quote( substr( $needle, 0, -1 ), '/' ) . '\./', $host );
		}
		return $host === $needle || substr( $host, -strlen( '.' . $needle ) ) === '.' . $needle;
	}

	/**
	 * IP-Adresse (nur für den Tageswert, wird nie gespeichert). IPv6 auf das /64-Netz gekürzt,
	 * weil Smartphones die Adresse laufend wechseln.
	 */
	private static function ip(): string {
		/**
		 * IP-Adresse für den Tageswert anpassen. Sie wird nie gespeichert.
		 *
		 * @param string $ip IP-Adresse.
		 */
		$ip = (string) apply_filters( 'mbaio_stats_client_ip', Client_Ip::get() );
		return Client_Ip::network( $ip );
	}

	/**
	 * Verschlüsselter Tageswert eines Besuchers (Schlüssel wechselt täglich und wird verworfen).
	 *
	 * @param string $day Tag.
	 * @param string $ua  User-Agent.
	 */
	private static function visitor_hash( string $day, string $ua ): string {
		return substr( hash_hmac( 'sha256', self::ip() . '|' . $ua, self::salt( $day ) ), 0, 16 );
	}

	/**
	 * Tagesschlüssel: Pro Tag ein neuer Zufallsschlüssel. Sobald er angelegt wird, werden
	 * der Schlüssel und die Tageswerte des Vortags gelöscht.
	 *
	 * Direkt in der Datenbank (INSERT IGNORE), damit zwei gleichzeitige Aufrufe um Mitternacht
	 * nicht zwei verschiedene Schlüssel erzeugen.
	 *
	 * @param string $day Tag.
	 */
	private static function salt( string $day ): string {
		global $wpdb;
		$name = self::SALT_OPTION . '_' . str_replace( '-', '', $day );
		$salt = $wpdb->get_var( $wpdb->prepare( "SELECT option_value FROM {$wpdb->options} WHERE option_name = %s", $name ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		if ( is_string( $salt ) && '' !== $salt ) {
			return $salt;
		}
		$new      = wp_generate_password( 64, true, true );
		$inserted = $wpdb->query( $wpdb->prepare( "INSERT IGNORE INTO {$wpdb->options} (option_name, option_value, autoload) VALUES (%s, %s, 'off')", $name, $new ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		if ( 1 === (int) $inserted ) {
			self::forget( $day );
			return $new;
		}
		$salt = $wpdb->get_var( $wpdb->prepare( "SELECT option_value FROM {$wpdb->options} WHERE option_name = %s", $name ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		return is_string( $salt ) && '' !== $salt ? $salt : $new;
	}

	/**
	 * Tagesschlüssel und Tageswerte der Besucher vor einem Tag löschen
	 * (ohne Tag: alle, z. B. beim Ausschalten des Moduls).
	 *
	 * @param string $keep_day Tag, dessen Daten bleiben (JJJJ-MM-TT) oder ''.
	 */
	public static function forget( string $keep_day = '' ): void {
		global $wpdb;
		$keep = '' === $keep_day ? '' : self::SALT_OPTION . '_' . str_replace( '-', '', $keep_day );
		$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->options} WHERE option_name LIKE %s AND option_name <> %s", $wpdb->esc_like( self::SALT_OPTION ) . '%', $keep ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		wp_cache_delete( self::SALT_OPTION, 'options' );
		Db::forget_visitors( $keep_day );
	}
}
