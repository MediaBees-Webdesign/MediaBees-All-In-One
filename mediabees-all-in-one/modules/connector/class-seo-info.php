<?php
/**
 * SEO-Angaben für das Cockpit und Brücke zu den SEO-Feldern.
 *
 * Erkennt Yoast SEO, Rank Math, All in One SEO und das SEO-Modul dieses Plugins.
 * Ist unser SEO-Modul eingeschaltet, lesen und schreiben die SEO-Tools des Cockpits
 * dessen Felder (Titel, Beschreibung, Haupt-Keyword).
 *
 * @package MediaBees\AIO
 */

namespace MediaBees\AIO\Modules\Connector;

use MediaBees\AIO\Modules\Seo\Analysis;
use MediaBees\AIO\Modules\Seo\Llms_Txt;
use MediaBees\AIO\Modules\Seo\Meta;
use MediaBees\AIO\Modules\Seo\Seo_Module;
use MediaBees\AIO\Modules\Seo\Text;
use MediaBees\AIO\Plugin;
use WP_Post;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * SEO-Infos.
 */
final class Seo_Info {

	/**
	 * Daten sammeln.
	 *
	 * @return array<string, mixed>
	 */
	public static function collect(): array {
		return array(
			'seo_plugin'       => self::detect_seo_plugin(),
			'sitemap_url'      => self::sitemap_url(),
			'search_indexable' => (bool) get_option( 'blog_public' ),
			'gsc_verification' => self::gsc_meta(),
			'collected_at'     => current_time( 'c' ),
		);
	}

	/**
	 * Ist unser SEO-Modul eingeschaltet?
	 */
	public static function mb_seo_active(): bool {
		return Plugin::instance()->registry()->is_enabled( 'seo' ) && class_exists( Meta::class );
	}

	/**
	 * Aktives SEO-Plugin.
	 *
	 * @return array<string, string>|null
	 */
	private static function detect_seo_plugin(): ?array {
		if ( defined( 'WPSEO_VERSION' ) ) {
			return array(
				'name'    => 'Yoast SEO',
				'version' => (string) WPSEO_VERSION,
			);
		}
		if ( defined( 'RANK_MATH_VERSION' ) ) {
			return array(
				'name'    => 'Rank Math',
				'version' => (string) RANK_MATH_VERSION,
			);
		}
		if ( defined( 'AIOSEO_VERSION' ) ) {
			return array(
				'name'    => 'All in One SEO',
				'version' => (string) AIOSEO_VERSION,
			);
		}
		if ( self::mb_seo_active() ) {
			return array(
				'name'    => 'MediaBees All In One SEO',
				'version' => MBAIO_VERSION,
			);
		}
		return null;
	}

	/**
	 * Adresse der Sitemap.
	 */
	private static function sitemap_url(): ?string {
		if ( defined( 'WPSEO_VERSION' ) || defined( 'RANK_MATH_VERSION' ) ) {
			return get_site_url() . '/sitemap_index.xml';
		}
		// WordPress-Sitemap (nutzt auch unser SEO-Modul).
		return get_site_url() . '/wp-sitemap.xml';
	}

	/**
	 * Google-Bestätigungscode (Meta-Tag).
	 */
	private static function gsc_meta(): ?string {
		if ( function_exists( 'wpseo_get_value' ) ) {
			$yoast = get_option( 'wpseo', array() );
			if ( is_array( $yoast ) && ! empty( $yoast['googleverify'] ) ) {
				return (string) $yoast['googleverify'];
			}
		}
		if ( self::mb_seo_active() ) {
			$code = (string) ( Seo_Module::settings()['verify_google'] ?? '' );
			if ( '' !== $code ) {
				return $code;
			}
		}
		$generic = get_option( 'google-site-verification', null );
		return is_scalar( $generic ) && '' !== (string) $generic ? (string) $generic : null;
	}

	/* ---------------------------------------------------------------------
	 * Brücke zu unserem SEO-Modul (SEO-Tools des Cockpits)
	 * ------------------------------------------------------------------- */

	/**
	 * Werden die Felder dieses Beitrags von unserem SEO-Modul verwaltet?
	 *
	 * @param WP_Post $post Beitrag.
	 */
	public static function handles( WP_Post $post ): bool {
		return self::mb_seo_active() && Meta::is_supported_type( $post->post_type );
	}

	/**
	 * Werte aus unserem SEO-Modul.
	 *
	 * @param int $post_id Beitrags-ID.
	 * @return array{seo_title:string, meta_desc:string, focus_keyword:string}
	 */
	public static function read( int $post_id ): array {
		$keywords = Meta::get_keywords( $post_id );
		return array(
			'seo_title'     => Meta::get_title( $post_id ),
			'meta_desc'     => Meta::get_description( $post_id ),
			'focus_keyword' => (string) ( $keywords[0] ?? '' ),
		);
	}

	/**
	 * Werte in unser SEO-Modul schreiben. Leere Werte bleiben unverändert (wie bei Yoast).
	 * Ein neues Fokus-Keyword wird zum Haupt-Keyword; weitere Keywords bleiben erhalten.
	 *
	 * @param WP_Post $post          Beitrag.
	 * @param string  $seo_title     SEO-Titel.
	 * @param string  $meta_desc     Meta-Description.
	 * @param string  $focus_keyword Fokus-Keyword.
	 * @return array<string, string> Gespeicherte Felder (Schlüssel => ok/failed).
	 */
	public static function write( WP_Post $post, string $seo_title, string $meta_desc, string $focus_keyword ): array {
		$id    = (int) $post->ID;
		$saved = array();

		if ( '' !== $seo_title ) {
			$value = Meta::sanitize_title( $seo_title );
			Meta::set( $id, Meta::TITLE, $value );
			$saved['mb_title'] = Meta::get_title( $id ) === $value ? 'ok' : 'failed';
		}
		if ( '' !== $meta_desc ) {
			$value = Meta::sanitize_description( $meta_desc );
			Meta::set( $id, Meta::DESCRIPTION, $value );
			$saved['mb_desc'] = Meta::get_description( $id ) === $value ? 'ok' : 'failed';
		}
		if ( '' !== $focus_keyword ) {
			$keyword  = trim( $focus_keyword );
			$existing = array_filter(
				Meta::get_keywords( $id ),
				static function ( string $k ) use ( $keyword ): bool {
					return mb_strtolower( $k, 'UTF-8' ) !== mb_strtolower( $keyword, 'UTF-8' );
				}
			);
			$keywords = Meta::sanitize_keywords( array_merge( array( $keyword ), array_values( $existing ) ) );
			Meta::set( $id, Meta::KEYWORDS, $keywords );
			Meta::set( $id, Meta::MAIN_KEYWORD, isset( $keywords[0] ) ? Text::normalize( $keywords[0] ) : '' );
			$saved['mb_kw'] = ( Meta::get_keywords( $id )[0] ?? '' ) === ( $keywords[0] ?? null ) ? 'ok' : 'failed';
		}

		if ( $saved ) {
			// Analyse und llms.txt aktualisieren (wie beim Speichern im Editor).
			$fresh = get_post( $id );
			if ( $fresh instanceof WP_Post && 'publish' === $fresh->post_status ) {
				Analysis::store( $fresh );
			}
			Llms_Txt::clear_cache();
		}
		return $saved;
	}
}
