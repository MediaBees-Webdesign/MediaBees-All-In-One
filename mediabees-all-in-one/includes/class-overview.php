<?php
/**
 * Seite „Übersicht“: Zustand der Website auf einen Blick – Ergebnisse aus Link-Prüfung,
 * Semantik, Sicherheit, Backup, Medien-Prüfung und den automatischen Prüfungen der
 * Go-Live-Checkliste.
 *
 * @package MediaBees\AIO
 */

namespace MediaBees\AIO;

use MediaBees\AIO\Modules\Enhancements\Dashboard_Card;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Übersicht.
 */
final class Overview {

	/**
	 * Aktion „Neu prüfen“.
	 */
	public const REFRESH_ACTION = 'mbaio_overview_refresh';

	/**
	 * Zwischenspeicher der Problemzahl (rote Zahl in der Leiste).
	 */
	public const PROBLEMS_CACHE = 'mbaio_ov_problems';

	/**
	 * Zeilen, die rot („Problem“) werden können – nur sie zählen für die Leiste.
	 */
	private const CRITICAL = array( 'noindex', 'linkcheck', 'robots', 'imprint', 'privacy', 'backup', 'php', 'debug', 'ssl' );

	/**
	 * Hooks registrieren.
	 */
	public static function register(): void {
		add_action( 'admin_post_' . self::REFRESH_ACTION, array( self::class, 'handle_refresh' ) );
		Debug_Info::register();
	}

	/**
	 * Gruppen in Reihenfolge: ID => [ Überschrift, Dashicon, Zeilen ].
	 *
	 * @return array<string, array{0:string, 1:string, 2:string[]}>
	 */
	public static function groups(): array {
		return array(
			'seo'      => array( __( 'SEO & Inhalte', 'mediabees-all-in-one' ), 'dashicons-search', array( 'noindex', 'error404', 'seodata', 'ogimage', 'orglogo', 'linkcheck', 'semantics', 'alt', 'media', 'robots', 'aibots', 'llms' ) ),
			'security' => array( __( 'Sicherheit & Schutz', 'mediabees-all-in-one' ), 'dashicons-shield', array( 'ssl', 'headers', 'login', 'spam', 'agency', 'backup', 'updates', 'themes', 'plugins', 'activity', 'debug' ) ),
			'tech'     => array( __( 'Recht & Technik', 'mediabees-all-in-one' ), 'dashicons-admin-tools', array( 'imprint', 'privacy', 'privacytext', 'fonts', 'licenses', 'smtp', 'connector', 'database', 'php' ) ),
		);
	}

	/* ---------------------------------------------------------------------
	 * Daten
	 * ------------------------------------------------------------------- */

	/**
	 * Alle Zeilen.
	 *
	 * @param string[]|null $only Nur diese Zeilen (null = alle).
	 * @return array<string, array{state:string, name:string, text:string, url:string, link:string}>
	 */
	public static function rows( ?array $only = null ): array {
		$ids = array();
		foreach ( self::groups() as $group ) {
			$ids = array_merge( $ids, $group[2] );
		}
		if ( null !== $only ) {
			$ids = array_values( array_intersect( $ids, $only ) );
		}
		$out = array();
		foreach ( $ids as $id ) {
			$method = 'row_' . $id;
			try {
				$out[ $id ] = self::$method();
			} catch ( \Throwable $e ) {
				$out[ $id ] = self::row( 'info', $id, __( 'Konnte nicht geprüft werden.', 'mediabees-all-in-one' ) );
			}
		}
		return $out;
	}

	/**
	 * Zählung nach Zustand.
	 *
	 * @param array<string, array<string, string>> $rows Zeilen.
	 * @return array{bad:int, warn:int, ok:int}
	 */
	public static function counts( array $rows ): array {
		$out = array(
			'bad'  => 0,
			'warn' => 0,
			'ok'   => 0,
		);
		foreach ( $rows as $row ) {
			if ( isset( $out[ $row['state'] ] ) ) {
				++$out[ $row['state'] ];
			}
		}
		return $out;
	}

	/**
	 * Zustand der Website für das Cockpit (Connector, Feld „site_state“ in /status).
	 * Gleiche Zeilen wie im Dashboard; neue Prüfungen erscheinen automatisch.
	 *
	 * @return array<string, mixed>
	 */
	public static function report(): array {
		$rows   = self::rows();
		$counts = self::counts( $rows );
		set_transient( self::PROBLEMS_CACHE, $counts['bad'], 5 * MINUTE_IN_SECONDS );
		$items = array();
		foreach ( self::groups() as $group_id => $group ) {
			foreach ( $group[2] as $id ) {
				if ( ! isset( $rows[ $id ] ) ) {
					continue;
				}
				$items[] = array(
					'id'    => $id,
					'group' => $group_id,
					'name'  => $rows[ $id ]['name'],
					'state' => $rows[ $id ]['state'],
					'text'  => $rows[ $id ]['text'],
				);
			}
		}
		$live = Go_Live::progress();
		return array(
			'version'    => 1,
			'checked_at' => gmdate( 'c' ),
			'counts'     => $counts,
			'golive'     => array(
				'done'     => (int) $live['done'],
				'total'    => (int) $live['total'],
				'complete' => (bool) $live['complete'],
			),
			'items'      => $items,
		);
	}

	/**
	 * Anzahl der Probleme für die Leiste (5 Minuten zwischengespeichert).
	 */
	public static function problem_count(): int {
		$cached = get_transient( self::PROBLEMS_CACHE );
		if ( false !== $cached && is_numeric( $cached ) ) {
			return (int) $cached;
		}
		$count = self::counts( self::rows( self::CRITICAL ) )['bad'];
		set_transient( self::PROBLEMS_CACHE, $count, 5 * MINUTE_IN_SECONDS );
		return $count;
	}

	/**
	 * Zeile bauen.
	 *
	 * @param string $state ok | warn | bad | off | info.
	 * @param string $id    Zeilen-ID (für den Namen).
	 * @param string $text  Ergebnis.
	 * @param string $url   Link.
	 * @param string $link  Linktext.
	 * @return array{state:string, name:string, text:string, url:string, link:string}
	 */
	private static function row( string $state, string $id, string $text, string $url = '', string $link = '' ): array {
		return array(
			'state' => $state,
			'name'  => self::names()[ $id ] ?? $id,
			'text'  => $text,
			'url'   => $url,
			'link'  => '' !== $link ? $link : __( 'Ansehen', 'mediabees-all-in-one' ),
		);
	}

	/**
	 * Namen der Zeilen.
	 *
	 * @return array<string, string>
	 */
	private static function names(): array {
		return array(
			'noindex'   => __( 'Sichtbar für Suchmaschinen', 'mediabees-all-in-one' ),
			'error404'  => __( '404-Seite', 'mediabees-all-in-one' ),
			'seodata'   => __( 'SEO-Daten der Seiten', 'mediabees-all-in-one' ),
			'ogimage'   => __( 'Social-Media-Standardbild', 'mediabees-all-in-one' ),
			'orglogo'   => __( 'Logo für Google', 'mediabees-all-in-one' ),
			'linkcheck' => __( 'Link-Prüfung', 'mediabees-all-in-one' ),
			'semantics' => __( 'Semantik', 'mediabees-all-in-one' ),
			'alt'       => __( 'Alt-Texte', 'mediabees-all-in-one' ),
			'media'     => __( 'Medien-Prüfung', 'mediabees-all-in-one' ),
			'robots'    => __( 'robots.txt', 'mediabees-all-in-one' ),
			'aibots'    => __( 'KI-Crawler', 'mediabees-all-in-one' ),
			'llms'      => __( 'llms.txt', 'mediabees-all-in-one' ),
			'ssl'       => __( 'SSL-Zertifikat', 'mediabees-all-in-one' ),
			'headers'   => __( 'Sicherheits-Header', 'mediabees-all-in-one' ),
			'login'     => __( 'Login-Schutz', 'mediabees-all-in-one' ),
			'spam'      => __( 'Spamschutz', 'mediabees-all-in-one' ),
			'agency'    => __( 'Agentur-Sperre', 'mediabees-all-in-one' ),
			'backup'    => __( 'Backup', 'mediabees-all-in-one' ),
			'updates'   => __( 'Updates', 'mediabees-all-in-one' ),
			'themes'    => __( 'Themes', 'mediabees-all-in-one' ),
			'plugins'   => __( 'Inaktive Plugins', 'mediabees-all-in-one' ),
			'debug'     => __( 'Debug-Modus', 'mediabees-all-in-one' ),
			'activity'  => __( 'Aktivitätsprotokoll', 'mediabees-all-in-one' ),
			'imprint'   => __( 'Impressum', 'mediabees-all-in-one' ),
			'privacy'   => __( 'Datenschutzerklärung', 'mediabees-all-in-one' ),
			'privacytext' => __( 'Datenschutzerklärung vollständig', 'mediabees-all-in-one' ),
			'fonts'     => __( 'Schriftarten', 'mediabees-all-in-one' ),
			'licenses'  => __( 'Lizenzen', 'mediabees-all-in-one' ),
			'smtp'      => __( 'E-Mail-Versand (SMTP)', 'mediabees-all-in-one' ),
			'connector' => __( 'Connector', 'mediabees-all-in-one' ),
			'database'  => __( 'Datenbank', 'mediabees-all-in-one' ),
			'php'       => __( 'PHP-Version', 'mediabees-all-in-one' ),
		);
	}

	/**
	 * Modul eingeschaltet?
	 *
	 * @param string $id Modul-ID.
	 */
	private static function on( string $id ): bool {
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
	 * Zeile „Modul ausgeschaltet“.
	 *
	 * @param string $row    Zeilen-ID.
	 * @param string $module Modul-ID.
	 */
	private static function off( string $row, string $module ): array {
		return self::row( 'off', $row, __( 'Modul ausgeschaltet', 'mediabees-all-in-one' ), self::module_url( $module ), __( 'Einschalten', 'mediabees-all-in-one' ) );
	}

	/**
	 * Ergebnis einer Prüfung der Go-Live-Checkliste als Zeile.
	 *
	 * @param string $row   Zeilen-ID.
	 * @param string $check Name der Prüfung.
	 * @param string $warn  Zustand bei „Bitte prüfen“ (warn oder bad).
	 */
	private static function from_check( string $row, string $check, string $warn = 'warn' ): array {
		$result = Go_Live_Checks::run( array( $check ) )[ $check ] ?? null;
		if ( null === $result ) {
			return self::row( 'info', $row, __( 'Konnte nicht geprüft werden.', 'mediabees-all-in-one' ) );
		}
		$state = 'warn' === $result['state'] ? $warn : $result['state'];
		return self::row( $state, $row, (string) $result['text'], (string) ( $result['url'] ?? '' ), (string) ( $result['link'] ?? '' ) );
	}

	/**
	 * Zeitpunkt lesbar: „heute, 04:10 Uhr“, „gestern, 03:12 Uhr“ oder Datum.
	 *
	 * @param int  $time      Zeitstempel.
	 * @param bool $with_time Uhrzeit anhängen.
	 */
	public static function when( int $time, bool $with_time = true ): string {
		$day   = wp_date( 'Y-m-d', $time );
		$today = current_time( 'Y-m-d' );
		if ( $day === $today ) {
			$label = __( 'heute', 'mediabees-all-in-one' );
		} elseif ( wp_date( 'Y-m-d', strtotime( $today . ' -1 day' ) ) === $day || gmdate( 'Y-m-d', strtotime( $today . ' -1 day' ) ) === $day ) {
			$label = __( 'gestern', 'mediabees-all-in-one' );
		} else {
			return (string) wp_date( 'j.n.Y', $time );
		}
		if ( ! $with_time ) {
			return $label;
		}
		/* translators: 1: heute/gestern, 2: Uhrzeit */
		return sprintf( __( '%1$s, %2$s Uhr', 'mediabees-all-in-one' ), $label, wp_date( 'H:i', $time ) );
	}

	/* ---------------------------------------------------------------------
	 * SEO & Inhalte
	 * ------------------------------------------------------------------- */

	/**
	 * Suchmaschinen erlaubt?
	 */
	private static function row_noindex(): array {
		return self::from_check( 'noindex', 'noindex', 'bad' );
	}

	/**
	 * Eigene 404-Seite (Elementor Theme Builder). Ohne Elementor Pro grau, sonst höchstens gelb.
	 */
	private static function row_error404(): array {
		$row = self::from_check( 'error404', 'error404' );
		if ( 'info' === $row['state'] ) {
			$row['state'] = 'off';
		}
		return $row;
	}

	/**
	 * SEO-Daten der Seiten.
	 */
	private static function row_seodata(): array {
		if ( ! self::on( 'seo' ) ) {
			return self::off( 'seodata', 'seo' );
		}
		return self::from_check( 'seodata', 'seodata' );
	}

	/**
	 * Social-Media-Standardbild.
	 */
	private static function row_ogimage(): array {
		if ( ! self::on( 'seo' ) ) {
			return self::off( 'ogimage', 'seo' );
		}
		return self::from_check( 'ogimage', 'ogimage' );
	}

	/**
	 * Logo für Google.
	 */
	private static function row_orglogo(): array {
		if ( ! self::on( 'seo' ) ) {
			return self::off( 'orglogo', 'seo' );
		}
		return self::from_check( 'orglogo', 'orglogo' );
	}

	/**
	 * Link-Prüfung.
	 */
	private static function row_linkcheck(): array {
		if ( ! self::on( 'link-checker' ) || ! class_exists( Modules\Link_Checker\Db::class ) ) {
			return self::off( 'linkcheck', 'link-checker' );
		}
		$url     = self::module_url( 'link-checker' );
		$summary = Modules\Link_Checker\Db::summary();
		if ( $summary['finished'] <= 0 ) {
			return self::row( 'info', 'linkcheck', __( 'Noch nicht geprüft – die erste Prüfung läuft automatisch in der Nacht.', 'mediabees-all-in-one' ), $url, __( 'Öffnen', 'mediabees-all-in-one' ) );
		}
		/* translators: %s: Zeitpunkt */
		$when  = sprintf( __( 'geprüft %s', 'mediabees-all-in-one' ), self::when( $summary['finished'] ) );
		$parts = array();
		if ( $summary['broken'] > 0 ) {
			/* translators: %d: Anzahl */
			$parts[] = sprintf( _n( '%d defekter Link', '%d defekte Links', $summary['broken'], 'mediabees-all-in-one' ), $summary['broken'] );
		}
		if ( $summary['hints'] > 0 ) {
			/* translators: %d: Anzahl */
			$parts[] = sprintf( _n( '%d Hinweis', '%d Hinweise', $summary['hints'], 'mediabees-all-in-one' ), $summary['hints'] );
		}
		if ( ! $parts ) {
			return self::row( 'ok', 'linkcheck', __( 'Keine Fehler', 'mediabees-all-in-one' ) . ' · ' . $when, $url );
		}
		return self::row( $summary['broken'] > 0 ? 'bad' : 'warn', 'linkcheck', implode( ' · ', $parts ) . ' · ' . $when, $url );
	}

	/**
	 * Semantik.
	 */
	private static function row_semantics(): array {
		if ( ! self::on( 'semantics' ) || ! class_exists( Modules\Semantics\Store::class ) ) {
			return self::off( 'semantics', 'semantics' );
		}
		$url     = self::module_url( 'semantics' );
		$summary = Modules\Semantics\Store::summary();
		if ( $summary['finished'] <= 0 ) {
			return self::row( 'info', 'semantics', __( 'Noch nicht geprüft.', 'mediabees-all-in-one' ), $url, __( 'Öffnen', 'mediabees-all-in-one' ) );
		}
		$bad = Modules\Semantics\Semantics_Module::error_count( $summary );
		if ( $bad > 0 ) {
			/* translators: %d: Anzahl */
			return self::row( 'warn', 'semantics', sprintf( _n( '%d Seite mit Fehlern in den Überschriften', '%d Seiten mit Fehlern in den Überschriften', $bad, 'mediabees-all-in-one' ), $bad ), $url );
		}
		/* translators: %d: Anzahl */
		return self::row( 'ok', 'semantics', sprintf( _n( '%d Seite geprüft, keine Fehler', '%d Seiten geprüft, keine Fehler', $summary['pages'], 'mediabees-all-in-one' ), $summary['pages'] ), $url );
	}

	/**
	 * Bilder ohne Alt-Text.
	 */
	private static function row_alt(): array {
		return self::from_check( 'alt', 'alt' );
	}

	/**
	 * Ungenutzte Medien.
	 */
	private static function row_media(): array {
		if ( ! self::on( 'media-folders' ) || ! class_exists( Modules\Media_Folders\Check_Db::class ) ) {
			return self::off( 'media', 'media-folders' );
		}
		$settings = Modules\Media_Folders\Media_Folders_Module::settings();
		if ( empty( $settings['check'] ) ) {
			return self::row( 'off', 'media', __( 'In den Medien-Einstellungen ausgeschaltet', 'mediabees-all-in-one' ), self::module_url( 'media-folders' ), __( 'Einschalten', 'mediabees-all-in-one' ) );
		}
		$url     = Modules\Media_Folders\Check_Page::url();
		$summary = Modules\Media_Folders\Check_Db::summary();
		if ( $summary['finished'] <= 0 ) {
			return self::row( 'info', 'media', __( 'Noch nicht geprüft.', 'mediabees-all-in-one' ), $url, __( 'Öffnen', 'mediabees-all-in-one' ) );
		}
		$unused = $summary['counts'][ Modules\Media_Folders\Check_Db::UNUSED ];
		if ( $unused > 0 ) {
			$bytes = $summary['bytes'][ Modules\Media_Folders\Check_Db::UNUSED ];
			/* translators: 1: Anzahl, 2: Größe */
			return self::row( 'warn', 'media', sprintf( _n( '%1$d ungenutzte Datei · %2$s', '%1$d ungenutzte Dateien · %2$s', $unused, 'mediabees-all-in-one' ), $unused, size_format( $bytes, 1 ) ), $url );
		}
		/* translators: %s: Zeitpunkt */
		return self::row( 'ok', 'media', sprintf( __( 'Keine ungenutzten Dateien · geprüft %s', 'mediabees-all-in-one' ), self::when( $summary['finished'], false ) ), $url );
	}

	/**
	 * robots.txt.
	 */
	private static function row_robots(): array {
		$row = self::from_check( 'robots', 'robots' );
		if ( 'warn' === $row['state'] && false !== strpos( $row['text'], 'Disallow: /' ) ) {
			$row['state'] = 'bad';
		}
		return $row;
	}

	/**
	 * KI-Crawler-Regeln.
	 */
	private static function row_aibots(): array {
		return self::from_check( 'aibots', 'aibots' );
	}

	/**
	 * llms.txt.
	 */
	private static function row_llms(): array {
		if ( ! self::on( 'seo' ) ) {
			return self::off( 'llms', 'seo' );
		}
		return self::from_check( 'llms', 'llms' );
	}

	/* ---------------------------------------------------------------------
	 * Sicherheit & Schutz
	 * ------------------------------------------------------------------- */

	/**
	 * Sicherheits-Header.
	 */
	private static function row_headers(): array {
		if ( ! self::on( 'security' ) ) {
			return self::off( 'headers', 'security' );
		}
		return self::from_check( 'headers', 'security' );
	}

	/**
	 * Login-Schutz.
	 */
	private static function row_login(): array {
		if ( ! self::on( 'security' ) || ! class_exists( Modules\Security\Login_Guard::class ) ) {
			return self::off( 'login', 'security' );
		}
		$url      = self::module_url( 'security' );
		$settings = Modules\Security\Security_Module::settings();
		if ( empty( $settings['login_guard'] ) || Modules\Security\Login_Guard::disabled_by_constant() ) {
			return self::row( 'warn', 'login', __( 'Im Modul „Sicherheit“ ausgeschaltet', 'mediabees-all-in-one' ), $url, __( 'Einschalten', 'mediabees-all-in-one' ) );
		}
		$tries = Modules\Security\Login_Guard::recent_attempts( 7 );
		/* translators: %d: Anzahl */
		return self::row( 'ok', 'login', sprintf( _n( '%d Anmeldeversuch blockiert · 7 Tage', '%d Anmeldeversuche blockiert · 7 Tage', $tries, 'mediabees-all-in-one' ), $tries ), $url );
	}

	/**
	 * Spamschutz.
	 */
	private static function row_spam(): array {
		if ( ! self::on( 'spam-protection' ) || ! class_exists( Modules\Spam_Protection\Spam_Protection_Module::class ) ) {
			return self::off( 'spam', 'spam-protection' );
		}
		$url = self::module_url( 'spam-protection' );
		if ( ! Modules\Spam_Protection\Guard::elementor_pro_active() ) {
			return self::row( 'info', 'spam', __( 'Elementor Pro ist nicht aktiv – keine Formulare zu schützen', 'mediabees-all-in-one' ), $url );
		}
		$spam = Modules\Spam_Protection\Spam_Protection_Module::blocked_recent( 7 );
		/* translators: %d: Anzahl */
		return self::row( 'ok', 'spam', sprintf( _n( '%d Spam-Nachricht abgefangen · 7 Tage', '%d Spam-Nachrichten abgefangen · 7 Tage', $spam, 'mediabees-all-in-one' ), $spam ), $url );
	}

	/**
	 * Agentur-Sperre.
	 */
	private static function row_agency(): array {
		$url = Admin_Dashboard::page_url( Admin_Dashboard::SETTINGS_SLUG );
		switch ( Agency_Lock::state() ) {
			case 'active':
				return self::row( 'ok', 'agency', __( 'Aktiv – nur MediaBees-Konten können das Plugin einstellen', 'mediabees-all-in-one' ), $url, __( 'Einstellungen', 'mediabees-all-in-one' ) );
			case 'waiting':
				return self::row( 'warn', 'agency', __( 'Eingeschaltet, aber kein MediaBees-Konto gefunden', 'mediabees-all-in-one' ), $url, __( 'Einstellungen', 'mediabees-all-in-one' ) );
			case 'constant':
				return self::row( 'off', 'agency', __( 'Über die wp-config.php abgeschaltet', 'mediabees-all-in-one' ) );
			default:
				return self::row( 'off', 'agency', __( 'Ausgeschaltet', 'mediabees-all-in-one' ), $url, __( 'Einschalten', 'mediabees-all-in-one' ) );
		}
	}

	/**
	 * Backup mit WPvivid.
	 */
	private static function row_backup(): array {
		$row = self::from_check( 'backup', 'backup', 'bad' );
		if ( 'ok' !== $row['state'] && 'bad' !== $row['state'] ) {
			return $row;
		}
		if ( 'bad' === $row['state'] && false === strpos( $row['text'], 'WPvivid' ) && false === strpos( $row['text'], 'Kein automatisches' ) ) {
			// Seltener als wöchentlich oder Zeitplan hängt: nur Hinweis.
			$row['state'] = 'warn';
		}
		if ( ! class_exists( Dashboard_Card::class ) ) {
			return $row;
		}
		$last     = Dashboard_Card::last_backup();
		$schedule = Dashboard_Card::backup_schedule();
		if ( null === $last ) {
			if ( 'ok' === $row['state'] ) {
				$row['state'] = 'warn';
				$row['text']  = __( 'Zeitplan eingerichtet, aber noch kein Backup vorhanden', 'mediabees-all-in-one' );
			}
			return $row;
		}
		/* translators: %s: Zeitpunkt */
		$text = sprintf( __( 'Letztes: %s', 'mediabees-all-in-one' ), self::when( $last['time'] ) );
		if ( null !== $schedule ) {
			$text .= ' · ' . $schedule['label'];
		}
		if ( 'ok' === $row['state'] ) {
			$row['text'] = $text;
			$limit       = null !== $schedule && $schedule['interval'] > 0 ? 2 * $schedule['interval'] + DAY_IN_SECONDS : 15 * DAY_IN_SECONDS;
			if ( time() - $last['time'] > $limit ) {
				$row['state'] = 'warn';
				/* translators: %d: Tage */
				$row['text'] = sprintf( _n( 'Letztes Backup vor %d Tag – der Zeitplan läuft offenbar nicht', 'Letztes Backup vor %d Tagen – der Zeitplan läuft offenbar nicht', (int) floor( ( time() - $last['time'] ) / DAY_IN_SECONDS ), 'mediabees-all-in-one' ), (int) floor( ( time() - $last['time'] ) / DAY_IN_SECONDS ) );
			}
		}
		return $row;
	}

	/**
	 * Verfügbare Updates (WordPress, Plugins, Themes).
	 */
	private static function row_updates(): array {
		if ( ! function_exists( 'get_plugins' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}
		$url     = admin_url( 'update-core.php' );
		$names   = array();
		$plugins = get_site_transient( 'update_plugins' );
		if ( is_object( $plugins ) && ! empty( $plugins->response ) && is_array( $plugins->response ) ) {
			$all = get_plugins();
			foreach ( array_keys( $plugins->response ) as $file ) {
				// Nur installierte Plugins (veraltete Einträge im Zwischenspeicher überspringen).
				if ( isset( $all[ $file ]['Name'] ) ) {
					$names[] = (string) $all[ $file ]['Name'];
				}
			}
		}
		$themes = get_site_transient( 'update_themes' );
		if ( is_object( $themes ) && ! empty( $themes->response ) && is_array( $themes->response ) ) {
			foreach ( array_keys( $themes->response ) as $slug ) {
				$theme = wp_get_theme( (string) $slug );
				if ( $theme->exists() ) {
					$names[] = (string) $theme->get( 'Name' );
				}
			}
		}
		$core = get_site_transient( 'update_core' );
		if ( is_object( $core ) && ! empty( $core->updates ) && is_array( $core->updates ) ) {
			foreach ( $core->updates as $update ) {
				if ( is_object( $update ) && 'upgrade' === ( $update->response ?? '' ) ) {
					/* translators: %s: Versionsnummer */
					array_unshift( $names, sprintf( __( 'WordPress %s', 'mediabees-all-in-one' ), (string) ( $update->current ?? '' ) ) );
					break;
				}
			}
		}
		if ( ! $names ) {
			return self::row( 'ok', 'updates', __( 'Alles aktuell', 'mediabees-all-in-one' ), $url, __( 'Ansehen', 'mediabees-all-in-one' ) );
		}
		$list = implode( ', ', array_slice( $names, 0, 3 ) );
		if ( count( $names ) > 3 ) {
			/* translators: 1: Namen, 2: Anzahl weiterer */
			$list = sprintf( __( '%1$s und %2$d weitere', 'mediabees-all-in-one' ), $list, count( $names ) - 3 );
		}
		/* translators: 1: Anzahl, 2: Namen */
		return self::row( 'warn', 'updates', sprintf( _n( '%1$d Update verfügbar: %2$s', '%1$d Updates verfügbar: %2$s', count( $names ), 'mediabees-all-in-one' ), count( $names ), $list ), $url, __( 'Aktualisieren', 'mediabees-all-in-one' ) );
	}

	/**
	 * Unnötige Themes.
	 */
	private static function row_themes(): array {
		return self::from_check( 'themes', 'themes' );
	}

	/**
	 * Inaktive Plugins (liegen weiter auf dem Server).
	 */
	private static function row_plugins(): array {
		if ( ! function_exists( 'get_plugins' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}
		$active = (array) get_option( 'active_plugins', array() );
		if ( is_multisite() ) {
			$active = array_merge( $active, array_keys( (array) get_site_option( 'active_sitewide_plugins', array() ) ) );
		}
		$names = array();
		foreach ( get_plugins() as $file => $data ) {
			if ( ! in_array( $file, $active, true ) ) {
				$names[] = (string) ( $data['Name'] ?? $file );
			}
		}
		if ( ! $names ) {
			return self::row( 'ok', 'plugins', __( 'Keine inaktiven Plugins installiert.', 'mediabees-all-in-one' ) );
		}
		natcasesort( $names );
		$names = array_values( $names );
		$list  = implode( ', ', array_slice( $names, 0, 4 ) );
		if ( count( $names ) > 4 ) {
			/* translators: 1: Namen, 2: Anzahl weiterer */
			$list = sprintf( __( '%1$s und %2$d weitere', 'mediabees-all-in-one' ), $list, count( $names ) - 4 );
		}
		/* translators: %s: Plugin-Namen */
		$text = sprintf( __( 'Noch installiert, aber aus: %s. Nicht benötigte Plugins löschen – auch inaktiv können sie Sicherheitslücken enthalten.', 'mediabees-all-in-one' ), $list );
		return self::row( 'warn', 'plugins', $text, admin_url( 'plugins.php?plugin_status=inactive' ), __( 'Zu den Plugins', 'mediabees-all-in-one' ) );
	}

	/**
	 * Debug-Modus und debug.log.
	 */
	private static function row_debug(): array {
		if ( Debug_Info::display_on() ) {
			return self::row( 'bad', 'debug', __( 'PHP-Fehler werden Besuchern angezeigt (WP_DEBUG_DISPLAY). In der wp-config.php „WP_DEBUG_DISPLAY“ auf false setzen oder den Debug-Modus ausschalten.', 'mediabees-all-in-one' ) );
		}
		$size = Debug_Info::size();
		if ( null !== $size && Debug_Info::is_public() ) {
			/* translators: %s: Dateigröße */
			$text = sprintf( __( 'Die debug.log ist öffentlich abrufbar (%s) – darin können Serverpfade und Daten stehen. Löschen und in der wp-config.php „WP_DEBUG_LOG“ ausschalten oder auf einen Pfad außerhalb der Website legen.', 'mediabees-all-in-one' ), Debug_Info::human( $size ) );
			return self::row( 'bad', 'debug', $text, Debug_Info::delete_url(), __( 'debug.log löschen', 'mediabees-all-in-one' ) );
		}
		if ( null !== $size && $size >= Debug_Info::LARGE ) {
			/* translators: %s: Dateigröße */
			$text = sprintf( __( 'Die debug.log ist %s groß.', 'mediabees-all-in-one' ), Debug_Info::human( $size ) );
			return self::row( 'warn', 'debug', $text, Debug_Info::delete_url(), __( 'debug.log löschen', 'mediabees-all-in-one' ) );
		}
		$text = Debug_Info::debug_on()
			? __( 'Debug-Modus an, Fehler werden nur protokolliert (nicht öffentlich).', 'mediabees-all-in-one' )
			: __( 'Debug-Modus aus.', 'mediabees-all-in-one' );
		if ( null !== $size && $size > 0 ) {
			/* translators: %s: Dateigröße */
			$text .= ' ' . sprintf( __( 'debug.log: %s', 'mediabees-all-in-one' ), Debug_Info::human( $size ) );
			return self::row( 'ok', 'debug', $text, Debug_Info::delete_url(), __( 'debug.log löschen', 'mediabees-all-in-one' ) );
		}
		return self::row( 'ok', 'debug', $text );
	}

	/**
	 * SSL-Zertifikat der eigenen Domain.
	 */
	private static function row_ssl(): array {
		$info  = Ssl_Info::get();
		$date  = static fn( int $ts ): string => (string) wp_date( 'd.m.Y', $ts );
		$extra = '' !== $info['issuer'] ? ' · ' . $info['issuer'] : '';
		switch ( $info['status'] ) {
			case 'ok':
				/* translators: 1: Datum, 2: Tage */
				return self::row( 'ok', 'ssl', sprintf( _n( 'Gültig bis %1$s (noch %2$d Tag)', 'Gültig bis %1$s (noch %2$d Tage)', $info['days'], 'mediabees-all-in-one' ), $date( $info['expires'] ), $info['days'] ) . $extra );
			case 'expiring':
				/* translators: 1: Datum, 2: Tage */
				$text = sprintf( _n( 'Läuft am %1$s ab (in %2$d Tag). Meist verlängert der Hoster es automatisch – bitte prüfen.', 'Läuft am %1$s ab (in %2$d Tagen). Meist verlängert der Hoster es automatisch – bitte prüfen.', $info['days'], 'mediabees-all-in-one' ), $date( $info['expires'] ), $info['days'] );
				return self::row( 'warn', 'ssl', $text . $extra );
			case 'expired':
				/* translators: %s: Datum */
				return self::row( 'bad', 'ssl', sprintf( __( 'Abgelaufen seit %s – Besucher sehen eine Sicherheitswarnung. Beim Hoster erneuern.', 'mediabees-all-in-one' ), $date( $info['expires'] ) ) . $extra );
			case 'invalid':
				return self::row( 'bad', 'ssl', __( 'Ungültig – das Zertifikat passt nicht zur Domain oder ist nicht vertrauenswürdig. Besucher sehen eine Sicherheitswarnung.', 'mediabees-all-in-one' ) . ( '' !== $info['error'] ? ' (' . $info['error'] . ')' : '' ) );
			case 'nohttps':
				return self::row( 'warn', 'ssl', __( 'Die Website läuft ohne HTTPS (Adresse beginnt mit http://).', 'mediabees-all-in-one' ), admin_url( 'options-general.php' ), __( 'Zu den Einstellungen', 'mediabees-all-in-one' ) );
			default:
				return self::row( 'info', 'ssl', __( 'Konnte nicht geprüft werden – der Server erreicht die eigene Domain nicht.', 'mediabees-all-in-one' ) );
		}
	}

	/**
	 * Aktivitätsprotokoll.
	 */
	private static function row_activity(): array {
		if ( ! self::on( 'activity-log' ) || ! class_exists( Modules\Activity_Log\Activity_Log_Module::class ) ) {
			return self::off( 'activity', 'activity-log' );
		}
		$days = (int) Modules\Activity_Log\Activity_Log_Module::settings()['retention'];
		/* translators: %d: Tage */
		return self::row( 'ok', 'activity', sprintf( _n( 'Zeichnet Änderungen auf · %d Tag', 'Zeichnet Änderungen auf · %d Tage', $days, 'mediabees-all-in-one' ), $days ), self::module_url( 'activity-log' ) );
	}

	/* ---------------------------------------------------------------------
	 * Recht & Technik
	 * ------------------------------------------------------------------- */

	/**
	 * Impressum.
	 */
	private static function row_imprint(): array {
		return self::from_check( 'imprint', 'imprint', 'bad' );
	}

	/**
	 * Datenschutzerklärung: fehlt ganz = Problem, nur nicht hinterlegt = Hinweis.
	 */
	private static function row_privacy(): array {
		$row = self::from_check( 'privacy', 'privacy' );
		if ( 'warn' === $row['state'] && admin_url( 'options-privacy.php' ) === $row['url'] && false !== strpos( $row['text'], 'Keine veröffentlichte' ) ) {
			$row['state'] = 'bad';
		}
		return $row;
	}

	/**
	 * Abschnitte der Module in der Datenschutzerklärung (Statistik, Barrierefreiheit).
	 */
	private static function row_privacytext(): array {
		$row = self::from_check( 'privacytext', 'privacysections' );
		if ( 'info' === $row['state'] && ! Go_Live_Checks::privacy_sections()['needed'] ) {
			$row['state'] = 'off';
		}
		return $row;
	}

	/**
	 * Schriftarten.
	 */
	private static function row_fonts(): array {
		return self::from_check( 'fonts', 'fonts' );
	}

	/**
	 * Lizenzen.
	 */
	private static function row_licenses(): array {
		return self::from_check( 'licenses', 'licenses' );
	}

	/**
	 * E-Mail-Versand.
	 */
	private static function row_smtp(): array {
		if ( ! self::on( 'smtp' ) ) {
			return self::off( 'smtp', 'smtp' );
		}
		$module = Plugin::instance()->registry()->get( 'smtp' );
		$badge  = $module ? Admin_Nav::badge( $module ) : null;
		if ( $badge ) {
			return self::row( 'warn', 'smtp', $badge['label'], self::module_url( 'smtp' ) );
		}
		return self::row( 'ok', 'smtp', __( 'E-Mails werden über SMTP versendet', 'mediabees-all-in-one' ), self::module_url( 'smtp' ) );
	}

	/**
	 * Connector.
	 */
	private static function row_connector(): array {
		if ( ! self::on( 'connector' ) ) {
			return self::off( 'connector', 'connector' );
		}
		$module = Plugin::instance()->registry()->get( 'connector' );
		$badge  = $module ? Admin_Nav::badge( $module ) : null;
		if ( $badge ) {
			return self::row( 'warn', 'connector', $badge['label'], self::module_url( 'connector' ) );
		}
		return self::row( 'ok', 'connector', __( 'Mit dem Cockpit verbunden', 'mediabees-all-in-one' ), self::module_url( 'connector' ) );
	}

	/**
	 * PHP-Version (Sicherheitsupdates).
	 */
	private static function row_php(): array {
		$result = Go_Live_Checks::run( array( 'php' ) )['php'] ?? null;
		if ( null === $result ) {
			return self::row( 'info', 'php', __( 'Konnte nicht geprüft werden.', 'mediabees-all-in-one' ) );
		}
		$state = ! empty( $result['severe'] ) ? 'bad' : (string) $result['state'];
		return self::row( $state, 'php', (string) $result['text'] );
	}

	/**
	 * Datenbank.
	 */
	private static function row_database(): array {
		if ( ! self::on( 'database' ) || ! class_exists( Modules\Database\Overview::class ) ) {
			return self::off( 'database', 'database' );
		}
		$text = sprintf(
			/* translators: %s: Größe */
			__( 'Größe: %s', 'mediabees-all-in-one' ),
			size_format( Modules\Database\Overview::size(), 1 )
		);
		$last = get_option( Modules\Database\Settings_Page::LAST_OPTION, array() );
		if ( is_array( $last ) && ! empty( $last['time'] ) ) {
			/* translators: %s: Zeitpunkt */
			$text .= ' · ' . sprintf( __( 'aufgeräumt %s', 'mediabees-all-in-one' ), self::when( (int) $last['time'], false ) );
		} else {
			$text .= ' · ' . __( 'noch nie aufgeräumt', 'mediabees-all-in-one' );
		}
		return self::row( 'ok', 'database', $text, self::module_url( 'database' ) );
	}

	/* ---------------------------------------------------------------------
	 * Aktion „Neu prüfen“
	 * ------------------------------------------------------------------- */

	/**
	 * Adresse von „Neu prüfen“.
	 */
	public static function refresh_url(): string {
		return wp_nonce_url( admin_url( 'admin-post.php?action=' . self::REFRESH_ACTION ), self::REFRESH_ACTION );
	}

	/**
	 * Zwischengespeicherte Ergebnisse verwerfen und zurück zur Übersicht.
	 */
	public static function handle_refresh(): void {
		if ( ! current_user_can( Admin_Dashboard::CAPABILITY ) ) {
			wp_die( esc_html__( 'Du hast keine Berechtigung für diese Seite.', 'mediabees-all-in-one' ), 403 );
		}
		check_admin_referer( self::REFRESH_ACTION );
		delete_transient( self::PROBLEMS_CACHE );
		Debug_Info::forget();
		Ssl_Info::forget();
		if ( class_exists( Modules\Security\Security_Module::class ) ) {
			delete_transient( Go_Live_Checks::header_cache_key( Modules\Security\Security_Module::settings() ) );
		}
		wp_safe_redirect( add_query_arg( 'mbaio_checked', '1', Admin_Dashboard::url() ) );
		exit;
	}

	/* ---------------------------------------------------------------------
	 * Ausgabe
	 * ------------------------------------------------------------------- */

	/**
	 * Symbol eines Zustands.
	 *
	 * @param string $state Zustand.
	 */
	private static function icon( string $state ): string {
		$map = array(
			'ok'   => '✓',
			'warn' => '!',
			'bad'  => '✕',
			'off'  => '–',
			'info' => 'i',
		);
		return $map[ $state ] ?? '';
	}

	/**
	 * Zustand für Screenreader.
	 *
	 * @param string $state Zustand.
	 */
	private static function state_label( string $state ): string {
		$map = array(
			'ok'   => __( 'In Ordnung', 'mediabees-all-in-one' ),
			'warn' => __( 'Hinweis', 'mediabees-all-in-one' ),
			'bad'  => __( 'Problem', 'mediabees-all-in-one' ),
			'off'  => __( 'Ausgeschaltet', 'mediabees-all-in-one' ),
			'info' => __( 'Info', 'mediabees-all-in-one' ),
		);
		return $map[ $state ] ?? '';
	}

	/**
	 * Seite ausgeben (Inhalt unter dem Kopf).
	 */
	public static function render(): void {
		$rows   = self::rows();
		$counts = self::counts( $rows );
		set_transient( self::PROBLEMS_CACHE, $counts['bad'], 5 * MINUTE_IN_SECONDS );
		$total = max( 1, array_sum( $counts ) );

		$todo = array();
		foreach ( array( 'bad', 'warn' ) as $state ) {
			foreach ( self::groups() as $group ) {
				foreach ( $group[2] as $id ) {
					if ( isset( $rows[ $id ] ) && $state === $rows[ $id ]['state'] ) {
						$todo[ $id ] = $rows[ $id ];
					}
				}
			}
		}

		if ( isset( $_GET['mbaio_checked'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Nur Anzeige.
			Admin_Ui::notice( 'success', __( 'Neu geprüft.', 'mediabees-all-in-one' ) );
		}
		$debuglog = isset( $_GET['mbaio_debuglog'] ) ? sanitize_key( wp_unslash( $_GET['mbaio_debuglog'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Nur Anzeige.
		if ( 'deleted' === $debuglog ) {
			Admin_Ui::notice( 'success', __( 'Die debug.log wurde gelöscht.', 'mediabees-all-in-one' ) );
		} elseif ( 'failed' === $debuglog ) {
			Admin_Ui::notice( 'error', __( 'Die debug.log konnte nicht gelöscht werden (keine Schreibrechte). Bitte per FTP löschen.', 'mediabees-all-in-one' ) );
		}
		?>
		<section class="mbaio-card mbaio-ov-state" aria-labelledby="mbaio-ov-state-title">
			<div class="mbaio-ov-sum">
				<div class="mbaio-ov-sum__main">
					<h2 class="mbaio-ov-sum__title" id="mbaio-ov-state-title"><?php esc_html_e( 'Zustand der Website', 'mediabees-all-in-one' ); ?></h2>
					<p class="mbaio-ov-sum__lead"><?php esc_html_e( 'Ergebnisse aus Link-Prüfung, Semantik, Sicherheit, Backup und den automatischen Prüfungen der Go-Live-Checkliste.', 'mediabees-all-in-one' ); ?></p>
					<div class="mbaio-ov-counts">
						<?php
						$boxes = array(
							'bad'  => _n( 'Problem beheben', 'Probleme beheben', $counts['bad'], 'mediabees-all-in-one' ),
							'warn' => _n( 'Hinweis ansehen', 'Hinweise ansehen', $counts['warn'], 'mediabees-all-in-one' ),
							'ok'   => _n( 'Punkt in Ordnung', 'Punkte in Ordnung', $counts['ok'], 'mediabees-all-in-one' ),
						);
						foreach ( $boxes as $state => $label ) :
							$link = 'ok' !== $state && $counts[ $state ] > 0;
							$tag  = $link ? 'a' : 'p';
							?>
							<<?php echo esc_html( $tag ); ?> class="mbaio-ov-count mbaio-ov-count--<?php echo esc_attr( $state ); ?><?php echo 0 === $counts[ $state ] ? ' is-zero' : ''; ?>"<?php echo $link ? ' href="#mbaio-ov-todo"' : ''; ?>>
								<strong><?php echo esc_html( number_format_i18n( $counts[ $state ] ) ); ?></strong>
								<span><?php echo esc_html( $label ); ?></span>
							</<?php echo esc_html( $tag ); ?>>
						<?php endforeach; ?>
					</div>
					<?php
					/* translators: 1: Probleme, 2: Hinweise, 3: in Ordnung */
					$aria = sprintf( __( '%1$d Probleme, %2$d Hinweise, %3$d in Ordnung', 'mediabees-all-in-one' ), $counts['bad'], $counts['warn'], $counts['ok'] );
					?>
					<div class="mbaio-ov-bar" role="img" aria-label="<?php echo esc_attr( $aria ); ?>">
						<?php foreach ( array( 'bad', 'warn', 'ok' ) as $state ) : ?>
							<?php if ( $counts[ $state ] > 0 ) : ?>
								<i class="mbaio-ov-bar__<?php echo esc_attr( $state ); ?>" style="width:<?php echo esc_attr( (string) round( $counts[ $state ] / $total * 100, 2 ) ); ?>%"></i>
							<?php endif; ?>
						<?php endforeach; ?>
					</div>
					<p class="mbaio-ov-sum__meta">
						<?php
						/* translators: %s: Zeitpunkt */
						echo esc_html( sprintf( __( 'Stand: %s', 'mediabees-all-in-one' ), self::when( time() ) ) );
						?>
						· <a href="<?php echo esc_url( self::refresh_url() ); ?>"><?php esc_html_e( 'Neu prüfen', 'mediabees-all-in-one' ); ?></a>
					</p>
				</div>
				<div class="mbaio-ov-side">
					<?php self::tile_golive(); ?>
					<?php self::tile_visitors(); ?>
					<?php self::tile_version(); ?>
				</div>
			</div>
		</section>

		<section class="mbaio-card" id="mbaio-ov-todo" aria-labelledby="mbaio-ov-todo-title">
			<h2 class="mbaio-card__title" id="mbaio-ov-todo-title"><?php esc_html_e( 'Zu erledigen', 'mediabees-all-in-one' ); ?></h2>
			<?php if ( ! $todo ) : ?>
				<p class="mbaio-ov-alldone"><span class="mbaio-ov-ico mbaio-ov-ico--ok" aria-hidden="true">✓</span><?php esc_html_e( 'Alles in Ordnung – gerade gibt es nichts zu tun.', 'mediabees-all-in-one' ); ?></p>
			<?php else : ?>
				<ul class="mbaio-ov-todo">
					<?php foreach ( $todo as $row ) : ?>
						<li class="mbaio-ov-todo__item">
							<span class="mbaio-ov-ico mbaio-ov-ico--<?php echo esc_attr( $row['state'] ); ?>" aria-hidden="true"><?php echo esc_html( self::icon( $row['state'] ) ); ?></span>
							<div class="mbaio-ov-todo__text">
								<strong><span class="screen-reader-text"><?php echo esc_html( self::state_label( $row['state'] ) ); ?>: </span><?php echo esc_html( $row['name'] ); ?></strong>
								<span><?php echo esc_html( $row['text'] ); ?></span>
							</div>
							<?php if ( '' !== $row['url'] ) : ?>
								<a class="mbaio-link" href="<?php echo esc_url( $row['url'] ); ?>"><?php echo esc_html( $row['link'] ); ?><span class="screen-reader-text">: <?php echo esc_html( $row['name'] ); ?></span> <span aria-hidden="true">→</span></a>
							<?php endif; ?>
						</li>
					<?php endforeach; ?>
				</ul>
			<?php endif; ?>
		</section>

		<section class="mbaio-card" aria-labelledby="mbaio-ov-all-title">
			<h2 class="mbaio-card__title" id="mbaio-ov-all-title"><?php esc_html_e( 'Alles im Blick', 'mediabees-all-in-one' ); ?></h2>
			<div class="mbaio-ov-groups">
				<?php foreach ( self::groups() as $key => $group ) : ?>
					<div class="mbaio-ov-group" role="group" aria-labelledby="mbaio-ov-group-<?php echo esc_attr( $key ); ?>">
						<h3 class="mbaio-ov-group__title" id="mbaio-ov-group-<?php echo esc_attr( $key ); ?>"><span class="dashicons <?php echo esc_attr( $group[1] ); ?>" aria-hidden="true"></span><?php echo esc_html( $group[0] ); ?></h3>
						<ul class="mbaio-ov-list">
							<?php foreach ( $group[2] as $id ) : ?>
								<?php
								if ( ! isset( $rows[ $id ] ) ) {
									continue;
								}
								$row = $rows[ $id ];
								?>
								<li class="mbaio-ov-item mbaio-ov-item--<?php echo esc_attr( $row['state'] ); ?>" data-row="<?php echo esc_attr( $id ); ?>">
									<span class="mbaio-ov-ico mbaio-ov-ico--<?php echo esc_attr( $row['state'] ); ?>" aria-hidden="true"><?php echo esc_html( self::icon( $row['state'] ) ); ?></span>
									<div class="mbaio-ov-item__text">
										<?php if ( '' !== $row['url'] ) : ?>
											<a class="mbaio-ov-item__name" href="<?php echo esc_url( $row['url'] ); ?>"><?php echo esc_html( $row['name'] ); ?></a>
										<?php else : ?>
											<span class="mbaio-ov-item__name"><?php echo esc_html( $row['name'] ); ?></span>
										<?php endif; ?>
										<span class="mbaio-ov-item__result"><span class="screen-reader-text"><?php echo esc_html( self::state_label( $row['state'] ) ); ?>: </span><?php echo esc_html( $row['text'] ); ?></span>
									</div>
								</li>
							<?php endforeach; ?>
						</ul>
					</div>
				<?php endforeach; ?>
			</div>
		</section>
		<?php
	}

	/**
	 * Kachel „Go-Live-Checkliste“ (bleibt auch, wenn alles erledigt ist).
	 */
	private static function tile_golive(): void {
		$live = Go_Live::progress();
		?>
		<div class="mbaio-ov-mini<?php echo $live['complete'] ? ' is-complete' : ''; ?>">
			<p class="mbaio-ov-mini__k"><span class="dashicons dashicons-yes-alt" aria-hidden="true"></span><?php esc_html_e( 'Go-Live-Checkliste', 'mediabees-all-in-one' ); ?></p>
			<p class="mbaio-ov-mini__v">
				<span>
					<?php
					if ( $live['complete'] ) {
						/* translators: %d: Anzahl */
						echo esc_html( sprintf( __( 'Alle %d Punkte erledigt', 'mediabees-all-in-one' ), $live['total'] ) );
					} else {
						/* translators: 1: erledigt, 2: gesamt */
						echo esc_html( sprintf( __( '%1$d von %2$d erledigt', 'mediabees-all-in-one' ), $live['done'], $live['total'] ) );
					}
					?>
				</span>
				<a href="<?php echo esc_url( Admin_Dashboard::page_url( Go_Live::SLUG ) ); ?>"><?php esc_html_e( 'Öffnen', 'mediabees-all-in-one' ); ?><span class="screen-reader-text">: <?php esc_html_e( 'Go-Live-Checkliste', 'mediabees-all-in-one' ); ?></span> <span aria-hidden="true">→</span></a>
			</p>
			<div class="mbaio-ov-prog" aria-hidden="true"><i style="width:<?php echo esc_attr( (string) $live['percent'] ); ?>%"></i></div>
		</div>
		<?php
	}

	/**
	 * Kachel „Besucher · 7 Tage“.
	 */
	private static function tile_visitors(): void {
		$url = Plugin::instance()->registry()->get( 'statistics' ) ? self::module_url( 'statistics' ) : '';
		?>
		<div class="mbaio-ov-mini">
			<p class="mbaio-ov-mini__k"><span class="dashicons dashicons-chart-bar" aria-hidden="true"></span><?php esc_html_e( 'Besucher · 7 Tage', 'mediabees-all-in-one' ); ?></p>
			<?php if ( ! self::on( 'statistics' ) || ! class_exists( Modules\Statistics\Db::class ) ) : ?>
				<p class="mbaio-ov-mini__v"><span class="mbaio-ov-mini__muted"><?php esc_html_e( 'Statistik ist ausgeschaltet', 'mediabees-all-in-one' ); ?></span>
					<?php if ( '' !== $url ) : ?>
						<a href="<?php echo esc_url( $url ); ?>"><?php esc_html_e( 'Einschalten', 'mediabees-all-in-one' ); ?> <span aria-hidden="true">→</span></a>
					<?php endif; ?>
				</p>
			<?php else : ?>
				<?php
				Modules\Statistics\Db::maybe_install();
				$today = current_time( 'Y-m-d' );
				$from  = Modules\Statistics\Report::shift( $today, -6 );
				$week  = Modules\Statistics\Db::totals( $from, $today )['visitors'];
				$prev  = Modules\Statistics\Db::totals( Modules\Statistics\Report::shift( $today, -13 ), Modules\Statistics\Report::shift( $today, -7 ) )['visitors'];
				$daily = Modules\Statistics\Db::daily( $from, $today );
				$max   = 1;
				foreach ( $daily as $v ) {
					$max = max( $max, (int) $v['visitors'] );
				}
				$link = current_user_can( Modules\Statistics\Stats_Page::CAPABILITY ) ? Modules\Statistics\Stats_Page::url() : $url;
				?>
				<p class="mbaio-ov-mini__v">
					<a class="mbaio-ov-mini__num" href="<?php echo esc_url( $link ); ?>"><?php echo esc_html( number_format_i18n( $week ) ); ?><span class="screen-reader-text"> <?php esc_html_e( 'Besucher in den letzten 7 Tagen – zur Statistik', 'mediabees-all-in-one' ); ?></span></a>
					<?php if ( $prev > 0 ) : ?>
						<?php $change = (int) round( ( $week - $prev ) / $prev * 100 ); ?>
						<span class="mbaio-ov-mini__trend<?php echo $change < 0 ? ' is-down' : ''; ?>">
							<?php
							/* translators: %s: Veränderung in Prozent, z. B. „+12“ */
							echo esc_html( sprintf( __( '%s %% zur Vorwoche', 'mediabees-all-in-one' ), ( $change > 0 ? '+' : ( $change < 0 ? '−' : '±' ) ) . number_format_i18n( abs( $change ) ) ) );
							?>
						</span>
					<?php endif; ?>
				</p>
				<div class="mbaio-ov-spark" role="img" aria-label="<?php esc_attr_e( 'Besucher pro Tag, letzte 7 Tage', 'mediabees-all-in-one' ); ?>">
					<?php foreach ( $daily as $day => $v ) : ?>
						<?php $pct = $v['visitors'] > 0 ? max( 6, (int) round( (int) $v['visitors'] / $max * 100 ) ) : 3; ?>
						<i style="height:<?php echo (int) $pct; ?>%" title="<?php echo esc_attr( Modules\Statistics\Report::format_day( (string) $day, 'D, j.n.' ) . ': ' . number_format_i18n( (int) $v['visitors'] ) ); ?>"></i>
					<?php endforeach; ?>
				</div>
			<?php endif; ?>
		</div>
		<?php
	}

	/**
	 * Kachel „MB All-In-One“: Version und Update.
	 */
	private static function tile_version(): void {
		$release = Update_Checker::cached();
		$update  = is_array( $release ) && Update_Checker::has_update( $release );
		?>
		<div class="mbaio-ov-mini">
			<p class="mbaio-ov-mini__k"><span class="dashicons dashicons-update" aria-hidden="true"></span><?php esc_html_e( 'MB All-In-One', 'mediabees-all-in-one' ); ?></p>
			<p class="mbaio-ov-mini__v">
				<span>
					<?php
					/* translators: %s: Version */
					echo esc_html( sprintf( __( 'Version %s', 'mediabees-all-in-one' ), MBAIO_VERSION ) );
					?>
				</span>
				<?php if ( $update ) : ?>
					<a class="mbaio-ov-mini__update" href="<?php echo esc_url( admin_url( 'plugins.php' ) ); ?>">
						<?php
						/* translators: %s: Version */
						echo esc_html( sprintf( __( '%s verfügbar', 'mediabees-all-in-one' ), (string) $release['version'] ) );
						?>
						<span aria-hidden="true">→</span>
					</a>
				<?php elseif ( is_array( $release ) && ! empty( $release['ok'] ) ) : ?>
					<span class="mbaio-ov-mini__good"><?php esc_html_e( 'aktuell', 'mediabees-all-in-one' ); ?></span>
				<?php endif; ?>
			</p>
		</div>
		<?php
	}
}
