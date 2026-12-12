<?php
/**
 * Plugin-Dashboard: Module ein-/ausschalten und allgemeine Einstellungen.
 *
 * @package MediaBees\AIO
 */

namespace MediaBees\AIO;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Admin-Dashboard.
 */
final class Admin_Dashboard {

	/**
	 * Slug der Hauptseite (Module).
	 */
	public const PAGE_SLUG = 'mbaio';

	/**
	 * Slug der Einstellungsseite.
	 */
	public const SETTINGS_SLUG = 'mbaio-settings';

	/**
	 * Benötigte Berechtigung für alle Plugin-Seiten und -Aktionen. Eigene Berechtigung, die
	 * Agency_Lock zuordnet: Administratoren (manage_options) – bei aktiver Agentur-Sperre nur
	 * das MediaBees-Konto.
	 */
	public const CAPABILITY = 'mbaio_manage';

	/**
	 * AJAX-Aktion und Nonce für die Modul-Schalter.
	 */
	public const TOGGLE_ACTION = 'mbaio_toggle_module';

	/**
	 * admin-post-Aktion „Modul einschalten“ (Hinweis auf ausgeschalteten Modulseiten).
	 */
	public const ENABLE_ACTION = 'mbaio_enable_module';

	/**
	 * Übergeordneter Menüpunkt der Übersicht (Einstellungen).
	 */
	public const MENU_PARENT = 'options-general.php';

	/**
	 * Elternpunkt für alle Unterseiten (Modul-Einstellungen usw.). Die Unterseiten werden
	 * unter „Einstellungen“ registriert (Titel, Rechteprüfung und Markierung durch WordPress)
	 * und kurz vor der Ausgabe des Menüs wieder aus der Liste entfernt – sie bleiben erreichbar,
	 * erscheinen aber nicht als eigene Menüpunkte.
	 */
	public const HIDDEN_PARENT = 'options-general.php';

	/**
	 * URL der Übersicht.
	 */
	public static function url(): string {
		return self::page_url( self::PAGE_SLUG );
	}

	/**
	 * URL einer Plugin-Seite.
	 *
	 * @param string $slug Seiten-Slug.
	 */
	public static function page_url( string $slug ): string {
		return admin_url( self::MENU_PARENT . '?page=' . $slug );
	}

	/**
	 * Ist die aktuelle Admin-Seite eine Seite dieses Plugins?
	 */
	public static function is_plugin_page(): bool {
		$page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Nur Lesen.
		return self::PAGE_SLUG === $page || 0 === strpos( $page, self::PAGE_SLUG . '-' );
	}

	/**
	 * Modul-Verwaltung.
	 *
	 * @var Module_Registry
	 */
	private Module_Registry $registry;

	/**
	 * Konstruktor.
	 *
	 * @param Module_Registry $registry Modul-Verwaltung.
	 */
	public function __construct( Module_Registry $registry ) {
		$this->registry = $registry;
	}

	/**
	 * Hooks registrieren.
	 */
	public function register(): void {
		add_action( 'admin_menu', array( $this, 'add_menu' ), 9 );
		add_action( 'admin_init', array( $this, 'register_settings' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_assets' ) );
		add_filter( 'admin_body_class', array( $this, 'body_class' ) );
		add_filter( 'removable_query_args', array( $this, 'removable_query_args' ) );
		add_filter( 'parent_file', array( $this, 'highlight_parent' ) );
		add_filter( 'submenu_file', array( $this, 'highlight_submenu' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( MBAIO_FILE ), array( $this, 'action_links' ) );
		add_action( 'wp_ajax_' . self::TOGGLE_ACTION, array( $this, 'ajax_toggle' ) );
		add_action( 'admin_post_' . self::ENABLE_ACTION, array( $this, 'handle_enable' ) );
	}

	/**
	 * Modul-Schalter im Dashboard: speichert sofort (AJAX).
	 */
	public function ajax_toggle(): void {
		if ( ! current_user_can( self::CAPABILITY ) ) {
			wp_send_json_error( array( 'message' => __( 'Du hast keine Berechtigung, Module zu schalten.', 'mediabees-all-in-one' ) ), 403 );
		}
		if ( ! check_ajax_referer( self::TOGGLE_ACTION, 'nonce', false ) ) {
			wp_send_json_error( array( 'message' => __( 'Die Sitzung ist abgelaufen. Bitte lade die Seite neu und versuche es noch einmal.', 'mediabees-all-in-one' ) ), 403 );
		}

		$id     = isset( $_POST['module'] ) && is_string( $_POST['module'] ) ? sanitize_key( wp_unslash( $_POST['module'] ) ) : '';
		$on     = isset( $_POST['enabled'] ) && '1' === $_POST['enabled'];
		$module = $this->registry->get( $id );
		if ( null === $module ) {
			wp_send_json_error( array( 'message' => __( 'Unbekanntes Modul.', 'mediabees-all-in-one' ) ), 400 );
		}

		if ( $on && Module_Guard::is_forced_off( $id ) ) {
			wp_send_json_error(
				array(
					/* translators: %s: Name der Konstante */
					'message' => sprintf( __( 'Dieses Modul ist über die wp-config.php abgeschaltet (%s) und lässt sich hier nicht einschalten.', 'mediabees-all-in-one' ), Module_Guard::CONSTANT ),
				),
				409
			);
		}
		if ( ! $this->registry->set_enabled( $id, $on ) ) {
			wp_send_json_error( array( 'message' => __( 'Speichern fehlgeschlagen. Bitte versuche es noch einmal.', 'mediabees-all-in-one' ) ), 500 );
		}
		if ( $on ) {
			// Wer ein abgestürztes Modul bewusst wieder einschaltet, braucht den Hinweis nicht mehr.
			Module_Guard::clear( $id );
		}

		wp_send_json_success(
			array(
				'enabled' => $on,
				'badge'   => $on ? Admin_Nav::badge( $module ) : null,
				'notice'  => $on ? (string) $module->status_notice() : '',
				'message' => sprintf(
					/* translators: %s: Modulname */
					$on ? __( 'Modul „%s“ eingeschaltet.', 'mediabees-all-in-one' ) : __( 'Modul „%s“ ausgeschaltet.', 'mediabees-all-in-one' ),
					$module->name()
				),
			)
		);
	}

	/**
	 * „Modul einschalten“ von der Einstellungsseite eines ausgeschalteten Moduls.
	 */
	public function handle_enable(): void {
		if ( ! current_user_can( self::CAPABILITY ) ) {
			wp_die( esc_html__( 'Du hast keine Berechtigung für diese Seite.', 'mediabees-all-in-one' ), 403 );
		}
		check_admin_referer( self::ENABLE_ACTION );

		$id     = isset( $_POST['module'] ) && is_string( $_POST['module'] ) ? sanitize_key( wp_unslash( $_POST['module'] ) ) : '';
		$module = $this->registry->get( $id );
		if ( null === $module ) {
			wp_die( esc_html__( 'Unbekanntes Modul.', 'mediabees-all-in-one' ), 400 );
		}
		if ( ! Module_Guard::is_forced_off( $id ) ) {
			$this->registry->set_enabled( $id, true );
			Module_Guard::clear( $id );
		}

		$back = $module->settings_url() ?? self::url();
		wp_safe_redirect( add_query_arg( 'mbaio_module_on', '1', $back ) );
		exit;
	}

	/**
	 * Hinweis oben auf der Einstellungsseite eines ausgeschalteten Moduls (mit Schalter zum Einschalten).
	 * Wird von Admin_Ui::page_start() aufgerufen.
	 *
	 * @param string $slug Slug der aktuellen Seite.
	 */
	public static function render_module_state( string $slug ): void {
		if ( self::PAGE_SLUG === $slug || self::SETTINGS_SLUG === $slug ) {
			return;
		}
		$registry = Plugin::instance()->registry();
		$module   = $registry->module_for_page( $slug );
		if ( null === $module ) {
			return;
		}

		if ( $registry->is_enabled( $module::id() ) ) {
			if ( isset( $_GET['mbaio_module_on'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Nur Anzeige.
				Admin_Ui::notice( 'success', __( 'Modul eingeschaltet – die Einstellungen sind jetzt aktiv.', 'mediabees-all-in-one' ) );
			}
			return;
		}
		?>
		<div class="mbaio-notice mbaio-notice--warning mbaio-module-off">
			<span class="dashicons dashicons-warning" aria-hidden="true"></span>
			<p>
				<strong><?php esc_html_e( 'Dieses Modul ist ausgeschaltet.', 'mediabees-all-in-one' ); ?></strong>
				<?php echo esc_html( $module->description() ); ?>
				<br /><?php esc_html_e( 'Du kannst es hier schon einrichten – die Einstellungen wirken erst, wenn das Modul eingeschaltet ist.', 'mediabees-all-in-one' ); ?>
			</p>
			<?php if ( current_user_can( self::CAPABILITY ) ) : ?>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="mbaio-module-off__form">
					<input type="hidden" name="action" value="<?php echo esc_attr( self::ENABLE_ACTION ); ?>" />
					<input type="hidden" name="module" value="<?php echo esc_attr( $module::id() ); ?>" />
					<?php wp_nonce_field( self::ENABLE_ACTION ); ?>
					<button type="submit" class="button mbaio-button">
						<?php esc_html_e( 'Modul einschalten', 'mediabees-all-in-one' ); ?>
					</button>
				</form>
			<?php endif; ?>
		</div>
		<?php
	}

	/**
	 * Menüpunkte anlegen: nur „Einstellungen → MB All-In-One“ ist sichtbar.
	 */
	public function add_menu(): void {
		add_submenu_page(
			self::MENU_PARENT,
			__( 'MB All-In-One', 'mediabees-all-in-one' ),
			__( 'MB All-In-One', 'mediabees-all-in-one' ),
			self::CAPABILITY,
			self::PAGE_SLUG,
			array( $this, 'render_modules_page' )
		);

		add_submenu_page(
			self::HIDDEN_PARENT,
			__( 'Einstellungen – MB All-In-One', 'mediabees-all-in-one' ),
			__( 'Einstellungen', 'mediabees-all-in-one' ),
			self::CAPABILITY,
			self::SETTINGS_SLUG,
			array( $this, 'render_settings_page' )
		);
	}

	/**
	 * Auf den Unterseiten bleibt „Einstellungen → MB All-In-One“ im Menü markiert.
	 *
	 * @param string $parent_file Aktiver Hauptmenüpunkt.
	 * @return string
	 */
	public function highlight_parent( $parent_file ) {
		return self::is_plugin_page() ? self::MENU_PARENT : $parent_file;
	}

	/**
	 * Aktiver Untermenüpunkt.
	 *
	 * @param string|null $submenu_file Aktiver Untermenüpunkt.
	 * @return string|null
	 */
	public function highlight_submenu( $submenu_file ) {
		global $submenu;

		// Unterseiten aus dem sichtbaren Menü entfernen (Titel und Rechte sind zu diesem Zeitpunkt schon geprüft).
		if ( isset( $submenu[ self::MENU_PARENT ] ) && is_array( $submenu[ self::MENU_PARENT ] ) ) {
			foreach ( $submenu[ self::MENU_PARENT ] as $index => $item ) {
				if ( isset( $item[2] ) && 0 === strpos( (string) $item[2], self::PAGE_SLUG . '-' ) ) {
					unset( $submenu[ self::MENU_PARENT ][ $index ] );
				}
			}
		}

		return self::is_plugin_page() ? self::PAGE_SLUG : $submenu_file;
	}

	/**
	 * Hilfsparameter fürs Neuladen nach dem Umschalten eines Moduls wieder aus der
	 * Adresszeile entfernen (macht WordPress selbst).
	 *
	 * @param string[] $args Parameter.
	 * @return string[]
	 */
	public function removable_query_args( $args ): array {
		$args   = is_array( $args ) ? $args : array();
		$args[] = 'mbaio-fresh';
		return $args;
	}

	/**
	 * Klasse für das dunkle Design auf den Plugin-Seiten.
	 *
	 * @param string $classes Klassen.
	 * @return string
	 */
	public function body_class( $classes ) {
		if ( ! self::is_plugin_page() ) {
			return $classes;
		}
		$page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Nur Lesen.
		return trim( (string) $classes . ' mbaio-dark' . ( self::PAGE_SLUG === $page ? ' mbaio-page-home' : '' ) );
	}

	/**
	 * Optionen über die Settings API registrieren (inkl. Nonce- und Rechteprüfung durch WordPress).
	 */
	public function register_settings(): void {
		register_setting(
			'mbaio_modules_group',
			Module_Registry::OPTION,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( Module_Registry::class, 'sanitize' ),
				'show_in_rest'      => false,
			)
		);

		register_setting(
			'mbaio_settings_group',
			Settings::OPTION,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( Settings::class, 'sanitize' ),
				'show_in_rest'      => false,
			)
		);
	}

	/**
	 * CSS nur auf den eigenen Seiten laden.
	 *
	 * @param string $hook_suffix Aktuelle Admin-Seite.
	 */
	public function enqueue_assets( $hook_suffix ): void {
		$page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Nur Lesen, keine Aktion.
		if ( ! self::is_plugin_page() ) {
			return;
		}
		wp_enqueue_style( 'mbaio-admin', MBAIO_URL . 'assets/admin/admin.css', array(), MBAIO_VERSION );

		// Sicherheitsabfragen der allgemeinen Einstellungen (Import).
		if ( self::SETTINGS_SLUG === $page ) {
			wp_enqueue_script( 'mbaio-admin', MBAIO_URL . 'assets/admin/admin.js', array(), MBAIO_VERSION, true );
		}

		if ( ! current_user_can( self::CAPABILITY ) ) {
			return;
		}
		wp_enqueue_script( 'mbaio-nav', MBAIO_URL . 'assets/admin/nav.js', array(), MBAIO_VERSION, true );
		wp_add_inline_script(
			'mbaio-nav',
			'window.mbaioNav = ' . wp_json_encode(
				array(
					'ajaxUrl'  => admin_url( 'admin-ajax.php' ),
					'action'   => self::TOGGLE_ACTION,
					'nonce'    => wp_create_nonce( self::TOGGLE_ACTION ),
					'failed'   => __( 'Speichern fehlgeschlagen. Bitte versuche es noch einmal.', 'mediabees-all-in-one' ),
					'open'     => __( 'Module anzeigen', 'mediabees-all-in-one' ),
					'close'    => __( 'Module ausblenden', 'mediabees-all-in-one' ),
					'off'      => __( '(ausgeschaltet)', 'mediabees-all-in-one' ),
				),
				JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT
			) . ';',
			'before'
		);
	}

	/**
	 * Link „Einstellungen“ in der Plugin-Liste.
	 *
	 * @param string[] $links Vorhandene Links.
	 * @return string[]
	 */
	public function action_links( $links ): array {
		$links = is_array( $links ) ? $links : array();
		if ( ! current_user_can( self::CAPABILITY ) ) {
			return $links;
		}
		$url = self::url();
		array_unshift(
			$links,
			'<a href="' . esc_url( $url ) . '">' . esc_html__( 'Einstellungen', 'mediabees-all-in-one' ) . '</a>'
		);
		return $links;
	}

	/**
	 * Seite „Dashboard“ (früher „Übersicht“): Zustand der Website auf einen Blick (siehe Overview).
	 * Ein- und ausgeschaltet wird in der Modul-Leiste.
	 */
	public function render_modules_page(): void {
		if ( ! current_user_can( self::CAPABILITY ) ) {
			wp_die( esc_html__( 'Du hast keine Berechtigung für diese Seite.', 'mediabees-all-in-one' ), 403 );
		}
		Admin_Ui::page_start( __( 'Dashboard', 'mediabees-all-in-one' ), '', false );
		Overview::render();
		Admin_Ui::page_end();
	}

	/**
	 * Seite „Einstellungen“.
	 */
	public function render_settings_page(): void {
		if ( ! current_user_can( self::CAPABILITY ) ) {
			wp_die( esc_html__( 'Du hast keine Berechtigung für diese Seite.', 'mediabees-all-in-one' ), 403 );
		}

		$settings = Settings::all();

		Admin_Ui::page_start( __( 'Einstellungen', 'mediabees-all-in-one' ) );
		?>
		<?php Admin_Ui::form_open(); ?>
			<?php settings_fields( 'mbaio_settings_group' ); ?>

			<?php Admin_Ui::card_start( 'mbaio-uninstall', __( 'Deinstallation', 'mediabees-all-in-one' ) ); ?>
				<?php
				Admin_Ui::toggle(
					array(
						'id'          => 'mbaio-delete-data',
						'name'        => Settings::OPTION . '[delete_data_on_uninstall]',
						'label'       => __( 'Daten beim Deinstallieren löschen', 'mediabees-all-in-one' ),
						'description' => __( 'Beim Löschen des Plugins werden alle Einstellungen und alle SEO-Angaben der Seiten und Beiträge unwiderruflich entfernt. Beim reinen Deaktivieren und bei Updates bleiben die Daten immer erhalten.', 'mediabees-all-in-one' ),
						'checked'     => ! empty( $settings['delete_data_on_uninstall'] ),
					)
				);
				?>
			<?php Admin_Ui::card_end(); ?>

			<?php Agency_Lock::render_card(); ?>

		</form>
		<?php
		Standard_Profile::render_card();
		Update_Checker::render_card();
		Settings_Transfer::render_card();

		Admin_Ui::page_end();
	}
}
