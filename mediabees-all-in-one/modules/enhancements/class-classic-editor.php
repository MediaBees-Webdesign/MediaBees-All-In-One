<?php
/**
 * Block-Editor (Gutenberg) deaktivieren – Inhalte werden im klassischen Editor bearbeitet.
 * Optional: klassische Widgets und kein Block-CSS im Frontend.
 *
 * Bis Version 1.7 ein eigenes Modul „Classic Editor“, seit 1.8 Teil der Optimierungen.
 *
 * @package MediaBees\AIO
 */

namespace MediaBees\AIO\Modules\Enhancements;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Classic Editor.
 */
final class Classic_Editor {

	/**
	 * Style-Handles des Block-Editors im Frontend.
	 */
	private const BLOCK_STYLE_HANDLES = array(
		'wp-block-library',
		'wp-block-library-theme',
		'classic-theme-styles',
		'global-styles',
		'core-block-supports',
	);

	/**
	 * Hooks registrieren.
	 */
	public function register(): void {
		// Späte Priorität, damit andere Plugins diese Entscheidung nicht versehentlich überschreiben.
		add_filter( 'use_block_editor_for_post_type', '__return_false', 100 );
		add_filter( 'use_block_editor_for_post', '__return_false', 100 );

		$settings = Enhancements_Module::settings();

		if ( $settings['classic_widgets'] ) {
			add_filter( 'use_widgets_block_editor', '__return_false', 100 );
			add_filter( 'gutenberg_use_widgets_block_editor', '__return_false', 100 );
		}

		if ( $settings['remove_block_styles'] ) {
			add_action( 'wp_enqueue_scripts', array( self::class, 'dequeue_block_styles' ), 100 );
		}
	}

	/**
	 * Entfernt die CSS-Dateien des Block-Editors im Frontend.
	 */
	public static function dequeue_block_styles(): void {
		foreach ( self::BLOCK_STYLE_HANDLES as $handle ) {
			wp_dequeue_style( $handle );
		}
	}

	/**
	 * Name eines anderen aktiven Plugins mit derselben Aufgabe oder null.
	 */
	public static function other_plugin(): ?string {
		if ( class_exists( 'Classic_Editor', false ) ) {
			return 'Classic Editor';
		}
		if ( defined( 'DISABLE_GUTENBERG_VERSION' ) || function_exists( 'disable_gutenberg' ) ) {
			return 'Disable Gutenberg';
		}
		if ( class_exists( 'Classic_Widgets', false ) || function_exists( 'classic_widgets_init' ) ) {
			return 'Classic Widgets';
		}
		return null;
	}
}
