<?php
/**
 * Patchnotes: liest CHANGELOG.md und zeigt sie im Dashboard in einem Dialog an.
 *
 * @package MediaBees\AIO
 */

namespace MediaBees\AIO;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Changelog.
 */
final class Changelog {

	/**
	 * Wie viele ältere Versionen im Dialog angezeigt werden.
	 */
	private const OLDER_LIMIT = 10;

	/**
	 * Alle Versionen, neueste zuerst.
	 *
	 * @return array<int, array{version:string, date:string, html:string}>
	 */
	public static function entries(): array {
		$file = MBAIO_PATH . 'CHANGELOG.md';
		if ( ! is_readable( $file ) ) {
			return array();
		}
		$content = (string) file_get_contents( $file ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Lokale Plugin-Datei.
		return self::parse( $content );
	}

	/**
	 * Neueste Version (oder leeres Array).
	 *
	 * @return array{version?:string, date?:string, html?:string}
	 */
	public static function latest(): array {
		$entries = self::entries();
		return $entries ? $entries[0] : array();
	}

	/**
	 * Zerlegt das Markdown in Versionen. Es wird nur ein kleiner, sicherer Teil von
	 * Markdown unterstützt; aller Text wird vorher escaped.
	 *
	 * @param string $markdown Inhalt der CHANGELOG.md.
	 * @return array<int, array{version:string, date:string, html:string}>
	 */
	public static function parse( string $markdown ): array {
		$entries = array();
		$current = null;
		$lines   = preg_split( '/\R/u', $markdown ) ?: array();

		foreach ( $lines as $line ) {
			if ( preg_match( '/^##\s+\[([0-9][0-9A-Za-z.\-]*)\]\s*(?:[–-]\s*(\d{4}-\d{2}-\d{2}))?/u', $line, $m ) ) {
				if ( null !== $current ) {
					$entries[] = $current;
				}
				$current = array(
					'version' => $m[1],
					'date'    => $m[2] ?? '',
					'lines'   => array(),
				);
				continue;
			}
			if ( null !== $current ) {
				$current['lines'][] = $line;
			}
		}
		if ( null !== $current ) {
			$entries[] = $current;
		}

		return array_map(
			static function ( array $entry ): array {
				return array(
					'version' => $entry['version'],
					'date'    => $entry['date'],
					'html'    => self::to_html( $entry['lines'] ),
				);
			},
			$entries
		);
	}

	/**
	 * Wandelt die Zeilen einer Version in HTML um (Überschriften, verschachtelte Listen, Absätze).
	 *
	 * @param string[] $lines Zeilen.
	 */
	private static function to_html( array $lines ): string {
		$html  = '';
		$depth = 0; // Offene Listenebenen.

		foreach ( $lines as $line ) {
			if ( '' === trim( $line ) ) {
				continue;
			}
			if ( preg_match( '/^###\s+(.+)$/u', $line, $m ) ) {
				$html .= str_repeat( '</li></ul>', $depth );
				$depth = 0;
				$html .= '<h4>' . self::inline( $m[1] ) . '</h4>';
				continue;
			}
			if ( preg_match( '/^(\s*)[-*]\s+(.+)$/u', $line, $m ) ) {
				$level = min( 3, intdiv( strlen( str_replace( "\t", '  ', $m[1] ) ), 2 ) + 1 );
				if ( $level > $depth ) {
					$html .= str_repeat( '<ul>', $level - $depth ) . '<li>';
				} else {
					$html .= str_repeat( '</li></ul>', $depth - $level ) . '</li><li>';
				}
				$depth = $level;
				$html .= self::inline( $m[2] );
				continue;
			}
			$html .= str_repeat( '</li></ul>', $depth );
			$depth = 0;
			$html .= '<p>' . self::inline( trim( $line ) ) . '</p>';
		}

		return $html . str_repeat( '</li></ul>', $depth );
	}

	/**
	 * Inline-Formatierung: **fett** und `Code`. Text wird zuerst escaped.
	 *
	 * @param string $text Text.
	 */
	private static function inline( string $text ): string {
		$text = esc_html( $text );
		$text = preg_replace( '/\*\*(.+?)\*\*/u', '<strong>$1</strong>', $text ) ?? $text;
		return preg_replace( '/`([^`]+)`/u', '<code>$1</code>', $text ) ?? $text;
	}

	/**
	 * Datum im deutschen Format.
	 *
	 * @param string $date Datum (JJJJ-MM-TT).
	 */
	private static function format_date( string $date ): string {
		if ( ! preg_match( '/^(\d{4})-(\d{2})-(\d{2})$/', $date, $m ) ) {
			return '';
		}
		return $m[3] . '.' . $m[2] . '.' . $m[1];
	}

	/**
	 * Gibt den Dialog mit den Patchnotes aus (wird per Button geöffnet).
	 */
	public static function render_dialog(): void {
		$entries = self::entries();
		if ( ! $entries ) {
			return;
		}
		$latest = array_shift( $entries );
		$older  = array_slice( $entries, 0, self::OLDER_LIMIT );
		?>
		<dialog class="mbaio-dialog" id="mbaio-changelog" aria-labelledby="mbaio-changelog-title">
			<div class="mbaio-dialog__head">
				<h2 class="mbaio-dialog__title" id="mbaio-changelog-title"><?php esc_html_e( 'Patchnotes', 'mediabees-all-in-one' ); ?></h2>
				<button type="button" class="mbaio-dialog__close" data-mbaio-close>
					<span class="dashicons dashicons-no-alt" aria-hidden="true"></span>
					<span class="screen-reader-text"><?php esc_html_e( 'Patchnotes schließen', 'mediabees-all-in-one' ); ?></span>
				</button>
			</div>
			<div class="mbaio-dialog__body">
				<?php self::render_entry( $latest, true ); ?>

				<?php if ( $older ) : ?>
					<details class="mbaio-changelog__older">
						<summary><?php esc_html_e( 'Ältere Versionen anzeigen', 'mediabees-all-in-one' ); ?></summary>
						<?php
						foreach ( $older as $entry ) {
							self::render_entry( $entry, false );
						}
						?>
					</details>
				<?php endif; ?>
			</div>
		</dialog>
		<?php
	}

	/**
	 * Eine Version.
	 *
	 * @param array{version:string, date:string, html:string} $entry  Version.
	 * @param bool                                             $is_new Neueste Version?
	 */
	private static function render_entry( array $entry, bool $is_new ): void {
		$date = self::format_date( $entry['date'] );
		?>
		<section class="mbaio-changelog__entry">
			<h3 class="mbaio-changelog__version">
				<?php
				/* translators: %s: Versionsnummer */
				echo esc_html( sprintf( __( 'Version %s', 'mediabees-all-in-one' ), $entry['version'] ) );
				?>
				<?php if ( $is_new && MBAIO_VERSION === $entry['version'] ) : ?>
					<span class="mbaio-badge-new"><?php esc_html_e( 'Installiert', 'mediabees-all-in-one' ); ?></span>
				<?php endif; ?>
			</h3>
			<?php if ( '' !== $date ) : ?>
				<p class="mbaio-changelog__date"><?php echo esc_html( $date ); ?></p>
			<?php endif; ?>
			<?php echo $entry['html']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- In to_html()/inline() escaped. ?>
		</section>
		<?php
	}
}
