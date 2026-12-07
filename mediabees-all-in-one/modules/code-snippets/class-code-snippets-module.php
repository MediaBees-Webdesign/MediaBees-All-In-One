<?php
/**
 * Modul „Code Snippets“: eigener HTML-, JavaScript- und CSS-Code im Kopfbereich,
 * am Anfang oder am Ende der Seite – global oder auf ausgewählten Seiten.
 *
 * @package MediaBees\AIO
 */

namespace MediaBees\AIO\Modules\Code_Snippets;

use MediaBees\AIO\Admin_Dashboard;
use MediaBees\AIO\Module;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Code-Snippets-Modul.
 */
final class Code_Snippets_Module extends Module {

	/**
	 * Modul-ID.
	 */
	public const ID = 'code-snippets';

	/**
	 * {@inheritDoc}
	 */
	public static function id(): string {
		return self::ID;
	}

	/**
	 * {@inheritDoc}
	 */
	public function name(): string {
		return __( 'Code Snippets', 'mediabees-all-in-one' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function description(): string {
		return __( 'Eigener HTML-, JavaScript- und CSS-Code im Kopfbereich oder am Anfang bzw. Ende der Seite – global oder auf ausgewählten Seiten.', 'mediabees-all-in-one' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function icon(): string {
		return 'dashicons-editor-code';
	}

	/**
	 * {@inheritDoc}
	 */
	public function keywords(): array {
		return array( __( 'Code Snippets Snippet HTML JavaScript CSS head body footer Tracking Google Tag Manager Analytics Pixel Meta-Tag Skript Header Footer einfügen', 'mediabees-all-in-one' ) );
	}

	/**
	 * {@inheritDoc}
	 */
	public function boot(): void {
		if ( ! is_admin() ) {
			( new Output() )->register();
		}
		$this->register_admin_page();
	}

	/**
	 * {@inheritDoc}
	 */
	public function register_admin_page(): void {
		if ( is_admin() ) {
			( new Settings_Page() )->register();
		}
	}

	/**
	 * {@inheritDoc}
	 */
	public function on_enable(): void {
		Store::purge_caches();
	}

	/**
	 * {@inheritDoc}
	 */
	public function on_disable(): void {
		Store::purge_caches();
	}

	/**
	 * Snippets gehören zum Export der Plugin-Einstellungen. Beim Import kommen sie ausgeschaltet
	 * und ohne Seitenauswahl an (siehe Store::sanitize_import()).
	 *
	 * @return array<string, callable>
	 */
	public static function exportable_options(): array {
		return array( Store::OPTION => array( Store::class, 'sanitize_import' ) );
	}

	/**
	 * {@inheritDoc}
	 */
	public static function uninstall(): void {
		delete_option( Store::OPTION );
	}

	/**
	 * {@inheritDoc}
	 */
	public function settings_url(): ?string {
		return Admin_Dashboard::page_url( Settings_Page::SLUG );
	}

	/**
	 * {@inheritDoc}
	 */
	public function status_notice(): ?string {
		if ( defined( 'DISALLOW_UNFILTERED_HTML' ) && DISALLOW_UNFILTERED_HTML ) {
			return __( 'In der wp-config.php ist DISALLOW_UNFILTERED_HTML gesetzt – Snippets können nicht bearbeitet werden.', 'mediabees-all-in-one' );
		}
		return null;
	}
}
