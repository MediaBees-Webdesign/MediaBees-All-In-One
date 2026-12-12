<?php
/**
 * Link-Prüfung: Telefon- und E-Mail-Links.
 *
 * Geprüft wird nur das Format – ob es die Nummer oder das Postfach gibt, lässt sich ohne
 * externen Dienst nicht feststellen. Die Funde laufen als eigene „Adressen“ durch die normale
 * Prüfung (gleiche Tabellen, gleiches Ausblenden):
 *
 *   tel:…              Telefon-Link, so wie er verlinkt ist
 *   mailto:…           E-Mail-Link (nur die Adresse, ohne ?subject=…)
 *   badhref:mail|tel:… Link ohne mailto:/tel: (z. B. href="info@firma.de")
 *   mismatch:…|…       sichtbarer Text zeigt eine andere Nummer/Adresse als der Link
 *   nolink:tel|mailto:… Nummer/Adresse steht im Text, ist aber nicht verlinkt (nur Hinweis)
 *
 * Fehler (Status broken): kaputter Link, „(0)“ in der Nummer, fehlendes tel:/mailto:.
 * Hinweise (Status format): Leer- und Trennzeichen, fehlende Ländervorwahl, Text ≠ Link, unverlinkt.
 *
 * @package MediaBees\AIO
 */

namespace MediaBees\AIO\Modules\Link_Checker;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Telefon und E-Mail.
 */
final class Contact {

	/**
	 * Ländervorwahl, mit der Nummern ohne Vorwahl verglichen werden.
	 */
	private const COUNTRY = '49';

	/**
	 * Höchstzahl unverlinkter Funde pro Quelle.
	 */
	private const MAX_TEXT = 20;

	/**
	 * Telefonnummer im Fließtext (mit +, 00 oder 0 am Anfang).
	 */
	private const PHONE_RE = '~(?<![\w+/.,-])(?:(?:\+|00)\d{1,3}(?:[ \t./-]*\(0\))?[ \t./-]*\(?\d[\d \t./()-]{4,}\d|0\(?\d[\d \t./()-]{4,}\d)(?![\w/,-])~u';

	/**
	 * E-Mail-Adresse im Fließtext.
	 */
	private const EMAIL_RE = '~(?<![\w.+-])[A-Z0-9._%+-]+@[A-Z0-9-]+(?:\.[A-Z0-9-]+)*\.[A-Z]{2,24}(?![\w-])~iu';

	/**
	 * Betrifft eine gespeicherte Adresse diese Prüfung?
	 *
	 * @param string $url Adresse.
	 */
	public static function handles( string $url ): bool {
		return (bool) preg_match( '~^(?:tel:|mailto:|badhref:|mismatch:|nolink:)~i', $url );
	}

	/**
	 * Fund aus Inhalten (Link mit Text) in Prüf-Einträge umwandeln; null = kein Telefon/E-Mail.
	 *
	 * @param array{url:string, kind:string, text:string} $item Fund.
	 * @return array<int, array{url:string, kind:string, text:string}>|null
	 */
	public static function from_link( array $item ): ?array {
		if ( 'image' === $item['kind'] ) {
			return null;
		}
		$raw  = trim( html_entity_decode( $item['url'], ENT_QUOTES | ENT_HTML5, 'UTF-8' ) );
		$text = $item['text'];
		$out  = array();

		if ( preg_match( '~^tel:(.*)$~is', $raw, $m ) ) {
			$number = trim( (string) preg_replace( '/\s+/u', ' ', rawurldecode( $m[1] ) ) );
			$out[]  = self::item( 'tel:' . $number, $item );
			$shown  = self::first_phone( $text );
			if ( null !== $shown && 'broken' !== self::check_tel( $number )['status'] && self::phone_key( $shown ) !== self::phone_key( $number ) ) {
				$out[] = self::item( 'mismatch:tel:' . $number . '|' . $shown, $item );
			}
			return $out;
		}

		if ( preg_match( '~^mailto:(.*)$~is', $raw, $m ) ) {
			$address = trim( rawurldecode( (string) strtok( $m[1], '?' ) ) );
			$out[]   = self::item( 'mailto:' . $address, $item );
			$shown   = self::first_email( $text );
			if ( null !== $shown && 'broken' !== self::check_mail( $address )['status'] && false === stripos( ',' . str_replace( ' ', '', $address ) . ',', ',' . $shown . ',' ) ) {
				$out[] = self::item( 'mismatch:mailto:' . strtolower( $address ) . '|' . strtolower( $shown ), $item );
			}
			return $out;
		}

		// Häufige Fehler: Adresse oder Nummer ohne mailto:/tel: verlinkt.
		if ( preg_match( '~^(?:https?://)?(?:www\.)?[^\s/@:]+@[^\s/@]+\.[a-z]{2,24}/?$~i', $raw ) || preg_match( '~^https?://mailto:~i', $raw ) ) {
			return array( self::item( 'badhref:mail:' . $raw, $item ) );
		}
		if ( preg_match( '~^\+?\d[\d\s()./-]*$~', $raw ) && strlen( (string) preg_replace( '/\D/', '', $raw ) ) >= 6 ) {
			return array( self::item( 'badhref:tel:' . $raw, $item ) );
		}
		return null;
	}

	/**
	 * Nummern und Adressen im Text, die nicht verlinkt sind.
	 *
	 * @param string $html HTML oder Text (Inhalte von <a> werden ignoriert).
	 * @return array<int, array{url:string, kind:string, text:string}>
	 */
	public static function from_text( string $html ): array {
		if ( '' === $html || ! preg_match( '~\d{3}|@~', $html ) ) {
			return array();
		}
		$text = (string) preg_replace( '~<(a|script|style|noscript)\b[^>]*>.*?</\1\s*>~is', ' ', $html );
		$text = html_entity_decode( wp_strip_all_tags( str_replace( array( '<br', '</p', '</li', '</div' ), array( "\n<br", "\n</p", "\n</li", "\n</div" ), $text ) ), ENT_QUOTES | ENT_HTML5, 'UTF-8' );
		$text = str_replace( "\xc2\xa0", ' ', $text );
		// Bankverbindungen (IBAN) entfernen, sonst sehen Teile davon wie Telefonnummern aus.
		$text = (string) preg_replace( '~\b[A-Z]{2}\d{2}(?:\s?[A-Z0-9]{4}){3,7}(?:\s?[A-Z0-9]{1,4})?\b~', ' ', $text );
		$out  = array();

		if ( preg_match_all( self::EMAIL_RE, $text, $mails ) ) {
			foreach ( $mails[0] as $mail ) {
				if ( preg_match( '~\.(?:png|jpe?g|gif|webp|svg|avif)$~i', $mail ) ) {
					continue;
				}
				$out[ 'm' . strtolower( $mail ) ] = array(
					'url'  => 'nolink:mailto:' . strtolower( $mail ),
					'kind' => 'text',
					'text' => $mail,
				);
			}
		}

		if ( preg_match_all( self::PHONE_RE, $text, $phones, PREG_OFFSET_CAPTURE ) ) {
			foreach ( $phones[0] as [ $phone, $offset ] ) {
				$phone = trim( $phone );
				if ( ! self::plausible_phone( $phone ) ) {
					continue;
				}
				// Faxnummern werden üblicherweise nicht verlinkt.
				$before = substr( $text, max( 0, $offset - 24 ), min( 24, $offset ) );
				if ( preg_match( '~fax~i', $before ) && ! preg_match( '~(?:tel|fon|mobil|handy)[^\n]*$~i', (string) preg_replace( '~^.*fax~is', '', $before ) ) ) {
					continue;
				}
				$key                = self::phone_key( $phone );
				$out[ 't' . $key ] = array(
					'url'  => 'nolink:tel:+' . $key,
					'kind' => 'text',
					'text' => $phone,
				);
			}
		}
		return array_slice( array_values( $out ), 0, self::MAX_TEXT );
	}

	/**
	 * Ergebnis für eine gespeicherte Adresse (wird statt einer Anfrage verwendet).
	 *
	 * @param string $url Adresse.
	 * @return array{status:string, code:int, final:string, message:string}
	 */
	public static function check( string $url ): array {
		if ( 0 === stripos( $url, 'tel:' ) ) {
			return self::check_tel( substr( $url, 4 ) );
		}
		if ( 0 === stripos( $url, 'mailto:' ) ) {
			return self::check_mail( substr( $url, 7 ) );
		}
		if ( 0 === stripos( $url, 'badhref:mail:' ) ) {
			return self::result( 'broken', __( 'E-Mail-Adresse ohne „mailto:“ verlinkt – der Link führt auf eine Seite, die es nicht gibt.', 'mediabees-all-in-one' ) );
		}
		if ( 0 === stripos( $url, 'badhref:tel:' ) ) {
			return self::result( 'broken', __( 'Telefonnummer ohne „tel:“ verlinkt – der Link führt auf eine Seite, die es nicht gibt.', 'mediabees-all-in-one' ) );
		}
		if ( preg_match( '~^mismatch:(tel|mailto):(.*)\|(.*)$~s', $url, $m ) ) {
			return self::result(
				'format',
				'tel' === $m[1]
					/* translators: 1: sichtbare Nummer, 2: verlinkte Nummer */
					? sprintf( __( 'Im Text steht „%1$s“, verlinkt ist aber %2$s.', 'mediabees-all-in-one' ), $m[3], $m[2] )
					/* translators: 1: sichtbare Adresse, 2: verlinkte Adresse */
					: sprintf( __( 'Im Text steht „%1$s“, verlinkt ist aber %2$s.', 'mediabees-all-in-one' ), $m[3], $m[2] )
			);
		}
		if ( 0 === stripos( $url, 'nolink:tel:' ) ) {
			return self::result( 'format', __( 'Telefonnummer steht im Text, ist aber nicht verlinkt (tel:).', 'mediabees-all-in-one' ) );
		}
		if ( 0 === stripos( $url, 'nolink:mailto:' ) ) {
			return self::result( 'format', __( 'E-Mail-Adresse steht im Text, ist aber nicht verlinkt (mailto:).', 'mediabees-all-in-one' ) );
		}
		return self::result( 'unknown', '' );
	}

	/**
	 * Telefon-Link prüfen.
	 *
	 * @param string $number Teil nach „tel:“.
	 */
	private static function check_tel( string $number ): array {
		$number = trim( $number );
		if ( '' === $number ) {
			return self::result( 'broken', __( 'Telefon-Link ohne Nummer.', 'mediabees-all-in-one' ) );
		}
		if ( preg_match( '~\p{L}~u', $number ) ) {
			return self::result( 'broken', __( 'Telefon-Link enthält Buchstaben – hier steht keine Telefonnummer.', 'mediabees-all-in-one' ) );
		}
		if ( preg_match( '~[^\d\s+()./-]~', $number ) ) {
			return self::result( 'broken', __( 'Telefon-Link enthält ungültige Zeichen.', 'mediabees-all-in-one' ) );
		}
		$clean = self::suggest_tel( $number );
		if ( preg_match( '~\(\s*0\s*\)~', $number ) ) {
			/* translators: %s: korrigierte Nummer */
			return self::result( 'broken', sprintf( __( '„(0)“ in der Nummer – damit wird eine falsche Nummer gewählt. Richtig: tel:%s', 'mediabees-all-in-one' ), $clean ) );
		}
		if ( substr_count( $number, '+' ) > 1 || ( false !== strpos( $number, '+' ) && 0 !== strpos( $number, '+' ) ) ) {
			return self::result( 'broken', __( 'Das „+“ darf nur ganz vorne stehen.', 'mediabees-all-in-one' ) );
		}
		$digits = strlen( (string) preg_replace( '/\D/', '', $number ) );
		if ( $digits < 5 ) {
			return self::result( 'broken', __( 'Die Nummer ist zu kurz.', 'mediabees-all-in-one' ) );
		}
		if ( $digits > 15 ) {
			return self::result( 'broken', __( 'Die Nummer ist zu lang (höchstens 15 Ziffern).', 'mediabees-all-in-one' ) );
		}
		$notes = array();
		if ( ! preg_match( '~^(?:\+|00)~', $number ) ) {
			$notes[] = __( 'Ohne Ländervorwahl – aus dem Ausland nicht erreichbar.', 'mediabees-all-in-one' );
		}
		if ( preg_match( '~[\s()./-]~', $number ) ) {
			$notes[] = __( 'Enthält Leer- oder Trennzeichen.', 'mediabees-all-in-one' );
		}
		if ( $notes ) {
			/* translators: %s: Vorschlag */
			$notes[] = sprintf( __( 'Sauber wäre: tel:%s', 'mediabees-all-in-one' ), $clean );
			return self::result( 'format', implode( ' ', $notes ) );
		}
		return self::result( 'ok', '' );
	}

	/**
	 * E-Mail-Link prüfen.
	 *
	 * @param string $address Teil nach „mailto:“ (ohne ?…).
	 */
	private static function check_mail( string $address ): array {
		$address = trim( $address );
		if ( '' === $address ) {
			return self::result( 'broken', __( 'E-Mail-Link ohne Adresse.', 'mediabees-all-in-one' ) );
		}
		if ( 0 === stripos( $address, 'mailto:' ) ) {
			return self::result( 'broken', __( '„mailto:“ steht doppelt im Link.', 'mediabees-all-in-one' ) );
		}
		foreach ( explode( ',', $address ) as $one ) {
			$one = trim( $one );
			if ( preg_match( '~\s~', $one ) ) {
				/* translators: %s: Adresse */
				return self::result( 'broken', sprintf( __( '„%s“ enthält ein Leerzeichen.', 'mediabees-all-in-one' ), $one ) );
			}
			if ( '' === $one || ! is_email( $one ) || ! preg_match( '~\.[a-z]{2,24}$~i', $one ) ) {
				/* translators: %s: Adresse */
				return self::result( 'broken', sprintf( __( '„%s“ ist keine gültige E-Mail-Adresse.', 'mediabees-all-in-one' ), $one ) );
			}
		}
		return self::result( 'ok', '' );
	}

	/**
	 * Anzeige einer gespeicherten Adresse in der Ergebnisliste.
	 *
	 * @param string $url Adresse.
	 */
	public static function display( string $url ): string {
		if ( preg_match( '~^mismatch:(tel|mailto):(.*)\|(.*)$~s', $url, $m ) ) {
			return $m[1] . ':' . $m[2];
		}
		if ( preg_match( '~^badhref:(?:mail|tel):(.*)$~s', $url, $m ) ) {
			return $m[1];
		}
		if ( preg_match( '~^nolink:(?:tel|mailto):(.*)$~s', $url, $m ) ) {
			return $m[1];
		}
		return $url;
	}

	/**
	 * Kategorie einer gespeicherten Adresse (für Zählung im Go-Live-Check).
	 *
	 * @param string $url Adresse.
	 */
	public static function is_contact( string $url ): bool {
		return self::handles( $url );
	}

	/**
	 * Erste Telefonnummer in einem Text oder null.
	 *
	 * @param string $text Text.
	 */
	private static function first_phone( string $text ): ?string {
		if ( preg_match( self::PHONE_RE, str_replace( "\xc2\xa0", ' ', $text ), $m ) && self::plausible_phone( trim( $m[0] ) ) ) {
			return trim( $m[0] );
		}
		return null;
	}

	/**
	 * Erste E-Mail-Adresse in einem Text oder null.
	 *
	 * @param string $text Text.
	 */
	private static function first_email( string $text ): ?string {
		return preg_match( self::EMAIL_RE, $text, $m ) ? strtolower( $m[0] ) : null;
	}

	/**
	 * Sieht ein Treffer wirklich nach Telefonnummer aus (kein Datum, keine Uhrzeit)?
	 *
	 * @param string $phone Treffer.
	 */
	private static function plausible_phone( string $phone ): bool {
		$digits = strlen( (string) preg_replace( '/\D/', '', $phone ) );
		if ( $digits < 7 || $digits > 16 ) {
			return false;
		}
		// Datum (01.02.2026) und Uhrzeiten (09.00 - 18.00).
		if ( preg_match( '~^\d{1,2}\.\d{1,2}\.\d{2,4}~', $phone ) || preg_match( '~\d{1,2}[.:]\d{2}\s*-\s*\d{1,2}[.:]\d{2}~', $phone ) ) {
			return false;
		}
		// Nummern mit 0 vorne und Punkten sind fast immer Daten oder Beträge.
		if ( '0' === $phone[0] && false !== strpos( $phone, '.' ) && ! preg_match( '~^0\d{2,5}[ ./]\d{3,}~', $phone ) ) {
			return false;
		}
		return true;
	}

	/**
	 * Vergleichswert einer Nummer: nur Ziffern, mit Ländervorwahl, ohne „(0)“.
	 *
	 * @param string $number Nummer.
	 */
	public static function phone_key( string $number ): string {
		$number = (string) preg_replace( '~\(\s*0\s*\)~', '', $number );
		$plus   = 0 === strpos( ltrim( $number ), '+' );
		$digits = (string) preg_replace( '/\D/', '', $number );
		if ( '' === $digits ) {
			return '';
		}
		if ( $plus ) {
			return $digits;
		}
		if ( 0 === strpos( $digits, '00' ) ) {
			return substr( $digits, 2 );
		}
		if ( 0 === strpos( $digits, '0' ) ) {
			return self::COUNTRY . substr( $digits, 1 );
		}
		return $digits;
	}

	/**
	 * Saubere Schreibweise für einen Telefon-Link.
	 *
	 * @param string $number Nummer.
	 */
	private static function suggest_tel( string $number ): string {
		$key = self::phone_key( $number );
		return '' !== $key ? '+' . $key : '';
	}

	/**
	 * Eintrag bauen.
	 *
	 * @param string                                       $url  Adresse.
	 * @param array{url:string, kind:string, text:string} $item Fund.
	 * @return array{url:string, kind:string, text:string}
	 */
	private static function item( string $url, array $item ): array {
		return array(
			'url'  => $url,
			'kind' => $item['kind'],
			'text' => $item['text'],
		);
	}

	/**
	 * Ergebnis.
	 *
	 * @param string $status  ok, format, broken.
	 * @param string $message Hinweis.
	 * @return array{status:string, code:int, final:string, message:string}
	 */
	private static function result( string $status, string $message ): array {
		return array(
			'status'  => $status,
			'code'    => 0,
			'final'   => '',
			'message' => $message,
		);
	}
}
