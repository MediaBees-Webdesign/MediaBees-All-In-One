<?php
/**
 * Admin-Menü (linke Seitenleiste) anpassen: Reihenfolge, Namen, Ausblenden,
 * „Menü reduzieren“ entfernen und Button „Alles anzeigen“.
 *
 * Gilt für alle Benutzer. Ausgeblendete Menüpunkte werden nur optisch versteckt –
 * die Seiten bleiben für berechtigte Benutzer erreichbar (keine Rechteeinschränkung).
 *
 * @package MediaBees\AIO
 */

namespace MediaBees\AIO\Modules\Enhancements;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Admin-Menü-Editor.
 */
final class Admin_Menu {

	/**
	 * Option mit der Menü-Konfiguration.
	 */
	public const OPTION = 'mbaio_admin_menu';

	/**
	 * CSS-Klasse für ausgeblendete Menüpunkte.
	 */
	public const HIDDEN_CLASS = 'mbaio-menu-hidden';

	/**
	 * Maximale Länge eines eigenen Namens.
	 */
	private const MAX_TITLE = 60;

	/**
	 * Präfix eigener Trennlinien. Beginnt mit „separator“, damit WordPress sie wie seine
	 * eigenen Trenner behandelt (z. B. Abschlussklassen der Gruppen).
	 */
	public const SEPARATOR_PREFIX = 'separator-mbaio-';

	/**
	 * Höchstzahl eigener Trennlinien.
	 */
	public const MAX_SEPARATORS = 30;

	/**
	 * Zustand des Menüs, bevor dieses Modul es verändert (für den Editor).
	 *
	 * @var array<int, array{slug:string, title:string, icon:string, separator:bool}>|null
	 */
	private static ?array $original = null;

	/**
	 * Überschriften der Trennlinien im aktuellen Menü (HTML-ID => Text).
	 *
	 * @var array<string, string>
	 */
	private static array $labels = array();

	/**
	 * Hooks registrieren.
	 */
	public function register(): void {
		// Sehr spät, damit alle Plugins ihre Menüpunkte schon angelegt haben.
		add_action( 'admin_menu', array( $this, 'add_separators' ), PHP_INT_MAX - 11 );
		add_action( 'admin_menu', array( self::class, 'snapshot' ), PHP_INT_MAX - 10 );
		add_action( 'admin_menu', array( $this, 'apply' ), PHP_INT_MAX - 5 );
		add_filter( 'custom_menu_order', array( $this, 'enable_custom_order' ), PHP_INT_MAX - 5 );
		add_filter( 'menu_order', array( $this, 'order' ), PHP_INT_MAX - 5 );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue' ) );
		add_action( 'admin_init', array( $this, 'unfold_menu' ) );
	}

	/**
	 * Gilt nur für das Menü der einzelnen Website (nicht Netzwerk- oder Benutzer-Admin).
	 */
	private static function applies(): bool {
		return ! ( function_exists( 'is_network_admin' ) && is_network_admin() ) && ! ( function_exists( 'is_user_admin' ) && is_user_admin() );
	}

	/**
	 * Ohne „Menü reduzieren“ darf das Menü nicht dauerhaft eingeklappt bleiben.
	 */
	public function unfold_menu(): void {
		if ( self::config()['hide_collapse'] && 'f' === get_user_setting( 'mfold' ) ) {
			set_user_setting( 'mfold', 'o' );
		}
	}

	/**
	 * Standardwerte.
	 *
	 * @return array{order:string[], titles:array<string,string>, hidden:string[], separators:string[], hide_collapse:bool, rest_end:bool}
	 */
	public static function defaults(): array {
		$sep = static fn( int $n ): string => self::SEPARATOR_PREFIX . $n;
		return array(
			// MediaBees-Reihenfolge. Nicht vorhandene Punkte (z. B. WPvivid Pro statt Free) werden übersprungen.
			'order'         => array(
				'index.php',
				$sep( 1 ),
				'edit.php?post_type=page',
				'edit.php',
				'upload.php',
				$sep( 2 ),
				'elementor',
				'plugins.php',
				'themes.php',
				$sep( 3 ),
				'users.php',
				'options-general.php',
				'tools.php',
				$sep( 4 ),
				'WPvivid',
				'wpvivid-dashboard',
				'hello-elementor',
				'edit.php?post_type=elementor_library',
			),
			'titles'        => array(),
			// Hello (Theme) und Elementor-Vorlagen: ausgeblendet, ganz unten.
			'hidden'        => array( 'hello-elementor', 'edit.php?post_type=elementor_library' ),
			'separators'    => array( $sep( 1 ), $sep( 2 ), $sep( 3 ), $sep( 4 ) ),
			'hide_collapse' => true,
			// Punkte, die nicht in der Liste stehen (andere Plugins), kommen nach WPvivid.
			'rest_end'      => true,
		);
	}

	/**
	 * Gespeicherte Konfiguration.
	 *
	 * @return array{order:string[], titles:array<string,string>, hidden:string[], separators:string[], hide_collapse:bool, rest_end:bool}
	 */
	public static function config(): array {
		$value = get_option( self::OPTION, null );
		// Noch nie gespeichert: MediaBees-Standard.
		if ( null === $value ) {
			return self::defaults();
		}
		return self::clean( is_array( $value ) ? $value : array() );
	}

	/**
	 * Bereinigt Formulareingaben.
	 *
	 * Formular: order[] (Slugs), title[] (gleiche Reihenfolge wie order[]), hidden[] (Slugs),
	 * separators[] (eigene Trennlinien), hide_collapse, reset.
	 *
	 * @param mixed $value Rohwert.
	 * @return array{order:string[], titles:array<string,string>, hidden:string[], separators:string[], hide_collapse:bool, rest_end:bool}
	 */
	public static function sanitize( $value ): array {
		$current = self::config();

		// Option fehlt im Formular (z. B. Editor nicht angezeigt): nichts verändern.
		if ( ! is_array( $value ) ) {
			return $current;
		}

		if ( ! empty( $value['reset'] ) ) {
			return self::defaults();
		}

		// Bereits bereinigte Daten (WordPress ruft die Bereinigung beim ersten Speichern zweimal auf).
		if ( array_key_exists( 'titles', $value ) && ! array_key_exists( 'title', $value ) ) {
			return self::clean( $value );
		}

		// Ohne Liste im Formular bleiben Reihenfolge, Namen und Ausblenden unverändert.
		if ( ! isset( $value['order'] ) ) {
			$current['hide_collapse'] = ! empty( $value['hide_collapse'] );
			return $current;
		}

		$order_changed = ! empty( $value['order_changed'] );

		// Formular sendet Namen als Liste parallel zur Reihenfolge.
		if ( isset( $value['title'] ) && is_array( $value['title'] ) && isset( $value['order'] ) && is_array( $value['order'] ) ) {
			$titles = array();
			foreach ( array_values( $value['order'] ) as $i => $slug ) {
				$title = $value['title'][ $i ] ?? '';
				if ( is_scalar( $slug ) && is_scalar( $title ) ) {
					$titles[ (string) $slug ] = (string) $title;
				}
			}
			$value['titles'] = $titles;
		}

		$clean = self::clean( $value );

		// Die Reihenfolge wird nur gespeichert, wenn sie im Editor wirklich geändert wurde.
		// So bleibt z. B. die Sortierung anderer Plugins erhalten, wenn nur ein Schalter geändert wird.
		if ( ! $order_changed ) {
			$clean['order']    = $current['order'];
			$clean['rest_end'] = $current['rest_end'];
		}

		return $clean;
	}

	/**
	 * Liefert einen Teilwert nur, wenn er wirklich ein Array ist (z. B. bei manipulierten Importdateien).
	 *
	 * @param array<string, mixed> $value Werte.
	 * @param string               $key   Schlüssel.
	 * @return array<mixed>
	 */
	private static function list_of( array $value, string $key ): array {
		return is_array( $value[ $key ] ?? null ) ? $value[ $key ] : array();
	}

	/**
	 * Gemeinsame Bereinigung für gespeicherte und neue Werte.
	 *
	 * @param array<string, mixed> $value Werte.
	 * @return array{order:string[], titles:array<string,string>, hidden:string[], separators:string[], hide_collapse:bool, rest_end:bool}
	 */
	private static function clean( array $value ): array {
		$order = array();
		foreach ( self::list_of( $value, 'order' ) as $slug ) {
			$slug = self::clean_slug( $slug );
			if ( '' !== $slug && ! in_array( $slug, $order, true ) ) {
				$order[] = $slug;
			}
			if ( count( $order ) >= 200 ) {
				break;
			}
		}

		$titles = array();
		foreach ( self::list_of( $value, 'titles' ) as $slug => $title ) {
			$slug  = self::clean_slug( $slug );
			$title = is_scalar( $title ) ? mb_substr( trim( sanitize_text_field( (string) $title ) ), 0, self::MAX_TITLE ) : '';
			if ( '' !== $slug && '' !== $title ) {
				$titles[ $slug ] = $title;
			}
		}

		$hidden = array();
		foreach ( self::list_of( $value, 'hidden' ) as $slug ) {
			$slug = self::clean_slug( $slug );
			if ( '' !== $slug && ! in_array( $slug, $hidden, true ) ) {
				$hidden[] = $slug;
			}
		}

		$separators = array();
		foreach ( self::list_of( $value, 'separators' ) as $slug ) {
			if ( is_string( $slug ) && self::is_custom_separator( $slug ) && ! in_array( $slug, $separators, true ) ) {
				$separators[] = $slug;
			}
			if ( count( $separators ) >= self::MAX_SEPARATORS ) {
				break;
			}
		}

		// Gelöschte eigene Trennlinien auch aus Reihenfolge, Namen und Ausblenden entfernen.
		$gone   = static function ( string $slug ) use ( $separators ): bool {
			return self::is_custom_separator( $slug ) && ! in_array( $slug, $separators, true );
		};
		$order  = array_values( array_filter( $order, static fn( $slug ) => ! $gone( $slug ) ) );
		$hidden = array_values( array_filter( $hidden, static fn( $slug ) => ! $gone( $slug ) ) );
		$titles = array_filter( $titles, static fn( $slug ) => ! $gone( (string) $slug ), ARRAY_FILTER_USE_KEY );

		return array(
			'order'         => $order,
			'titles'        => $titles,
			'hidden'        => $hidden,
			'separators'    => $separators,
			'hide_collapse' => ! empty( $value['hide_collapse'] ),
			'rest_end'      => ! empty( $value['rest_end'] ),
		);
	}

	/**
	 * Ist das eine eigene Trennlinie dieses Moduls?
	 *
	 * @param string $slug Slug.
	 */
	public static function is_custom_separator( string $slug ): bool {
		return 1 === preg_match( '/^' . preg_quote( self::SEPARATOR_PREFIX, '/' ) . '[1-9][0-9]{0,3}$/', $slug );
	}

	/**
	 * Eigene Trennlinien ins Menü einfügen (vor dem Schnappschuss, damit der Editor sie kennt).
	 */
	public function add_separators(): void {
		global $menu;
		if ( ! is_array( $menu ) || ! self::applies() ) {
			return;
		}
		$existing = array();
		foreach ( $menu as $item ) {
			if ( is_array( $item ) && isset( $item[2] ) ) {
				$existing[ (string) $item[2] ] = true;
			}
		}
		foreach ( self::config()['separators'] as $slug ) {
			if ( ! isset( $existing[ $slug ] ) ) {
				$menu[] = array( '', 'read', $slug, '', 'wp-menu-separator mbaio-menu-sep' );
			}
		}
	}

	/**
	 * HTML-ID einer Trennlinie (für die Überschrift per CSS).
	 *
	 * @param string $slug Slug.
	 */
	private static function separator_id( string $slug ): string {
		return 'mbaio-sep-' . substr( md5( $slug ), 0, 10 );
	}

	/**
	 * Text als CSS-Zeichenkette: jedes Zeichen als Unicode-Escape (kein Ausbrechen möglich).
	 *
	 * @param string $text Text.
	 */
	private static function css_string( string $text ): string {
		$out = '';
		foreach ( mb_str_split( $text, 1, 'UTF-8' ) as $char ) {
			$out .= '\\' . dechex( mb_ord( $char, 'UTF-8' ) ) . ' ';
		}
		return '"' . $out . '"';
	}

	/**
	 * Menü-Slugs sind z. B. „edit.php?post_type=page“ oder „separator1“. Sie werden nur
	 * verglichen und bei der Ausgabe immer escaped; entfernt werden nur ungültiges UTF-8
	 * und Steuerzeichen.
	 *
	 * @param mixed $slug Rohwert.
	 */
	private static function clean_slug( $slug ): string {
		if ( ! is_scalar( $slug ) ) {
			return '';
		}
		$slug = wp_check_invalid_utf8( (string) $slug );
		$slug = preg_replace( '/[\x00-\x1F\x7F]/u', '', $slug ) ?? '';
		return trim( mb_substr( $slug, 0, 200 ) );
	}

	/**
	 * Merkt sich das Menü vor den Änderungen.
	 */
	public static function snapshot(): void {
		global $menu;
		if ( ! is_array( $menu ) ) {
			self::$original = array();
			return;
		}
		$items = $menu;
		ksort( $items );
		$list = array();
		foreach ( $items as $item ) {
			if ( ! is_array( $item ) || ! isset( $item[2] ) ) {
				continue;
			}
			$classes = (string) ( $item[4] ?? '' );
			$list[]  = array(
				'slug'      => (string) $item[2],
				'title'     => self::plain_title( (string) ( $item[0] ?? '' ) ),
				'icon'      => (string) ( $item[6] ?? '' ),
				'separator' => false !== strpos( $classes, 'wp-menu-separator' ),
			);
		}
		self::$original = $list;
	}

	/**
	 * Menüpunkte für den Editor: aktuelle Reihenfolge laut Konfiguration.
	 *
	 * @return array<int, array{slug:string, title:string, icon:string, separator:bool}>
	 */
	public static function editor_items(): array {
		if ( null === self::$original ) {
			self::snapshot();
		}
		$items   = self::$original ?? array();
		$config  = self::config();
		$by_slug = array();
		foreach ( $items as $item ) {
			$by_slug[ $item['slug'] ] = $item;
		}
		// Eigene Trennlinien auch dann zeigen, wenn sie gerade nicht im Menü stehen
		// (z. B. weil „Admin-Menü anpassen“ ausgeschaltet ist) – sonst gingen sie beim Speichern verloren.
		foreach ( $config['separators'] as $slug ) {
			if ( ! isset( $by_slug[ $slug ] ) ) {
				$by_slug[ $slug ] = array(
					'slug'      => $slug,
					'title'     => '',
					'icon'      => '',
					'separator' => true,
				);
			}
		}
		// Reihenfolge wie aktuell angezeigt (nach allen Sortierungen von WordPress und anderen Plugins).
		global $menu;
		$final = array();
		if ( is_array( $menu ) ) {
			$current = $menu;
			ksort( $current );
			foreach ( $current as $item ) {
				if ( isset( $item[2] ) && isset( $by_slug[ (string) $item[2] ] ) && ! in_array( (string) $item[2], $final, true ) ) {
					$final[] = (string) $item[2];
				}
			}
		}
		$slugs = self::sorted_slugs( array_keys( $by_slug ), $final );
		// Ausgeblendete Trennlinien stehen nicht im Menü – ihre Position kommt aus der gespeicherten Reihenfolge.
		if ( array() !== $config['order'] ) {
			$slugs = self::sorted_slugs( $slugs, $config['order'] );
		}
		$ordered = array();
		foreach ( $slugs as $slug ) {
			$ordered[] = $by_slug[ $slug ];
		}
		return $ordered;
	}

	/**
	 * Lesbarer Titel ohne Zähler-Blasen und HTML.
	 *
	 * @param string $title Originaltitel (HTML).
	 */
	public static function plain_title( string $title ): string {
		$text = preg_replace( '#\s*<span[^>]*>.*$#s', '', $title ) ?? $title;
		$text = trim( html_entity_decode( wp_strip_all_tags( $text ), ENT_QUOTES | ENT_HTML5, 'UTF-8' ) );
		if ( '' === $text ) {
			$text = trim( html_entity_decode( wp_strip_all_tags( $title ), ENT_QUOTES | ENT_HTML5, 'UTF-8' ) );
		}
		return $text;
	}

	/**
	 * Wendet Namen und Ausblenden auf das Menü an.
	 */
	public function apply(): void {
		global $menu;
		if ( ! is_array( $menu ) || ! self::applies() ) {
			return;
		}
		$config = self::mapped_config();

		foreach ( $menu as $key => $item ) {
			if ( ! is_array( $item ) || ! isset( $item[2] ) ) {
				continue;
			}
			$slug         = (string) $item[2];
			$is_separator = false !== strpos( (string) ( $item[4] ?? '' ), 'wp-menu-separator' );

			if ( $is_separator ) {
				// Ausgeblendete Trennlinien ganz entfernen: WordPress löscht sonst die
				// sichtbare Linie daneben (es erlaubt keine zwei Trenner hintereinander).
				if ( in_array( $slug, $config['hidden'], true ) ) {
					unset( $menu[ $key ] );
				} elseif ( isset( $config['titles'][ $slug ] ) ) {
					$id                  = self::separator_id( $slug );
					$menu[ $key ][5]     = $id;
					self::$labels[ $id ] = $config['titles'][ $slug ];
				}
				continue;
			}

			if ( isset( $config['titles'][ $slug ] ) ) {
				// WordPress gibt den Titel ungefiltert als HTML aus – daher escapen.
				// Zähler-Blasen (z. B. verfügbare Updates) bleiben erhalten.
				$bubble             = preg_match( '#<span[^>]*class=["\'][^"\']*(?:update-plugins|awaiting-mod|menu-counter|count-)[^"\']*["\'][^>]*>.*$#s', (string) $item[0], $m ) ? ' ' . $m[0] : '';
				$menu[ $key ][0]    = esc_html( $config['titles'][ $slug ] ) . $bubble;
			}

			if ( in_array( $slug, $config['hidden'], true ) ) {
				$menu[ $key ][4] = trim( (string) ( $item[4] ?? '' ) . ' ' . self::HIDDEN_CLASS );
			}
		}
	}

	/**
	 * Konfiguration mit Slugs, wie sie für den aktuellen Benutzer im Menü stehen.
	 *
	 * Fehlt einer Rolle das Recht für einen Hauptmenüpunkt, ersetzt WordPress dessen Slug
	 * durch den ersten erlaubten Unterpunkt (z. B. „edit-comments.php“ → anderer Slug).
	 *
	 * @return array{order:string[], titles:array<string,string>, hidden:string[], separators:string[], hide_collapse:bool, rest_end:bool}
	 */
	private static function mapped_config(): array {
		$config = self::config();
		$map    = isset( $GLOBALS['_wp_real_parent_file'] ) && is_array( $GLOBALS['_wp_real_parent_file'] ) ? $GLOBALS['_wp_real_parent_file'] : array();
		if ( ! $map ) {
			return $config;
		}
		$translate = static function ( string $slug ) use ( $map ): string {
			return isset( $map[ $slug ] ) && is_string( $map[ $slug ] ) ? $map[ $slug ] : $slug;
		};
		$titles = array();
		foreach ( $config['titles'] as $slug => $title ) {
			$titles[ $translate( (string) $slug ) ] = $title;
		}
		$config['order']  = array_values( array_unique( array_map( $translate, $config['order'] ) ) );
		$config['hidden'] = array_values( array_unique( array_map( $translate, $config['hidden'] ) ) );
		$config['titles'] = $titles;
		return $config;
	}

	/**
	 * Eigene Reihenfolge aktivieren, wenn eine gespeichert ist.
	 *
	 * @param bool $enabled Bisheriger Wert.
	 */
	public function enable_custom_order( $enabled ) {
		return self::applies() && array() !== self::config()['order'] ? true : $enabled;
	}

	/**
	 * Reihenfolge anwenden.
	 *
	 * @param string[] $menu_order Slugs in aktueller Reihenfolge.
	 * @return string[]
	 */
	public function order( $menu_order ) {
		$config = self::mapped_config();
		$saved  = $config['order'];
		if ( ! is_array( $menu_order ) || array() === $saved || ! self::applies() ) {
			return $menu_order;
		}
		$current = array_map( 'strval', $menu_order );
		$sorted  = $config['rest_end'] ? self::rest_at_end( $current, $saved ) : self::sorted_slugs( $current, $saved );
		// Ausgeblendete Punkte ganz nach unten (sichtbar nur mit „Alles anzeigen“).
		$hidden = array_values( array_intersect( $sorted, $config['hidden'] ) );
		$sorted = array_merge( array_values( array_diff( $sorted, $hidden ) ), $hidden );
		return self::merge_separators( $sorted );
	}

	/**
	 * Reihenfolge laut Liste; alle übrigen Punkte (z. B. neue Plugins) danach. Trennlinien von
	 * WordPress und anderen Plugins, die nicht in der Liste stehen, werden entfernt.
	 *
	 * @param string[] $current Aktuelle Slugs.
	 * @param string[] $saved   Gespeicherte Reihenfolge.
	 * @return string[]
	 */
	private static function rest_at_end( array $current, array $saved ): array {
		global $menu;
		$listed = array_values( array_intersect( $saved, $current ) );
		$rest   = array();
		$drop   = array();
		foreach ( $current as $slug ) {
			if ( in_array( $slug, $listed, true ) ) {
				continue;
			}
			if ( 0 === strpos( $slug, 'separator' ) && ! self::is_custom_separator( $slug ) ) {
				$drop[] = $slug;
				continue;
			}
			$rest[] = $slug;
		}
		if ( $drop && is_array( $menu ) ) {
			foreach ( $menu as $key => $item ) {
				if ( is_array( $item ) && isset( $item[2] ) && in_array( (string) $item[2], $drop, true ) ) {
					unset( $menu[ $key ] );
				}
			}
		}
		return array_merge( $listed, $rest );
	}

	/**
	 * Zwei Trennlinien direkt hintereinander (oder nur mit ausgeblendeten Punkten dazwischen)
	 * zu einer zusammenfassen. WordPress würde sonst die zweite löschen – auch wenn nur sie
	 * eine Überschrift hat. Behalten wird die Linie mit Überschrift, sonst die erste.
	 *
	 * @param string[] $slugs Slugs in der neuen Reihenfolge.
	 * @return string[]
	 */
	private static function merge_separators( array $slugs ): array {
		global $menu;
		if ( ! is_array( $menu ) ) {
			return $slugs;
		}
		$config = self::mapped_config();
		$kind   = array();
		foreach ( $menu as $item ) {
			if ( is_array( $item ) && isset( $item[2] ) ) {
				$kind[ (string) $item[2] ] = false !== strpos( (string) ( $item[4] ?? '' ), 'wp-menu-separator' );
			}
		}
		$labeled = static fn( string $slug ): bool => isset( $config['titles'][ $slug ] );

		$result  = array();
		$pending = null; // Position der letzten Linie, solange danach nichts Sichtbares kam.
		$drop    = array();
		foreach ( $slugs as $slug ) {
			if ( empty( $kind[ $slug ] ) ) {
				$result[] = $slug;
				if ( isset( $kind[ $slug ] ) && ! in_array( $slug, $config['hidden'], true ) ) {
					$pending = null;
				}
				continue;
			}
			if ( null === $pending ) {
				$result[] = $slug;
				$pending  = count( $result ) - 1;
				continue;
			}
			if ( $labeled( $slug ) && ! $labeled( $result[ $pending ] ) ) {
				$drop[]             = $result[ $pending ];
				$result[ $pending ] = $slug;
			} else {
				$drop[] = $slug;
			}
		}
		if ( $drop ) {
			foreach ( $menu as $key => $item ) {
				if ( is_array( $item ) && isset( $item[2] ) && in_array( (string) $item[2], $drop, true ) ) {
					unset( $menu[ $key ] );
				}
			}
		}
		return $result;
	}

	/**
	 * Sortiert Slugs nach der gespeicherten Reihenfolge. Neue Menüpunkte (z. B. nach der
	 * Installation eines Plugins) werden direkt hinter ihrem bisherigen Vorgänger eingefügt.
	 *
	 * @param string[] $current Aktuelle Slugs.
	 * @param string[] $saved   Gespeicherte Reihenfolge.
	 * @return string[]
	 */
	public static function sorted_slugs( array $current, array $saved ): array {
		$result = array_values( array_intersect( $saved, $current ) );
		foreach ( $current as $index => $slug ) {
			if ( in_array( $slug, $result, true ) ) {
				continue;
			}
			$position = 0;
			for ( $i = $index - 1; $i >= 0; $i-- ) {
				$found = array_search( $current[ $i ], $result, true );
				if ( false !== $found ) {
					$position = $found + 1;
					break;
				}
			}
			array_splice( $result, $position, 0, array( $slug ) );
		}
		return $result;
	}

	/**
	 * CSS und Skript für ausgeblendete Punkte, „Alles anzeigen“ und „Menü reduzieren“.
	 */
	public function enqueue(): void {
		$config = self::config();
		$css    = '#adminmenu li.' . self::HIDDEN_CLASS . '{display:none}'
			. 'body.mbaio-menu-show-all #adminmenu li.' . self::HIDDEN_CLASS . '{display:list-item;opacity:.55}'
			// Trennlinien: dünne Linie, optional mit kleiner Überschrift. Farbe = Schriftfarbe des Menüs (per Skript gesetzt).
			. '#adminmenuwrap #adminmenu li.wp-menu-separator{display:flex;align-items:center;gap:8px;height:auto;min-height:1px;margin:5px 0;padding:0;cursor:default}'
			. '#adminmenuwrap #adminmenu li.wp-menu-separator div.separator{flex:1 1 auto;min-width:12px;height:1px;padding:0;background:rgba(240,246,252,.18);background:color-mix(in srgb,var(--mbaio-menu-ink,#f0f0f1) 18%,transparent)}'
			. '#adminmenuwrap #adminmenu li.wp-menu-separator::before{flex:0 1 auto;min-width:0;margin-left:12px;overflow:hidden;color:rgba(240,246,252,.6);color:color-mix(in srgb,var(--mbaio-menu-ink,#f0f0f1) 62%,transparent);font-size:11px;font-weight:600;line-height:1.4;letter-spacing:.06em;text-overflow:ellipsis;text-transform:uppercase;white-space:nowrap}'
			. '.folded #adminmenuwrap #adminmenu li.wp-menu-separator::before{display:none}'
			. '@media (min-width:783px) and (max-width:960px){.auto-fold #adminmenuwrap #adminmenu li.wp-menu-separator::before{display:none}}'
			. '#adminmenu #mbaio-menu-show-all button{display:flex;align-items:center;gap:8px;width:100%;margin:0;padding:8px 8px 8px 11px;border:0;background:none;color:#f0f0f1;font:inherit;font-size:13px;line-height:1.3;text-align:left;cursor:pointer}'
			. '#adminmenu #mbaio-menu-show-all button:hover{text-decoration:underline}'
			. '#adminmenu #mbaio-menu-show-all button[aria-pressed=true]{background:rgba(255,255,255,.1)}'
			. '#adminmenu #mbaio-menu-show-all button:focus{box-shadow:inset 0 0 0 2px #72aee6;outline:2px solid transparent}'
			. '#adminmenu #mbaio-menu-show-all .dashicons{flex:none;width:20px;height:20px;font-size:20px}'
			. '.folded #adminmenu #mbaio-menu-show-all .mbaio-menu-show-all__label{position:absolute;width:1px;height:1px;overflow:hidden;clip-path:inset(50%)}'
			. '@media (max-width:960px){.auto-fold #adminmenu #mbaio-menu-show-all .mbaio-menu-show-all__label{position:absolute;width:1px;height:1px;overflow:hidden;clip-path:inset(50%)}}';
		foreach ( self::$labels as $id => $title ) {
			$css .= '#adminmenuwrap #adminmenu #' . $id . '::before{content:' . self::css_string( $title ) . '}';
		}
		if ( $config['hide_collapse'] ) {
			// Nur auf breiten Bildschirmen: zwischen 783 und 960 px klappt WordPress das Menü selbst ein
			// und „Menü reduzieren“ wird zum Aufklappen gebraucht.
			$css .= '@media (min-width:961px){#collapse-menu{display:none!important}}';
		}
		wp_register_style( 'mbaio-admin-menu', false, array(), MBAIO_VERSION );
		wp_enqueue_style( 'mbaio-admin-menu' );
		wp_add_inline_style( 'mbaio-admin-menu', $css );

		wp_enqueue_script( 'mbaio-admin-menu', MBAIO_URL . 'modules/enhancements/assets/admin-menu.js', array(), MBAIO_VERSION, true );
		wp_add_inline_script(
			'mbaio-admin-menu',
			'window.mbaioAdminMenu = ' . wp_json_encode(
				array(
					'hiddenClass'  => self::HIDDEN_CLASS,
					'hideCollapse' => $config['hide_collapse'],
					'show'         => __( 'Alles anzeigen', 'mediabees-all-in-one' ),
					'hint'         => __( 'Zeigt ausgeblendete Menüpunkte vorübergehend an.', 'mediabees-all-in-one' ),
				),
				JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT
			) . ';',
			'before'
		);
	}
}
