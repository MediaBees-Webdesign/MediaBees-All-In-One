<?php
/**
 * Semantik: kurze Zeile im SEO-Kasten beim Bearbeiten einer Seite (Stand der letzten Prüfung).
 *
 * @package MediaBees\AIO
 */

namespace MediaBees\AIO\Modules\Semantics;

use MediaBees\AIO\Admin_Dashboard;
use WP_Post;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Zeile im SEO-Kasten.
 */
final class Editor_Note {

	/**
	 * Ausgeben (Aktion mbaio_seo_box_notes).
	 *
	 * @param mixed $post Beitrag.
	 */
	public static function render( $post ): void {
		if ( ! $post instanceof WP_Post || ! in_array( $post->post_type, Scanner::post_types(), true ) ) {
			return;
		}
		$summary = Store::summary();
		$data    = Store::page( $post->ID );
		$current = null !== $data && (int) get_post_meta( $post->ID, Store::META_SCAN, true ) === $summary['scan'] && $summary['finished'];
		$link    = current_user_can( Admin_Dashboard::CAPABILITY ) ? Settings_Page::url( 'mbaio-sem-page-' . $post->ID ) : '';

		if ( ! $current ) {
			$state = 'none';
			$text  = 'publish' === $post->post_status
				? __( 'Noch nicht geprüft – die Seite kommt bei der nächsten Semantik-Prüfung dran.', 'mediabees-all-in-one' )
				: __( 'Wird nach dem Veröffentlichen bei der nächsten Semantik-Prüfung geprüft.', 'mediabees-all-in-one' );
			$link  = '' !== $link ? Settings_Page::url() : '';
		} elseif ( $data['code'] < 200 || $data['code'] >= 300 ) {
			$state = 'none';
			$text  = __( 'Die Seite ließ sich bei der letzten Prüfung nicht abrufen.', 'mediabees-all-in-one' );
		} else {
			$ignored = Store::ignored();
			$open    = array_values( array_filter( $data['i'], static fn( $issue ) => ! isset( $ignored[ Analyzer::hash( $post->ID, $issue ) ] ) ) );
			$errors  = array_values( array_filter( $open, static fn( $issue ) => 'error' === $issue['sev'] ) );
			$h1      = count( array_filter( $data['h'], static fn( $h ) => 1 === (int) $h[0] ) );
			if ( $errors ) {
				$state = 'bad';
				$text  = (string) $errors[0]['msg'];
				if ( count( $open ) > 1 ) {
					/* translators: %d: Anzahl */
					$text .= ' ' . sprintf( _n( '(+%d weiterer Fund)', '(+%d weitere Funde)', count( $open ) - 1, 'mediabees-all-in-one' ), count( $open ) - 1 );
				}
			} elseif ( $open ) {
				$state = 'ok-hint';
				/* translators: %d: Anzahl Hinweise */
				$text = ( 1 === $h1 ? '1 × H1 ✓ · ' : '' ) . sprintf( _n( '%d Hinweis', '%d Hinweise', count( $open ), 'mediabees-all-in-one' ), count( $open ) ) . ': ' . (string) $open[0]['msg'];
			} else {
				$state = 'ok';
				/* translators: %d: Anzahl Überschriften */
				$text = sprintf( _n( '1 × H1 ✓ · Ebenen in Ordnung (%d Überschrift).', '1 × H1 ✓ · Ebenen in Ordnung (%d Überschriften).', count( $data['h'] ), 'mediabees-all-in-one' ), count( $data['h'] ) );
			}
			/* translators: %s: Datum */
			$text .= ' ' . sprintf( __( 'Stand: %s.', 'mediabees-all-in-one' ), wp_date( get_option( 'date_format' ), $data['t'] ) );
		}
		?>
		<p class="mbaio-sem-note mbaio-sem-note--<?php echo esc_attr( $state ); ?>">
			<strong><?php esc_html_e( 'Überschriften:', 'mediabees-all-in-one' ); ?></strong>
			<?php echo esc_html( $text ); ?>
			<?php if ( '' !== $link ) : ?>
				<a href="<?php echo esc_url( $link ); ?>"><?php echo esc_html( $current ? __( 'Gliederung ansehen', 'mediabees-all-in-one' ) : __( 'Zur Semantik-Prüfung', 'mediabees-all-in-one' ) ); ?></a>
			<?php endif; ?>
		</p>
		<?php
	}
}
