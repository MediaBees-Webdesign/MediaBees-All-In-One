<?php
/**
 * SEO-Analyse: prüft Inhalt, Titel und Beschreibung gegen die Fokus-Keywords.
 *
 * @package MediaBees\AIO
 */

namespace MediaBees\AIO\Modules\Seo;

use WP_Post;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Analyse.
 */
final class Analysis {

	public const GOOD = 'good';
	public const OK   = 'ok';
	public const BAD  = 'bad';
	public const NONE = 'none';

	/**
	 * Nur ein Hinweis: wird angezeigt, zählt aber nicht zur Bewertung.
	 */
	public const INFO = 'info';

	/**
	 * Analysiert einen Beitrag und speichert Ergebnis und Gesamtbewertung.
	 *
	 * @param WP_Post $post Beitrag.
	 */
	public static function store( WP_Post $post ): void {
		$result = self::for_post( $post );
		Meta::set( $post->ID, Meta::ANALYSIS, $result );
		Meta::set( $post->ID, Meta::SCORE, $result['score'] );
	}

	/**
	 * Gespeichertes Ergebnis.
	 *
	 * @param int $post_id Beitrags-ID.
	 * @return array<string, mixed>|null
	 */
	public static function stored( int $post_id ): ?array {
		$value = get_post_meta( $post_id, Meta::ANALYSIS, true );
		return is_array( $value ) && isset( $value['score'] ) ? $value : null;
	}

	/**
	 * Führt die Analyse aus. Mit $overrides lassen sich ungespeicherte Werte aus dem Editor prüfen.
	 *
	 * @param WP_Post              $post      Beitrag.
	 * @param array<string, mixed> $overrides Bereinigte Werte: title, description, keywords, slug, post_title, excerpt, content, noindex.
	 * @return array<string, mixed>
	 */
	public static function for_post( WP_Post $post, array $overrides = array() ): array {
		$custom_title = array_key_exists( 'title', $overrides ) ? (string) $overrides['title'] : Meta::get_title( $post->ID );
		$post_title   = array_key_exists( 'post_title', $overrides ) ? (string) $overrides['post_title'] : null;
		$title        = '' !== $custom_title ? $custom_title : Meta::fallback_title( $post, $post_title );

		$content = array_key_exists( 'content', $overrides ) ? (string) $overrides['content'] : null;
		$excerpt = array_key_exists( 'excerpt', $overrides ) ? (string) $overrides['excerpt'] : null;

		$custom_desc = array_key_exists( 'description', $overrides ) ? (string) $overrides['description'] : Meta::get_description( $post->ID );
		$description = '' !== $custom_desc ? $custom_desc : Meta::fallback_description( $post, $content, $excerpt );

		$keywords = array_key_exists( 'keywords', $overrides ) ? (array) $overrides['keywords'] : Meta::get_keywords( $post->ID );
		$slug     = array_key_exists( 'slug', $overrides ) ? (string) $overrides['slug'] : (string) $post->post_name;
		if ( '' === $slug ) {
			$slug = sanitize_title( null !== $post_title ? $post_title : $post->post_title );
		}
		$noindex = array_key_exists( 'noindex', $overrides ) ? (bool) $overrides['noindex'] : Meta::get_flag( $post->ID, Meta::NOINDEX );

		$html = Content_Resolver::get_html( $post, $content );

		return self::run(
			array(
				'post_id'            => (int) $post->ID,
				'title'              => $title,
				'title_is_custom'    => '' !== $custom_title,
				'description'        => $description,
				'description_custom' => '' !== $custom_desc,
				'keywords'           => $keywords,
				'slug'               => rawurldecode( $slug ),
				'html'               => $html,
				'noindex'            => $noindex,
				'is_front'           => Meta::is_front_page( $post ),
				'published'          => 'publish' === $post->post_status,
			)
		);
	}

	/**
	 * Eigentliche Analyse (ohne Datenbankzugriff außer der Duplikatprüfung).
	 *
	 * @param array<string, mixed> $input Eingaben.
	 * @return array<string, mixed>
	 */
	public static function run( array $input ): array {
		$html        = (string) $input['html'];
		$text        = Text::html_to_text( $html );
		$word_count  = Text::word_count( $text );
		$title       = (string) $input['title'];
		$description = (string) $input['description'];

		$data = array(
			'html'        => $html,
			'text'        => $text,
			'word_count'  => $word_count,
			'title'       => $title,
			'description' => $description,
			'slug'        => (string) $input['slug'],
			'is_front'    => ! empty( $input['is_front'] ),
			'published'   => ! empty( $input['published'] ),
			'first_para'  => Text::first_paragraph( $html ),
			'headings'    => Text::headings( $html, array( 2, 3 ) ),
			'images'      => Text::images( $html ),
		);

		$general = array(
			self::check_text_length( $word_count ),
			self::check_title_length( $title, (bool) $input['title_is_custom'] ),
			self::check_description_length( $description, (bool) $input['description_custom'] ),
		);
		$missing_alt = (int) $data['images']['count'] - count( $data['images']['alts'] );
		if ( $missing_alt > 0 ) {
			$general[] = self::item(
				'images_alt',
				self::OK,
				/* translators: %d: Anzahl Bilder ohne Alt-Text */
				sprintf( _n( '%d Bild hat keinen Alt-Text. Alt-Texte sind wichtig für Barrierefreiheit und SEO.', '%d Bilder haben keinen Alt-Text. Alt-Texte sind wichtig für Barrierefreiheit und SEO.', $missing_alt, 'mediabees-all-in-one' ), $missing_alt )
			);
		}
		if ( ! empty( $input['noindex'] ) ) {
			$general[] = self::item( 'noindex', self::OK, __( 'Die Seite ist auf „noindex“ gestellt und erscheint nicht in Suchmaschinen.', 'mediabees-all-in-one' ) );
		}

		$keyword_results = array();
		foreach ( array_values( (array) $input['keywords'] ) as $index => $keyword ) {
			$keyword = (string) $keyword;
			if ( '' === $keyword ) {
				continue;
			}
			$checks = self::keyword_checks( $keyword, $data );
			if ( 0 === $index ) {
				$checks[] = self::check_keyword_unique( $keyword, (int) $input['post_id'] );
			}
			$keyword_results[] = array(
				'keyword' => $keyword,
				'main'    => 0 === $index,
				'score'   => self::score( $checks ),
				'checks'  => $checks,
			);
		}

		if ( $keyword_results ) {
			$all   = array_merge( $general, $keyword_results[0]['checks'] );
			$score = self::score( $all );
		} else {
			$score = self::NONE;
		}

		return array(
			'score'      => $score,
			'general'    => $general,
			'keywords'   => $keyword_results,
			'word_count' => $word_count,
			'time'       => time(),
		);
	}

	/**
	 * Prüfungen für ein Keyword.
	 *
	 * @param string               $keyword Keyword.
	 * @param array<string, mixed> $d       Vorbereitete Daten.
	 * @return array<int, array<string, string>>
	 */
	private static function keyword_checks( string $keyword, array $d ): array {
		$checks = array();

		// 1. Titel.
		$checks[] = Text::contains( $d['title'], $keyword )
			? self::item( 'kw_title', self::GOOD, __( 'Das Keyword steht im SEO-Titel.', 'mediabees-all-in-one' ) )
			: self::item( 'kw_title', self::BAD, __( 'Das Keyword fehlt im SEO-Titel.', 'mediabees-all-in-one' ) );

		// 2. Beschreibung.
		if ( '' === $d['description'] ) {
			$checks[] = self::item( 'kw_desc', self::BAD, __( 'Es gibt keine Meta-Description, daher auch kein Keyword darin.', 'mediabees-all-in-one' ) );
		} else {
			$checks[] = Text::contains( $d['description'], $keyword )
				? self::item( 'kw_desc', self::GOOD, __( 'Das Keyword steht in der Meta-Description.', 'mediabees-all-in-one' ) )
				: self::item( 'kw_desc', self::BAD, __( 'Das Keyword fehlt in der Meta-Description.', 'mediabees-all-in-one' ) );
		}

		// 3. URL – nicht auf der Startseite (deren Adresse ist immer „/“).
		if ( empty( $d['is_front'] ) ) {
			$checks[] = self::check_slug( $keyword, $d['slug'], ! empty( $d['published'] ) );
		}

		// 4. Erster Absatz.
		if ( '' === $d['first_para'] ) {
			$checks[] = self::item( 'kw_intro', self::BAD, __( 'Es wurde kein Einleitungsabsatz gefunden.', 'mediabees-all-in-one' ) );
		} else {
			$checks[] = Text::contains( $d['first_para'], $keyword )
				? self::item( 'kw_intro', self::GOOD, __( 'Das Keyword steht im ersten Absatz.', 'mediabees-all-in-one' ) )
				: self::item( 'kw_intro', self::OK, __( 'Das Keyword steht nicht im ersten Absatz. Nenne es möglichst früh im Text.', 'mediabees-all-in-one' ) );
		}

		// 5. Zwischenüberschriften.
		$headings = (array) $d['headings'];
		if ( ! $headings ) {
			$checks[] = self::item( 'kw_headings', self::OK, __( 'Es gibt keine Zwischenüberschriften (H2/H3). Gliedere längere Texte mit Überschriften.', 'mediabees-all-in-one' ) );
		} else {
			$hits = 0;
			foreach ( $headings as $heading ) {
				if ( Text::contains( $heading, $keyword ) ) {
					++$hits;
				}
			}
			$checks[] = $hits > 0
				? self::item(
					'kw_headings',
					self::GOOD,
					/* translators: 1: Treffer, 2: Anzahl Überschriften */
					sprintf( __( 'Das Keyword steht in %1$d von %2$d Zwischenüberschriften (H2/H3).', 'mediabees-all-in-one' ), $hits, count( $headings ) )
				)
				: self::item( 'kw_headings', self::OK, __( 'Das Keyword steht in keiner Zwischenüberschrift (H2/H3).', 'mediabees-all-in-one' ) );
		}

		// 6. Keyword-Dichte.
		$checks[] = self::check_density( $keyword, $d['text'], (int) $d['word_count'] );

		// 7. Bild-Alt-Texte.
		$images = $d['images'];
		if ( 0 === (int) $images['count'] ) {
			$checks[] = self::item( 'kw_images', self::OK, __( 'Die Seite enthält keine Bilder. Bilder mit passendem Alt-Text helfen bei SEO und Barrierefreiheit.', 'mediabees-all-in-one' ) );
		} else {
			$hits = 0;
			foreach ( $images['alts'] as $alt ) {
				if ( Text::contains( $alt, $keyword ) ) {
					++$hits;
				}
			}
			if ( $hits > 0 ) {
				$checks[] = self::item(
					'kw_images',
					self::GOOD,
					/* translators: 1: Treffer, 2: Anzahl Bilder */
					sprintf( __( 'Das Keyword steht im Alt-Text von %1$d von %2$d Bildern.', 'mediabees-all-in-one' ), $hits, (int) $images['count'] )
				);
			} else {
				$checks[] = self::item( 'kw_images', self::OK, __( 'Das Keyword steht in keinem Bild-Alt-Text.', 'mediabees-all-in-one' ) );
			}
		}

		return $checks;
	}

	/**
	 * Keyword in der URL. Locker verglichen: Es reicht, wenn wichtige Wörter des Keywords in
	 * der Titelform stehen (Füllwörter zählen nicht, ü = ue = u, Einzahl/Mehrzahl).
	 * Fehlt es, ist das nur ein Hinweis – die Adresse ist ein kleiner Faktor, und eine
	 * geänderte Adresse veröffentlichter Seiten braucht eine Weiterleitung.
	 *
	 * @param string $keyword   Keyword.
	 * @param string $slug      Titelform (Slug).
	 * @param bool   $published Ist die Seite schon veröffentlicht?
	 * @return array<string, string>
	 */
	private static function check_slug( string $keyword, string $slug, bool $published ): array {
		$slug_parts = self::url_words( $slug );
		$words      = array();
		foreach ( Text::keyword_words( $keyword ) as $word ) {
			foreach ( self::url_words( $word ) as $part ) {
				$words[ $part ] = $part;
			}
		}

		$found = array();
		foreach ( $words as $word ) {
			foreach ( $slug_parts as $part ) {
				if ( self::url_word_matches( $word, $part ) ) {
					$found[] = $word;
					break;
				}
			}
		}

		if ( $words && count( $words ) === count( $found ) ) {
			return self::item( 'kw_url', self::GOOD, __( 'Das Keyword steht in der URL.', 'mediabees-all-in-one' ) );
		}
		if ( $found ) {
			return self::item( 'kw_url', self::GOOD, __( 'Wichtige Wörter des Keywords stehen in der URL. Das reicht.', 'mediabees-all-in-one' ) );
		}
		if ( $published ) {
			return self::item( 'kw_url', self::INFO, __( 'Das Keyword steht nicht in der URL. Das ist nur ein kleiner Faktor. Die Seite ist schon veröffentlicht: Wer die Titelform trotzdem ändert, sollte eine Weiterleitung von der alten Adresse anlegen (Modul „Weiterleitungen“).', 'mediabees-all-in-one' ) );
		}
		$suggest = sanitize_title( implode( ' ', Text::keyword_words( $keyword ) ) );
		return self::item(
			'kw_url',
			self::INFO,
			'' !== $suggest
				/* translators: %s: Vorschlag für die Titelform */
				? sprintf( __( 'Tipp: Das Keyword steht nicht in der URL. Solange die Seite noch nicht veröffentlicht ist, lässt sich die Titelform gefahrlos anpassen, z. B. „%s“.', 'mediabees-all-in-one' ), $suggest )
				: __( 'Tipp: Das Keyword steht nicht in der URL. Solange die Seite noch nicht veröffentlicht ist, lässt sich die Titelform gefahrlos anpassen.', 'mediabees-all-in-one' )
		);
	}

	/**
	 * Wörter einer Adresse bzw. eines Keywords in vergleichbarer Form: klein, Umlaute
	 * vereinheitlicht (ä = ae = a), ohne Akzente, ohne Füllwörter.
	 *
	 * @param string $text Text oder Titelform.
	 * @return string[]
	 */
	public static function url_words( string $text ): array {
		$text = mb_strtolower( rawurldecode( $text ), 'UTF-8' );
		$text = strtr(
			$text,
			array(
				'ä' => 'a',
				'ö' => 'o',
				'ü' => 'u',
				'ß' => 'ss',
			)
		);
		$text  = remove_accents( $text );
		$parts = preg_split( '/[^a-z0-9]+/', $text, -1, PREG_SPLIT_NO_EMPTY );
		$out   = array();
		foreach ( is_array( $parts ) ? $parts : array() as $part ) {
			// „ue“ in Titelformen (z. B. „fuer“) wie „u“ behandeln.
			$part = str_replace( array( 'ae', 'oe', 'ue' ), array( 'a', 'o', 'u' ), $part );
			if ( '' !== $part && ! in_array( $part, self::URL_STOPWORDS, true ) ) {
				$out[] = $part;
			}
		}
		return array_values( array_unique( $out ) );
	}

	/**
	 * Füllwörter in vergleichbarer Form (siehe url_words()).
	 */
	private const URL_STOPWORDS = array(
		'der', 'die', 'das', 'den', 'dem', 'des', 'ein', 'eine', 'einen', 'einem', 'einer', 'eines',
		'und', 'oder', 'in', 'im', 'am', 'an', 'auf', 'aus', 'bei', 'mit', 'von', 'vom', 'zu', 'zum', 'zur',
		'fur', 'uber', 'unter', 'nach', 'vor', 'ist', 'sind', 'als', 'wie', 'the', 'a', 'of', 'and', 'for', 'to',
	);

	/**
	 * Passt ein Wort zu einem Teil der Adresse? Gleich, oder bei längeren Wörtern auch mit
	 * anderer Endung (Leistung/Leistungen) bzw. als Teil eines zusammengesetzten Wortes
	 * (webdesign in „webdesign-agentur“ oder „webdesignagentur“).
	 *
	 * @param string $word Wort aus dem Keyword.
	 * @param string $part Wort aus der Adresse.
	 */
	private static function url_word_matches( string $word, string $part ): bool {
		if ( $word === $part ) {
			return true;
		}
		if ( strlen( $word ) < 4 || strlen( $part ) < 4 ) {
			return false;
		}
		return str_starts_with( $part, $word ) || str_starts_with( $word, $part ) || ( strlen( $word ) >= 5 && str_contains( $part, $word ) );
	}

	/**
	 * Keyword-Dichte.
	 *
	 * @param string $keyword    Keyword.
	 * @param string $text       Text.
	 * @param int    $word_count Wortanzahl.
	 * @return array<string, string>
	 */
	private static function check_density( string $keyword, string $text, int $word_count ): array {
		if ( $word_count < 1 ) {
			return self::item( 'kw_density', self::BAD, __( 'Kein Text vorhanden – die Keyword-Dichte kann nicht berechnet werden.', 'mediabees-all-in-one' ) );
		}
		$count   = Text::count_keyword( $text, $keyword );
		$density = $count / $word_count * 100;
		$value   = number_format( $density, 1, ',', '.' );

		if ( 0 === $count ) {
			return self::item( 'kw_density', self::BAD, __( 'Das Keyword kommt im Text nicht vor.', 'mediabees-all-in-one' ) );
		}

		/* translators: 1: Anzahl, 2: Dichte in Prozent */
		$base = sprintf( _n( 'Das Keyword kommt %1$d-mal vor (Dichte %2$s %%).', 'Das Keyword kommt %1$d-mal vor (Dichte %2$s %%).', $count, 'mediabees-all-in-one' ), $count, $value );

		if ( $density > 3 ) {
			return self::item( 'kw_density', self::BAD, $base . ' ' . __( 'Das ist zu oft und wirkt wie Keyword-Stuffing. Ziel: 0,5 bis 3 %.', 'mediabees-all-in-one' ) );
		}
		if ( $density < 0.5 ) {
			return self::item( 'kw_density', self::OK, $base . ' ' . __( 'Das ist etwas wenig. Ziel: 0,5 bis 3 %.', 'mediabees-all-in-one' ) );
		}
		return self::item( 'kw_density', self::GOOD, $base );
	}

	/**
	 * Wird das Haupt-Keyword schon auf einer anderen Seite verwendet?
	 *
	 * @param string $keyword Keyword.
	 * @param int    $post_id Aktueller Beitrag.
	 * @return array<string, string>
	 */
	private static function check_keyword_unique( string $keyword, int $post_id ): array {
		$other = get_posts(
			array(
				'post_type'              => Meta::post_types(),
				// Nur veröffentlichte Inhalte: deren Titel sind ohnehin öffentlich (keine Preisgabe von Entwürfen).
				'post_status'            => 'publish',
				'posts_per_page'         => 1,
				'fields'                 => 'ids',
				'post__not_in'           => array( $post_id ),
				'no_found_rows'          => true,
				'update_post_meta_cache' => false,
				'update_post_term_cache' => false,
				'meta_query'             => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- Nur bei Analyse.
					array(
						'key'   => Meta::MAIN_KEYWORD,
						'value' => Text::normalize( $keyword ),
					),
				),
			)
		);

		if ( $other ) {
			return self::item(
				'kw_unique',
				self::OK,
				/* translators: %s: Titel der anderen Seite */
				sprintf( __( 'Dieses Haupt-Keyword wird schon auf „%s“ verwendet. Zwei Seiten konkurrieren dann um dieselbe Suche.', 'mediabees-all-in-one' ), wp_strip_all_tags( get_the_title( (int) $other[0] ) ) )
			);
		}
		return self::item( 'kw_unique', self::GOOD, __( 'Das Haupt-Keyword wird auf keiner anderen veröffentlichten Seite verwendet.', 'mediabees-all-in-one' ) );
	}

	/**
	 * Textlänge.
	 *
	 * @param int $words Wortanzahl.
	 * @return array<string, string>
	 */
	private static function check_text_length( int $words ): array {
		/* translators: %d: Wortanzahl */
		$base = sprintf( _n( 'Der Text hat %d Wort.', 'Der Text hat %d Wörter.', $words, 'mediabees-all-in-one' ), $words );
		if ( $words >= 300 ) {
			return self::item( 'length', self::GOOD, $base );
		}
		if ( $words >= 150 ) {
			return self::item( 'length', self::OK, $base . ' ' . __( 'Empfohlen sind mindestens 300 Wörter.', 'mediabees-all-in-one' ) );
		}
		return self::item( 'length', self::BAD, $base . ' ' . __( 'Das ist sehr wenig. Empfohlen sind mindestens 300 Wörter.', 'mediabees-all-in-one' ) );
	}

	/**
	 * Titellänge.
	 *
	 * @param string $title     Effektiver Titel.
	 * @param bool   $is_custom Eigener Titel gesetzt?
	 * @return array<string, string>
	 */
	private static function check_title_length( string $title, bool $is_custom ): array {
		$len = mb_strlen( $title, 'UTF-8' );
		/* translators: %d: Zeichenzahl */
		$base = sprintf( __( 'Der SEO-Titel hat %d Zeichen.', 'mediabees-all-in-one' ), $len );
		if ( ! $is_custom ) {
			$base .= ' ' . __( '(automatisch erzeugt)', 'mediabees-all-in-one' );
		}
		if ( $len >= 30 && $len <= 60 ) {
			return self::item( 'title_length', self::GOOD, $base );
		}
		if ( $len > 60 && $len <= 70 ) {
			return self::item( 'title_length', self::OK, $base . ' ' . __( 'Er wird in Google eventuell gekürzt. Empfohlen: 30 bis 60 Zeichen.', 'mediabees-all-in-one' ) );
		}
		if ( $len >= 20 && $len < 30 ) {
			return self::item( 'title_length', self::OK, $base . ' ' . __( 'Er ist etwas kurz. Empfohlen: 30 bis 60 Zeichen.', 'mediabees-all-in-one' ) );
		}
		return self::item( 'title_length', self::BAD, $base . ' ' . __( 'Empfohlen: 30 bis 60 Zeichen.', 'mediabees-all-in-one' ) );
	}

	/**
	 * Länge der Meta-Description.
	 *
	 * @param string $description Effektive Beschreibung.
	 * @param bool   $is_custom   Eigene Beschreibung gesetzt?
	 * @return array<string, string>
	 */
	private static function check_description_length( string $description, bool $is_custom ): array {
		$len = mb_strlen( $description, 'UTF-8' );
		if ( 0 === $len ) {
			return self::item( 'desc_length', self::BAD, __( 'Es gibt keine Meta-Description. Schreibe eine kurze Zusammenfassung mit 120 bis 160 Zeichen.', 'mediabees-all-in-one' ) );
		}
		if ( ! $is_custom ) {
			return self::item( 'desc_length', self::OK, __( 'Die Meta-Description wird automatisch aus dem Auszug bzw. Text erzeugt. Eine eigene Beschreibung ist besser.', 'mediabees-all-in-one' ) );
		}
		/* translators: %d: Zeichenzahl */
		$base = sprintf( __( 'Die Meta-Description hat %d Zeichen.', 'mediabees-all-in-one' ), $len );
		if ( $len >= 120 && $len <= 160 ) {
			return self::item( 'desc_length', self::GOOD, $base );
		}
		if ( ( $len >= 70 && $len < 120 ) || ( $len > 160 && $len <= 200 ) ) {
			return self::item( 'desc_length', self::OK, $base . ' ' . __( 'Empfohlen: 120 bis 160 Zeichen.', 'mediabees-all-in-one' ) );
		}
		return self::item( 'desc_length', self::BAD, $base . ' ' . __( 'Empfohlen: 120 bis 160 Zeichen.', 'mediabees-all-in-one' ) );
	}

	/**
	 * Gesamtbewertung aus einzelnen Prüfungen.
	 *
	 * @param array<int, array<string, string>> $checks Prüfungen.
	 */
	public static function score( array $checks ): string {
		// Hinweise zählen nicht zur Bewertung.
		$checks = array_values( array_filter( $checks, static fn( $c ) => self::INFO !== ( $c['status'] ?? '' ) ) );
		if ( ! $checks ) {
			return self::NONE;
		}
		$points = 0;
		foreach ( $checks as $check ) {
			$points += self::GOOD === $check['status'] ? 2 : ( self::OK === $check['status'] ? 1 : 0 );
		}
		$ratio = $points / ( count( $checks ) * 2 );
		if ( $ratio >= 0.75 ) {
			return self::GOOD;
		}
		return $ratio >= 0.45 ? self::OK : self::BAD;
	}

	/**
	 * Lesbare Bezeichnung einer Bewertung.
	 *
	 * @param string $status Bewertung.
	 */
	public static function label( string $status ): string {
		switch ( $status ) {
			case self::GOOD:
				return __( 'Gut', 'mediabees-all-in-one' );
			case self::OK:
				return __( 'Mittel', 'mediabees-all-in-one' );
			case self::BAD:
				return __( 'Problem', 'mediabees-all-in-one' );
			case self::INFO:
				return __( 'Hinweis', 'mediabees-all-in-one' );
			default:
				return __( 'Kein Fokus-Keyword', 'mediabees-all-in-one' );
		}
	}

	/**
	 * Einzelnes Prüfergebnis.
	 *
	 * @param string $id      Kennung.
	 * @param string $status  Bewertung.
	 * @param string $message Text.
	 * @return array<string, string>
	 */
	private static function item( string $id, string $status, string $message ): array {
		return array(
			'id'      => $id,
			'status'  => $status,
			'message' => $message,
		);
	}
}
