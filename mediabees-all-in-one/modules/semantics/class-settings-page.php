<?php
/**
 * Semantik: Seite mit Ergebnis, Gliederung je Seite und Einstellungen.
 *
 * @package MediaBees\AIO
 */

namespace MediaBees\AIO\Modules\Semantics;

use MediaBees\AIO\Admin_Dashboard;
use MediaBees\AIO\Admin_Ui;
use MediaBees\AIO\Modules\Link_Checker\Settings_Page as Lc_Page;
use MediaBees\AIO\Plugin;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Seite.
 */
final class Settings_Page {

	public const SLUG = 'mbaio-semantics';

	private const ACTION_START  = 'mbaio_sem_start';
	private const ACTION_STEP   = 'mbaio_sem_step';
	private const ACTION_IGNORE = 'mbaio_sem_ignore';
	private const GROUP         = 'mbaio_sem_group';

	/**
	 * Höchstzahl Seiten je Liste.
	 */
	private const LIMIT = 200;

	/**
	 * Hooks.
	 */
	public function register(): void {
		add_action( 'admin_menu', array( $this, 'add_page' ), 20 );
		add_action( 'admin_init', array( $this, 'register_setting' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue' ), 20 );
		add_action( 'admin_post_' . self::ACTION_START, array( $this, 'handle_start' ) );
		add_action( 'admin_post_' . self::ACTION_IGNORE, array( $this, 'handle_ignore' ) );
		add_action( 'wp_ajax_' . self::ACTION_START, array( $this, 'ajax_start' ) );
		add_action( 'wp_ajax_' . self::ACTION_STEP, array( $this, 'ajax_step' ) );
	}

	/**
	 * Adresse der Seite.
	 *
	 * @param string $anchor Sprungmarke.
	 */
	public static function url( string $anchor = '' ): string {
		return Admin_Dashboard::page_url( self::SLUG ) . ( '' !== $anchor ? '#' . $anchor : '' );
	}

	/**
	 * Unterseite.
	 */
	public function add_page(): void {
		add_submenu_page(
			Admin_Dashboard::HIDDEN_PARENT,
			__( 'Semantik – MB All-In-One', 'mediabees-all-in-one' ),
			__( 'Semantik', 'mediabees-all-in-one' ),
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
			Semantics_Module::SETTINGS_OPTION,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( Semantics_Module::class, 'sanitize_settings' ),
				'show_in_rest'      => false,
			)
		);
	}

	/**
	 * Skript und Styles (Fortschritt wie bei der Link-Prüfung).
	 */
	public function enqueue(): void {
		$page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Nur Lesen.
		if ( self::SLUG !== $page ) {
			return;
		}
		wp_enqueue_script( 'mbaio-semantics', MBAIO_URL . 'modules/link-checker/assets/link-checker-admin.js', array(), MBAIO_VERSION, true );
		wp_add_inline_script(
			'mbaio-semantics',
			'window.mbaioLc = ' . wp_json_encode(
				array(
					'ajaxUrl' => admin_url( 'admin-ajax.php' ),
					'start'   => self::ACTION_START,
					'step'    => self::ACTION_STEP,
					'nonce'   => wp_create_nonce( self::ACTION_START ),
					'busy'    => __( 'Prüfung läuft …', 'mediabees-all-in-one' ),
					'done'    => __( 'Prüfung abgeschlossen – Ergebnis wird geladen …', 'mediabees-all-in-one' ),
					'failed'  => __( 'Die Prüfung wurde unterbrochen. Sie läuft im Hintergrund weiter; die Seite später neu laden.', 'mediabees-all-in-one' ),
				)
			) . ';',
			'before'
		);
		wp_add_inline_style(
			'mbaio-admin',
			Lc_Page::styles()
			. '.mbaio-sem-page{padding:16px 0;border-top:1px solid var(--mbaio-border)}.mbaio-sem-page:first-of-type{border-top:0;padding-top:4px}'
			. '.mbaio-sem-page__head{display:flex;flex-wrap:wrap;align-items:baseline;gap:4px 14px;margin:0 0 8px}'
			. '.mbaio-sem-page__title{margin:0;color:var(--mbaio-ink);font-size:15px;font-weight:600}'
			. '.mbaio-sem-page__type{color:var(--mbaio-muted);font-size:12px}'
			. '.mbaio-sem-page__links a{margin-right:12px;font-size:12px}'
			. '.mbaio-sem-issues{margin:0 0 8px;padding:0;list-style:none}'
			. '.mbaio-sem-issues li{display:flex;align-items:flex-start;gap:10px;margin:0 0 6px;color:var(--mbaio-text)}'
			. '.mbaio-sem-issues li > span:nth-child(2){flex:1;min-width:0}'
			. '.mbaio-sem-issues form{margin:0;flex:none}'
			. '.mbaio-sem-issues .mbaio-badge{flex:none}'
			. '.mbaio-sem-outline-wrap summary{cursor:pointer;color:var(--mbaio-accent);font-size:12px}'
			. '.mbaio-sem-outline{margin:8px 0 0;padding:10px 12px;list-style:none;border:1px solid var(--mbaio-border);border-radius:var(--mbaio-radius-sm);background:var(--mbaio-bg)}'
			. '.mbaio-sem-outline li{margin:0;padding:3px 0 3px calc((var(--lvl) - 1) * 18px);color:var(--mbaio-text);font-size:13px;line-height:1.45}'
			. '.mbaio-sem-outline li.is-global{opacity:.6}'
			. '.mbaio-sem-outline li.is-error .mbaio-sem-tag{background:rgba(255,138,138,.18);color:var(--mbaio-danger);border-color:rgba(255,138,138,.55)}'
			. '.mbaio-sem-outline li.is-hint .mbaio-sem-tag{background:var(--mbaio-accent-soft);color:var(--mbaio-accent);border-color:var(--mbaio-accent-line)}'
			. '.mbaio-sem-tag{display:inline-block;min-width:26px;margin-right:6px;padding:0 5px;border:1px solid var(--mbaio-border-strong);border-radius:6px;color:var(--mbaio-muted);font-size:11px;font-weight:700;text-align:center}'
			. '.mbaio-sem-origin{margin-left:6px;color:var(--mbaio-muted);font-size:11px}'
			. '.mbaio-sem-empty{color:var(--mbaio-muted);font-style:italic}'
			. '.mbaio-sem-list{margin:0;padding:0;list-style:none}.mbaio-sem-list li{margin:0 0 6px}'
			. '.mbaio-sem-ok summary{cursor:pointer;color:var(--mbaio-accent)}'
			. '.mbaio-badge--hint{color:var(--mbaio-info)}.mbaio-badge--bad{color:var(--mbaio-danger)}'
		);
	}

	/**
	 * Rechte prüfen.
	 */
	private static function guard(): void {
		if ( ! current_user_can( Admin_Dashboard::CAPABILITY ) ) {
			wp_die( esc_html__( 'Du hast keine Berechtigung für diese Seite.', 'mediabees-all-in-one' ), 403 );
		}
	}

	/**
	 * Zurück mit Meldung.
	 *
	 * @param string $message Meldung.
	 * @param string $type    Art.
	 * @param string $anchor  Sprungmarke.
	 */
	private static function back( string $message, string $type = 'success', string $anchor = '' ): void {
		add_settings_error( 'mbaio_sem', 'mbaio_sem', esc_html( $message ), $type );
		set_transient( 'settings_errors', get_settings_errors(), 30 );
		wp_safe_redirect( add_query_arg( 'settings-updated', 'true', Admin_Dashboard::page_url( self::SLUG ) ) . ( '' !== $anchor ? '#' . $anchor : '' ) );
		exit;
	}

	/**
	 * Ohne JavaScript: Prüfung im Hintergrund starten.
	 */
	public function handle_start(): void {
		self::guard();
		check_admin_referer( self::ACTION_START );
		$result = Scanner::start( 'manual' );
		if ( is_wp_error( $result ) ) {
			self::back( $result->get_error_message(), 'error' );
		}
		Scanner::schedule_step( 1 );
		self::back( __( 'Die Prüfung läuft im Hintergrund. Lade die Seite in ein paar Minuten neu.', 'mediabees-all-in-one' ), 'info' );
	}

	/**
	 * AJAX: starten.
	 */
	public function ajax_start(): void {
		if ( ! current_user_can( Admin_Dashboard::CAPABILITY ) || ! check_ajax_referer( self::ACTION_START, 'nonce', false ) ) {
			wp_send_json_error( array( 'message' => __( 'Keine Berechtigung.', 'mediabees-all-in-one' ) ), 403 );
		}
		$result = Scanner::start( 'manual' );
		if ( is_wp_error( $result ) ) {
			wp_send_json_error( array( 'message' => $result->get_error_message() ) );
		}
		wp_send_json_success( Scanner::progress() );
	}

	/**
	 * AJAX: weiterprüfen.
	 */
	public function ajax_step(): void {
		if ( ! current_user_can( Admin_Dashboard::CAPABILITY ) || ! check_ajax_referer( self::ACTION_START, 'nonce', false ) ) {
			wp_send_json_error( array( 'message' => __( 'Keine Berechtigung.', 'mediabees-all-in-one' ) ), 403 );
		}
		wp_send_json_success( Scanner::step( 6.0 ) );
	}

	/**
	 * Fund aus- oder einblenden.
	 */
	public function handle_ignore(): void {
		self::guard();
		$hash = isset( $_POST['hash'] ) ? sanitize_key( wp_unslash( $_POST['hash'] ) ) : '';
		check_admin_referer( self::ACTION_IGNORE . '_' . $hash );
		if ( ! preg_match( '/^[a-f0-9]{32}$/', $hash ) ) {
			self::back( __( 'Unbekannter Fund.', 'mediabees-all-in-one' ), 'error' );
		}
		$undo  = ! empty( $_POST['undo'] );
		$found = self::find_issue( $hash );
		$label = null !== $found ? $found['label'] : (string) ( Store::ignored()[ $hash ] ?? '' );
		if ( '' === $label ) {
			self::back( __( 'Unbekannter Fund.', 'mediabees-all-in-one' ), 'error' );
		}
		if ( ! Store::set_ignored( $hash, $label, ! $undo ) ) {
			/* translators: %d: Höchstzahl */
			self::back( sprintf( __( 'Es können höchstens %d Funde ausgeblendet werden.', 'mediabees-all-in-one' ), Store::MAX_IGNORED ), 'error' );
		}
		$summary = Store::summary();
		if ( $summary['scan'] > 0 ) {
			Scanner::analyze( $summary['scan'] );
		}
		self::back( $undo ? __( 'Der Fund wird wieder angezeigt.', 'mediabees-all-in-one' ) : __( 'Der Fund wird ausgeblendet und nicht mehr gezählt.', 'mediabees-all-in-one' ), 'success', $undo ? '' : 'mbaio-sem-ignored' );
	}

	/**
	 * Fund zu einer Kennung suchen.
	 *
	 * @param string $hash Kennung.
	 * @return array{label:string}|null
	 */
	private static function find_issue( string $hash ): ?array {
		$summary = Store::summary();
		foreach ( (array) ( $summary['global']['issues'] ?? array() ) as $issue ) {
			if ( Analyzer::hash( 0, $issue ) === $hash ) {
				return array( 'label' => __( 'Header/Footer', 'mediabees-all-in-one' ) . ': ' . $issue['msg'] );
			}
		}
		foreach ( Store::pages_of( $summary['scan'] ) as $id ) {
			$data = Store::page( $id );
			foreach ( null !== $data ? $data['i'] : array() as $issue ) {
				if ( Analyzer::hash( $id, $issue ) === $hash ) {
					return array( 'label' => wp_strip_all_tags( get_the_title( $id ) ) . ': ' . $issue['msg'] );
				}
			}
		}
		return null;
	}

	/**
	 * Seite ausgeben.
	 */
	public function render(): void {
		self::guard();
		$settings = Semantics_Module::settings();
		$summary  = Store::summary();
		$progress = Scanner::progress();
		$enabled  = Plugin::instance()->registry()->is_enabled( Semantics_Module::ID );
		$option   = Semantics_Module::SETTINGS_OPTION;

		Admin_Ui::page_start(
			__( 'Semantik', 'mediabees-all-in-one' ),
			__( 'Prüft die Überschriften (H1–H6) jeder Seite so, wie Besucher und Google sie sehen – inklusive Header, Footer und dem Seitentitel des Themes. Jede Seite sollte genau eine H1 haben, und die Ebenen sollten ohne Sprünge aufeinander folgen. Die Schriftgröße spielt dabei keine Rolle; die lässt sich in Elementor für jede Ebene frei einstellen.', 'mediabees-all-in-one' )
		);

		Admin_Ui::card_start( 'mbaio-sem-overview', __( 'Ergebnis', 'mediabees-all-in-one' ) );
		$this->render_status( $summary, $progress, $enabled, $settings );
		Admin_Ui::card_end();
		?>
		<?php Admin_Ui::form_open(); ?>
			<?php settings_fields( self::GROUP ); ?>
			<?php Admin_Ui::card_start( 'mbaio-sem-settings', __( 'Einstellungen', 'mediabees-all-in-one' ) ); ?>
				<?php
				Admin_Ui::toggle(
					array(
						'id'          => 'mbaio-sem-auto',
						'name'        => $option . '[auto]',
						'label'       => __( 'Einmal pro Woche automatisch prüfen', 'mediabees-all-in-one' ),
						'description' => __( 'Nachts im Hintergrund, Seite für Seite.', 'mediabees-all-in-one' ),
						'checked'     => $settings['auto'],
					)
				);
				Admin_Ui::toggle(
					array(
						'id'          => 'mbaio-sem-posts',
						'name'        => $option . '[posts]',
						'label'       => __( 'Auch Beiträge prüfen', 'mediabees-all-in-one' ),
						'description' => __( 'Seiten werden immer geprüft. Beiträge nutzen meist dieselbe Vorlage – bei vielen Beiträgen dauert die Prüfung entsprechend länger.', 'mediabees-all-in-one' ),
						'checked'     => $settings['posts'],
					)
				);
				?>
			<?php Admin_Ui::card_end(); ?>
		</form>
		<?php
		if ( $summary['scan'] > 0 && $summary['finished'] ) {
			$this->render_results( $summary );
		}

		Admin_Ui::card_start( 'mbaio-sem-help', __( 'So funktioniert’s', 'mediabees-all-in-one' ) );
		?>
		<ul class="mbaio-lc-help">
			<li><?php esc_html_e( 'Jede veröffentlichte Seite wird wie von einem Besucher ohne Anmeldung abgerufen. Popups und versteckte Bereiche zählen nicht mit.', 'mediabees-all-in-one' ); ?></li>
			<li><?php esc_html_e( 'Fehler: keine H1, mehr als eine H1, leere Überschriften. Hinweise: übersprungene Ebenen (z. B. H2 → H4), H1 nicht am Anfang, gleiche H1 auf mehreren Seiten, sehr lange Überschriften, Haupt-Keyword aus dem SEO-Modul fehlt in der H1.', 'mediabees-all-in-one' ); ?></li>
			<li><?php esc_html_e( 'Überschriften aus Header und Footer stehen auf jeder Seite. Ihre Funde werden deshalb nur einmal gemeldet, unter „Header & Footer“.', 'mediabees-all-in-one' ); ?></li>
			<li><?php esc_html_e( 'Häufigste Ursache für zwei H1 mit Elementor und Hello: Der Theme-Seitentitel ist sichtbar und die Seite hat zusätzlich eine eigene H1. Den Titel in den Seiteneinstellungen von Elementor ausblenden.', 'mediabees-all-in-one' ); ?></li>
			<li><?php esc_html_e( 'Ist ein Fund gewollt, lässt er sich mit „Ausblenden“ aus der Zählung nehmen.', 'mediabees-all-in-one' ); ?></li>
		</ul>
		<?php
		Admin_Ui::card_end();
		Admin_Ui::page_end();
	}

	/**
	 * Status mit „Jetzt prüfen“ (gleiche Bausteine wie die Link-Prüfung).
	 *
	 * @param array<string, mixed> $summary  Ergebnis.
	 * @param array<string, mixed> $progress Fortschritt.
	 * @param bool                 $enabled  Modul an?
	 * @param array<string, bool>  $settings Einstellungen.
	 */
	private function render_status( array $summary, array $progress, bool $enabled, array $settings ): void {
		$error = '' !== $summary['error'] && $summary['error_time'] >= $summary['finished'];
		$bad   = Semantics_Module::error_count( $summary );
		if ( $progress['running'] ) {
			$type  = 'run';
			$icon  = 'dashicons-update';
			$title = __( 'Prüfung läuft …', 'mediabees-all-in-one' );
			$sub   = __( 'Das Ergebnis erscheint hier, sobald alle Seiten geprüft sind.', 'mediabees-all-in-one' );
		} elseif ( $error ) {
			$type  = 'warn';
			$icon  = 'dashicons-warning';
			$title = __( 'Prüfung nicht möglich', 'mediabees-all-in-one' );
			$sub   = (string) $summary['error'];
		} elseif ( ! $summary['finished'] ) {
			$type  = 'none';
			$icon  = 'dashicons-clock';
			$title = __( 'Noch nicht geprüft', 'mediabees-all-in-one' );
			$sub   = __( 'Mit „Jetzt prüfen“ startet die erste Prüfung sofort.', 'mediabees-all-in-one' );
		} elseif ( $bad ) {
			$type = 'bad';
			$icon = 'dashicons-dismiss';
			/* translators: %s: Anzahl */
			$title = sprintf( _n( '%s Seite mit Fehlern', '%s Seiten mit Fehlern', $bad, 'mediabees-all-in-one' ), number_format_i18n( $bad ) );
			$sub   = __( 'Unten steht, was auf welcher Seite nicht stimmt.', 'mediabees-all-in-one' );
		} else {
			$type  = 'ok';
			$icon  = 'dashicons-yes-alt';
			$title = __( 'Überschriften in Ordnung', 'mediabees-all-in-one' );
			$sub   = $summary['hints'] ? __( 'Es gibt nur Hinweise, keine Fehler.', 'mediabees-all-in-one' ) : __( 'Jede Seite hat genau eine H1, keine Ebene wird übersprungen.', 'mediabees-all-in-one' );
		}
		?>
		<div class="mbaio-lc-status mbaio-lc-status--<?php echo esc_attr( $type ); ?>">
			<span class="dashicons <?php echo esc_attr( $icon ); ?>" aria-hidden="true"></span>
			<div class="mbaio-lc-status__text">
				<p class="mbaio-lc-status__title"><?php echo esc_html( $title ); ?></p>
				<p class="mbaio-lc-status__sub"><?php echo esc_html( $sub ); ?></p>
			</div>
			<?php if ( $enabled ) : ?>
				<form class="mbaio-lc-run" id="mbaio-lc-run" method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" data-running="<?php echo $progress['running'] ? '1' : '0'; ?>">
					<input type="hidden" name="action" value="<?php echo esc_attr( self::ACTION_START ); ?>" />
					<?php wp_nonce_field( self::ACTION_START ); ?>
					<button type="submit" class="button button-primary mbaio-button"<?php disabled( $progress['running'] ); ?>><?php esc_html_e( 'Jetzt prüfen', 'mediabees-all-in-one' ); ?></button>
				</form>
			<?php endif; ?>
		</div>

		<div class="mbaio-lc-progress" id="mbaio-lc-progress"<?php echo $progress['running'] ? '' : ' hidden'; ?>>
			<div class="mbaio-lc-progress__bar" role="progressbar" aria-labelledby="mbaio-lc-progress-text" aria-valuemin="0" aria-valuemax="100" aria-valuenow="<?php echo esc_attr( (string) $progress['percent'] ); ?>">
				<div class="mbaio-lc-progress__fill" style="width:<?php echo esc_attr( (string) $progress['percent'] ); ?>%"></div>
			</div>
			<p class="mbaio-lc-progress__text" id="mbaio-lc-progress-text" aria-live="polite"><?php echo esc_html( (string) $progress['text'] ); ?></p>
		</div>

		<?php if ( $summary['finished'] ) : ?>
			<div class="mbaio-lc-stats">
				<p class="mbaio-lc-stat"><strong><?php echo esc_html( number_format_i18n( $summary['pages'] ) ); ?></strong><span><?php esc_html_e( 'Seiten geprüft', 'mediabees-all-in-one' ); ?></span></p>
				<p class="mbaio-lc-stat<?php echo $bad ? ' mbaio-lc-stat--bad' : ''; ?>"><strong><?php echo esc_html( number_format_i18n( $bad ) ); ?></strong><span><?php esc_html_e( 'mit Fehlern', 'mediabees-all-in-one' ); ?></span></p>
				<p class="mbaio-lc-stat"><strong><?php echo esc_html( number_format_i18n( $summary['hints'] ) ); ?></strong><span><?php esc_html_e( 'Hinweise', 'mediabees-all-in-one' ); ?></span></p>
			</div>
		<?php endif; ?>
		<p class="mbaio-lc-meta">
			<?php
			$parts = array();
			if ( $summary['finished'] ) {
				/* translators: %s: Datum und Uhrzeit */
				$parts[] = sprintf( __( 'Zuletzt geprüft: %s', 'mediabees-all-in-one' ), Lc_Page::date( $summary['finished'] ) );
			}
			$next = wp_next_scheduled( Scanner::CRON_WEEKLY );
			if ( $next && $settings['auto'] ) {
				/* translators: %s: Datum und Uhrzeit */
				$parts[] = sprintf( __( 'Nächste automatische Prüfung: %s', 'mediabees-all-in-one' ), Lc_Page::date( (int) $next ) );
			} else {
				$parts[] = __( 'Automatische Prüfung ist aus.', 'mediabees-all-in-one' );
			}
			echo esc_html( implode( ' · ', $parts ) );
			?>
		</p>
		<?php
	}

	/**
	 * Ergebnislisten.
	 *
	 * @param array<string, mixed> $summary Ergebnis.
	 */
	private function render_results( array $summary ): void {
		$ignored = Store::ignored();
		$errors  = array();
		$hints   = array();
		$fine    = array();
		foreach ( Store::pages_of( $summary['scan'] ) as $id ) {
			$data = Store::page( $id );
			if ( null === $data || $data['code'] < 200 || $data['code'] >= 300 ) {
				continue;
			}
			$open = array_values( array_filter( $data['i'], static fn( $issue ) => ! isset( $ignored[ Analyzer::hash( $id, $issue ) ] ) ) );
			$row  = array(
				'id'     => $id,
				'data'   => $data,
				'issues' => $open,
			);
			if ( array_filter( $open, static fn( $issue ) => 'error' === $issue['sev'] ) ) {
				$errors[] = $row;
			} elseif ( $open ) {
				$hints[] = $row;
			} else {
				$fine[] = $row;
			}
		}

		// Header & Footer.
		$global = $summary['global'];
		$gopen  = array_values( array_filter( (array) $global['issues'], static fn( $issue ) => ! isset( $ignored[ Analyzer::hash( 0, $issue ) ] ) ) );
		if ( $global['headings'] || $gopen ) {
			Admin_Ui::card_start( 'mbaio-sem-global', __( 'Header & Footer', 'mediabees-all-in-one' ), __( 'Überschriften, die auf (fast) allen Seiten vorkommen. Funde hier gelten für alle Seiten und werden nur einmal gezählt.', 'mediabees-all-in-one' ) );
			echo '<div class="mbaio-sem-page">';
			$templates = array_unique( array_filter( array_map( static fn( $h ) => (int) $h[3], (array) $global['headings'] ) ) );
			if ( $templates ) {
				echo '<p class="mbaio-sem-page__links">';
				foreach ( $templates as $tpl ) {
					$label = Lc_Page::source_label(
						array(
							'source_type' => 'post',
							'source_id'   => $tpl,
						)
					);
					if ( '' !== $label['edit'] ) {
						echo '<a href="' . esc_url( $label['edit'] ) . '"' . ( $label['new_tab'] ? ' target="_blank" rel="noopener"' : '' ) . '>' . esc_html( $label['title'] . ' – ' . $label['edit_label'] ) . '</a>';
					}
				}
				echo '</p>';
			}
			$this->render_issues( 0, $gopen );
			$this->render_outline( (array) $global['headings'], $gopen, array(), true );
			echo '</div>';
			Admin_Ui::card_end();
		}

		/* translators: %s: Anzahl */
		Admin_Ui::card_start( 'mbaio-sem-errors', sprintf( __( 'Seiten mit Fehlern (%s)', 'mediabees-all-in-one' ), number_format_i18n( count( $errors ) ) ) );
		$this->render_pages( $errors, __( 'Keine Seite mit Fehlern. Sehr gut!', 'mediabees-all-in-one' ), $summary );
		Admin_Ui::card_end();

		/* translators: %s: Anzahl */
		Admin_Ui::card_start( 'mbaio-sem-hints', sprintf( __( 'Seiten mit Hinweisen (%s)', 'mediabees-all-in-one' ), number_format_i18n( count( $hints ) ) ), __( 'Kein Fehler, aber besser zu ändern – oder ausblenden, wenn es so gewollt ist.', 'mediabees-all-in-one' ) );
		$this->render_pages( $hints, __( 'Keine Hinweise.', 'mediabees-all-in-one' ), $summary );
		Admin_Ui::card_end();

		if ( $fine ) {
			/* translators: %s: Anzahl */
			Admin_Ui::card_start( 'mbaio-sem-fine', sprintf( __( 'Ohne Befund (%s)', 'mediabees-all-in-one' ), number_format_i18n( count( $fine ) ) ) );
			echo '<details class="mbaio-sem-ok"><summary>' . esc_html__( 'Seiten und Gliederung anzeigen', 'mediabees-all-in-one' ) . '</summary>';
			$this->render_pages( $fine, '', $summary );
			echo '</details>';
			Admin_Ui::card_end();
		}

		if ( $summary['failed'] ) {
			/* translators: %s: Anzahl */
			Admin_Ui::card_start( 'mbaio-sem-failed', sprintf( __( 'Nicht geprüft (%s)', 'mediabees-all-in-one' ), number_format_i18n( count( $summary['failed'] ) ) ), __( 'Diese Seiten ließen sich nicht abrufen (z. B. Weiterleitung, Fehler oder Wartungsmodus).', 'mediabees-all-in-one' ) );
			echo '<ul class="mbaio-sem-list">';
			foreach ( $summary['failed'] as $fail ) {
				echo '<li><strong>' . esc_html( wp_strip_all_tags( get_the_title( (int) $fail['id'] ) ) ) . '</strong> – ' . esc_html( $fail['code'] ? sprintf( /* translators: %d: HTTP-Code */ __( 'Antwort %d', 'mediabees-all-in-one' ), (int) $fail['code'] ) : (string) $fail['message'] ) . '</li>';
			}
			echo '</ul>';
			Admin_Ui::card_end();
		}

		if ( $ignored ) {
			/* translators: %s: Anzahl */
			Admin_Ui::card_start( 'mbaio-sem-ignored', sprintf( __( 'Ausgeblendet (%s)', 'mediabees-all-in-one' ), number_format_i18n( count( $ignored ) ) ), __( 'Ausgeblendete Funde werden weiter geprüft, aber nicht gezählt.', 'mediabees-all-in-one' ) );
			echo '<ul class="mbaio-sem-issues">';
			foreach ( $ignored as $hash => $label ) {
				echo '<li><span class="mbaio-badge">' . esc_html__( 'Aus', 'mediabees-all-in-one' ) . '</span><span>' . esc_html( $label ) . '</span>';
				$this->ignore_form( $hash, true, $label );
				echo '</li>';
			}
			echo '</ul>';
			Admin_Ui::card_end();
		}
	}

	/**
	 * Seiten einer Liste.
	 *
	 * @param array<int, array<string, mixed>> $rows    Seiten.
	 * @param string                           $empty   Text, wenn leer.
	 * @param array<string, mixed>             $summary Ergebnis.
	 */
	private function render_pages( array $rows, string $empty, array $summary ): void {
		if ( ! $rows ) {
			if ( '' !== $empty ) {
				echo '<p class="mbaio-card__desc">' . esc_html( $empty ) . '</p>';
			}
			return;
		}
		$globals = array();
		foreach ( (array) $summary['global']['headings'] as $h ) {
			$globals[ (int) $h[0] . '|' . strtolower( (string) $h[1] ) ] = true;
		}
		foreach ( array_slice( $rows, 0, self::LIMIT ) as $row ) {
			$id    = (int) $row['id'];
			$label = Lc_Page::source_label(
				array(
					'source_type' => 'post',
					'source_id'   => $id,
				)
			);
			?>
			<article class="mbaio-sem-page" id="<?php echo esc_attr( 'mbaio-sem-page-' . $id ); ?>">
				<div class="mbaio-sem-page__head">
					<h3 class="mbaio-sem-page__title"><?php echo esc_html( $label['title'] ); ?></h3>
					<span class="mbaio-sem-page__type"><?php echo esc_html( $label['type'] ); ?></span>
					<span class="mbaio-sem-page__links">
						<?php if ( '' !== $label['edit'] ) : ?>
							<a href="<?php echo esc_url( $label['edit'] ); ?>"<?php echo $label['new_tab'] ? ' target="_blank" rel="noopener"' : ''; ?>><?php echo esc_html( $label['edit_label'] ); ?><span class="screen-reader-text">: <?php echo esc_html( $label['title'] ); ?></span></a>
						<?php endif; ?>
						<?php if ( '' !== $label['view'] ) : ?>
							<a href="<?php echo esc_url( $label['view'] ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Ansehen', 'mediabees-all-in-one' ); ?><span class="screen-reader-text">: <?php echo esc_html( $label['title'] ); ?> <?php esc_html_e( '(öffnet in neuem Tab)', 'mediabees-all-in-one' ); ?></span></a>
						<?php endif; ?>
					</span>
				</div>
				<?php $this->render_issues( $id, $row['issues'] ); ?>
				<?php $this->render_outline( $row['data']['h'], $row['issues'], $globals, false ); ?>
			</article>
			<?php
		}
		if ( count( $rows ) > self::LIMIT ) {
			/* translators: %d: Anzahl */
			echo '<p class="mbaio-card__desc">' . esc_html( sprintf( __( 'Es werden die ersten %d Seiten angezeigt.', 'mediabees-all-in-one' ), self::LIMIT ) ) . '</p>';
		}
	}

	/**
	 * Funde einer Seite.
	 *
	 * @param int                              $id     Seite (0 = Header/Footer).
	 * @param array<int, array<string, mixed>> $issues Funde.
	 */
	private function render_issues( int $id, array $issues ): void {
		if ( ! $issues ) {
			return;
		}
		usort( $issues, static fn( $a, $b ) => ( 'error' === $a['sev'] ? 0 : 1 ) <=> ( 'error' === $b['sev'] ? 0 : 1 ) );
		echo '<ul class="mbaio-sem-issues">';
		foreach ( $issues as $issue ) {
			$bad = 'error' === $issue['sev'];
			echo '<li><span class="mbaio-badge ' . ( $bad ? 'mbaio-badge--bad' : 'mbaio-badge--hint' ) . '">' . esc_html( $bad ? __( 'Fehler', 'mediabees-all-in-one' ) : __( 'Hinweis', 'mediabees-all-in-one' ) ) . '</span><span>' . esc_html( (string) $issue['msg'] ) . '</span>';
			$this->ignore_form( Analyzer::hash( $id, $issue ), false, (string) $issue['msg'] );
			echo '</li>';
		}
		echo '</ul>';
	}

	/**
	 * Knopf „Ausblenden“ / „Wieder einblenden“.
	 *
	 * @param string $hash  Kennung.
	 * @param bool   $undo  Wieder einblenden?
	 * @param string $label Beschreibung (für Screenreader).
	 */
	private function ignore_form( string $hash, bool $undo, string $label ): void {
		?>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<input type="hidden" name="action" value="<?php echo esc_attr( self::ACTION_IGNORE ); ?>" />
			<input type="hidden" name="hash" value="<?php echo esc_attr( $hash ); ?>" />
			<?php if ( $undo ) : ?>
				<input type="hidden" name="undo" value="1" />
			<?php endif; ?>
			<?php wp_nonce_field( self::ACTION_IGNORE . '_' . $hash ); ?>
			<button type="submit" class="mbaio-row-action"><?php echo esc_html( $undo ? __( 'Wieder einblenden', 'mediabees-all-in-one' ) : __( 'Ausblenden', 'mediabees-all-in-one' ) ); ?><span class="screen-reader-text">: <?php echo esc_html( wp_html_excerpt( $label, 80, '…' ) ); ?></span></button>
		</form>
		<?php
	}

	/**
	 * Gliederung (eingerückt wie ein Inhaltsverzeichnis).
	 *
	 * @param array<int, array<int, mixed>>    $headings Überschriften.
	 * @param array<int, array<string, mixed>> $issues   Funde (für die Markierung).
	 * @param array<string, bool>              $globals  Globale Überschriften (blass).
	 * @param bool                             $open     Aufgeklappt?
	 */
	private function render_outline( array $headings, array $issues, array $globals, bool $open ): void {
		$marks = array();
		foreach ( $issues as $issue ) {
			if ( $issue['idx'] >= 0 ) {
				$marks[ (int) $issue['idx'] ] = 'error' === $issue['sev'] || 'error' === ( $marks[ (int) $issue['idx'] ] ?? '' ) ? 'error' : 'hint';
			}
		}
		?>
		<details class="mbaio-sem-outline-wrap"<?php echo $open ? ' open' : ''; ?>>
			<summary>
				<?php
				/* translators: %d: Anzahl */
				echo esc_html( sprintf( _n( 'Gliederung (%d Überschrift)', 'Gliederung (%d Überschriften)', count( $headings ), 'mediabees-all-in-one' ), count( $headings ) ) );
				?>
			</summary>
			<?php if ( ! $headings ) : ?>
				<p class="mbaio-sem-empty"><?php esc_html_e( 'Keine Überschriften gefunden.', 'mediabees-all-in-one' ); ?></p>
			<?php else : ?>
				<ol class="mbaio-sem-outline">
					<?php foreach ( $headings as $i => $h ) : ?>
						<?php
						$level  = max( 1, min( 6, (int) $h[0] ) );
						$global = isset( $globals[ $level . '|' . strtolower( (string) $h[1] ) ] ) && in_array( $h[2], array( 'header', 'footer' ), true );
						$class  = trim( ( $global ? 'is-global ' : '' ) . ( isset( $marks[ $i ] ) ? 'is-' . $marks[ $i ] : '' ) );
						$extra  = array();
						if ( 'content' !== $h[2] ) {
							$extra[] = Analyzer::origin_label( (string) $h[2] );
						}
						if ( '' !== (string) $h[4] ) {
							$extra[] = Analyzer::hidden_label( (string) $h[4] );
						}
						?>
						<li class="<?php echo esc_attr( $class ); ?>" style="--lvl: <?php echo esc_attr( (string) $level ); ?>">
							<span class="mbaio-sem-tag"><?php echo esc_html( 'H' . $level ); ?></span>
							<?php if ( '' === (string) $h[1] ) : ?>
								<span class="mbaio-sem-empty"><?php esc_html_e( '(leer)', 'mediabees-all-in-one' ); ?></span>
							<?php else : ?>
								<?php echo esc_html( (string) $h[1] ); ?>
							<?php endif; ?>
							<?php if ( $extra ) : ?>
								<span class="mbaio-sem-origin"><?php echo esc_html( implode( ' · ', $extra ) ); ?></span>
							<?php endif; ?>
							<?php if ( isset( $marks[ $i ] ) ) : ?>
								<span class="screen-reader-text"><?php echo esc_html( 'error' === $marks[ $i ] ? __( '(Fehler)', 'mediabees-all-in-one' ) : __( '(Hinweis)', 'mediabees-all-in-one' ) ); ?></span>
							<?php endif; ?>
						</li>
					<?php endforeach; ?>
				</ol>
			<?php endif; ?>
		</details>
		<?php
	}
}
