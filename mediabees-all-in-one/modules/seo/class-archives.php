<?php
/**
 * Archive und Sonderseiten: Kategorien, Schlagwörter, Datums- und Autorenarchive,
 * Anhangseiten sowie Elementor-Vorlagen und -Landingpages in Google zeigen oder nicht.
 *
 * Ausgeschaltete Bereiche bekommen „noindex“ und fliegen aus der WordPress-Sitemap.
 * Autorenarchive lassen sich ganz abschalten (404), Anhangseiten auf die Datei umleiten.
 *
 * @package MediaBees\AIO
 */

namespace MediaBees\AIO\Modules\Seo;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Archive und Sonderseiten.
 */
final class Archives {

	/**
	 * Modi für Autorenarchive.
	 */
	public const AUTHOR_MODES = array( 'index', 'noindex', 'off' );

	/**
	 * Modi für Anhangseiten.
	 */
	public const ATTACHMENT_MODES = array( 'redirect', 'noindex', 'index' );

	/**
	 * Inhaltstypen der Elementor-Bibliothek (Header, Footer, Popups, Abschnitte, schwebende Buttons).
	 */
	public const TEMPLATE_TYPES = array( 'elementor_library', 'e-floating-buttons' );

	/**
	 * Inhaltstyp der Elementor-Landingpages.
	 */
	public const LANDING_TYPE = 'e-landing-page';

	/**
	 * Standardwerte. Der Hauptschalter ist aus (WordPress-Standard); die übrigen Werte sind
	 * die Empfehlung, die beim Einschalten gilt.
	 *
	 * @return array<string, bool|string>
	 */
	public static function defaults(): array {
		return array(
			'enabled'    => false,
			'category'   => true,
			'post_tag'   => false,
			'date'       => false,
			'author'     => 'noindex',
			'attachment' => 'redirect',
			'templates'  => false,
			'landing'    => true,
		);
	}

	/**
	 * Bereinigt die Einstellungen. Fehlt der Block ganz (ältere Version, Import), gelten die
	 * Standardwerte; fehlt nur ein Schalter (Formular), ist er aus.
	 *
	 * @param mixed $value Rohwert.
	 * @return array<string, bool|string>
	 */
	public static function sanitize( $value ): array {
		if ( ! is_array( $value ) ) {
			return self::defaults();
		}
		$defaults   = self::defaults();
		$author     = isset( $value['author'] ) && is_string( $value['author'] ) ? $value['author'] : '';
		$attachment = isset( $value['attachment'] ) && is_string( $value['attachment'] ) ? $value['attachment'] : '';
		return array(
			'enabled'    => ! empty( $value['enabled'] ),
			'category'   => ! empty( $value['category'] ),
			'post_tag'   => ! empty( $value['post_tag'] ),
			'date'       => ! empty( $value['date'] ),
			'author'     => in_array( $author, self::AUTHOR_MODES, true ) ? $author : $defaults['author'],
			'attachment' => in_array( $attachment, self::ATTACHMENT_MODES, true ) ? $attachment : $defaults['attachment'],
			'templates'  => ! empty( $value['templates'] ),
			'landing'    => ! empty( $value['landing'] ),
		);
	}

	/**
	 * Hooks registrieren.
	 */
	public function register(): void {
		add_filter( 'wp_robots', array( $this, 'filter_robots' ), 21 );
		add_filter( 'wp_sitemaps_taxonomies', array( $this, 'filter_sitemap_taxonomies' ), 20 );
		add_filter( 'wp_sitemaps_post_types', array( $this, 'filter_sitemap_post_types' ), 20 );
		add_filter( 'wp_sitemaps_add_provider', array( $this, 'filter_sitemap_provider' ), 20, 2 );
		// Nach den eigenen Weiterleitungen (Priorität 1), vor redirect_canonical (10).
		add_action( 'template_redirect', array( $this, 'template_redirect' ), 5 );
	}

	/**
	 * Aktuelle Einstellungen, wenn die Steuerung aktiv ist (sonst null).
	 *
	 * @return array<string, bool|string>|null
	 */
	private static function active_settings(): ?array {
		if ( Conflict_Detector::has_conflict() ) {
			return null;
		}
		$settings = Seo_Module::settings()['archives'];
		return $settings['enabled'] ? $settings : null;
	}

	/**
	 * Soll die aktuelle Seite nicht in Google erscheinen?
	 *
	 * @param array<string, bool|string> $s Einstellungen.
	 */
	private static function is_hidden_view( array $s ): bool {
		if ( is_category() ) {
			return ! $s['category'];
		}
		if ( is_tag() ) {
			return ! $s['post_tag'];
		}
		if ( is_date() ) {
			return ! $s['date'];
		}
		if ( is_author() ) {
			return 'index' !== $s['author'];
		}
		if ( is_attachment() ) {
			return 'index' !== $s['attachment'];
		}
		if ( is_singular( self::TEMPLATE_TYPES ) ) {
			return ! $s['templates'];
		}
		if ( is_singular( self::LANDING_TYPE ) ) {
			return ! $s['landing'];
		}
		return false;
	}

	/**
	 * noindex für ausgeschaltete Bereiche.
	 *
	 * @param array<string, bool|string> $robots Robots-Anweisungen.
	 * @return array<string, bool|string>
	 */
	public function filter_robots( $robots ) {
		$s = self::active_settings();
		if ( null === $s || ! is_array( $robots ) || ! self::is_hidden_view( $s ) ) {
			return $robots;
		}
		$robots['noindex'] = true;
		unset( $robots['max-image-preview'] );
		return $robots;
	}

	/**
	 * Ausgeschaltete Taxonomien aus der Sitemap.
	 *
	 * @param array<string, \WP_Taxonomy> $taxonomies Taxonomien.
	 * @return array<string, \WP_Taxonomy>
	 */
	public function filter_sitemap_taxonomies( $taxonomies ) {
		$s = self::active_settings();
		if ( null === $s || ! is_array( $taxonomies ) ) {
			return $taxonomies;
		}
		foreach ( array( 'category', 'post_tag' ) as $taxonomy ) {
			if ( ! $s[ $taxonomy ] ) {
				unset( $taxonomies[ $taxonomy ] );
			}
		}
		return $taxonomies;
	}

	/**
	 * Ausgeschaltete Elementor-Inhaltstypen aus der Sitemap.
	 *
	 * @param array<string, \WP_Post_Type> $post_types Inhaltstypen.
	 * @return array<string, \WP_Post_Type>
	 */
	public function filter_sitemap_post_types( $post_types ) {
		$s = self::active_settings();
		if ( null === $s || ! is_array( $post_types ) ) {
			return $post_types;
		}
		$remove = $s['templates'] ? array() : self::TEMPLATE_TYPES;
		if ( ! $s['landing'] ) {
			$remove[] = self::LANDING_TYPE;
		}
		foreach ( $remove as $type ) {
			unset( $post_types[ $type ] );
		}
		if ( 'index' === $s['attachment'] ) {
			return $post_types;
		}
		unset( $post_types['attachment'] );
		return $post_types;
	}

	/**
	 * Autoren-Sitemap nur, wenn Autorenarchive in Google erscheinen sollen.
	 *
	 * @param mixed  $provider Anbieter.
	 * @param string $name     Name.
	 * @return mixed
	 */
	public function filter_sitemap_provider( $provider, $name ) {
		if ( 'users' !== $name ) {
			return $provider;
		}
		$s = self::active_settings();
		return ( null !== $s && 'index' !== $s['author'] ) ? false : $provider;
	}

	/**
	 * Autorenarchive abschalten (404) bzw. Anhangseiten auf die Datei umleiten.
	 */
	public function template_redirect(): void {
		$s = self::active_settings();
		if ( null === $s ) {
			return;
		}

		if ( 'off' === $s['author'] && is_author() ) {
			global $wp_query;
			$wp_query->set_404();
			status_header( 404 );
			nocache_headers();
			// Sonst leitet WordPress „?author=1“ auf /author/benutzername/ weiter (verrät den Namen).
			remove_action( 'template_redirect', 'redirect_canonical' );
			return;
		}

		if ( 'redirect' === $s['attachment'] && is_attachment() ) {
			$id  = (int) get_queried_object_id();
			$url = $id > 0 ? wp_get_attachment_url( $id ) : false;
			if ( is_string( $url ) && '' !== $url ) {
				// Die Adresse stammt von WordPress selbst (Mediathek, ggf. CDN).
				wp_redirect( $url, 301, 'MB All-In-One' ); // phpcs:ignore WordPress.Security.SafeRedirect.wp_redirect_wp_redirect
				exit;
			}
		}
	}
}
