<?php
/**
 * SEO: Daten aus Yoast SEO und Rank Math übernehmen.
 *
 * Gelesen wird direkt aus der Datenbank – das andere Plugin muss dafür nicht aktiv sein.
 * Übernommen wird nur, was hier noch leer ist; vorhandene Angaben bleiben unverändert.
 * Platzhalter wie %%title%% oder %sitename% werden in festen Text umgewandelt; besteht ein
 * Titel nur aus Platzhaltern (Standardmuster), bleibt er leer und der automatische Titel gilt.
 *
 * @package MediaBees\AIO
 */

namespace MediaBees\AIO\Modules\Seo;

use MediaBees\AIO\Modules\Redirects\Store as Redirect_Store;
use WP_Error;
use WP_Post;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Übernahme aus anderen SEO-Plugins.
 */
final class Importer {

	/**
	 * Unterstützte Quellen.
	 */
	public const SOURCES = array( 'yoast', 'rankmath' );

	/**
	 * Feldnamen der Quellen.
	 */
	private const YOAST = array(
		'title'     => '_yoast_wpseo_title',
		'desc'      => '_yoast_wpseo_metadesc',
		'kw'        => '_yoast_wpseo_focuskw',
		'kws'       => '_yoast_wpseo_focuskeywords',
		'canonical' => '_yoast_wpseo_canonical',
		'noindex'   => '_yoast_wpseo_meta-robots-noindex',
		'nofollow'  => '_yoast_wpseo_meta-robots-nofollow',
		'og_title'  => '_yoast_wpseo_opengraph-title',
		'og_desc'   => '_yoast_wpseo_opengraph-description',
		'og_image'  => '_yoast_wpseo_opengraph-image',
		'og_img_id' => '_yoast_wpseo_opengraph-image-id',
	);

	private const RANKMATH = array(
		'title'     => 'rank_math_title',
		'desc'      => 'rank_math_description',
		'kw'        => 'rank_math_focus_keyword',
		'canonical' => 'rank_math_canonical_url',
		'robots'    => 'rank_math_robots',
		'og_title'  => 'rank_math_facebook_title',
		'og_desc'   => 'rank_math_facebook_description',
		'og_image'  => 'rank_math_facebook_image',
		'og_img_id' => 'rank_math_facebook_image_id',
	);

	/**
	 * Name einer Quelle.
	 *
	 * @param string $source yoast oder rankmath.
	 */
	public static function name( string $source ): string {
		return 'rankmath' === $source ? 'Rank Math' : 'Yoast SEO';
	}

	/**
	 * Feldnamen einer Quelle.
	 *
	 * @param string $source Quelle.
	 * @return array<string, string>
	 */
	public static function keys( string $source ): array {
		return 'rankmath' === $source ? self::RANKMATH : self::YOAST;
	}

	/**
	 * Gefundene Daten je Quelle (nur Quellen mit Daten).
	 *
	 * @return array<string, array{name:string, posts:int, redirects:int, settings:string[]}>
	 */
	public static function detect(): array {
		$out = array();
		foreach ( self::SOURCES as $source ) {
			$posts     = count( self::post_ids( $source ) );
			$redirects = count( self::redirects( $source ) );
			$settings  = self::settings_labels( self::source_settings( $source ) );
			if ( $posts || $redirects || $settings ) {
				$out[ $source ] = array(
					'name'      => self::name( $source ),
					'posts'     => $posts,
					'redirects' => $redirects,
					'settings'  => $settings,
				);
			}
		}
		return $out;
	}

	/**
	 * Seiten und Beiträge mit Daten der Quelle.
	 *
	 * @param string $source Quelle.
	 * @return int[]
	 */
	private static function post_ids( string $source ): array {
		global $wpdb;
		$keys  = array_values( self::keys( $source ) );
		$types = Meta::post_types();
		$in_k  = implode( ',', array_fill( 0, count( $keys ), '%s' ) );
		$in_t  = implode( ',', array_fill( 0, count( $types ), '%s' ) );
		$ids   = $wpdb->get_col( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$wpdb->prepare( // phpcs:ignore WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- Platzhalter für IN.
				"SELECT DISTINCT p.ID FROM {$wpdb->posts} p INNER JOIN {$wpdb->postmeta} m ON m.post_id = p.ID
				WHERE m.meta_key IN ({$in_k}) AND m.meta_value <> '' AND m.meta_value <> '0'
				AND p.post_type IN ({$in_t}) AND p.post_status NOT IN ('trash','auto-draft','inherit')
				ORDER BY p.ID ASC",
				array_merge( $keys, $types )
			)
		);
		return array_map( 'intval', (array) $ids );
	}

	/**
	 * Übernahme ausführen.
	 *
	 * @param string $source    Quelle.
	 * @param bool   $redirects Auch Weiterleitungen übernehmen?
	 * @param bool   $settings  Auch allgemeine Einstellungen übernehmen?
	 * @return array<string, mixed>|WP_Error Zähler; „settings“ = Liste übernommener Bereiche.
	 */
	public static function run( string $source, bool $redirects, bool $settings = false ) {
		if ( ! in_array( $source, self::SOURCES, true ) ) {
			return new WP_Error( 'mbaio_seo_import', __( 'Unbekannte Quelle.', 'mediabees-all-in-one' ) );
		}
		if ( function_exists( 'set_time_limit' ) ) {
			@set_time_limit( 300 ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- Nicht überall erlaubt.
		}
		$stats = array(
			'checked'     => 0,
			'updated'     => 0,
			'title'       => 0,
			'description' => 0,
			'keywords'    => 0,
			'canonical'   => 0,
			'robots'      => 0,
			'social'      => 0,
			'redirects'   => 0,
			'skipped'     => 0,
		);
		foreach ( self::post_ids( $source ) as $id ) {
			$post = get_post( $id );
			if ( ! $post instanceof WP_Post ) {
				continue;
			}
			++$stats['checked'];
			$changed = self::import_post( $post, $source, $stats );
			if ( $changed ) {
				++$stats['updated'];
				Analysis::store( $post );
			}
		}
		if ( $redirects ) {
			self::import_redirects( $source, $stats );
		}
		$stats['settings'] = $settings ? self::import_settings( $source ) : array();
		Llms_Txt::clear_cache();
		return $stats;
	}

	/**
	 * Einen Beitrag übernehmen (nur leere Felder füllen).
	 *
	 * @param WP_Post            $post   Beitrag.
	 * @param string             $source Quelle.
	 * @param array<string, int> $stats  Zähler.
	 */
	private static function import_post( WP_Post $post, string $source, array &$stats ): bool {
		$k       = self::keys( $source );
		$id      = (int) $post->ID;
		$raw     = static function ( string $key ) use ( $id ): string {
			$value = get_post_meta( $id, $key, true );
			return is_scalar( $value ) ? trim( (string) $value ) : '';
		};
		$changed = false;

		// Fokus-Keywords (für %%focuskw%% schon vorher bestimmen).
		$keywords = array();
		if ( 'rankmath' === $source ) {
			$keywords = array_map( 'trim', explode( ',', $raw( $k['kw'] ) ) );
		} else {
			$keywords[] = $raw( $k['kw'] );
			$extra      = json_decode( $raw( $k['kws'] ), true );
			if ( is_array( $extra ) ) {
				foreach ( $extra as $entry ) {
					if ( is_array( $entry ) && isset( $entry['keyword'] ) && is_scalar( $entry['keyword'] ) ) {
						$keywords[] = (string) $entry['keyword'];
					}
				}
			}
		}
		$keywords = Meta::sanitize_keywords( array_filter( $keywords, 'strlen' ) );
		$focus    = $keywords[0] ?? '';

		// Titel und Beschreibung.
		if ( '' === Meta::get_title( $id ) ) {
			$title = self::resolve( $raw( $k['title'] ), $post, $source, $focus );
			if ( null !== $title && '' !== ( $title = Meta::sanitize_title( $title ) ) ) {
				Meta::set( $id, Meta::TITLE, $title );
				++$stats['title'];
				$changed = true;
			}
		}
		if ( '' === Meta::get_description( $id ) ) {
			$desc = self::resolve( $raw( $k['desc'] ), $post, $source, $focus );
			if ( null !== $desc && '' !== ( $desc = Meta::sanitize_description( $desc ) ) ) {
				Meta::set( $id, Meta::DESCRIPTION, $desc );
				++$stats['description'];
				$changed = true;
			}
		}
		if ( $keywords && ! Meta::get_keywords( $id ) ) {
			Meta::set( $id, Meta::KEYWORDS, $keywords );
			Meta::set( $id, Meta::MAIN_KEYWORD, Text::normalize( $keywords[0] ) );
			++$stats['keywords'];
			$changed = true;
		}

		// Canonical.
		if ( '' === Meta::get_canonical( $id ) ) {
			$canonical = Meta::sanitize_canonical( $raw( $k['canonical'] ) );
			if ( '' !== $canonical ) {
				Meta::set( $id, Meta::CANONICAL, $canonical );
				++$stats['canonical'];
				$changed = true;
			}
		}

		// noindex / nofollow.
		if ( 'rankmath' === $source ) {
			$robots   = get_post_meta( $id, $k['robots'], true );
			$robots   = is_array( $robots ) ? array_map( 'strval', $robots ) : array();
			$noindex  = in_array( 'noindex', $robots, true );
			$nofollow = in_array( 'nofollow', $robots, true );
		} else {
			$noindex  = '1' === $raw( $k['noindex'] );
			$nofollow = '1' === $raw( $k['nofollow'] );
		}
		$robots_changed = false;
		if ( $noindex && ! Meta::get_flag( $id, Meta::NOINDEX ) ) {
			Meta::set( $id, Meta::NOINDEX, '1' );
			$robots_changed = true;
		}
		if ( $nofollow && ! Meta::get_flag( $id, Meta::NOFOLLOW ) ) {
			Meta::set( $id, Meta::NOFOLLOW, '1' );
			$robots_changed = true;
		}
		if ( $robots_changed ) {
			++$stats['robots'];
			$changed = true;
		}

		// Social Media.
		$social = false;
		if ( '' === Meta::get_og_title( $id ) ) {
			$og = self::resolve( $raw( $k['og_title'] ), $post, $source, $focus );
			if ( null !== $og && '' !== ( $og = Meta::sanitize_title( $og ) ) ) {
				Meta::set( $id, Meta::OG_TITLE, $og );
				$social = true;
			}
		}
		if ( '' === Meta::get_og_description( $id ) ) {
			$og = self::resolve( $raw( $k['og_desc'] ), $post, $source, $focus );
			if ( null !== $og && '' !== ( $og = Meta::sanitize_description( $og ) ) ) {
				Meta::set( $id, Meta::OG_DESC, $og );
				$social = true;
			}
		}
		if ( 0 === Meta::get_og_image( $id ) ) {
			$image = Meta::sanitize_image( $raw( $k['og_img_id'] ) );
			if ( ! $image && '' !== $raw( $k['og_image'] ) ) {
				$image = Meta::sanitize_image( attachment_url_to_postid( $raw( $k['og_image'] ) ) );
			}
			if ( $image ) {
				Meta::set( $id, Meta::OG_IMAGE, $image );
				$social = true;
			}
		}
		if ( $social ) {
			++$stats['social'];
			$changed = true;
		}
		return $changed;
	}

	/**
	 * Platzhalter auflösen. null, wenn der Text nur aus Platzhaltern besteht (Standardmuster –
	 * dann gilt der automatische Wert dieses Plugins).
	 *
	 * @param string  $text   Text mit Platzhaltern.
	 * @param WP_Post $post   Beitrag.
	 * @param string  $source Quelle.
	 * @param string  $focus  Fokus-Keyword.
	 */
	public static function resolve( string $text, WP_Post $post, string $source, string $focus = '' ): ?string {
		$text = trim( $text );
		if ( '' === $text ) {
			return null;
		}
		$pattern = 'rankmath' === $source ? '/%([a-z_]+)(?:\(([^)%]*)\))?%/i' : '/%%([a-z_]+)(?:\(([^)%]*)\))?%%/i';
		if ( ! preg_match( $pattern, $text ) ) {
			return $text;
		}
		// Nur Platzhalter, Trennzeichen und Leerzeichen? Dann Standardmuster.
		$rest = (string) preg_replace( $pattern, '', $text );
		$rest = (string) preg_replace( '/[\s\|\-–—·•»\/:]+/u', '', $rest );
		if ( '' === $rest ) {
			return null;
		}
		$values = self::variables( $post, $focus );
		$out    = (string) preg_replace_callback(
			$pattern,
			static function ( $m ) use ( $values ) {
				$name = strtolower( $m[1] );
				return $values[ $name ] ?? '';
			},
			$text
		);
		// Aufräumen: doppelte Leerzeichen, Trennzeichen am Anfang/Ende.
		$sep = preg_quote( Meta::separator(), '/' );
		$out = (string) preg_replace( '/\s+/u', ' ', $out );
		$out = (string) preg_replace( '/^(?:\s*' . $sep . '\s*)+|(?:\s*' . $sep . '\s*)+$/u', '', $out );
		$out = (string) preg_replace( '/(\s*' . $sep . '\s*){2,}/u', ' ' . Meta::separator() . ' ', $out );
		return trim( $out );
	}

	/**
	 * Werte der Platzhalter für einen Beitrag.
	 *
	 * @param WP_Post $post  Beitrag.
	 * @param string  $focus Fokus-Keyword.
	 * @return array<string, string>
	 */
	private static function variables( WP_Post $post, string $focus ): array {
		$excerpt = '' !== trim( $post->post_excerpt ) ? $post->post_excerpt : wp_trim_words( wp_strip_all_tags( strip_shortcodes( $post->post_content ) ), 25, '…' );
		$cats    = 'post' === $post->post_type ? get_the_category( $post->ID ) : array();
		$cat     = $cats ? $cats[0]->name : '';
		$author  = get_userdata( (int) $post->post_author );
		$type    = get_post_type_object( $post->post_type );
		$parent  = $post->post_parent ? get_the_title( $post->post_parent ) : '';
		$title   = wp_strip_all_tags( get_the_title( $post ) );
		$values  = array(
			'title'            => $title,
			'sitename'         => Meta::site_name(),
			'sitedesc'         => (string) get_bloginfo( 'description' ),
			'sep'              => Meta::separator(),
			'page'             => '',
			'pagenumber'       => '',
			'pagetotal'        => '',
			'excerpt'          => wp_strip_all_tags( $excerpt ),
			'excerpt_only'     => wp_strip_all_tags( $post->post_excerpt ),
			'category'         => $cat,
			'primary_category' => $cat,
			'focuskw'          => $focus,
			'keywords'         => $focus,
			'currentyear'      => wp_date( 'Y' ),
			'currentmonth'     => wp_date( 'F' ),
			'currentday'       => wp_date( 'j' ),
			'currentdate'      => wp_date( (string) get_option( 'date_format' ) ),
			'date'             => (string) get_the_date( '', $post ),
			'modified'         => (string) get_the_modified_date( '', $post ),
			'name'             => $author ? $author->display_name : '',
			'author'           => $author ? $author->display_name : '',
			'pt_single'        => $type ? (string) $type->labels->singular_name : '',
			'pt_plural'        => $type ? (string) $type->labels->name : '',
			'post_type'        => $type ? (string) $type->labels->singular_name : '',
			'parent_title'     => $parent,
			'id'               => (string) $post->ID,
			'org_name'         => Meta::site_name(),
		);
		$values['seo_title']       = $title;
		$values['seo_description'] = $values['excerpt'];
		return $values;
	}

	/* ---------------------------------------------------------------------
	 * Allgemeine Einstellungen
	 * ------------------------------------------------------------------- */

	/**
	 * Option als Array.
	 *
	 * @param string $name Option.
	 * @return array<string, mixed>
	 */
	private static function option( string $name ): array {
		$value = get_option( $name, array() );
		return is_array( $value ) ? $value : array();
	}

	/**
	 * Text aus einem Array.
	 *
	 * @param array<string, mixed> $data Daten.
	 * @param string               $key  Schlüssel.
	 */
	private static function str( array $data, string $key ): string {
		return isset( $data[ $key ] ) && is_scalar( $data[ $key ] ) ? trim( (string) $data[ $key ] ) : '';
	}

	/**
	 * Allgemeine Einstellungen der Quelle in der Form dieses Plugins (nur gefundene Werte).
	 *
	 * @param string $source Quelle.
	 * @return array<string, mixed> separator, verify_*, og_image, schema_type, org (Teilwerte).
	 */
	public static function source_settings( string $source ): array {
		return 'rankmath' === $source ? self::rankmath_settings() : self::yoast_settings();
	}

	/**
	 * Yoast SEO: Trennzeichen, Verifizierung, Standard-Bild, Organisation, Profile.
	 *
	 * @return array<string, mixed>
	 */
	private static function yoast_settings(): array {
		$titles = self::option( 'wpseo_titles' );
		$main   = self::option( 'wpseo' );
		$social = self::option( 'wpseo_social' );
		$out    = array();

		$map = array(
			'sc-dash'   => '-',
			'sc-ndash'  => '–',
			'sc-mdash'  => '—',
			'sc-middot' => '·',
			'sc-bull'   => '•',
			'sc-pipe'   => '|',
			'sc-raquo'  => '»',
		);
		$sep = self::str( $titles, 'separator' );
		if ( isset( $map[ $sep ] ) ) {
			$out['separator'] = $map[ $sep ];
		}
		foreach ( array( 'verify_google' => array( $main, 'googleverify' ), 'verify_bing' => array( $main, 'msverify' ), 'verify_pinterest' => array( $social, 'pinterestverify' ) ) as $key => $from ) {
			$code = self::str( $from[0], $from[1] );
			if ( '' !== $code ) {
				$out[ $key ] = $code;
			}
		}
		$image = (int) self::str( $social, 'og_default_image_id' );
		if ( ! $image && '' !== self::str( $social, 'og_default_image' ) ) {
			$image = attachment_url_to_postid( self::str( $social, 'og_default_image' ) );
		}
		if ( $image ) {
			$out['og_image'] = $image;
		}

		if ( 'company' === self::str( $titles, 'company_or_person' ) && '' !== self::str( $titles, 'company_name' ) ) {
			$out['schema_type'] = 'Organization';
			$org                = array( 'name' => self::str( $titles, 'company_name' ) );
			$logo               = (int) self::str( $titles, 'company_logo_id' );
			if ( ! $logo && '' !== self::str( $titles, 'company_logo' ) ) {
				$logo = attachment_url_to_postid( self::str( $titles, 'company_logo' ) );
			}
			if ( $logo ) {
				$org['logo'] = $logo;
			}
			$profiles = array();
			if ( '' !== self::str( $social, 'facebook_site' ) ) {
				$profiles[] = self::str( $social, 'facebook_site' );
			}
			$twitter = ltrim( self::str( $social, 'twitter_site' ), '@' );
			if ( '' !== $twitter ) {
				$profiles[] = preg_match( '#^https?://#i', $twitter ) ? $twitter : 'https://x.com/' . $twitter;
			}
			foreach ( (array) ( $social['other_social_urls'] ?? array() ) as $url ) {
				if ( is_string( $url ) ) {
					$profiles[] = $url;
				}
			}
			if ( $profiles ) {
				$org['profiles'] = $profiles;
			}
			$out['org'] = $org;
		}
		return $out;
	}

	/**
	 * Rank Math: Trennzeichen, Verifizierung, Standard-Bild, Organisation/Lokales Unternehmen.
	 *
	 * @return array<string, mixed>
	 */
	private static function rankmath_settings(): array {
		$titles  = self::option( 'rank-math-options-titles' );
		$general = self::option( 'rank-math-options-general' );
		$out     = array();

		$sep = self::str( $titles, 'title_separator' );
		if ( '' !== $sep ) {
			$out['separator'] = html_entity_decode( $sep, ENT_QUOTES | ENT_HTML5, 'UTF-8' );
		}
		foreach ( array( 'verify_google' => 'google_verify', 'verify_bing' => 'bing_verify', 'verify_pinterest' => 'pinterest_verify' ) as $key => $from ) {
			$code = self::str( $general, $from );
			if ( '' !== $code ) {
				$out[ $key ] = $code;
			}
		}
		$image = (int) self::str( $titles, 'open_graph_image_id' );
		if ( ! $image && '' !== self::str( $titles, 'open_graph_image' ) ) {
			$image = attachment_url_to_postid( self::str( $titles, 'open_graph_image' ) );
		}
		if ( $image ) {
			$out['og_image'] = $image;
		}

		if ( 'person' === self::str( $titles, 'knowledgegraph_type' ) || '' === self::str( $titles, 'knowledgegraph_name' ) ) {
			return $out;
		}
		$type               = self::str( $titles, 'local_business_type' );
		$out['schema_type'] = '' !== Schema::sanitize_type( $type ) ? $type : 'Organization';
		$org                = array( 'name' => self::str( $titles, 'knowledgegraph_name' ) );
		$logo               = (int) self::str( $titles, 'knowledgegraph_logo_id' );
		if ( ! $logo && '' !== self::str( $titles, 'knowledgegraph_logo' ) ) {
			$logo = attachment_url_to_postid( self::str( $titles, 'knowledgegraph_logo' ) );
		}
		if ( $logo ) {
			$org['logo'] = $logo;
		}
		if ( '' !== self::str( $titles, 'email' ) ) {
			$org['email'] = self::str( $titles, 'email' );
		}
		foreach ( (array) ( $titles['phone_numbers'] ?? array() ) as $phone ) {
			if ( is_array( $phone ) && '' !== self::str( $phone, 'number' ) ) {
				$org['phone'] = self::str( $phone, 'number' );
				break;
			}
		}
		$address = isset( $titles['local_address'] ) && is_array( $titles['local_address'] ) ? $titles['local_address'] : array();
		$fields  = array(
			'street'      => 'streetAddress',
			'city'        => 'addressLocality',
			'region'      => 'addressRegion',
			'postal_code' => 'postalCode',
		);
		foreach ( $fields as $to => $from ) {
			if ( '' !== self::str( $address, $from ) ) {
				$org[ $to ] = self::str( $address, $from );
			}
		}
		$country = self::country( self::str( $address, 'addressCountry' ) );
		if ( '' !== $country ) {
			$org['country'] = $country;
		}
		$geo = array_map( 'trim', explode( ',', self::str( $titles, 'geo' ) ) );
		if ( 2 === count( $geo ) && is_numeric( $geo[0] ) && is_numeric( $geo[1] ) ) {
			$org['latitude']  = $geo[0];
			$org['longitude'] = $geo[1];
		}
		if ( '' !== self::str( $titles, 'price_range' ) ) {
			$org['price_range'] = self::str( $titles, 'price_range' );
		}
		$profiles = array();
		if ( '' !== self::str( $titles, 'social_url_facebook' ) ) {
			$profiles[] = self::str( $titles, 'social_url_facebook' );
		}
		$extra = self::str( $titles, 'social_additional_profiles' );
		if ( '' !== $extra ) {
			$profiles = array_merge( $profiles, (array) preg_split( '/[\r\n]+/', $extra ) );
		}
		if ( $profiles ) {
			$org['profiles'] = $profiles;
		}
		$hours = self::rankmath_hours( (array) ( $titles['opening_hours'] ?? array() ) );
		if ( $hours ) {
			$org['hours'] = $hours;
		}
		$out['org'] = $org;
		return $out;
	}

	/**
	 * Öffnungszeiten von Rank Math ([day => Monday, time => 09:00-17:00]).
	 *
	 * @param array<int, mixed> $raw Einträge.
	 * @return array<string, array<int, array{open:string, close:string}>>
	 */
	private static function rankmath_hours( array $raw ): array {
		$days  = array_flip( Schema::DAYS );
		$hours = array();
		foreach ( $raw as $entry ) {
			if ( ! is_array( $entry ) ) {
				continue;
			}
			$day = $days[ ucfirst( strtolower( self::str( $entry, 'day' ) ) ) ] ?? '';
			if ( '' === $day || ! preg_match( '/^(\d{1,2}:\d{2})\s*[-–]\s*(\d{1,2}:\d{2})$/u', self::str( $entry, 'time' ), $m ) ) {
				continue;
			}
			$hours[ $day ][] = array(
				'open'  => str_pad( $m[1], 5, '0', STR_PAD_LEFT ),
				'close' => str_pad( $m[2], 5, '0', STR_PAD_LEFT ),
			);
		}
		return Schema::hours( $hours );
	}

	/**
	 * Ländercode aus Code oder Namen.
	 *
	 * @param string $value Land.
	 */
	private static function country( string $value ): string {
		$value = trim( $value );
		if ( preg_match( '/^[A-Za-z]{2}$/', $value ) ) {
			return strtoupper( $value );
		}
		$names = array(
			'deutschland' => 'DE',
			'germany'     => 'DE',
			'österreich'  => 'AT',
			'austria'     => 'AT',
			'schweiz'     => 'CH',
			'switzerland' => 'CH',
		);
		return $names[ mb_strtolower( $value, 'UTF-8' ) ] ?? '';
	}

	/**
	 * Lesbare Bereiche der gefundenen Einstellungen.
	 *
	 * @param array<string, mixed> $data Einstellungen der Quelle.
	 * @return string[]
	 */
	private static function settings_labels( array $data ): array {
		$labels = array();
		if ( ! empty( $data['org'] ) ) {
			$labels[] = __( 'Firmenangaben', 'mediabees-all-in-one' );
		}
		if ( ! empty( $data['verify_google'] ) || ! empty( $data['verify_bing'] ) || ! empty( $data['verify_pinterest'] ) ) {
			$labels[] = __( 'Verifizierung', 'mediabees-all-in-one' );
		}
		if ( ! empty( $data['og_image'] ) ) {
			$labels[] = __( 'Standard-Bild für Social Media', 'mediabees-all-in-one' );
		}
		if ( ! empty( $data['separator'] ) && in_array( $data['separator'], Seo_Module::SEPARATORS, true ) && '|' !== $data['separator'] ) {
			$labels[] = __( 'Trennzeichen', 'mediabees-all-in-one' );
		}
		return $labels;
	}

	/**
	 * Allgemeine Einstellungen übernehmen – nur leere Felder; das Trennzeichen nur, solange
	 * hier noch der Standard „|“ eingestellt ist.
	 *
	 * @param string $source Quelle.
	 * @return string[] Übernommene Bereiche.
	 */
	public static function import_settings( string $source ): array {
		$data     = self::source_settings( $source );
		$current  = Seo_Module::settings();
		$new      = $current;
		$imported = array();

		if ( ! empty( $data['separator'] ) && '|' === $current['separator'] && in_array( $data['separator'], Seo_Module::SEPARATORS, true ) && '|' !== $data['separator'] ) {
			$new['separator'] = $data['separator'];
			$imported[]       = __( 'Trennzeichen', 'mediabees-all-in-one' );
		}
		$verify = false;
		foreach ( array( 'verify_google', 'verify_bing', 'verify_pinterest' ) as $key ) {
			if ( ! empty( $data[ $key ] ) && '' === $current[ $key ] && '' !== Open_Graph::sanitize_code( (string) $data[ $key ] ) ) {
				$new[ $key ] = (string) $data[ $key ];
				$verify      = true;
			}
		}
		if ( $verify ) {
			$imported[] = __( 'Verifizierung', 'mediabees-all-in-one' );
		}
		if ( ! empty( $data['og_image'] ) && 0 === (int) $current['og_image'] && Meta::sanitize_image( $data['og_image'] ) ) {
			$new['og_image'] = (int) $data['og_image'];
			$imported[]      = __( 'Standard-Bild für Social Media', 'mediabees-all-in-one' );
		}
		if ( ! empty( $data['org'] ) && is_array( $data['org'] ) ) {
			$org     = $current['org'];
			$changed = false;
			if ( '' === $current['schema_type'] && ! empty( $data['schema_type'] ) ) {
				$new['schema_type'] = (string) $data['schema_type'];
				$changed            = true;
			}
			$has_address = '' !== $org['street'] || '' !== $org['city'];
			foreach ( $data['org'] as $key => $value ) {
				if ( ! array_key_exists( $key, $org ) ) {
					continue;
				}
				if ( 'country' === $key ) {
					if ( ! $has_address && $value !== $org['country'] ) {
						$org['country'] = $value;
						$changed        = true;
					}
					continue;
				}
				if ( empty( $org[ $key ] ) && ! empty( $value ) ) {
					$org[ $key ] = $value;
					$changed     = true;
				}
			}
			$new['org'] = $org;
			if ( $changed ) {
				$imported[] = __( 'Firmenangaben', 'mediabees-all-in-one' );
			}
		}
		if ( $imported ) {
			update_option( Seo_Module::SETTINGS_OPTION, Seo_Module::sanitize_settings( $new ) );
		}
		return $imported;
	}

	/* ---------------------------------------------------------------------
	 * Weiterleitungen
	 * ------------------------------------------------------------------- */

	/**
	 * Weiterleitungen der Quelle (nur einfache, aktive).
	 *
	 * @param string $source Quelle.
	 * @return array<int, array{source:string, target:string, type:int}>
	 */
	public static function redirects( string $source ): array {
		$list = 'rankmath' === $source ? self::rankmath_redirects() : self::yoast_redirects();
		$out  = array();
		foreach ( $list as $item ) {
			$type = (int) $item['type'];
			$type = 307 === $type ? 302 : ( 451 === $type ? 410 : $type );
			if ( ! in_array( $type, Redirect_Store::TYPES, true ) || '' === trim( $item['source'] ) ) {
				continue;
			}
			$out[] = array(
				'source' => self::path( $item['source'] ),
				'target' => 410 === $type ? '' : self::path( $item['target'] ),
				'type'   => $type,
			);
		}
		return $out;
	}

	/**
	 * Pfad ohne Schema mit führendem Schrägstrich ergänzen.
	 *
	 * @param string $value Adresse.
	 */
	private static function path( string $value ): string {
		$value = trim( $value );
		if ( '' === $value || preg_match( '#^[a-z][a-z0-9+.\-]*://#i', $value ) || '/' === $value[0] ) {
			return $value;
		}
		return '/' . $value;
	}

	/**
	 * Yoast SEO Premium: einfache Weiterleitungen (keine regulären Ausdrücke).
	 *
	 * @return array<int, array{source:string, target:string, type:int}>
	 */
	private static function yoast_redirects(): array {
		$out  = array();
		$base = get_option( 'wpseo-premium-redirects-base', array() );
		if ( is_array( $base ) && $base ) {
			foreach ( $base as $item ) {
				if ( ! is_array( $item ) || ( isset( $item['format'] ) && 'plain' !== $item['format'] ) ) {
					continue;
				}
				$out[] = array(
					'source' => isset( $item['origin'] ) && is_scalar( $item['origin'] ) ? (string) $item['origin'] : '',
					'target' => isset( $item['url'] ) && is_scalar( $item['url'] ) ? (string) $item['url'] : '',
					'type'   => (int) ( $item['type'] ?? 301 ),
				);
			}
			return $out;
		}
		// Ältere Versionen: alte Adresse => [url, type].
		$plain = get_option( 'wpseo-premium-redirects-export-plain', get_option( 'wpseo-premium-redirects-plain', array() ) );
		if ( is_array( $plain ) ) {
			foreach ( $plain as $origin => $item ) {
				if ( is_array( $item ) ) {
					$out[] = array(
						'source' => (string) $origin,
						'target' => isset( $item['url'] ) && is_scalar( $item['url'] ) ? (string) $item['url'] : '',
						'type'   => (int) ( $item['type'] ?? 301 ),
					);
				}
			}
		}
		return $out;
	}

	/**
	 * Rank Math: aktive Weiterleitungen mit exakter Adresse.
	 *
	 * @return array<int, array{source:string, target:string, type:int}>
	 */
	private static function rankmath_redirects(): array {
		global $wpdb;
		$table = $wpdb->prefix . 'rank_math_redirections';
		if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table ) ) ) !== $table ) { // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			return array();
		}
		$rows = $wpdb->get_results( "SELECT sources, url_to, header_code FROM {$table} WHERE status = 'active'", ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Fester Tabellenname.
		$out  = array();
		foreach ( (array) $rows as $row ) {
			$sources = is_serialized( (string) $row['sources'] ) ? @unserialize( (string) $row['sources'], array( 'allowed_classes' => false ) ) : null; // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.PHP.DiscouragedPHPFunctions.serialize_unserialize -- Ohne Klassen, Fehler werden abgefangen.
			if ( ! is_array( $sources ) ) {
				continue;
			}
			foreach ( $sources as $item ) {
				if ( ! is_array( $item ) || 'exact' !== ( $item['comparison'] ?? '' ) || ! isset( $item['pattern'] ) || ! is_scalar( $item['pattern'] ) ) {
					continue;
				}
				$out[] = array(
					'source' => (string) $item['pattern'],
					'target' => (string) $row['url_to'],
					'type'   => (int) $row['header_code'],
				);
			}
		}
		return $out;
	}

	/**
	 * Weiterleitungen übernehmen (vorhandene bleiben unverändert).
	 *
	 * @param string             $source Quelle.
	 * @param array<string, int> $stats  Zähler.
	 */
	private static function import_redirects( string $source, array &$stats ): void {
		Redirect_Store::maybe_install();
		foreach ( self::redirects( $source ) as $item ) {
			$result = Redirect_Store::save( $item['source'], $item['target'], $item['type'], 0, false, false );
			if ( is_wp_error( $result ) ) {
				++$stats['skipped'];
			} elseif ( ! empty( $result['created'] ) ) {
				++$stats['redirects'];
			}
		}
		Redirect_Store::refresh_count();
	}
}
