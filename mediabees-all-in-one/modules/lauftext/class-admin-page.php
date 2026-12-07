<?php
/**
 * Lauftext im Backend: Einstellungsseite, Speichern, Schnellschalter und Status
 * in der Admin-Leiste (auch für Redakteure).
 *
 * @package MediaBees\AIO
 */

namespace MediaBees\AIO\Modules\Lauftext;

use MediaBees\AIO\Admin_Dashboard;
use MediaBees\AIO\Admin_Ui;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Einstellungsseite und Admin-Leiste.
 */
final class Admin_Page {

	/**
	 * Seiten-Slug.
	 */
	public const SLUG = 'mbaio-lauftext';

	/**
	 * Feldname der Eingaben.
	 */
	private const FIELD = 'mbaio_lauftext';

	/**
	 * admin-post-Aktionen.
	 */
	private const SAVE_ACTION   = 'mbaio_lauftext_save';
	private const TOGGLE_ACTION = 'mbaio_lauftext_toggle';

	/**
	 * Mit Admin-Leiste und Zugriff für Redakteure (Modul läuft) – oder nur die Seite für Admins
	 * (Modul ausgeschaltet bzw. Einzel-Plugin noch aktiv).
	 *
	 * @var bool
	 */
	private bool $full;

	/**
	 * Konstruktor.
	 *
	 * @param bool $full Modul läuft vollständig.
	 */
	public function __construct( bool $full = true ) {
		$this->full = $full;
	}

	/**
	 * Wer darf die Seite nutzen?
	 */
	private function capability(): string {
		return $this->full ? Config::capability() : Admin_Dashboard::CAPABILITY;
	}

	/**
	 * Einstellungen eines Einzel-Plugins übernehmen, falls hier noch nichts gespeichert ist –
	 * sonst würden sie beim ersten Speichern durch die Standardwerte verdrängt.
	 */
	private static function import_standalone(): void {
		$source = Config::maybe_import();
		if ( '' !== $source ) {
			set_transient( 'mbaio_lauftext_imported', $source, DAY_IN_SECONDS );
		}
	}

	/**
	 * Hooks registrieren (Admin-Leiste auch im Frontend).
	 */
	public function register(): void {
		if ( $this->full ) {
			add_action( 'admin_bar_menu', array( $this, 'admin_bar' ), 100 );
			add_action( 'wp_head', array( $this, 'admin_bar_css' ) );
			add_action( 'admin_head', array( $this, 'admin_bar_css' ) );
		}

		if ( ! is_admin() ) {
			return;
		}
		add_action( 'admin_menu', array( $this, 'add_page' ), 20 );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue' ), 20 );
		add_action( 'admin_post_' . self::SAVE_ACTION, array( $this, 'handle_save' ) );
		add_action( 'admin_post_' . self::TOGGLE_ACTION, array( $this, 'handle_toggle' ) );
	}

	/**
	 * Adresse der Seite.
	 *
	 * @param string $message Optional: Meldung nach dem Speichern.
	 */
	public static function url( string $message = '' ): string {
		$url = Admin_Dashboard::page_url( self::SLUG );
		return '' !== $message ? add_query_arg( 'mbaio_lt', $message, $url ) : $url;
	}

	/**
	 * Unterseite (unsichtbar im Menü, erreichbar über das Dashboard und die Admin-Leiste).
	 */
	public function add_page(): void {
		add_submenu_page(
			Admin_Dashboard::HIDDEN_PARENT,
			__( 'Lauftext – MB All-In-One', 'mediabees-all-in-one' ),
			__( 'Lauftext', 'mediabees-all-in-one' ),
			$this->capability(),
			self::SLUG,
			array( $this, 'render' )
		);
	}

	/**
	 * Skripte und CSS nur auf dieser Seite.
	 */
	public function enqueue(): void {
		$page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Nur Lesen.
		if ( self::SLUG !== $page ) {
			return;
		}
		Frontend::enqueue();
		Admin_Ui::enqueue_color_field();
		wp_enqueue_script( 'mbaio-lauftext-admin', MBAIO_URL . 'modules/lauftext/assets/lauftext-admin.js', array( Frontend::HANDLE ), MBAIO_VERSION, true );
		wp_add_inline_script(
			'mbaio-lauftext-admin',
			'window.mbaioLauftext = ' . wp_json_encode(
				array(
					'max'      => Config::MAX_MESSAGES,
					'auto'     => Design::auto_colors(),
					'empty'    => __( 'Kein Text ausgewählt – die Leiste wäre auf der Website nicht zu sehen.', 'mediabees-all-in-one' ),
					'close'    => __( 'Hinweis schließen', 'mediabees-all-in-one' ),
					'dirty'    => __( 'Noch nicht gespeichert', 'mediabees-all-in-one' ),
					'added'    => __( 'Neuer Text hinzugefügt.', 'mediabees-all-in-one' ),
					'removed'  => __( 'Text gelöscht.', 'mediabees-all-in-one' ),
					'onText'   => __( 'Leiste ist AN', 'mediabees-all-in-one' ),
					'offText'  => __( 'Leiste ist AUS', 'mediabees-all-in-one' ),
				),
				JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT
			) . ';',
			'before'
		);
		wp_add_inline_style(
			'mbaio-admin',
			'.mbaio-lt-preview{margin:4px 0 8px;overflow:hidden;border:1px solid var(--mbaio-border);border-radius:var(--mbaio-radius-sm);background:#fff;font-family:-apple-system,BlinkMacSystemFont,"Segoe UI",Roboto,sans-serif}'
			. '.mbaio-lt-preview__empty{margin:0;padding:14px 16px;background:var(--mbaio-surface-2);color:var(--mbaio-muted)}'
			. '.mbaio-lt-grid{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:14px 20px;max-width:40rem}'
			. '.mbaio-lt-grid--wide{max-width:none}'
			. '.mbaio-lt-grid .mbaio-lt-full{grid-column:1/-1}'
			. '.mbaio-wrap .mbaio-lt-field label,.mbaio-wrap .mbaio-lt-label{display:block;margin:0 0 6px;color:var(--mbaio-ink);font-weight:600}'
			. '.mbaio-wrap .mbaio-lt-field input[type=datetime-local],.mbaio-wrap .mbaio-lt-field input[type=url],.mbaio-wrap .mbaio-lt-field input[type=text]{width:100%;min-height:36px;padding:0 10px}'
			. '.mbaio-wrap input[type=datetime-local]{border:1px solid var(--mbaio-border-strong);border-radius:var(--mbaio-radius-sm);background:var(--mbaio-bg);color:var(--mbaio-ink)}'
			. '.mbaio-wrap input[type=datetime-local]:focus,.mbaio-wrap input[type=datetime-local]:focus-visible{border-color:var(--mbaio-accent);outline:none;box-shadow:var(--mbaio-focus)}'
			. '.mbaio-lt-schedule{padding:16px 0 4px;border-top:1px solid var(--mbaio-border)}'
			. '.mbaio-lt-schedule .mbaio-setting__desc{margin:8px 0 0}'
			. '.mbaio-lt-msgs{display:grid;gap:12px;margin:12px 0}'
			. '.mbaio-lt-msg{padding:14px 16px;border:1px solid var(--mbaio-border);border-radius:var(--mbaio-radius-sm);background:var(--mbaio-surface-2)}'
			. '.mbaio-lt-msg__head{display:flex;flex-wrap:wrap;align-items:center;gap:10px 14px;margin:0 0 12px}'
			. '.mbaio-lt-msg__switch{display:flex;align-items:center;gap:10px}'
			. '.mbaio-wrap .mbaio-lt-msg__switch label{color:var(--mbaio-ink);font-weight:600}'
			. '.mbaio-lt-msg__remove{margin-left:auto!important}'
			. '.mbaio-wrap .mbaio-lt-msg textarea{width:100%;max-width:none;min-height:3.5rem;padding:8px 10px}'
			. '.mbaio-lt-msg .mbaio-details{margin-top:10px}'
			. '.mbaio-lt-msg .mbaio-details[open]>summary{margin-bottom:12px}'
			. '.mbaio-lt-state{display:inline-block;padding:3px 10px;border-radius:999px;font-size:12px;font-weight:600;line-height:1.5;border:1px solid var(--mbaio-border-strong);color:var(--mbaio-muted)}'
			. '.mbaio-lt-state.is-live{border-color:rgba(111,217,140,.5);background:rgba(111,217,140,.12);color:var(--mbaio-success)}'
			. '.mbaio-lt-state.is-planned{border-color:rgba(124,182,255,.5);background:rgba(124,182,255,.12);color:var(--mbaio-info)}'
			. '.mbaio-lt-state.is-dirty{border-color:var(--mbaio-accent-line);background:var(--mbaio-accent-soft);color:var(--mbaio-accent)}'
			. '.mbaio-lt-radios{display:grid;gap:8px;margin:0;padding:0;border:0}'
			. '.mbaio-lt-radios legend{margin:0 0 8px;padding:0;color:var(--mbaio-ink);font-weight:600}'
			. '.mbaio-lt-radios--inline{display:flex;flex-wrap:wrap;gap:8px 20px}'
			. '.mbaio-lt-radios--inline legend{flex:1 0 100%}'
			. '.mbaio-wrap .mbaio-lt-radio{display:flex;flex-wrap:wrap;align-items:center;gap:8px;color:var(--mbaio-text)}'
			. '.mbaio-lt-block{padding:16px 0;border-top:1px solid var(--mbaio-border)}'
			. '.mbaio-lt-chip{display:inline-block;width:14px;height:14px;border:1px solid rgba(255,255,255,.35);border-radius:4px;vertical-align:middle}'
			. '.mbaio-lt-detected{display:inline-flex;align-items:center;gap:6px;padding:2px 10px;border-radius:999px;background:var(--mbaio-surface-2);color:var(--mbaio-muted);font-size:12px}'
			. '.mbaio-lt-custom{margin:12px 0 0 26px;padding:14px 16px;border:1px solid var(--mbaio-border);border-radius:var(--mbaio-radius-sm);background:var(--mbaio-surface-2)}'
			. '.mbaio-lt-presets{display:flex;flex-wrap:wrap;align-items:center;gap:8px;margin:0 0 14px}'
			. '.mbaio-lt-presets .button{display:inline-flex;align-items:center;gap:6px}'
			. '.mbaio-wrap .mbaio-lt-font{width:100%;max-width:22rem;min-height:36px;margin:8px 0 0 26px;padding:0 10px}'
			. '.mbaio-lt-shortcode{display:flex;flex-wrap:wrap;gap:8px;align-items:center;margin:12px 0 0}'
			. '.mbaio-wrap .mbaio-lt-shortcode input{width:16rem;min-height:36px;padding:0 10px;font-family:Consolas,Monaco,monospace}'
			. '.mbaio-lt-admin-only{margin-left:8px;padding:2px 8px;border:1px solid var(--mbaio-border-strong);border-radius:999px;color:var(--mbaio-muted);font-size:11px;font-weight:500;vertical-align:middle}'
			. '@media (max-width:782px){.mbaio-lt-grid{grid-template-columns:minmax(0,1fr)}.mbaio-lt-custom,.mbaio-wrap .mbaio-lt-font{margin-left:0}.mbaio-lt-msg__remove{margin-left:0!important}}'
		);
	}

	/* ---------------------------------------------------------------------
	 * Speichern und Umschalten
	 * ------------------------------------------------------------------- */

	/**
	 * Formular speichern.
	 */
	public function handle_save(): void {
		if ( ! current_user_can( $this->capability() ) ) {
			wp_die( esc_html__( 'Du hast keine Berechtigung für diese Seite.', 'mediabees-all-in-one' ), 403 );
		}
		check_admin_referer( self::SAVE_ACTION );
		// Texte eines noch aktiven Einzel-Plugins nicht durch die Standardwerte verdrängen.
		self::import_standalone();

		$in  = isset( $_POST[ self::FIELD ] ) && is_array( $_POST[ self::FIELD ] ) ? wp_unslash( $_POST[ self::FIELD ] ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Config::sanitize() prüft jedes Feld.
		$new = Config::sanitize( $in, Config::get(), Config::can_manage_placement() );
		Config::save( $new );

		wp_safe_redirect( self::url( 'saved' ) );
		exit;
	}

	/**
	 * Schnellschalter (Admin-Leiste).
	 */
	public function handle_toggle(): void {
		if ( ! current_user_can( $this->capability() ) ) {
			wp_die( esc_html__( 'Du hast keine Berechtigung für diese Seite.', 'mediabees-all-in-one' ), 403 );
		}
		check_admin_referer( self::TOGGLE_ACTION );

		$settings            = Config::get();
		$settings['enabled'] = empty( $settings['enabled'] );
		Config::save( $settings );

		$back = wp_get_referer();
		$back = $back ? remove_query_arg( 'mbaio_lt', $back ) : self::url();
		if ( false !== strpos( $back, 'page=' . self::SLUG ) ) {
			$back = add_query_arg( 'mbaio_lt', $settings['enabled'] ? 'on' : 'off', $back );
		}
		wp_safe_redirect( $back );
		exit;
	}

	/* ---------------------------------------------------------------------
	 * Admin-Leiste
	 * ------------------------------------------------------------------- */

	/**
	 * Status und Schnellschalter in der Admin-Leiste.
	 *
	 * @param \WP_Admin_Bar $bar Admin-Leiste.
	 */
	public function admin_bar( $bar ): void {
		if ( ! is_user_logged_in() || ! current_user_can( Config::capability() ) || ! is_object( $bar ) ) {
			return;
		}
		$settings = Config::get();
		$status   = Config::bar_status( $settings );
		$visible  = count( Config::visible_messages( $settings ) );

		if ( 'aus' === $status ) {
			$state = __( 'AUS', 'mediabees-all-in-one' );
			$class = 'is-off';
		} elseif ( 'geplant' === $status ) {
			/* translators: %s: Datum */
			$state = sprintf( __( 'geplant ab %s', 'mediabees-all-in-one' ), Config::fmt_date( $settings['schedule_start'] ) );
			$class = 'is-planned';
		} elseif ( 'abgelaufen' === $status ) {
			$state = __( 'Zeitplan abgelaufen', 'mediabees-all-in-one' );
			$class = 'is-warn';
		} elseif ( ! $visible ) {
			$state = __( 'AN (kein Text aktiv)', 'mediabees-all-in-one' );
			$class = 'is-warn';
		} else {
			/* translators: %s: Datum */
			$state = '' !== $settings['schedule_end'] ? sprintf( __( 'AN bis %s', 'mediabees-all-in-one' ), Config::fmt_date( $settings['schedule_end'] ) ) : __( 'AN', 'mediabees-all-in-one' );
			$class = 'is-on';
		}

		$bar->add_node(
			array(
				'id'    => 'mbaio-lauftext',
				'title' => '<span class="mbaio-lt-dot ' . esc_attr( $class ) . '" aria-hidden="true"></span><span class="mbaio-lt-ab-long">' . esc_html__( 'Lauftext:', 'mediabees-all-in-one' ) . ' </span>' . esc_html( $state ),
				'href'  => self::url(),
			)
		);
		$bar->add_node(
			array(
				'parent' => 'mbaio-lauftext',
				'id'     => 'mbaio-lauftext-toggle',
				'title'  => empty( $settings['enabled'] ) ? esc_html__( 'Einschalten', 'mediabees-all-in-one' ) : esc_html__( 'Ausschalten', 'mediabees-all-in-one' ),
				'href'   => wp_nonce_url( admin_url( 'admin-post.php?action=' . self::TOGGLE_ACTION ), self::TOGGLE_ACTION ),
			)
		);
		$bar->add_node(
			array(
				'parent' => 'mbaio-lauftext',
				'id'     => 'mbaio-lauftext-edit',
				'title'  => esc_html__( 'Texte bearbeiten', 'mediabees-all-in-one' ),
				'href'   => self::url(),
			)
		);
	}

	/**
	 * Farbpunkt in der Admin-Leiste.
	 */
	public function admin_bar_css(): void {
		if ( ! is_admin_bar_showing() || ! current_user_can( Config::capability() ) ) {
			return;
		}
		echo '<style id="mbaio-lauftext-adminbar">#wpadminbar .mbaio-lt-dot{display:inline-block;width:9px;height:9px;border-radius:50%;margin:0 7px 0 0;vertical-align:middle;position:relative;top:-1px;background:#8c8f94}#wpadminbar .mbaio-lt-dot.is-on{background:#4ab866}#wpadminbar .mbaio-lt-dot.is-warn{background:#f0b849}#wpadminbar .mbaio-lt-dot.is-planned{background:#72aee6}@media screen and (max-width:782px){#wpadminbar li#wp-admin-bar-mbaio-lauftext{display:block}#wpadminbar li#wp-admin-bar-mbaio-lauftext>.ab-item{padding:0 10px;font-size:13px;line-height:46px;height:46px}#wpadminbar .mbaio-lt-ab-long{display:none}}</style>' . "\n";
	}

	/* ---------------------------------------------------------------------
	 * Seite
	 * ------------------------------------------------------------------- */

	/**
	 * Status-Beschriftung eines Textes.
	 *
	 * @param array<string, mixed> $m      Text.
	 * @param bool                 $bar_on Leiste eingeschaltet?
	 * @return array{0:string, 1:string}
	 */
	private static function status_label( array $m, bool $bar_on ): array {
		switch ( Config::message_status( $m ) ) {
			case 'live':
				if ( ! $bar_on ) {
					return array( 'is-planned', __( 'Bereit – erscheint, wenn die Leiste AN ist', 'mediabees-all-in-one' ) );
				}
				return array(
					'is-live',
					'' !== $m['end']
						/* translators: %s: Datum */
						? sprintf( __( 'Wird angezeigt bis %s Uhr', 'mediabees-all-in-one' ), Config::fmt_date( $m['end'] ) )
						: __( 'Wird angezeigt', 'mediabees-all-in-one' ),
				);
			case 'geplant':
				/* translators: %s: Datum */
				return array( 'is-planned', sprintf( __( 'Geplant ab %s Uhr', 'mediabees-all-in-one' ), Config::fmt_date( $m['start'] ) ) );
			case 'abgelaufen':
				return array( 'is-off', __( 'Abgelaufen', 'mediabees-all-in-one' ) );
			default:
				return array( 'is-off', __( 'Nicht angezeigt', 'mediabees-all-in-one' ) );
		}
	}

	/**
	 * Eine Zeile „Text“ (auch als Vorlage für neue Texte mit Index __INDEX__).
	 *
	 * @param string               $index  Index.
	 * @param array<string, mixed> $m      Text.
	 * @param bool                 $bar_on Leiste eingeschaltet?
	 */
	private static function message_row( string $index, array $m, bool $bar_on ): string {
		$m    = wp_parse_args(
			$m,
			array(
				'text'   => '',
				'link'   => '',
				'active' => true,
				'start'  => '',
				'end'    => '',
			)
		);
		$name = self::FIELD . '[messages][' . $index . ']';
		$id   = 'mbaio-lt-msg-' . $index;
		list( $state_class, $state_text ) = self::status_label( $m, $bar_on );
		ob_start();
		?>
		<div class="mbaio-lt-msg" data-index="<?php echo esc_attr( $index ); ?>">
			<div class="mbaio-lt-msg__head">
				<span class="mbaio-lt-msg__switch">
					<input type="checkbox" role="switch" class="mbaio-switch" id="<?php echo esc_attr( $id ); ?>-active" name="<?php echo esc_attr( $name ); ?>[active]" value="1" data-field="active" <?php checked( ! empty( $m['active'] ) ); ?> />
					<label for="<?php echo esc_attr( $id ); ?>-active"><?php esc_html_e( 'Diesen Text anzeigen', 'mediabees-all-in-one' ); ?></label>
				</span>
				<span class="mbaio-lt-state <?php echo esc_attr( $state_class ); ?>" data-status><?php echo esc_html( $state_text ); ?></span>
				<button type="button" class="button mbaio-button-ghost mbaio-button-ghost--danger mbaio-lt-msg__remove"><?php esc_html_e( 'Text löschen', 'mediabees-all-in-one' ); ?></button>
			</div>
			<label class="mbaio-lt-label" for="<?php echo esc_attr( $id ); ?>-text"><?php esc_html_e( 'Text', 'mediabees-all-in-one' ); ?></label>
			<textarea id="<?php echo esc_attr( $id ); ?>-text" class="mbaio-textarea" name="<?php echo esc_attr( $name ); ?>[text]" rows="2" maxlength="<?php echo (int) Config::MAX_TEXT; ?>" data-field="text" aria-describedby="mbaio-lt-text-help" placeholder="<?php esc_attr_e( 'z. B. Am 24.12. und 31.12. sind beide Filialen geschlossen.', 'mediabees-all-in-one' ); ?>"><?php echo esc_textarea( $m['text'] ); ?></textarea>
			<details class="mbaio-details"<?php echo ( '' !== $m['link'] || '' !== $m['start'] || '' !== $m['end'] ) ? ' open' : ''; ?>>
				<summary><?php esc_html_e( 'Zeitplan und Link (optional)', 'mediabees-all-in-one' ); ?></summary>
				<div class="mbaio-lt-grid mbaio-lt-grid--wide">
					<div class="mbaio-lt-field">
						<label for="<?php echo esc_attr( $id ); ?>-start"><?php esc_html_e( 'Anzeigen ab', 'mediabees-all-in-one' ); ?></label>
						<input type="datetime-local" id="<?php echo esc_attr( $id ); ?>-start" name="<?php echo esc_attr( $name ); ?>[start]" value="<?php echo esc_attr( $m['start'] ); ?>" data-field="start" />
					</div>
					<div class="mbaio-lt-field">
						<label for="<?php echo esc_attr( $id ); ?>-end"><?php esc_html_e( 'Anzeigen bis', 'mediabees-all-in-one' ); ?></label>
						<input type="datetime-local" id="<?php echo esc_attr( $id ); ?>-end" name="<?php echo esc_attr( $name ); ?>[end]" value="<?php echo esc_attr( $m['end'] ); ?>" data-field="end" />
					</div>
					<div class="mbaio-lt-field mbaio-lt-full">
						<label for="<?php echo esc_attr( $id ); ?>-link"><?php esc_html_e( 'Link (Text wird anklickbar)', 'mediabees-all-in-one' ); ?></label>
						<input type="url" id="<?php echo esc_attr( $id ); ?>-link" name="<?php echo esc_attr( $name ); ?>[link]" value="<?php echo esc_attr( $m['link'] ); ?>" data-field="link" inputmode="url" placeholder="https://…" />
					</div>
				</div>
				<p class="mbaio-setting__desc"><?php esc_html_e( 'Leer lassen = sofort bzw. unbegrenzt. Nach dem „bis“-Datum verschwindet der Text von selbst.', 'mediabees-all-in-one' ); ?></p>
			</details>
		</div>
		<?php
		return (string) ob_get_clean();
	}

	/**
	 * Seite ausgeben.
	 */
	public function render(): void {
		if ( ! current_user_can( $this->capability() ) ) {
			wp_die( esc_html__( 'Du hast keine Berechtigung für diese Seite.', 'mediabees-all-in-one' ), 403 );
		}
		self::import_standalone();
		$s       = Config::get();
		$on      = ! empty( $s['enabled'] );
		$f       = self::FIELD;
		$status  = Config::bar_status( $s );
		$visible = count( Config::visible_messages( $s ) );
		$design  = Design::detect();
		$auto    = Design::auto_colors();
		$current = Design::colors( $s );

		Admin_Ui::page_start(
			__( 'Lauftext', 'mediabees-all-in-one' ),
			__( 'Hinweisleiste oben auf der Website – z. B. für Schließtage, Aktionen oder geänderte Öffnungszeiten.', 'mediabees-all-in-one' )
		);

		$messages = array(
			'saved' => __( 'Gespeichert.', 'mediabees-all-in-one' ),
			'on'    => __( 'Der Lauftext ist jetzt eingeschaltet.', 'mediabees-all-in-one' ),
			'off'   => __( 'Der Lauftext ist jetzt ausgeschaltet.', 'mediabees-all-in-one' ),
		);
		$msg = isset( $_GET['mbaio_lt'] ) ? sanitize_key( wp_unslash( $_GET['mbaio_lt'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Nur Anzeige.
		if ( isset( $messages[ $msg ] ) ) {
			Admin_Ui::notice( 'success', $messages[ $msg ] );
		}
		$import = get_transient( 'mbaio_lauftext_imported' );
		if ( is_string( $import ) && '' !== $import && current_user_can( 'activate_plugins' ) ) {
			delete_transient( 'mbaio_lauftext_imported' );
			Admin_Ui::notice(
				'success',
				sprintf(
					/* translators: %s: Plugin-Name */
					__( 'Texte und Einstellungen aus „%s“ wurden übernommen. Das Einzel-Plugin wurde deaktiviert und kann unter „Plugins“ gelöscht werden – die Daten hier bleiben erhalten.', 'mediabees-all-in-one' ),
					$import
				)
			);
		}
		?>
		<form id="<?php echo esc_attr( Admin_Ui::FORM_ID ); ?>" method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<input type="hidden" name="action" value="<?php echo esc_attr( self::SAVE_ACTION ); ?>" />
			<input type="hidden" name="_wpnonce" value="<?php echo esc_attr( wp_create_nonce( self::SAVE_ACTION ) ); ?>" />
			<?php wp_referer_field(); ?>

			<?php Admin_Ui::card_start( 'mbaio-lt-status', __( 'Status', 'mediabees-all-in-one' ) ); ?>
				<?php
				Admin_Ui::toggle(
					array(
						'id'          => 'mbaio-lt-enabled',
						'name'        => $f . '[enabled]',
						'label'       => $on ? __( 'Leiste ist AN', 'mediabees-all-in-one' ) : __( 'Leiste ist AUS', 'mediabees-all-in-one' ),
						'description' => __( 'Schalter umlegen und oben auf „Einstellungen speichern“ klicken. Schneller geht es über die schwarze Leiste ganz oben: „Lauftext → Einschalten / Ausschalten“.', 'mediabees-all-in-one' ),
						'checked'     => $on,
					)
				);
				?>
				<div class="mbaio-lt-schedule">
					<p class="mbaio-lt-label" id="mbaio-lt-schedule-label"><?php esc_html_e( 'Zeitplan für die ganze Leiste (optional)', 'mediabees-all-in-one' ); ?></p>
					<div class="mbaio-lt-grid" role="group" aria-labelledby="mbaio-lt-schedule-label">
						<div class="mbaio-lt-field">
							<label for="mbaio-lt-schedule-start"><?php esc_html_e( 'Anzeigen ab', 'mediabees-all-in-one' ); ?></label>
							<input type="datetime-local" id="mbaio-lt-schedule-start" name="<?php echo esc_attr( $f ); ?>[schedule_start]" value="<?php echo esc_attr( $s['schedule_start'] ); ?>" aria-describedby="mbaio-lt-schedule-desc" />
						</div>
						<div class="mbaio-lt-field">
							<label for="mbaio-lt-schedule-end"><?php esc_html_e( 'Anzeigen bis', 'mediabees-all-in-one' ); ?></label>
							<input type="datetime-local" id="mbaio-lt-schedule-end" name="<?php echo esc_attr( $f ); ?>[schedule_end]" value="<?php echo esc_attr( $s['schedule_end'] ); ?>" aria-describedby="mbaio-lt-schedule-desc" />
						</div>
					</div>
					<p class="mbaio-setting__desc" id="mbaio-lt-schedule-desc"><?php esc_html_e( 'Leiste auf AN lassen – sie erscheint dann automatisch zum Start und verschwindet zum Ende. Leer lassen = sofort bzw. unbegrenzt.', 'mediabees-all-in-one' ); ?></p>
					<p class="mbaio-setting__desc" id="mbaio-lt-schedule-error" role="alert" hidden><?php esc_html_e( '„Anzeigen bis“ liegt vor „Anzeigen ab“ – so würde die Leiste nie erscheinen.', 'mediabees-all-in-one' ); ?></p>
				</div>
				<?php
				if ( 'geplant' === $status ) {
					Admin_Ui::notice(
						'info',
						'' !== $s['schedule_end']
							/* translators: 1: Startdatum, 2: Enddatum */
							? sprintf( __( 'Geplant: Die Leiste erscheint automatisch am %1$s Uhr und verschwindet am %2$s Uhr.', 'mediabees-all-in-one' ), Config::fmt_date( $s['schedule_start'] ), Config::fmt_date( $s['schedule_end'] ) )
							/* translators: %s: Startdatum */
							: sprintf( __( 'Geplant: Die Leiste erscheint automatisch am %s Uhr.', 'mediabees-all-in-one' ), Config::fmt_date( $s['schedule_start'] ) )
					);
				} elseif ( 'abgelaufen' === $status ) {
					/* translators: %s: Enddatum */
					Admin_Ui::notice( 'warning', sprintf( __( 'Der Zeitplan ist am %s Uhr abgelaufen – Besucher sehen die Leiste nicht mehr. Für eine neue Anzeige das Datum ändern oder leeren.', 'mediabees-all-in-one' ), Config::fmt_date( $s['schedule_end'] ) ) );
				} elseif ( 'an' === $status && ! $visible ) {
					Admin_Ui::notice( 'warning', __( 'Die Leiste ist an, aber gerade wird kein Text angezeigt (alle Texte aus, geplant oder abgelaufen). Besucher sehen deshalb nichts.', 'mediabees-all-in-one' ) );
				} elseif ( 'an' === $status && '' !== $s['schedule_end'] ) {
					/* translators: %s: Enddatum */
					Admin_Ui::notice( 'info', sprintf( __( 'Wird angezeigt und verschwindet automatisch am %s Uhr.', 'mediabees-all-in-one' ), Config::fmt_date( $s['schedule_end'] ) ) );
				}
				?>
			<?php Admin_Ui::card_end(); ?>

			<?php Admin_Ui::card_start( 'mbaio-lt-preview-card', __( 'Vorschau', 'mediabees-all-in-one' ), __( 'Zeigt alle Texte mit „Diesen Text anzeigen“ – ohne Berücksichtigung des Zeitplans.', 'mediabees-all-in-one' ) ); ?>
				<div class="mbaio-lt-preview" id="mbaio-lt-preview"></div>
			<?php Admin_Ui::card_end(); ?>

			<?php Admin_Ui::card_start( 'mbaio-lt-texts', __( 'Texte', 'mediabees-all-in-one' ), __( 'Mehrere Texte laufen nacheinander durch. Texte, die gerade nicht gebraucht werden, einfach ausschalten statt löschen.', 'mediabees-all-in-one' ) ); ?>
				<p class="mbaio-setting__desc" id="mbaio-lt-text-help">
					<?php
					/* translators: %d: Höchstzahl Zeichen */
					echo esc_html( sprintf( __( 'Höchstens %d Zeichen. Fett und kursiv mit <strong>…</strong> bzw. <em>…</em>.', 'mediabees-all-in-one' ), Config::MAX_TEXT ) );
					?>
				</p>
				<div class="mbaio-lt-msgs" id="mbaio-lt-messages">
					<?php
					foreach ( array_values( $s['messages'] ) as $i => $m ) {
						echo self::message_row( (string) $i, $m, $on ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- message_row escaped.
					}
					?>
				</div>
				<p class="mbaio-setting__desc" id="mbaio-lt-empty"<?php echo $s['messages'] ? ' hidden' : ''; ?>><?php esc_html_e( 'Noch kein Text vorhanden.', 'mediabees-all-in-one' ); ?></p>
				<p>
					<button type="button" class="button mbaio-button-ghost" id="mbaio-lt-add" hidden><?php esc_html_e( '+ Text hinzufügen', 'mediabees-all-in-one' ); ?></button>
				</p>
				<template id="mbaio-lt-template"><?php echo self::message_row( '__INDEX__', array(), $on ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- message_row escaped. ?></template>
				<?php if ( ! $s['messages'] ) : ?>
					<noscript><?php echo self::message_row( '0', array(), $on ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- message_row escaped. ?></noscript>
				<?php endif; ?>
				<p class="screen-reader-text" id="mbaio-lt-live" role="status" aria-live="polite"></p>
			<?php Admin_Ui::card_end(); ?>

			<?php Admin_Ui::card_start( 'mbaio-lt-look', __( 'Aussehen', 'mediabees-all-in-one' ) ); ?>
				<fieldset class="mbaio-lt-radios">
					<legend><?php esc_html_e( 'Anzeige', 'mediabees-all-in-one' ); ?></legend>
					<label class="mbaio-lt-radio"><input type="radio" name="<?php echo esc_attr( $f ); ?>[mode]" value="laufband" <?php checked( 'laufband', $s['mode'] ); ?> /> <?php esc_html_e( 'Laufband (Text läuft durch)', 'mediabees-all-in-one' ); ?></label>
					<label class="mbaio-lt-radio"><input type="radio" name="<?php echo esc_attr( $f ); ?>[mode]" value="fest" <?php checked( 'fest', $s['mode'] ); ?> /> <?php esc_html_e( 'Fest stehend (mehrere Texte wechseln alle 6 Sekunden)', 'mediabees-all-in-one' ); ?></label>
				</fieldset>

				<div class="mbaio-lt-block">
					<fieldset class="mbaio-lt-radios">
						<legend><?php esc_html_e( 'Farben', 'mediabees-all-in-one' ); ?></legend>
						<label class="mbaio-lt-radio">
							<input type="radio" name="<?php echo esc_attr( $f ); ?>[color_mode]" value="auto" <?php checked( 'auto', $s['color_mode'] ); ?> />
							<?php esc_html_e( 'Automatisch – Farben der Website übernehmen', 'mediabees-all-in-one' ); ?>
							<span class="mbaio-lt-detected"><span class="mbaio-lt-chip" style="background:<?php echo esc_attr( $auto['bg'] ); ?>"></span><?php echo esc_html( $auto['bg'] . ' · ' . $design['source'] ); ?></span>
						</label>
						<label class="mbaio-lt-radio"><input type="radio" name="<?php echo esc_attr( $f ); ?>[color_mode]" value="custom" <?php checked( 'custom', $s['color_mode'] ); ?> /> <?php esc_html_e( 'Eigene Farben', 'mediabees-all-in-one' ); ?></label>
					</fieldset>
					<div class="mbaio-lt-custom" id="mbaio-lt-colors"<?php echo 'custom' === $s['color_mode'] ? '' : ' hidden'; ?>>
						<div class="mbaio-lt-presets" role="group" aria-label="<?php esc_attr_e( 'Schnellauswahl', 'mediabees-all-in-one' ); ?>">
							<span class="mbaio-setting__desc"><?php esc_html_e( 'Schnellauswahl:', 'mediabees-all-in-one' ); ?></span>
							<button type="button" class="button mbaio-button-ghost" data-preset="<?php echo esc_attr( (string) wp_json_encode( $auto ) ); ?>"><span class="mbaio-lt-chip" style="background:<?php echo esc_attr( $auto['bg'] ); ?>"></span><?php esc_html_e( 'Website-Farben', 'mediabees-all-in-one' ); ?></button>
							<?php foreach ( Design::presets() as $preset ) : ?>
								<button type="button" class="button mbaio-button-ghost" data-preset="<?php echo esc_attr( (string) wp_json_encode( $preset ) ); ?>"><span class="mbaio-lt-chip" style="background:<?php echo esc_attr( $preset['bg'] ); ?>"></span><?php echo esc_html( $preset['label'] ); ?></button>
							<?php endforeach; ?>
						</div>
						<div class="mbaio-colors">
							<?php
							$labels = array(
								'bg'       => __( 'Hintergrund', 'mediabees-all-in-one' ),
								'fg'       => __( 'Text', 'mediabees-all-in-one' ),
								'badge_bg' => __( 'Schild Hintergrund', 'mediabees-all-in-one' ),
								'badge_fg' => __( 'Schild Text', 'mediabees-all-in-one' ),
							);
							foreach ( $labels as $key => $label ) :
								$value = Design::hex6( $current[ $key ] );
								?>
								<?php
								Admin_Ui::color_field(
									array(
										'id'    => 'mbaio-lt-color-' . $key,
										'name'  => $f . '[colors][' . $key . ']',
										'label' => $label,
										'value' => $value,
										'attrs' => array( 'data-color' => $key ),
									)
								);
								?>
							<?php endforeach; ?>
						</div>
						<p class="mbaio-setting__desc" id="mbaio-lt-contrast" role="alert" hidden><?php esc_html_e( 'Text und Hintergrund sind schwer zu unterscheiden. Bitte einen kräftigeren Kontrast wählen.', 'mediabees-all-in-one' ); ?></p>
					</div>
				</div>

				<div class="mbaio-lt-block">
					<fieldset class="mbaio-lt-radios">
						<legend><?php esc_html_e( 'Schrift', 'mediabees-all-in-one' ); ?></legend>
						<label class="mbaio-lt-radio">
							<input type="radio" name="<?php echo esc_attr( $f ); ?>[font_mode]" value="auto" <?php checked( 'auto', $s['font_mode'] ); ?> />
							<?php esc_html_e( 'Automatisch – Schrift der Website übernehmen', 'mediabees-all-in-one' ); ?>
							<?php if ( '' !== $design['font'] ) : ?>
								<span class="mbaio-lt-detected"><?php echo esc_html( $design['font'] ); ?></span>
							<?php endif; ?>
						</label>
						<label class="mbaio-lt-radio"><input type="radio" name="<?php echo esc_attr( $f ); ?>[font_mode]" value="custom" id="mbaio-lt-font-custom" <?php checked( 'custom', $s['font_mode'] ); ?> /> <?php esc_html_e( 'Eigene Schrift', 'mediabees-all-in-one' ); ?></label>
					</fieldset>
					<input type="text" class="mbaio-lt-font" id="mbaio-lt-font" name="<?php echo esc_attr( $f ); ?>[font_family]" value="<?php echo esc_attr( $s['font_family'] ); ?>" maxlength="120" placeholder="<?php esc_attr_e( 'z. B. Roboto, sans-serif', 'mediabees-all-in-one' ); ?>" aria-label="<?php esc_attr_e( 'Name der eigenen Schrift', 'mediabees-all-in-one' ); ?>" aria-describedby="mbaio-lt-font-desc" />
					<p class="mbaio-setting__desc" id="mbaio-lt-font-desc"><?php esc_html_e( 'Die Schrift muss auf der Website bereits geladen sein (z. B. über Elementor oder das Theme). In der Vorschau hier erscheint ggf. eine Ersatzschrift.', 'mediabees-all-in-one' ); ?></p>
				</div>

				<div class="mbaio-lt-block">
					<?php
					Admin_Ui::text_field(
						array(
							'id'          => 'mbaio-lt-badge',
							'name'        => $f . '[badge]',
							'label'       => __( 'Schild links', 'mediabees-all-in-one' ),
							'description' => __( 'Kurzes Wort vor dem Text, z. B. „Hinweis“, „Wichtig“ oder „Info“. Leer lassen = kein Schild.', 'mediabees-all-in-one' ),
							'value'       => $s['badge'],
							'attrs'       => array(
								'maxlength'  => (string) Config::MAX_BADGE,
								'data-field' => 'badge',
							),
						)
					);
					?>
				</div>

				<div class="mbaio-lt-block">
					<fieldset class="mbaio-lt-radios mbaio-lt-radios--inline">
						<legend><?php esc_html_e( 'Tempo (Laufband)', 'mediabees-all-in-one' ); ?></legend>
						<?php foreach ( Config::speeds() as $key => $speed ) : ?>
							<label class="mbaio-lt-radio"><input type="radio" name="<?php echo esc_attr( $f ); ?>[speed]" value="<?php echo esc_attr( $key ); ?>" data-px="<?php echo (int) $speed['px']; ?>" <?php checked( $key, $s['speed'] ); ?> /> <?php echo esc_html( $speed['label'] ); ?></label>
						<?php endforeach; ?>
					</fieldset>
				</div>

				<?php
				Admin_Ui::toggle(
					array(
						'id'          => 'mbaio-lt-dismissible',
						'name'        => $f . '[dismissible]',
						'label'       => __( 'Besucher dürfen die Leiste schließen (×)', 'mediabees-all-in-one' ),
						'description' => __( 'Sie kommt beim nächsten Besuch oder bei einem neuen Text wieder.', 'mediabees-all-in-one' ),
						'checked'     => ! empty( $s['dismissible'] ),
					)
				);
				?>
			<?php Admin_Ui::card_end(); ?>

			<?php if ( Config::can_manage_placement() ) : ?>
				<section class="mbaio-card" id="mbaio-lt-placement" aria-labelledby="mbaio-lt-placement-title">
					<h2 class="mbaio-card__title" id="mbaio-lt-placement-title"><?php esc_html_e( 'Platzierung', 'mediabees-all-in-one' ); ?> <span class="mbaio-lt-admin-only"><?php esc_html_e( 'nur für Administratoren sichtbar', 'mediabees-all-in-one' ); ?></span></h2>
					<fieldset class="mbaio-lt-radios">
						<legend class="screen-reader-text"><?php esc_html_e( 'Platzierung', 'mediabees-all-in-one' ); ?></legend>
						<label class="mbaio-lt-radio"><input type="radio" name="<?php echo esc_attr( $f ); ?>[placement]" value="auto" <?php checked( 'auto', $s['placement'] ); ?> /> <?php esc_html_e( 'Automatisch ganz oben auf jeder Seite', 'mediabees-all-in-one' ); ?></label>
						<label class="mbaio-lt-radio"><input type="radio" name="<?php echo esc_attr( $f ); ?>[placement]" value="shortcode" <?php checked( 'shortcode', $s['placement'] ); ?> /> <?php esc_html_e( 'Nur per Shortcode (z. B. im klebenden Elementor-Header)', 'mediabees-all-in-one' ); ?></label>
					</fieldset>
					<div class="mbaio-lt-shortcode">
						<label class="mbaio-lt-label" for="mbaio-lt-shortcode"><?php esc_html_e( 'Shortcode', 'mediabees-all-in-one' ); ?></label>
						<input type="text" id="mbaio-lt-shortcode" readonly value="[mediabees_lauftext]" aria-describedby="mbaio-lt-shortcode-desc" />
					</div>
					<p class="mbaio-setting__desc" id="mbaio-lt-shortcode-desc"><?php esc_html_e( 'In Elementor ein „Shortcode“-Widget an die gewünschte Stelle ziehen und [mediabees_lauftext] eintragen. Im Editor ist immer eine Vorschau zu sehen; auf der Website erscheint die Leiste nur, wenn sie AN ist und „Nur per Shortcode“ gewählt ist. Der alte Shortcode [hinweisleiste] funktioniert weiterhin.', 'mediabees-all-in-one' ); ?></p>
				</section>
			<?php endif; ?>
		</form>
		<?php
		Admin_Ui::page_end();
	}
}
