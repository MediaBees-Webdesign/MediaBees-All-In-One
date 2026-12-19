<?php
/**
 * Wartungsseite bei Updates: legt die WordPress-Drop-in-Datei wp-content/maintenance.php an.
 * WordPress zeigt sie statt der englischen Meldung „Briefly unavailable for scheduled maintenance“,
 * solange ein Update von WordPress, Plugins oder Themes läuft (Datei .maintenance im Hauptordner).
 *
 * Die Datei ist eigenständig (Logo, Name und Markenfarbe fest eingetragen, kein WordPress-Code,
 * nichts von außen) und funktioniert deshalb auch, während MB All-In-One selbst aktualisiert wird.
 * Fremde maintenance.php-Dateien werden nie überschrieben oder gelöscht.
 *
 * @package MediaBees\AIO
 */

namespace MediaBees\AIO\Modules\Enhancements;

use MediaBees\AIO\Admin_Dashboard;
use MediaBees\AIO\Elementor_Colors;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Wartungsseite (Drop-in).
 */
final class Maintenance_Page {

	/**
	 * Kennung in der Datei – nur Dateien mit dieser Kennung gehören dem Plugin.
	 */
	public const MARK = 'MB All-In-One Wartungsseite';

	/**
	 * Transient: Abgleich kürzlich erfolgt (spart Arbeit bei jedem Seitenaufruf).
	 */
	public const CHECK_TRANSIENT = 'mbaio_maintenance_checked';

	/**
	 * admin-post-Aktion für die Vorschau.
	 */
	public const PREVIEW_ACTION = 'mbaio_maintenance_preview';

	/**
	 * Standard-Überschrift.
	 */
	public const DEFAULT_TITLE = 'Gleich sind wir wieder da';

	/**
	 * Höchstlänge der eigenen Überschrift.
	 */
	public const TITLE_MAX = 80;

	/**
	 * Sekunden bis zum automatischen Neuladen (Fallback ohne fetch) bzw. Prüfabstand.
	 */
	private const RETRY_SECONDS = 15;

	/**
	 * Hooks registrieren (immer, wenn das Modul Optimierungen läuft – auch bei ausgeschalteter
	 * Funktion, damit eine eigene Datei dann entfernt wird).
	 */
	public static function register(): void {
		add_action( 'init', array( self::class, 'maybe_sync' ), 99 );
		add_action( 'update_option_' . Enhancements_Module::SETTINGS_OPTION, array( self::class, 'sync_now' ) );
		add_action( 'add_option_' . Enhancements_Module::SETTINGS_OPTION, array( self::class, 'sync_now' ) );
		// Logo, Name oder Farbe geändert → beim nächsten Aufruf neu abgleichen.
		foreach ( array( 'update_option_blogname', 'update_option_site_icon', 'customize_save_after', 'elementor/core/files/clear_cache' ) as $hook ) {
			add_action( $hook, array( self::class, 'mark_stale' ) );
		}
		// Kurz bevor ein Update beginnt: Datei auf den aktuellen Stand bringen.
		add_filter( 'upgrader_pre_download', array( self::class, 'before_update' ), 1 );
		if ( is_admin() ) {
			add_action( 'admin_post_' . self::PREVIEW_ACTION, array( self::class, 'preview' ) );
		}
	}

	/**
	 * Pfad der Drop-in-Datei.
	 */
	public static function path(): string {
		return WP_CONTENT_DIR . '/maintenance.php';
	}

	/**
	 * Grund, warum die Funktion hier nicht wirken kann, oder ''.
	 */
	public static function unavailable_reason(): string {
		if ( is_multisite() ) {
			return __( 'Auf Multisite-Installationen nicht verfügbar (alle Websites teilen sich den Ordner wp-content).', 'mediabees-all-in-one' );
		}
		if ( self::foreign_file() ) {
			return __( 'Im Ordner wp-content liegt bereits eine eigene maintenance.php (von einem anderen Plugin oder vom Hoster). Sie bleibt unverändert – die Wartungsseite von MB All-In-One wirkt deshalb hier nicht.', 'mediabees-all-in-one' );
		}
		if ( ! file_exists( self::path() ) && ! wp_is_writable( WP_CONTENT_DIR ) ) {
			return __( 'Der Ordner wp-content ist nicht beschreibbar – die Wartungsseite kann nicht angelegt werden.', 'mediabees-all-in-one' );
		}
		return '';
	}

	/**
	 * Liegt eine fremde maintenance.php vor?
	 */
	public static function foreign_file(): bool {
		return file_exists( self::path() ) && ! self::is_ours();
	}

	/**
	 * Gehört die vorhandene Datei dem Plugin?
	 */
	public static function is_ours(): bool {
		$path = self::path();
		if ( ! is_file( $path ) || ! is_readable( $path ) ) {
			return false;
		}
		$head = file_get_contents( $path, false, null, 0, 600 ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Lokale Datei.
		return is_string( $head ) && false !== strpos( $head, self::MARK );
	}

	/**
	 * Ist die Funktion eingeschaltet?
	 */
	public static function enabled(): bool {
		return ! empty( Enhancements_Module::settings()['maintenance_page'] );
	}

	/**
	 * Abgleich höchstens einmal pro Stunde (auf allen Seitenaufrufen).
	 */
	public static function maybe_sync(): void {
		if ( false !== get_transient( self::CHECK_TRANSIENT ) ) {
			return;
		}
		set_transient( self::CHECK_TRANSIENT, 1, HOUR_IN_SECONDS );
		self::safe_sync();
	}

	/**
	 * Sofort abgleichen (z. B. nach dem Speichern der Einstellungen).
	 */
	public static function sync_now(): void {
		set_transient( self::CHECK_TRANSIENT, 1, HOUR_IN_SECONDS );
		self::safe_sync();
	}

	/**
	 * Beim nächsten Aufruf neu abgleichen.
	 */
	public static function mark_stale(): void {
		delete_transient( self::CHECK_TRANSIENT );
	}

	/**
	 * Vor einem Update abgleichen (Filter, gibt den Wert unverändert zurück).
	 *
	 * @param mixed $reply Wert des Filters.
	 * @return mixed
	 */
	public static function before_update( $reply ) {
		self::safe_sync();
		return $reply;
	}

	/**
	 * Abgleich, der nie einen Fehler nach außen gibt.
	 */
	private static function safe_sync(): void {
		try {
			self::sync();
		} catch ( \Throwable $e ) {
			return;
		}
	}

	/**
	 * Datei anlegen, aktualisieren oder entfernen.
	 *
	 * @return string 'written' | 'current' | 'removed' | 'off' | 'foreign' | 'unavailable' | 'failed'
	 */
	public static function sync(): string {
		if ( ! self::enabled() ) {
			return self::remove() ? 'removed' : 'off';
		}
		if ( is_multisite() ) {
			return 'unavailable';
		}
		if ( self::foreign_file() ) {
			return 'foreign';
		}
		$content = self::file_content();
		$path    = self::path();
		if ( is_file( $path ) ) {
			$current = file_get_contents( $path ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Lokale Datei.
			if ( $current === $content ) {
				return 'current';
			}
		}
		if ( ! wp_is_writable( is_file( $path ) ? $path : WP_CONTENT_DIR ) ) {
			return 'failed';
		}
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- Drop-in wie .htaccess, direkt geschrieben.
		return false !== file_put_contents( $path, $content, LOCK_EX ) ? 'written' : 'failed';
	}

	/**
	 * Eigene Datei entfernen (fremde bleiben).
	 *
	 * @return bool Ob eine Datei gelöscht wurde.
	 */
	public static function remove(): bool {
		if ( ! self::is_ours() ) {
			return false;
		}
		return wp_delete_file_from_directory( self::path(), WP_CONTENT_DIR ) && ! file_exists( self::path() );
	}

	/**
	 * Vorschau (admin-post): zeigt die Seite mit den aktuellen Einstellungen.
	 */
	public static function preview(): void {
		if ( ! current_user_can( Admin_Dashboard::CAPABILITY ) ) {
			wp_die( esc_html__( 'Du hast keine Berechtigung für diese Seite.', 'mediabees-all-in-one' ), 403 );
		}
		check_admin_referer( self::PREVIEW_ACTION );
		nocache_headers();
		header( 'Content-Type: text/html; charset=utf-8' );
		header( 'X-Robots-Tag: noindex, nofollow' );
		echo self::html(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Inhalt in html() maskiert.
		exit;
	}

	/**
	 * Adresse der Vorschau.
	 */
	public static function preview_url(): string {
		return wp_nonce_url( admin_url( 'admin-post.php?action=' . self::PREVIEW_ACTION ), self::PREVIEW_ACTION );
	}

	/**
	 * Überschrift (eigene oder Standard).
	 */
	public static function title(): string {
		$title = (string) ( Enhancements_Module::settings()['maintenance_title'] ?? '' );
		return '' !== $title ? $title : self::DEFAULT_TITLE;
	}

	/**
	 * Bereinigt die eigene Überschrift.
	 *
	 * @param mixed $value Rohwert.
	 */
	public static function sanitize_title( $value ): string {
		if ( ! is_string( $value ) ) {
			return '';
		}
		$value = trim( sanitize_text_field( $value ) );
		if ( function_exists( 'mb_substr' ) ) {
			return mb_substr( $value, 0, self::TITLE_MAX );
		}
		return substr( $value, 0, self::TITLE_MAX );
	}

	/**
	 * Vollständiger Inhalt der Drop-in-Datei (PHP-Kopf + HTML).
	 * Alle eingesetzten Werte sind maskiert; „<?“ kann deshalb nicht im HTML stehen.
	 */
	public static function file_content(): string {
		$message = 'Wir aktualisieren gerade unsere Website. Bitte versuchen Sie es in einer Minute erneut.';
		$php     = "<?php\n"
			. '/* ' . self::MARK . " – automatisch erzeugt von MB All-In-One (Optimierungen → Wartungsseite bei Updates).\n"
			. " * Nicht von Hand bearbeiten: Änderungen werden überschrieben. Ausschalten im Plugin entfernt die Datei. */\n"
			. "if ( ! defined( 'ABSPATH' ) ) {\n\texit;\n}\n"
			. "if ( ! headers_sent() ) {\n"
			. "\t\$mbaio_proto = isset( \$_SERVER['SERVER_PROTOCOL'] ) && is_string( \$_SERVER['SERVER_PROTOCOL'] ) && preg_match( '#^HTTP/[0-9.]+$#', \$_SERVER['SERVER_PROTOCOL'] ) ? \$_SERVER['SERVER_PROTOCOL'] : 'HTTP/1.1';\n"
			. "\theader( \$mbaio_proto . ' 503 Service Unavailable', true, 503 );\n"
			. "\theader( 'Retry-After: 60' );\n"
			. "\theader( 'Cache-Control: no-cache, no-store, must-revalidate, max-age=0' );\n"
			. "\theader( 'X-Robots-Tag: noindex' );\n"
			. "}\n"
			. "\$mbaio_uri  = isset( \$_SERVER['REQUEST_URI'] ) ? (string) \$_SERVER['REQUEST_URI'] : '';\n"
			. "\$mbaio_acc  = isset( \$_SERVER['HTTP_ACCEPT'] ) ? (string) \$_SERVER['HTTP_ACCEPT'] : '';\n"
			. "if ( false !== strpos( \$mbaio_uri, '/wp-json/' ) || false !== strpos( \$mbaio_uri, 'rest_route=' ) || ( false !== strpos( \$mbaio_acc, 'application/json' ) && false === strpos( \$mbaio_acc, 'text/html' ) ) ) {\n"
			. "\tif ( ! headers_sent() ) {\n\t\theader( 'Content-Type: application/json; charset=utf-8' );\n\t}\n"
			. "\techo '" . str_replace( array( '\\', "'" ), array( '\\\\', "\\'" ), (string) wp_json_encode( array( 'code' => 'maintenance', 'message' => $message, 'data' => array( 'status' => 503 ) ), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES ) ) . "';\n"
			. "\treturn;\n"
			. "}\n"
			. "if ( ! headers_sent() ) {\n\theader( 'Content-Type: text/html; charset=utf-8' );\n}\n"
			. "?>\n";
		return $php . self::html() . "\n";
	}

	/**
	 * HTML der Seite (eigenständig: Inline-CSS und -Skript, keine externen Dateien außer dem Logo).
	 */
	public static function html(): string {
		$settings = Enhancements_Module::settings();
		$brand    = Elementor_Colors::resolve( (string) $settings['login_color'], Enhancements_Module::LOGIN_COLOR_FALLBACK );
		$brand    = '' !== Elementor_Colors::hex( $brand ) ? Elementor_Colors::hex( $brand ) : Enhancements_Module::LOGIN_COLOR_FALLBACK;
		$name     = wp_specialchars_decode( (string) get_bloginfo( 'name' ), ENT_QUOTES );
		$name     = '' !== trim( $name ) ? $name : (string) wp_parse_url( home_url(), PHP_URL_HOST );
		$title    = self::title();
		$logo     = Login_Branding::logo();

		if ( null !== $logo ) {
			$w = max( 1, $logo['width'] );
			$h = max( 1, $logo['height'] );
			// Höchstens 240 × 64 px, Seitenverhältnis bleibt.
			$scale    = min( 240 / $w, 64 / $h, 1.0 );
			$brand_el = sprintf(
				'<img class="logo" src="%1$s" alt="%2$s" width="%3$d" height="%4$d">',
				esc_url( $logo['url'] ),
				esc_attr( $name ),
				max( 1, (int) round( $w * $scale ) ),
				max( 1, (int) round( $h * $scale ) )
			);
		} else {
			$brand_el = '<p class="name">' . esc_html( $name ) . '</p>';
		}

		$css = ':root{--brand:' . $brand . ';--soft:' . self::rgba( $brand, 0.2 ) . ';--glow:' . self::rgba( $brand, 0.5 ) . ';--glow2:' . self::rgba( $brand, 0.3 ) . '}'
			. '*{box-sizing:border-box}html,body{margin:0;min-height:100%}'
			. 'body{display:flex;align-items:center;justify-content:center;min-height:100vh;padding:32px 16px;background:#f7f7f4;color:#1d2327;font-family:-apple-system,BlinkMacSystemFont,"Segoe UI",Roboto,Oxygen-Sans,Ubuntu,Cantarell,"Helvetica Neue",sans-serif;overflow-x:hidden}'
			. '.bg{position:fixed;inset:0;overflow:hidden;pointer-events:none}'
			. '.grid{position:absolute;inset:0;background-image:linear-gradient(rgba(0,0,0,.035) 1px,transparent 1px),linear-gradient(90deg,rgba(0,0,0,.035) 1px,transparent 1px);background-size:44px 44px;-webkit-mask-image:radial-gradient(ellipse at center,#000 30%,transparent 75%);mask-image:radial-gradient(ellipse at center,#000 30%,transparent 75%)}'
			. '.glow{position:absolute;border-radius:50%;filter:blur(70px)}'
			. '.a{width:520px;height:520px;left:-160px;top:-160px;background:var(--glow)}'
			. '.b{width:420px;height:420px;right:-120px;bottom:-140px;background:var(--glow2)}'
			. 'main{position:relative;z-index:1;width:100%;max-width:460px;padding:44px 40px 36px;border:1px solid rgba(0,0,0,.06);border-top:5px solid var(--brand);border-radius:24px;background:rgba(255,255,255,.94);box-shadow:0 1px 2px rgba(0,0,0,.04),0 24px 60px -12px rgba(30,30,10,.18);text-align:center}'
			. '.logo{display:block;max-width:100%;height:auto;max-height:64px;width:auto;margin:0 auto 30px}'
			. '.name{margin:0 0 28px;font-size:20px;font-weight:700;line-height:1.3}'
			. '.spin{width:44px;height:44px;margin:0 auto 22px;border-radius:50%;border:4px solid var(--soft);border-top-color:var(--brand);animation:spin 1s linear infinite}'
			. '@keyframes spin{to{transform:rotate(360deg)}}'
			. '@media (prefers-reduced-motion:reduce){.spin{animation:none}}'
			. 'h1{margin:0 0 12px;font-size:24px;line-height:1.3;font-weight:700;text-wrap:balance}'
			. 'p.msg{margin:0;font-size:16px;line-height:1.6;color:#3c434a;text-wrap:pretty}'
			. 'p.hint{margin:22px 0 0;padding-top:18px;border-top:1px solid #ececea;font-size:13.5px;line-height:1.5;color:#646970}'
			. '@media (max-width:480px){main{padding:36px 24px 30px}h1{font-size:22px}.logo{max-height:52px}}';

		// Prüft alle 15 s, ob die Website wieder da ist, und lädt erst dann neu (kein Flackern).
		$js = '(function(){var n=0,d=' . ( self::RETRY_SECONDS * 1000 ) . ';function t(){n++;if(!window.fetch||n>40){location.reload();return;}'
			. 'fetch(location.href,{method:"HEAD",cache:"no-store",credentials:"same-origin"}).then(function(r){if(r.status!==503){location.reload();}else{setTimeout(t,d);}},function(){setTimeout(t,d);});}'
			. 'setTimeout(t,d);}());';

		return '<!DOCTYPE html>' . "\n"
			. '<html lang="de"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="robots" content="noindex">'
			. '<title>' . esc_html( 'Wartung – ' . $name ) . '</title>'
			. '<style>' . $css . '</style></head><body>'
			. '<div class="bg" aria-hidden="true"><div class="grid"></div><div class="glow a"></div><div class="glow b"></div></div>'
			. '<main>' . $brand_el
			. '<div class="spin" aria-hidden="true"></div>'
			. '<h1>' . esc_html( $title ) . '</h1>'
			. '<p class="msg">Wir aktualisieren gerade unsere Website. Bitte versuchen Sie es in einer Minute erneut.</p>'
			. '<p class="hint">Die Seite lädt sich automatisch neu.</p>'
			. '</main><script>' . $js . '</script></body></html>';
	}

	/**
	 * Farbe mit Deckkraft als rgba().
	 *
	 * @param string $hex   Farbe #rrggbb.
	 * @param float  $alpha Deckkraft 0–1.
	 */
	private static function rgba( string $hex, float $alpha ): string {
		$hex = ltrim( $hex, '#' );
		return sprintf( 'rgba(%d,%d,%d,%s)', hexdec( substr( $hex, 0, 2 ) ), hexdec( substr( $hex, 2, 2 ) ), hexdec( substr( $hex, 4, 2 ) ), rtrim( rtrim( number_format( $alpha, 2, '.', '' ), '0' ), '.' ) );
	}
}
