<?php
/**
 * Social-Media-Vorschau (Open Graph): Titel, Beschreibung und Bild für Facebook,
 * LinkedIn, WhatsApp, X & Co. sowie Verifizierungs-Tags für Google, Bing und Pinterest.
 *
 * @package MediaBees\AIO
 */

namespace MediaBees\AIO\Modules\Seo;

use WP_Post;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Open-Graph- und Verifizierungs-Tags.
 */
final class Open_Graph {

	/**
	 * Empfohlene Bildgröße für die Vorschau (Breite × Höhe).
	 */
	public const IMAGE_WIDTH  = 1200;
	public const IMAGE_HEIGHT = 630;

	/**
	 * Verifizierungsdienste (Einstellung => Name des Meta-Tags).
	 */
	public const VERIFICATIONS = array(
		'verify_google'    => 'google-site-verification',
		'verify_bing'      => 'msvalidate.01',
		'verify_pinterest' => 'p:domain_verify',
	);

	/**
	 * Hooks registrieren.
	 */
	public function register(): void {
		add_action( 'wp_head', array( $this, 'print_verification' ), 1 );
		add_action( 'wp_head', array( $this, 'print_tags' ), 2 );
		// Jetpack gibt sonst eigene Open-Graph-Tags aus (doppelte Angaben).
		add_filter( 'jetpack_enable_open_graph', array( $this, 'filter_jetpack' ), 99 );
	}

	/**
	 * Verifizierungscode aus der Eingabe: nimmt den reinen Code oder das komplette Meta-Tag,
	 * so wie es Google, Bing oder Pinterest anzeigen.
	 *
	 * @param mixed $raw Eingabe.
	 */
	public static function sanitize_code( $raw ): string {
		if ( ! is_string( $raw ) ) {
			return '';
		}
		$raw = trim( $raw );
		if ( preg_match( '/content\s*=\s*(["\'])(.*?)\1/i', $raw, $m ) ) {
			$raw = $m[2];
		}
		$code = (string) preg_replace( '/[^A-Za-z0-9_\-.=+\/:]/', '', $raw );
		return substr( $code, 0, 128 );
	}

	/**
	 * Verifizierungs-Tags (nur auf der Startseite – dort prüfen die Dienste).
	 */
	public function print_verification(): void {
		if ( Conflict_Detector::has_conflict() || ! is_front_page() ) {
			return;
		}
		$settings = Seo_Module::settings();
		foreach ( self::VERIFICATIONS as $key => $name ) {
			$code = (string) ( $settings[ $key ] ?? '' );
			if ( '' !== $code ) {
				echo '<meta name="' . esc_attr( $name ) . '" content="' . esc_attr( $code ) . '" />' . "\n";
			}
		}
	}

	/**
	 * Jetpack-Tags abschalten, solange dieses Modul Open Graph ausgibt.
	 *
	 * @param bool $enabled Bisheriger Wert.
	 */
	public function filter_jetpack( $enabled ) {
		if ( Conflict_Detector::has_conflict() || empty( Seo_Module::settings()['og_enabled'] ) ) {
			return $enabled;
		}
		return false;
	}

	/**
	 * Open-Graph- und X-Tags ausgeben.
	 */
	public function print_tags(): void {
		if ( Conflict_Detector::has_conflict() ) {
			return;
		}
		$settings = Seo_Module::settings();
		if ( empty( $settings['og_enabled'] ) ) {
			return;
		}
		$data = self::data( $settings );
		if ( null === $data ) {
			return;
		}

		// „de_DE_formal“ → „de_DE“ (Open Graph kennt nur Sprache_Land).
		$locale = preg_match( '/^[a-z]{2,3}_[A-Z]{2}/', get_locale(), $m ) ? $m[0] : 'de_DE';

		$tags = array(
			'og:locale'      => $locale,
			'og:type'        => $data['type'],
			'og:title'       => $data['title'],
			'og:description' => $data['description'],
			'og:url'         => $data['url'],
			'og:site_name'   => Meta::site_name(),
		);
		if ( $data['image'] ) {
			$tags['og:image']        = $data['image']['url'];
			$tags['og:image:width']  = $data['image']['width'] > 0 ? (string) $data['image']['width'] : '';
			$tags['og:image:height'] = $data['image']['height'] > 0 ? (string) $data['image']['height'] : '';
			$tags['og:image:type']   = $data['image']['type'];
			$tags['og:image:alt']    = $data['image']['alt'];
		}
		foreach ( $data['article'] as $key => $value ) {
			$tags[ $key ] = $value;
		}

		$urls = array( 'og:url', 'og:image' );
		$out  = '';
		foreach ( $tags as $property => $content ) {
			$content = (string) $content;
			if ( '' === $content ) {
				continue;
			}
			$content = in_array( $property, $urls, true ) ? esc_url( $content ) : esc_attr( $content );
			$out    .= '<meta property="' . esc_attr( $property ) . '" content="' . $content . '" />' . "\n";
		}
		$out .= '<meta name="twitter:card" content="' . ( $data['image'] ? 'summary_large_image' : 'summary' ) . '" />' . "\n";

		echo $out; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Jeder Wert oben escaped.
	}

	/**
	 * Daten der aktuellen Seite oder null (Archive usw. bekommen keine Tags).
	 *
	 * @param array<string, mixed> $settings SEO-Einstellungen.
	 * @return array{type:string, title:string, description:string, url:string, image:?array, article:array<string,string>}|null
	 */
	public static function data( array $settings ): ?array {
		$default_image = self::image( (int) ( $settings['og_image'] ?? 0 ) );

		if ( is_singular( Meta::post_types() ) ) {
			$post = get_queried_object();
			if ( ! $post instanceof WP_Post ) {
				return null;
			}
			$protected = post_password_required( $post );
			$image     = self::image( Meta::get_og_image( $post->ID ) );
			if ( ! $image && ! $protected ) {
				$image = self::image( (int) get_post_thumbnail_id( $post ) );
			}
			$url = wp_get_canonical_url( $post );

			$article = array();
			$type    = 'website';
			if ( 'post' === $post->post_type && ! Meta::is_front_page( $post ) ) {
				$type    = 'article';
				$article = array(
					'article:published_time' => (string) get_post_time( 'c', true, $post ),
					'article:modified_time'  => (string) get_post_modified_time( 'c', true, $post ),
				);
			}

			return array(
				'type'        => $type,
				'title'       => Meta::effective_og_title( $post ),
				'description' => Text::single_line( Meta::effective_og_description( $post ) ),
				'url'         => is_string( $url ) && '' !== $url ? $url : (string) get_permalink( $post ),
				'image'       => $image ? $image : $default_image,
				'article'     => $article,
			);
		}

		if ( is_front_page() && is_home() ) {
			return array(
				'type'        => 'website',
				'title'       => Meta::site_name(),
				'description' => Text::single_line( Meta::tagline() ),
				'url'         => home_url( '/' ),
				'image'       => $default_image,
				'article'     => array(),
			);
		}

		return null;
	}

	/**
	 * Bilddaten für die Vorschau: bei sehr großen Bildern die kleinste Größe ab 1200 px Breite
	 * (Facebook & Co. laden große Dateien nicht immer). SVG wird nicht unterstützt.
	 *
	 * @param int $id Anhang-ID.
	 * @return array{url:string, width:int, height:int, type:string, alt:string}|null
	 */
	public static function image( int $id ): ?array {
		if ( $id <= 0 || ! wp_attachment_is_image( $id ) ) {
			return null;
		}
		$mime = (string) get_post_mime_type( $id );
		if ( 'image/svg+xml' === $mime ) {
			return null;
		}

		$size = 'full';
		$meta = wp_get_attachment_metadata( $id );
		if ( is_array( $meta ) && ! empty( $meta['sizes'] ) && is_array( $meta['sizes'] ) && (int) ( $meta['width'] ?? 0 ) > 2 * self::IMAGE_WIDTH ) {
			$best = 0;
			foreach ( $meta['sizes'] as $name => $sub ) {
				$width = is_array( $sub ) ? (int) ( $sub['width'] ?? 0 ) : 0;
				if ( $width >= self::IMAGE_WIDTH && ( 0 === $best || $width < $best ) ) {
					$best = $width;
					$size = (string) $name;
				}
			}
		}

		$src = wp_get_attachment_image_src( $id, $size );
		if ( ! is_array( $src ) || empty( $src[0] ) ) {
			return null;
		}
		$type = wp_check_filetype( (string) wp_parse_url( (string) $src[0], PHP_URL_PATH ) );
		$alt  = Text::single_line( wp_strip_all_tags( (string) get_post_meta( $id, '_wp_attachment_image_alt', true ) ) );

		// WebP/AVIF: fürs Teilen eine JPG-Kopie nutzen (nicht jede App zeigt WebP-Vorschauen).
		$type_name = is_string( $type['type'] ) ? $type['type'] : $mime;
		if ( Share_Image::needs_copy( $type_name ) ) {
			$jpg = Share_Image::get( $id, $size );
			if ( null !== $jpg ) {
				$src       = array( $jpg['url'], $jpg['width'], $jpg['height'] );
				$type_name = 'image/jpeg';
			}
		}

		return array(
			'url'    => (string) $src[0],
			'width'  => (int) $src[1],
			'height' => (int) $src[2],
			'type'   => $type_name,
			'alt'    => mb_substr( $alt, 0, 420 ),
		);
	}
}
