<?php
/**
 * Diagnose-Seite des Moduls „Connector“: zeigt, was ans Cockpit übertragen wird,
 * den Plugin-Update-Verlauf und das Connector-Protokoll.
 *
 * @package MediaBees\AIO
 */

namespace MediaBees\AIO\Modules\Connector;

use MediaBees\AIO\Admin_Dashboard;
use MediaBees\AIO\Admin_Ui;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Diagnose.
 */
final class Diagnostics_Page {

	/**
	 * Seiten-Slug.
	 */
	public const SLUG = 'mbaio-connector-diagnose';

	/**
	 * admin-post-Aktionen.
	 */
	private const ACTION_CLEAR_LOGS       = 'mbaio_connector_clear_logs';
	private const ACTION_CLEAR_PLUGIN_LOG = 'mbaio_connector_clear_plugin_log';

	/**
	 * Hooks registrieren.
	 */
	public function register(): void {
		add_action( 'admin_menu', array( $this, 'add_page' ), 20 );
		add_action( 'admin_post_' . self::ACTION_CLEAR_LOGS, array( $this, 'handle_clear_logs' ) );
		add_action( 'admin_post_' . self::ACTION_CLEAR_PLUGIN_LOG, array( $this, 'handle_clear_plugin_log' ) );
	}

	/**
	 * Unterseite (unsichtbar im Menü).
	 */
	public function add_page(): void {
		add_submenu_page(
			Admin_Dashboard::HIDDEN_PARENT,
			__( 'Connector-Diagnose – MB All-In-One', 'mediabees-all-in-one' ),
			__( 'Connector-Diagnose', 'mediabees-all-in-one' ),
			Admin_Dashboard::CAPABILITY,
			self::SLUG,
			array( $this, 'render' )
		);
	}

	/**
	 * Adresse der Seite.
	 */
	public static function url(): string {
		return Admin_Dashboard::page_url( self::SLUG );
	}

	/**
	 * Rechte und Nonce prüfen, Aktion ausführen, zurück.
	 *
	 * @param string $action  Aktion.
	 * @param string $message Erfolgsmeldung.
	 * @param string $anchor  Sprungmarke.
	 */
	private static function done( string $action, string $message, string $anchor ): void {
		add_settings_error( 'mbaio_connector', 'mbaio_connector', esc_html( $message ), 'success' );
		set_transient( 'settings_errors', get_settings_errors(), 30 );
		wp_safe_redirect( add_query_arg( 'settings-updated', 'true', self::url() ) . '#' . $anchor );
		exit;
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
	 * Protokoll leeren.
	 */
	public function handle_clear_logs(): void {
		self::verify( self::ACTION_CLEAR_LOGS );
		Logger::clear();
		self::done( self::ACTION_CLEAR_LOGS, __( 'Das Protokoll wurde geleert.', 'mediabees-all-in-one' ), 'mbaio-con-log' );
	}

	/**
	 * Plugin-Update-Verlauf löschen.
	 */
	public function handle_clear_plugin_log(): void {
		self::verify( self::ACTION_CLEAR_PLUGIN_LOG );
		Health::clear_update_log();
		self::done( self::ACTION_CLEAR_PLUGIN_LOG, __( 'Der Update-Verlauf wurde gelöscht.', 'mediabees-all-in-one' ), 'mbaio-con-history' );
	}

	/**
	 * Badge.
	 *
	 * @param string $text Text.
	 * @param string $type ok, warn, bad oder info.
	 */
	private static function badge( string $text, string $type ): string {
		return '<span class="mbaio-badge mbaio-badge--' . esc_attr( $type ) . '">' . esc_html( $text ) . '</span>';
	}

	/**
	 * Liste „Bezeichnung: Wert“. Werte sind bereits sicheres HTML (Badges) oder Text.
	 *
	 * @param array<string, array{0:string, 1:bool}> $rows Bezeichnung => [Wert, ist HTML].
	 */
	private static function list( array $rows ): void {
		echo '<dl class="mbaio-con-list">';
		foreach ( $rows as $label => $row ) {
			echo '<dt>' . esc_html( $label ) . '</dt><dd>';
			echo $row[1] ? $row[0] : esc_html( $row[0] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Badges aus badge() sind maskiert.
			echo '</dd>';
		}
		echo '</dl>';
	}

	/**
	 * Ja/Nein als Badge (gut/Warnung).
	 *
	 * @param bool   $good   Guter Zustand?
	 * @param string $yes    Text bei gutem Zustand.
	 * @param string $no     Text sonst.
	 * @return array{0:string, 1:bool}
	 */
	private static function state( bool $good, string $yes, string $no ): array {
		return array( $good ? self::badge( $yes, 'ok' ) : self::badge( $no, 'warn' ), true );
	}

	/**
	 * Text-Zeile.
	 *
	 * @param mixed $value Wert.
	 * @return array{0:string, 1:bool}
	 */
	private static function text( $value ): array {
		$value = is_scalar( $value ) ? (string) $value : '';
		return array( '' !== $value ? $value : '—', false );
	}

	/**
	 * Seite ausgeben.
	 */
	public function render(): void {
		if ( ! current_user_can( Admin_Dashboard::CAPABILITY ) ) {
			wp_die( esc_html__( 'Du hast keine Berechtigung für diese Seite.', 'mediabees-all-in-one' ), 403 );
		}

		Settings::flush_cache();
		$connected  = Settings::is_connected();
		$health     = Health::collect();
		$update_log = Health::get_update_log();
		$updates    = Updates::collect();
		$seo        = Seo_Info::collect();
		$backups    = Backups::collect();
		$security   = Security_Info::collect();
		$logs       = Logger::get_logs();

		Admin_Ui::page_start(
			__( 'Connector-Diagnose', 'mediabees-all-in-one' ),
			/* translators: 1: Datum, 2: Connector-Version */
			sprintf( __( 'Diese Daten sendet die Website ans Cockpit. Abgefragt am %1$s · Connector %2$s', 'mediabees-all-in-one' ), wp_date( 'd.m.Y H:i:s' ), Connector_Module::VERSION ),
			false
		);
		?>
		<p class="mbaio-con-actions" style="margin-top:0">
			<a class="mbaio-link" href="<?php echo esc_url( Settings_Page::url() ); ?>"><span aria-hidden="true">←</span> <?php esc_html_e( 'Zurück zu den Connector-Einstellungen', 'mediabees-all-in-one' ); ?></a>
		</p>

		<div class="mbaio-con-grid">
			<?php Admin_Ui::card_start( 'mbaio-con-d-connection', __( 'Verbindung', 'mediabees-all-in-one' ) ); ?>
				<?php
				self::list(
					array(
						__( 'Status', 'mediabees-all-in-one' )      => $connected ? array( self::badge( __( 'Verbunden', 'mediabees-all-in-one' ), 'ok' ), true ) : array( self::badge( __( 'Nicht verbunden', 'mediabees-all-in-one' ), 'bad' ), true ),
						__( 'Cockpit-URL', 'mediabees-all-in-one' ) => self::text( Settings::get( 'cockpit_url' ) ),
						__( 'Site-ID', 'mediabees-all-in-one' )     => self::text( Settings::get( 'site_id' ) ),
						__( 'Token', 'mediabees-all-in-one' )       => self::text( Settings::get( 'api_token' ) ? '●●●●●●●●' : '' ),
						__( 'Mail-Relay', 'mediabees-all-in-one' )  => self::text( __( 'nicht enthalten (Modul „SMTP“)', 'mediabees-all-in-one' ) ),
					)
				);
				?>
			<?php Admin_Ui::card_end(); ?>

			<?php Admin_Ui::card_start( 'mbaio-con-d-wp', __( 'WordPress', 'mediabees-all-in-one' ) ); ?>
				<?php
				self::list(
					array(
						__( 'WordPress', 'mediabees-all-in-one' )      => self::text( $health['wp_version'] ),
						__( 'PHP', 'mediabees-all-in-one' )            => self::text( $health['php_version'] ),
						__( 'Datenbank', 'mediabees-all-in-one' )      => self::text( $health['mysql_version'] ),
						__( 'HTTPS', 'mediabees-all-in-one' )          => self::state( (bool) $health['https'], __( 'Aktiv', 'mediabees-all-in-one' ), __( 'Inaktiv', 'mediabees-all-in-one' ) ),
						__( 'Speicherlimit', 'mediabees-all-in-one' )  => self::text( $health['memory_limit'] ),
						__( 'Max. Upload', 'mediabees-all-in-one' )    => self::text( $health['max_upload_size'] ),
						__( 'Aktive Plugins', 'mediabees-all-in-one' ) => self::text( count( $health['active_plugins'] ) ),
						__( 'Theme', 'mediabees-all-in-one' )          => self::text( $health['active_theme']['name'] . ' ' . $health['active_theme']['version'] ),
					)
				);
				?>
			<?php Admin_Ui::card_end(); ?>

			<?php Admin_Ui::card_start( 'mbaio-con-d-security', __( 'Sicherheit', 'mediabees-all-in-one' ) ); ?>
				<?php
				self::list(
					array(
						__( 'SSL', 'mediabees-all-in-one' )                  => self::state( (bool) $security['ssl_active'], __( 'Aktiv', 'mediabees-all-in-one' ), __( 'Inaktiv', 'mediabees-all-in-one' ) ),
						__( 'Datei-Bearbeitung', 'mediabees-all-in-one' )    => self::state( (bool) $security['file_editing_disabled'], __( 'Gesperrt', 'mediabees-all-in-one' ), __( 'Erlaubt', 'mediabees-all-in-one' ) ),
						__( 'XML-RPC', 'mediabees-all-in-one' )              => self::state( ! $security['xmlrpc_enabled'], __( 'Abgeschaltet', 'mediabees-all-in-one' ), __( 'Aktiv', 'mediabees-all-in-one' ) ),
						__( 'Benutzername „admin“', 'mediabees-all-in-one' ) => self::state( ! $security['admin_user_exists'], __( 'Nicht vorhanden', 'mediabees-all-in-one' ), __( 'Vorhanden', 'mediabees-all-in-one' ) ),
						__( 'WP_DEBUG', 'mediabees-all-in-one' )             => self::state( ! $security['wp_debug'], __( 'Aus', 'mediabees-all-in-one' ), __( 'An', 'mediabees-all-in-one' ) ),
					)
				);
				?>
			<?php Admin_Ui::card_end(); ?>

			<?php Admin_Ui::card_start( 'mbaio-con-d-seo', __( 'SEO', 'mediabees-all-in-one' ) ); ?>
				<?php
				$plugin = $seo['seo_plugin'];
				self::list(
					array(
						__( 'SEO-Plugin', 'mediabees-all-in-one' )       => self::text( $plugin ? $plugin['name'] . ' ' . $plugin['version'] : __( 'keines erkannt', 'mediabees-all-in-one' ) ),
						__( 'Sitemap', 'mediabees-all-in-one' )          => self::text( $seo['sitemap_url'] ),
						__( 'Suchmaschinen', 'mediabees-all-in-one' )    => self::state( (bool) $seo['search_indexable'], __( 'Erlaubt', 'mediabees-all-in-one' ), __( 'Blockiert', 'mediabees-all-in-one' ) ),
						__( 'Google-Bestätigung', 'mediabees-all-in-one' ) => self::text( $seo['gsc_verification'] ? __( 'Vorhanden', 'mediabees-all-in-one' ) : '' ),
					)
				);
				?>
			<?php Admin_Ui::card_end(); ?>
		</div>

		<?php Admin_Ui::card_start( 'mbaio-con-d-backups', __( 'Backups (WPvivid)', 'mediabees-all-in-one' ) ); ?>
			<div class="mbaio-con-stats">
				<p class="mbaio-con-stat"><strong><?php echo esc_html( (string) $backups['backups_this_month'] ); ?></strong><span><?php echo esc_html( sprintf( /* translators: %s: Monat */ __( 'Backups im %s', 'mediabees-all-in-one' ), wp_date( 'F Y' ) ) ); ?></span></p>
				<p class="mbaio-con-stat"><strong><?php echo esc_html( (string) $backups['backups_last_month'] ); ?></strong><span><?php echo esc_html( sprintf( /* translators: %s: Monat */ __( 'Backups im %s', 'mediabees-all-in-one' ), wp_date( 'F Y', (int) strtotime( 'first day of last month' ) ) ) ); ?></span></p>
				<p class="mbaio-con-stat"><strong style="font-size:18px"><?php echo esc_html( $backups['last_backup_human'] ? (string) $backups['last_backup_human'] : '—' ); ?></strong><span><?php echo esc_html( __( 'Letztes Backup', 'mediabees-all-in-one' ) . ( $backups['last_backup'] ? ' · ' . Settings_Page::format_date( (string) $backups['last_backup'] ) : '' ) ); ?></span></p>
			</div>
			<?php
			self::list(
				array(
					__( 'WPvivid installiert', 'mediabees-all-in-one' ) => self::state( (bool) $backups['wpvivid_installed'], __( 'Ja', 'mediabees-all-in-one' ), __( 'Nein', 'mediabees-all-in-one' ) ),
					__( 'WPvivid aktiv', 'mediabees-all-in-one' )       => self::state( (bool) $backups['wpvivid_active'], __( 'Ja', 'mediabees-all-in-one' ), __( 'Nein', 'mediabees-all-in-one' ) ),
					__( 'Backup-Ziel', 'mediabees-all-in-one' )         => self::text( $backups['backup_destination'] ),
					__( 'Backup-Ordner', 'mediabees-all-in-one' )       => self::text( $backups['backup_dir'] ? str_replace( ABSPATH, '/', (string) $backups['backup_dir'] ) : '' ),
				)
			);
			?>
			<h3 class="mbaio-con-sub"><?php esc_html_e( 'Letzte Backups', 'mediabees-all-in-one' ); ?></h3>
			<?php if ( empty( $backups['backup_list'] ) ) : ?>
				<p class="mbaio-card__desc"><?php echo esc_html( $backups['wpvivid_active'] ? __( 'Keine Einträge gefunden.', 'mediabees-all-in-one' ) : __( 'WPvivid ist nicht aktiv.', 'mediabees-all-in-one' ) ); ?></p>
			<?php else : ?>
				<div class="mbaio-table-wrap">
					<table class="mbaio-table">
						<caption class="screen-reader-text"><?php esc_html_e( 'Letzte Backups', 'mediabees-all-in-one' ); ?></caption>
						<thead><tr><th scope="col"><?php esc_html_e( 'Datum', 'mediabees-all-in-one' ); ?></th><th scope="col"><?php esc_html_e( 'Art', 'mediabees-all-in-one' ); ?></th><th scope="col"><?php esc_html_e( 'Ziel', 'mediabees-all-in-one' ); ?></th></tr></thead>
						<tbody>
							<?php foreach ( $backups['backup_list'] as $b ) : ?>
								<tr>
									<td class="mbaio-table__date"><?php echo esc_html( (string) $b['date'] ); ?></td>
									<td><?php echo esc_html( (string) $b['type'] ); ?></td>
									<td><?php echo esc_html( $b['remote'] ? __( 'Extern', 'mediabees-all-in-one' ) : __( 'Lokal', 'mediabees-all-in-one' ) ); ?></td>
								</tr>
							<?php endforeach; ?>
						</tbody>
					</table>
				</div>
			<?php endif; ?>
		<?php Admin_Ui::card_end(); ?>

		<?php Admin_Ui::card_start( 'mbaio-con-d-updates', __( 'Verfügbare Updates', 'mediabees-all-in-one' ) ); ?>
			<?php
			$core    = $updates['core'];
			$plugins = count( $updates['plugins'] );
			$themes  = count( $updates['themes'] );
			self::list(
				array(
					__( 'WordPress', 'mediabees-all-in-one' ) => $core ? array( self::badge( $core['current'] . ' → ' . $core['new'], 'warn' ), true ) : array( self::badge( __( 'Aktuell', 'mediabees-all-in-one' ), 'ok' ), true ),
					/* translators: %d: Anzahl */
					__( 'Plugins', 'mediabees-all-in-one' )   => $plugins ? array( self::badge( sprintf( _n( '%d Update verfügbar', '%d Updates verfügbar', $plugins, 'mediabees-all-in-one' ), $plugins ), 'warn' ), true ) : array( self::badge( __( 'Alle aktuell', 'mediabees-all-in-one' ), 'ok' ), true ),
					/* translators: %d: Anzahl */
					__( 'Themes', 'mediabees-all-in-one' )    => $themes ? array( self::badge( sprintf( _n( '%d Update verfügbar', '%d Updates verfügbar', $themes, 'mediabees-all-in-one' ), $themes ), 'warn' ), true ) : array( self::badge( __( 'Alle aktuell', 'mediabees-all-in-one' ), 'ok' ), true ),
				)
			);
			?>
		<?php Admin_Ui::card_end(); ?>

		<section class="mbaio-card" id="mbaio-con-history" aria-labelledby="mbaio-con-history-title">
			<div class="mbaio-con-head">
				<h2 class="mbaio-card__title" id="mbaio-con-history-title"><?php esc_html_e( 'Plugin-Updates (Verlauf)', 'mediabees-all-in-one' ); ?></h2>
				<?php
				if ( $update_log ) {
					Settings_Page::action_button( self::ACTION_CLEAR_PLUGIN_LOG, __( 'Verlauf löschen', 'mediabees-all-in-one' ), 'mbaio-button-ghost mbaio-button-ghost--danger', __( 'Verlauf löschen? Die gespeicherten Versionen werden zurückgesetzt.', 'mediabees-all-in-one' ) );
				}
				?>
			</div>
			<?php if ( ! $update_log ) : ?>
				<p class="mbaio-card__desc"><?php esc_html_e( 'Noch keine Updates aufgezeichnet. Ab jetzt wird jede Versionsänderung eines aktiven Plugins festgehalten.', 'mediabees-all-in-one' ); ?></p>
			<?php else : ?>
				<div class="mbaio-table-wrap">
					<table class="mbaio-table">
						<caption class="screen-reader-text"><?php esc_html_e( 'Plugin-Updates', 'mediabees-all-in-one' ); ?></caption>
						<thead><tr><th scope="col"><?php esc_html_e( 'Datum', 'mediabees-all-in-one' ); ?></th><th scope="col"><?php esc_html_e( 'Plugin', 'mediabees-all-in-one' ); ?></th><th scope="col"><?php esc_html_e( 'Alte Version', 'mediabees-all-in-one' ); ?></th><th scope="col"><?php esc_html_e( 'Neue Version', 'mediabees-all-in-one' ); ?></th></tr></thead>
						<tbody>
							<?php foreach ( $update_log as $entry ) : ?>
								<tr>
									<td class="mbaio-table__date"><?php echo esc_html( (string) ( $entry['date'] ?? '' ) ); ?></td>
									<td><?php echo esc_html( (string) ( $entry['name'] ?? '' ) ); ?></td>
									<td><code><?php echo esc_html( (string) ( $entry['old_version'] ?? '' ) ); ?></code></td>
									<td><code><?php echo esc_html( (string) ( $entry['new_version'] ?? '' ) ); ?></code></td>
								</tr>
							<?php endforeach; ?>
						</tbody>
					</table>
				</div>
			<?php endif; ?>
		</section>

		<?php
		/* translators: %d: Anzahl */
		Admin_Ui::card_start( 'mbaio-con-d-plugins', sprintf( __( 'Aktive Plugins (%d)', 'mediabees-all-in-one' ), count( $health['active_plugins'] ) ) );
		?>
			<div class="mbaio-table-wrap">
				<table class="mbaio-table">
					<caption class="screen-reader-text"><?php esc_html_e( 'Aktive Plugins', 'mediabees-all-in-one' ); ?></caption>
					<thead><tr><th scope="col"><?php esc_html_e( 'Plugin', 'mediabees-all-in-one' ); ?></th><th scope="col"><?php esc_html_e( 'Version', 'mediabees-all-in-one' ); ?></th><th scope="col"><?php esc_html_e( 'Autor', 'mediabees-all-in-one' ); ?></th><th scope="col"><?php esc_html_e( 'Datei geändert', 'mediabees-all-in-one' ); ?></th><th scope="col"><?php esc_html_e( 'Update', 'mediabees-all-in-one' ); ?></th></tr></thead>
					<tbody>
						<?php foreach ( $health['active_plugins'] as $p ) : ?>
							<tr>
								<td><?php echo esc_html( (string) $p['name'] ); ?></td>
								<td>
									<code><?php echo esc_html( (string) $p['version'] ); ?></code>
									<?php if ( $p['was_just_updated'] ) : ?>
										<?php echo self::badge( __( 'gerade aktualisiert', 'mediabees-all-in-one' ), 'info' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- badge() maskiert. ?>
									<?php endif; ?>
								</td>
								<td class="mbaio-muted"><?php echo esc_html( (string) $p['author'] ); ?></td>
								<td class="mbaio-table__date mbaio-muted"><?php echo esc_html( $p['last_updated'] ? (string) $p['last_updated'] : '—' ); ?></td>
								<td>
									<?php
									echo $p['update_available'] // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- badge() maskiert.
										/* translators: %s: Version */
										? self::badge( sprintf( __( '%s verfügbar', 'mediabees-all-in-one' ), (string) $p['new_version'] ), 'warn' )
										: self::badge( __( 'Aktuell', 'mediabees-all-in-one' ), 'ok' );
									?>
								</td>
							</tr>
						<?php endforeach; ?>
					</tbody>
				</table>
			</div>
		<?php Admin_Ui::card_end(); ?>

		<section class="mbaio-card" id="mbaio-con-log" aria-labelledby="mbaio-con-log-title">
			<div class="mbaio-con-head">
				<h2 class="mbaio-card__title" id="mbaio-con-log-title">
					<?php
					/* translators: %d: Anzahl */
					echo esc_html( sprintf( __( 'Protokoll (%d Einträge)', 'mediabees-all-in-one' ), count( $logs ) ) );
					?>
				</h2>
				<?php
				if ( $logs ) {
					Settings_Page::action_button( self::ACTION_CLEAR_LOGS, __( 'Protokoll leeren', 'mediabees-all-in-one' ), 'mbaio-button-ghost mbaio-button-ghost--danger', __( 'Protokoll wirklich leeren?', 'mediabees-all-in-one' ) );
				}
				?>
			</div>
			<?php if ( ! $logs ) : ?>
				<p class="mbaio-card__desc"><?php esc_html_e( 'Keine Einträge vorhanden.', 'mediabees-all-in-one' ); ?></p>
			<?php else : ?>
				<div class="mbaio-table-wrap">
					<table class="mbaio-table">
						<caption class="screen-reader-text"><?php esc_html_e( 'Connector-Protokoll', 'mediabees-all-in-one' ); ?></caption>
						<thead><tr><th scope="col"><?php esc_html_e( 'Zeit', 'mediabees-all-in-one' ); ?></th><th scope="col"><?php esc_html_e( 'Stufe', 'mediabees-all-in-one' ); ?></th><th scope="col"><?php esc_html_e( 'Meldung', 'mediabees-all-in-one' ); ?></th></tr></thead>
						<tbody>
							<?php
							$levels = array(
								'error'   => __( 'Fehler', 'mediabees-all-in-one' ),
								'warning' => __( 'Warnung', 'mediabees-all-in-one' ),
								'info'    => __( 'Info', 'mediabees-all-in-one' ),
							);
							foreach ( $logs as $entry ) :
								$level = isset( $levels[ $entry['level'] ?? '' ] ) ? (string) $entry['level'] : 'info';
								$ts    = strtotime( (string) ( $entry['time'] ?? '' ) );
								?>
								<tr>
									<td class="mbaio-table__date"><?php echo esc_html( $ts ? wp_date( 'd.m.Y H:i:s', $ts ) : '—' ); ?></td>
									<td><span class="mbaio-con-level mbaio-con-level--<?php echo esc_attr( $level ); ?>"><?php echo esc_html( $levels[ $level ] ); ?></span></td>
									<td><?php echo esc_html( (string) ( $entry['message'] ?? '' ) ); ?></td>
								</tr>
							<?php endforeach; ?>
						</tbody>
					</table>
				</div>
			<?php endif; ?>
		</section>
		<?php
		Admin_Ui::page_end();
	}
}
