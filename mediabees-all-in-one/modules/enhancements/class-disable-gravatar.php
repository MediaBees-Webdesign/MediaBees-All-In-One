<?php
/**
 * Gravatar deaktivieren: Profilbilder kommen aus dem Plugin statt von gravatar.com.
 * Dadurch werden keine Daten (E-Mail-Hashes, IP-Adressen) an Gravatar übertragen.
 *
 * @package MediaBees\AIO
 */

namespace MediaBees\AIO\Modules\Enhancements;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Gravatar aus.
 */
final class Disable_Gravatar {

	/**
	 * Hooks registrieren.
	 */
	public function register(): void {
		add_filter( 'pre_get_avatar_data', array( $this, 'local_avatar' ), 10 );
		add_filter( 'user_profile_picture_description', array( $this, 'profile_description' ) );
	}

	/**
	 * Lokales Standardbild statt Gravatar. Weil die URL gesetzt ist, fragt WordPress Gravatar gar nicht an.
	 *
	 * @param array<string, mixed> $args Avatar-Daten.
	 * @return array<string, mixed>
	 */
	public function local_avatar( $args ) {
		if ( ! is_array( $args ) ) {
			return $args;
		}
		$args['url']          = MBAIO_URL . 'modules/enhancements/assets/avatar.svg';
		$args['found_avatar'] = false;
		return $args;
	}

	/**
	 * Hinweis im Benutzerprofil statt Gravatar-Link.
	 *
	 * @return string
	 */
	public function profile_description() {
		return esc_html__( 'Gravatar ist auf dieser Website deaktiviert. Es wird ein neutrales Standardbild verwendet.', 'mediabees-all-in-one' );
	}
}
