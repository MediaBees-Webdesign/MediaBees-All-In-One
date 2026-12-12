<?php
/**
 * CSV-Import und -Export der Weiterleitungen (z. B. Liste aus Excel für einen Relaunch).
 *
 * Format: alte Adresse; neue Adresse; Art (301, 302 oder 410 – leer = 301).
 * Trennzeichen Semikolon, Komma oder Tab werden automatisch erkannt, ebenso UTF-8 und
 * die Windows-Kodierung, in der Excel CSV-Dateien speichert.
 *
 * @package MediaBees\AIO
 */

namespace MediaBees\AIO\Modules\Redirects;

use WP_Error;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * CSV.
 */
final class Csv {

	/**
	 * Maximale Dateigröße (Bytes).
	 */
	public const MAX_BYTES = 2097152;

	/**
	 * Maximale Anzahl an Zeilen pro Import.
	 */
	public const MAX_ROWS = 5000;

	/**
	 * Beim letzten parse() als Überschrift übersprungene erste Zeile ('' = keine).
	 *
	 * @var string
	 */
	public static string $header_skipped = '';

	/**
	 * Spaltenüberschriften.
	 *
	 * @return string[]
	 */
	public static function header(): array {
		return array(
			__( 'Alte Adresse', 'mediabees-all-in-one' ),
			__( 'Neue Adresse', 'mediabees-all-in-one' ),
			__( 'Art', 'mediabees-all-in-one' ),
		);
	}

	/**
	 * Alle Weiterleitungen als CSV ausgeben (Download).
	 */
	public static function output(): void {
		$out = fopen( 'php://output', 'w' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- Ausgabe-Stream.
		if ( false === $out ) {
			return;
		}
		// BOM, damit Excel Umlaute richtig anzeigt.
		fwrite( $out, "\xEF\xBB\xBF" ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite
		fputcsv( $out, self::header(), ';', '"', '' );
		Store::each(
			static function ( array $row ) use ( $out ): void {
				fputcsv(
					$out,
					array(
						self::protect( (string) $row['source'] ),
						self::protect( (string) $row['target'] ),
						(string) (int) $row['type'],
					),
					';',
					'"',
					''
				);
			}
		);
		fclose( $out ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
	}

	/**
	 * Schutz vor Formeln in Tabellenprogrammen (CSV-Injection).
	 *
	 * @param string $value Zellinhalt.
	 */
	public static function protect( string $value ): string {
		return preg_match( '/^[=+\-@\t\r]/', $value ) ? "'" . $value : $value;
	}

	/**
	 * Liest den Inhalt einer CSV-Datei in Zeilen.
	 *
	 * @param string $content Dateiinhalt.
	 * @return array<int, array{line:int, cells:string[]}>|WP_Error
	 */
	public static function parse( string $content ) {
		// Kodierung: UTF-8 (mit/ohne BOM) oder Windows-1252 (Excel).
		if ( 0 === strpos( $content, "\xEF\xBB\xBF" ) ) {
			$content = substr( $content, 3 );
		} elseif ( ! mb_check_encoding( $content, 'UTF-8' ) ) {
			$converted = mb_convert_encoding( $content, 'UTF-8', 'Windows-1252' );
			if ( ! is_string( $converted ) ) {
				return new WP_Error( 'mbaio_csv_encoding', __( 'Die Kodierung der Datei wird nicht erkannt. Bitte als „CSV UTF-8“ speichern.', 'mediabees-all-in-one' ) );
			}
			$content = $converted;
		}

		$content = str_replace( array( "\r\n", "\r" ), "\n", $content );
		$first   = strtok( $content, "\n" );
		$first   = false === $first ? '' : $first;

		// Trennzeichen anhand der ersten Zeile erkennen.
		$delimiter = ';';
		$best      = -1;
		foreach ( array( ';', ',', "\t" ) as $candidate ) {
			$count = substr_count( $first, $candidate );
			if ( $count > $best ) {
				$best      = $count;
				$delimiter = $candidate;
			}
		}

		$stream = fopen( 'php://temp', 'r+' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- Speicher-Stream.
		if ( false === $stream ) {
			return new WP_Error( 'mbaio_csv_read', __( 'Die Datei konnte nicht gelesen werden.', 'mediabees-all-in-one' ) );
		}
		fwrite( $stream, $content ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite
		rewind( $stream );

		$rows        = array();
		$line        = 0;
		$this_header = '';
		while ( false !== ( $cells = fgetcsv( $stream, 0, $delimiter, '"', '' ) ) ) { // phpcs:ignore Generic.CodeAnalysis.AssignmentInCondition.FoundInWhileCondition
			++$line;
			if ( ! is_array( $cells ) || array( null ) === $cells ) {
				continue;
			}
			$cells = array_map(
				static function ( $cell ): string {
					$cell = trim( (string) $cell );
					// Von uns beim Export vorangestelltes Apostroph wieder entfernen.
					if ( preg_match( "/^'[=+\-@]/", $cell ) ) {
						$cell = substr( $cell, 1 );
					}
					return $cell;
				},
				$cells
			);
			if ( '' === implode( '', $cells ) ) {
				continue;
			}
			// Erste Zeile ohne Adresse am Anfang gilt als Überschrift (wird in der Meldung genannt).
			if ( 1 === $line && ! preg_match( '#^(?:/|https?://|www\.)#i', $cells[0] ) ) {
				$this_header = implode( '; ', array_slice( $cells, 0, 3 ) );
				continue;
			}
			if ( count( $rows ) >= self::MAX_ROWS ) {
				fclose( $stream ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
				/* translators: %d: Höchstzahl */
				return new WP_Error( 'mbaio_csv_rows', sprintf( __( 'Die Datei enthält mehr als %d Weiterleitungen. Bitte teile sie auf mehrere Dateien auf.', 'mediabees-all-in-one' ), self::MAX_ROWS ) );
			}
			$rows[] = array(
				'line'  => $line,
				'cells' => $cells,
			);
		}
		fclose( $stream ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose

		self::$header_skipped = $this_header;
		return $rows;
	}

	/**
	 * Importiert die Zeilen. Vorhandene Weiterleitungen mit gleicher alter Adresse werden aktualisiert.
	 *
	 * @param string $content Dateiinhalt.
	 * @return array{created:int, updated:int, errors:string[], header:string}|WP_Error
	 */
	public static function import( string $content ) {
		$rows = self::parse( $content );
		if ( is_wp_error( $rows ) ) {
			return $rows;
		}
		if ( ! $rows ) {
			return new WP_Error( 'mbaio_csv_empty', __( 'Die Datei enthält keine Weiterleitungen.', 'mediabees-all-in-one' ) );
		}

		$result = array(
			'created' => 0,
			'updated' => 0,
			'errors'  => array(),
			'header'  => self::$header_skipped,
		);
		$had_none = 0 === Store::count();

		foreach ( $rows as $row ) {
			$cells = $row['cells'];
			$type  = $cells[2] ?? '';
			// „301 – dauerhaft …“ oder „301“ akzeptieren.
			if ( preg_match( '/^\s*(\d{3})/', $type, $m ) ) {
				$type = $m[1];
			}
			if ( '410' !== $type && '' === ( $cells[1] ?? '' ) && '' !== ( $cells[0] ?? '' ) ) {
				$saved = new WP_Error( 'mbaio_target_empty', __( 'Das Ziel fehlt.', 'mediabees-all-in-one' ) );
			} else {
				$saved = Store::save( $cells[0] ?? '', $cells[1] ?? '', $type, 0, true, false );
			}

			if ( is_wp_error( $saved ) ) {
				/* translators: 1: Zeilennummer, 2: Fehler */
				$result['errors'][] = sprintf( __( 'Zeile %1$d: %2$s', 'mediabees-all-in-one' ), $row['line'], $saved->get_error_message() );
				continue;
			}
			if ( $saved['created'] ) {
				++$result['created'];
			} else {
				++$result['updated'];
			}
			// Zähler früh bzw. regelmäßig aktualisieren, damit Weiterleitungen auch dann
			// greifen, wenn ein sehr großer Import durch ein Zeitlimit abbricht.
			$done = $result['created'] + $result['updated'];
			if ( ( $had_none && 1 === $done ) || 0 === $done % 250 ) {
				Store::refresh_count();
			}
		}

		Store::refresh_count();
		return $result;
	}
}
