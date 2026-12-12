<?php
/**
 * Datenbank: Einstellungsseite mit Übersicht, Aufräumen und Optimieren (nur MediaBees).
 *
 * @package MediaBees\AIO
 */

namespace MediaBees\AIO\Modules\Database;

use MediaBees\AIO\Admin_Dashboard;
use MediaBees\AIO\Admin_Ui;
use MediaBees\AIO\Backup_Info;
use MediaBees\AIO\Plugin;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Seite „Datenbank“.
 */
final class Settings_Page {

	public const SLUG = 'mbaio-database';

	public const MEASURE_TRANSIENT = 'mbaio_db_measure';
	public const LAST_OPTION       = 'mbaio_db_last';

	private const GROUP           = 'mbaio_db_group';
	private const ACTION_CLEAN    = 'mbaio_db_clean';
	private const ACTION_OPTIMIZE = 'mbaio_db_optimize';
	private const ACTION_RECOUNT  = 'mbaio_db_recount';

	/**
	 * Hooks registrieren.
	 */
	public function register(): void {
		add_action( 'admin_menu', array( $this, 'add_page' ), 20 );
		add_action( 'admin_init', array( $this, 'register_setting' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue' ), 20 );
		add_action( 'admin_post_' . self::ACTION_CLEAN, array( $this, 'handle_clean' ) );
		add_action( 'admin_post_' . self::ACTION_OPTIMIZE, array( $this, 'handle_optimize' ) );
		add_action( 'admin_post_' . self::ACTION_RECOUNT, array( $this, 'handle_recount' ) );
		add_action( 'update_option_' . Database_Module::SETTINGS_OPTION, array( self::class, 'settings_changed' ) );
	}

	/**
	 * Unterseite.
	 */
	public function add_page(): void {
		add_submenu_page(
			Admin_Dashboard::HIDDEN_PARENT,
			__( 'Datenbank – MB All-In-One', 'mediabees-all-in-one' ),
			__( 'Datenbank', 'mediabees-all-in-one' ),
			Admin_Dashboard::CAPABILITY,
			self::SLUG,
			array( $this, 'render' )
		);
	}

	/**
	 * Einstellung registrieren.
	 */
	public function register_setting(): void {
		register_setting(
			self::GROUP,
			Database_Module::SETTINGS_OPTION,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( Database_Module::class, 'sanitize_settings' ),
				'show_in_rest'      => false,
			)
		);
	}

	/**
	 * Nach dem Speichern: Zahlen neu ermitteln, Termin anpassen.
	 */
	public static function settings_changed(): void {
		delete_transient( self::MEASURE_TRANSIENT );
		Cleaner::reset_cache();
		Database_Module::sync_schedule();
	}

	/**
	 * Skripte und Styles.
	 */
	public function enqueue(): void {
		$page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Nur Lesen.
		if ( self::SLUG !== $page ) {
			return;
		}
		wp_enqueue_script( 'mbaio-admin', MBAIO_URL . 'assets/admin/admin.js', array(), MBAIO_VERSION, true );
		wp_add_inline_style(
			'mbaio-admin',
			'.mbaio-db-stats{display:grid;grid-template-columns:repeat(auto-fit,minmax(min(100%,180px),1fr));gap:12px;margin:0 0 6px}'
			. '.mbaio-db-stat{margin:0;padding:12px 14px;border:1px solid var(--mbaio-border);border-radius:var(--mbaio-radius-sm);background:var(--mbaio-surface-2)}'
			. '.mbaio-db-stat strong{display:block;color:var(--mbaio-ink);font-size:24px;line-height:1.2;font-variant-numeric:tabular-nums}'
			. '.mbaio-db-stat span{color:var(--mbaio-muted);font-size:12px}'
			. '.mbaio-db-table td{vertical-align:middle}'
			. '.mbaio-db-table td:first-child strong{display:block;color:var(--mbaio-ink)}'
			. '.mbaio-db-table td:first-child small{display:block;margin-top:2px;color:var(--mbaio-muted)}'
			. '.mbaio-db-table form{margin:0}'
			. '.mbaio-db-table .is-zero{color:var(--mbaio-muted)}'
			. '.mbaio-db-bar{display:flex;flex-wrap:wrap;align-items:center;gap:10px 16px;margin:0 0 12px;padding:12px 14px;border:1px solid var(--mbaio-border);border-radius:var(--mbaio-radius-sm);background:var(--mbaio-surface-2)}'
			. '.mbaio-db-bar p{flex:1 1 280px;margin:0;color:var(--mbaio-muted)}'
			. '.mbaio-db-bar p.is-warn{color:var(--mbaio-accent)}'
			. '.mbaio-db-bar form{margin:0}'
			. '.mbaio-db-meta{margin:10px 0 0;color:var(--mbaio-muted)}'
			. '.mbaio-db-auto-note{margin:6px 0 0;color:var(--mbaio-muted);font-size:12px}'
			. '.mbaio-db-list summary{cursor:pointer;color:var(--mbaio-accent);font-weight:600}'
			. '.mbaio-db-list[open] summary{margin-bottom:10px}'
			. '.mbaio-wrap input.mbaio-input-small{width:110px;max-width:100%}'
		);
	}

	/**
	 * Nur MediaBees.
	 */
	private static function guard(): void {
		if ( ! current_user_can( Admin_Dashboard::CAPABILITY ) ) {
			wp_die( esc_html__( 'Du hast keine Berechtigung für diese Seite.', 'mediabees-all-in-one' ), 403 );
		}
	}

	/**
	 * Mit Meldung zurück.
	 *
	 * @param string $message Meldung.
	 * @param string $type    success, info oder error.
	 */
	private static function back( string $message, string $type = 'success' ): void {
		add_settings_error( 'mbaio_db', 'mbaio_db', esc_html( $message ), $type );
		set_transient( 'settings_errors', get_settings_errors(), 30 );
		wp_safe_redirect( add_query_arg( 'settings-updated', 'true', Admin_Dashboard::page_url( self::SLUG ) ) . '#mbaio-db-clean' );
		exit;
	}

	/**
	 * Ist das Modul eingeschaltet?
	 */
	private static function enabled(): bool {
		return Plugin::instance()->registry()->is_enabled( Database_Module::ID );
	}

	/**
	 * Anzahl und Größe aller Posten (10 Minuten zwischengespeichert).
	 *
	 * @param bool $fresh Neu zählen.
	 * @return array<string, array{n:int, bytes:int}>
	 */
	public static function measure_all( bool $fresh = false ): array {
		$cached = $fresh ? false : get_transient( self::MEASURE_TRANSIENT );
		if ( is_array( $cached ) && isset( $cached['items'] ) ) {
			return $cached['items'];
		}
		$items = array();
		foreach ( array_keys( Cleaner::items() ) as $key ) {
			$items[ $key ] = Cleaner::measure( $key );
		}
		set_transient(
			self::MEASURE_TRANSIENT,
			array(
				'items' => $items,
				'time'  => time(),
			),
			10 * MINUTE_IN_SECONDS
		);
		return $items;
	}

	/**
	 * Letztes Aufräumen merken.
	 *
	 * @param array<string, int> $done    Posten => entfernt.
	 * @param string             $trigger manual oder auto.
	 */
	public static function remember( array $done, string $trigger ): void {
		update_option(
			self::LAST_OPTION,
			array(
				'time'    => time(),
				'trigger' => 'auto' === $trigger ? 'auto' : 'manual',
				'removed' => (int) array_sum( $done ),
			),
			false
		);
		delete_transient( self::MEASURE_TRANSIENT );
	}

	/**
	 * Aufräumen (ein Posten oder alle).
	 */
	public function handle_clean(): void {
		self::guard();
		check_admin_referer( self::ACTION_CLEAN );
		if ( ! self::enabled() ) {
			self::back( __( 'Das Modul ist ausgeschaltet.', 'mediabees-all-in-one' ), 'error' );
		}
		$item  = isset( $_POST['item'] ) ? sanitize_key( wp_unslash( $_POST['item'] ) ) : '';
		$items = Cleaner::items();
		$keys  = 'all' === $item ? array_keys( $items ) : ( isset( $items[ $item ] ) ? array( $item ) : array() );
		if ( ! $keys ) {
			self::back( __( 'Unbekannter Eintrag.', 'mediabees-all-in-one' ), 'error' );
		}
		$end  = microtime( true ) + Cleaner::BUDGET * 2;
		$done = array();
		$left = false;
		foreach ( $keys as $key ) {
			$budget = $end - microtime( true );
			if ( $budget <= 0.5 ) {
				$left = true;
				break;
			}
			$result       = Cleaner::clean( $key, min( Cleaner::BUDGET, $budget ) );
			$done[ $key ] = $result['removed'];
			$left         = $left || $result['left'];
		}
		self::remember( $done, 'manual' );
		$sum = (int) array_sum( $done );
		/* translators: %s: Anzahl */
		$message = $sum ? sprintf( _n( '%s Eintrag aufgeräumt.', '%s Einträge aufgeräumt.', $sum, 'mediabees-all-in-one' ), number_format_i18n( $sum ) ) : __( 'Es gab nichts aufzuräumen.', 'mediabees-all-in-one' );
		if ( $left ) {
			$message .= ' ' . __( 'Es ist noch etwas übrig – bitte noch einmal ausführen (große Mengen werden in Etappen aufgeräumt).', 'mediabees-all-in-one' );
		}
		self::back( $message, $left ? 'info' : 'success' );
	}

	/**
	 * Tabellen optimieren.
	 */
	public function handle_optimize(): void {
		self::guard();
		check_admin_referer( self::ACTION_OPTIMIZE );
		if ( ! self::enabled() ) {
			self::back( __( 'Das Modul ist ausgeschaltet.', 'mediabees-all-in-one' ), 'error' );
		}
		$result = Overview::optimize();
		self::back(
			sprintf(
				/* translators: 1: Anzahl Tabellen, 2: Größe */
				_n( '%1$s Tabelle optimiert, %2$s frei geworden.', '%1$s Tabellen optimiert, %2$s frei geworden.', $result['tables'], 'mediabees-all-in-one' ),
				number_format_i18n( $result['tables'] ),
				size_format( $result['freed'], 1 ) ? size_format( $result['freed'], 1 ) : '0 B'
			)
		);
	}

	/**
	 * Neu zählen.
	 */
	public function handle_recount(): void {
		self::guard();
		check_admin_referer( self::ACTION_RECOUNT );
		delete_transient( self::MEASURE_TRANSIENT );
		self::back( __( 'Die Zahlen wurden neu ermittelt.', 'mediabees-all-in-one' ), 'info' );
	}

	/**
	 * Formular mit einem Knopf.
	 *
	 * @param string               $action  Aktion.
	 * @param string               $label   Beschriftung.
	 * @param string               $class   Klassen.
	 * @param array<string, string> $fields  Felder.
	 * @param string               $confirm Rückfrage.
	 * @param string               $aria    Zusätzliche Beschriftung für Screenreader.
	 */
	private static function button( string $action, string $label, string $class, array $fields = array(), string $confirm = '', string $aria = '' ): void {
		?>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>"<?php echo '' !== $confirm ? ' data-mbaio-confirm="' . esc_attr( $confirm ) . '"' : ''; ?>>
			<input type="hidden" name="action" value="<?php echo esc_attr( $action ); ?>" />
			<?php foreach ( $fields as $name => $value ) : ?>
				<input type="hidden" name="<?php echo esc_attr( $name ); ?>" value="<?php echo esc_attr( $value ); ?>" />
			<?php endforeach; ?>
			<?php wp_nonce_field( $action ); ?>
			<button type="submit" class="button <?php echo esc_attr( $class ); ?>"><?php echo esc_html( $label ); ?><?php echo '' !== $aria ? '<span class="screen-reader-text"> ' . esc_html( $aria ) . '</span>' : ''; ?></button>
		</form>
		<?php
	}

	/**
	 * Seite ausgeben.
	 */
	public function render(): void {
		self::guard();
		$settings = Database_Module::settings();
		$option   = Database_Module::SETTINGS_OPTION;
		$enabled  = self::enabled();
		$measured = self::measure_all();
		$items    = Cleaner::items();
		$total_n  = (int) array_sum( array_column( $measured, 'n' ) );
		$total_b  = (int) array_sum( array_column( $measured, 'bytes' ) );
		$autoload = Overview::autoload( 10 );
		$sqlite   = Overview::is_sqlite();
		$tables   = Overview::tables();

		Admin_Ui::page_start(
			__( 'Datenbank', 'mediabees-all-in-one' ),
			__( 'Räumt die Datenbank auf und hält sie klein: alte Revisionen, Papierkorb, Spam, abgelaufene Zwischenspeicher und verwaiste Daten. Angefasst werden nur Tabellen von WordPress selbst – nie die anderer Plugins.', 'mediabees-all-in-one' )
		);

		Admin_Ui::card_start( 'mbaio-db-overview', __( 'Übersicht', 'mediabees-all-in-one' ) );
		?>
		<div class="mbaio-db-stats">
			<p class="mbaio-db-stat"><strong><?php echo esc_html( size_format( Overview::size(), 1 ) ); ?></strong><span><?php esc_html_e( 'Größe der Datenbank', 'mediabees-all-in-one' ); ?></span></p>
			<p class="mbaio-db-stat"><strong><?php echo esc_html( number_format_i18n( $total_n ) ); ?></strong><span><?php echo esc_html( sprintf( /* translators: %s: Größe */ __( 'Einträge aufräumbar · etwa %s', 'mediabees-all-in-one' ), size_format( $total_b, 1 ) ? size_format( $total_b, 1 ) : '0 B' ) ); ?></span></p>
			<p class="mbaio-db-stat"><strong><?php echo esc_html( size_format( $autoload['bytes'], 1 ) ); ?></strong><span><?php echo esc_html( sprintf( /* translators: %s: Anzahl */ __( 'bei jedem Aufruf geladen (%s Optionen)', 'mediabees-all-in-one' ), number_format_i18n( $autoload['count'] ) ) ); ?></span></p>
		</div>
		<?php if ( $autoload['bytes'] > 800 * KB_IN_BYTES ) : ?>
			<?php Admin_Ui::notice( 'warning', __( 'Bei jedem Seitenaufruf werden mehr als 800 KB Optionen geladen. Das bremst die Website. Unten unter „Weitere Informationen“ stehen die größten – meist stammen sie von Plugins.', 'mediabees-all-in-one' ) ); ?>
		<?php endif; ?>
		<?php
		Admin_Ui::card_end();
		?>

		<?php Admin_Ui::form_open(); ?>
			<?php settings_fields( self::GROUP ); ?>
			<?php Admin_Ui::card_start( 'mbaio-db-settings', __( 'Einstellungen', 'mediabees-all-in-one' ) ); ?>
				<?php
				Admin_Ui::toggle(
					array(
						'id'          => 'mbaio-db-limit',
						'name'        => $option . '[limit]',
						'label'       => __( 'Revisionen begrenzen', 'mediabees-all-in-one' ),
						'description' => __( 'WordPress und Elementor speichern bei jedem Speichern eine neue Fassung. Mit der Begrenzung behält WordPress pro Seite nur die eingestellte Zahl – ältere werden beim nächsten Speichern der Seite automatisch entfernt.', 'mediabees-all-in-one' ) . ( defined( 'WP_POST_REVISIONS' ) && true !== WP_POST_REVISIONS ? ' ' . sprintf( /* translators: %s: Wert */ __( 'Hinweis: In der wp-config.php ist WP_POST_REVISIONS = %s gesetzt; diese Einstellung hat Vorrang davor.', 'mediabees-all-in-one' ), var_export( WP_POST_REVISIONS, true ) ) : '' ), // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_var_export -- Anzeige des Werts.
						'checked'     => $settings['limit'],
					)
				);
				Admin_Ui::text_field(
					array(
						'id'          => 'mbaio-db-revisions',
						'name'        => $option . '[revisions]',
						'type'        => 'number',
						'label'       => __( 'Revisionen pro Seite', 'mediabees-all-in-one' ),
						'description' => sprintf( /* translators: 1: Minimum, 2: Maximum, 3: Standard */ __( 'Zwischen %1$d und %2$d (Standard %3$d). Gilt für die Begrenzung und für „Alte Revisionen“ beim Aufräumen. 0 = keine Revisionen.', 'mediabees-all-in-one' ), Database_Module::REVISIONS[0], Database_Module::REVISIONS[1], Database_Module::REVISIONS[2] ),
						'value'       => (string) $settings['revisions'],
						'class'       => 'mbaio-input-small',
						'attrs'       => array(
							'min'  => (string) Database_Module::REVISIONS[0],
							'max'  => (string) Database_Module::REVISIONS[1],
							'step' => '1',
						),
					)
				);
				Admin_Ui::toggle(
					array(
						'id'          => 'mbaio-db-auto',
						'name'        => $option . '[auto]',
						'label'       => __( 'Einmal pro Woche automatisch aufräumen', 'mediabees-all-in-one' ),
						'description' => __( 'Nachts im Hintergrund – alles außer den beiden Papierkörben (die leert WordPress nach 30 Tagen selbst) und dem Optimieren der Tabellen.', 'mediabees-all-in-one' ),
						'checked'     => $settings['auto'],
					)
				);
				?>
			<?php Admin_Ui::card_end(); ?>
		</form>

		<?php Admin_Ui::card_start( 'mbaio-db-clean', __( 'Aufräumen', 'mediabees-all-in-one' ) ); ?>
			<?php if ( $enabled ) : ?>
				<?php $hint = Backup_Info::hint( __( 'Gelöschte Einträge', 'mediabees-all-in-one' ) ); ?>
				<div class="mbaio-db-bar">
					<p class="<?php echo $hint['warn'] ? 'is-warn' : ''; ?>"><?php echo esc_html( $hint['text'] ); ?></p>
					<?php
					if ( $total_n ) {
						self::button( self::ACTION_CLEAN, __( 'Alles aufräumen', 'mediabees-all-in-one' ), 'button-primary mbaio-button', array( 'item' => 'all' ), __( 'Alle aufgelisteten Einträge endgültig löschen – auch den Papierkorb? Das lässt sich nicht rückgängig machen.', 'mediabees-all-in-one' ) );
					}
					?>
				</div>
			<?php endif; ?>
			<div class="mbaio-table-wrap">
				<table class="mbaio-table mbaio-db-table">
					<caption class="screen-reader-text"><?php esc_html_e( 'Aufräumbare Einträge', 'mediabees-all-in-one' ); ?></caption>
					<thead><tr>
						<th scope="col"><?php esc_html_e( 'Was', 'mediabees-all-in-one' ); ?></th>
						<th scope="col" class="mbaio-table__num"><?php esc_html_e( 'Anzahl', 'mediabees-all-in-one' ); ?></th>
						<th scope="col" class="mbaio-table__num"><?php esc_html_e( 'Größe ca.', 'mediabees-all-in-one' ); ?></th>
						<th scope="col"><span class="screen-reader-text"><?php esc_html_e( 'Aktion', 'mediabees-all-in-one' ); ?></span></th>
					</tr></thead>
					<tbody>
						<?php foreach ( $items as $key => $item ) : ?>
							<?php $m = $measured[ $key ] ?? array( 'n' => 0, 'bytes' => 0 ); ?>
							<tr id="<?php echo esc_attr( 'mbaio-db-item-' . $key ); ?>">
								<td><strong><?php echo esc_html( $item[0] ); ?></strong><small><?php echo esc_html( $item[1] ); ?></small></td>
								<td class="mbaio-table__num<?php echo $m['n'] ? '' : ' is-zero'; ?>"><?php echo esc_html( number_format_i18n( $m['n'] ) ); ?></td>
								<td class="mbaio-table__num<?php echo $m['n'] ? '' : ' is-zero'; ?>"><?php echo esc_html( $m['bytes'] ? size_format( $m['bytes'], 1 ) : '–' ); ?></td>
								<td>
									<?php
									if ( $enabled && $m['n'] ) {
										self::button( self::ACTION_CLEAN, __( 'Aufräumen', 'mediabees-all-in-one' ), 'mbaio-button-ghost', array( 'item' => $key ), in_array( $key, array( 'trash_posts', 'trash_comments' ), true ) ? __( 'Den Papierkorb endgültig leeren? Das lässt sich nicht rückgängig machen.', 'mediabees-all-in-one' ) : '', $item[0] );
									}
									?>
								</td>
							</tr>
						<?php endforeach; ?>
					</tbody>
				</table>
			</div>
			<p class="mbaio-db-meta">
				<?php
				$cached = get_transient( self::MEASURE_TRANSIENT );
				$parts  = array();
				if ( is_array( $cached ) && ! empty( $cached['time'] ) ) {
					/* translators: %s: Uhrzeit */
					$parts[] = sprintf( __( 'Gezählt um %s Uhr', 'mediabees-all-in-one' ), wp_date( 'H:i', (int) $cached['time'] ) );
				}
				$last = get_option( self::LAST_OPTION, array() );
				if ( is_array( $last ) && ! empty( $last['time'] ) ) {
					$parts[] = sprintf(
						/* translators: 1: Datum, 2: Anzahl, 3: automatisch/von Hand */
						__( 'Zuletzt aufgeräumt: %1$s (%2$s Einträge, %3$s)', 'mediabees-all-in-one' ),
						wp_date( get_option( 'date_format' ) . ', ' . get_option( 'time_format' ), (int) $last['time'] ),
						number_format_i18n( (int) ( $last['removed'] ?? 0 ) ),
						'auto' === ( $last['trigger'] ?? '' ) ? __( 'automatisch', 'mediabees-all-in-one' ) : __( 'von Hand', 'mediabees-all-in-one' )
					);
				}
				$next = wp_next_scheduled( Database_Module::CRON_WEEKLY );
				if ( $next && $settings['auto'] ) {
					/* translators: %s: Datum */
					$parts[] = sprintf( __( 'Nächstes automatisches Aufräumen: %s', 'mediabees-all-in-one' ), wp_date( get_option( 'date_format' ) . ', ' . get_option( 'time_format' ), (int) $next ) );
				}
				echo esc_html( implode( ' · ', $parts ) );
				?>
			</p>
			<div class="mbaio-st-export" style="margin-top:10px">
				<?php self::button( self::ACTION_RECOUNT, __( 'Neu zählen', 'mediabees-all-in-one' ), 'mbaio-button-ghost' ); ?>
			</div>
		<?php Admin_Ui::card_end(); ?>

		<?php if ( ! $sqlite ) : ?>
			<?php $opt = Overview::optimizable(); ?>
			<?php Admin_Ui::card_start( 'mbaio-db-optimize', __( 'Tabellen optimieren', 'mediabees-all-in-one' ), __( 'Nach dem Löschen bleibt in den Tabellen ungenutzter Platz zurück. Optimieren gibt ihn frei und ordnet die Tabellen neu. Bei großen Tabellen kann das einen Moment dauern; währenddessen ist die Tabelle kurz gesperrt.', 'mediabees-all-in-one' ) ); ?>
				<p class="mbaio-card__desc">
					<?php
					echo esc_html(
						$opt['tables']
							/* translators: 1: Anzahl Tabellen, 2: Größe */
							? sprintf( _n( '%1$s Tabelle mit zusammen %2$s ungenutztem Platz.', '%1$s Tabellen mit zusammen %2$s ungenutztem Platz.', $opt['tables'], 'mediabees-all-in-one' ), number_format_i18n( $opt['tables'] ), size_format( $opt['free'], 1 ) )
							: __( 'Kein ungenutzter Platz – Optimieren ist nicht nötig.', 'mediabees-all-in-one' )
					);
					?>
				</p>
				<?php if ( $enabled && $opt['tables'] ) : ?>
					<div class="mbaio-st-export" style="margin-top:10px">
						<?php self::button( self::ACTION_OPTIMIZE, __( 'Jetzt optimieren', 'mediabees-all-in-one' ), 'mbaio-button-ghost' ); ?>
					</div>
				<?php endif; ?>
			<?php Admin_Ui::card_end(); ?>
		<?php endif; ?>

		<?php Admin_Ui::card_start( 'mbaio-db-info', __( 'Weitere Informationen', 'mediabees-all-in-one' ), __( 'Nur zur Ansicht – hier wird nichts gelöscht.', 'mediabees-all-in-one' ) ); ?>
			<details class="mbaio-db-list">
				<summary><?php esc_html_e( 'Größte bei jedem Aufruf geladene Optionen', 'mediabees-all-in-one' ); ?></summary>
				<div class="mbaio-table-wrap">
					<table class="mbaio-table">
						<thead><tr><th scope="col"><?php esc_html_e( 'Option', 'mediabees-all-in-one' ); ?></th><th scope="col" class="mbaio-table__num"><?php esc_html_e( 'Größe', 'mediabees-all-in-one' ); ?></th></tr></thead>
						<tbody>
							<?php foreach ( $autoload['top'] as $row ) : ?>
								<tr><td><code><?php echo esc_html( $row['name'] ); ?></code></td><td class="mbaio-table__num"><?php echo esc_html( size_format( $row['bytes'], 1 ) ? size_format( $row['bytes'], 1 ) : '0 B' ); ?></td></tr>
							<?php endforeach; ?>
						</tbody>
					</table>
				</div>
			</details>
			<?php $other = array_values( array_filter( $tables, static fn( $t ) => 'other' === $t['origin'] ) ); ?>
			<?php if ( $other ) : ?>
				<details class="mbaio-db-list" style="margin-top:12px">
					<summary><?php echo esc_html( sprintf( /* translators: %s: Anzahl */ _n( '%s Tabelle anderer Plugins', '%s Tabellen anderer Plugins', count( $other ), 'mediabees-all-in-one' ), number_format_i18n( count( $other ) ) ) ); ?></summary>
					<p class="mbaio-card__desc"><?php esc_html_e( 'Stammt eine Tabelle von einem Plugin, das nicht mehr installiert ist, kann sie per phpMyAdmin oder vom Hoster entfernt werden – vorher unbedingt ein Backup erstellen.', 'mediabees-all-in-one' ); ?></p>
					<div class="mbaio-table-wrap">
						<table class="mbaio-table">
							<thead><tr><th scope="col"><?php esc_html_e( 'Tabelle', 'mediabees-all-in-one' ); ?></th><th scope="col" class="mbaio-table__num"><?php esc_html_e( 'Zeilen', 'mediabees-all-in-one' ); ?></th><th scope="col" class="mbaio-table__num"><?php esc_html_e( 'Größe', 'mediabees-all-in-one' ); ?></th></tr></thead>
							<tbody>
								<?php foreach ( $other as $row ) : ?>
									<tr><td><code><?php echo esc_html( $row['name'] ); ?></code></td><td class="mbaio-table__num"><?php echo esc_html( number_format_i18n( $row['rows'] ) ); ?></td><td class="mbaio-table__num"><?php echo esc_html( size_format( $row['bytes'], 1 ) ); ?></td></tr>
								<?php endforeach; ?>
							</tbody>
						</table>
					</div>
				</details>
			<?php endif; ?>
		<?php Admin_Ui::card_end(); ?>

		<?php Admin_Ui::card_start( 'mbaio-db-help', __( 'So funktioniert’s', 'mediabees-all-in-one' ) ); ?>
			<ul class="mbaio-lc-help" style="margin:8px 0 0 1.2em;padding:0;list-style:disc">
				<li><?php esc_html_e( 'Jeder Eintrag lässt sich einzeln aufräumen oder alles auf einmal. Gelöscht wird endgültig – vorher ein Backup erstellen.', 'mediabees-all-in-one' ); ?></li>
				<li><?php esc_html_e( 'Bei „Alte Revisionen“ bleiben pro Seite die neuesten (eingestellte Zahl) und automatische Zwischenspeicherungen erhalten. Elementor-Revisionen sind normale WordPress-Revisionen und werden genauso behandelt.', 'mediabees-all-in-one' ); ?></li>
				<li><?php esc_html_e( 'Sehr große Mengen werden in Etappen aufgeräumt – dann erscheint ein Hinweis, den Knopf noch einmal zu drücken.', 'mediabees-all-in-one' ); ?></li>
				<li><?php esc_html_e( 'Tabellen anderer Plugins und Einstellungen gelöschter Plugins werden nur angezeigt, nie gelöscht.', 'mediabees-all-in-one' ); ?></li>
			</ul>
		<?php Admin_Ui::card_end(); ?>
		<?php
		Admin_Ui::page_end();
	}
}
