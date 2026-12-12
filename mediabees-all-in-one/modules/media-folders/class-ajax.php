<?php
/**
 * Medienordner: AJAX-Aktionen der Ordnerleiste.
 *
 * Jede Aktion prüft Nonce und Berechtigung und liefert den aktuellen Ordnerbaum zurück.
 *
 * @package MediaBees\AIO
 */

namespace MediaBees\AIO\Modules\Media_Folders;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * AJAX.
 */
final class Ajax {

	/**
	 * Nonce-Aktion.
	 */
	public const NONCE = 'mbaio_mf';

	/**
	 * Aktionen => [Methode, benötigte Berechtigung].
	 */
	private const ACTIONS = array(
		'mbaio_mf_tree'   => array( 'tree', Folders::CAP_ASSIGN ),
		'mbaio_mf_create' => array( 'create', Folders::CAP_MANAGE ),
		'mbaio_mf_rename' => array( 'rename', Folders::CAP_MANAGE ),
		'mbaio_mf_delete' => array( 'delete', Folders::CAP_MANAGE ),
		'mbaio_mf_move'   => array( 'move', Folders::CAP_MANAGE ),
		'mbaio_mf_assign' => array( 'assign', Folders::CAP_ASSIGN ),
	);

	/**
	 * Hooks registrieren.
	 */
	public function register(): void {
		foreach ( array_keys( self::ACTIONS ) as $action ) {
			add_action( 'wp_ajax_' . $action, array( $this, 'dispatch' ) );
		}
	}

	/**
	 * Gemeinsamer Einstieg: Prüfungen, dann Aktion.
	 */
	public function dispatch(): void {
		$action = isset( $_REQUEST['action'] ) ? sanitize_key( wp_unslash( $_REQUEST['action'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Nonce folgt.
		if ( ! isset( self::ACTIONS[ $action ] ) ) {
			wp_send_json_error( array( 'message' => __( 'Unbekannte Aktion.', 'mediabees-all-in-one' ) ), 400 );
		}
		if ( ! check_ajax_referer( self::NONCE, 'nonce', false ) ) {
			wp_send_json_error( array( 'message' => __( 'Die Sitzung ist abgelaufen. Bitte lade die Seite neu.', 'mediabees-all-in-one' ) ), 403 );
		}
		[ $method, $cap ] = self::ACTIONS[ $action ];
		if ( ! current_user_can( $cap ) ) {
			wp_send_json_error( array( 'message' => __( 'Dafür fehlt dir die Berechtigung.', 'mediabees-all-in-one' ) ), 403 );
		}

		$result = $this->$method();
		if ( is_wp_error( $result ) ) {
			wp_send_json_error( array( 'message' => $result->get_error_message() ), 400 );
		}
		wp_send_json_success(
			array_merge(
				is_array( $result ) ? $result : array(),
				array( 'tree' => Folders::tree_data() )
			)
		);
	}

	/**
	 * Ganzzahl aus dem POST.
	 *
	 * @param string $key Schlüssel.
	 */
	private static function int( string $key ): int {
		return isset( $_POST[ $key ] ) && is_scalar( $_POST[ $key ] ) ? (int) $_POST[ $key ] : 0; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- In dispatch() geprüft.
	}

	/**
	 * Liste von Ganzzahlen aus dem POST (Feld[] oder kommagetrennt).
	 *
	 * @param string $key Schlüssel.
	 * @return int[]
	 */
	private static function ints( string $key ): array {
		$raw = $_POST[ $key ] ?? array(); // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- In dispatch() geprüft, Werte werden zu Ganzzahlen.
		if ( is_string( $raw ) ) {
			$raw = explode( ',', $raw );
		}
		if ( ! is_array( $raw ) ) {
			return array();
		}
		$ids = array();
		foreach ( array_slice( $raw, 0, 2000 ) as $value ) {
			if ( is_scalar( $value ) && (int) $value > 0 ) {
				$ids[] = (int) $value;
			}
		}
		return array_values( array_unique( $ids ) );
	}

	/**
	 * Text aus dem POST.
	 *
	 * @param string $key Schlüssel.
	 */
	private static function text( string $key ): string {
		return isset( $_POST[ $key ] ) && is_scalar( $_POST[ $key ] ) ? Folders::sanitize_name( wp_unslash( (string) $_POST[ $key ] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- In dispatch() geprüft.
	}

	/**
	 * Nur den Baum liefern.
	 *
	 * @return array<string, mixed>
	 */
	private function tree(): array {
		return array();
	}

	/**
	 * Ordner anlegen.
	 *
	 * @return array<string, mixed>|\WP_Error
	 */
	private function create() {
		$id = Folders::create( self::text( 'name' ), max( 0, self::int( 'parent' ) ) );
		return is_wp_error( $id ) ? $id : array( 'id' => $id );
	}

	/**
	 * Ordner umbenennen.
	 *
	 * @return array<string, mixed>|\WP_Error
	 */
	private function rename() {
		$result = Folders::rename( self::int( 'id' ), self::text( 'name' ) );
		return is_wp_error( $result ) ? $result : array();
	}

	/**
	 * Ordner löschen.
	 *
	 * @return array<string, mixed>|\WP_Error
	 */
	private function delete() {
		$result = Folders::delete( self::int( 'id' ) );
		return is_wp_error( $result ) ? $result : array();
	}

	/**
	 * Ordner verschieben / anordnen.
	 *
	 * @return array<string, mixed>|\WP_Error
	 */
	private function move() {
		$result = Folders::move( self::int( 'id' ), max( 0, self::int( 'parent' ) ), self::ints( 'order' ) );
		return is_wp_error( $result ) ? $result : array();
	}

	/**
	 * Dateien in einen Ordner legen (0 = „Ohne Ordner“).
	 *
	 * @return array<string, mixed>|\WP_Error
	 */
	private function assign() {
		$ids = self::ints( 'ids' );
		if ( ! $ids ) {
			return new \WP_Error( 'empty', __( 'Keine Dateien ausgewählt.', 'mediabees-all-in-one' ) );
		}
		$count = Folders::assign( $ids, self::int( 'folder' ) );
		return is_wp_error( $count ) ? $count : array( 'moved' => $count );
	}
}
