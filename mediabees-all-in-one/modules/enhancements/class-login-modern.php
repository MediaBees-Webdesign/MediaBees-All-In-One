<?php
/**
 * Modernes Login-Design: helle Karte mit Logo, großen Feldern, Schalter
 * „Angemeldet bleiben“ und Knopf in der Markenfarbe (automatisch Elementor-Primärfarbe
 * oder eigene Farbe). Ohne JavaScript bleibt alles bedienbar (Links stehen dann in der Karte).
 *
 * @package MediaBees\AIO
 */

namespace MediaBees\AIO\Modules\Enhancements;

use MediaBees\AIO\Elementor_Colors;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Anmeldeseite im modernen Design.
 */
final class Login_Modern {

	/**
	 * Hooks registrieren.
	 */
	public function register(): void {
		add_action( 'login_enqueue_scripts', array( $this, 'style' ), 20 );
		add_filter( 'login_body_class', array( $this, 'body_class' ) );
		add_action( 'login_header', array( $this, 'background' ) );
		add_filter( 'login_message', array( $this, 'hello' ), 5 );
		add_filter( 'login_display_language_dropdown', '__return_false' );
		add_action( 'login_footer', array( $this, 'script' ), 99 );
	}

	/**
	 * Markenfarbe (#rrggbb): eigene Farbe, sonst Elementor-Primärfarbe, sonst WordPress-Blau.
	 */
	public static function color(): string {
		$settings = Enhancements_Module::settings();
		return Elementor_Colors::resolve( (string) $settings['login_color'], Enhancements_Module::LOGIN_COLOR_FALLBACK );
	}

	/**
	 * Farbe mit Deckkraft als rgba().
	 *
	 * @param string $hex   Farbe #rrggbb.
	 * @param float  $alpha Deckkraft 0–1.
	 */
	private static function rgba( string $hex, float $alpha ): string {
		$hex = ltrim( Elementor_Colors::hex( $hex ) ?: '#2271b1', '#' );
		return sprintf( 'rgba(%d,%d,%d,%s)', hexdec( substr( $hex, 0, 2 ) ), hexdec( substr( $hex, 2, 2 ) ), hexdec( substr( $hex, 4, 2 ) ), rtrim( rtrim( number_format( $alpha, 2, '.', '' ), '0' ), '.' ) );
	}

	/**
	 * Body-Klasse.
	 *
	 * @param string[] $classes Klassen.
	 * @return string[]
	 */
	public function body_class( $classes ) {
		$classes   = is_array( $classes ) ? $classes : array();
		$classes[] = 'mbaio-login';
		return $classes;
	}

	/**
	 * Hintergrund (Raster und weiche Farbflächen) – nur Dekoration.
	 */
	public function background(): void {
		echo '<div class="mbaio-login-bg" aria-hidden="true"><span class="mbaio-login-bg__grid"></span><span class="mbaio-login-bg__glow mbaio-login-bg__glow--a"></span><span class="mbaio-login-bg__glow mbaio-login-bg__glow--b"></span></div>' . "\n";
	}

	/**
	 * Aktuelle Aktion der Anmeldeseite.
	 */
	private static function action(): string {
		$action = isset( $_REQUEST['action'] ) && is_string( $_REQUEST['action'] ) ? sanitize_key( wp_unslash( $_REQUEST['action'] ) ) : 'login'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Nur Anzeige.
		return '' !== $action ? $action : 'login';
	}

	/**
	 * Überschrift über dem Formular (nur „Passwort vergessen?“, „Neues Passwort“, „Registrieren“; bei der Anmeldung keine).
	 *
	 * @param string $message Bisherige Nachricht.
	 * @return string
	 */
	public function hello( $message ) {
		$message = is_string( $message ) ? $message : '';
		if ( ! empty( $GLOBALS['interim_login'] ) ) {
			return $message;
		}
		switch ( self::action() ) {
			case 'lostpassword':
			case 'retrievepassword':
				$title = __( 'Passwort vergessen?', 'mediabees-all-in-one' );
				break;
			case 'rp':
			case 'resetpass':
				$title = __( 'Neues Passwort festlegen', 'mediabees-all-in-one' );
				break;
			case 'register':
				$title = __( 'Registrieren', 'mediabees-all-in-one' );
				break;
			default:
				return $message;
		}
		return '<div class="mbaio-login-hello"><p class="mbaio-login-hello__title">' . esc_html( $title ) . '</p></div>' . $message;
	}

	/**
	 * Kleines Skript: „Passwort vergessen?“ unter das Passwortfeld, Links unter die Karte.
	 */
	public function script(): void {
		?>
		<script>
		( function () {
			var login = document.getElementById( 'login' );
			if ( ! login ) { return; }
			document.body.classList.add( 'mbaio-login-js' );
			var lost = document.querySelector( '#nav .wp-login-lost-password' );
			var wrap = document.querySelector( '#loginform .user-pass-wrap' );
			if ( lost && wrap ) {
				// Unter das Passwortfeld (Tab-Reihenfolge: Benutzername → Passwort → … → Passwort vergessen?).
				var row = document.createElement( 'p' );
				row.className = 'mbaio-login-lost';
				row.appendChild( lost );
				wrap.appendChild( row );
				var nav = document.getElementById( 'nav' );
				if ( nav && ! nav.querySelector( 'a' ) ) { nav.parentNode.removeChild( nav ); }
			}
			var links = document.createElement( 'div' );
			links.className = 'mbaio-login-links';
			[ '#nav', '#backtoblog', '.privacy-policy-page-link' ].forEach( function ( sel ) {
				var el = login.querySelector( sel );
				if ( el ) { links.appendChild( el ); }
			} );
			if ( links.children.length ) { login.parentNode.insertBefore( links, login.nextSibling ); }
		}() );
		</script>
		<?php
	}

	/**
	 * CSS der Anmeldeseite.
	 */
	public function style(): void {
		$brand = self::color();
		$ink   = Elementor_Colors::readable_on( $brand );
		// Für Fokusrahmen und Links eine Farbe mit genug Kontrast auf Weiß.
		$strong = Elementor_Colors::contrast( $brand, '#ffffff' ) >= 3 ? $brand : '#1d2327';
		$vars   = 'body.login.mbaio-login{--mbaio-l-brand:' . $brand . ';--mbaio-l-ink:' . $ink . ';--mbaio-l-strong:' . $strong
			. ';--mbaio-l-soft:' . self::rgba( $brand, 0.28 ) . ';--mbaio-l-shadow:' . self::rgba( $brand, 0.35 )
			. ';--mbaio-l-glow:' . self::rgba( $brand, 0.55 ) . ';--mbaio-l-glow2:' . self::rgba( $brand, 0.32 ) . '}';
		$logo = '';
		if ( null !== Login_Branding::logo() ) {
			// Logo in der Karte etwas kleiner (höchstens 72 px hoch), Breite passt sich an.
			$logo = 'body.login.mbaio-login #login h1.wp-login-logo a{width:100%;max-width:100%;height:72px;max-height:72px;background-size:contain;background-position:center}';
		}
		wp_add_inline_style( 'login', $vars . self::css() . $logo );
	}

	/**
	 * Feste Regeln (Farben über CSS-Variablen).
	 */
	private static function css(): string {
		$b = 'body.login.mbaio-login';
		// Symbole als Hintergrundbild (Person, Schloss, Brief) – Strichfarbe #8c8f94.
		$svg = static function ( string $path ): string {
			return 'url("data:image/svg+xml,' . rawurlencode( '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="#8c8f94" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">' . $path . '</svg>' ) . '")';
		};
		$user = $svg( '<circle cx="12" cy="8" r="4"/><path d="M4 20c1.5-4 4.5-6 8-6s6.5 2 8 6"/>' );
		$lock = $svg( '<rect x="5" y="10" width="14" height="10" rx="2"/><path d="M8 10V7a4 4 0 0 1 8 0v3"/>' );

		return $b . '{display:flex;flex-direction:column;align-items:center;justify-content:center;min-height:100vh;margin:0;padding:32px 16px;box-sizing:border-box;background:#f7f7f4;color:#1d2327;font-family:-apple-system,BlinkMacSystemFont,"Segoe UI",Roboto,Oxygen-Sans,Ubuntu,Cantarell,"Helvetica Neue",sans-serif}'
			. 'html:has(body.login.mbaio-login){background:#f7f7f4;overflow-x:hidden}'
			// Hintergrund.
			. '.mbaio-login-bg{position:fixed;inset:0;z-index:0;overflow:hidden;pointer-events:none}'
			. '.mbaio-login-bg__grid{position:absolute;inset:0;background-image:linear-gradient(rgba(0,0,0,.035) 1px,transparent 1px),linear-gradient(90deg,rgba(0,0,0,.035) 1px,transparent 1px);background-size:44px 44px;-webkit-mask-image:radial-gradient(ellipse at center,#000 30%,transparent 75%);mask-image:radial-gradient(ellipse at center,#000 30%,transparent 75%)}'
			. '.mbaio-login-bg__glow{position:absolute;border-radius:50%;filter:blur(70px)}'
			. '.mbaio-login-bg__glow--a{width:520px;height:520px;left:-160px;top:-160px;background:var(--mbaio-l-glow)}'
			. '.mbaio-login-bg__glow--b{width:420px;height:420px;right:-120px;bottom:-140px;background:var(--mbaio-l-glow2)}'
			// Karte.
			. $b . ' #login{position:relative;z-index:1;width:100%;max-width:440px;margin:0;padding:40px 40px 34px;box-sizing:border-box;border:1px solid rgba(0,0,0,.06);border-top:5px solid var(--mbaio-l-brand);border-radius:24px;background:rgba(255,255,255,.94);box-shadow:0 1px 2px rgba(0,0,0,.04),0 24px 60px -12px rgba(30,30,10,.18)}'
			. '@media (prefers-reduced-motion:no-preference){' . $b . '.mbaio-login-js #login{animation:mbaio-login-in .45s cubic-bezier(.2,.8,.2,1) both}@keyframes mbaio-login-in{from{opacity:0;transform:translateY(12px)}}}'
			. $b . ' #login h1.wp-login-logo a{margin-bottom:28px}'
			. $b . ' .mbaio-login-hello{margin:0 0 24px;text-align:center}'
			. $b . ' .mbaio-login-hello__title{margin:0;color:#1d2327;font-size:26px;font-weight:700;line-height:1.25;letter-spacing:-.01em}'
			// Meldungen.
			. $b . ' #login .notice,' . $b . ' #login .message,' . $b . ' #login #login_error{margin:0 0 20px;padding:12px 14px;border:1px solid #c5d9ed;border-left-width:1px;border-radius:12px;background:#f0f6fc;color:#1d3a57;box-shadow:none;font-size:13.5px;line-height:1.5}'
			. $b . ' #login .notice p,' . $b . ' #login .message p,' . $b . ' #login #login_error p{margin:0;padding:0}'
			. $b . ' #login .notice-error,' . $b . ' #login #login_error{border-color:#f3c4c4;background:#fff4f4;color:#8a1f1f}'
			. $b . ' #login .notice-success{border-color:#b8e0c2;background:#f1faf3;color:#1e5a2e}'
			. $b . ' #login .notice a,' . $b . ' #login #login_error a{color:inherit;text-decoration:underline}'
			// Formular ohne eigenen Kasten.
			. $b . ' #login form{margin:0;padding:0;border:0;background:none;box-shadow:none;overflow:visible}'
			. $b . ' #login form p,' . $b . ' #login form .user-pass-wrap{margin:0 0 18px}'
			. $b . ' #login label{display:inline-block;margin:0 0 7px;color:#1d2327;font-size:14px;font-weight:600;line-height:1.4}'
			. $b . ' #login form .mbaio-login-lost{margin:8px 0 0;text-align:right;font-size:13.5px}'
			. $b . ' .mbaio-login-lost a{color:#50575e;text-decoration:underline;text-underline-offset:3px}'
			. $b . ' .mbaio-login-lost a:hover,' . $b . ' .mbaio-login-lost a:focus{color:#1d2327}'
			// Felder.
			. $b . ' #login form .input,' . $b . ' #login input[type=text],' . $b . ' #login input[type=email],' . $b . ' #login input[type=password]{width:100%;height:50px;min-height:50px;margin:0;padding:0 16px;box-sizing:border-box;border:1.5px solid #dcdcde;border-radius:12px;background-color:#fff;color:#1d2327;font-size:15px;line-height:1.4;box-shadow:none;transition:border-color .15s,box-shadow .15s}'
			. $b . ' #login form .input:focus,' . $b . ' #login input[type=text]:focus,' . $b . ' #login input[type=email]:focus,' . $b . ' #login input[type=password]:focus{border-color:var(--mbaio-l-strong);box-shadow:0 0 0 4px var(--mbaio-l-soft);outline:2px solid transparent}'
			. $b . ' #loginform #user_login,' . $b . ' #lostpasswordform #user_login{padding-left:46px;background:#fff ' . $user . ' no-repeat 15px center/20px 20px}'
			. $b . ' #loginform #user_pass{padding-left:46px;padding-right:52px;background:#fff ' . $lock . ' no-repeat 15px center/20px 20px}'
			. $b . ' .wp-pwd{position:relative}'
			. $b . ' #login .wp-pwd .button.wp-hide-pw{position:absolute;top:0;right:2px;width:48px;height:50px;min-height:50px;margin:0;padding:0;border:0;border-radius:12px;background:transparent;color:#8c8f94;box-shadow:none}'
			. $b . ' #login .wp-pwd .button.wp-hide-pw:hover{color:#1d2327}'
			. $b . ' #login .wp-pwd .button.wp-hide-pw:focus{box-shadow:0 0 0 2px var(--mbaio-l-strong);outline:2px solid transparent}'
			. $b . ' #login .wp-pwd .button.wp-hide-pw .dashicons{top:0;width:22px;height:22px;font-size:22px}'
			// „Angemeldet bleiben“ als Schalter.
			. $b . ' #login .forgetmenot{display:flex;align-items:center;gap:10px;float:none;margin:2px 0 22px}'
			. $b . ' #login .forgetmenot label{margin:0;font-weight:500;font-size:14.5px}'
			. $b . ' #login #rememberme{position:relative;flex:none;width:42px;height:24px;min-width:42px;margin:0;border:0;border-radius:999px;background:#c3c4c7;box-shadow:none;cursor:pointer;-webkit-appearance:none;appearance:none;transition:background .15s}'
			. $b . ' #login #rememberme::before{content:"";position:absolute;top:3px;left:3px;width:18px;height:18px;margin:0;border-radius:50%;background:#fff;box-shadow:0 1px 3px rgba(0,0,0,.25);transition:left .15s}'
			. $b . ' #login #rememberme:checked{background:var(--mbaio-l-brand)}'
			. $b . ' #login #rememberme:checked::before{content:"";left:21px;float:none}'
			. $b . ' #login #rememberme:focus-visible{box-shadow:0 0 0 3px #fff,0 0 0 5px var(--mbaio-l-strong);outline:2px solid transparent}'
			// Knopf.
			. $b . ' #login .submit{float:none;margin:0;padding:0}'
			. $b . ' #login .submit .button-primary,' . $b . ' #login .button-primary{float:none;width:100%;height:52px;min-height:52px;margin:0;padding:0 20px;border:0;border-radius:12px;background:var(--mbaio-l-brand);color:var(--mbaio-l-ink);font-size:16px;font-weight:700;line-height:52px;text-shadow:none;box-shadow:0 6px 18px var(--mbaio-l-shadow);transition:filter .15s,transform .15s}'
			. $b . ' #login .button-primary:hover{filter:brightness(.95);background:var(--mbaio-l-brand);color:var(--mbaio-l-ink)}'
			. $b . ' #login .button-primary:active{transform:translateY(1px)}'
			. $b . ' #login .button-primary:focus{box-shadow:0 0 0 3px #fff,0 0 0 5px var(--mbaio-l-strong);outline:2px solid transparent}'
			. $b . ' #login .button-secondary:not(.wp-hide-pw){border-radius:10px}'
			// Links (ohne JS in der Karte, mit JS darunter).
			. $b . ' #nav,' . $b . ' #backtoblog,' . $b . ' .privacy-policy-page-link{margin:16px 0 0;padding:0;text-align:center;font-size:13.5px}'
			. $b . ' #nav a,' . $b . ' #backtoblog a,' . $b . ' .privacy-policy-page-link a{color:#50575e;text-decoration:none}'
			. $b . ' #nav a:hover,' . $b . ' #backtoblog a:hover,' . $b . ' .privacy-policy-page-link a:hover,' . $b . ' #nav a:focus,' . $b . ' #backtoblog a:focus,' . $b . ' .privacy-policy-page-link a:focus{color:#1d2327;text-decoration:underline}'
			. $b . ' .mbaio-login-links{position:relative;z-index:1;display:flex;flex-wrap:wrap;justify-content:center;gap:6px 24px;margin:22px 0 0}'
			. $b . ' .mbaio-login-links > *{margin:0}'
			// Handy.
			. '@media (max-width:480px){' . $b . '{justify-content:flex-start;padding:24px 14px}' . $b . ' #login{padding:30px 22px 26px}' . $b . ' .mbaio-login-hello__title{font-size:23px}}'
			// Kleines Fenster „Sitzung abgelaufen“.
			. 'body.login.mbaio-login.interim-login{padding:16px;justify-content:flex-start}'
			. 'body.login.mbaio-login.interim-login .mbaio-login-bg{display:none}'
			. 'body.login.mbaio-login.interim-login #login{padding:24px 24px 20px;box-shadow:none;animation:none}';
	}
}
