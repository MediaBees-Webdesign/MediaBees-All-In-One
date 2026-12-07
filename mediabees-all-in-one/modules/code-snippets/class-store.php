<?php
/**
 * Code Snippets: Speicher.
 *
 * Alle Snippets liegen in einer Option. Der Code wird bewusst nicht gefiltert (HTML,
 * JavaScript, CSS) – deshalb dürfen nur Administratoren mit dem Recht „unfiltered_html“
 * Snippets anlegen oder ändern.
 *
 * @package MediaBees\AIO
 */

namespace MediaBees\AIO\Modules\Code_Snippets;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Snippet-Speicher.
 */
final class Store {

	/**
	 * Option.
	 */
	public const OPTION = 'mbaio_snippets';

	/**
	 * Höchstzahl an Snippets.
	 */
	public const MAX_SNIPPETS = 200;

	/**
	 * Höchstgröße des Codes je Snippet (Bytes).
	 */
	public const MAX_CODE = 200000;

	/**
	 * Höchstzahl ausgewählter Seiten je Snippet.
	 */
	public const MAX_POSTS = 500;

	/**
	 * Arten.
	 */
	public const TYPES = array( 'html', 'js', 'css' );

	/**
	 * Positionen.
	 */
	public const LOCATIONS = array( 'head', 'body_open', 'footer' );

	/**
	 * Geltungsbereiche.
	 */
	public const SCOPES = array( 'all', 'front', 'include', 'exclude' );

	/**
	 * Zwischenspeicher.
	 *
	 * @var array{next_id:int, items:array<int, array<string, mixed>>}|null
	 */
	private static ?array $cache = null;

	/**
	 * Darf der aktuelle Benutzer Snippets bearbeiten?
	 */
	public static function can_edit(): bool {
		return current_user_can( \MediaBees\AIO\Admin_Dashboard::CAPABILITY ) && current_user_can( 'unfiltered_html' );
	}

	/**
	 * Gespeicherte Daten.
	 *
	 * @return array{next_id:int, items:array<int, array<string, mixed>>}
	 */
	private static function data(): array {
		if ( null === self::$cache ) {
			$raw   = get_option( self::OPTION, array() );
			$raw   = is_array( $raw ) ? $raw : array();
			$items = array();
			foreach ( (array) ( $raw['items'] ?? array() ) as $id => $item ) {
				if ( is_array( $item ) && (int) $id > 0 ) {
					$items[ (int) $id ] = self::normalize( $item, (int) $id );
				}
			}
			self::$cache = array(
				'next_id' => max( 1, (int) ( $raw['next_id'] ?? 1 ), $items ? max( array_keys( $items ) ) + 1 : 1 ),
				'items'   => $items,
			);
		}
		return self::$cache;
	}

	/**
	 * Speichern.
	 *
	 * @param array{next_id:int, items:array<int, array<string, mixed>>} $data Daten.
	 */
	private static function write( array $data ): void {
		update_option( self::OPTION, $data, true );
		self::$cache = $data;
		self::purge_caches();
	}

	/**
	 * Standardwerte eines Snippets.
	 *
	 * @return array<string, mixed>
	 */
	public static function defaults(): array {
		return array(
			'title'    => '',
			'note'     => '',
			'type'     => 'html',
			'code'     => '',
			'location' => 'head',
			'scope'    => 'all',
			'posts'    => array(),
			'order'    => 10,
			'active'   => false,
			'modified' => 0,
		);
	}

	/**
	 * Gespeichertes Snippet in Form bringen (ohne den Code zu verändern).
	 *
	 * @param array<string, mixed> $item Rohdaten.
	 * @param int                  $id   ID.
	 * @return array<string, mixed>
	 */
	private static function normalize( array $item, int $id ): array {
		$s = array_merge( self::defaults(), $item );
		return array(
			'id'       => $id,
			'title'    => is_string( $s['title'] ) ? $s['title'] : '',
			'note'     => is_string( $s['note'] ) ? $s['note'] : '',
			'type'     => in_array( $s['type'], self::TYPES, true ) ? $s['type'] : 'html',
			'code'     => is_string( $s['code'] ) ? $s['code'] : '',
			'location' => in_array( $s['location'], self::LOCATIONS, true ) ? $s['location'] : 'head',
			'scope'    => in_array( $s['scope'], self::SCOPES, true ) ? $s['scope'] : 'all',
			'posts'    => array_values( array_filter( array_map( 'absint', (array) $s['posts'] ) ) ),
			'order'    => min( 999, max( 0, (int) $s['order'] ) ),
			'active'   => (bool) $s['active'],
			'modified' => (int) $s['modified'],
		);
	}

	/**
	 * Alle Snippets, sortiert nach Position, Reihenfolge und Titel.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	public static function all(): array {
		$items = array_values( self::data()['items'] );
		usort(
			$items,
			static function ( array $a, array $b ): int {
				return ( array_search( $a['location'], self::LOCATIONS, true ) <=> array_search( $b['location'], self::LOCATIONS, true ) )
					?: ( $a['order'] <=> $b['order'] )
					?: strnatcasecmp( $a['title'], $b['title'] );
			}
		);
		return $items;
	}

	/**
	 * Aktive Snippets einer Position (in Ausgabe-Reihenfolge).
	 *
	 * @param string $location Position.
	 * @return array<int, array<string, mixed>>
	 */
	public static function active_for( string $location ): array {
		return array_values(
			array_filter(
				self::all(),
				static function ( array $s ) use ( $location ): bool {
					return $s['active'] && $s['location'] === $location && '' !== trim( $s['code'] );
				}
			)
		);
	}

	/**
	 * Ein Snippet.
	 *
	 * @param int $id ID.
	 * @return array<string, mixed>|null
	 */
	public static function get( int $id ): ?array {
		return self::data()['items'][ $id ] ?? null;
	}

	/**
	 * Eingaben aus dem Formular bereinigen. Der Code bleibt unverändert (nur Länge begrenzt).
	 *
	 * @param array<string, mixed> $in Eingaben (bereits wp_unslash).
	 * @return array<string, mixed>
	 */
	public static function sanitize_input( array $in ): array {
		$code = isset( $in['code'] ) && is_string( $in['code'] ) ? str_replace( "\r\n", "\n", $in['code'] ) : '';
		if ( strlen( $code ) > self::MAX_CODE ) {
			$code = mb_strcut( $code, 0, self::MAX_CODE, 'UTF-8' );
		}
		$posts = array();
		foreach ( (array) ( $in['posts'] ?? array() ) as $post_id ) {
			$post_id = is_scalar( $post_id ) ? absint( $post_id ) : 0;
			if ( $post_id > 0 ) {
				$posts[ $post_id ] = $post_id;
			}
		}
		return array(
			'title'    => mb_substr( trim( sanitize_text_field( (string) ( $in['title'] ?? '' ) ) ), 0, 150, 'UTF-8' ),
			'note'     => mb_substr( trim( sanitize_textarea_field( (string) ( $in['note'] ?? '' ) ) ), 0, 500, 'UTF-8' ),
			'type'     => in_array( $in['type'] ?? '', self::TYPES, true ) ? $in['type'] : 'html',
			'code'     => $code,
			'location' => in_array( $in['location'] ?? '', self::LOCATIONS, true ) ? $in['location'] : 'head',
			'scope'    => in_array( $in['scope'] ?? '', self::SCOPES, true ) ? $in['scope'] : 'all',
			'posts'    => array_slice( array_values( $posts ), 0, self::MAX_POSTS ),
			'order'    => isset( $in['order'] ) && is_numeric( $in['order'] ) ? min( 999, max( 0, (int) $in['order'] ) ) : 10,
			'active'   => ! empty( $in['active'] ),
		);
	}

	/**
	 * Snippets aus einer Exportdatei übernehmen (ersetzt die vorhandenen Snippets).
	 *
	 * - Nur wer Snippets bearbeiten darf (Administrator mit „unfiltered_html“), kann sie importieren.
	 *   Sonst bleiben die vorhandenen Snippets unverändert.
	 * - Alle übernommenen Snippets sind ausgeschaltet: Tracking-IDs und Codes gehören oft nur zur
	 *   Quell-Website und müssen erst geprüft werden.
	 * - Die Seitenauswahl entfällt, weil die Seiten-IDs auf einer anderen Website andere Seiten sind.
	 *
	 * @param mixed $value Wert aus der Exportdatei.
	 * @return array{next_id:int, items:array<int, array<string, mixed>>}
	 */
	public static function sanitize_import( $value ): array {
		$current = get_option( self::OPTION, array() );
		if ( ! self::can_edit() || ! is_array( $value ) ) {
			return is_array( $current ) ? $current : array();
		}

		$items = array();
		$id    = 1;
		foreach ( array_slice( (array) ( $value['items'] ?? array() ), 0, self::MAX_SNIPPETS ) as $item ) {
			if ( ! is_array( $item ) ) {
				continue;
			}
			$data           = self::sanitize_input( $item );
			$data['active'] = false;
			$data['posts']  = array();
			if ( '' === $data['title'] ) {
				/* translators: %d: Nummer */
				$data['title'] = sprintf( __( 'Snippet %d', 'mediabees-all-in-one' ), $id );
			}
			$data['modified'] = time();
			$items[ $id ]     = self::normalize( $data, $id );
			++$id;
		}

		self::$cache = null;
		// Vorher aktive Snippets sind nach dem Import weg: Seiten-Caches leeren, sobald der Import fertig ist.
		add_action( 'mbaio_settings_imported', array( self::class, 'purge_caches' ) );

		return array(
			'next_id' => $id,
			'items'   => $items,
		);
	}

	/**
	 * Snippet anlegen oder ändern.
	 *
	 * @param int                  $id   ID (0 = neu).
	 * @param array<string, mixed> $data Bereinigte Daten.
	 * @return int|\WP_Error ID.
	 */
	public static function save( int $id, array $data ) {
		$store = self::data();
		if ( 0 === $id ) {
			if ( count( $store['items'] ) >= self::MAX_SNIPPETS ) {
				/* translators: %d: Höchstzahl */
				return new \WP_Error( 'limit', sprintf( __( 'Es sind höchstens %d Snippets möglich.', 'mediabees-all-in-one' ), self::MAX_SNIPPETS ) );
			}
			$id = $store['next_id'];
			++$store['next_id'];
		} elseif ( ! isset( $store['items'][ $id ] ) ) {
			return new \WP_Error( 'missing', __( 'Das Snippet gibt es nicht mehr.', 'mediabees-all-in-one' ) );
		}
		if ( '' === $data['title'] ) {
			/* translators: %d: Nummer */
			$data['title'] = sprintf( __( 'Snippet %d', 'mediabees-all-in-one' ), $id );
		}
		$data['modified']       = time();
		$store['items'][ $id ] = self::normalize( $data, $id );
		self::write( $store );
		return $id;
	}

	/**
	 * Snippet ein- oder ausschalten.
	 *
	 * @param int $id ID.
	 */
	public static function toggle( int $id ): ?bool {
		$store = self::data();
		if ( ! isset( $store['items'][ $id ] ) ) {
			return null;
		}
		$store['items'][ $id ]['active']   = ! $store['items'][ $id ]['active'];
		$store['items'][ $id ]['modified'] = time();
		self::write( $store );
		return $store['items'][ $id ]['active'];
	}

	/**
	 * Snippet löschen.
	 *
	 * @param int $id ID.
	 */
	public static function delete( int $id ): bool {
		$store = self::data();
		if ( ! isset( $store['items'][ $id ] ) ) {
			return false;
		}
		unset( $store['items'][ $id ] );
		self::write( $store );
		return true;
	}

	/**
	 * Hinweise zu einem Snippet (z. B. sichtbare Elemente im <head>).
	 *
	 * @param array<string, mixed> $s         Snippet.
	 * @param bool                 $with_head Hinweis zu sichtbaren Elementen im <head> einschließen.
	 * @return string[]
	 */
	public static function warnings( array $s, bool $with_head = true ): array {
		$warnings = array();
		$code     = (string) $s['code'];
		if ( $with_head && 'head' === $s['location'] && 'html' === $s['type'] && preg_match( '/<(div|p|span|a|img|iframe|h[1-6]|ul|ol|li|table|button|form|input|section|header|footer|nav|main|article|video|audio|svg|br|hr|strong|em|picture)\b/i', $code, $m ) ) {
			/* translators: %s: HTML-Element */
			$warnings[] = sprintf( __( 'Im Kopfbereich (<head>) sind nur unsichtbare Elemente erlaubt – z. B. <script>, <style>, <meta>, <link>. Das Element <%s> gehört an den Anfang oder das Ende des <body>, sonst kann die Seite fehlerhaft dargestellt werden.', 'mediabees-all-in-one' ), strtolower( $m[1] ) );
		}
		if ( 'js' === $s['type'] && preg_match( '/<\s*script\b/i', $code ) && ! preg_match( '/^\s*<\s*script\b/i', $code ) ) {
			$warnings[] = __( 'Art „JavaScript“: Der Code enthält ein <script>-Element mitten im Text. Entweder nur reines JavaScript eintragen oder die Art „HTML“ wählen.', 'mediabees-all-in-one' );
		}
		if ( 'css' === $s['type'] && preg_match( '/<\s*style\b/i', $code ) && ! preg_match( '/^\s*<\s*style\b/i', $code ) ) {
			$warnings[] = __( 'Art „CSS“: Der Code enthält ein <style>-Element mitten im Text. Entweder nur reines CSS eintragen oder die Art „HTML“ wählen.', 'mediabees-all-in-one' );
		}
		if ( in_array( $s['scope'], array( 'include', 'exclude' ), true ) && ! $s['posts'] ) {
			$warnings[] = 'include' === $s['scope']
				? __( 'Es ist keine Seite ausgewählt – das Snippet erscheint nirgends.', 'mediabees-all-in-one' )
				: __( 'Es ist keine Seite ausgewählt – das Snippet erscheint auf allen Seiten.', 'mediabees-all-in-one' );
		}
		return $warnings;
	}

	/**
	 * Seiten-Caches leeren, damit Änderungen sofort sichtbar sind.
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
		do_action( 'litespeed_purge_all' ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Hook von LiteSpeed.
		do_action( 'breeze_clear_all_cache' ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Hook von Breeze.
		if ( class_exists( 'autoptimizeCache' ) && method_exists( 'autoptimizeCache', 'clearall' ) ) {
			\autoptimizeCache::clearall();
		}
		/**
		 * Eigene Cache-Leerung ergänzen.
		 */
		do_action( 'mbaio_snippets_purge_caches' );
	}
}
