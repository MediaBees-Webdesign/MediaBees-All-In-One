<?php
/**
 * Automatische Prüfungen für die Go-Live-Checkliste.
 *
 * Jede Prüfung liefert einen Hinweis zum Punkt: state ok (sieht gut aus), warn (bitte prüfen)
 * oder info (nicht prüfbar, z. B. Plugin fehlt), dazu ein kurzer Grund und ggf. ein Link.
 * Die Prüfungen setzen nie selbst ein Häkchen.
 *
 * @package MediaBees\AIO
 */

namespace MediaBees\AIO;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Prüfungen.
 */
final class Go_Live_Checks {

	/**
	 * Prüfungen ausführen.
	 *
	 * @param array<int|string, string> $names Namen der Prüfungen.
	 * @return array<string, array{state:string, text:string, url?:string, link?:string}>
	 */
	public static function run( array $names ): array {
		$out = array();
		foreach ( array_unique( $names ) as $name ) {
			$method = 'check_' . $name;
			if ( ! method_exists( self::class, $method ) ) {
				continue;
			}
			try {
				$out[ $name ] = self::$method();
			} catch ( \Throwable $e ) {
				$out[ $name ] = self::info( __( 'Konnte nicht automatisch geprüft werden.', 'mediabees-all-in-one' ) );
			}
		}
		return $out;
	}

	/**
	 * Ergebnis bauen.
	 *
	 * @param string $state ok | warn | info.
	 * @param string $text  Grund.
	 * @param string $url   Link.
	 * @param string $link  Linktext.
	 * @return array{state:string, text:string, url?:string, link?:string}
	 */
	private static function result( string $state, string $text, string $url = '', string $link = '' ): array {
		$out = array(
			'state' => $state,
			'text'  => $text,
		);
		if ( '' !== $url ) {
			$out['url']  = $url;
			$out['link'] = '' !== $link ? $link : __( 'Öffnen', 'mediabees-all-in-one' );
		}
		return $out;
	}

	/**
	 * „Sieht gut aus“.
	 *
	 * @param string $text Grund.
	 * @param string $url  Link.
	 * @param string $link Linktext.
	 */
	private static function ok( string $text, string $url = '', string $link = '' ): array {
		return self::result( 'ok', $text, $url, $link );
	}

	/**
	 * „Bitte prüfen“.
	 *
	 * @param string $text Grund.
	 * @param string $url  Link.
	 * @param string $link Linktext.
	 */
	private static function warn( string $text, string $url = '', string $link = '' ): array {
		return self::result( 'warn', $text, $url, $link );
	}

	/**
	 * Nur Hinweis.
	 *
	 * @param string $text Grund.
	 * @param string $url  Link.
	 * @param string $link Linktext.
	 */
	private static function info( string $text, string $url = '', string $link = '' ): array {
		return self::result( 'info', $text, $url, $link );
	}

	/**
	 * Modul eingeschaltet?
	 *
	 * @param string $id Modul-ID.
	 */
	private static function module_on( string $id ): bool {
		return Plugin::instance()->registry()->is_enabled( $id );
	}

	/**
	 * Einstellungsseite eines Moduls.
	 *
	 * @param string $id Modul-ID.
	 */
	private static function module_url( string $id ): string {
		$module = Plugin::instance()->registry()->get( $id );
		return $module ? (string) $module->settings_url() : '';
	}

	/**
	 * Veröffentlichte Seite, deren Titel oder Adresse ein Wort enthält.
	 *
	 * @param array<int, string> $words Wörter (klein).
	 */
	private static function find_page( array $words ): ?\WP_Post {
		global $wpdb;
		$where = array();
		$args  = array();
		foreach ( $words as $word ) {
			$where[] = '( post_name LIKE %s OR post_title LIKE %s )';
			$like    = '%' . $wpdb->esc_like( $word ) . '%';
			$args[]  = $like;
			$args[]  = $like;
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- Platzhalter in $where, eine Abfrage beim Öffnen der Checkliste.
		$id = (int) $wpdb->get_var( $wpdb->prepare( "SELECT ID FROM {$wpdb->posts} WHERE post_type = 'page' AND post_status = 'publish' AND ( " . implode( ' OR ', $where ) . ' ) ORDER BY ID ASC LIMIT 1', $args ) );
		return $id > 0 ? get_post( $id ) : null;
	}

	/**
	 * Suchmaschinen erlaubt?
	 */
	private static function check_noindex(): array {
		$url = admin_url( 'options-reading.php' );
		if ( '0' === (string) get_option( 'blog_public', '1' ) ) {
			return self::warn( __( '„Suchmaschinen davon abhalten, diese Website zu indexieren“ ist noch an.', 'mediabees-all-in-one' ), $url, __( 'Zu den Lese-Einstellungen', 'mediabees-all-in-one' ) );
		}
		$front = (int) get_option( 'page_on_front', 0 );
		if ( $front > 0 && class_exists( Modules\Seo\Meta::class ) && self::module_on( 'seo' ) ) {
			$noindex = get_post_meta( $front, Modules\Seo\Meta::NOINDEX, true );
			if ( ! empty( $noindex ) ) {
				return self::warn( __( 'Die Startseite steht im SEO-Modul auf „noindex“.', 'mediabees-all-in-one' ), (string) get_edit_post_link( $front, 'raw' ), __( 'Startseite bearbeiten', 'mediabees-all-in-one' ) );
			}
		}
		return self::ok( __( 'Suchmaschinen dürfen die Website indexieren.', 'mediabees-all-in-one' ) );
	}

	/**
	 * Impressum vorhanden?
	 */
	private static function check_imprint(): array {
		$page = self::find_page( array( 'impressum', 'imprint' ) );
		if ( null === $page ) {
			return self::warn( __( 'Keine veröffentlichte Seite „Impressum“ gefunden.', 'mediabees-all-in-one' ), admin_url( 'edit.php?post_type=page' ), __( 'Zu den Seiten', 'mediabees-all-in-one' ) );
		}
		/* translators: %s: Seitentitel */
		return self::ok( sprintf( __( 'Seite „%s“ ist veröffentlicht.', 'mediabees-all-in-one' ), get_the_title( $page ) ), (string) get_permalink( $page ), __( 'Ansehen', 'mediabees-all-in-one' ) );
	}

	/**
	 * Datenschutzerklärung vorhanden?
	 */
	private static function check_privacy(): array {
		$id   = (int) get_option( 'wp_page_for_privacy_policy', 0 );
		$page = $id > 0 ? get_post( $id ) : null;
		if ( $page instanceof \WP_Post && 'publish' === $page->post_status ) {
			/* translators: %s: Seitentitel */
			return self::ok( sprintf( __( 'Seite „%s“ ist veröffentlicht und in WordPress als Datenschutzseite hinterlegt.', 'mediabees-all-in-one' ), get_the_title( $page ) ), (string) get_permalink( $page ), __( 'Ansehen', 'mediabees-all-in-one' ) );
		}
		$found = self::find_page( array( 'datenschutz', 'privacy' ) );
		if ( null !== $found ) {
			/* translators: %s: Seitentitel */
			return self::warn( sprintf( __( 'Seite „%s“ gefunden, aber nicht unter Einstellungen → Datenschutz hinterlegt.', 'mediabees-all-in-one' ), get_the_title( $found ) ), admin_url( 'options-privacy.php' ), __( 'Datenschutzseite festlegen', 'mediabees-all-in-one' ) );
		}
		return self::warn( __( 'Keine veröffentlichte Datenschutzerklärung gefunden.', 'mediabees-all-in-one' ), admin_url( 'options-privacy.php' ), __( 'Zu den Datenschutz-Einstellungen', 'mediabees-all-in-one' ) );
	}

	/**
	 * Datenschutzseite: hinterlegte Seite, sonst gefundene Seite.
	 */
	public static function privacy_page(): ?\WP_Post {
		$id   = (int) get_option( 'wp_page_for_privacy_policy', 0 );
		$page = $id > 0 ? get_post( $id ) : null;
		if ( $page instanceof \WP_Post && 'publish' === $page->post_status ) {
			return $page;
		}
		return self::find_page( array( 'datenschutz', 'privacy' ) );
	}

	/**
	 * Abschnitte, die eingeschaltete Module in der Datenschutzerklärung brauchen.
	 *
	 * Ein Abschnitt gilt als vorhanden, wenn der Shortcode oder die Überschrift des Textbausteins
	 * im Seiteninhalt oder in den Elementor-Daten steht.
	 *
	 * @return array{page:?\WP_Post, needed:array<string, array{label:string, shortcode:string}>, missing:array<string, array{label:string, shortcode:string}>}
	 */
	public static function privacy_sections(): array {
		$sections = array();
		if ( self::module_on( 'statistics' ) ) {
			$sections['statistics'] = array(
				'label'     => __( 'Statistik', 'mediabees-all-in-one' ),
				'shortcode' => Modules\Statistics\Privacy_Text::SHORTCODE,
				'title'     => Modules\Statistics\Privacy_Text::title(),
			);
		}
		if ( self::module_on( 'accessibility' ) ) {
			$sections['accessibility'] = array(
				'label'     => __( 'Barrierefreiheit', 'mediabees-all-in-one' ),
				'shortcode' => Modules\Accessibility\Privacy_Text::SHORTCODE,
				'title'     => Modules\Accessibility\Privacy_Text::title(),
			);
		}
		$page    = $sections ? self::privacy_page() : null;
		$missing = array();
		if ( $page instanceof \WP_Post ) {
			$haystack = (string) $page->post_content;
			$data     = get_post_meta( $page->ID, '_elementor_data', true );
			if ( is_string( $data ) ) {
				$haystack .= "\n" . $data;
			} elseif ( is_array( $data ) ) {
				$haystack .= "\n" . (string) wp_json_encode( $data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES );
			}
			// Elementor speichert Umlaute teils als \u00fc – für den Titelvergleich zurückwandeln.
			$plain = (string) preg_replace_callback( '/\\\\u([0-9a-fA-F]{4})/', static fn( $m ) => mb_convert_encoding( pack( 'H*', $m[1] ), 'UTF-8', 'UCS-2BE' ), $haystack );
			$plain = html_entity_decode( wp_strip_all_tags( str_replace( array( '\\/', '&nbsp;' ), array( '/', ' ' ), $plain ) ), ENT_QUOTES, 'UTF-8' );
			$all = Privacy_Shortcode::found_in( $haystack );
			foreach ( $sections as $id => $section ) {
				$found = $all || false !== stripos( $haystack, '[' . $section['shortcode'] ) || false !== mb_stripos( $plain, $section['title'] );
				if ( ! $found ) {
					$missing[ $id ] = $section;
				}
			}
		}
		$strip = static fn( array $list ): array => array_map( static fn( $s ) => array( 'label' => $s['label'], 'shortcode' => $s['shortcode'] ), $list );
		return array(
			'page'    => $page,
			'needed'  => $strip( $sections ),
			'missing' => $strip( $missing ),
		);
	}

	/**
	 * Bearbeiten-Link der Datenschutzseite (Elementor, wenn damit gebaut).
	 *
	 * @param \WP_Post $page Seite.
	 */
	private static function edit_url( \WP_Post $page ): string {
		if ( defined( 'ELEMENTOR_VERSION' ) && 'builder' === get_post_meta( $page->ID, '_elementor_edit_mode', true ) ) {
			return admin_url( 'post.php?post=' . $page->ID . '&action=elementor' );
		}
		return (string) get_edit_post_link( $page->ID, 'raw' );
	}

	/**
	 * Enthält die Datenschutzerklärung die Abschnitte der eingeschalteten Module?
	 */
	private static function check_privacysections(): array {
		$result = self::privacy_sections();
		if ( ! $result['needed'] ) {
			return self::info( __( 'Statistik und Barrierefreiheit sind aus – kein zusätzlicher Abschnitt nötig.', 'mediabees-all-in-one' ) );
		}
		$page = $result['page'];
		if ( ! $page instanceof \WP_Post ) {
			return self::info( __( 'Erst eine Datenschutzseite anlegen bzw. hinterlegen.', 'mediabees-all-in-one' ), admin_url( 'options-privacy.php' ), __( 'Zu den Datenschutz-Einstellungen', 'mediabees-all-in-one' ) );
		}
		$labels = static fn( array $list ): string => implode( _x( ' und ', 'Aufzählung', 'mediabees-all-in-one' ), array_column( $list, 'label' ) );
		if ( ! $result['missing'] ) {
			return self::ok(
				/* translators: %s: Modulnamen */
				sprintf( __( 'Abschnitte enthalten: %s.', 'mediabees-all-in-one' ), $labels( $result['needed'] ) ),
				(string) get_permalink( $page ),
				__( 'Ansehen', 'mediabees-all-in-one' )
			);
		}
		$missing = $result['missing'];
		$codes   = '[' . Privacy_Shortcode::SHORTCODE . ']';
		$text    = 1 === count( $missing )
			/* translators: 1: Modulname, 2: Shortcode */
			? sprintf( __( '%1$s ist an, aber der Abschnitt fehlt in der Datenschutzerklärung. Shortcode: %2$s', 'mediabees-all-in-one' ), $labels( $missing ), $codes )
			/* translators: 1: Modulnamen, 2: Shortcodes */
			: sprintf( __( '%1$s sind an, aber ihre Abschnitte fehlen in der Datenschutzerklärung. Shortcode: %2$s', 'mediabees-all-in-one' ), $labels( $missing ), $codes );
		return self::warn( $text, self::edit_url( $page ), __( 'Datenschutzseite bearbeiten', 'mediabees-all-in-one' ) );
	}

	/**
	 * Go-Live-Punkt „Datenschutzerklärung“: Seite da und Abschnitte vollständig.
	 */
	private static function check_privacyfull(): array {
		$page = self::check_privacy();
		if ( 'ok' !== $page['state'] ) {
			return $page;
		}
		$sections = self::check_privacysections();
		return 'warn' === $sections['state'] ? $sections : $page;
	}

	/**
	 * Lädt Elementor die Google Fonts lokal?
	 */
	private static function check_fonts(): array {
		if ( ! defined( 'ELEMENTOR_VERSION' ) ) {
			return self::info( __( 'Elementor ist nicht aktiv – bitte von Hand prüfen.', 'mediabees-all-in-one' ) );
		}
		$url = admin_url( 'admin.php?page=elementor-settings#tab-performance' );
		if ( '0' === (string) get_option( 'elementor_google_font', '1' ) ) {
			return self::ok( __( 'Elementor lädt keine Google Fonts.', 'mediabees-all-in-one' ) );
		}
		if ( '1' === (string) get_option( 'elementor_local_google_fonts', '0' ) ) {
			return self::ok( __( 'Elementor lädt Google Fonts lokal vom eigenen Server.', 'mediabees-all-in-one' ) );
		}
		return self::warn( __( 'Elementor lädt Google Fonts noch von Google. „Google Fonts lokal laden“ ist aus.', 'mediabees-all-in-one' ), $url, __( 'Elementor-Einstellungen', 'mediabees-all-in-one' ) );
	}

	/**
	 * ::selection-Regel im CSS?
	 */
	private static function check_selection(): array {
		$css = (string) wp_get_custom_css();
		$kit = (int) get_option( 'elementor_active_kit', 0 );
		if ( $kit > 0 ) {
			$settings = get_post_meta( $kit, '_elementor_page_settings', true );
			if ( is_array( $settings ) && isset( $settings['custom_css'] ) && is_string( $settings['custom_css'] ) ) {
				$css .= "\n" . $settings['custom_css'];
			}
		}
		if ( false !== stripos( $css, '::selection' ) || false !== stripos( $css, ':selection' ) ) {
			return self::ok( __( 'Im Customizer- bzw. Elementor-CSS gibt es eine ::selection-Regel.', 'mediabees-all-in-one' ) );
		}
		return self::warn( __( 'Keine ::selection-Regel im Customizer-CSS gefunden.', 'mediabees-all-in-one' ), admin_url( 'customize.php?autofocus[section]=custom_css' ), __( 'Zum Customizer-CSS', 'mediabees-all-in-one' ) );
	}

	/**
	 * Spamschutz an?
	 */
	private static function check_spam(): array {
		$url = self::module_url( 'spam-protection' );
		if ( self::module_on( 'spam-protection' ) ) {
			return self::ok( __( 'Spamschutz ist eingeschaltet.', 'mediabees-all-in-one' ), $url, __( 'Spamschutz', 'mediabees-all-in-one' ) );
		}
		return self::warn( __( 'Das Modul „Spamschutz“ ist aus.', 'mediabees-all-in-one' ), $url, __( 'Spamschutz einrichten', 'mediabees-all-in-one' ) );
	}

	/**
	 * WPvivid-Zeitplan?
	 */
	private static function check_backup(): array {
		$active = defined( 'WPVIVID_PLUGIN_DIR' ) || class_exists( 'WPvivid' );
		$url    = admin_url( 'admin.php?page=WPvivid' );
		if ( ! $active ) {
			return self::warn( __( 'WPvivid ist nicht aktiv.', 'mediabees-all-in-one' ), admin_url( 'plugins.php' ), __( 'Zu den Plugins', 'mediabees-all-in-one' ) );
		}

		// Geplante WPvivid-Ereignisse (kostenlose und Pro-Version) mit Wiederholung.
		$labels    = wp_get_schedules();
		$intervals = array();
		foreach ( (array) _get_cron_array() as $hooks ) {
			foreach ( (array) $hooks as $hook => $events ) {
				if ( false === stripos( (string) $hook, 'wpvivid' ) || false === stripos( (string) $hook, 'schedule' ) ) {
					continue;
				}
				foreach ( (array) $events as $event ) {
					if ( ! empty( $event['schedule'] ) ) {
						$intervals[ (string) $event['schedule'] ] = (int) ( $event['interval'] ?? 0 );
					}
				}
			}
		}
		if ( array() === $intervals ) {
			$setting = get_option( 'wpvivid_schedule_setting', array() );
			if ( is_array( $setting ) && ! empty( $setting['enable'] ) ) {
				return self::warn( __( 'Ein Zeitplan ist eingestellt, aber gerade nicht eingeplant. Bitte in WPvivid prüfen.', 'mediabees-all-in-one' ), $url, __( 'WPvivid öffnen', 'mediabees-all-in-one' ) );
			}
			return self::warn( __( 'Kein automatisches Backup eingeplant.', 'mediabees-all-in-one' ), $url, __( 'WPvivid öffnen', 'mediabees-all-in-one' ) );
		}
		$names = array();
		$max   = 0;
		foreach ( $intervals as $key => $seconds ) {
			$names[] = isset( $labels[ $key ]['display'] ) ? (string) $labels[ $key ]['display'] : $key;
			$max     = max( $max, $seconds );
		}
		/* translators: %s: Rhythmus, z. B. „Weekly“ */
		$text = sprintf( __( 'Automatisches Backup eingeplant: %s.', 'mediabees-all-in-one' ), implode( ', ', array_unique( $names ) ) );
		if ( $max > WEEK_IN_SECONDS + DAY_IN_SECONDS ) {
			return self::warn( $text . ' ' . __( 'Seltener als wöchentlich.', 'mediabees-all-in-one' ), $url, __( 'WPvivid öffnen', 'mediabees-all-in-one' ) );
		}
		return self::ok( $text, $url, __( 'WPvivid öffnen', 'mediabees-all-in-one' ) );
	}

	/**
	 * robots.txt: sperrt sie die Seite?
	 */
	private static function check_robots(): array {
		$url      = self::module_url( 'root-files' );
		$physical = class_exists( Modules\Root_Files\Root_Files_Module::class ) ? Modules\Root_Files\Root_Files_Module::physical_robots() : null;
		if ( null !== $physical ) {
			$content = $physical;
			$source  = __( 'Echte Datei auf dem Server.', 'mediabees-all-in-one' );
		} else {
			// So baut WordPress die virtuelle robots.txt (do_robots() ohne Ausgabe).
			$public  = (string) get_option( 'blog_public', '1' );
			$content = "User-agent: *\n";
			if ( '0' === $public ) {
				$content .= "Disallow: /\n";
			} else {
				$path     = (string) wp_parse_url( site_url(), PHP_URL_PATH );
				$content .= "Disallow: $path/wp-admin/\nAllow: $path/wp-admin/admin-ajax.php\n";
			}
			$content = (string) apply_filters( 'robots_txt', $content, $public ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WordPress-Filter.
			$source  = '';
		}
		$agent  = '';
		$blocks = false;
		foreach ( preg_split( '/\r\n|\r|\n/', $content ) as $line ) {
			$line = trim( (string) preg_replace( '/#.*$/', '', $line ) );
			if ( preg_match( '/^user-agent\s*:\s*(.+)$/i', $line, $m ) ) {
				$agent = trim( $m[1] );
			} elseif ( '*' === $agent && preg_match( '#^disallow\s*:\s*/\s*$#i', $line ) ) {
				$blocks = true;
			}
		}
		$view = home_url( '/robots.txt' );
		if ( $blocks ) {
			return self::warn( trim( __( 'Die robots.txt sperrt die ganze Website für Suchmaschinen („Disallow: /“).', 'mediabees-all-in-one' ) . ' ' . $source ), '' !== $url ? $url : $view, __( 'robots.txt bearbeiten', 'mediabees-all-in-one' ) );
		}
		$sitemap = false !== stripos( $content, 'sitemap:' );
		$text    = $sitemap ? __( 'Die robots.txt sperrt nichts Wichtiges und nennt eine Sitemap.', 'mediabees-all-in-one' ) : __( 'Die robots.txt sperrt nichts Wichtiges. Eine Sitemap ist nicht eingetragen.', 'mediabees-all-in-one' );
		return self::result( $sitemap ? 'ok' : 'warn', trim( $text . ' ' . $source ), $view, __( 'Ansehen', 'mediabees-all-in-one' ) );
	}

	/**
	 * Ende der Sicherheitsupdates je PHP-Version (php.net). Bei neuen PHP-Versionen hier ergänzen.
	 */
	public const PHP_EOL = array(
		'8.0' => '2023-11-26',
		'8.1' => '2025-12-31',
		'8.2' => '2026-12-31',
		'8.3' => '2027-12-31',
		'8.4' => '2028-12-31',
		'8.5' => '2029-12-31',
	);

	/**
	 * Warnzeit vor Ende der Sicherheitsupdates (Tage).
	 */
	private const PHP_WARN_DAYS = 90;

	/**
	 * Schwerer Befund: in der Checkliste „Bitte prüfen“, im Dashboard rot (Schlüssel „severe“).
	 *
	 * @param string $text Grund.
	 */
	private static function severe( string $text ): array {
		$result           = self::warn( $text );
		$result['severe'] = true;
		return $result;
	}

	/**
	 * Bekommt die PHP-Version noch Sicherheitsupdates?
	 */
	private static function check_php(): array {
		$version = (string) apply_filters( 'mbaio_php_version', PHP_VERSION );
		$parts   = explode( '.', $version );
		$branch  = (int) ( $parts[0] ?? 0 ) . '.' . (int) ( $parts[1] ?? 0 );
		$now     = (int) apply_filters( 'mbaio_php_check_time', time() );
		$date    = static fn( string $ymd ): string => gmdate( 'd.m.Y', (int) strtotime( $ymd . ' 00:00:00 UTC' ) );

		// Empfehlung: älteste bekannte Version mit mindestens einem Jahr Sicherheitsupdates.
		$target = '';
		foreach ( self::PHP_EOL as $candidate => $eol ) {
			if ( strtotime( $eol . ' 23:59:59 UTC' ) > $now + YEAR_IN_SECONDS ) {
				$target = $candidate;
				break;
			}
		}
		$advice = '' !== $target
			/* translators: %s: PHP-Version */
			? sprintf( __( 'Beim Hoster auf PHP %s oder neuer umstellen.', 'mediabees-all-in-one' ), $target )
			: __( 'Beim Hoster auf eine aktuelle PHP-Version umstellen.', 'mediabees-all-in-one' );

		if ( ! isset( self::PHP_EOL[ $branch ] ) ) {
			$known = array_keys( self::PHP_EOL );
			if ( version_compare( $branch, (string) end( $known ), '>' ) ) {
				/* translators: %s: PHP-Version */
				return self::ok( sprintf( __( 'PHP %s – aktuelle Version.', 'mediabees-all-in-one' ), $version ) );
			}
			/* translators: 1: PHP-Version, 2: Empfehlung */
			return self::severe( sprintf( __( 'PHP %1$s bekommt keine Sicherheitsupdates mehr. %2$s', 'mediabees-all-in-one' ), $version, $advice ) );
		}

		$eol = strtotime( self::PHP_EOL[ $branch ] . ' 23:59:59 UTC' );
		if ( $now > $eol ) {
			/* translators: 1: PHP-Version, 2: Datum, 3: Empfehlung */
			return self::severe( sprintf( __( 'PHP %1$s bekommt seit dem %2$s keine Sicherheitsupdates mehr. %3$s', 'mediabees-all-in-one' ), $version, $date( self::PHP_EOL[ $branch ] ), $advice ) );
		}
		if ( $eol - $now < self::PHP_WARN_DAYS * DAY_IN_SECONDS ) {
			/* translators: 1: PHP-Version, 2: Datum, 3: Empfehlung */
			return self::warn( sprintf( __( 'PHP %1$s bekommt nur noch bis %2$s Sicherheitsupdates. %3$s', 'mediabees-all-in-one' ), $version, $date( self::PHP_EOL[ $branch ] ), $advice ) );
		}
		/* translators: 1: PHP-Version, 2: Datum */
		return self::ok( sprintf( __( 'PHP %1$s – Sicherheitsupdates bis %2$s.', 'mediabees-all-in-one' ), $version, $date( self::PHP_EOL[ $branch ] ) ) );
	}

	/**
	 * KI-Crawler-Regeln in der robots.txt (Stammdateien → KI-Crawler oder eigene Regeln).
	 */
	private static function check_aibots(): array {
		$url = self::module_url( 'root-files' );
		$url = '' !== $url ? $url . '#mbaio-rf-ai' : '';
		if ( ! class_exists( Modules\Root_Files\Ai_Rules::class ) ) {
			return self::info( __( 'Konnte nicht geprüft werden.', 'mediabees-all-in-one' ) );
		}
		$on       = self::module_on( 'root-files' );
		$settings = Modules\Root_Files\Root_Files_Module::settings();
		$robots   = Modules\Root_Files\Root_Files_Module::delivered_robots();
		$view     = home_url( '/robots.txt' );
		if ( $on && $settings['ai_enabled'] && ! $robots['physical'] ) {
			$labels = array(
				'recommended' => __( 'KI-Training gesperrt, Suche und KI-Antworten erlaubt.', 'mediabees-all-in-one' ),
				'allow'       => __( 'Alles erlaubt, auch KI-Training (Voreinstellung „Alles erlauben“).', 'mediabees-all-in-one' ),
				'block'       => __( 'Alle KI-Bots gesperrt, nur klassische Suchmaschinen.', 'mediabees-all-in-one' ),
			);
			return self::ok( $labels[ $settings['ai_preset'] ] ?? $labels['recommended'], $view, __( 'robots.txt ansehen', 'mediabees-all-in-one' ) );
		}
		$found = Modules\Root_Files\Ai_Rules::detect( $robots['content'] );
		if ( 'train_blocked' === $found ) {
			return self::ok( __( 'Die robots.txt sperrt KI-Training bereits (eigene Regeln).', 'mediabees-all-in-one' ), $view, __( 'robots.txt ansehen', 'mediabees-all-in-one' ) );
		}
		if ( 'train_allowed' === $found ) {
			return self::ok( __( 'Die robots.txt erlaubt KI-Training ausdrücklich (eigene Regeln).', 'mediabees-all-in-one' ), $view, __( 'robots.txt ansehen', 'mediabees-all-in-one' ) );
		}
		if ( $robots['physical'] && $on && $settings['ai_enabled'] ) {
			return self::warn( __( 'Auf dem Server liegt eine echte robots.txt – die KI-Regeln des Plugins kommen dort nicht an.', 'mediabees-all-in-one' ), $url, __( 'Stammdateien öffnen', 'mediabees-all-in-one' ) );
		}
		return self::warn( __( 'Keine KI-Regeln in der robots.txt – KI-Anbieter dürfen die Inhalte auch fürs Training nutzen.', 'mediabees-all-in-one' ), $url, $on ? __( 'KI-Regeln einrichten', 'mediabees-all-in-one' ) : __( 'Stammdateien einrichten', 'mediabees-all-in-one' ) );
	}

	/**
	 * Defekte Links laut Link-Prüfung.
	 */
	private static function check_links(): array {
		$url = self::module_url( 'link-checker' );
		if ( ! self::module_on( 'link-checker' ) || ! class_exists( Modules\Link_Checker\Db::class ) ) {
			return self::warn( __( 'Die Link-Prüfung ist aus – sie findet defekte Links automatisch.', 'mediabees-all-in-one' ), $url, __( 'Link-Prüfung einrichten', 'mediabees-all-in-one' ) );
		}
		$summary = Modules\Link_Checker\Db::summary();
		if ( $summary['finished'] <= 0 ) {
			return self::warn( __( 'Es ist noch keine Link-Prüfung durchgelaufen.', 'mediabees-all-in-one' ), $url, __( 'Link-Prüfung öffnen', 'mediabees-all-in-one' ) );
		}
		/* translators: %s: Datum */
		$when = sprintf( __( 'Letzte Prüfung: %s.', 'mediabees-all-in-one' ), wp_date( get_option( 'date_format' ), $summary['finished'] ) );
		if ( $summary['broken'] > 0 ) {
			/* translators: %d: Anzahl */
			return self::warn( sprintf( _n( '%d defekter Link gefunden.', '%d defekte Links gefunden.', $summary['broken'], 'mediabees-all-in-one' ), $summary['broken'] ) . ' ' . $when, $url, __( 'Ansehen', 'mediabees-all-in-one' ) );
		}
		return self::ok( __( 'Keine defekten Links gefunden.', 'mediabees-all-in-one' ) . ' ' . $when, $url, __( 'Link-Prüfung', 'mediabees-all-in-one' ) );
	}

	/**
	 * Statistik an?
	 */
	private static function check_statistics(): array {
		$url = self::module_url( 'statistics' );
		if ( self::module_on( 'statistics' ) ) {
			return self::ok( __( 'Die Statistik ist eingeschaltet.', 'mediabees-all-in-one' ), $url, __( 'Statistik', 'mediabees-all-in-one' ) );
		}
		return self::warn( __( 'Das Modul „Statistik“ ist aus.', 'mediabees-all-in-one' ), $url, __( 'Statistik einrichten', 'mediabees-all-in-one' ) );
	}

	/**
	 * Connector an und mit dem Cockpit verbunden?
	 */
	private static function check_connector(): array {
		$url = self::module_url( 'connector' );
		if ( ! self::module_on( 'connector' ) ) {
			return self::warn( __( 'Das Modul „Connector“ ist aus.', 'mediabees-all-in-one' ), $url, __( 'Connector einrichten', 'mediabees-all-in-one' ) );
		}
		if ( class_exists( Modules\Connector\Settings::class ) && Modules\Connector\Settings::is_connected() ) {
			return self::ok( __( 'Der Connector ist eingeschaltet und mit dem Cockpit verbunden.', 'mediabees-all-in-one' ), $url, __( 'Connector', 'mediabees-all-in-one' ) );
		}
		return self::warn( __( 'Der Connector ist eingeschaltet, aber noch nicht mit dem Cockpit verbunden.', 'mediabees-all-in-one' ), $url, __( 'Verbindung prüfen', 'mediabees-all-in-one' ) );
	}

	/**
	 * Schlüssel des Zwischenspeichers für die geprüften Header (hängt an den Header-Einstellungen).
	 *
	 * @param array<string, mixed> $settings Einstellungen des Sicherheitsmoduls.
	 */
	public static function header_cache_key( array $settings ): string {
		$keys = array( 'hdr_nosniff', 'hdr_referrer', 'hdr_frame', 'hdr_permissions', 'hdr_csp', 'hdr_hsts', 'hsts_max_age', 'hsts_subdomains', 'hdr_htaccess' );
		return 'mbaio_golive_hdr_' . md5( (string) wp_json_encode( array_intersect_key( $settings, array_flip( $keys ) ) ) );
	}

	/**
	 * Sicherheitsmodul an, Header eingeschaltet und kommen sie wirklich an?
	 */
	private static function check_security(): array {
		$url = self::module_url( 'security' );
		if ( ! self::module_on( 'security' ) || ! class_exists( Modules\Security\Security_Module::class ) ) {
			return self::warn( __( 'Das Modul „Sicherheit“ ist aus.', 'mediabees-all-in-one' ), $url, __( 'Sicherheit einrichten', 'mediabees-all-in-one' ) );
		}
		$settings = Modules\Security\Security_Module::settings();
		$names    = array(
			'hdr_nosniff'     => 'X-Content-Type-Options',
			'hdr_referrer'    => 'Referrer-Policy',
			'hdr_frame'       => 'X-Frame-Options',
			'hdr_permissions' => 'Permissions-Policy',
			'hdr_csp'         => 'Content-Security-Policy',
			'hdr_hsts'        => 'Strict-Transport-Security',
		);
		$on       = array_keys( array_filter( array_intersect_key( $settings, $names ) ) );
		if ( ! $on ) {
			return self::warn( __( 'Es ist noch kein Sicherheits-Header eingeschaltet.', 'mediabees-all-in-one' ), $url, __( 'Header einschalten', 'mediabees-all-in-one' ) );
		}

		// Tatsächlich gesendete Header der Startseite (10 Minuten zwischengespeichert).
		$cache  = self::header_cache_key( $settings );
		$result = get_transient( $cache );
		if ( ! is_array( $result ) && class_exists( Modules\Security\Security_Headers::class ) ) {
			$result = Modules\Security\Security_Headers::check( $settings );
			set_transient( $cache, $result, 10 * MINUTE_IN_SECONDS );
		}
		if ( ! is_array( $result ) || isset( $result['error'] ) ) {
			/* translators: %d: Anzahl */
			return self::warn( sprintf( _n( '%d Header eingeschaltet, die Startseite ließ sich aber nicht prüfen.', '%d Header eingeschaltet, die Startseite ließ sich aber nicht prüfen.', count( $on ), 'mediabees-all-in-one' ), count( $on ) ), $url, __( 'Im Modul prüfen', 'mediabees-all-in-one' ) );
		}
		$problems = array();
		foreach ( (array) $result['rows'] as $row ) {
			if ( in_array( $row['status'], array( 'missing', 'different', 'duplicate' ), true ) ) {
				$problems[] = $row['name'];
			}
		}
		if ( $problems ) {
			/* translators: %s: Header-Namen */
			$text = sprintf( __( 'Eingeschaltet, kommt aber nicht richtig an: %s.', 'mediabees-all-in-one' ), implode( ', ', $problems ) );
			if ( empty( $settings['hdr_htaccess'] ) && class_exists( Modules\Security\Htaccess_Headers::class ) && null === Modules\Security\Htaccess_Headers::unavailable_reason() ) {
				$cache = Modules\Security\Htaccess_Headers::cache_plugin();
				$text .= ' ' . ( null !== $cache
					/* translators: %s: Name des Cache-Plugins */
					? sprintf( __( '%s liefert Seiten ohne PHP aus – Lösung: „Header auch über die .htaccess setzen“ einschalten.', 'mediabees-all-in-one' ), $cache )
					: __( 'Lösung: „Header auch über die .htaccess setzen“ einschalten.', 'mediabees-all-in-one' ) );
			}
			return self::warn( $text, $url . '#mbaio-sec-htaccess', __( 'Im Modul prüfen', 'mediabees-all-in-one' ) );
		}
		/* translators: %d: Anzahl */
		return self::ok( sprintf( _n( '%d Sicherheits-Header eingeschaltet und auf der Startseite geprüft.', '%d Sicherheits-Header eingeschaltet und auf der Startseite geprüft.', count( $on ), 'mediabees-all-in-one' ), count( $on ) ), $url, __( 'Sicherheit', 'mediabees-all-in-one' ) );
	}

	/**
	 * Ergebnis des Moduls „Semantik“.
	 */
	private static function check_semantics(): array {
		$url = self::module_url( 'semantics' );
		if ( ! self::module_on( 'semantics' ) || ! class_exists( Modules\Semantics\Store::class ) ) {
			return self::warn( __( 'Das Modul „Semantik“ ist aus. Es prüft die Überschriften aller Seiten automatisch.', 'mediabees-all-in-one' ), $url, __( 'Semantik einrichten', 'mediabees-all-in-one' ) );
		}
		$summary = Modules\Semantics\Store::summary();
		if ( $summary['finished'] <= 0 ) {
			return self::warn( __( 'Es ist noch keine Semantik-Prüfung durchgelaufen.', 'mediabees-all-in-one' ), $url, __( 'Semantik öffnen', 'mediabees-all-in-one' ) );
		}
		/* translators: %s: Datum */
		$when = sprintf( __( 'Letzte Prüfung: %s.', 'mediabees-all-in-one' ), wp_date( get_option( 'date_format' ), $summary['finished'] ) );
		$bad  = Modules\Semantics\Semantics_Module::error_count( $summary );
		if ( $bad > 0 ) {
			/* translators: %d: Seiten mit Fehlern */
			$text = sprintf( _n( '%d Seite mit Fehlern', '%d Seiten mit Fehlern', $bad, 'mediabees-all-in-one' ), $bad );
			if ( $summary['hints'] > 0 ) {
				/* translators: %d: Hinweise */
				$text .= ', ' . sprintf( _n( '%d Hinweis', '%d Hinweise', $summary['hints'], 'mediabees-all-in-one' ), $summary['hints'] );
			}
			return self::warn( $text . '. ' . $when, $url, __( 'Ansehen', 'mediabees-all-in-one' ) );
		}
		if ( $summary['hints'] > 0 ) {
			/* translators: %d: Hinweise */
			return self::ok( sprintf( _n( 'Keine Fehler, %d Hinweis.', 'Keine Fehler, %d Hinweise.', $summary['hints'], 'mediabees-all-in-one' ), $summary['hints'] ) . ' ' . $when, $url, __( 'Ansehen', 'mediabees-all-in-one' ) );
		}
		/* translators: %d: Seiten */
		return self::ok( sprintf( __( 'Alle %d Seiten in Ordnung.', 'mediabees-all-in-one' ), $summary['pages'] ) . ' ' . $when, $url, __( 'Semantik', 'mediabees-all-in-one' ) );
	}

	/**
	 * Gesamtergebnis der Link-Prüfung (defekte Links, Hinweise, Telefon und E-Mail).
	 */
	private static function check_linkcheck(): array {
		$url = self::module_url( 'link-checker' );
		if ( ! self::module_on( 'link-checker' ) || ! class_exists( Modules\Link_Checker\Db::class ) ) {
			return self::warn( __( 'Die Link-Prüfung ist aus. Sie prüft Links, Bilder, Telefon- und E-Mail-Links und findet unverlinkte Nummern und Adressen.', 'mediabees-all-in-one' ), $url, __( 'Link-Prüfung einrichten', 'mediabees-all-in-one' ) );
		}
		$summary = Modules\Link_Checker\Db::summary();
		if ( $summary['finished'] <= 0 ) {
			return self::warn( __( 'Es ist noch keine Link-Prüfung durchgelaufen. Sie prüft auch Telefon- und E-Mail-Links.', 'mediabees-all-in-one' ), $url, __( 'Link-Prüfung öffnen', 'mediabees-all-in-one' ) );
		}
		$contact = Modules\Link_Checker\Db::contact_counts( $summary['scan'] );
		/* translators: %s: Datum */
		$when  = sprintf( __( 'Letzte Prüfung: %s.', 'mediabees-all-in-one' ), wp_date( get_option( 'date_format' ), $summary['finished'] ) );
		$parts = array();
		if ( $summary['broken'] > 0 ) {
			/* translators: %d: Anzahl */
			$parts[] = sprintf( _n( '%d Fehler', '%d Fehler', $summary['broken'], 'mediabees-all-in-one' ), $summary['broken'] );
		}
		if ( $summary['hints'] > 0 ) {
			/* translators: %d: Anzahl */
			$parts[] = sprintf( _n( '%d Hinweis', '%d Hinweise', $summary['hints'], 'mediabees-all-in-one' ), $summary['hints'] );
		}
		if ( array() === $parts ) {
			return self::ok( __( 'Keine Fehler und keine Hinweise – auch Telefon- und E-Mail-Links sind in Ordnung.', 'mediabees-all-in-one' ) . ' ' . $when, $url, __( 'Link-Prüfung', 'mediabees-all-in-one' ) );
		}
		$text = implode( ', ', $parts );
		if ( $contact['broken'] + $contact['hints'] > 0 ) {
			/* translators: %d: Anzahl */
			$text .= ' ' . sprintf( _n( '(davon %d zu Telefon oder E-Mail)', '(davon %d zu Telefon oder E-Mail)', $contact['broken'] + $contact['hints'], 'mediabees-all-in-one' ), $contact['broken'] + $contact['hints'] );
		}
		return self::warn( $text . '. ' . $when, $url, __( 'Ansehen', 'mediabees-all-in-one' ) );
	}

	/**
	 * Weitere Themes installiert?
	 */
	private static function check_themes(): array {
		$keep   = array_unique( array( get_stylesheet(), get_template() ) );
		$others = array();
		foreach ( wp_get_themes() as $slug => $theme ) {
			if ( ! in_array( (string) $slug, $keep, true ) ) {
				$others[] = $theme->get( 'Name' );
			}
		}
		if ( array() === $others ) {
			return self::ok( __( 'Nur das aktive Theme ist installiert.', 'mediabees-all-in-one' ) );
		}
		sort( $others );
		$names = implode( ', ', array_slice( $others, 0, 4 ) );
		if ( count( $others ) > 4 ) {
			/* translators: 1: Theme-Namen, 2: Anzahl weiterer */
			$names = sprintf( __( '%1$s und %2$d weitere', 'mediabees-all-in-one' ), $names, count( $others ) - 4 );
		}
		/* translators: %s: Theme-Namen */
		return self::warn( sprintf( __( 'Noch installiert: %s.', 'mediabees-all-in-one' ), $names ), admin_url( 'themes.php' ), __( 'Zu den Themes', 'mediabees-all-in-one' ) );
	}

	/**
	 * Elementor-Pro-Lizenz aktiv?
	 */
	private static function check_licenses(): array {
		if ( ! defined( 'ELEMENTOR_PRO_VERSION' ) ) {
			return self::info( defined( 'ELEMENTOR_VERSION' ) ? __( 'Elementor Pro ist nicht aktiv.', 'mediabees-all-in-one' ) : __( 'Elementor ist nicht aktiv.', 'mediabees-all-in-one' ) );
		}
		$url    = admin_url( 'admin.php?page=elementor-license' );
		$active = null;
		if ( class_exists( '\ElementorPro\License\API' ) && method_exists( '\ElementorPro\License\API', 'is_license_active' ) ) {
			$active = (bool) \ElementorPro\License\API::is_license_active();
		} elseif ( '' !== (string) get_option( 'elementor_pro_license_key', '' ) ) {
			$active = true;
		}
		if ( true === $active ) {
			return self::ok( __( 'Die Elementor-Pro-Lizenz ist aktiv.', 'mediabees-all-in-one' ), $url, __( 'Lizenz', 'mediabees-all-in-one' ) );
		}
		return self::warn( __( 'Die Elementor-Pro-Lizenz ist nicht aktiviert.', 'mediabees-all-in-one' ), $url, __( 'Lizenz aktivieren', 'mediabees-all-in-one' ) );
	}

	/**
	 * Vorlagentyp der Elementor-404-Seite (Theme Builder).
	 */
	public const ERROR_404_TYPE = 'error-404';

	/**
	 * Hat eine Elementor-Vorlage eine Anzeigebedingung?
	 *
	 * Elementor Pro speichert die Bedingungen am Beitrag (`_elementor_conditions`) und zusätzlich
	 * zwischengespeichert in der Option `elementor_pro_theme_builder_conditions` (Ort → ID → Bedingungen).
	 *
	 * @param int                 $id    Vorlage.
	 * @param array<mixed>|mixed  $cache Inhalt der Option.
	 * @return string[] Bedingungen (z. B. „include/singular/not_found404“).
	 */
	private static function template_conditions( int $id, $cache ): array {
		$out  = array();
		$meta = get_post_meta( $id, '_elementor_conditions', true );
		foreach ( (array) $meta as $condition ) {
			if ( is_string( $condition ) && '' !== $condition ) {
				$out[] = $condition;
			}
		}
		if ( is_array( $cache ) ) {
			foreach ( $cache as $location ) {
				if ( is_array( $location ) && isset( $location[ $id ] ) ) {
					foreach ( (array) $location[ $id ] as $condition ) {
						if ( is_string( $condition ) && '' !== $condition ) {
							$out[] = $condition;
						}
					}
				}
			}
		}
		return array_values( array_unique( $out ) );
	}

	/**
	 * Stand der Elementor-404-Seite.
	 *
	 * @return array{pro:bool, active:?\WP_Post, published:?\WP_Post, draft:?\WP_Post}
	 *         active = veröffentlicht mit Bedingung, published = veröffentlicht ohne Bedingung, draft = nur Entwurf.
	 */
	public static function error404_status(): array {
		$out = array(
			'pro'       => defined( 'ELEMENTOR_PRO_VERSION' ),
			'active'    => null,
			'published' => null,
			'draft'     => null,
		);
		if ( ! $out['pro'] ) {
			return $out;
		}
		$cache = get_option( 'elementor_pro_theme_builder_conditions', array() );
		$posts = get_posts(
			array(
				'post_type'        => 'elementor_library',
				'post_status'      => array( 'publish', 'draft', 'pending', 'future', 'private' ),
				'meta_key'         => '_elementor_template_type', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_query_meta_key -- Wenige Vorlagen.
				'meta_value'       => self::ERROR_404_TYPE, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_query_meta_value
				'numberposts'      => 50,
				'orderby'          => 'ID',
				'order'            => 'ASC',
				'suppress_filters' => true,
			)
		);
		foreach ( $posts as $post ) {
			$include = array_filter( self::template_conditions( (int) $post->ID, $cache ), static fn( $c ) => 0 === strpos( $c, 'include/' ) );
			if ( 'publish' === $post->post_status ) {
				if ( $include ) {
					$out['active'] = $post;
					return $out;
				}
				$out['published'] = $out['published'] ?? $post;
			} else {
				$out['draft'] = $out['draft'] ?? $post;
			}
		}
		// Auch eine andere veröffentlichte Vorlage kann per Bedingung „404-Seite“ zugewiesen sein.
		if ( is_array( $cache ) ) {
			foreach ( $cache as $location ) {
				if ( ! is_array( $location ) ) {
					continue;
				}
				foreach ( $location as $id => $conditions ) {
					foreach ( (array) $conditions as $condition ) {
						if ( is_string( $condition ) && 0 === strpos( $condition, 'include/' ) && false !== strpos( $condition, 'not_found404' ) ) {
							$post = get_post( (int) $id );
							if ( $post instanceof \WP_Post && 'publish' === $post->post_status && 'elementor_library' === $post->post_type ) {
								$out['active'] = $post;
								return $out;
							}
						}
					}
				}
			}
		}
		return $out;
	}

	/**
	 * Elementor-Editor einer Vorlage.
	 *
	 * @param \WP_Post $post Vorlage.
	 */
	private static function elementor_edit_url( \WP_Post $post ): string {
		return admin_url( 'post.php?post=' . $post->ID . '&action=elementor' );
	}

	/**
	 * Eigene 404-Seite im Elementor Theme Builder angelegt?
	 */
	private static function check_error404(): array {
		$status = self::error404_status();
		if ( ! $status['pro'] ) {
			return self::info( defined( 'ELEMENTOR_VERSION' ) ? __( 'Elementor Pro ist nicht aktiv – eine eigene 404-Seite gibt es nur mit dem Theme Builder.', 'mediabees-all-in-one' ) : __( 'Elementor ist nicht aktiv – bitte von Hand prüfen.', 'mediabees-all-in-one' ) );
		}
		$list = admin_url( 'edit.php?post_type=elementor_library&elementor_library_type=' . self::ERROR_404_TYPE );
		if ( $status['active'] instanceof \WP_Post ) {
			/* translators: %s: Name der Vorlage */
			return self::ok( sprintf( __( 'Eigene 404-Seite „%s“ ist aktiv.', 'mediabees-all-in-one' ), get_the_title( $status['active'] ) ), home_url( '/mbaio-404-test-' . substr( md5( home_url() ), 0, 6 ) . '/' ), __( '404-Seite ansehen', 'mediabees-all-in-one' ) );
		}
		if ( $status['published'] instanceof \WP_Post ) {
			/* translators: %s: Name der Vorlage */
			return self::warn( sprintf( __( 'Die 404-Vorlage „%s“ hat keine Anzeigebedingung – Elementor zeigt sie deshalb nicht an. In Elementor unter „Veröffentlichen“ → „Bedingungen“ die 404-Seite zuweisen.', 'mediabees-all-in-one' ), get_the_title( $status['published'] ) ), self::elementor_edit_url( $status['published'] ), __( 'Vorlage bearbeiten', 'mediabees-all-in-one' ) );
		}
		if ( $status['draft'] instanceof \WP_Post ) {
			/* translators: %s: Name der Vorlage */
			return self::warn( sprintf( __( 'Die 404-Vorlage „%s“ ist noch nicht veröffentlicht.', 'mediabees-all-in-one' ), get_the_title( $status['draft'] ) ), self::elementor_edit_url( $status['draft'] ), __( 'Vorlage bearbeiten', 'mediabees-all-in-one' ) );
		}
		return self::warn( __( 'Keine 404-Vorlage im Theme Builder – Besucher sehen bei falschen Adressen die einfache 404-Seite des Themes.', 'mediabees-all-in-one' ), $list, __( 'Vorlage anlegen', 'mediabees-all-in-one' ) );
	}

	/**
	 * Breite und Höhe des Originals eines Bildanhangs (0/0, wenn unbekannt).
	 *
	 * @param int $id Anhang-ID.
	 * @return array{0:int, 1:int}
	 */
	private static function image_size( int $id ): array {
		$meta = wp_get_attachment_metadata( $id );
		$w    = is_array( $meta ) ? (int) ( $meta['width'] ?? 0 ) : 0;
		$h    = is_array( $meta ) ? (int) ( $meta['height'] ?? 0 ) : 0;
		if ( ( $w <= 0 || $h <= 0 ) && is_string( get_attached_file( $id ) ) ) {
			$size = function_exists( 'wp_getimagesize' ) ? wp_getimagesize( (string) get_attached_file( $id ) ) : false;
			if ( is_array( $size ) ) {
				$w = (int) $size[0];
				$h = (int) $size[1];
			}
		}
		return array( $w, $h );
	}

	/**
	 * Social-Media-Standardbild (SEO → Social-Media-Vorschau): eingetragen, mind. 1200 × 630, Querformat?
	 */
	private static function check_ogimage(): array {
		$url = self::module_url( 'seo' );
		if ( ! self::module_on( 'seo' ) || ! class_exists( Modules\Seo\Seo_Module::class ) ) {
			return self::warn( __( 'Das SEO-Modul ist aus.', 'mediabees-all-in-one' ), $url, __( 'SEO einrichten', 'mediabees-all-in-one' ) );
		}
		$url     .= '#mbaio-seo-social';
		$settings = Modules\Seo\Seo_Module::settings();
		if ( empty( $settings['og_enabled'] ) ) {
			return self::warn( __( 'Die Social-Media-Vorschau ist ausgeschaltet – beim Teilen fehlen Bild, Titel und Beschreibung.', 'mediabees-all-in-one' ), $url, __( 'Einschalten', 'mediabees-all-in-one' ) );
		}
		$id = (int) ( $settings['og_image'] ?? 0 );
		if ( $id <= 0 || ! wp_attachment_is_image( $id ) ) {
			return self::warn( __( 'Kein Standardbild eingetragen – beim Teilen in WhatsApp, Teams & Co. fehlt dann oft das Vorschaubild.', 'mediabees-all-in-one' ), $url, __( 'Bild auswählen', 'mediabees-all-in-one' ) );
		}
		if ( 'image/svg+xml' === get_post_mime_type( $id ) ) {
			return self::warn( __( 'Das Standardbild ist eine SVG-Datei – die zeigen Apps beim Teilen nicht an. Bitte ein JPG, PNG oder WebP wählen.', 'mediabees-all-in-one' ), $url, __( 'Bild ändern', 'mediabees-all-in-one' ) );
		}
		list( $w, $h ) = self::image_size( $id );
		/* translators: 1: Breite, 2: Höhe */
		$dims = sprintf( __( '%1$d × %2$d px', 'mediabees-all-in-one' ), $w, $h );
		if ( $w < 1200 || $h < 630 ) {
			/* translators: %s: Bildgröße */
			return self::warn( sprintf( __( 'Standardbild ist zu klein (%s) – empfohlen sind mindestens 1200 × 630 px.', 'mediabees-all-in-one' ), $dims ), $url, __( 'Bild ändern', 'mediabees-all-in-one' ) );
		}
		$ratio = $w / max( 1, $h );
		if ( $ratio < 1.5 || $ratio > 2.1 ) {
			/* translators: %s: Bildgröße */
			return self::warn( sprintf( __( 'Standardbild ist kein Querformat (%s) – Apps schneiden es beim Teilen unschön zu. Empfohlen: 1200 × 630 px (1,91 : 1).', 'mediabees-all-in-one' ), $dims ), $url, __( 'Bild ändern', 'mediabees-all-in-one' ) );
		}
		$text = sprintf(
			/* translators: %s: Bildgröße */
			__( 'Standardbild eingetragen (%s).', 'mediabees-all-in-one' ),
			$dims
		);
		if ( Modules\Seo\Share_Image::needs_copy( (string) get_post_mime_type( $id ) ) ) {
			$text .= ' ' . __( 'Beim Teilen wird automatisch eine JPG-Fassung genutzt.', 'mediabees-all-in-one' );
		}
		return self::ok( $text, $url, __( 'Ansehen', 'mediabees-all-in-one' ) );
	}

	/**
	 * Logo für Google (SEO → Firmenangaben): das Logo, das wirklich ausgegeben wird, mind. 112 × 112?
	 */
	private static function check_orglogo(): array {
		$url = self::module_url( 'seo' );
		if ( ! self::module_on( 'seo' ) || ! class_exists( Modules\Seo\Schema::class ) ) {
			return self::warn( __( 'Das SEO-Modul ist aus.', 'mediabees-all-in-one' ), $url, __( 'SEO einrichten', 'mediabees-all-in-one' ) );
		}
		$url     .= '#mbaio-seo-schema';
		$settings = Modules\Seo\Seo_Module::settings();
		if ( '' === Modules\Seo\Schema::sanitize_type( $settings['schema_type'] ?? '' ) ) {
			return self::warn( __( 'Die Firmenangaben für Google sind nicht eingerichtet – dann gibt es auch kein Logo für Google.', 'mediabees-all-in-one' ), $url, __( 'Firmenangaben einrichten', 'mediabees-all-in-one' ) );
		}
		$org        = is_array( $settings['org'] ?? null ) ? $settings['org'] : array();
		$candidates = array(
			'own'   => (int) ( $org['logo'] ?? 0 ),
			'theme' => (int) get_theme_mod( 'custom_logo', 0 ),
			'icon'  => (int) get_option( 'site_icon', 0 ),
		);
		foreach ( $candidates as $source => $id ) {
			if ( $id <= 0 || ! wp_attachment_is_image( $id ) ) {
				continue;
			}
			list( $w, $h ) = self::image_size( $id );
			$svg           = 'image/svg+xml' === get_post_mime_type( $id );
			/* translators: 1: Breite, 2: Höhe */
			$dims  = $svg ? __( 'SVG', 'mediabees-all-in-one' ) : sprintf( __( '%1$d × %2$d px', 'mediabees-all-in-one' ), $w, $h );
			$where = array(
				'own'   => __( 'Eigenes Logo eingetragen', 'mediabees-all-in-one' ),
				'theme' => __( 'Kein eigenes Logo eingetragen – das Logo aus dem Theme wird genutzt', 'mediabees-all-in-one' ),
				'icon'  => __( 'Kein eigenes Logo eingetragen – das Website-Icon wird genutzt', 'mediabees-all-in-one' ),
			)[ $source ];
			if ( ! $svg && ( $w < 112 || $h < 112 ) ) {
				/* translators: 1: Herkunft, 2: Bildgröße */
				return self::warn( sprintf( __( '%1$s, es ist aber zu klein (%2$s) – Google braucht mindestens 112 × 112 px.', 'mediabees-all-in-one' ), $where, $dims ), $url, __( 'Logo eintragen', 'mediabees-all-in-one' ) );
			}
			/* translators: 1: Herkunft, 2: Bildgröße */
			return self::ok( sprintf( __( '%1$s (%2$s).', 'mediabees-all-in-one' ), $where, $dims ), $url, __( 'Ansehen', 'mediabees-all-in-one' ) );
		}
		return self::warn( __( 'Kein Logo für Google – weder eigenes Logo noch Theme-Logo oder Website-Icon vorhanden.', 'mediabees-all-in-one' ), $url, __( 'Logo eintragen', 'mediabees-all-in-one' ) );
	}

	/**
	 * Bilder ohne Alt-Text.
	 */
	private static function check_alt(): array {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Eine Zählung beim Öffnen der Checkliste.
		$missing = (int) $wpdb->get_var(
			"SELECT COUNT(*) FROM {$wpdb->posts} p
			LEFT JOIN {$wpdb->postmeta} m ON m.post_id = p.ID AND m.meta_key = '_wp_attachment_image_alt'
			WHERE p.post_type = 'attachment' AND p.post_mime_type LIKE 'image/%'
			AND ( m.meta_value IS NULL OR TRIM( m.meta_value ) = '' )"
		);
		$url = admin_url( 'upload.php?mode=list' );
		if ( 0 === $missing ) {
			return self::ok( __( 'Alle Bilder in der Mediathek haben einen Alt-Text.', 'mediabees-all-in-one' ) );
		}
		/* translators: %d: Anzahl */
		return self::warn( sprintf( _n( '%d Bild in der Mediathek hat keinen Alt-Text.', '%d Bilder in der Mediathek haben keinen Alt-Text.', $missing, 'mediabees-all-in-one' ), $missing ), $url, __( 'Zur Mediathek', 'mediabees-all-in-one' ) );
	}

	/**
	 * SEO-Daten der veröffentlichten Seiten: Wie vielen fehlen Beschreibung oder Fokus-Keyword?
	 * Nicht mitgezählt: Seiten auf „noindex“ sowie Impressum und Datenschutzerklärung.
	 *
	 * @return array{pages:int, missing:int, no_desc:int, no_keyword:int}
	 */
	public static function seo_data_counts(): array {
		global $wpdb;
		$privacy = (int) get_option( 'wp_page_for_privacy_policy', 0 );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Eine Abfrage beim Öffnen von Übersicht oder Checkliste.
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT p.ID,
					( SELECT COUNT(*) FROM {$wpdb->postmeta} d WHERE d.post_id = p.ID AND d.meta_key = %s AND d.meta_value <> '' ) AS has_desc,
					( SELECT COUNT(*) FROM {$wpdb->postmeta} k WHERE k.post_id = p.ID AND k.meta_key = %s AND k.meta_value <> '' AND k.meta_value <> 'a:0:{}' ) AS has_kw
				FROM {$wpdb->posts} p
				WHERE p.post_type = 'page' AND p.post_status = 'publish' AND p.ID <> %d
				AND p.post_name NOT LIKE %s AND p.post_name NOT LIKE %s AND p.post_name NOT LIKE %s AND p.post_name NOT LIKE %s
				AND NOT EXISTS ( SELECT 1 FROM {$wpdb->postmeta} n WHERE n.post_id = p.ID AND n.meta_key = %s AND n.meta_value <> '' AND n.meta_value <> '0' )",
				Modules\Seo\Meta::DESCRIPTION,
				Modules\Seo\Meta::KEYWORDS,
				$privacy,
				'%impressum%',
				'%imprint%',
				'%datenschutz%',
				'%privacy%',
				Modules\Seo\Meta::NOINDEX
			),
			ARRAY_A
		);
		$out = array(
			'pages'      => 0,
			'missing'    => 0,
			'no_desc'    => 0,
			'no_keyword' => 0,
		);
		foreach ( (array) $rows as $row ) {
			$desc = (int) $row['has_desc'] > 0;
			$kw   = (int) $row['has_kw'] > 0;
			++$out['pages'];
			$out['no_desc']    += $desc ? 0 : 1;
			$out['no_keyword'] += $kw ? 0 : 1;
			$out['missing']    += ( $desc && $kw ) ? 0 : 1;
		}
		return $out;
	}

	/**
	 * SEO-Daten (Beschreibung, Fokus-Keyword) für alle Seiten eingetragen?
	 */
	private static function check_seodata(): array {
		$url = self::module_url( 'seo' );
		if ( ! self::module_on( 'seo' ) || ! class_exists( Modules\Seo\Meta::class ) ) {
			return self::warn( __( 'Das SEO-Modul ist aus.', 'mediabees-all-in-one' ), $url, __( 'SEO einrichten', 'mediabees-all-in-one' ) );
		}
		$c = self::seo_data_counts();
		if ( $c['pages'] < 1 ) {
			return self::info( __( 'Noch keine veröffentlichten Seiten.', 'mediabees-all-in-one' ) );
		}
		if ( 0 === $c['missing'] ) {
			/* translators: %d: Anzahl Seiten */
			return self::ok( sprintf( _n( 'Die Seite hat eine Beschreibung und ein Fokus-Keyword.', 'Alle %d Seiten haben eine Beschreibung und ein Fokus-Keyword.', $c['pages'], 'mediabees-all-in-one' ), $c['pages'] ), Modules\Seo\Overview_Page::url( array( 'type' => 'page' ) ), __( 'SEO-Übersicht', 'mediabees-all-in-one' ) );
		}
		$parts = array();
		if ( $c['no_desc'] > 0 ) {
			/* translators: %d: Anzahl */
			$parts[] = sprintf( _n( '%d ohne Beschreibung', '%d ohne Beschreibung', $c['no_desc'], 'mediabees-all-in-one' ), $c['no_desc'] );
		}
		if ( $c['no_keyword'] > 0 ) {
			/* translators: %d: Anzahl */
			$parts[] = sprintf( _n( '%d ohne Fokus-Keyword', '%d ohne Fokus-Keyword', $c['no_keyword'], 'mediabees-all-in-one' ), $c['no_keyword'] );
		}
		/* translators: 1: Seiten mit Lücken, 2: Seiten gesamt, 3: Aufschlüsselung */
		$text = sprintf( __( '%1$d von %2$d Seiten unvollständig (%3$s).', 'mediabees-all-in-one' ), $c['missing'], $c['pages'], implode( ', ', $parts ) );
		return self::warn( $text, Modules\Seo\Overview_Page::url( array( 'type' => 'page', 'show' => 'no_seo' ) ), __( 'In der SEO-Übersicht ergänzen', 'mediabees-all-in-one' ) );
	}

	/**
	 * llms.txt an?
	 */
	private static function check_llms(): array {
		$url = self::module_url( 'seo' );
		if ( ! self::module_on( 'seo' ) || ! class_exists( Modules\Seo\Seo_Module::class ) ) {
			return self::warn( __( 'Das SEO-Modul ist aus.', 'mediabees-all-in-one' ), $url, __( 'SEO einrichten', 'mediabees-all-in-one' ) );
		}
		$settings = Modules\Seo\Seo_Module::settings();
		if ( empty( $settings['llms_enabled'] ) ) {
			return self::warn( __( 'Die llms.txt ist im SEO-Modul ausgeschaltet.', 'mediabees-all-in-one' ), $url, __( 'SEO-Einstellungen', 'mediabees-all-in-one' ) );
		}
		return self::ok( __( 'Die llms.txt ist eingeschaltet.', 'mediabees-all-in-one' ), Modules\Seo\Llms_Txt::url( 'index' ), __( 'Ansehen', 'mediabees-all-in-one' ) );
	}
}
