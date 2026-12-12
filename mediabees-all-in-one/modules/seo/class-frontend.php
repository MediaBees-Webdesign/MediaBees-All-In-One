<?php
/**
 * Ausgabe im Frontend: Titel, Meta-Description, Canonical, Robots.
 *
 * Alles läuft über offizielle WordPress-Filter. Dadurch entstehen keine doppelten
 * Tags mit dem Hello Theme und Elementor-Updates haben keinen Einfluss.
 *
 * @package MediaBees\AIO
 */

namespace MediaBees\AIO\Modules\Seo;

use WP_Post;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Frontend-Ausgabe.
 */
final class Frontend {

	/**
	 * Hooks registrieren.
	 */
	public function register(): void {
		add_filter( 'pre_get_document_title', array( $this, 'filter_title' ), 20 );
		add_filter( 'document_title_separator', array( $this, 'filter_separator' ), 20 );
		add_action( 'wp_head', array( $this, 'print_description' ), 1 );
		add_filter( 'get_canonical_url', array( $this, 'filter_canonical' ), 20, 2 );
		add_filter( 'wp_robots', array( $this, 'filter_robots' ), 20 );
		add_filter( 'wp_sitemaps_posts_query_args', array( $this, 'filter_sitemap_query' ), 20, 2 );

		// Hello Elementor gibt sonst eine eigene Meta-Description (aus dem Auszug) aus.
		add_filter( 'hello_elementor_description_meta_tag', array( $this, 'filter_theme_description' ), 20 );
	}

	/**
	 * Ist die Ausgabe aktiv (kein anderes SEO-Plugin aktiv)?
	 */
	private function active(): bool {
		return ! Conflict_Detector::has_conflict();
	}

	/**
	 * Aktueller Beitrag, wenn es eine unterstützte Einzelansicht ist.
	 */
	private function current_post(): ?WP_Post {
		if ( ! is_singular( Meta::post_types() ) ) {
			return null;
		}
		$post = get_queried_object();
		return $post instanceof WP_Post ? $post : null;
	}

	/**
	 * Eigener SEO-Titel. Ohne eigenen Titel bleibt der WordPress-Titel („Seitentitel | Seitenname“).
	 *
	 * @param string $title Bisheriger Titel.
	 */
	public function filter_title( $title ) {
		if ( ! $this->active() ) {
			return $title;
		}
		$post = $this->current_post();
		if ( ! $post ) {
			return $title;
		}
		$custom = Meta::get_title( $post->ID );
		if ( '' === $custom ) {
			return $title;
		}
		// Bei mehrseitigen Beiträgen die Seitenzahl anhängen (sonst doppelte Titel).
		$page = max( (int) get_query_var( 'page' ), (int) get_query_var( 'paged' ) );
		if ( $page > 1 ) {
			/* translators: %d: Seitenzahl */
			$custom .= ' ' . Meta::separator() . ' ' . sprintf( __( 'Seite %d', 'mediabees-all-in-one' ), $page );
		}
		// WordPress gibt diesen Wert ohne weitere Maskierung aus – daher hier escapen.
		return esc_html( $custom );
	}

	/**
	 * Trennzeichen aus den Einstellungen.
	 *
	 * @param string $separator Bisheriges Trennzeichen.
	 */
	public function filter_separator( $separator ) {
		return $this->active() ? Meta::separator() : $separator;
	}

	/**
	 * Gibt die Meta-Description aus.
	 */
	public function print_description(): void {
		if ( ! $this->active() ) {
			return;
		}

		$description = '';
		$post        = $this->current_post();

		if ( $post ) {
			if ( post_password_required( $post ) && '' === Meta::get_description( $post->ID ) ) {
				return;
			}
			$description = Meta::effective_description( $post );
		} elseif ( is_front_page() && is_home() ) {
			$description = Meta::tagline();
		}

		$description = Text::single_line( $description );
		if ( '' === $description ) {
			return;
		}

		echo '<meta name="description" content="' . esc_attr( $description ) . '" />' . "\n";
	}

	/**
	 * Eigene Canonical-URL.
	 *
	 * @param string  $canonical_url Bisherige URL.
	 * @param WP_Post $post          Beitrag.
	 */
	public function filter_canonical( $canonical_url, $post ) {
		if ( ! $this->active() || ! $post instanceof WP_Post || ! Meta::is_supported_type( $post->post_type ) ) {
			return $canonical_url;
		}
		$custom = Meta::get_canonical( $post->ID );
		return '' !== $custom ? $custom : $canonical_url;
	}

	/**
	 * noindex / nofollow pro Seite.
	 *
	 * @param array<string, bool|string> $robots Robots-Anweisungen.
	 * @return array<string, bool|string>
	 */
	public function filter_robots( $robots ) {
		if ( ! $this->active() || ! is_array( $robots ) ) {
			return $robots;
		}
		$post = $this->current_post();
		if ( ! $post ) {
			return $robots;
		}
		if ( Meta::get_flag( $post->ID, Meta::NOINDEX ) ) {
			$robots['noindex'] = true;
			unset( $robots['max-image-preview'] );
		}
		if ( Meta::get_flag( $post->ID, Meta::NOFOLLOW ) ) {
			$robots['nofollow'] = true;
		}
		return $robots;
	}

	/**
	 * Seiten mit noindex aus der WordPress-Sitemap entfernen.
	 *
	 * @param array<string, mixed> $args      Abfrage-Argumente.
	 * @param string               $post_type Inhaltstyp.
	 * @return array<string, mixed>
	 */
	public function filter_sitemap_query( $args, $post_type ) {
		if ( ! $this->active() || ! is_array( $args ) || ! Meta::is_supported_type( (string) $post_type ) ) {
			return $args;
		}

		$exclude = array(
			'key'     => Meta::NOINDEX,
			'compare' => 'NOT EXISTS',
		);

		if ( ! empty( $args['meta_query'] ) && is_array( $args['meta_query'] ) ) {
			$args['meta_query'] = array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- Sitemap wird gecacht.
				'relation' => 'AND',
				$args['meta_query'],
				$exclude,
			);
		} else {
			$args['meta_query'] = array( $exclude ); // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- Sitemap wird gecacht.
		}
		return $args;
	}

	/**
	 * Description-Tag des Hello Themes abschalten, solange dieses Modul die Description ausgibt.
	 *
	 * @param bool $enabled Bisheriger Wert.
	 */
	public function filter_theme_description( $enabled ) {
		if ( ! $this->active() ) {
			return $enabled;
		}
		// Nur dort abschalten, wo dieses Modul selbst eine Description ausgibt.
		return ( $this->current_post() || ( is_front_page() && is_home() ) ) ? false : $enabled;
	}
}
