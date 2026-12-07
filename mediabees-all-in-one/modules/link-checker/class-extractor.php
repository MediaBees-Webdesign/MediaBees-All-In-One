<?php
/**
 * Link-Prüfung: Links und Bilder aus Inhalten, Elementor-Daten und Menüs auslesen.
 * Es werden nur interne Adressen (eigene Domain) übernommen.
 *
 * @package MediaBees\AIO
 */

namespace MediaBees\AIO\Modules\Link_Checker;

use WP_Http;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Auslesen.
 */
final class Extractor {

	/**
	 * Adressen, die nicht geprüft werden (Backend, Anmeldung, Schnittstellen).
	 */
	private const SKIP_PATHS = '~^/(?:wp-admin(?:/|$)|wp-login\.php|wp-json(?:/|$)|xmlrpc\.php|wp-cron\.php|wp-comments-post\.php)~i';

	/**
	 * Schlüssel in Elementor-Daten, die Bilder enthalten.
	 */
	private const IMAGE_KEYS = '~image|background|bg_|gallery|logo|photo|poster|icon~i';

	/**
	 * Elementor-Felder mit sichtbarem Text (für unverlinkte Telefonnummern und E-Mail-Adressen).
	 */
	private const TEXT_KEYS = array( 'editor', 'title', 'text', 'description', 'title_text', 'description_text', 'content', 'tab_content', 'item_description', 'testimonial_content', 'alert_description', 'html', 'heading', 'sub_heading', 'before_text', 'after_text', 'highlighted_text', 'prefix', 'suffix', 'caption', 'inner_text', 'button_text', 'link_text', 'ribbon_title', 'footer_additional_info' );

	/**
	 * Beitragstypen, deren Inhalte durchsucht werden.
	 *
	 * @return string[]
	 */
	public static function post_types(): array {
		$types = get_post_types( array( 'public' => true ) );
		unset( $types['attachment'] );
		foreach ( array( 'elementor_library', 'wp_block' ) as $type ) {
			if ( post_type_exists( $type ) ) {
				$types[ $type ] = $type;
			}
		}
		/**
		 * Beitragstypen für die Link-Prüfung anpassen.
		 *
		 * @param string[] $types Beitragstypen.
		 */
		$types = (array) apply_filters( 'mbaio_link_check_post_types', array_values( $types ) );
		return array_values( array_filter( $types, static fn( $t ) => is_string( $t ) && '' !== $t ) );
	}

	/**
	 * Wurde der Beitrag mit Elementor gebaut?
	 *
	 * @param int $id Beitrag.
	 */
	public static function is_elementor( int $id ): bool {
		return 'builder' === get_post_meta( $id, '_elementor_edit_mode', true ) && '' !== (string) get_post_meta( $id, '_elementor_data', true );
	}

	/**
	 * Adressen eines Beitrags.
	 *
	 * @param int $id Beitrag.
	 * @return array<int, array{url:string, kind:string, text:string}>
	 */
	public static function from_post( int $id ): array {
		$post = get_post( $id );
		if ( ! $post ) {
			return array();
		}
		$base  = (string) get_permalink( $post );
		$base  = '' !== $base ? $base : home_url( '/' );
		$found = array();
		if ( self::is_elementor( $id ) ) {
			$data = json_decode( (string) get_post_meta( $id, '_elementor_data', true ), true );
			if ( is_array( $data ) ) {
				self::walk_elementor( $data, $found, '', '', false );
			}
		} else {
			self::from_html( (string) $post->post_content, $found );
			array_push( $found, ...Contact::from_text( (string) $post->post_content ) );
		}
		return self::finish( $found, $base );
	}

	/**
	 * Eigene Links in Menüs („Individuelle Links“).
	 *
	 * @return array<int, array<int, array{url:string, kind:string, text:string}>> Menüpunkt-ID => Adressen.
	 */
	public static function from_menus(): array {
		global $wpdb;
		$rows = $wpdb->get_results( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			"SELECT p.ID, p.post_title, m.meta_value AS url FROM {$wpdb->posts} p
			INNER JOIN {$wpdb->postmeta} t ON t.post_id = p.ID AND t.meta_key = '_menu_item_type' AND t.meta_value = 'custom'
			INNER JOIN {$wpdb->postmeta} m ON m.post_id = p.ID AND m.meta_key = '_menu_item_url'
			WHERE p.post_type = 'nav_menu_item' AND p.post_status = 'publish'",
			ARRAY_A
		);
		$out = array();
		foreach ( (array) $rows as $row ) {
			$items = self::finish(
				array(
					array(
						'url'  => (string) $row['url'],
						'kind' => 'menu',
						'text' => (string) $row['post_title'],
					),
				),
				home_url( '/' )
			);
			if ( $items ) {
				$out[ (int) $row['ID'] ] = $items;
			}
		}
		return $out;
	}

	/**
	 * Elementor-Daten rekursiv durchsuchen.
	 *
	 * @param mixed                                               $node  Teil der Daten.
	 * @param array<int, array{url:string, kind:string, text:string}> $found Gefundene Adressen.
	 * @param string                                              $key   Schlüssel des Teils.
	 * @param string                                              $label Beschriftung des Elements (z. B. Button-Text).
	 */
	private static function walk_elementor( $node, array &$found, string $key, string $label, bool $linked ): void {
		if ( is_string( $node ) ) {
			if ( false !== stripos( $node, '<a' ) || false !== stripos( $node, '<img' ) ) {
				self::from_html( $node, $found );
			}
			// Sichtbarer Text eines nicht verlinkten Elements: unverlinkte Nummern/Adressen suchen.
			if ( ! $linked && in_array( $key, self::TEXT_KEYS, true ) ) {
				array_push( $found, ...Contact::from_text( $node ) );
			}
			return;
		}
		if ( ! is_array( $node ) ) {
			return;
		}

		// Element (Widget, Container …): Beschriftung für die Fundstellen merken.
		if ( isset( $node['elType'] ) && isset( $node['settings'] ) && is_array( $node['settings'] ) ) {
			$label = '';
			foreach ( array( 'text', 'title', 'title_text', 'button_text', 'link_text' ) as $field ) {
				if ( isset( $node['settings'][ $field ] ) && is_string( $node['settings'][ $field ] ) && '' !== trim( wp_strip_all_tags( $node['settings'][ $field ] ) ) ) {
					$label = trim( wp_strip_all_tags( $node['settings'][ $field ] ) );
					break;
				}
			}
		}

		// Teil mit eigenem Link (Button-Einstellungen, Listenpunkt …): dessen Text ist der Linktext,
		// und Telefonnummern darin sind schon verlinkt.
		$own_link = isset( $node['link'] ) && is_array( $node['link'] ) && isset( $node['link']['url'] ) && is_string( $node['link']['url'] ) && '' !== trim( $node['link']['url'] );
		if ( $own_link && ! isset( $node['elType'] ) ) {
			foreach ( array( 'text', 'title', 'title_text', 'button_text', 'link_text', 'heading' ) as $field ) {
				if ( isset( $node[ $field ] ) && is_string( $node[ $field ] ) && '' !== trim( wp_strip_all_tags( $node[ $field ] ) ) ) {
					$label = trim( wp_strip_all_tags( $node[ $field ] ) );
					break;
				}
			}
		}

		if ( isset( $node['url'] ) && is_string( $node['url'] ) && '' !== trim( $node['url'] ) ) {
			$is_image = (bool) preg_match( self::IMAGE_KEYS, $key ) || ( isset( $node['id'] ) && self::looks_like_image( $node['url'] ) );
			$found[]  = array(
				'url'  => $node['url'],
				'kind' => $is_image ? 'image' : 'link',
				'text' => $is_image ? '' : $label,
			);
		}

		// Bild-Widget & Co.: „link“ zählt nur, wenn wirklich „Eigener Link“ gewählt ist.
		$skip_link = isset( $node['link_to'] ) && is_string( $node['link_to'] ) && 'custom' !== $node['link_to'];

		foreach ( $node as $child_key => $child ) {
			if ( '__dynamic__' === $child_key || '__globals__' === $child_key || 'url' === $child_key ) {
				continue;
			}
			if ( $skip_link && 'link' === $child_key ) {
				continue;
			}
			self::walk_elementor( $child, $found, is_string( $child_key ) ? $child_key : $key, $label, $own_link && ! is_array( $child ) );
		}
	}

	/**
	 * Links und Bilder aus HTML.
	 *
	 * @param string                                              $html  HTML.
	 * @param array<int, array{url:string, kind:string, text:string}> $found Gefundene Adressen.
	 */
	public static function from_html( string $html, array &$found ): void {
		if ( '' === $html || ( false === stripos( $html, '<a' ) && false === stripos( $html, '<img' ) ) ) {
			return;
		}
		// Links mit Linktext.
		if ( preg_match_all( '~(<a\b[^>]*>)(.*?)</a\s*>~is', $html, $matches, PREG_SET_ORDER ) ) {
			foreach ( $matches as $match ) {
				$tag = new \WP_HTML_Tag_Processor( $match[1] );
				if ( $tag->next_tag( 'a' ) ) {
					$href = $tag->get_attribute( 'href' );
					if ( is_string( $href ) && '' !== trim( $href ) ) {
						$text    = trim( preg_replace( '/\s+/u', ' ', html_entity_decode( wp_strip_all_tags( $match[2] ), ENT_QUOTES | ENT_HTML5, 'UTF-8' ) ) ?? '' );
						$found[] = array(
							'url'  => $href,
							'kind' => 'link',
							'text' => $text,
						);
					}
				}
			}
		}
		// Bilder.
		$tag = new \WP_HTML_Tag_Processor( $html );
		while ( $tag->next_tag( 'img' ) ) {
			$src = $tag->get_attribute( 'src' );
			if ( is_string( $src ) && '' !== trim( $src ) ) {
				$alt     = $tag->get_attribute( 'alt' );
				$found[] = array(
					'url'  => $src,
					'kind' => 'image',
					'text' => is_string( $alt ) ? $alt : '',
				);
			}
		}
	}

	/**
	 * Adresse sieht nach einem Bild aus?
	 *
	 * @param string $url Adresse.
	 */
	private static function looks_like_image( string $url ): bool {
		return (bool) preg_match( '~\.(?:jpe?g|png|gif|webp|avif|svg|bmp|ico)(?:\?|$)~i', $url );
	}

	/**
	 * Vereinheitlichen, nur interne Adressen behalten, doppelte entfernen.
	 *
	 * @param array<int, array{url:string, kind:string, text:string}> $found Roh.
	 * @param string                                              $base  Adresse der Quelle (für relative Links).
	 * @return array<int, array{url:string, kind:string, text:string}>
	 */
	private static function finish( array $found, string $base ): array {
		$out = array();
		foreach ( $found as $item ) {
			// Telefon, E-Mail und unverlinkte Funde: eigene Prüfung ohne Anfrage.
			$contact = 'text' === $item['kind'] ? array( $item ) : Contact::from_link( $item );
			if ( null !== $contact ) {
				foreach ( $contact as $entry ) {
					$key = $entry['kind'] . '|' . $entry['url'];
					if ( ! isset( $out[ $key ] ) ) {
						$out[ $key ] = $entry;
					}
				}
				continue;
			}
			$url = self::normalize( $item['url'], $base );
			if ( null === $url ) {
				continue;
			}
			$key = $item['kind'] . '|' . $url;
			if ( ! isset( $out[ $key ] ) ) {
				$out[ $key ] = array(
					'url'  => $url,
					'kind' => $item['kind'],
					'text' => $item['text'],
				);
			} elseif ( '' === $out[ $key ]['text'] && '' !== $item['text'] ) {
				$out[ $key ]['text'] = $item['text'];
			}
		}
		return array_values( $out );
	}

	/**
	 * Adresse vereinheitlichen; null, wenn sie nicht geprüft wird (extern, Anker, E-Mail …).
	 *
	 * @param string $url  Adresse.
	 * @param string $base Basis für relative Adressen.
	 */
	public static function normalize( string $url, string $base ): ?string {
		$url = trim( html_entity_decode( $url, ENT_QUOTES | ENT_HTML5, 'UTF-8' ) );
		if ( '' === $url || preg_match( '~^(?:#|mailto:|tel:|sms:|fax:|callto:|skype:|whatsapp:|geo:|javascript:|data:|blob:|about:|\[|\{)~i', $url ) || false !== strpos( $url, '{{' ) ) {
			return null;
		}
		$hash = strpos( $url, '#' );
		if ( false !== $hash ) {
			$url = substr( $url, 0, $hash );
		}
		if ( '' === $url ) {
			return null;
		}
		$url = str_replace( ' ', '%20', $url );
		if ( 0 === strpos( $url, '//' ) ) {
			$url = ( (string) wp_parse_url( home_url(), PHP_URL_SCHEME ) ?: 'https' ) . ':' . $url;
		} elseif ( ! preg_match( '~^[a-z][a-z0-9+.-]*:~i', $url ) ) {
			$url = WP_Http::make_absolute_url( $url, $base );
		}
		$parts = wp_parse_url( $url );
		if ( ! is_array( $parts ) || empty( $parts['host'] ) || ! in_array( strtolower( (string) ( $parts['scheme'] ?? '' ) ), array( 'http', 'https' ), true ) ) {
			return null;
		}
		if ( ! self::is_internal( (string) $parts['host'] ) || ! self::allowed_port( $parts['port'] ?? null ) ) {
			return null;
		}
		$path = isset( $parts['path'] ) && '' !== $parts['path'] ? (string) $parts['path'] : '/';
		$home = rtrim( (string) wp_parse_url( home_url( '/' ), PHP_URL_PATH ), '/' );
		$rel  = '' !== $home && 0 === stripos( $path, $home ) ? substr( $path, strlen( $home ) ) : $path;
		if ( preg_match( self::SKIP_PATHS, '' === $rel ? '/' : $rel ) ) {
			return null;
		}
		$clean = strtolower( (string) $parts['scheme'] ) . '://' . strtolower( (string) $parts['host'] ) . ( isset( $parts['port'] ) ? ':' . (int) $parts['port'] : '' ) . $path;
		if ( isset( $parts['query'] ) && '' !== $parts['query'] ) {
			$clean .= '?' . $parts['query'];
		}
		return strlen( $clean ) > 2000 ? null : $clean;
	}

	/**
	 * Port erlaubt? Nur ohne Port, 80, 443 oder der Port der Website selbst – sonst ließe sich
	 * über Links auf andere Dienste des eigenen Servers (z. B. :22) „anklopfen“.
	 *
	 * @param mixed $port Port aus wp_parse_url() oder null.
	 */
	public static function allowed_port( $port ): bool {
		if ( null === $port || '' === $port ) {
			return true;
		}
		$port = (int) $port;
		if ( in_array( $port, array( 80, 443 ), true ) ) {
			return true;
		}
		foreach ( array( home_url(), site_url() ) as $url ) {
			if ( (int) wp_parse_url( $url, PHP_URL_PORT ) === $port ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Gehört der Host zur eigenen Website (mit oder ohne „www.“)?
	 *
	 * @param string $host Host.
	 */
	public static function is_internal( string $host ): bool {
		static $own = null;
		if ( null === $own ) {
			$own = array();
			foreach ( array( home_url(), site_url() ) as $url ) {
				$h = strtolower( (string) wp_parse_url( $url, PHP_URL_HOST ) );
				if ( '' !== $h ) {
					$own[] = preg_replace( '/^www\./', '', $h );
				}
			}
		}
		return in_array( preg_replace( '/^www\./', '', strtolower( $host ) ), $own, true );
	}
}
