<?php
/**
 * Fußzeile im Admin-Bereich ausblenden: „Danke für dein Vertrauen in WordPress.“ und die
 * WordPress-Version unten rechts (inkl. Update-Hinweis dort) – für alle Benutzer.
 *
 * @package MediaBees\AIO
 */

namespace MediaBees\AIO\Modules\Enhancements;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Admin-Fußzeile aus.
 */
final class Admin_Footer {

	/**
	 * Hooks registrieren (nach WordPress, das die Version mit Priorität 10 einträgt).
	 */
	public function register(): void {
		add_filter( 'admin_footer_text', '__return_empty_string', 99 );
		add_filter( 'update_footer', '__return_empty_string', 99 );
	}
}
