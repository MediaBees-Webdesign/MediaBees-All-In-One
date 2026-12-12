<?php
/**
 * Einbettungen (oEmbed) abschalten.
 *
 * - Andere Websites können Beiträge dieser Website nicht mehr als Vorschau-Karte
 *   einbetten (Discovery-Links, REST-Endpunkt und /embed/-Adressen entfallen).
 * - Auf dieser Website werden nur noch bekannte Anbieter eingebettet (YouTube,
 *   Vimeo, Spotify …), keine beliebigen fremden WordPress-Seiten.
 * - Das Skript wp-embed und der Block „WordPress einbetten“ entfallen.
 *
 * Videos über bekannte Anbieter und Elementor-Video-Widgets funktionieren weiter.
 *
 * @package MediaBees\AIO
 */

namespace MediaBees\AIO\Modules\Security;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Einbettungen aus.
 */
final class Disable_Embeds {

	/**
	 * Hooks registrieren.
	 */
	public function register(): void {
		// Discovery-Links und Host-Skript im Seitenkopf.
		remove_action( 'wp_head', 'wp_oembed_add_discovery_links' );
		remove_action( 'wp_head', 'wp_oembed_add_host_js' );
		remove_filter( 'embed_oembed_html', 'wp_maybe_enqueue_oembed_host_js' );

		// Nur bekannte Anbieter einbetten, keine Discovery bei beliebigen Seiten.
		add_filter( 'embed_oembed_discover', '__return_false', 999 );
		remove_filter( 'oembed_dataparse', 'wp_filter_oembed_result', 10 );
		remove_filter( 'pre_oembed_result', 'wp_filter_pre_oembed_result', 10 );

		// REST-Endpunkt für fremde Seiten entfernen; den Proxy braucht der Block-Editor
		// für YouTube & Co. weiterhin.
		add_filter( 'rest_endpoints', array( $this, 'remove_endpoint' ) );

		add_action( 'wp_enqueue_scripts', array( $this, 'deregister_script' ), 100 );
		add_filter( 'tiny_mce_plugins', array( $this, 'remove_tinymce_plugin' ) );
		add_action( 'enqueue_block_editor_assets', array( $this, 'remove_block_variation' ) );

		// /beitrag/embed/ bzw. ?embed=true auf den Beitrag selbst umleiten.
		add_action( 'template_redirect', array( $this, 'redirect_embed' ), 2 );
	}

	/**
	 * REST-Route /oembed/1.0/embed entfernen.
	 *
	 * @param array<string, mixed> $endpoints Routen.
	 * @return array<string, mixed>
	 */
	public function remove_endpoint( $endpoints ) {
		if ( is_array( $endpoints ) ) {
			unset( $endpoints['/oembed/1.0/embed'] );
		}
		return $endpoints;
	}

	/**
	 * Skript wp-embed nicht mehr laden.
	 */
	public function deregister_script(): void {
		wp_deregister_script( 'wp-embed' );
	}

	/**
	 * TinyMCE-Plugin „wpembed“ (Classic Editor) entfernen.
	 *
	 * @param mixed $plugins Plugins.
	 * @return mixed
	 */
	public function remove_tinymce_plugin( $plugins ) {
		return is_array( $plugins ) ? array_values( array_diff( $plugins, array( 'wpembed' ) ) ) : $plugins;
	}

	/**
	 * Block „WordPress einbetten“ im Block-Editor ausblenden.
	 */
	public function remove_block_variation(): void {
		wp_register_script( 'mbaio-disable-embeds', false, array( 'wp-blocks', 'wp-dom-ready' ), MBAIO_VERSION, true );
		wp_enqueue_script( 'mbaio-disable-embeds' );
		wp_add_inline_script(
			'mbaio-disable-embeds',
			'wp.domReady(function(){try{wp.blocks.unregisterBlockVariation("core/embed","wordpress");}catch(e){}});'
		);
	}

	/**
	 * Einbettungs-Ansicht eines Beitrags auf den Beitrag umleiten.
	 */
	public function redirect_embed(): void {
		if ( ! is_embed() ) {
			return;
		}
		$url = is_singular() ? get_permalink( get_queried_object_id() ) : home_url( '/' );
		wp_safe_redirect( is_string( $url ) && '' !== $url ? $url : home_url( '/' ), 301, 'MB All-In-One' );
		exit;
	}
}
