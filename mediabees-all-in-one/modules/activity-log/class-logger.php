<?php
/**
 * Aktivitätsprotokoll: Ereignisse erfassen.
 *
 * Protokolliert werden Anmeldungen, Änderungen an Inhalten (Seiten, Beiträge, Elementor-
 * Vorlagen), Medien, Plugins, Themes, WordPress-Updates, Benutzern und Einstellungen.
 * Inhalte von Formularen, Kommentare und Passwörter werden nie gespeichert.
 *
 * @package MediaBees\AIO
 */

namespace MediaBees\AIO\Modules\Activity_Log;

use MediaBees\AIO\Client_Ip;
use MediaBees\AIO\Module_Registry;
use MediaBees\AIO\Plugin;
use MediaBees\AIO\Settings_Transfer;
use WP_Post;
use WP_User;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Erfassung.
 */
final class Logger {

	/**
	 * Inhaltstypen von Elementor, die zusätzlich zu den öffentlichen Typen zählen.
	 */
	private const EXTRA_TYPES = array( 'elementor_library', 'e-landing-page', 'e-floating-buttons' );

	/**
	 * WordPress-Einstellungen, deren Änderung protokolliert wird.
	 */
	private const CORE_OPTIONS = array(
		'blogname',
		'blogdescription',
		'siteurl',
		'home',
		'admin_email',
		'new_admin_email',
		'users_can_register',
		'default_role',
		'WPLANG',
		'timezone_string',
		'gmt_offset',
		'date_format',
		'time_format',
		'start_of_week',
		'show_on_front',
		'page_on_front',
		'page_for_posts',
		'posts_per_page',
		'blog_public',
		'permalink_structure',
		'category_base',
		'tag_base',
		'default_comment_status',
		'comment_registration',
		'uploads_use_yearmonth_folders',
		'wp_page_for_privacy_policy',
	);

	/**
	 * Namen von Plugins/Themes vor dem Löschen.
	 *
	 * @var array<string, string>
	 */
	private static array $pending_names = array();

	/**
	 * Hooks registrieren.
	 */
	public function register(): void {
		// Anmeldung.
		add_action( 'wp_login', array( $this, 'on_login' ), 10, 2 );
		add_action( 'wp_login_failed', array( $this, 'on_login_failed' ), 10, 1 );
		add_action( 'wp_logout', array( $this, 'on_logout' ), 10, 1 );

		// Inhalte.
		add_action( 'transition_post_status', array( $this, 'on_transition' ), 10, 3 );
		add_action( 'post_updated', array( $this, 'on_post_updated' ), 10, 3 );
		add_action( 'before_delete_post', array( $this, 'on_delete_post' ), 10, 2 );

		// Medien.
		add_action( 'add_attachment', array( $this, 'on_add_attachment' ) );
		add_action( 'delete_attachment', array( $this, 'on_delete_attachment' ), 10, 1 );

		// Plugins und Themes.
		add_action( 'activated_plugin', array( $this, 'on_plugin_activated' ), 10, 1 );
		add_action( 'deactivated_plugin', array( $this, 'on_plugin_deactivated' ), 10, 1 );
		add_action( 'delete_plugin', array( $this, 'remember_plugin_name' ), 10, 1 );
		add_action( 'deleted_plugin', array( $this, 'on_plugin_deleted' ), 10, 2 );
		add_action( 'upgrader_process_complete', array( $this, 'on_upgrader' ), 10, 2 );
		add_action( 'switch_theme', array( $this, 'on_switch_theme' ), 10, 1 );
		add_action( 'delete_theme', array( $this, 'remember_theme_name' ), 10, 1 );
		add_action( 'deleted_theme', array( $this, 'on_theme_deleted' ), 10, 2 );
		add_action( '_core_updated_successfully', array( $this, 'on_core_updated' ), 10, 1 );

		// Benutzer.
		add_action( 'user_register', array( $this, 'on_user_register' ), 10, 1 );
		add_action( 'delete_user', array( $this, 'on_user_delete' ), 10, 1 );
		add_action( 'set_user_role', array( $this, 'on_role_changed' ), 10, 3 );

		// Einstellungen.
		add_action( 'updated_option', array( $this, 'on_option_updated' ), 10, 3 );
		add_action( 'added_option', array( $this, 'on_option_added' ), 10, 2 );
	}

	/* ---------------------------------------------------------------------
	 * Schreiben
	 * ------------------------------------------------------------------- */

	/**
	 * Eintrag schreiben.
	 *
	 * @param string               $area   Bereich.
	 * @param string               $action Aktion.
	 * @param array<string, mixed> $args   object_type, object_id, title, details, user (WP_User), ckey.
	 */
	public static function log( string $area, string $action, array $args = array() ): void {
		$user = $args['user'] ?? wp_get_current_user();
		$row  = array(
			'area'        => $area,
			'action'      => $action,
			'object_type' => (string) ( $args['object_type'] ?? '' ),
			'object_id'   => (int) ( $args['object_id'] ?? 0 ),
			'title'       => (string) ( $args['title'] ?? '' ),
			'details'     => (string) ( $args['details'] ?? '' ),
			'ip'          => self::ip(),
		);
		if ( $user instanceof WP_User && $user->exists() ) {
			$row['user_id']    = (int) $user->ID;
			$row['user_login'] = (string) $user->user_login;
			$row['user_role']  = (string) ( $user->roles ? reset( $user->roles ) : '' );
		} elseif ( isset( $args['user_login'] ) ) {
			$row['user_login'] = (string) $args['user_login'];
		}
		if ( ! empty( $args['ckey'] ) ) {
			$row['ckey'] = $area . '|' . $action . '|' . (string) $args['ckey'] . '|' . ( $row['user_id'] ?? 0 ) . '|' . ( $row['user_login'] ?? '' );
		}
		Db::insert( $row );
	}

	/**
	 * IP-Adresse – je nach Einstellung gekürzt.
	 */
	private static function ip(): string {
		if ( wp_doing_cron() || ( defined( 'WP_CLI' ) && WP_CLI ) ) {
			return '';
		}
		$ip = Client_Ip::get();
		if ( '' === $ip || Activity_Log_Module::settings()['full_ip'] ) {
			return $ip;
		}
		return self::anonymize( $ip );
	}

	/**
	 * IP-Adresse kürzen: 192.168.1.xxx bzw. die ersten drei Blöcke einer IPv6-Adresse.
	 *
	 * @param string $ip IP-Adresse.
	 */
	public static function anonymize( string $ip ): string {
		if ( false !== filter_var( $ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4 ) ) {
			return (string) preg_replace( '/\.\d+$/', '.xxx', $ip );
		}
		if ( false !== filter_var( $ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6 ) ) {
			$packed = inet_pton( $ip );
			$full   = false !== $packed ? implode( ':', str_split( bin2hex( $packed ), 4 ) ) : $ip;
			$parts  = explode( ':', $full );
			return implode( ':', array_slice( $parts, 0, 3 ) ) . ':xxxx::';
		}
		return '';
	}

	/* ---------------------------------------------------------------------
	 * Anmeldung
	 * ------------------------------------------------------------------- */

	/**
	 * Erfolgreich angemeldet.
	 *
	 * @param string  $login Benutzername.
	 * @param WP_User $user  Benutzer.
	 */
	public function on_login( $login, $user ): void {
		if ( ! $user instanceof WP_User ) {
			return;
		}
		if ( null !== self::$via_cockpit ) {
			self::log(
				'login',
				'login_cockpit',
				array(
					'user'  => $user,
					'title' => self::$via_cockpit,
				)
			);
			return;
		}
		self::log( 'login', 'login', array( 'user' => $user ) );
	}

	/**
	 * Gesetzt, während der Ein-Klick-Login aus dem Cockpit anmeldet (Wert: Cockpit-Nutzer).
	 *
	 * @var string|null
	 */
	public static ?string $via_cockpit = null;

	/**
	 * Anmeldung fehlgeschlagen (gleiche Versuche werden zusammengefasst).
	 *
	 * Gespeichert wird nur der Name eines bestehenden Kontos. Eine unbekannte Eingabe
	 * landet nie im Protokoll – sie könnte ein versehentlich ins Benutzerfeld getipptes
	 * Passwort sein. Sie erscheint als „Unbekannter Benutzername“.
	 *
	 * @param string $username Eingegebener Benutzername.
	 */
	public function on_login_failed( $username ): void {
		$name = self::known_login( (string) $username );
		self::log(
			'login',
			'login_failed',
			array(
				'user'       => null,
				'user_login' => '',
				'title'      => $name,
				'ckey'       => md5( strtolower( $name ) . '|' . self::ip() ),
			)
		);
	}

	/**
	 * Benutzername eines bestehenden Kontos zu einer Eingabe (Benutzername oder E-Mail), sonst leer.
	 *
	 * @param string $input Eingabe im Anmeldeformular.
	 */
	public static function known_login( string $input ): string {
		$input = trim( $input );
		if ( '' === $input ) {
			return '';
		}
		$user = get_user_by( 'login', $input );
		if ( ! $user instanceof WP_User && is_email( $input ) ) {
			$user = get_user_by( 'email', $input );
		}
		return $user instanceof WP_User ? (string) $user->user_login : '';
	}

	/**
	 * Abgemeldet.
	 *
	 * @param int $user_id Benutzer-ID.
	 */
	public function on_logout( $user_id = 0 ): void {
		$user = get_userdata( (int) $user_id );
		if ( $user instanceof WP_User ) {
			self::log( 'login', 'logout', array( 'user' => $user ) );
		}
	}

	/* ---------------------------------------------------------------------
	 * Inhalte
	 * ------------------------------------------------------------------- */

	/**
	 * Wird dieser Inhaltstyp protokolliert?
	 *
	 * @param WP_Post $post Beitrag.
	 */
	private static function tracked( WP_Post $post ): bool {
		if ( 'attachment' === $post->post_type || wp_is_post_revision( $post ) || wp_is_post_autosave( $post ) ) {
			return false;
		}
		return in_array( $post->post_type, self::EXTRA_TYPES, true ) || is_post_type_viewable( $post->post_type );
	}

	/**
	 * Angaben zu einem Beitrag.
	 *
	 * @param WP_Post $post Beitrag.
	 * @return array<string, mixed>
	 */
	private static function post_args( WP_Post $post ): array {
		$type  = get_post_type_object( $post->post_type );
		$title = trim( wp_strip_all_tags( (string) $post->post_title ) );
		return array(
			'object_type' => $post->post_type,
			'object_id'   => (int) $post->ID,
			'title'       => '' !== $title ? $title : __( '(ohne Titel)', 'mediabees-all-in-one' ),
			'details'     => $type ? (string) $type->labels->singular_name : $post->post_type,
		);
	}

	/**
	 * Statuswechsel: erstellt, veröffentlicht, zurückgezogen, Papierkorb, wiederhergestellt.
	 *
	 * @param string  $new  Neuer Status.
	 * @param string  $old  Alter Status.
	 * @param WP_Post $post Beitrag.
	 */
	public function on_transition( $new, $old, $post ): void {
		if ( ! $post instanceof WP_Post || $new === $old || ! self::tracked( $post ) || in_array( $new, array( 'auto-draft', 'inherit' ), true ) ) {
			return;
		}
		$action = '';
		if ( 'trash' === $new ) {
			$action = 'trashed';
		} elseif ( 'trash' === $old ) {
			$action = 'restored';
		} elseif ( 'publish' === $new ) {
			$action = 'published';
		} elseif ( in_array( $old, array( 'new', 'auto-draft' ), true ) ) {
			$action = 'created';
		} elseif ( 'publish' === $old ) {
			$action = 'unpublished';
		} elseif ( 'future' === $new ) {
			$action = 'scheduled';
		}
		if ( '' !== $action ) {
			self::log( 'content', $action, self::post_args( $post ) );
		}
	}

	/**
	 * Bearbeitet (Status unverändert) – mehrfaches Speichern wird zusammengefasst.
	 *
	 * @param int     $post_id Beitrags-ID.
	 * @param WP_Post $after   Nachher.
	 * @param WP_Post $before  Vorher.
	 */
	public function on_post_updated( $post_id, $after, $before ): void {
		if ( ! $after instanceof WP_Post || ! $before instanceof WP_Post || ! self::tracked( $after ) ) {
			return;
		}
		if ( $after->post_status !== $before->post_status || in_array( $after->post_status, array( 'auto-draft', 'trash', 'inherit' ), true ) ) {
			return;
		}
		$args         = self::post_args( $after );
		$args['ckey'] = (string) $after->ID;
		self::log( 'content', 'updated', $args );
	}

	/**
	 * Endgültig gelöscht.
	 *
	 * @param int          $post_id Beitrags-ID.
	 * @param WP_Post|null $post    Beitrag.
	 */
	public function on_delete_post( $post_id, $post = null ): void {
		$post = $post instanceof WP_Post ? $post : get_post( (int) $post_id );
		if ( $post instanceof WP_Post && self::tracked( $post ) && 'auto-draft' !== $post->post_status ) {
			self::log( 'content', 'deleted', self::post_args( $post ) );
		}
	}

	/* ---------------------------------------------------------------------
	 * Medien
	 * ------------------------------------------------------------------- */

	/**
	 * Datei hochgeladen.
	 *
	 * @param int $id Anhang-ID.
	 */
	public function on_add_attachment( $id ): void {
		self::log( 'media', 'uploaded', self::attachment_args( (int) $id ) );
	}

	/**
	 * Datei gelöscht.
	 *
	 * @param int $id Anhang-ID.
	 */
	public function on_delete_attachment( $id ): void {
		self::log( 'media', 'deleted', self::attachment_args( (int) $id ) );
	}

	/**
	 * Angaben zu einem Anhang.
	 *
	 * @param int $id Anhang-ID.
	 * @return array<string, mixed>
	 */
	private static function attachment_args( int $id ): array {
		$file = (string) get_post_meta( $id, '_wp_attached_file', true );
		return array(
			'object_type' => 'attachment',
			'object_id'   => $id,
			'title'       => '' !== $file ? wp_basename( $file ) : get_the_title( $id ),
			'details'     => (string) get_post_mime_type( $id ),
		);
	}

	/* ---------------------------------------------------------------------
	 * Plugins, Themes, WordPress
	 * ------------------------------------------------------------------- */

	/**
	 * Name eines Plugins.
	 *
	 * @param string $file Plugin-Datei (ordner/datei.php).
	 */
	private static function plugin_name( string $file ): string {
		if ( isset( self::$pending_names[ 'p:' . $file ] ) ) {
			return self::$pending_names[ 'p:' . $file ];
		}
		$path = WP_PLUGIN_DIR . '/' . $file;
		if ( is_readable( $path ) ) {
			if ( ! function_exists( 'get_plugin_data' ) ) {
				require_once ABSPATH . 'wp-admin/includes/plugin.php';
			}
			$data = get_plugin_data( $path, false, false );
			if ( ! empty( $data['Name'] ) ) {
				return (string) $data['Name'] . ( ! empty( $data['Version'] ) ? ' ' . $data['Version'] : '' );
			}
		}
		return $file;
	}

	/**
	 * Plugin aktiviert.
	 *
	 * @param string $file Plugin-Datei.
	 */
	public function on_plugin_activated( $file ): void {
		self::log( 'plugins', 'activated', array( 'object_type' => 'plugin', 'title' => self::plugin_name( (string) $file ) ) );
	}

	/**
	 * Plugin deaktiviert.
	 *
	 * @param string $file Plugin-Datei.
	 */
	public function on_plugin_deactivated( $file ): void {
		self::log( 'plugins', 'deactivated', array( 'object_type' => 'plugin', 'title' => self::plugin_name( (string) $file ) ) );
	}

	/**
	 * Namen vor dem Löschen merken (danach ist die Datei weg).
	 *
	 * @param string $file Plugin-Datei.
	 */
	public function remember_plugin_name( $file ): void {
		self::$pending_names[ 'p:' . $file ] = self::plugin_name( (string) $file );
	}

	/**
	 * Plugin gelöscht.
	 *
	 * @param string $file    Plugin-Datei.
	 * @param bool   $deleted Erfolgreich?
	 */
	public function on_plugin_deleted( $file, $deleted = true ): void {
		if ( $deleted ) {
			self::log( 'plugins', 'removed', array( 'object_type' => 'plugin', 'title' => self::plugin_name( (string) $file ) ) );
		}
	}

	/**
	 * Installation und Aktualisierung von Plugins und Themes.
	 *
	 * @param mixed                $upgrader Upgrader.
	 * @param array<string, mixed> $extra    Angaben.
	 */
	public function on_upgrader( $upgrader, $extra ): void {
		if ( ! is_array( $extra ) || empty( $extra['type'] ) || empty( $extra['action'] ) ) {
			return;
		}
		$type   = (string) $extra['type'];
		$action = 'install' === $extra['action'] ? 'installed' : ( 'update' === $extra['action'] ? 'upgraded' : '' );
		if ( '' === $action || ! in_array( $type, array( 'plugin', 'theme' ), true ) ) {
			return;
		}
		$area  = 'plugin' === $type ? 'plugins' : 'themes';
		$items = array();
		if ( 'installed' === $action ) {
			$name = '';
			if ( 'plugin' === $type && is_object( $upgrader ) && ! empty( $upgrader->new_plugin_data['Name'] ) ) {
				$name = (string) $upgrader->new_plugin_data['Name'] . ( ! empty( $upgrader->new_plugin_data['Version'] ) ? ' ' . $upgrader->new_plugin_data['Version'] : '' );
			} elseif ( 'theme' === $type && is_object( $upgrader ) && ! empty( $upgrader->new_theme_data['Name'] ) ) {
				$name = (string) $upgrader->new_theme_data['Name'] . ( ! empty( $upgrader->new_theme_data['Version'] ) ? ' ' . $upgrader->new_theme_data['Version'] : '' );
			} elseif ( is_object( $upgrader ) && method_exists( $upgrader, 'plugin_info' ) && 'plugin' === $type ) {
				$name = self::plugin_name( (string) $upgrader->plugin_info() );
			}
			$items[] = '' !== $name ? $name : __( 'unbekannt', 'mediabees-all-in-one' );
		} elseif ( 'plugin' === $type ) {
			$files = isset( $extra['plugins'] ) ? (array) $extra['plugins'] : ( isset( $extra['plugin'] ) ? array( $extra['plugin'] ) : array() );
			foreach ( $files as $file ) {
				$items[] = self::plugin_name( (string) $file );
			}
		} else {
			$slugs = isset( $extra['themes'] ) ? (array) $extra['themes'] : ( isset( $extra['theme'] ) ? array( $extra['theme'] ) : array() );
			foreach ( $slugs as $slug ) {
				$theme   = wp_get_theme( (string) $slug );
				$items[] = $theme->exists() ? $theme->get( 'Name' ) . ' ' . $theme->get( 'Version' ) : (string) $slug;
			}
		}
		foreach ( $items as $item ) {
			self::log( $area, $action, array( 'object_type' => $type, 'title' => $item ) );
		}
	}

	/**
	 * Theme gewechselt.
	 *
	 * @param string $name Name des neuen Themes.
	 */
	public function on_switch_theme( $name ): void {
		self::log( 'themes', 'activated', array( 'object_type' => 'theme', 'title' => (string) $name ) );
	}

	/**
	 * Namen vor dem Löschen merken.
	 *
	 * @param string $stylesheet Theme-Ordner.
	 */
	public function remember_theme_name( $stylesheet ): void {
		$theme = wp_get_theme( (string) $stylesheet );

		self::$pending_names[ 't:' . $stylesheet ] = $theme->exists() ? (string) $theme->get( 'Name' ) : (string) $stylesheet;
	}

	/**
	 * Theme gelöscht.
	 *
	 * @param string $stylesheet Theme-Ordner.
	 * @param bool   $deleted    Erfolgreich?
	 */
	public function on_theme_deleted( $stylesheet, $deleted = true ): void {
		if ( $deleted ) {
			self::log( 'themes', 'removed', array( 'object_type' => 'theme', 'title' => self::$pending_names[ 't:' . $stylesheet ] ?? (string) $stylesheet ) );
		}
	}

	/**
	 * WordPress aktualisiert.
	 *
	 * @param string $version Neue Version.
	 */
	public function on_core_updated( $version ): void {
		self::log( 'core', 'upgraded', array( 'object_type' => 'core', 'title' => 'WordPress ' . (string) $version ) );
	}

	/* ---------------------------------------------------------------------
	 * Benutzer
	 * ------------------------------------------------------------------- */

	/**
	 * Angaben zu einem Benutzer.
	 *
	 * @param WP_User $user Benutzer.
	 * @return array<string, mixed>
	 */
	private static function user_args( WP_User $user ): array {
		return array(
			'object_type' => 'user',
			'object_id'   => (int) $user->ID,
			'title'       => (string) $user->user_login,
			'details'     => implode( ', ', array_map( array( self::class, 'role_name' ), (array) $user->roles ) ),
		);
	}

	/**
	 * Lesbarer Name einer Rolle.
	 *
	 * @param string $role Rolle.
	 */
	public static function role_name( string $role ): string {
		$roles = wp_roles();
		return isset( $roles->role_names[ $role ] ) ? translate_user_role( $roles->role_names[ $role ] ) : $role;
	}

	/**
	 * Benutzer angelegt.
	 *
	 * @param int $user_id Benutzer-ID.
	 */
	public function on_user_register( $user_id ): void {
		$user = get_userdata( (int) $user_id );
		if ( $user instanceof WP_User ) {
			self::log( 'users', 'user_created', self::user_args( $user ) );
		}
	}

	/**
	 * Benutzer gelöscht.
	 *
	 * @param int $user_id Benutzer-ID.
	 */
	public function on_user_delete( $user_id ): void {
		$user = get_userdata( (int) $user_id );
		if ( $user instanceof WP_User ) {
			self::log( 'users', 'user_deleted', self::user_args( $user ) );
		}
	}

	/**
	 * Rolle geändert (nicht beim Anlegen).
	 *
	 * @param int      $user_id   Benutzer-ID.
	 * @param string   $role      Neue Rolle.
	 * @param string[] $old_roles Alte Rollen.
	 */
	public function on_role_changed( $user_id, $role, $old_roles ): void {
		$old_roles = array_filter( (array) $old_roles );
		if ( ! $old_roles ) {
			return;
		}
		$user = get_userdata( (int) $user_id );
		if ( ! $user instanceof WP_User ) {
			return;
		}
		$args            = self::user_args( $user );
		$args['details'] = implode( ', ', array_map( array( self::class, 'role_name' ), $old_roles ) ) . ' → ' . ( '' !== (string) $role ? self::role_name( (string) $role ) : __( 'keine', 'mediabees-all-in-one' ) );
		self::log( 'users', 'role_changed', $args );
	}

	/* ---------------------------------------------------------------------
	 * Einstellungen
	 * ------------------------------------------------------------------- */

	/**
	 * Einstellung geändert. Nur Änderungen durch angemeldete Benutzer (nicht durch
	 * WordPress oder Plugins im Hintergrund).
	 *
	 * @param string $option Option.
	 * @param mixed  $old    Alter Wert.
	 * @param mixed  $new    Neuer Wert.
	 */
	public function on_option_updated( $option, $old, $new ): void {
		if ( ! is_user_logged_in() || wp_doing_cron() || $old === $new ) {
			return;
		}
		$option = (string) $option;

		if ( in_array( $option, self::CORE_OPTIONS, true ) ) {
			self::log(
				'settings',
				'option_changed',
				array(
					'object_type' => 'option',
					'title'       => self::option_label( $option ),
					'details'     => self::short( $old ) . ' → ' . self::short( $new ),
					'ckey'        => $option,
				)
			);
			return;
		}

		if ( Module_Registry::OPTION === $option ) {
			$registry = Plugin::instance()->registry();
			$old_ids  = Module_Registry::sanitize( $old );
			$new_ids  = Module_Registry::sanitize( $new );
			foreach ( array_diff( $new_ids, $old_ids ) as $id ) {
				$module = $registry->get( $id );
				self::log( 'settings', 'module_on', array( 'object_type' => 'module', 'title' => $module ? $module->name() : $id ) );
			}
			foreach ( array_diff( $old_ids, $new_ids ) as $id ) {
				$module = $registry->get( $id );
				self::log( 'settings', 'module_off', array( 'object_type' => 'module', 'title' => $module ? $module->name() : $id ) );
			}
			return;
		}

		$module = self::module_for_option( $option );
		if ( null !== $module ) {
			self::log(
				'settings',
				'module_settings',
				array(
					'object_type' => 'module',
					'title'       => $module,
					'ckey'        => $option,
				)
			);
		}
	}

	/**
	 * Einstellung erstmals gespeichert (z. B. erstes Speichern einer Modulseite).
	 *
	 * @param string $option Option.
	 * @param mixed  $value  Wert.
	 */
	public function on_option_added( $option, $value ): void {
		global $pagenow;
		// Nur echtes Speichern eines Formulars – nicht die Standardwerte, die beim Einschalten
		// eines Moduls oder bei Updates im Hintergrund angelegt werden.
		if ( 'options.php' !== $pagenow ) {
			return;
		}
		$this->on_option_updated( $option, null, $value );
	}

	/**
	 * Zu welchem Modul gehört eine Einstellung (exportierbare Einstellungen und einige weitere)?
	 *
	 * @param string $option Option.
	 */
	private static function module_for_option( string $option ): ?string {
		if ( 0 !== strpos( $option, 'mbaio_' ) ) {
			return null;
		}
		foreach ( Module_Registry::module_classes() as $id => $class ) {
			if ( array_key_exists( $option, $class::exportable_options() ) ) {
				$module = Plugin::instance()->registry()->get( $id );
				return $module ? $module->name() : $id;
			}
		}
		if ( array_key_exists( $option, Settings_Transfer::options() ) ) {
			return __( 'Plugin-Einstellungen', 'mediabees-all-in-one' );
		}
		// Nicht exportierte, aber von Hand geänderte Einstellungen.
		$extra = array(
			\MediaBees\AIO\Agency_Lock::OPTION => __( 'Agentur-Sperre', 'mediabees-all-in-one' ),
		);
		return $extra[ $option ] ?? null;
	}

	/**
	 * Lesbarer Name einer WordPress-Einstellung.
	 *
	 * @param string $option Option.
	 */
	private static function option_label( string $option ): string {
		$labels = array(
			'blogname'                      => __( 'Titel der Website', 'mediabees-all-in-one' ),
			'blogdescription'               => __( 'Untertitel', 'mediabees-all-in-one' ),
			'siteurl'                       => __( 'WordPress-Adresse (URL)', 'mediabees-all-in-one' ),
			'home'                          => __( 'Website-Adresse (URL)', 'mediabees-all-in-one' ),
			'admin_email'                   => __( 'E-Mail-Adresse der Verwaltung', 'mediabees-all-in-one' ),
			'new_admin_email'               => __( 'Neue E-Mail-Adresse der Verwaltung', 'mediabees-all-in-one' ),
			'users_can_register'            => __( 'Jeder kann sich registrieren', 'mediabees-all-in-one' ),
			'default_role'                  => __( 'Standardrolle neuer Benutzer', 'mediabees-all-in-one' ),
			'WPLANG'                        => __( 'Sprache der Website', 'mediabees-all-in-one' ),
			'timezone_string'               => __( 'Zeitzone', 'mediabees-all-in-one' ),
			'gmt_offset'                    => __( 'Zeitzone (Abstand zu UTC)', 'mediabees-all-in-one' ),
			'date_format'                   => __( 'Datumsformat', 'mediabees-all-in-one' ),
			'time_format'                   => __( 'Zeitformat', 'mediabees-all-in-one' ),
			'start_of_week'                 => __( 'Woche beginnt am', 'mediabees-all-in-one' ),
			'show_on_front'                 => __( 'Startseite zeigt', 'mediabees-all-in-one' ),
			'page_on_front'                 => __( 'Startseite', 'mediabees-all-in-one' ),
			'page_for_posts'                => __( 'Beitragsseite', 'mediabees-all-in-one' ),
			'posts_per_page'                => __( 'Beiträge pro Seite', 'mediabees-all-in-one' ),
			'blog_public'                   => __( 'Sichtbarkeit für Suchmaschinen', 'mediabees-all-in-one' ),
			'permalink_structure'           => __( 'Permalinks', 'mediabees-all-in-one' ),
			'category_base'                 => __( 'Kategorie-Basis', 'mediabees-all-in-one' ),
			'tag_base'                      => __( 'Schlagwort-Basis', 'mediabees-all-in-one' ),
			'default_comment_status'        => __( 'Kommentare erlauben', 'mediabees-all-in-one' ),
			'comment_registration'          => __( 'Kommentare nur für angemeldete Benutzer', 'mediabees-all-in-one' ),
			'uploads_use_yearmonth_folders' => __( 'Uploads in Monatsordnern', 'mediabees-all-in-one' ),
			'wp_page_for_privacy_policy'    => __( 'Datenschutzseite', 'mediabees-all-in-one' ),
		);
		return $labels[ $option ] ?? $option;
	}

	/**
	 * Kurzer, lesbarer Wert.
	 *
	 * @param mixed $value Wert.
	 */
	private static function short( $value ): string {
		if ( null === $value ) {
			return '–';
		}
		if ( is_bool( $value ) ) {
			return $value ? '1' : '0';
		}
		if ( ! is_scalar( $value ) ) {
			return '…';
		}
		$value = trim( wp_strip_all_tags( (string) $value ) );
		if ( '' === $value ) {
			return '–';
		}
		return mb_strlen( $value, 'UTF-8' ) > 60 ? mb_substr( $value, 0, 59, 'UTF-8' ) . '…' : $value;
	}
}
