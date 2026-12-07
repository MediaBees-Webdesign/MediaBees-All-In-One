<?php
/**
 * Datenbank: Aufräum-Posten zählen und aufräumen.
 *
 * Jeder Posten hat Anzahl, ungefähre Größe und eine Aufräum-Funktion, die in Stücken arbeitet
 * (höchstens BUDGET Sekunden pro Aufruf; Rest beim nächsten Mal). Angefasst werden nur
 * WordPress-eigene Tabellen – nie Tabellen anderer Plugins.
 *
 * @package MediaBees\AIO
 */

namespace MediaBees\AIO\Modules\Database;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Aufräumen.
 */
final class Cleaner {

	/**
	 * Zeilen pro Stück.
	 */
	private const CHUNK = 500;

	/**
	 * Standard-Zeit pro Aufruf in Sekunden.
	 */
	public const BUDGET = 15.0;

	/**
	 * Posten in Anzeigereihenfolge (Schlüssel => [Titel, Beschreibung, automatisch erlaubt]).
	 *
	 * @return array<string, array{0:string, 1:string, 2:bool}>
	 */
	public static function items(): array {
		$keep = Database_Module::settings()['revisions'];
		return array(
			'revisions'      => array(
				__( 'Alte Revisionen', 'mediabees-all-in-one' ),
				0 === $keep
					? __( 'Ältere Fassungen von Seiten und Beiträgen (auch aus Elementor). Eingestellt ist 0 – es werden alle entfernt, nur automatische Zwischenspeicherungen bleiben.', 'mediabees-all-in-one' )
					/* translators: %d: Anzahl */
					: sprintf( _n( 'Ältere Fassungen von Seiten und Beiträgen (auch aus Elementor). Die neueste je Seite bleibt erhalten, ebenso automatische Zwischenspeicherungen.', 'Ältere Fassungen von Seiten und Beiträgen (auch aus Elementor). Die %d neuesten je Seite bleiben erhalten, ebenso automatische Zwischenspeicherungen.', $keep, 'mediabees-all-in-one' ), $keep ),
				true,
			),
			'auto_drafts'    => array(
				__( 'Automatische Entwürfe', 'mediabees-all-in-one' ),
				__( 'Leere Entwürfe, die WordPress beim Öffnen von „Erstellen“ anlegt (älter als 7 Tage).', 'mediabees-all-in-one' ),
				true,
			),
			'trash_posts'    => array(
				__( 'Papierkorb (Seiten, Beiträge, Vorlagen)', 'mediabees-all-in-one' ),
				__( 'Alles im Papierkorb wird endgültig gelöscht. WordPress leert ihn sonst nach 30 Tagen selbst.', 'mediabees-all-in-one' ),
				false,
			),
			'spam_comments'  => array(
				__( 'Spam-Kommentare', 'mediabees-all-in-one' ),
				__( 'Als Spam markierte Kommentare.', 'mediabees-all-in-one' ),
				true,
			),
			'trash_comments' => array(
				__( 'Kommentare im Papierkorb', 'mediabees-all-in-one' ),
				__( 'Gelöschte Kommentare, die noch im Papierkorb liegen.', 'mediabees-all-in-one' ),
				false,
			),
			'transients'     => array(
				__( 'Abgelaufene Zwischenspeicher (Transients)', 'mediabees-all-in-one' ),
				__( 'Zwischengespeicherte Daten von WordPress und Plugins, deren Ablaufzeit vorbei ist.', 'mediabees-all-in-one' ),
				true,
			),
			'orphan_postmeta' => array(
				__( 'Verwaiste Felder von Seiten und Beiträgen', 'mediabees-all-in-one' ),
				__( 'Zusatzdaten (z. B. alte Elementor-Daten), deren Seite es nicht mehr gibt.', 'mediabees-all-in-one' ),
				true,
			),
			'orphan_commentmeta' => array(
				__( 'Verwaiste Felder von Kommentaren', 'mediabees-all-in-one' ),
				__( 'Zusatzdaten gelöschter Kommentare.', 'mediabees-all-in-one' ),
				true,
			),
			'orphan_termmeta' => array(
				__( 'Verwaiste Felder von Kategorien', 'mediabees-all-in-one' ),
				__( 'Zusatzdaten gelöschter Kategorien, Schlagwörter und Medienordner.', 'mediabees-all-in-one' ),
				true,
			),
			'orphan_relationships' => array(
				__( 'Verwaiste Kategorie-Zuordnungen', 'mediabees-all-in-one' ),
				__( 'Zuordnungen zu Kategorien oder Seiten, die es nicht mehr gibt.', 'mediabees-all-in-one' ),
				true,
			),
			'oembed'         => array(
				__( 'oEmbed-Zwischenspeicher', 'mediabees-all-in-one' ),
				__( 'Gespeicherte Vorschauen eingebetteter Inhalte (YouTube, Vimeo …). Werden beim nächsten Aufruf neu erzeugt.', 'mediabees-all-in-one' ),
				true,
			),
		);
	}

	/* ---------------------------------------------------------------------
	 * Abfragen je Posten
	 * ------------------------------------------------------------------- */

	/**
	 * IDs eines Postens (höchstens $limit). Revisionen werden gesondert ermittelt.
	 *
	 * @param string $item  Posten.
	 * @param int    $limit Anzahl.
	 * @return int[]
	 */
	private static function ids( string $item, int $limit ): array {
		global $wpdb;
		if ( 'revisions' === $item ) {
			return array_slice( self::revision_ids(), 0, $limit );
		}
		$sql = self::select_sql( $item, 'id' );
		if ( '' === $sql ) {
			return array();
		}
		return array_map( 'intval', (array) $wpdb->get_col( $sql . ' LIMIT ' . (int) $limit ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared -- Feste Abfragen.
	}

	/**
	 * SQL eines Postens: Spalte „id“ (Primärschlüssel), „n“ (Anzahl) oder „b“ (Größe in Bytes).
	 *
	 * @param string $item Posten.
	 * @param string $what id, n oder b.
	 */
	private static function select_sql( string $item, string $what ): string {
		global $wpdb;
		$p     = $wpdb->posts;
		$pm    = $wpdb->postmeta;
		$c     = $wpdb->comments;
		$cm    = $wpdb->commentmeta;
		$t     = $wpdb->terms;
		$tm    = $wpdb->termmeta;
		$tr    = $wpdb->term_relationships;
		$tt    = $wpdb->term_taxonomy;
		$o     = $wpdb->options;
		$week  = gmdate( 'Y-m-d H:i:s', time() - 7 * DAY_IN_SECONDS );
		$now   = time();
		$parts = array(
			'auto_drafts'          => array( 'ID', "LENGTH(post_content)+LENGTH(post_title)", "FROM {$p} WHERE post_status = 'auto-draft' AND post_date_gmt < '{$week}'" ),
			'trash_posts'          => array( 'ID', "LENGTH(post_content)+LENGTH(post_title)", "FROM {$p} WHERE post_status = 'trash' AND post_type <> 'attachment'" ),
			'spam_comments'        => array( 'comment_ID', 'LENGTH(comment_content)', "FROM {$c} WHERE comment_approved = 'spam'" ),
			'trash_comments'       => array( 'comment_ID', 'LENGTH(comment_content)', "FROM {$c} WHERE comment_approved IN ('trash', 'post-trashed')" ),
			'transients'           => array( 'o.option_id', 'LENGTH(o.option_value)', "FROM {$o} o WHERE (o.option_name LIKE '\\_transient\\_timeout\\_%' OR o.option_name LIKE '\\_site\\_transient\\_timeout\\_%') AND CAST(o.option_value AS UNSIGNED) < {$now}" ),
			'orphan_postmeta'      => array( 'pm.meta_id', 'LENGTH(pm.meta_value)', "FROM {$pm} pm LEFT JOIN {$p} p ON p.ID = pm.post_id WHERE p.ID IS NULL" ),
			'orphan_commentmeta'   => array( 'cm.meta_id', 'LENGTH(cm.meta_value)', "FROM {$cm} cm LEFT JOIN {$c} c ON c.comment_ID = cm.comment_id WHERE c.comment_ID IS NULL" ),
			'orphan_termmeta'      => array( 'tm.meta_id', 'LENGTH(tm.meta_value)', "FROM {$tm} tm LEFT JOIN {$t} t ON t.term_id = tm.term_id WHERE t.term_id IS NULL" ),
			'orphan_relationships' => array( "CONCAT(tr.object_id, ':', tr.term_taxonomy_id)", '16', "FROM {$tr} tr LEFT JOIN {$tt} tt ON tt.term_taxonomy_id = tr.term_taxonomy_id LEFT JOIN {$p} p ON p.ID = tr.object_id WHERE tt.term_taxonomy_id IS NULL OR ( tt.taxonomy <> 'link_category' AND p.ID IS NULL )" ),
			'oembed'               => array( 'meta_id', 'LENGTH(meta_value)', "FROM {$pm} WHERE meta_key LIKE '\\_oembed\\_%'" ),
		);
		if ( ! isset( $parts[ $item ] ) ) {
			return '';
		}
		[ $id, $bytes, $from ] = $parts[ $item ];
		if ( 'n' === $what ) {
			return "SELECT COUNT(*) {$from}";
		}
		if ( 'b' === $what ) {
			return "SELECT COALESCE(SUM({$bytes}),0) {$from}";
		}
		return "SELECT {$id} {$from}";
	}

	/**
	 * Revisionen, die über die eingestellte Zahl hinausgehen (je Seite die neuesten behalten,
	 * automatische Zwischenspeicherungen nie).
	 *
	 * @return int[]
	 */
	private static function revision_ids(): array {
		global $wpdb;
		if ( null !== self::$revision_cache ) {
			return self::$revision_cache;
		}
		$keep  = Database_Module::settings()['revisions'];
		$rows  = $wpdb->get_results( "SELECT ID, post_parent FROM {$wpdb->posts} WHERE post_type = 'revision' AND post_name NOT LIKE '%-autosave-v1' ORDER BY post_parent ASC, post_date DESC, ID DESC", ARRAY_N ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$out   = array();
		$seen  = array();
		foreach ( (array) $rows as $row ) {
			$parent = (int) $row[1];
			$seen[ $parent ] = ( $seen[ $parent ] ?? 0 ) + 1;
			if ( $seen[ $parent ] > $keep ) {
				$out[] = (int) $row[0];
			}
		}
		self::$revision_cache = $out;
		return $out;
	}

	/**
	 * Anzahl und Größe eines Postens.
	 *
	 * @param string $item Posten.
	 * @return array{n:int, bytes:int}
	 */
	public static function measure( string $item ): array {
		global $wpdb;
		$suppress = $wpdb->suppress_errors( true );
		if ( 'revisions' === $item ) {
			$ids   = self::revision_ids();
			$bytes = 0;
			foreach ( array_chunk( $ids, 1000 ) as $chunk ) {
				$in     = implode( ',', $chunk );
				$bytes += (int) $wpdb->get_var( "SELECT COALESCE(SUM(LENGTH(post_content)+LENGTH(post_title)),0) FROM {$wpdb->posts} WHERE ID IN ({$in})" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- IDs als Ganzzahlen.
				$bytes += (int) $wpdb->get_var( "SELECT COALESCE(SUM(LENGTH(meta_value)),0) FROM {$wpdb->postmeta} WHERE post_id IN ({$in})" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- IDs als Ganzzahlen.
			}
			$wpdb->suppress_errors( $suppress );
			return array(
				'n'     => count( $ids ),
				'bytes' => $bytes,
			);
		}
		$n = (int) $wpdb->get_var( self::select_sql( $item, 'n' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared -- Feste Abfragen.
		$b = $n ? (int) $wpdb->get_var( self::select_sql( $item, 'b' ) ) : 0; // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared -- Feste Abfragen.
		if ( 'transients' === $item && $n ) {
			// Dazu die Werte der abgelaufenen Transients (ungefähr gleich viele Zeilen).
			$b += (int) $wpdb->get_var( "SELECT COALESCE(SUM(LENGTH(v.option_value)),0) FROM {$wpdb->options} t INNER JOIN {$wpdb->options} v ON v.option_name = REPLACE(t.option_name, '_timeout_', '_') WHERE (t.option_name LIKE '\\_transient\\_timeout\\_%' OR t.option_name LIKE '\\_site\\_transient\\_timeout\\_%') AND CAST(t.option_value AS UNSIGNED) < " . time() ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared -- Feste Abfrage.
		}
		if ( 'trash_posts' === $item && $n ) {
			$b += (int) $wpdb->get_var( "SELECT COALESCE(SUM(LENGTH(m.meta_value)),0) FROM {$wpdb->postmeta} m INNER JOIN {$wpdb->posts} p ON p.ID = m.post_id WHERE p.post_status = 'trash' AND p.post_type <> 'attachment'" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		}
		if ( 'oembed' === $item ) {
			$n += (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->posts} WHERE post_type = 'oembed_cache'" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		}
		$wpdb->suppress_errors( $suppress );
		return array(
			'n'     => $n,
			'bytes' => $b,
		);
	}

	/* ---------------------------------------------------------------------
	 * Aufräumen
	 * ------------------------------------------------------------------- */

	/**
	 * Einen Posten aufräumen (in Stücken, bis die Zeit um ist).
	 *
	 * @param string $item   Posten.
	 * @param float  $budget Sekunden.
	 * @return array{removed:int, left:bool} Entfernte Einträge, ob noch etwas übrig ist.
	 */
	public static function clean( string $item, float $budget = self::BUDGET ): array {
		global $wpdb;
		if ( ! isset( self::items()[ $item ] ) ) {
			return array(
				'removed' => 0,
				'left'    => false,
			);
		}
		if ( function_exists( 'set_time_limit' ) ) {
			@set_time_limit( (int) ceil( $budget ) + 60 ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- Nicht überall erlaubt.
		}
		$end     = microtime( true ) + $budget;
		$removed = 0;

		if ( 'transients' === $item ) {
			$before = (int) $wpdb->get_var( self::select_sql( 'transients', 'n' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared -- Feste Abfrage.
			delete_expired_transients( true );
			return array(
				'removed' => max( 0, $before - (int) $wpdb->get_var( self::select_sql( 'transients', 'n' ) ) ), // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared -- Feste Abfrage.
				'left'    => false,
			);
		}

		while ( microtime( true ) < $end ) {
			if ( 'oembed' === $item ) {
				$posts = array_map( 'intval', (array) $wpdb->get_col( "SELECT ID FROM {$wpdb->posts} WHERE post_type = 'oembed_cache' LIMIT 100" ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
				foreach ( $posts as $id ) {
					wp_delete_post( $id, true );
					++$removed;
				}
			}
			$ids = 'orphan_relationships' === $item ? self::relationship_keys( self::CHUNK ) : self::ids( $item, self::CHUNK );
			if ( ! $ids && ( 'oembed' !== $item || empty( $posts ) ) ) {
				break;
			}
			$removed += self::delete( $item, $ids );
			if ( 'revisions' === $item ) {
				// Die Liste neu ermitteln lassen.
				self::reset_cache();
			}
		}
		$left = 'revisions' === $item ? (bool) self::revision_ids() : ( 'orphan_relationships' === $item ? (bool) self::relationship_keys( 1 ) : (bool) self::ids( $item, 1 ) );
		return array(
			'removed' => $removed,
			'left'    => $left,
		);
	}

	/**
	 * Zwischenspeicher der Revisionsliste.
	 *
	 * @var int[]|null
	 */
	private static ?array $revision_cache = null;

	/**
	 * Zwischenspeicher der Revisionsliste leeren (nach dem Löschen oder einer neuen Einstellung).
	 */
	public static function reset_cache(): void {
		self::$revision_cache = null;
	}

	/**
	 * Verwaiste Kategorie-Zuordnungen als [object_id, term_taxonomy_id].
	 *
	 * @param int $limit Anzahl.
	 * @return array<int, array{0:int, 1:int}>
	 */
	private static function relationship_keys( int $limit ): array {
		global $wpdb;
		$rows = $wpdb->get_results( "SELECT tr.object_id, tr.term_taxonomy_id FROM {$wpdb->term_relationships} tr LEFT JOIN {$wpdb->term_taxonomy} tt ON tt.term_taxonomy_id = tr.term_taxonomy_id LEFT JOIN {$wpdb->posts} p ON p.ID = tr.object_id WHERE tt.term_taxonomy_id IS NULL OR ( tt.taxonomy <> 'link_category' AND p.ID IS NULL ) LIMIT " . (int) $limit, ARRAY_N ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared -- Feste Abfrage.
		return array_map( static fn( $r ) => array( (int) $r[0], (int) $r[1] ), (array) $rows );
	}

	/**
	 * Ein Stück löschen.
	 *
	 * @param string $item Posten.
	 * @param array  $ids  IDs (bei Zuordnungen Paare).
	 * @return int Gelöschte Einträge.
	 */
	private static function delete( string $item, array $ids ): int {
		global $wpdb;
		if ( ! $ids ) {
			return 0;
		}
		switch ( $item ) {
			case 'revisions':
				// Direkt per SQL (schnell auch bei zehntausenden Revisionen): Revision, ihre Felder.
				$in = implode( ',', array_map( 'intval', $ids ) );
				$wpdb->query( "DELETE FROM {$wpdb->postmeta} WHERE post_id IN ({$in})" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- IDs als Ganzzahlen.
				$wpdb->query( "DELETE FROM {$wpdb->term_relationships} WHERE object_id IN ({$in})" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- IDs als Ganzzahlen.
				$n = (int) $wpdb->query( "DELETE FROM {$wpdb->posts} WHERE post_type = 'revision' AND ID IN ({$in})" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- IDs als Ganzzahlen.
				foreach ( $ids as $id ) {
					clean_post_cache( (int) $id );
				}
				return $n;
			case 'auto_drafts':
			case 'trash_posts':
				$n = 0;
				foreach ( $ids as $id ) {
					if ( wp_delete_post( (int) $id, true ) ) {
						++$n;
					}
				}
				return $n;
			case 'spam_comments':
			case 'trash_comments':
				$n = 0;
				foreach ( $ids as $id ) {
					if ( wp_delete_comment( (int) $id, true ) ) {
						++$n;
					}
				}
				return $n;
			case 'orphan_postmeta':
			case 'oembed':
				return (int) $wpdb->query( "DELETE FROM {$wpdb->postmeta} WHERE meta_id IN (" . implode( ',', array_map( 'intval', $ids ) ) . ')' ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared -- IDs als Ganzzahlen.
			case 'orphan_commentmeta':
				return (int) $wpdb->query( "DELETE FROM {$wpdb->commentmeta} WHERE meta_id IN (" . implode( ',', array_map( 'intval', $ids ) ) . ')' ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared -- IDs als Ganzzahlen.
			case 'orphan_termmeta':
				return (int) $wpdb->query( "DELETE FROM {$wpdb->termmeta} WHERE meta_id IN (" . implode( ',', array_map( 'intval', $ids ) ) . ')' ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared -- IDs als Ganzzahlen.
			case 'orphan_relationships':
				$n = 0;
				foreach ( $ids as $pair ) {
					$n += (int) $wpdb->delete(
						$wpdb->term_relationships,
						array(
							'object_id'        => $pair[0],
							'term_taxonomy_id' => $pair[1],
						),
						array( '%d', '%d' )
					); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
				}
				return $n;
		}
		return 0;
	}
}
