<?php
/**
 * Eigene Login-Adresse statt /wp-login.php.
 *
 * Die Anmeldeseite von WordPress ist unter der neuen Adresse erreichbar; /wp-login.php
 * und – für nicht angemeldete Besucher – /wp-admin antworten mit „nicht gefunden“.
 * Das hält automatisierte Passwort-Angriffe fern, die stur /wp-login.php aufrufen.
 * Alle Links, die WordPress selbst erzeugt (Abmelden, Passwort vergessen, E-Mails,
 * Anmelde-Widgets von Elementor Pro usw.), zeigen automatisch auf die neue Adresse.
 *
 * Notbremse: define( 'MBAIO_DISABLE_LOGIN_SLUG', true ); in der wp-config.php schaltet
 * die Funktion ab, ohne dass man sich anmelden muss. Bei Multisite ist sie nicht verfügbar.
 *
 * @package MediaBees\AIO
 */

namespace MediaBees\AIO\Modules\Security;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Login-Adresse ändern.
 */
final class Login_Slug {

	/**
	 * Konstante für den Notfall (in der wp-config.php).
	 */
	public const DISABLE_CONSTANT = 'MBAIO_DISABLE_LOGIN_SLUG';

	/**
	 * Länge der Adresse.
	 */
	public const MIN_LENGTH = 4;
	public const MAX_LENGTH = 40;

	/**
	 * Adressen, die nicht erlaubt sind (von WordPress belegt oder zu leicht zu erraten).
	 */
	private const RESERVED = array(
		'admin',
		'administrator',
		'anmelden',
		'anmeldung',
		'backend',
		'comments',
		'dashboard',
		'einloggen',
		'embed',
		'feed',
		'llms',
		'log-in',
		'login',
		'page',
		'robots',
		'search',
		'sign-in',
		'signin',
		'sitemap',
		'trackback',
		'wp-activate',
		'wp-admin',
		'wp-content',
		'wp-cron',
		'wp-includes',
		'wp-json',
		'wp-login',
		'wp-signup',
		'wp-sitemap',
		'xmlrpc',
	);

	/**
	 * Die neue Adresse (bereinigt).
	 *
	 * @var string
	 */
	private string $slug;

	/**
	 * Ruft dieser Request die neue Anmeldeadresse auf?
	 *
	 * @var bool
	 */
	private bool $serve = false;

	/**
	 * Wurde /wp-login.php (o. Ä.) direkt aufgerufen?
	 *
	 * @var bool
	 */
	private bool $blocked_script = false;

	/**
	 * Konstruktor.
	 *
	 * @param string $slug Neue Adresse.
	 */
	public function __construct( string $slug ) {
		$this->slug = $slug;
	}

	/**
	 * Kann die Funktion auf dieser Installation genutzt werden?
	 */
	public static function available(): bool {
		return ! is_multisite() && ! self::disabled_by_constant();
	}

	/**
	 * Per Konstante in der wp-config.php abgeschaltet?
	 */
	public static function disabled_by_constant(): bool {
		return defined( self::DISABLE_CONSTANT ) && (bool) constant( self::DISABLE_CONSTANT );
	}

	/**
	 * Hooks registrieren. Läuft beim Laden der Module (plugins_loaded).
	 */
	public function register(): void {
		if ( '' === $this->slug || ! self::available() || ( defined( 'WP_CLI' ) && WP_CLI ) ) {
			return;
		}

		$this->detect();

		// Sperren möglichst früh, die Anmeldeseite möglichst spät ausliefern – so laufen
		// alle wp_loaded-Aufgaben anderer Plugins wie bei einem normalen Aufruf.
		// setup_theme: der Customizer leitet schon dort zur Anmeldung weiter.
		add_action( 'setup_theme', array( $this, 'block' ), 0 );
		add_action( 'wp_loaded', array( $this, 'block' ), 1 );
		add_action( 'wp_loaded', array( $this, 'serve' ), PHP_INT_MAX );

		add_filter( 'site_url', array( $this, 'filter_url' ), 100 );
		add_filter( 'network_site_url', array( $this, 'filter_url' ), 100 );
		add_filter( 'wp_redirect', array( $this, 'filter_redirect' ), 100 );

		// WordPress leitet /login, /admin und /dashboard sonst zur Anmeldung weiter.
		remove_action( 'template_redirect', 'wp_redirect_admin_locations', 1000 );
	}

	/* ---------------------------------------------------------------------
	 * Adresse
	 * ------------------------------------------------------------------- */

	/**
	 * Eingabe zu einer Adresse machen (Kleinbuchstaben, Ziffern, Bindestriche).
	 *
	 * @param mixed $raw Eingabe.
	 */
	public static function clean( $raw ): string {
		if ( ! is_scalar( $raw ) ) {
			return '';
		}
		$slug = sanitize_title( trim( (string) $raw, " \t\n\r\0\x0B/" ) );
		$slug = (string) preg_replace( '/[^a-z0-9-]/', '', strtolower( $slug ) );
		return trim( (string) preg_replace( '/-+/', '-', $slug ), '-' );
	}

	/**
	 * Prüft eine (bereinigte) Adresse. Liefert eine Fehlermeldung oder null.
	 *
	 * @param string $slug Adresse.
	 */
	public static function validate( string $slug ): ?string {
		$length = strlen( $slug );
		if ( $length < self::MIN_LENGTH || $length > self::MAX_LENGTH ) {
			/* translators: 1: Mindestlänge, 2: Höchstlänge */
			return sprintf( __( 'Die Login-Adresse muss %1$d bis %2$d Zeichen lang sein (Buchstaben, Ziffern, Bindestriche).', 'mediabees-all-in-one' ), self::MIN_LENGTH, self::MAX_LENGTH );
		}
		if ( ! preg_match( '/[a-z]/', $slug ) ) {
			return __( 'Die Login-Adresse muss mindestens einen Buchstaben enthalten.', 'mediabees-all-in-one' );
		}
		if ( in_array( $slug, self::RESERVED, true ) ) {
			/* translators: %s: Adresse */
			return sprintf( __( '„%s“ ist von WordPress belegt oder zu leicht zu erraten. Bitte wähle eine andere Login-Adresse.', 'mediabees-all-in-one' ), $slug );
		}
		// Ein echter Ordner gleichen Namens würde vom Webserver direkt ausgeliefert.
		if ( is_dir( ABSPATH . $slug ) || file_exists( ABSPATH . $slug ) ) {
			/* translators: %s: Adresse */
			return sprintf( __( 'Auf dem Server gibt es bereits einen Ordner oder eine Datei „%s“. Bitte wähle eine andere Login-Adresse.', 'mediabees-all-in-one' ), $slug );
		}
		$existing = get_posts(
			array(
				'name'             => $slug,
				'post_type'        => array_values( get_post_types( array( 'public' => true ) ) ),
				'post_status'      => array( 'publish', 'private', 'draft', 'pending', 'future' ),
				'numberposts'      => 1,
				'fields'           => 'ids',
				'suppress_filters' => true,
			)
		);
		if ( $existing ) {
			/* translators: %s: Adresse */
			return sprintf( __( 'Unter „%s“ gibt es schon eine Seite oder einen Beitrag. Bitte wähle eine andere Login-Adresse.', 'mediabees-all-in-one' ), $slug );
		}
		return null;
	}

	/**
	 * Zufälliger Vorschlag, z. B. „zugang-k7m2qx“.
	 */
	public static function suggestion(): string {
		$chars = 'abcdefghjkmnpqrstuvwxyz23456789';
		$out   = '';
		for ( $i = 0; $i < 6; $i++ ) {
			$out .= $chars[ random_int( 0, strlen( $chars ) - 1 ) ];
		}
		return 'zugang-' . $out;
	}

	/**
	 * Vollständige Anmeldeadresse.
	 *
	 * @param string      $slug   Adresse.
	 * @param string|null $scheme Schema (http, https, login, login_post …).
	 */
	public static function url_for( string $slug, ?string $scheme = null ): string {
		if ( '' === (string) get_option( 'permalink_structure' ) ) {
			return home_url( '/', $scheme ) . '?' . $slug;
		}
		return user_trailingslashit( home_url( '/' . $slug, $scheme ) );
	}

	/**
	 * Pfad der Startseite mit Schrägstrich am Ende, z. B. „/“ oder „/unterordner/“.
	 */
	private static function home_path(): string {
		$path = wp_parse_url( home_url( '/' ), PHP_URL_PATH );
		return trailingslashit( is_string( $path ) && '' !== $path ? $path : '/' );
	}

	/**
	 * Pfad des aktuellen Aufrufs (dekodiert, klein geschrieben).
	 */
	private static function request_path(): string {
		$uri  = isset( $_SERVER['REQUEST_URI'] ) ? (string) wp_unslash( $_SERVER['REQUEST_URI'] ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Wird nur verglichen.
		$path = wp_parse_url( 'http://placeholder' . ( '' !== $uri && '/' === $uri[0] ? $uri : '/' . $uri ), PHP_URL_PATH );
		return strtolower( rawurldecode( is_string( $path ) ? $path : '/' ) );
	}

	/* ---------------------------------------------------------------------
	 * Requests
	 * ------------------------------------------------------------------- */

	/**
	 * Erkennt, ob der Aufruf der Anmeldeseite gilt.
	 */
	private function detect(): void {
		global $pagenow;

		$path   = self::request_path();
		$script = basename( $path );
		$now    = is_string( $pagenow ) ? $pagenow : '';

		// Direkter Aufruf der alten Anmeldeseite (und der Registrierungsseiten, die zu ihr weiterleiten).
		foreach ( array( 'wp-login.php', 'wp-signup.php', 'wp-activate.php' ) as $file ) {
			if ( $file === $now || $file === $script ) {
				$this->blocked_script = true;
				return;
			}
		}

		$home = self::home_path();
		$rest = 0 === strpos( $path, $home ) ? substr( $path, strlen( $home ) ) : '';
		if ( 0 === strpos( $rest, 'index.php/' ) ) {
			$rest = substr( $rest, strlen( 'index.php/' ) );
		}
		$rest = trim( $rest, '/' );

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Nur Erkennung der Adresse.
		$query = isset( $_GET[ $this->slug ] ) && ( '' === $rest || 'index.php' === $rest );

		if ( $rest === $this->slug || $query ) {
			$this->serve = true;
			$pagenow     = 'wp-login.php'; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Andere Plugins sollen die Anmeldeseite erkennen.
		}
	}

	/**
	 * Direkte Aufrufe von /wp-login.php und /wp-admin (nicht angemeldet) sperren.
	 */
	public function block(): void {
		global $pagenow;

		if ( $this->blocked_script ) {
			// Passwortgeschützte Seiten senden ihr Formular an wp-login.php?action=postpass –
			// das bleibt erlaubt (setzt nur ein Cookie, keine Anmeldung).
			// Exakter Vergleich mit dem Rohwert: wp-login.php vergleicht ebenfalls exakt,
			// sonst ließe sich mit „PostPass“ o. Ä. das normale Login-Formular aufrufen.
			// phpcs:disable WordPress.Security.NonceVerification -- Nur Vergleich, keine Verarbeitung.
			$is_postpass = isset( $_GET['action'], $_POST['post_password'] )
				&& 'postpass' === $_GET['action']
				&& ( ! isset( $_POST['action'] ) || 'postpass' === $_POST['action'] )
				&& isset( $_SERVER['REQUEST_METHOD'] ) && 'POST' === $_SERVER['REQUEST_METHOD']
				&& 'wp-login.php' === basename( self::request_path() );
			// phpcs:enable
			if ( $is_postpass ) {
				return;
			}
			self::not_found();
		}

		if ( is_admin() && ! $this->serve && ! is_user_logged_in() && ! wp_doing_ajax() && ! wp_doing_cron() && 'admin-post.php' !== $pagenow ) {
			self::not_found();
		}
	}

	/**
	 * Anmeldeseite unter der neuen Adresse ausliefern.
	 */
	public function serve(): void {
		if ( ! $this->serve ) {
			return;
		}
		// wp-login.php erwartet diese Variablen global (wie bei einem direkten Aufruf).
		global $error, $interim_login, $action, $user_login;

		require ABSPATH . 'wp-login.php';
		exit;
	}

	/**
	 * Schlichte 404-Seite ohne Hinweise auf WordPress oder die neue Adresse.
	 */
	public static function not_found(): void {
		if ( ! headers_sent() ) {
			status_header( 404 );
			nocache_headers();
			header( 'Content-Type: text/html; charset=utf-8' );
			header( 'X-Robots-Tag: noindex, nofollow' );
		}
		$name = html_entity_decode( (string) get_bloginfo( 'name' ), ENT_QUOTES | ENT_HTML5, 'UTF-8' );
		?>
<!DOCTYPE html>
<html lang="<?php echo esc_attr( str_replace( '_', '-', substr( get_locale(), 0, 5 ) ) ); ?>">
<head>
<meta charset="utf-8" />
<meta name="viewport" content="width=device-width, initial-scale=1" />
<meta name="robots" content="noindex, nofollow" />
<title><?php echo esc_html( __( 'Seite nicht gefunden', 'mediabees-all-in-one' ) . ( '' !== $name ? ' – ' . $name : '' ) ); ?></title>
<style>body{margin:0;font-family:system-ui,-apple-system,"Segoe UI",Roboto,Arial,sans-serif;background:#f6f7f7;color:#1d2327;display:grid;place-items:center;min-height:100vh}main{max-width:32rem;padding:2rem;text-align:center}h1{font-size:1.75rem;margin:0 0 .5rem}p{margin:0 0 1.5rem;line-height:1.5}a{color:#1d2327;font-weight:600}a:focus{outline:2px solid #1d2327;outline-offset:3px}</style>
</head>
<body>
<main>
<h1><?php esc_html_e( 'Seite nicht gefunden', 'mediabees-all-in-one' ); ?></h1>
<p><?php esc_html_e( 'Die aufgerufene Adresse gibt es nicht.', 'mediabees-all-in-one' ); ?></p>
<p><a href="<?php echo esc_url( home_url( '/' ) ); ?>"><?php esc_html_e( 'Zur Startseite', 'mediabees-all-in-one' ); ?></a></p>
</main>
</body>
</html>
		<?php
		exit;
	}

	/* ---------------------------------------------------------------------
	 * Links umschreiben
	 * ------------------------------------------------------------------- */

	/**
	 * Links auf wp-login.php dieser Website auf die neue Adresse umschreiben
	 * (site_url, network_site_url und Weiterleitungen).
	 *
	 * @param string $url Adresse.
	 * @return string
	 */
	public function filter_url( $url ) {
		if ( ! is_string( $url ) || false === stripos( $url, 'wp-login.php' ) ) {
			return $url;
		}
		return $this->rewrite( $url );
	}

	/**
	 * Weiterleitungen umschreiben. Leitet WordPress einen nicht angemeldeten Besucher aus
	 * dem Backend zur Anmeldung um (z. B. auth_redirect()), gibt es stattdessen „nicht
	 * gefunden“ – sonst stünde die neue Adresse im Location-Header.
	 *
	 * @param string $location Ziel.
	 * @return string
	 */
	public function filter_redirect( $location ) {
		if ( ! is_string( $location ) || false === stripos( $location, 'wp-login.php' ) ) {
			return $location;
		}
		$new = $this->rewrite( $location );
		if ( $new !== $location && ! $this->serve && is_admin() && ! wp_doing_ajax() && ! is_user_logged_in() ) {
			global $pagenow;
			if ( 'admin-post.php' !== $pagenow ) {
				self::not_found();
			}
		}
		return $new;
	}

	/**
	 * Schreibt eine Adresse um, wenn sie auf wp-login.php dieser Website zeigt.
	 *
	 * @param string $url Adresse.
	 */
	public function rewrite( string $url ): string {
		$parts = wp_parse_url( $url );
		if ( ! is_array( $parts ) ) {
			return $url;
		}
		$path = (string) ( $parts['path'] ?? '' );
		if ( 'wp-login.php' !== strtolower( basename( $path ) ) ) {
			return $url;
		}
		if ( isset( $parts['host'] ) ) {
			$hosts = array(
				strtolower( (string) wp_parse_url( home_url(), PHP_URL_HOST ) ),
				strtolower( (string) wp_parse_url( site_url(), PHP_URL_HOST ) ),
			);
			if ( ! in_array( strtolower( $parts['host'] ), $hosts, true ) ) {
				return $url;
			}
		}

		$query = (string) ( $parts['query'] ?? '' );
		parse_str( $query, $args );
		// Das Kennwort-Formular geschützter Seiten verrät die neue Adresse nicht.
		if ( isset( $args['action'] ) && 'postpass' === $args['action'] ) {
			return $url;
		}

		$scheme = isset( $parts['scheme'] ) && in_array( strtolower( $parts['scheme'] ), array( 'http', 'https' ), true ) ? strtolower( $parts['scheme'] ) : null;
		$new    = self::url_for( $this->slug, $scheme );
		if ( '' !== $query ) {
			$new .= ( false === strpos( $new, '?' ) ? '?' : '&' ) . $query;
		}
		if ( isset( $parts['fragment'] ) ) {
			$new .= '#' . $parts['fragment'];
		}
		return $new;
	}
}
