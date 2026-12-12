<?php
/**
 * Strukturierte Daten (schema.org, JSON-LD): Firmenangaben als „Organization“ oder
 * „LocalBusiness“ mit Adresse, Öffnungszeiten, Logo und Profilen – plus „WebSite“.
 *
 * Die Angaben stehen nur auf der Startseite. Google empfiehlt das so und es hält
 * alle anderen Seiten schlank.
 *
 * @package MediaBees\AIO
 */

namespace MediaBees\AIO\Modules\Seo;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Strukturierte Daten.
 */
final class Schema {

	/**
	 * Wochentage (Schlüssel => schema.org-Name).
	 */
	public const DAYS = array(
		'mo' => 'Monday',
		'tu' => 'Tuesday',
		'we' => 'Wednesday',
		'th' => 'Thursday',
		'fr' => 'Friday',
		'sa' => 'Saturday',
		'su' => 'Sunday',
	);

	/**
	 * Zeitspannen pro Tag (z. B. vormittags und nachmittags).
	 */
	public const RANGES_PER_DAY = 2;

	/**
	 * Maximale Anzahl Profil-Links.
	 */
	public const MAX_PROFILES = 10;

	/**
	 * Hooks registrieren.
	 */
	public function register(): void {
		add_action( 'wp_head', array( $this, 'print_json_ld' ), 50 );
	}

	/**
	 * Unternehmensarten (schema.org-Typ => Beschriftung). Alles außer „Organization“
	 * ist ein lokales Unternehmen (LocalBusiness oder eine Unterart davon).
	 *
	 * @return array<string, string>
	 */
	public static function types(): array {
		return array(
			'Organization'                => __( 'Unternehmen ohne Ladenlokal / nur online (Organization)', 'mediabees-all-in-one' ),
			'LocalBusiness'               => __( 'Lokales Unternehmen – allgemein (LocalBusiness)', 'mediabees-all-in-one' ),
			'ProfessionalService'         => __( 'Dienstleister, Agentur, Büro', 'mediabees-all-in-one' ),
			'HomeAndConstructionBusiness' => __( 'Handwerk und Bau – allgemein', 'mediabees-all-in-one' ),
			'Electrician'                 => __( 'Elektriker', 'mediabees-all-in-one' ),
			'Plumber'                     => __( 'Sanitär, Installateur', 'mediabees-all-in-one' ),
			'HVACBusiness'                => __( 'Heizung, Lüftung, Klima', 'mediabees-all-in-one' ),
			'RoofingContractor'           => __( 'Dachdecker', 'mediabees-all-in-one' ),
			'HousePainter'                => __( 'Maler', 'mediabees-all-in-one' ),
			'GeneralContractor'           => __( 'Bauunternehmen', 'mediabees-all-in-one' ),
			'AutoRepair'                  => __( 'Kfz-Werkstatt', 'mediabees-all-in-one' ),
			'AutoDealer'                  => __( 'Autohaus', 'mediabees-all-in-one' ),
			'HairSalon'                   => __( 'Friseur', 'mediabees-all-in-one' ),
			'BeautySalon'                 => __( 'Kosmetikstudio', 'mediabees-all-in-one' ),
			'HealthClub'                  => __( 'Fitnessstudio', 'mediabees-all-in-one' ),
			'Physician'                   => __( 'Arztpraxis', 'mediabees-all-in-one' ),
			'Dentist'                     => __( 'Zahnarztpraxis', 'mediabees-all-in-one' ),
			'Physiotherapy'               => __( 'Physiotherapie', 'mediabees-all-in-one' ),
			'Attorney'                    => __( 'Rechtsanwalt, Kanzlei', 'mediabees-all-in-one' ),
			'AccountingService'           => __( 'Steuerberatung, Buchhaltung', 'mediabees-all-in-one' ),
			'InsuranceAgency'             => __( 'Versicherungsagentur', 'mediabees-all-in-one' ),
			'RealEstateAgent'             => __( 'Immobilienmakler', 'mediabees-all-in-one' ),
			'Restaurant'                  => __( 'Restaurant', 'mediabees-all-in-one' ),
			'CafeOrCoffeeShop'            => __( 'Café', 'mediabees-all-in-one' ),
			'Bakery'                      => __( 'Bäckerei', 'mediabees-all-in-one' ),
			'Store'                       => __( 'Geschäft, Laden', 'mediabees-all-in-one' ),
			'Hotel'                       => __( 'Hotel', 'mediabees-all-in-one' ),
			'TravelAgency'                => __( 'Reisebüro', 'mediabees-all-in-one' ),
			'ChildCare'                   => __( 'Kinderbetreuung', 'mediabees-all-in-one' ),
		);
	}

	/**
	 * Ist der Typ ein lokales Unternehmen (mit Öffnungszeiten usw.)?
	 *
	 * @param string $type schema.org-Typ.
	 */
	public static function is_local( string $type ): bool {
		return '' !== $type && 'Organization' !== $type && array_key_exists( $type, self::types() );
	}

	/**
	 * Wochentage mit deutscher Beschriftung.
	 *
	 * @return array<string, string>
	 */
	public static function day_labels(): array {
		return array(
			'mo' => __( 'Montag', 'mediabees-all-in-one' ),
			'tu' => __( 'Dienstag', 'mediabees-all-in-one' ),
			'we' => __( 'Mittwoch', 'mediabees-all-in-one' ),
			'th' => __( 'Donnerstag', 'mediabees-all-in-one' ),
			'fr' => __( 'Freitag', 'mediabees-all-in-one' ),
			'sa' => __( 'Samstag', 'mediabees-all-in-one' ),
			'su' => __( 'Sonntag', 'mediabees-all-in-one' ),
		);
	}

	/* ---------------------------------------------------------------------
	 * Bereinigung
	 * ------------------------------------------------------------------- */

	/**
	 * Unternehmensart bereinigen ('' = keine strukturierten Daten).
	 *
	 * @param mixed $value Rohwert.
	 */
	public static function sanitize_type( $value ): string {
		return is_string( $value ) && array_key_exists( $value, self::types() ) ? $value : '';
	}

	/**
	 * Leere Firmenangaben.
	 *
	 * @return array<string, mixed>
	 */
	public static function default_org(): array {
		return array(
			'name'        => '',
			'logo'        => 0,
			'phone'       => '',
			'email'       => '',
			'street'      => '',
			'postal_code' => '',
			'city'        => '',
			'region'      => '',
			'country'     => 'DE',
			'latitude'    => '',
			'longitude'   => '',
			'price_range' => '',
			'profiles'    => array(),
			'hours'       => array(),
		);
	}

	/**
	 * Firmenangaben bereinigen (idempotent: gespeicherte Werte bleiben unverändert).
	 *
	 * @param mixed $value Rohwert.
	 * @return array<string, mixed>
	 */
	public static function sanitize_org( $value ): array {
		$value = is_array( $value ) ? $value : array();

		$email = self::text( $value['email'] ?? '', 100 );
		$email = sanitize_email( $email );

		$country = strtoupper( self::text( $value['country'] ?? '', 2 ) );
		if ( ! preg_match( '/^[A-Z]{2}$/', $country ) ) {
			$country = 'DE';
		}

		return array(
			'name'        => self::text( $value['name'] ?? '', 200 ),
			'logo'        => Meta::sanitize_image( $value['logo'] ?? 0 ),
			'phone'       => self::phone( $value['phone'] ?? '' ),
			'email'       => is_email( $email ) ? $email : '',
			'street'      => self::text( $value['street'] ?? '', 200 ),
			'postal_code' => (string) preg_replace( '/[^A-Za-z0-9 \-]/', '', self::text( $value['postal_code'] ?? '', 12 ) ),
			'city'        => self::text( $value['city'] ?? '', 100 ),
			'region'      => self::text( $value['region'] ?? '', 100 ),
			'country'     => $country,
			'latitude'    => self::coordinate( $value['latitude'] ?? '', 90 ),
			'longitude'   => self::coordinate( $value['longitude'] ?? '', 180 ),
			'price_range' => self::text( $value['price_range'] ?? '', 30 ),
			'profiles'    => self::profiles( $value['profiles'] ?? array() ),
			'hours'       => self::hours( $value['hours'] ?? array() ),
		);
	}

	/**
	 * Einzeiliger Text.
	 *
	 * @param mixed $raw Eingabe.
	 * @param int   $max Höchstlänge.
	 */
	private static function text( $raw, int $max ): string {
		if ( ! is_scalar( $raw ) ) {
			return '';
		}
		return mb_substr( trim( sanitize_text_field( (string) $raw ) ), 0, $max );
	}

	/**
	 * Telefonnummer: nur Ziffern, Leerzeichen und + ( ) / - .
	 *
	 * @param mixed $raw Eingabe.
	 */
	private static function phone( $raw ): string {
		$phone = (string) preg_replace( '/[^0-9+()\/\-. ]/', '', self::text( $raw, 40 ) );
		$phone = trim( (string) preg_replace( '/\s+/', ' ', $phone ) );
		return preg_match( '/\d{3,}/', str_replace( array( ' ', '-', '/', '.', '(', ')' ), '', $phone ) ) ? $phone : '';
	}

	/**
	 * Koordinate (Komma oder Punkt), begrenzt, als Text mit höchstens 6 Nachkommastellen.
	 *
	 * @param mixed $raw   Eingabe.
	 * @param int   $limit Betrag des Grenzwerts (90 oder 180).
	 */
	private static function coordinate( $raw, int $limit ): string {
		if ( ! is_scalar( $raw ) ) {
			return '';
		}
		$raw = str_replace( ',', '.', trim( (string) $raw ) );
		if ( '' === $raw || ! is_numeric( $raw ) ) {
			return '';
		}
		$number = (float) $raw;
		if ( ! is_finite( $number ) || abs( $number ) > $limit ) {
			return '';
		}
		$text = rtrim( rtrim( number_format( $number, 6, '.', '' ), '0' ), '.' );
		return '-0' === $text ? '0' : $text;
	}

	/**
	 * Profil-Links (Text mit einer Adresse pro Zeile oder Liste): nur http(s), ohne Duplikate.
	 *
	 * @param mixed $raw Eingabe.
	 * @return string[]
	 */
	public static function profiles( $raw ): array {
		if ( is_string( $raw ) ) {
			$raw = preg_split( '/[\r\n]+/', $raw );
		}
		if ( ! is_array( $raw ) ) {
			return array();
		}
		$urls = array();
		foreach ( $raw as $url ) {
			if ( ! is_string( $url ) ) {
				continue;
			}
			$url = esc_url_raw( trim( $url ), array( 'http', 'https' ) );
			if ( '' === $url || strlen( $url ) > 500 ) {
				continue;
			}
			$host = wp_parse_url( $url, PHP_URL_HOST );
			if ( ! is_string( $host ) || '' === $host ) {
				continue;
			}
			$urls[ strtolower( untrailingslashit( $url ) ) ] = $url;
			if ( count( $urls ) >= self::MAX_PROFILES ) {
				break;
			}
		}
		return array_values( $urls );
	}

	/**
	 * Uhrzeit „HH:MM“ (Sekunden werden abgeschnitten) oder ''.
	 *
	 * @param mixed $raw Eingabe.
	 */
	private static function time( $raw ): string {
		if ( ! is_string( $raw ) ) {
			return '';
		}
		$raw = trim( str_replace( '.', ':', $raw ) );
		if ( preg_match( '/^(\d{1,2}):([0-5]\d)(?::[0-5]\d)?$/', $raw, $m ) && (int) $m[1] <= 23 ) {
			return sprintf( '%02d:%s', (int) $m[1], $m[2] );
		}
		return '';
	}

	/**
	 * Öffnungszeiten: pro Tag bis zu zwei Spannen mit Beginn und Ende.
	 * Unvollständige oder gleiche Zeiten werden verworfen; ein Ende vor dem Beginn
	 * bedeutet „bis nach Mitternacht“ (so versteht es auch Google).
	 *
	 * @param mixed $raw Eingabe.
	 * @return array<string, array<int, array{open:string, close:string}>>
	 */
	public static function hours( $raw ): array {
		$raw    = is_array( $raw ) ? $raw : array();
		$result = array();
		foreach ( array_keys( self::DAYS ) as $day ) {
			$ranges = isset( $raw[ $day ] ) && is_array( $raw[ $day ] ) ? $raw[ $day ] : array();
			$clean  = array();
			foreach ( array_slice( array_values( $ranges ), 0, self::RANGES_PER_DAY ) as $range ) {
				if ( ! is_array( $range ) ) {
					continue;
				}
				$open  = self::time( $range['open'] ?? '' );
				$close = self::time( $range['close'] ?? '' );
				if ( '' === $open || '' === $close || $open === $close ) {
					continue;
				}
				$clean[] = array(
					'open'  => $open,
					'close' => $close,
				);
			}
			if ( $clean ) {
				$result[ $day ] = $clean;
			}
		}
		return $result;
	}

	/* ---------------------------------------------------------------------
	 * Ausgabe
	 * ------------------------------------------------------------------- */

	/**
	 * JSON-LD im Seitenkopf der Startseite.
	 */
	public function print_json_ld(): void {
		if ( Conflict_Detector::has_conflict() || ! is_front_page() || is_paged() ) {
			return;
		}
		$graph = self::graph( Seo_Module::settings() );
		if ( null === $graph ) {
			return;
		}
		echo '<script type="application/ld+json">' . self::encode( $graph ) . '</script>' . "\n"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- JSON mit JSON_HEX_TAG/AMP, kann das Script-Element nicht verlassen.
	}

	/**
	 * JSON sicher für ein <script>-Element kodieren.
	 *
	 * @param array<string, mixed> $data Daten.
	 * @param bool                 $pretty Lesbar formatieren (für die Vorschau im Backend).
	 */
	public static function encode( array $data, bool $pretty = false ): string {
		$flags = JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP;
		if ( $pretty ) {
			$flags |= JSON_PRETTY_PRINT;
		}
		$json = wp_json_encode( $data, $flags );
		return is_string( $json ) ? $json : '{}';
	}

	/**
	 * Logo: eigenes Logo, sonst das Logo des Themes (Customizer/Elementor), sonst das Website-Icon.
	 *
	 * @param array<string, mixed> $org Firmenangaben.
	 * @return array{url:string, width:int, height:int}|null
	 */
	public static function logo( array $org ): ?array {
		$candidates = array(
			(int) ( $org['logo'] ?? 0 ),
			(int) get_theme_mod( 'custom_logo', 0 ),
			(int) get_option( 'site_icon', 0 ),
		);
		foreach ( $candidates as $id ) {
			if ( $id <= 0 || ! wp_attachment_is_image( $id ) ) {
				continue;
			}
			$src = wp_get_attachment_image_src( $id, 'full' );
			if ( is_array( $src ) && ! empty( $src[0] ) ) {
				return array(
					'url'    => (string) $src[0],
					'width'  => (int) $src[1],
					'height' => (int) $src[2],
				);
			}
		}
		return null;
	}

	/**
	 * Vollständige Daten (@graph) oder null, wenn ausgeschaltet.
	 *
	 * @param array<string, mixed> $settings SEO-Einstellungen.
	 * @return array<string, mixed>|null
	 */
	public static function graph( array $settings ): ?array {
		$type = self::sanitize_type( $settings['schema_type'] ?? '' );
		if ( '' === $type ) {
			return null;
		}
		$org   = self::sanitize_org( $settings['org'] ?? array() );
		$home  = home_url( '/' );
		$name  = '' !== $org['name'] ? $org['name'] : Meta::site_name();
		$local = self::is_local( $type );

		$entity = array(
			'@type' => $type,
			'@id'   => $home . '#organization',
			'name'  => $name,
			'url'   => $home,
		);

		$logo = self::logo( $org );
		if ( $logo ) {
			$entity['logo'] = array_filter(
				array(
					'@type'  => 'ImageObject',
					'url'    => $logo['url'],
					'width'  => $logo['width'] > 0 ? $logo['width'] : null,
					'height' => $logo['height'] > 0 ? $logo['height'] : null,
				)
			);
			if ( $local ) {
				$entity['image'] = $logo['url'];
			}
		}

		$tagline = Text::single_line( Meta::tagline() );
		if ( '' !== $tagline ) {
			$entity['description'] = $tagline;
		}
		if ( '' !== $org['phone'] ) {
			$entity['telephone'] = $org['phone'];
		}
		if ( '' !== $org['email'] ) {
			$entity['email'] = $org['email'];
		}

		$address = array_filter(
			array(
				'streetAddress'   => $org['street'],
				'postalCode'      => $org['postal_code'],
				'addressLocality' => $org['city'],
				'addressRegion'   => $org['region'],
			),
			'strlen'
		);
		if ( $address ) {
			$entity['address'] = array( '@type' => 'PostalAddress' ) + $address + array( 'addressCountry' => $org['country'] );
		}

		if ( $local ) {
			if ( '' !== $org['latitude'] && '' !== $org['longitude'] ) {
				$entity['geo'] = array(
					'@type'     => 'GeoCoordinates',
					'latitude'  => (float) $org['latitude'],
					'longitude' => (float) $org['longitude'],
				);
			}
			$hours = self::opening_hours( $org['hours'] );
			if ( $hours ) {
				$entity['openingHoursSpecification'] = $hours;
			}
			if ( '' !== $org['price_range'] ) {
				$entity['priceRange'] = $org['price_range'];
			}
		}

		if ( $org['profiles'] ) {
			$entity['sameAs'] = $org['profiles'];
		}

		$language = preg_match( '/^([a-z]{2,3})(?:_([A-Z]{2}))?/', get_locale(), $m ) ? $m[1] . ( isset( $m[2] ) ? '-' . $m[2] : '' ) : 'de-DE';

		$website = array(
			'@type'      => 'WebSite',
			'@id'        => $home . '#website',
			'url'        => $home,
			'name'       => Meta::site_name(),
			'inLanguage' => $language,
			'publisher'  => array( '@id' => $home . '#organization' ),
		);

		return array(
			'@context' => 'https://schema.org',
			'@graph'   => array( $entity, $website ),
		);
	}

	/**
	 * Öffnungszeiten als schema.org-Liste; Tage mit gleichen Zeiten werden zusammengefasst.
	 *
	 * @param array<string, array<int, array{open:string, close:string}>> $hours Bereinigte Zeiten.
	 * @return array<int, array<string, mixed>>
	 */
	public static function opening_hours( array $hours ): array {
		$groups = array();
		foreach ( self::DAYS as $key => $day ) {
			foreach ( $hours[ $key ] ?? array() as $range ) {
				$id = $range['open'] . '-' . $range['close'];
				if ( ! isset( $groups[ $id ] ) ) {
					$groups[ $id ] = array(
						'@type'     => 'OpeningHoursSpecification',
						'dayOfWeek' => array(),
						'opens'     => $range['open'],
						'closes'    => $range['close'],
					);
				}
				$groups[ $id ]['dayOfWeek'][] = $day;
			}
		}
		return array_values( $groups );
	}

	/**
	 * Hinweise zu fehlenden Angaben für die Einstellungsseite.
	 *
	 * @param array<string, mixed> $settings SEO-Einstellungen.
	 * @return array<int, array{level:string, text:string}>
	 */
	public static function check( array $settings ): array {
		$type = self::sanitize_type( $settings['schema_type'] ?? '' );
		if ( '' === $type ) {
			return array();
		}
		$org   = self::sanitize_org( $settings['org'] ?? array() );
		$notes = array();

		if ( self::is_local( $type ) ) {
			if ( '' === $org['street'] || '' === $org['postal_code'] || '' === $org['city'] ) {
				$notes[] = array(
					'level' => 'warning',
					'text'  => __( 'Für lokale Unternehmen verlangt Google die vollständige Adresse (Straße, PLZ, Ort). Ohne sie werden die Angaben nicht als lokales Unternehmen genutzt.', 'mediabees-all-in-one' ),
				);
			}
			if ( '' === $org['phone'] ) {
				$notes[] = array(
					'level' => 'info',
					'text'  => __( 'Eine Telefonnummer wird empfohlen.', 'mediabees-all-in-one' ),
				);
			}
			if ( ! $org['hours'] ) {
				$notes[] = array(
					'level' => 'info',
					'text'  => __( 'Öffnungszeiten werden empfohlen.', 'mediabees-all-in-one' ),
				);
			}
		}
		if ( null === self::logo( $org ) ) {
			$notes[] = array(
				'level' => 'info',
				'text'  => __( 'Kein Logo gefunden. Wähle eins aus oder hinterlege es im Theme (Website-Logo).', 'mediabees-all-in-one' ),
			);
		}
		return $notes;
	}
}
