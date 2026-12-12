<?php
/**
 * Echte IP-Adresse des Besuchers ermitteln – für Statistik und Login-Schutz.
 *
 * Weitergeleitete Adressen (X-Forwarded-For usw.) zählen nur, wenn die Anfrage von einem
 * Proxy im eigenen Netz bzw. von Cloudflare kommt – sonst ließen sie sich frei erfinden.
 *
 * @package MediaBees\AIO
 */

namespace MediaBees\AIO;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * IP-Hilfsfunktionen.
 */
final class Client_Ip {

	/**
	 * Cloudflare-Adressbereiche: Nur von dort wird CF-Connecting-IP vertraut.
	 */
	private const CLOUDFLARE = array(
		'173.245.48.0/20',
		'103.21.244.0/22',
		'103.22.200.0/22',
		'103.31.4.0/22',
		'141.101.64.0/18',
		'108.162.192.0/18',
		'190.93.240.0/20',
		'188.114.96.0/20',
		'197.234.240.0/22',
		'198.41.128.0/17',
		'162.158.0.0/15',
		'104.16.0.0/13',
		'104.24.0.0/14',
		'172.64.0.0/13',
		'131.0.72.0/22',
		'2400:cb00::/32',
		'2606:4700::/32',
		'2803:f800::/32',
		'2405:b500::/32',
		'2405:8100::/32',
		'2a06:98c0::/29',
		'2c0f:f248::/32',
	);

	/**
	 * IP-Adresse des Besuchers (oder '').
	 *
	 * - Kommt die Anfrage von Cloudflare, gilt CF-Connecting-IP.
	 * - Kommt sie von einem Proxy im eigenen Netz (private Adresse, z. B. nginx vor Apache),
	 *   gilt in X-Forwarded-For die letzte Adresse, die kein interner Proxy ist (die Einträge
	 *   links davon kann jeder Absender frei erfinden). X-Real-IP nur, wenn es keine
	 *   X-Forwarded-For gibt.
	 * - Sonst gilt REMOTE_ADDR. Andere Kopfzeilen werden nie geglaubt.
	 */
	public static function get(): string {
		$remote = isset( $_SERVER['REMOTE_ADDR'] ) && is_string( $_SERVER['REMOTE_ADDR'] ) ? self::normalize( sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) ) : '';
		$ip     = $remote;
		if ( '' !== $ip ) {
			if ( self::in_ranges( $ip, self::CLOUDFLARE ) ) {
				$cf = self::header( 'HTTP_CF_CONNECTING_IP' );
				$cf = '' !== $cf ? self::normalize( trim( explode( ',', $cf )[0] ) ) : '';
				if ( '' !== $cf ) {
					$ip = $cf;
				}
			} elseif ( ! self::is_public( $ip ) ) {
				// Zuerst X-Forwarded-For: Jeder Proxy hängt die Adresse, von der er die Anfrage bekam,
				// hinten an – der rechteste öffentliche Eintrag stammt also vom eigenen Proxy.
				// X-Real-IP nur als Ersatz: Setzt der Proxy sie nicht selbst, käme sie vom Besucher.
				$chain = array_reverse( array_map( 'trim', explode( ',', self::header( 'HTTP_X_FORWARDED_FOR' ) ) ) );
				$found = '';
				foreach ( $chain as $entry ) {
					$entry = self::normalize( $entry );
					if ( '' === $entry ) {
						break;
					}
					if ( self::is_public( $entry ) ) {
						$found = $entry;
						break;
					}
					// Interner Proxy: weiter nach links.
				}
				if ( '' === $found && '' === trim( self::header( 'HTTP_X_FORWARDED_FOR' ) ) ) {
					$real  = self::normalize( trim( self::header( 'HTTP_X_REAL_IP' ) ) );
					$found = '' !== $real && self::is_public( $real ) ? $real : '';
				}
				if ( '' !== $found ) {
					$ip = $found;
				}
			}
		}

		/**
		 * IP-Adresse des Besuchers anpassen (z. B. hinter einem eigenen Proxy mit öffentlicher Adresse).
		 *
		 * @param string $ip     Ermittelte IP-Adresse.
		 * @param string $remote REMOTE_ADDR.
		 */
		$ip = self::normalize( (string) apply_filters( 'mbaio_client_ip', $ip, $remote ) );
		return $ip;
	}

	/**
	 * Kopfzeile lesen.
	 *
	 * @param string $key Schlüssel in $_SERVER.
	 */
	private static function header( string $key ): string {
		return isset( $_SERVER[ $key ] ) && is_string( $_SERVER[ $key ] ) ? sanitize_text_field( wp_unslash( $_SERVER[ $key ] ) ) : '';
	}

	/**
	 * Öffentliche Adresse (kein privates/reserviertes Netz)?
	 *
	 * @param string $ip IP-Adresse.
	 */
	private static function is_public( string $ip ): bool {
		return false !== filter_var( $ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE );
	}

	/**
	 * Gültige IP oder ''. IPv4-Adressen in IPv6-Schreibweise (::ffff:1.2.3.4) werden zu IPv4.
	 *
	 * @param string $ip Eingabe.
	 */
	public static function normalize( string $ip ): string {
		$ip = trim( $ip );
		if ( ! filter_var( $ip, FILTER_VALIDATE_IP ) ) {
			return '';
		}
		if ( filter_var( $ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6 ) ) {
			$packed = inet_pton( $ip );
			if ( false !== $packed && 16 === strlen( $packed ) && str_repeat( "\0", 10 ) . "\xff\xff" === substr( $packed, 0, 12 ) ) {
				return (string) inet_ntop( substr( $packed, 12 ) );
			}
			return strtolower( (string) inet_ntop( (string) $packed ) );
		}
		return $ip;
	}

	/**
	 * IPv6-Adresse auf ihr /64-Netz kürzen (ein Anschluss bekommt meist ein ganzes /64-Netz
	 * und kann darin beliebig wechseln). IPv4 bleibt unverändert.
	 *
	 * @param string $ip IP-Adresse.
	 */
	public static function network( string $ip ): string {
		$ip = self::normalize( $ip );
		if ( filter_var( $ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6 ) ) {
			$packed = inet_pton( $ip );
			if ( false !== $packed ) {
				return (string) inet_ntop( substr( $packed, 0, 8 ) . str_repeat( "\0", 8 ) );
			}
		}
		return $ip;
	}

	/**
	 * Liegt die IP-Adresse in einem der Netze? Einträge ohne „/“ gelten als einzelne Adresse.
	 *
	 * @param string   $ip     IP-Adresse.
	 * @param string[] $ranges Netze in CIDR-Schreibweise oder einzelne Adressen.
	 */
	public static function in_ranges( string $ip, array $ranges ): bool {
		$packed = inet_pton( $ip );
		if ( false === $packed ) {
			return false;
		}
		foreach ( $ranges as $range ) {
			$range = trim( (string) $range );
			if ( '' === $range ) {
				continue;
			}
			$parts      = explode( '/', $range, 2 );
			$net_packed = inet_pton( $parts[0] );
			if ( false === $net_packed || strlen( $net_packed ) !== strlen( $packed ) ) {
				continue;
			}
			$max  = strlen( $packed ) * 8;
			$bits = isset( $parts[1] ) && ctype_digit( $parts[1] ) ? min( $max, (int) $parts[1] ) : $max;
			if ( ! isset( $parts[1] ) || ctype_digit( $parts[1] ) ) {
				$bytes = intdiv( $bits, 8 );
				if ( substr( $packed, 0, $bytes ) !== substr( $net_packed, 0, $bytes ) ) {
					continue;
				}
				$rest = $bits % 8;
				if ( 0 === $rest ) {
					return true;
				}
				$mask = ( 0xFF << ( 8 - $rest ) ) & 0xFF;
				if ( ( ord( $packed[ $bytes ] ) & $mask ) === ( ord( $net_packed[ $bytes ] ) & $mask ) ) {
					return true;
				}
			}
		}
		return false;
	}

	/**
	 * Ist der Eintrag eine gültige IP-Adresse oder ein gültiges Netz (CIDR)?
	 *
	 * @param string $entry Eintrag.
	 */
	public static function valid_range( string $entry ): bool {
		$parts = explode( '/', trim( $entry ), 2 );
		if ( ! filter_var( $parts[0], FILTER_VALIDATE_IP ) ) {
			return false;
		}
		if ( ! isset( $parts[1] ) ) {
			return true;
		}
		$max = false !== strpos( $parts[0], ':' ) ? 128 : 32;
		return ctype_digit( $parts[1] ) && (int) $parts[1] >= 8 && (int) $parts[1] <= $max;
	}
}
