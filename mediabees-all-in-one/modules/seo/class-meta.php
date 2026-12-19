<?php
/**
 * SEO-Metadaten pro Beitrag: Schlüssel, Bereinigung, Lesen/Schreiben, effektive Werte.
 *
 * @package MediaBees\AIO
 */

namespace MediaBees\AIO\Modules\Seo;

use WP_Post;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Metadaten-Verwaltung.
 *
 * Alle Schlüssel beginnen mit Unterstrich und sind damit „geschützt“
 * (nicht im Feld „Benutzerdefinierte Felder“ sichtbar oder bearbeitbar).
 */
final class Meta {

	public const TITLE        = '_mbaio_seo_title';
	public const DESCRIPTION  = '_mbaio_seo_description';
	public const KEYWORDS     = '_mbaio_seo_keywords';
	public const MAIN_KEYWORD = '_mbaio_seo_main_keyword';
	public const CANONICAL    = '_mbaio_seo_canonical';
	public const NOINDEX      = '_mbaio_seo_noindex';
	public const NOFOLLOW     = '_mbaio_seo_nofollow';
	public const LLMS_EXCLUDE = '_mbaio_seo_llms_exclude';
	public const OG_TITLE     = '_mbaio_seo_og_title';
	public const OG_DESC      = '_mbaio_seo_og_description';
	public const OG_IMAGE     = '_mbaio_seo_og_image';
	public const ANALYSIS     = '_mbaio_seo_analysis';
	public const SCORE        = '_mbaio_seo_score';

	public const MAX_KEYWORDS       = 5;
	public const MAX_KEYWORD_LENGTH = 100;
	public const MAX_TITLE_LENGTH   = 200;
	public const MAX_DESC_LENGTH    = 400;

	/**
	 * Öffentliche Inhaltstypen, die keine SEO-Angaben bekommen (Medien, Elementor-Vorlagen).
	 */
	public const EXCLUDED_TYPES = array( 'attachment', 'elementor_library', 'e-floating-buttons' );

	/**
	 * Unterstützte Inhaltstypen: Seiten, Beiträge und alle weiteren öffentlichen Inhaltstypen mit
	 * Bearbeitungsoberfläche (seit 1.73.0, z. B. aus ACF, CPT UI oder WooCommerce-Produkte).
	 * Erst ab „init“ vollständig – vorher sind eigene Inhaltstypen noch nicht registriert.
	 *
	 * @return string[]
	 */
	public static function post_types(): array {
		$types = array( 'page', 'post' );
		if ( function_exists( 'get_post_types' ) ) {
			foreach ( get_post_types(
				array(
					'public'  => true,
					'show_ui' => true,
				),
				'names'
			) as $type ) {
				if ( ! in_array( $type, $types, true ) && ! in_array( $type, self::EXCLUDED_TYPES, true ) ) {
					$types[] = (string) $type;
				}
			}
		}
		$types = (array) apply_filters( 'mbaio_seo_post_types', $types );
		return array_values( array_unique( array_filter( array_map( 'strval', $types ) ) ) );
	}

	/**
	 * Beschriftung eines Inhaltstyps (Mehrzahl, z. B. „Seiten“, „Referenzen“).
	 *
	 * @param string $post_type Inhaltstyp.
	 */
	public static function type_label( string $post_type ): string {
		if ( 'page' === $post_type ) {
			return __( 'Seiten', 'mediabees-all-in-one' );
		}
		if ( 'post' === $post_type ) {
			return __( 'Beiträge', 'mediabees-all-in-one' );
		}
		$object = get_post_type_object( $post_type );
		return $object ? (string) $object->labels->name : $post_type;
	}

	/**
	 * Alle unterstützten Inhaltstypen mit Beschriftung.
	 *
	 * @return array<string, string>
	 */
	public static function type_labels(): array {
		$labels = array();
		foreach ( self::post_types() as $type ) {
			$labels[ $type ] = self::type_label( $type );
		}
		return $labels;
	}

	/**
	 * Ist der Inhaltstyp unterstützt?
	 *
	 * @param string $post_type Inhaltstyp.
	 */
	public static function is_supported_type( string $post_type ): bool {
		return in_array( $post_type, self::post_types(), true );
	}

	/**
	 * Alle Schlüssel (für die Deinstallation).
	 *
	 * @return string[]
	 */
	public static function all_keys(): array {
		return array(
			self::TITLE,
			self::DESCRIPTION,
			self::KEYWORDS,
			self::MAIN_KEYWORD,
			self::CANONICAL,
			self::NOINDEX,
			self::NOFOLLOW,
			self::LLMS_EXCLUDE,
			self::OG_TITLE,
			self::OG_DESC,
			self::OG_IMAGE,
			self::ANALYSIS,
			self::SCORE,
		);
	}

	/**
	 * Registriert die bearbeitbaren Felder bei WordPress (zusätzliche Bereinigung + Rechteprüfung
	 * für jeden Schreibweg, nicht über die REST-API sichtbar).
	 */
	public static function register(): void {
		$fields = array(
			self::TITLE        => array( 'string', array( self::class, 'sanitize_title' ) ),
			self::DESCRIPTION  => array( 'string', array( self::class, 'sanitize_description' ) ),
			self::KEYWORDS     => array( 'array', array( self::class, 'sanitize_keywords' ) ),
			self::CANONICAL    => array( 'string', array( self::class, 'sanitize_canonical' ) ),
			self::NOINDEX      => array( 'string', array( self::class, 'sanitize_flag' ) ),
			self::NOFOLLOW     => array( 'string', array( self::class, 'sanitize_flag' ) ),
			self::LLMS_EXCLUDE => array( 'string', array( self::class, 'sanitize_flag' ) ),
			self::OG_TITLE     => array( 'string', array( self::class, 'sanitize_title' ) ),
			self::OG_DESC      => array( 'string', array( self::class, 'sanitize_description' ) ),
			self::OG_IMAGE     => array( 'integer', array( self::class, 'sanitize_image' ) ),
		);

		foreach ( self::post_types() as $post_type ) {
			foreach ( $fields as $key => $config ) {
				register_post_meta(
					$post_type,
					$key,
					array(
						'type'              => $config[0],
						'single'            => true,
						'show_in_rest'      => false,
						'sanitize_callback' => $config[1],
						'auth_callback'     => array( self::class, 'can_edit' ),
					)
				);
			}
		}
	}

	/**
	 * Berechtigungsprüfung für registrierte Felder.
	 *
	 * @param bool   $allowed  Bisheriger Wert.
	 * @param string $meta_key Schlüssel.
	 * @param int    $post_id  Beitrags-ID.
	 * @param int    $user_id  Benutzer-ID.
	 */
	public static function can_edit( $allowed, $meta_key = '', $post_id = 0, $user_id = 0 ): bool {
		return user_can( (int) $user_id, 'edit_post', (int) $post_id );
	}

	/* ---------------------------------------------------------------------
	 * Bereinigung
	 * ------------------------------------------------------------------- */

	/**
	 * SEO-Titel bereinigen.
	 *
	 * @param mixed $value Rohwert.
	 */
	public static function sanitize_title( $value ): string {
		if ( ! is_scalar( $value ) ) {
			return '';
		}
		return mb_substr( trim( sanitize_text_field( (string) $value ) ), 0, self::MAX_TITLE_LENGTH );
	}

	/**
	 * Meta-Description bereinigen (eine Zeile).
	 *
	 * @param mixed $value Rohwert.
	 */
	public static function sanitize_description( $value ): string {
		if ( ! is_scalar( $value ) ) {
			return '';
		}
		$value = sanitize_textarea_field( (string) $value );
		$value = preg_replace( '/\s+/u', ' ', $value ) ?? '';
		return mb_substr( trim( $value ), 0, self::MAX_DESC_LENGTH );
	}

	/**
	 * Fokus-Keywords bereinigen: max. 5, ohne Duplikate (Groß-/Kleinschreibung egal).
	 *
	 * @param mixed $value Rohwert.
	 * @return string[]
	 */
	public static function sanitize_keywords( $value ): array {
		if ( ! is_array( $value ) ) {
			return array();
		}
		$keywords = array();
		foreach ( $value as $keyword ) {
			if ( ! is_scalar( $keyword ) ) {
				continue;
			}
			$keyword = trim( sanitize_text_field( (string) $keyword ) );
			$keyword = mb_substr( $keyword, 0, self::MAX_KEYWORD_LENGTH );
			if ( '' === $keyword ) {
				continue;
			}
			$key = mb_strtolower( $keyword, 'UTF-8' );
			if ( ! isset( $keywords[ $key ] ) ) {
				$keywords[ $key ] = $keyword;
			}
			if ( count( $keywords ) >= self::MAX_KEYWORDS ) {
				break;
			}
		}
		return array_values( $keywords );
	}

	/**
	 * Canonical-URL bereinigen: nur absolute http(s)-URLs.
	 *
	 * @param mixed $value Rohwert.
	 */
	public static function sanitize_canonical( $value ): string {
		if ( ! is_scalar( $value ) ) {
			return '';
		}
		$url = esc_url_raw( trim( (string) $value ), array( 'http', 'https' ) );
		if ( '' === $url ) {
			return '';
		}
		$parts = wp_parse_url( $url );
		if ( empty( $parts['scheme'] ) || empty( $parts['host'] ) ) {
			return '';
		}
		return $url;
	}

	/**
	 * Bild aus der Mediathek: nur IDs vorhandener Bild-Anhänge.
	 *
	 * @param mixed $value Rohwert.
	 */
	public static function sanitize_image( $value ): int {
		if ( ! is_scalar( $value ) || ! preg_match( '/^\d{1,19}$/', trim( (string) $value ) ) ) {
			return 0;
		}
		$id = absint( $value );
		return $id > 0 && wp_attachment_is_image( $id ) ? $id : 0;
	}

	/**
	 * Ja/Nein-Feld bereinigen.
	 *
	 * @param mixed $value Rohwert.
	 */
	public static function sanitize_flag( $value ): string {
		return empty( $value ) ? '' : '1';
	}

	/* ---------------------------------------------------------------------
	 * Lesen
	 * ------------------------------------------------------------------- */

	/**
	 * Gespeicherter SEO-Titel.
	 *
	 * @param int $post_id Beitrags-ID.
	 */
	public static function get_title( int $post_id ): string {
		return self::sanitize_title( get_post_meta( $post_id, self::TITLE, true ) );
	}

	/**
	 * Gespeicherte Meta-Description.
	 *
	 * @param int $post_id Beitrags-ID.
	 */
	public static function get_description( int $post_id ): string {
		return self::sanitize_description( get_post_meta( $post_id, self::DESCRIPTION, true ) );
	}

	/**
	 * Gespeicherte Fokus-Keywords.
	 *
	 * @param int $post_id Beitrags-ID.
	 * @return string[]
	 */
	public static function get_keywords( int $post_id ): array {
		return self::sanitize_keywords( get_post_meta( $post_id, self::KEYWORDS, true ) );
	}

	/**
	 * Gespeicherte Canonical-URL.
	 *
	 * @param int $post_id Beitrags-ID.
	 */
	public static function get_canonical( int $post_id ): string {
		return self::sanitize_canonical( get_post_meta( $post_id, self::CANONICAL, true ) );
	}

	/**
	 * Eigener Social-Media-Titel.
	 *
	 * @param int $post_id Beitrags-ID.
	 */
	public static function get_og_title( int $post_id ): string {
		return self::sanitize_title( get_post_meta( $post_id, self::OG_TITLE, true ) );
	}

	/**
	 * Eigene Social-Media-Beschreibung.
	 *
	 * @param int $post_id Beitrags-ID.
	 */
	public static function get_og_description( int $post_id ): string {
		return self::sanitize_description( get_post_meta( $post_id, self::OG_DESC, true ) );
	}

	/**
	 * Eigenes Social-Media-Bild (Anhang-ID oder 0).
	 *
	 * @param int $post_id Beitrags-ID.
	 */
	public static function get_og_image( int $post_id ): int {
		return self::sanitize_image( get_post_meta( $post_id, self::OG_IMAGE, true ) );
	}

	/**
	 * Ja/Nein-Feld lesen.
	 *
	 * @param int    $post_id Beitrags-ID.
	 * @param string $key     Schlüssel.
	 */
	public static function get_flag( int $post_id, string $key ): bool {
		return '1' === self::sanitize_flag( get_post_meta( $post_id, $key, true ) );
	}

	/* ---------------------------------------------------------------------
	 * Schreiben
	 * ------------------------------------------------------------------- */

	/**
	 * Speichert die Eingaben aus der Meta-Box. Aufrufer prüft Nonce und Rechte.
	 *
	 * @param int                  $post_id Beitrags-ID.
	 * @param array<string, mixed> $input   Ungeprüfte Eingaben (bereits wp_unslash).
	 */
	public static function save_from_input( int $post_id, array $input ): void {
		$keywords = self::sanitize_keywords( $input['keywords'] ?? array() );

		self::set( $post_id, self::TITLE, self::sanitize_title( $input['title'] ?? '' ) );
		self::set( $post_id, self::DESCRIPTION, self::sanitize_description( $input['description'] ?? '' ) );
		self::set( $post_id, self::KEYWORDS, $keywords );
		self::set( $post_id, self::MAIN_KEYWORD, isset( $keywords[0] ) ? Text::normalize( $keywords[0] ) : '' );
		self::set( $post_id, self::CANONICAL, self::sanitize_canonical( $input['canonical'] ?? '' ) );
		self::set( $post_id, self::NOINDEX, self::sanitize_flag( $input['noindex'] ?? '' ) );
		self::set( $post_id, self::NOFOLLOW, self::sanitize_flag( $input['nofollow'] ?? '' ) );
		self::set( $post_id, self::LLMS_EXCLUDE, self::sanitize_flag( $input['llms_exclude'] ?? '' ) );
		self::set( $post_id, self::OG_TITLE, self::sanitize_title( $input['og_title'] ?? '' ) );
		self::set( $post_id, self::OG_DESC, self::sanitize_description( $input['og_description'] ?? '' ) );
		$image = self::sanitize_image( $input['og_image'] ?? 0 );
		self::set( $post_id, self::OG_IMAGE, $image > 0 ? $image : '' );
	}

	/**
	 * Wert speichern oder bei leerem Wert löschen (hält die Datenbank schlank).
	 *
	 * @param int    $post_id Beitrags-ID.
	 * @param string $key     Schlüssel.
	 * @param mixed  $value   Bereinigter Wert.
	 */
	public static function set( int $post_id, string $key, $value ): void {
		if ( '' === $value || array() === $value || null === $value ) {
			delete_post_meta( $post_id, $key );
			return;
		}
		// update_post_meta() entfernt Backslashes – deshalb vorher maskieren.
		update_post_meta( $post_id, $key, wp_slash( $value ) );
	}

	/* ---------------------------------------------------------------------
	 * Effektive Werte (inkl. Fallback)
	 * ------------------------------------------------------------------- */

	/**
	 * Titel-Trennzeichen aus den Einstellungen.
	 */
	public static function separator(): string {
		$settings = Seo_Module::settings();
		return (string) $settings['separator'];
	}

	/**
	 * Name der Website (ohne HTML-Entities).
	 */
	public static function site_name(): string {
		return html_entity_decode( (string) get_bloginfo( 'name' ), ENT_QUOTES | ENT_HTML5, 'UTF-8' );
	}

	/**
	 * Untertitel der Website (ohne HTML-Entities).
	 */
	public static function tagline(): string {
		return html_entity_decode( (string) get_bloginfo( 'description' ), ENT_QUOTES | ENT_HTML5, 'UTF-8' );
	}

	/**
	 * Ist der Beitrag die statische Startseite?
	 *
	 * @param WP_Post $post Beitrag.
	 */
	public static function is_front_page( WP_Post $post ): bool {
		return 'page' === get_option( 'show_on_front' ) && (int) get_option( 'page_on_front' ) === (int) $post->ID;
	}

	/**
	 * Automatischer Titel, wenn kein SEO-Titel gesetzt ist (entspricht der WordPress-Ausgabe).
	 *
	 * @param WP_Post     $post       Beitrag.
	 * @param string|null $post_title Optional abweichender Beitragstitel (ungespeichert).
	 */
	public static function fallback_title( WP_Post $post, ?string $post_title = null ): string {
		$site = self::site_name();
		$sep  = self::separator();

		if ( self::is_front_page( $post ) ) {
			$tagline = self::tagline();
			return '' !== $tagline ? $site . ' ' . $sep . ' ' . $tagline : $site;
		}

		$title = trim( wp_strip_all_tags( null !== $post_title ? $post_title : $post->post_title ) );
		return '' !== $title ? $title . ' ' . $sep . ' ' . $site : $site;
	}

	/**
	 * Effektiver Titel.
	 *
	 * @param WP_Post $post Beitrag.
	 */
	public static function effective_title( WP_Post $post ): string {
		$custom = self::get_title( $post->ID );
		return '' !== $custom ? $custom : self::fallback_title( $post );
	}

	/**
	 * Automatische Beschreibung: Auszug, sonst Anfang des Inhalts – ohne Sätze mit E-Mail-Adressen.
	 *
	 * @param WP_Post     $post    Beitrag.
	 * @param string|null $content Optional abweichender Inhalt (ungespeichert).
	 * @param string|null $excerpt Optional abweichender Auszug (ungespeichert).
	 */
	public static function fallback_description( WP_Post $post, ?string $content = null, ?string $excerpt = null ): string {
		$excerpt = null !== $excerpt ? $excerpt : $post->post_excerpt;
		$source  = '' !== trim( $excerpt ) ? $excerpt : ( null !== $content ? $content : $post->post_content );

		// Passwortgeschützte Inhalte niemals in die Beschreibung übernehmen.
		if ( '' !== (string) $post->post_password && '' === trim( $excerpt ) ) {
			return '';
		}

		$text = Text::single_line( Text::html_to_text( strip_shortcodes( $source ) ) );
		// Keine E-Mail-Adressen in der automatischen Beschreibung (Sätze damit fallen weg).
		$text = Text::without_emails( $text );
		return Text::truncate( $text, 155 );
	}

	/**
	 * Titel für die Social-Media-Vorschau: eigener Social-Titel, sonst SEO-Titel,
	 * sonst Beitragstitel (auf der Startseite der Name der Website).
	 *
	 * @param WP_Post $post Beitrag.
	 */
	public static function effective_og_title( WP_Post $post ): string {
		$own = self::get_og_title( $post->ID );
		if ( '' !== $own ) {
			return $own;
		}
		$seo = self::get_title( $post->ID );
		if ( '' !== $seo ) {
			return $seo;
		}
		if ( self::is_front_page( $post ) ) {
			return self::site_name();
		}
		$title = Text::single_line( wp_strip_all_tags( html_entity_decode( (string) $post->post_title, ENT_QUOTES | ENT_HTML5, 'UTF-8' ) ) );
		return '' !== $title ? $title : self::site_name();
	}

	/**
	 * Beschreibung für die Social-Media-Vorschau: eigene, sonst Meta-Description (inkl. Automatik).
	 *
	 * @param WP_Post $post Beitrag.
	 */
	public static function effective_og_description( WP_Post $post ): string {
		$own = self::get_og_description( $post->ID );
		if ( '' !== $own ) {
			return $own;
		}
		if ( post_password_required( $post ) && '' === self::get_description( $post->ID ) ) {
			return '';
		}
		return self::effective_description( $post );
	}

	/**
	 * Effektive Meta-Description.
	 *
	 * @param WP_Post $post Beitrag.
	 */
	public static function effective_description( WP_Post $post ): string {
		$custom = self::get_description( $post->ID );
		return '' !== $custom ? $custom : self::fallback_description( $post );
	}
}
