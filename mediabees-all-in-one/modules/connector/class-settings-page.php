<?php
/**
 * Einstellungsseite des Moduls „Connector“.
 *
 * @package MediaBees\AIO
 */

namespace MediaBees\AIO\Modules\Connector;

use MediaBees\AIO\Admin_Dashboard;
use MediaBees\AIO\Admin_Ui;
use MediaBees\AIO\Plugin;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Connector-Einstellungen.
 */
final class Settings_Page {

	/**
	 * Seiten-Slug.
	 */
	public const SLUG = 'mbaio-connector';

	/**
	 * Gruppe für die Settings API.
	 */
	private const GROUP = 'mbaio_connector_group';

	/**
	 * admin-post-Aktionen.
	 */
	private const ACTION_CONNECT    = 'mbaio_connector_connect';
	private const ACTION_SEND       = 'mbaio_connector_send';
	private const ACTION_DISCONNECT = 'mbaio_connector_disconnect';

	/**
	 * Hooks registrieren.
	 */
	public function register(): void {
		add_action( 'admin_menu', array( $this, 'add_page' ), 20 );
		add_action( 'admin_init', array( $this, 'register_setting' ) );
		add_action( 'admin_enqueue_scripts', array( self::class, 'enqueue' ), 20 );
		add_action( 'admin_post_' . self::ACTION_CONNECT, array( $this, 'handle_connect' ) );
		add_action( 'admin_post_' . self::ACTION_SEND, array( $this, 'handle_send' ) );
		add_action( 'admin_post_' . self::ACTION_DISCONNECT, array( $this, 'handle_disconnect' ) );
	}

	/**
	 * Unterseite (unsichtbar im Menü).
	 */
	public function add_page(): void {
		add_submenu_page(
			Admin_Dashboard::HIDDEN_PARENT,
			__( 'Connector – MB All-In-One', 'mediabees-all-in-one' ),
			__( 'Connector', 'mediabees-all-in-one' ),
			Admin_Dashboard::CAPABILITY,
			self::SLUG,
			array( $this, 'render' )
		);
	}

	/**
	 * Option registrieren.
	 */
	public function register_setting(): void {
		register_setting(
			self::GROUP,
			Settings::OPTION,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( Settings::class, 'sanitize' ),
				'show_in_rest'      => false,
			)
		);
	}

	/**
	 * Skript und CSS auf den Connector-Seiten (auch für die Diagnose).
	 */
	public static function enqueue(): void {
		$page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Nur Lesen.
		if ( self::SLUG !== $page && Diagnostics_Page::SLUG !== $page ) {
			return;
		}
		wp_enqueue_script( 'mbaio-connector-admin', MBAIO_URL . 'modules/connector/assets/connector-admin.js', array(), MBAIO_VERSION, true );
		wp_add_inline_style(
			'mbaio-admin',
			'.mbaio-con-state{display:flex;flex-wrap:wrap;align-items:center;gap:10px 14px;margin:6px 0 4px}'
			. '.mbaio-con-state .mbaio-badge{font-size:13px;padding:2px 12px}'
			. '.mbaio-badge--ok{color:var(--mbaio-success)}'
			. '.mbaio-badge--warn{color:var(--mbaio-accent)}'
			. '.mbaio-badge--bad{color:var(--mbaio-danger)}'
			. '.mbaio-badge--info{color:var(--mbaio-info)}'
			. '.mbaio-con-list{display:grid;grid-template-columns:minmax(120px,auto) 1fr;gap:0;margin:10px 0 0;padding:0}'
			. '.mbaio-con-list dt,.mbaio-con-list dd{margin:0;padding:8px 0;border-top:1px solid var(--mbaio-border)}'
			. '.mbaio-con-list dt{padding-right:16px;color:var(--mbaio-muted)}'
			. '.mbaio-con-list dd{color:var(--mbaio-ink);overflow-wrap:anywhere}'
			. '.mbaio-con-list dt:first-of-type,.mbaio-con-list dt:first-of-type + dd{border-top:0}'
			. '.mbaio-con-actions{display:flex;flex-wrap:wrap;align-items:center;gap:10px;margin:18px 0 0}'
			. '.mbaio-con-actions form{margin:0}'
			. '.mbaio-con-grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(min(100%,440px),1fr));gap:18px;margin:0 0 18px}'
			. '.mbaio-con-grid .mbaio-card{margin:0}'
			. '.mbaio-con-stats{display:grid;grid-template-columns:repeat(auto-fit,minmax(min(100%,160px),1fr));gap:12px;margin:12px 0 0}'
			. '.mbaio-con-stat{padding:14px 16px;border:1px solid var(--mbaio-border);border-radius:var(--mbaio-radius-sm);background:var(--mbaio-surface-2)}'
			. '.mbaio-con-stat strong{display:block;color:var(--mbaio-accent);font-size:26px;line-height:1.15}'
			. '.mbaio-con-stat span{color:var(--mbaio-muted);font-size:12px}'
			. '.mbaio-con-sub{margin:20px 0 6px;color:var(--mbaio-ink);font-size:14px;font-weight:600}'
			. '.mbaio-con-head{display:flex;flex-wrap:wrap;align-items:center;justify-content:space-between;gap:10px}'
			. '.mbaio-con-head form{margin:0}'
			. '.mbaio-con-features{margin:8px 0 0 1.2em;padding:0;list-style:disc;color:var(--mbaio-text)}'
			. '.mbaio-con-features li{margin:4px 0}'
			. '.mbaio-con-manual{margin-top:4px}'
			. '.mbaio-con-manual .mbaio-setting:first-of-type{border-top:0}'
			. '.mbaio-wrap .mbaio-table code{padding:1px 6px;border-radius:5px;background:var(--mbaio-bg);color:var(--mbaio-ink);font-size:12px}'
			. '.mbaio-con-level{font-weight:600;text-transform:uppercase;font-size:11px;letter-spacing:.03em}'
			. '.mbaio-con-level--error{color:var(--mbaio-danger)}'
			. '.mbaio-con-level--warning{color:var(--mbaio-accent)}'
			. '.mbaio-con-level--info{color:var(--mbaio-success)}'
		);
	}

	/**
	 * Adresse der Seite.
	 */
	public static function url(): string {
		return Admin_Dashboard::page_url( self::SLUG );
	}

	/**
	 * Rechte und Nonce prüfen.
	 *
	 * @param string $action Aktion.
	 */
	private static function verify( string $action ): void {
		if ( ! current_user_can( Admin_Dashboard::CAPABILITY ) ) {
			wp_die( esc_html__( 'Du hast keine Berechtigung für diese Seite.', 'mediabees-all-in-one' ), 403 );
		}
		check_admin_referer( $action );
	}

	/**
	 * Meldung merken und zurück zur Seite.
	 *
	 * @param string $message Meldung (Text).
	 * @param string $type    success oder error.
	 */
	private static function back( string $message, string $type = 'success' ): void {
		// settings_errors() gibt die Meldung ungefiltert aus – deshalb hier maskieren.
		add_settings_error( 'mbaio_connector', 'mbaio_connector', esc_html( $message ), $type );
		set_transient( 'settings_errors', get_settings_errors(), 30 );
		wp_safe_redirect( add_query_arg( 'settings-updated', 'true', self::url() ) );
		exit;
	}

	/**
	 * Kann das Modul gerade Verbindungsaktionen ausführen? Sonst zurück mit Hinweis.
	 */
	private static function require_running(): void {
		if ( Connector_Module::standalone_loaded() ) {
			self::back( __( 'Das Einzel-Plugin „MediaBees Connector“ ist noch aktiv. Bitte zuerst unter „Plugins“ deaktivieren.', 'mediabees-all-in-one' ), 'error' );
		}
		if ( ! Plugin::instance()->registry()->is_enabled( Connector_Module::ID ) ) {
			self::back( __( 'Bitte schalte das Modul zuerst ein.', 'mediabees-all-in-one' ), 'error' );
		}
	}

	/**
	 * „Automatisch verbinden“.
	 */
	public function handle_connect(): void {
		self::verify( self::ACTION_CONNECT );
		self::require_running();
		if ( '' === (string) Settings::get( 'cockpit_url', '' ) ) {
			self::back( __( 'Bitte zuerst die Cockpit-URL eintragen und speichern.', 'mediabees-all-in-one' ), 'error' );
		}
		$result = Api_Client::auto_register();
		self::back( $result['message'], $result['success'] ? 'success' : 'error' );
	}

	/**
	 * „Jetzt Daten senden“.
	 */
	public function handle_send(): void {
		self::verify( self::ACTION_SEND );
		self::require_running();
		if ( ! Settings::is_connected() ) {
			self::back( __( 'Noch nicht verbunden.', 'mediabees-all-in-one' ), 'error' );
		}
		$ok = Api_Client::send_heartbeat();
		Api_Client::send_reports();
		if ( ! $ok ) {
			self::back( __( 'Das Cockpit hat nicht geantwortet. Details stehen im Protokoll unter „Diagnose“.', 'mediabees-all-in-one' ), 'error' );
		}
		self::back( __( 'Alle Daten wurden ans Cockpit gesendet.', 'mediabees-all-in-one' ) );
	}

	/**
	 * „Verbindung trennen“.
	 */
	public function handle_disconnect(): void {
		self::verify( self::ACTION_DISCONNECT );
		Settings::save(
			array(
				'api_token'     => '',
				'site_id'       => '',
				'connected_at'  => '',
				'connected_url' => '',
			)
		);
		// Bleibt getrennt, bis „Automatisch verbinden“ geklickt oder ein Token eingetragen wird.
		Settings::set( 'auto_connect', false );
		Logger::log( 'Verbindung getrennt.', 'info' );
		self::back( __( 'Verbindung getrennt.', 'mediabees-all-in-one' ) );
	}

	/**
	 * Kleines Formular mit einem Button (admin-post).
	 *
	 * @param string $action  Aktion.
	 * @param string $label   Beschriftung.
	 * @param string $class   Button-Klassen.
	 * @param string $confirm Rückfrage (optional).
	 */
	public static function action_button( string $action, string $label, string $class, string $confirm = '' ): void {
		?>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>"<?php echo '' !== $confirm ? ' data-mbaio-confirm="' . esc_attr( $confirm ) . '"' : ''; ?>>
			<input type="hidden" name="action" value="<?php echo esc_attr( $action ); ?>" />
			<?php wp_nonce_field( $action ); ?>
			<button type="submit" class="button <?php echo esc_attr( $class ); ?>"><?php echo esc_html( $label ); ?></button>
		</form>
		<?php
	}

	/**
	 * Datum aus einem gespeicherten ISO-Zeitstempel.
	 *
	 * @param string $iso Zeitstempel.
	 */
	public static function format_date( string $iso ): string {
		$ts = '' !== $iso ? strtotime( $iso ) : false;
		return $ts ? wp_date( 'd.m.Y H:i', $ts ) : '—';
	}

	/**
	 * Seite ausgeben.
	 */
	public function render(): void {
		if ( ! current_user_can( Admin_Dashboard::CAPABILITY ) ) {
			wp_die( esc_html__( 'Du hast keine Berechtigung für diese Seite.', 'mediabees-all-in-one' ), 403 );
		}
		Settings::flush_cache();
		$s         = Settings::all();
		$connected = Settings::is_connected();
		$o         = Settings::OPTION;
		$running   = Plugin::instance()->registry()->is_enabled( Connector_Module::ID ) && ! Connector_Module::standalone_loaded();

		Admin_Ui::page_start(
			__( 'Connector', 'mediabees-all-in-one' ),
			__( 'Verbindet diese Website mit dem MediaBees Cockpit. Die Website meldet sich stündlich und schickt täglich einen Bericht; das Cockpit kann Daten auch live abfragen.', 'mediabees-all-in-one' )
		);

		if ( Connector_Module::standalone_loaded() || Connector_Module::active_standalone_plugins() ) {
			Admin_Ui::notice( 'warning', __( 'Das Einzel-Plugin „MediaBees Connector“ ist noch aktiv und übernimmt die Verbindung. Bitte unter „Plugins“ deaktivieren – Site-ID, Token und Protokoll bleiben erhalten und werden von diesem Modul weiterverwendet.', 'mediabees-all-in-one' ) );
		}
		?>
		<?php Admin_Ui::card_start( 'mbaio-con-status', __( 'Status', 'mediabees-all-in-one' ) ); ?>
			<p class="mbaio-con-state">
				<?php if ( $connected ) : ?>
					<span class="mbaio-badge mbaio-badge--ok"><?php esc_html_e( 'Verbunden', 'mediabees-all-in-one' ); ?></span>
					<span><?php esc_html_e( 'Mit dem MediaBees Cockpit verbunden.', 'mediabees-all-in-one' ); ?></span>
				<?php else : ?>
					<span class="mbaio-badge mbaio-badge--bad"><?php esc_html_e( 'Nicht verbunden', 'mediabees-all-in-one' ); ?></span>
					<span><?php esc_html_e( 'Mit „Automatisch verbinden“ meldet sich die Website beim Cockpit an – Site-ID und Token werden automatisch übernommen.', 'mediabees-all-in-one' ); ?></span>
				<?php endif; ?>
			</p>
			<div class="mbaio-con-actions">
				<?php
				if ( $running ) {
					if ( $connected ) {
						self::action_button( self::ACTION_SEND, __( 'Jetzt Daten senden', 'mediabees-all-in-one' ), 'mbaio-button' );
					} else {
						self::action_button( self::ACTION_CONNECT, __( 'Automatisch verbinden', 'mediabees-all-in-one' ), 'mbaio-button' );
					}
				}
				?>
				<a class="button mbaio-button-ghost" href="<?php echo esc_url( Diagnostics_Page::url() ); ?>"><?php esc_html_e( 'Diagnose', 'mediabees-all-in-one' ); ?></a>
				<?php
				if ( $connected ) {
					self::action_button( self::ACTION_DISCONNECT, __( 'Verbindung trennen', 'mediabees-all-in-one' ), 'mbaio-button-ghost mbaio-button-ghost--danger', __( 'Verbindung zum Cockpit wirklich trennen? Die Website meldet sich danach nicht mehr – bis sie neu verbunden wird.', 'mediabees-all-in-one' ) );
				}
				?>
			</div>
		<?php Admin_Ui::card_end(); ?>

		<?php Admin_Ui::form_open(); ?>
			<?php settings_fields( self::GROUP ); ?>
			<input type="hidden" name="<?php echo esc_attr( $o ); ?>[_form]" value="1" />

			<?php // Adresse und manuelles Verbinden nur, solange noch keine Verbindung besteht. ?>
			<?php if ( ! $connected ) : ?>
			<?php Admin_Ui::card_start( 'mbaio-con-connection', __( 'Verbindung', 'mediabees-all-in-one' ) ); ?>
				<?php
				Admin_Ui::text_field(
					array(
						'id'          => 'mbaio-con-url',
						'name'        => $o . '[cockpit_url]',
						'type'        => 'url',
						'label'       => __( 'Cockpit-URL', 'mediabees-all-in-one' ),
						'description' => __( 'Adresse des MediaBees Cockpit, ohne abschließenden Schrägstrich.', 'mediabees-all-in-one' ),
						'value'       => (string) $s['cockpit_url'],
						'attrs'       => array(
							'placeholder'  => Settings::DEFAULT_COCKPIT_URL,
							'autocomplete' => 'off',
							'spellcheck'   => 'false',
						),
					)
				);
				?>
				<?php if ( ! $connected ) : ?>
					<details class="mbaio-details mbaio-con-manual">
						<summary><?php esc_html_e( 'Manuell verbinden: Site-ID und Token eintragen', 'mediabees-all-in-one' ); ?></summary>
						<?php
						Admin_Ui::text_field(
							array(
								'id'    => 'mbaio-con-site-id',
								'name'  => $o . '[site_id]',
								'label' => __( 'Site-ID', 'mediabees-all-in-one' ),
								'value' => (string) $s['site_id'],
								'class' => 'regular-text',
								'attrs' => array(
									'placeholder'  => 'z. B. 42',
									'autocomplete' => 'off',
								),
							)
						);
						Admin_Ui::text_field(
							array(
								'id'    => 'mbaio-con-token',
								'name'  => $o . '[api_token]',
								'label'       => __( 'API-Token', 'mediabees-all-in-one' ),
								'value'       => '',
								'description' => '' !== (string) $s['api_token'] ? __( 'Ein Token ist gespeichert. Leer lassen, um ihn zu behalten.', 'mediabees-all-in-one' ) : '',
								'class' => 'regular-text',
								'attrs' => array(
									'placeholder'  => 'mbc_…',
									'autocomplete' => 'off',
									'spellcheck'   => 'false',
								),
							)
						);
						?>
					</details>
				<?php endif; ?>
			<?php Admin_Ui::card_end(); ?>
			<?php endif; ?>

			<?php Admin_Ui::card_start( 'mbaio-con-options', __( 'Optionen', 'mediabees-all-in-one' ) ); ?>
				<?php
				Admin_Ui::toggle(
					array(
						'id'          => 'mbaio-con-debug',
						'name'        => $o . '[debug_mode]',
						'label'       => __( 'Debug-Modus', 'mediabees-all-in-one' ),
						'description' => __( 'Ausführlicheres Protokoll: Auch erfolgreiche Übertragungen ans Cockpit werden unter „Diagnose“ aufgeführt.', 'mediabees-all-in-one' ),
						'checked'     => ! empty( $s['debug_mode'] ),
					)
				);
				$sso = Sso::availability();
				Admin_Ui::toggle(
					array(
						'id'          => 'mbaio-con-sso',
						'name'        => $o . '[sso_enabled]',
						'label'       => __( 'Ein-Klick-Login aus dem Cockpit', 'mediabees-all-in-one' ),
						'description' => __( 'Im Cockpit angemeldete Mitarbeiter können sich mit einem Klick als „mediabees“ anmelden. Der Link gilt 60 Sekunden und nur einmal; jede Anmeldung steht im Aktivitätsprotokoll.', 'mediabees-all-in-one' ),
						'checked'     => ! empty( $s['sso_enabled'] ),
					)
				);
				if ( ! empty( $s['sso_enabled'] ) && ! $sso['available'] ) {
					$why = array(
						'https_required' => __( 'Die Website läuft nicht über HTTPS – der Ein-Klick-Login ist deshalb gesperrt.', 'mediabees-all-in-one' ),
						'no_agency_user' => __( 'Es gibt kein Administrator-Konto „mediabees“ – der Ein-Klick-Login kann sich nicht anmelden.', 'mediabees-all-in-one' ),
					);
					if ( isset( $why[ $sso['reason'] ] ) ) {
						Admin_Ui::notice( 'warning', $why[ $sso['reason'] ] );
					}
				}
				?>
			<?php Admin_Ui::card_end(); ?>
		</form>

		<?php Admin_Ui::card_start( 'mbaio-con-info', __( 'Was übertragen wird', 'mediabees-all-in-one' ) ); ?>
			<ul class="mbaio-con-features">
				<li><?php esc_html_e( 'Stündlich: Lebenszeichen mit WordPress-, PHP- und Connector-Version.', 'mediabees-all-in-one' ); ?></li>
				<li><?php esc_html_e( 'Täglich: Zustand (Versionen, Theme, aktive Plugins mit Update-Verlauf), verfügbare Updates, SEO-Angaben und Backup-Status (WPvivid).', 'mediabees-all-in-one' ); ?></li>
				<li><?php esc_html_e( 'Ein-Klick-Login: Das Cockpit fordert einen Einmal-Link an (60 Sekunden gültig, nur einmal nutzbar, nur für „mediabees“).', 'mediabees-all-in-one' ); ?></li>
				<li><?php esc_html_e( 'Auf Abruf des Cockpits (nur mit gültigem Token): Live-Status, Alt-Texte von Bildern und SEO-Angaben lesen und speichern, Bestätigungsdatei für die Google Search Console, Caches leeren, Backup-Zeitplan von WPvivid.', 'mediabees-all-in-one' ); ?></li>
				<li><?php esc_html_e( 'SEO-Angaben landen im SEO-Modul dieses Plugins, sofern es eingeschaltet ist – sonst bei Yoast SEO bzw. Rank Math.', 'mediabees-all-in-one' ); ?></li>
				<li><?php esc_html_e( 'Nicht enthalten ist das Mail-Relay des bisherigen Connector-Plugins – E-Mails laufen über das Modul „SMTP“.', 'mediabees-all-in-one' ); ?></li>
			</ul>
		<?php Admin_Ui::card_end(); ?>
		<?php
		Admin_Ui::page_end();
	}
}
