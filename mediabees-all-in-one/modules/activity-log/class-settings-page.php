<?php
/**
 * Seite „Aktivitätsprotokoll“: Liste mit Filtern, CSV-Export, Einstellungen.
 *
 * @package MediaBees\AIO
 */

namespace MediaBees\AIO\Modules\Activity_Log;

use MediaBees\AIO\Admin_Dashboard;
use MediaBees\AIO\Admin_Ui;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Protokollseite.
 */
final class Settings_Page {

	/**
	 * Seiten-Slug.
	 */
	public const SLUG = 'mbaio-activity-log';

	/**
	 * Gruppe für die Settings API.
	 */
	private const GROUP = 'mbaio_activity_group';

	/**
	 * admin-post-Aktionen.
	 */
	private const ACTION_EXPORT = 'mbaio_activity_export';
	private const ACTION_CLEAR  = 'mbaio_activity_clear';

	/**
	 * Einträge pro Seite.
	 */
	private const PER_PAGE = 50;

	/**
	 * Höchstzahl der Zeilen im CSV-Export.
	 */
	private const EXPORT_LIMIT = 20000;

	/**
	 * Hooks registrieren.
	 */
	public function register(): void {
		add_action( 'admin_menu', array( $this, 'add_page' ), 20 );
		add_action( 'admin_init', array( $this, 'register_setting' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue' ), 20 );
		add_action( 'admin_post_' . self::ACTION_EXPORT, array( $this, 'handle_export' ) );
		add_action( 'admin_post_' . self::ACTION_CLEAR, array( $this, 'handle_clear' ) );
	}

	/**
	 * Untermenüpunkt.
	 */
	public function add_page(): void {
		add_submenu_page(
			Admin_Dashboard::HIDDEN_PARENT,
			__( 'Aktivitätsprotokoll – MB All-In-One', 'mediabees-all-in-one' ),
			__( 'Aktivitätsprotokoll', 'mediabees-all-in-one' ),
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
			Activity_Log_Module::SETTINGS_OPTION,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( Activity_Log_Module::class, 'sanitize_settings' ),
				'show_in_rest'      => false,
			)
		);
	}

	/**
	 * Adresse der Seite.
	 *
	 * @param array<string, string|int> $args Parameter.
	 */
	public static function url( array $args = array() ): string {
		return add_query_arg( array_merge( array( 'page' => self::SLUG ), array_filter( $args, static fn( $v ) => '' !== (string) $v ) ), admin_url( Admin_Dashboard::HIDDEN_PARENT ) );
	}

	/**
	 * CSS und Rückfrage nur auf dieser Seite.
	 */
	public function enqueue(): void {
		$page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Nur Lesen.
		if ( self::SLUG !== $page ) {
			return;
		}
		wp_add_inline_style(
			'mbaio-admin',
			'.mbaio-al-filter{display:flex;flex-wrap:wrap;gap:10px;align-items:center;margin:4px 0 14px}'
			. '.mbaio-wrap .mbaio-al-filter input[type="search"]{width:min(100%,16rem);min-height:36px;padding:0 12px}'
			. '.mbaio-al-total{margin:0 0 10px;color:var(--mbaio-muted)}'
			. '.mbaio-al-table td,.mbaio-al-table th{vertical-align:top}'
			. '.mbaio-al-area{display:inline-block;padding:1px 9px;border:1px solid var(--mbaio-border-strong);border-radius:999px;color:var(--mbaio-text);font-size:12px;white-space:nowrap}'
			. '.mbaio-al-area--login{border-color:var(--mbaio-info);color:var(--mbaio-info)}'
			. '.mbaio-al-area--plugins,.mbaio-al-area--themes,.mbaio-al-area--core{border-color:var(--mbaio-accent-line);color:var(--mbaio-accent)}'
			. '.mbaio-al-area--users{border-color:#c79bff;color:#d8b9ff}'
			. '.mbaio-al-action{display:block;color:var(--mbaio-ink);font-weight:600}'
			. '.mbaio-al-action--bad{color:var(--mbaio-danger)}'
			. '.mbaio-al-object{overflow-wrap:anywhere}'
			. '.mbaio-al-details{display:block;color:var(--mbaio-muted);font-size:12px;overflow-wrap:anywhere}'
			. '.mbaio-al-hits{margin-left:6px;padding:0 7px;border-radius:999px;background:var(--mbaio-surface-2);color:var(--mbaio-muted);font-size:11.5px}'
			. '.mbaio-al-user{display:block;color:var(--mbaio-ink)}'
			. '.mbaio-al-role{display:block;color:var(--mbaio-muted);font-size:12px}'
			. '.mbaio-al-ip{font-variant-numeric:tabular-nums;white-space:nowrap;color:var(--mbaio-muted)}'
			. '.mbaio-al-tools{display:flex;flex-wrap:wrap;gap:12px;align-items:center;justify-content:space-between;margin-top:14px}'
			. '@media (max-width:782px){.mbaio-table.mbaio-al-table{min-width:0}.mbaio-al-table thead{display:none}.mbaio-al-table tr{display:block;padding:8px 0;border-bottom:1px solid var(--mbaio-border)}.mbaio-al-table td{display:block;padding:3px 12px;border:0}}'
		);
		wp_register_script( 'mbaio-activity-log', false, array(), MBAIO_VERSION, true );
		wp_enqueue_script( 'mbaio-activity-log' );
		wp_add_inline_script(
			'mbaio-activity-log',
			'document.addEventListener("submit",function(e){var f=e.target;if(f&&f.getAttribute&&f.getAttribute("data-mbaio-confirm")&&!window.confirm(f.getAttribute("data-mbaio-confirm"))){e.preventDefault();}},true);'
		);
	}

	/* ---------------------------------------------------------------------
	 * Bezeichnungen
	 * ------------------------------------------------------------------- */

	/**
	 * Bereiche.
	 *
	 * @return array<string, string>
	 */
	public static function areas(): array {
		return array(
			'login'    => __( 'Anmeldung', 'mediabees-all-in-one' ),
			'content'  => __( 'Inhalte', 'mediabees-all-in-one' ),
			'media'    => __( 'Medien', 'mediabees-all-in-one' ),
			'plugins'  => __( 'Plugins', 'mediabees-all-in-one' ),
			'themes'   => __( 'Themes', 'mediabees-all-in-one' ),
			'core'     => __( 'WordPress', 'mediabees-all-in-one' ),
			'users'    => __( 'Benutzer', 'mediabees-all-in-one' ),
			'settings' => __( 'Einstellungen', 'mediabees-all-in-one' ),
			'log'      => __( 'Protokoll', 'mediabees-all-in-one' ),
		);
	}

	/**
	 * Lesbare Aktion.
	 *
	 * @param string $area   Bereich.
	 * @param string $action Aktion.
	 */
	public static function action_label( string $area, string $action ): string {
		if ( 'media' === $area && 'deleted' === $action ) {
			return __( 'Gelöscht', 'mediabees-all-in-one' );
		}
		$labels = array(
			'login'           => __( 'Angemeldet', 'mediabees-all-in-one' ),
			'login_cockpit'   => __( 'Angemeldet über das Cockpit', 'mediabees-all-in-one' ),
			'login_failed'    => __( 'Anmeldung fehlgeschlagen', 'mediabees-all-in-one' ),
			'logout'          => __( 'Abgemeldet', 'mediabees-all-in-one' ),
			'created'         => __( 'Erstellt', 'mediabees-all-in-one' ),
			'updated'         => __( 'Bearbeitet', 'mediabees-all-in-one' ),
			'published'       => __( 'Veröffentlicht', 'mediabees-all-in-one' ),
			'unpublished'     => __( 'Nicht mehr veröffentlicht', 'mediabees-all-in-one' ),
			'scheduled'       => __( 'Veröffentlichung geplant', 'mediabees-all-in-one' ),
			'trashed'         => __( 'In den Papierkorb gelegt', 'mediabees-all-in-one' ),
			'restored'        => __( 'Aus dem Papierkorb wiederhergestellt', 'mediabees-all-in-one' ),
			'deleted'         => __( 'Endgültig gelöscht', 'mediabees-all-in-one' ),
			'uploaded'        => __( 'Hochgeladen', 'mediabees-all-in-one' ),
			'activated'       => __( 'Aktiviert', 'mediabees-all-in-one' ),
			'deactivated'     => __( 'Deaktiviert', 'mediabees-all-in-one' ),
			'installed'       => __( 'Installiert', 'mediabees-all-in-one' ),
			'upgraded'        => __( 'Aktualisiert', 'mediabees-all-in-one' ),
			'removed'         => __( 'Gelöscht', 'mediabees-all-in-one' ),
			'user_created'    => __( 'Benutzer angelegt', 'mediabees-all-in-one' ),
			'user_deleted'    => __( 'Benutzer gelöscht', 'mediabees-all-in-one' ),
			'role_changed'    => __( 'Rolle geändert', 'mediabees-all-in-one' ),
			'option_changed'  => __( 'Einstellung geändert', 'mediabees-all-in-one' ),
			'module_on'       => __( 'Modul eingeschaltet', 'mediabees-all-in-one' ),
			'module_off'      => __( 'Modul ausgeschaltet', 'mediabees-all-in-one' ),
			'module_settings' => __( 'Moduleinstellungen gespeichert', 'mediabees-all-in-one' ),
			'cleared'         => __( 'Protokoll geleert', 'mediabees-all-in-one' ),
		);
		return $labels[ $action ] ?? $action;
	}

	/**
	 * Zeiträume (Tage, 0 = alle).
	 *
	 * @return array<int, string>
	 */
	private static function periods(): array {
		return array(
			1  => __( 'Letzte 24 Stunden', 'mediabees-all-in-one' ),
			7  => __( 'Letzte 7 Tage', 'mediabees-all-in-one' ),
			30 => __( 'Letzte 30 Tage', 'mediabees-all-in-one' ),
			90 => __( 'Letzte 90 Tage', 'mediabees-all-in-one' ),
			0  => __( 'Alles', 'mediabees-all-in-one' ),
		);
	}

	/**
	 * Filter aus der Anfrage (GET oder POST beim Export).
	 *
	 * @param array<string, mixed> $source Quelle.
	 * @return array{user:string, area:string, period:int, q:string, since:int}
	 */
	private static function filter_from( array $source ): array {
		$area   = isset( $source['area'] ) ? sanitize_key( wp_unslash( (string) $source['area'] ) ) : '';
		$period = isset( $source['period'] ) ? (int) $source['period'] : 30;
		$period = array_key_exists( $period, self::periods() ) ? $period : 30;
		$user   = isset( $source['user'] ) ? sanitize_user( wp_unslash( (string) $source['user'] ) ) : '';
		$q      = isset( $source['q'] ) ? mb_substr( sanitize_text_field( wp_unslash( (string) $source['q'] ) ), 0, 100 ) : '';
		return array(
			'user'   => $user,
			'area'   => isset( self::areas()[ $area ] ) ? $area : '',
			'period' => $period,
			'q'      => $q,
			'since'  => $period > 0 ? time() - $period * DAY_IN_SECONDS : 0,
		);
	}

	/* ---------------------------------------------------------------------
	 * Aktionen
	 * ------------------------------------------------------------------- */

	/**
	 * Nur Administratoren.
	 */
	private static function guard(): void {
		if ( ! current_user_can( Admin_Dashboard::CAPABILITY ) ) {
			wp_die( esc_html__( 'Du hast keine Berechtigung für diese Seite.', 'mediabees-all-in-one' ), 403 );
		}
	}

	/**
	 * CSV-Export der gefilterten Einträge.
	 */
	public function handle_export(): void {
		self::guard();
		check_admin_referer( self::ACTION_EXPORT );
		Db::maybe_install();
		$filter = self::filter_from( $_POST ); // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Nonce oben geprüft.
		$rows   = Db::rows( $filter, self::EXPORT_LIMIT );
		$host   = (string) wp_parse_url( home_url(), PHP_URL_HOST );

		nocache_headers();
		header( 'Content-Type: text/csv; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="aktivitaetsprotokoll-' . sanitize_file_name( $host ) . '-' . gmdate( 'Y-m-d' ) . '.csv"' );
		header( 'X-Content-Type-Options: nosniff' );

		$out = fopen( 'php://output', 'w' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- Ausgabe-Stream.
		if ( false === $out ) {
			exit;
		}
		fwrite( $out, "\xEF\xBB\xBF" ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite -- BOM für Excel.
		fputcsv( $out, array( 'Zeit', 'Benutzer', 'Rolle', 'Bereich', 'Aktion', 'Objekt', 'Details', 'Anzahl', 'IP-Adresse' ), ';' );
		$areas = self::areas();
		foreach ( $rows as $row ) {
			fputcsv(
				$out,
				array_map(
					array( self::class, 'csv_safe' ),
					array(
						self::local_time( (string) $row['created'], 'Y-m-d H:i:s' ),
						self::user_text( $row ),
						'' !== (string) $row['user_role'] ? Logger::role_name( (string) $row['user_role'] ) : '',
						$areas[ $row['area'] ] ?? (string) $row['area'],
						self::action_label( (string) $row['area'], (string) $row['action'] ),
						self::title_text( $row ),
						(string) $row['details'],
						(string) $row['hits'],
						(string) $row['ip'],
					)
				),
				';'
			);
		}
		fclose( $out ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
		exit;
	}

	/**
	 * Schutz vor Formeln in Excel (Zellen, die mit = + - @ beginnen).
	 *
	 * @param string $value Wert.
	 */
	public static function csv_safe( string $value ): string {
		return '' !== $value && in_array( $value[0], array( '=', '+', '-', '@', "\t", "\r" ), true ) ? "'" . $value : $value;
	}

	/**
	 * Protokoll leeren (der Vorgang selbst wird danach protokolliert).
	 */
	public function handle_clear(): void {
		self::guard();
		check_admin_referer( self::ACTION_CLEAR );
		Db::maybe_install();
		Db::truncate();
		Logger::log( 'log', 'cleared', array( 'object_type' => 'log' ) );
		add_settings_error( 'mbaio_activity', 'mbaio_activity', esc_html__( 'Das Protokoll wurde geleert.', 'mediabees-all-in-one' ), 'success' );
		set_transient( 'settings_errors', get_settings_errors(), 30 );
		wp_safe_redirect( add_query_arg( 'settings-updated', 'true', self::url() ) );
		exit;
	}

	/* ---------------------------------------------------------------------
	 * Seite
	 * ------------------------------------------------------------------- */

	/**
	 * Seite ausgeben.
	 */
	public function render(): void {
		self::guard();
		Db::maybe_install();
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Nur Lesen (Filter und Seitenzahl).
		$filter = self::filter_from( $_GET );
		$page   = isset( $_GET['paged'] ) ? max( 1, absint( $_GET['paged'] ) ) : 1;
		// phpcs:enable
		$settings = Activity_Log_Module::settings();
		$option   = Activity_Log_Module::SETTINGS_OPTION;
		$total    = Db::count( $filter );
		$rows     = Db::rows( $filter, self::PER_PAGE, ( $page - 1 ) * self::PER_PAGE );
		$areas    = self::areas();
		$keep     = array(
			'user'   => $filter['user'],
			'area'   => $filter['area'],
			'period' => (string) $filter['period'],
			'q'      => $filter['q'],
		);

		Admin_Ui::page_start(
			__( 'Aktivitätsprotokoll', 'mediabees-all-in-one' ),
			__( 'Wer hat wann was gemacht? Hier stehen Anmeldungen und Änderungen an Inhalten, Medien, Plugins, Themes, Benutzern und Einstellungen. Formulareingaben, Kommentare und Passwörter werden nie gespeichert. Mehrfaches Speichern derselben Seite innerhalb von zehn Minuten erscheint als ein Eintrag.', 'mediabees-all-in-one' )
		);

		Admin_Ui::card_start( 'mbaio-al-log', __( 'Protokoll', 'mediabees-all-in-one' ) );
		?>
		<form class="mbaio-al-filter" method="get" action="<?php echo esc_url( admin_url( Admin_Dashboard::HIDDEN_PARENT ) ); ?>" role="search">
			<input type="hidden" name="page" value="<?php echo esc_attr( self::SLUG ); ?>" />
			<label class="screen-reader-text" for="mbaio-al-user"><?php esc_html_e( 'Benutzer', 'mediabees-all-in-one' ); ?></label>
			<select id="mbaio-al-user" class="mbaio-select" name="user">
				<option value=""><?php esc_html_e( 'Alle Benutzer', 'mediabees-all-in-one' ); ?></option>
				<?php foreach ( Db::users() as $login ) : ?>
					<option value="<?php echo esc_attr( $login ); ?>" <?php selected( $filter['user'], $login ); ?>><?php echo esc_html( $login ); ?></option>
				<?php endforeach; ?>
			</select>
			<label class="screen-reader-text" for="mbaio-al-area"><?php esc_html_e( 'Bereich', 'mediabees-all-in-one' ); ?></label>
			<select id="mbaio-al-area" class="mbaio-select" name="area">
				<option value=""><?php esc_html_e( 'Alle Bereiche', 'mediabees-all-in-one' ); ?></option>
				<?php foreach ( $areas as $key => $label ) : ?>
					<option value="<?php echo esc_attr( $key ); ?>" <?php selected( $filter['area'], $key ); ?>><?php echo esc_html( $label ); ?></option>
				<?php endforeach; ?>
			</select>
			<label class="screen-reader-text" for="mbaio-al-period"><?php esc_html_e( 'Zeitraum', 'mediabees-all-in-one' ); ?></label>
			<select id="mbaio-al-period" class="mbaio-select" name="period">
				<?php foreach ( self::periods() as $days => $label ) : ?>
					<option value="<?php echo esc_attr( (string) $days ); ?>" <?php selected( $filter['period'], $days ); ?>><?php echo esc_html( $label ); ?></option>
				<?php endforeach; ?>
			</select>
			<label class="screen-reader-text" for="mbaio-al-q"><?php esc_html_e( 'Suchen', 'mediabees-all-in-one' ); ?></label>
			<input type="search" id="mbaio-al-q" name="q" value="<?php echo esc_attr( $filter['q'] ); ?>" maxlength="100" placeholder="<?php esc_attr_e( 'Suchen …', 'mediabees-all-in-one' ); ?>" />
			<button type="submit" class="button mbaio-button-ghost"><?php esc_html_e( 'Anzeigen', 'mediabees-all-in-one' ); ?></button>
		</form>

		<?php if ( ! $rows ) : ?>
			<p class="mbaio-card__desc" role="status"><?php esc_html_e( 'Keine Einträge für diese Auswahl.', 'mediabees-all-in-one' ); ?></p>
		<?php else : ?>
			<p class="mbaio-al-total" role="status">
				<?php
				/* translators: %s: Anzahl */
				echo esc_html( sprintf( _n( '%s Eintrag', '%s Einträge', $total, 'mediabees-all-in-one' ), number_format_i18n( $total ) ) );
				?>
			</p>
			<div class="mbaio-table-wrap">
				<table class="mbaio-table mbaio-al-table">
					<caption class="screen-reader-text"><?php esc_html_e( 'Aktivitätsprotokoll', 'mediabees-all-in-one' ); ?></caption>
					<thead>
						<tr>
							<th scope="col"><?php esc_html_e( 'Zeit', 'mediabees-all-in-one' ); ?></th>
							<th scope="col"><?php esc_html_e( 'Benutzer', 'mediabees-all-in-one' ); ?></th>
							<th scope="col"><?php esc_html_e( 'Bereich', 'mediabees-all-in-one' ); ?></th>
							<th scope="col"><?php esc_html_e( 'Was', 'mediabees-all-in-one' ); ?></th>
							<th scope="col"><?php esc_html_e( 'IP-Adresse', 'mediabees-all-in-one' ); ?></th>
						</tr>
					</thead>
					<tbody>
						<?php foreach ( $rows as $row ) : ?>
							<?php $this->render_row( $row, $areas ); ?>
						<?php endforeach; ?>
					</tbody>
				</table>
			</div>
		<?php endif; ?>

		<div class="mbaio-al-tools">
			<?php self::pagination( $total, $page, $keep ); ?>
			<?php if ( $rows ) : ?>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
					<input type="hidden" name="action" value="<?php echo esc_attr( self::ACTION_EXPORT ); ?>" />
					<?php foreach ( $keep as $key => $value ) : ?>
						<input type="hidden" name="<?php echo esc_attr( $key ); ?>" value="<?php echo esc_attr( $value ); ?>" />
					<?php endforeach; ?>
					<?php wp_nonce_field( self::ACTION_EXPORT ); ?>
					<button type="submit" class="button mbaio-button-ghost"><?php esc_html_e( 'Auswahl als CSV exportieren', 'mediabees-all-in-one' ); ?></button>
				</form>
			<?php endif; ?>
		</div>
		<?php
		Admin_Ui::card_end();
		?>

		<?php Admin_Ui::form_open(); ?>
			<?php settings_fields( self::GROUP ); ?>
			<?php Admin_Ui::card_start( 'mbaio-al-settings', __( 'Einstellungen', 'mediabees-all-in-one' ) ); ?>
				<div class="mbaio-setting">
					<div class="mbaio-setting__text">
						<label class="mbaio-setting__label" for="mbaio-al-retention"><?php esc_html_e( 'Aufbewahren', 'mediabees-all-in-one' ); ?></label>
						<p class="mbaio-setting__desc" id="mbaio-al-retention-desc"><?php esc_html_e( 'Ältere Einträge werden einmal täglich automatisch gelöscht.', 'mediabees-all-in-one' ); ?></p>
					</div>
					<select id="mbaio-al-retention" class="mbaio-select" name="<?php echo esc_attr( $option ); ?>[retention]" aria-describedby="mbaio-al-retention-desc">
						<?php foreach ( Activity_Log_Module::RETENTION as $days ) : ?>
							<option value="<?php echo esc_attr( (string) $days ); ?>" <?php selected( $settings['retention'], $days ); ?>>
								<?php
								/* translators: %d: Tage */
								echo esc_html( sprintf( __( '%d Tage', 'mediabees-all-in-one' ), $days ) );
								?>
							</option>
						<?php endforeach; ?>
					</select>
				</div>
				<?php
				Admin_Ui::toggle(
					array(
						'id'          => 'mbaio-al-full-ip',
						'name'        => $option . '[full_ip]',
						'label'       => __( 'Vollständige IP-Adressen speichern', 'mediabees-all-in-one' ),
						'description' => __( 'Standard aus: Die IP-Adresse wird gekürzt gespeichert (z. B. 192.168.1.xxx) – gut für den Datenschutz. Nur einschalten, wenn ein Sicherheitsvorfall genauer untersucht werden muss.', 'mediabees-all-in-one' ),
						'checked'     => $settings['full_ip'],
					)
				);
				?>
			<?php Admin_Ui::card_end(); ?>
		</form>

		<?php Admin_Ui::card_start( 'mbaio-al-clear', __( 'Protokoll leeren', 'mediabees-all-in-one' ), __( 'Löscht alle Einträge. Das Leeren selbst wird als neuer Eintrag festgehalten.', 'mediabees-all-in-one' ) ); ?>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" data-mbaio-confirm="<?php esc_attr_e( 'Wirklich alle Einträge des Aktivitätsprotokolls löschen?', 'mediabees-all-in-one' ); ?>">
				<input type="hidden" name="action" value="<?php echo esc_attr( self::ACTION_CLEAR ); ?>" />
				<?php wp_nonce_field( self::ACTION_CLEAR ); ?>
				<button type="submit" class="button mbaio-button-ghost"><?php esc_html_e( 'Protokoll leeren', 'mediabees-all-in-one' ); ?></button>
			</form>
		<?php Admin_Ui::card_end(); ?>
		<?php
		Admin_Ui::page_end();
	}

	/**
	 * Eine Zeile.
	 *
	 * @param array<string, mixed>  $row   Eintrag.
	 * @param array<string, string> $areas Bereiche.
	 */
	private function render_row( array $row, array $areas ): void {
		$area   = (string) $row['area'];
		$action = (string) $row['action'];
		$link   = self::object_link( $row );
		$bad    = in_array( $action, array( 'login_failed', 'deleted', 'user_deleted', 'removed', 'cleared' ), true );
		?>
		<tr>
			<td class="mbaio-table__date"><?php echo esc_html( self::local_time( (string) $row['created'], 'd.m.Y, H:i' ) ); ?></td>
			<td>
				<span class="mbaio-al-user"><?php echo esc_html( self::user_text( $row ) ); ?></span>
				<?php if ( '' !== (string) $row['user_role'] ) : ?>
					<span class="mbaio-al-role"><?php echo esc_html( Logger::role_name( (string) $row['user_role'] ) ); ?></span>
				<?php endif; ?>
			</td>
			<td><span class="mbaio-al-area mbaio-al-area--<?php echo esc_attr( $area ); ?>"><?php echo esc_html( $areas[ $area ] ?? $area ); ?></span></td>
			<td>
				<span class="mbaio-al-action<?php echo $bad ? ' mbaio-al-action--bad' : ''; ?>">
					<?php echo esc_html( self::action_label( $area, $action ) ); ?>
					<?php if ( (int) $row['hits'] > 1 ) : ?>
						<span class="mbaio-al-hits">
							<?php
							/* translators: %d: Anzahl */
							echo esc_html( sprintf( __( '%d×', 'mediabees-all-in-one' ), (int) $row['hits'] ) );
							?>
						</span>
					<?php endif; ?>
				</span>
				<?php $title = self::title_text( $row ); ?>
				<?php if ( '' !== $title ) : ?>
					<span class="mbaio-al-object">
						<?php if ( $link ) : ?>
							<a class="mbaio-link" href="<?php echo esc_url( $link ); ?>"><?php echo esc_html( $title ); ?></a>
						<?php else : ?>
							<?php echo esc_html( $title ); ?>
						<?php endif; ?>
					</span>
				<?php endif; ?>
				<?php if ( '' !== (string) $row['details'] ) : ?>
					<span class="mbaio-al-details"><?php echo esc_html( (string) $row['details'] ); ?></span>
				<?php endif; ?>
			</td>
			<td class="mbaio-al-ip"><?php echo esc_html( '' !== (string) $row['ip'] ? (string) $row['ip'] : '–' ); ?></td>
		</tr>
		<?php
	}

	/**
	 * Objektname als Text. Fehlanmeldungen mit unbekanntem Namen speichern keinen Namen.
	 *
	 * @param array<string, mixed> $row Eintrag.
	 */
	private static function title_text( array $row ): string {
		if ( 'login_failed' === $row['action'] && '' === (string) $row['title'] ) {
			return __( 'Unbekannter Benutzername', 'mediabees-all-in-one' );
		}
		return (string) $row['title'];
	}

	/**
	 * Benutzer als Text.
	 *
	 * @param array<string, mixed> $row Eintrag.
	 */
	private static function user_text( array $row ): string {
		if ( '' !== (string) $row['user_login'] ) {
			return (string) $row['user_login'];
		}
		if ( 'login_failed' === $row['action'] ) {
			return __( 'nicht angemeldet', 'mediabees-all-in-one' );
		}
		return __( 'System (automatisch)', 'mediabees-all-in-one' );
	}

	/**
	 * Link zum Objekt, falls es noch existiert.
	 *
	 * @param array<string, mixed> $row Eintrag.
	 */
	private static function object_link( array $row ): string {
		$id = (int) $row['object_id'];
		if ( in_array( $row['area'], array( 'content', 'media' ), true ) && $id > 0 && 'deleted' !== $row['action'] && get_post( $id ) && current_user_can( 'edit_post', $id ) ) {
			return (string) get_edit_post_link( $id, 'raw' );
		}
		if ( 'users' === $row['area'] && $id > 0 && 'user_deleted' !== $row['action'] && get_userdata( $id ) ) {
			return (string) get_edit_user_link( $id );
		}
		return '';
	}

	/**
	 * Gespeicherte Zeit (UTC) in Ortszeit.
	 *
	 * @param string $gmt    Datum.
	 * @param string $format Format.
	 */
	private static function local_time( string $gmt, string $format ): string {
		$time = strtotime( $gmt . ' UTC' );
		return false === $time ? $gmt : (string) wp_date( $format, $time );
	}

	/**
	 * Seitennavigation.
	 *
	 * @param int                   $total Gesamtzahl.
	 * @param int                   $page  Aktuelle Seite.
	 * @param array<string, string> $keep  Filter.
	 */
	private static function pagination( int $total, int $page, array $keep ): void {
		$pages = (int) ceil( $total / self::PER_PAGE );
		if ( $pages <= 1 ) {
			echo '<span></span>';
			return;
		}
		?>
		<nav class="mbaio-pagination" aria-label="<?php esc_attr_e( 'Seiten des Aktivitätsprotokolls', 'mediabees-all-in-one' ); ?>">
			<?php if ( $page > 1 ) : ?>
				<a class="mbaio-link" href="<?php echo esc_url( self::url( array_merge( $keep, array( 'paged' => $page - 1 ) ) ) ); ?>"><?php esc_html_e( '← Neuere', 'mediabees-all-in-one' ); ?></a>
			<?php endif; ?>
			<span>
				<?php
				/* translators: 1: Seite, 2: Seiten */
				echo esc_html( sprintf( __( 'Seite %1$d von %2$d', 'mediabees-all-in-one' ), $page, $pages ) );
				?>
			</span>
			<?php if ( $page < $pages ) : ?>
				<a class="mbaio-link" href="<?php echo esc_url( self::url( array_merge( $keep, array( 'paged' => $page + 1 ) ) ) ); ?>"><?php esc_html_e( 'Ältere →', 'mediabees-all-in-one' ); ?></a>
			<?php endif; ?>
		</nav>
		<?php
	}
}
