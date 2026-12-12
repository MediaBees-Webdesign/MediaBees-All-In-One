<?php
/**
 * Einstellungsseite des Moduls „Sicherheit“.
 *
 * @package MediaBees\AIO
 */

namespace MediaBees\AIO\Modules\Security;

use MediaBees\AIO\Admin_Dashboard;
use MediaBees\AIO\Admin_Ui;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Sicherheits-Einstellungen.
 */
final class Settings_Page {

	/**
	 * Seiten-Slug.
	 */
	public const SLUG = 'mbaio-security';

	/**
	 * Gruppe für die Settings API.
	 */
	private const GROUP = 'mbaio_security_group';

	/**
	 * Hooks registrieren.
	 */
	public function register(): void {
		add_action( 'admin_menu', array( $this, 'add_page' ), 20 );
		add_action( 'admin_init', array( $this, 'register_setting' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue' ), 20 );
		add_action( 'admin_post_' . self::UNLOCK_ACTION, array( $this, 'handle_unlock' ) );
		add_action( 'admin_post_' . self::CLEAR_ACTION, array( $this, 'handle_clear' ) );
		add_action( 'admin_post_' . self::CHECK_ACTION, array( $this, 'handle_headers_check' ) );
	}

	/**
	 * Aktion „Header prüfen“.
	 */
	private const CHECK_ACTION = 'mbaio_headers_check';

	/**
	 * Aktion „IP entsperren“.
	 */
	private const UNLOCK_ACTION = 'mbaio_login_unlock';

	/**
	 * Aktion „Protokoll leeren“.
	 */
	private const CLEAR_ACTION = 'mbaio_login_clear';

	/**
	 * Zurück zur Seite mit Meldung.
	 *
	 * @param string $message Meldung.
	 */
	private static function back( string $message ): void {
		add_settings_error( Security_Module::SETTINGS_OPTION, 'mbaio_login_guard', esc_html( $message ), 'success' );
		set_transient( 'settings_errors', get_settings_errors(), 30 );
		wp_safe_redirect( add_query_arg( array( 'settings-updated' => 'true' ), Admin_Dashboard::page_url( self::SLUG ) ) . '#mbaio-sec-guard-status' );
		exit;
	}

	/**
	 * IP entsperren.
	 */
	public function handle_unlock(): void {
		if ( ! current_user_can( Admin_Dashboard::CAPABILITY ) ) {
			wp_die( esc_html__( 'Du hast keine Berechtigung für diese Aktion.', 'mediabees-all-in-one' ), 403 );
		}
		check_admin_referer( self::UNLOCK_ACTION );
		$ip = isset( $_POST['ip'] ) && is_string( $_POST['ip'] ) ? sanitize_text_field( wp_unslash( $_POST['ip'] ) ) : '';
		if ( filter_var( $ip, FILTER_VALIDATE_IP ) ) {
			Login_Guard::unlock( $ip );
			/* translators: %s: IP-Adresse */
			self::back( sprintf( __( 'Die Sperre für %s wurde aufgehoben.', 'mediabees-all-in-one' ), $ip ) );
		}
		self::back( __( 'Keine gültige IP-Adresse.', 'mediabees-all-in-one' ) );
	}

	/**
	 * Protokoll leeren.
	 */
	public function handle_clear(): void {
		if ( ! current_user_can( Admin_Dashboard::CAPABILITY ) ) {
			wp_die( esc_html__( 'Du hast keine Berechtigung für diese Aktion.', 'mediabees-all-in-one' ), 403 );
		}
		check_admin_referer( self::CLEAR_ACTION );
		Login_Guard::clear_log();
		self::back( __( 'Das Protokoll wurde geleert.', 'mediabees-all-in-one' ) );
	}

	/**
	 * Zeile mit Zahlenfeld.
	 *
	 * @param string               $key      Schlüssel.
	 * @param string               $label    Beschriftung.
	 * @param string               $desc     Beschreibung.
	 * @param string               $unit     Einheit.
	 * @param array<string, mixed> $settings Einstellungen.
	 */
	private static function number_row( string $key, string $label, string $desc, string $unit, array $settings ): void {
		$limit = Security_Module::GUARD_LIMITS[ $key ];
		$id    = 'mbaio-sec-' . str_replace( '_', '-', $key );
		?>
		<div class="mbaio-setting">
			<div class="mbaio-setting__text">
				<label class="mbaio-setting__label" for="<?php echo esc_attr( $id ); ?>"><?php echo esc_html( $label ); ?></label>
				<p class="mbaio-setting__desc" id="<?php echo esc_attr( $id ); ?>-desc">
					<?php
					echo esc_html( $desc ) . ' ';
					/* translators: 1: Minimum, 2: Maximum, 3: Einheit, 4: Standard */
					echo esc_html( sprintf( __( '(%1$d bis %2$d %3$s, empfohlen: %4$d)', 'mediabees-all-in-one' ), $limit[0], $limit[1], $unit, $limit[2] ) );
					?>
				</p>
			</div>
			<span class="mbaio-number">
				<input type="number" id="<?php echo esc_attr( $id ); ?>" name="<?php echo esc_attr( Security_Module::SETTINGS_OPTION . '[' . $key . ']' ); ?>" value="<?php echo esc_attr( (string) $settings[ $key ] ); ?>" min="<?php echo esc_attr( (string) $limit[0] ); ?>" max="<?php echo esc_attr( (string) $limit[1] ); ?>" step="1" inputmode="numeric" required aria-describedby="<?php echo esc_attr( $id ); ?>-desc" />
				<span aria-hidden="true"><?php echo esc_html( $unit ); ?></span>
			</span>
		</div>
		<?php
	}

	/**
	 * Skript und CSS nur auf dieser Seite.
	 */
	public function enqueue(): void {
		$page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Nur Lesen.
		if ( self::SLUG !== $page ) {
			return;
		}
		wp_enqueue_script( 'mbaio-security-admin', MBAIO_URL . 'modules/security/assets/security-admin.js', array(), MBAIO_VERSION, true );
		wp_add_inline_style(
			'mbaio-admin',
			'.mbaio-slug{display:flex;flex:0 1 26rem;align-items:stretch;max-width:100%;min-width:0}'
			. '.mbaio-slug__prefix{display:flex;align-items:center;padding:0 10px;border:1px solid var(--mbaio-border-strong);border-right:0;border-radius:var(--mbaio-radius-sm) 0 0 var(--mbaio-radius-sm);background:var(--mbaio-surface-2);color:var(--mbaio-muted);font-size:13px;white-space:nowrap;max-width:55%;overflow:hidden;text-overflow:ellipsis}'
			. '.mbaio-wrap .mbaio-slug .mbaio-input-wide{flex:1 1 auto;width:auto;min-width:6rem;border-radius:0 var(--mbaio-radius-sm) var(--mbaio-radius-sm) 0}'
			. '.mbaio-wrap input:disabled{opacity:.75;cursor:not-allowed}'
			. '.mbaio-login-tools{display:flex;flex-wrap:wrap;gap:8px;margin:0 0 16px}'
			. '.mbaio-login-url{margin:16px 0;padding:14px 16px;border:1px solid var(--mbaio-accent-line);border-radius:var(--mbaio-radius-sm);background:var(--mbaio-accent-soft)}'
			. '.mbaio-wrap .mbaio-login-url__label{margin:0 0 6px;color:var(--mbaio-ink);font-weight:600}'
			. '.mbaio-login-url__row{display:flex;flex-wrap:wrap;gap:8px 16px;align-items:center}'
			. '.mbaio-login-url__link{font-size:15px;word-break:break-all}'
			. '.mbaio-wrap .mbaio-login-url p.mbaio-setting__desc{margin:8px 0 0}'
			. '.mbaio-wrap textarea.mbaio-sec-allowlist{width:100%;max-width:26rem;min-height:96px;font-family:ui-monospace,SFMono-Regular,Menlo,Consolas,monospace;font-size:13px}'
			. '.mbaio-sec-myip{display:flex;flex-wrap:wrap;gap:8px 12px;align-items:center;margin:8px 0 0}'
			. '.mbaio-sec-kpi{display:flex;flex-wrap:wrap;gap:12px;margin:0 0 16px}'
			. '.mbaio-sec-kpi div{min-width:150px;padding:12px 14px;border:1px solid var(--mbaio-border);border-radius:var(--mbaio-radius-sm);background:var(--mbaio-surface-2)}'
			. '.mbaio-sec-kpi dt{color:var(--mbaio-muted);font-size:12px}'
			. '.mbaio-sec-kpi dd{margin:2px 0 0;color:var(--mbaio-ink);font-size:22px;font-weight:600;font-variant-numeric:tabular-nums}'
			. '.mbaio-sec-event{display:inline-block;padding:2px 8px;border-radius:999px;background:var(--mbaio-surface-2);font-size:12px;white-space:nowrap}'
			. '.mbaio-sec-event--lockout,.mbaio-sec-event--lockout_long{background:rgba(248,99,104,.16);color:#ffb4b6}'
			. '.mbaio-sec-event--unlocked{background:rgba(74,222,128,.14);color:#9be7b5}'
			. '.mbaio-sec-inline-form{display:inline;margin:0}'
			. '.mbaio-sec-headers-tools{display:flex;flex-wrap:wrap;gap:8px;align-items:center;margin:0 0 12px}'
			. '.mbaio-sec-hsts{margin-top:4px;padding-top:4px;border-top:1px solid var(--mbaio-border)}'
			. '.mbaio-sec-check-meta{margin:14px 0 8px}'
			. '.mbaio-sec-hdr-value{font-family:ui-monospace,SFMono-Regular,Menlo,Consolas,monospace;font-size:12px;overflow-wrap:anywhere}'
			. '.mbaio-sec-hdr--ok,.mbaio-sec-hdr--removed{background:rgba(74,222,128,.14);color:#9be7b5}'
			. '.mbaio-sec-hdr--missing,.mbaio-sec-hdr--present{background:rgba(248,99,104,.16);color:#ffb4b6}'
			. '.mbaio-sec-hdr--duplicate,.mbaio-sec-hdr--different{background:rgba(247,197,8,.16);color:#f7d55a}'
			. '.mbaio-sec-htaccess{margin-top:8px;padding-top:12px;border-top:1px solid var(--mbaio-border)}'
			. '.mbaio-sec-htaccess .mbaio-notice{margin:8px 0}'
			. '.mbaio-wrap textarea.mbaio-sec-nginx{width:100%;max-width:none;min-height:150px;font-family:ui-monospace,SFMono-Regular,Menlo,Consolas,monospace;font-size:12.5px}'
			. '.mbaio-sec-subtitle{margin:20px 0 8px;color:var(--mbaio-ink);font-size:14px;font-weight:600}'
			. '@media (max-width:782px){.mbaio-slug{flex-basis:100%}}'
		);
	}

	/**
	 * Unterseite (unsichtbar im Menü).
	 */
	public function add_page(): void {
		add_submenu_page(
			Admin_Dashboard::HIDDEN_PARENT,
			__( 'Sicherheit – MB All-In-One', 'mediabees-all-in-one' ),
			__( 'Sicherheit', 'mediabees-all-in-one' ),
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
			Security_Module::SETTINGS_OPTION,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( Security_Module::class, 'sanitize_settings' ),
				'show_in_rest'      => false,
			)
		);
	}

	/**
	 * Seite ausgeben.
	 */
	public function render(): void {
		if ( ! current_user_can( Admin_Dashboard::CAPABILITY ) ) {
			wp_die( esc_html__( 'Du hast keine Berechtigung für diese Seite.', 'mediabees-all-in-one' ), 403 );
		}

		$settings  = Security_Module::settings();
		$option    = Security_Module::SETTINGS_OPTION;
		$available = Login_Slug::available();
		$login_url = $settings['custom_login'] && $available ? Login_Slug::url_for( $settings['login_slug'] ) : '';
		$plain     = '' === (string) get_option( 'permalink_structure' );
		$prefix    = $plain ? home_url( '/' ) . '?' : trailingslashit( home_url( '/' ) );

		Admin_Ui::page_start(
			__( 'Sicherheit', 'mediabees-all-in-one' ),
			__( 'Jede Funktion lässt sich einzeln ein- und ausschalten. Beim Ausschalten ist alles sofort wieder wie vorher.', 'mediabees-all-in-one' )
		);

		if ( Disable_Xmlrpc::needs_xmlrpc() ) {
			Admin_Ui::notice( 'warning', __( 'Jetpack ist aktiv. Jetpack braucht XML-RPC für die Verbindung zu WordPress.com – schalte XML-RPC nur ab, wenn du Jetpack nicht nutzt.', 'mediabees-all-in-one' ) );
		}
		?>
		<?php Admin_Ui::form_open(); ?>
			<?php settings_fields( self::GROUP ); ?>

			<?php
			Admin_Ui::card_start(
				'mbaio-sec-login',
				__( 'Anmeldung', 'mediabees-all-in-one' ),
				__( 'Bots probieren rund um die Uhr Passwörter unter /wp-login.php aus. Mit einer eigenen Adresse laufen diese Angriffe ins Leere und belasten den Server weniger. Ein sicheres Passwort ersetzt das nicht.', 'mediabees-all-in-one' )
			);

			if ( is_multisite() ) {
				Admin_Ui::notice( 'info', __( 'Bei Multisite-Installationen ist diese Funktion nicht verfügbar.', 'mediabees-all-in-one' ) );
			} elseif ( Login_Slug::disabled_by_constant() ) {
				Admin_Ui::notice( 'warning', __( 'Die eigene Login-Adresse ist per wp-config.php abgeschaltet (MBAIO_DISABLE_LOGIN_SLUG). Die Anmeldung läuft wieder über /wp-login.php. Entferne die Zeile, um die Funktion wieder zu nutzen.', 'mediabees-all-in-one' ) );
			} elseif ( $settings['custom_login'] ) {
				$conflict = Login_Slug::validate( $settings['login_slug'] );
				if ( null !== $conflict ) {
					Admin_Ui::notice( 'warning', $conflict );
				}
			}

			if ( '' !== $login_url ) :
				?>
				<div class="mbaio-login-url">
					<p class="mbaio-login-url__label"><?php esc_html_e( 'Deine Anmeldung ist jetzt hier:', 'mediabees-all-in-one' ); ?></p>
					<div class="mbaio-login-url__row">
						<a class="mbaio-link mbaio-login-url__link" id="mbaio-sec-login-url" href="<?php echo esc_url( $login_url ); ?>"><?php echo esc_html( $login_url ); ?></a>
						<button type="button" class="button mbaio-button-ghost" id="mbaio-sec-copy" data-copy="<?php echo esc_attr( $login_url ); ?>" data-done="<?php esc_attr_e( 'Adresse kopiert.', 'mediabees-all-in-one' ); ?>" data-failed="<?php esc_attr_e( 'Kopieren nicht möglich – bitte die Adresse markieren und kopieren.', 'mediabees-all-in-one' ); ?>" hidden><?php esc_html_e( 'Adresse kopieren', 'mediabees-all-in-one' ); ?></button>
					</div>
					<p class="mbaio-setting__desc"><?php esc_html_e( 'Speichere sie als Lesezeichen und gib sie allen weiter, die sich anmelden. /wp-login.php und /wp-admin zeigen nicht angemeldeten Besuchern jetzt „Seite nicht gefunden“.', 'mediabees-all-in-one' ); ?></p>
					<p class="screen-reader-text" id="mbaio-sec-copy-status" role="status" aria-live="polite"></p>
				</div>
				<?php
			endif;

			if ( $available ) :
				Admin_Ui::toggle(
					array(
						'id'          => 'mbaio-sec-custom-login',
						'name'        => $option . '[custom_login]',
						'label'       => __( 'Eigene Login-Adresse verwenden', 'mediabees-all-in-one' ),
						'description' => __( 'Die Anmeldeseite ist dann nur noch unter der Adresse unten erreichbar. Links in E-Mails (z. B. „Passwort vergessen“) und Anmelde-Formulare passen sich automatisch an. Wo ein Anmelde-Link oder -Formular öffentlich auf der Website steht, ist die Adresse dort sichtbar.', 'mediabees-all-in-one' ),
						'checked'     => $settings['custom_login'],
					)
				);
			?>
			<div class="mbaio-setting mbaio-setting--field">
				<div class="mbaio-setting__text">
					<label class="mbaio-setting__label" for="mbaio-sec-login-slug"><?php esc_html_e( 'Neue Login-Adresse', 'mediabees-all-in-one' ); ?></label>
					<p class="mbaio-setting__desc" id="mbaio-sec-login-slug-desc">
						<?php
						/* translators: 1: Mindestlänge, 2: Höchstlänge */
						echo esc_html( sprintf( __( '%1$d bis %2$d Zeichen: Kleinbuchstaben, Ziffern und Bindestriche. Wähle etwas, das man nicht errät – also nicht „login“ oder „admin“.', 'mediabees-all-in-one' ), Login_Slug::MIN_LENGTH, Login_Slug::MAX_LENGTH ) );
						?>
					</p>
				</div>
				<div class="mbaio-slug">
					<span class="mbaio-slug__prefix" aria-hidden="true" title="<?php echo esc_attr( $prefix ); ?>"><?php echo esc_html( $prefix ); ?></span>
					<input
						type="text"
						id="mbaio-sec-login-slug"
						class="mbaio-input-wide"
						name="<?php echo esc_attr( $option ); ?>[login_slug]"
						value="<?php echo esc_attr( $settings['login_slug'] ); ?>"
						maxlength="<?php echo (int) Login_Slug::MAX_LENGTH; ?>"
						placeholder="<?php echo esc_attr( Login_Slug::suggestion() ); ?>"
						autocomplete="off"
						autocapitalize="off"
						spellcheck="false"
						aria-describedby="mbaio-sec-login-slug-desc"
					/>
				</div>
			</div>
			<div class="mbaio-login-tools">
				<button type="button" class="button mbaio-button-ghost" id="mbaio-sec-suggest" data-done="<?php esc_attr_e( 'Zufällige Adresse eingetragen.', 'mediabees-all-in-one' ); ?>" hidden><?php esc_html_e( 'Zufällige Adresse vorschlagen', 'mediabees-all-in-one' ); ?></button>
			</div>
			<?php else : ?>
				<?php // Werte erhalten, solange die Funktion hier nicht nutzbar ist. ?>
				<input type="hidden" name="<?php echo esc_attr( $option ); ?>[custom_login]" value="<?php echo $settings['custom_login'] ? '1' : ''; ?>" />
				<input type="hidden" name="<?php echo esc_attr( $option ); ?>[login_slug]" value="<?php echo esc_attr( $settings['login_slug'] ); ?>" />
			<?php endif; ?>
			<?php
			Admin_Ui::toggle(
				array(
					'id'          => 'mbaio-sec-admin-shortcut',
					'name'        => $option . '[admin_shortcut]',
					'label'       => __( 'Kurzadresse /admin zur Anmeldung', 'mediabees-all-in-one' ),
					/* translators: %s: Adresse */
					'description' => sprintf( __( 'Wer %s aufruft, landet auf der Anmeldeseite – angemeldet direkt im Dashboard. Praktisch zum Merken für Kunden. Gibt es eine Seite „admin“, bleibt diese erreichbar.', 'mediabees-all-in-one' ), untrailingslashit( home_url( '/' . Admin_Shortcut::PATH ) ) ),
					'checked'     => $settings['admin_shortcut'],
				)
			);
			if ( $settings['admin_shortcut'] && '' !== $login_url ) {
				Admin_Ui::notice( 'warning', __( 'Achtung: Zusammen mit der eigenen Login-Adresse verrät /admin diese Adresse – Bots probieren /admin genauso wie /wp-login.php. Der Schutz der eigenen Login-Adresse ist damit weitgehend aufgehoben.', 'mediabees-all-in-one' ) );
			}
			if ( '' === (string) get_option( 'permalink_structure' ) ) {
				Admin_Ui::notice( 'info', __( 'Die Kurzadresse funktioniert nur mit „sprechenden“ Permalinks (Einstellungen → Permalinks, z. B. „Beitragsname“).', 'mediabees-all-in-one' ) );
			}
			?>
			<details class="mbaio-details">
				<summary><?php esc_html_e( 'Adresse vergessen? So kommst du wieder rein', 'mediabees-all-in-one' ); ?></summary>
				<p class="mbaio-setting__desc"><?php esc_html_e( 'Trage per FTP oder im Dateimanager des Hosters diese Zeile in die Datei wp-config.php ein (oberhalb von „That’s all, stop editing!“). Danach gilt wieder /wp-login.php:', 'mediabees-all-in-one' ); ?></p>
				<pre class="mbaio-code">define( 'MBAIO_DISABLE_LOGIN_SLUG', true );</pre>
				<p class="mbaio-setting__desc"><?php esc_html_e( 'Nach der Anmeldung die Adresse hier nachsehen und die Zeile wieder entfernen. Alternativ hilft es, den Plugin-Ordner per FTP kurz umzubenennen.', 'mediabees-all-in-one' ); ?></p>
			</details>
			<?php Admin_Ui::card_end(); ?>

			<?php $this->render_guard_settings( $settings ); ?>

			<?php $this->render_headers_settings( $settings ); ?>

			<?php Admin_Ui::card_start( 'mbaio-sec-traces', __( 'Spuren verwischen', 'mediabees-all-in-one' ) ); ?>
				<?php
				Admin_Ui::toggle(
					array(
						'id'          => 'mbaio-sec-hide-version',
						'name'        => $option . '[hide_version]',
						'label'       => __( 'WordPress-Version verstecken', 'mediabees-all-in-one' ),
						'description' => __( 'Entfernt die Versionsnummer aus dem Quelltext, den Feeds und den Adressen von Skripten und Stylesheets. Angreifer erkennen so nicht auf einen Blick, ob eine Lücke passt. Elementor nennt seine eigene Version im Quelltext; das lässt sich unter Elementor → Einstellungen → Erweitert → „Generator-Tag“ abschalten.', 'mediabees-all-in-one' ),
						'checked'     => $settings['hide_version'],
					)
				);
				Admin_Ui::toggle(
					array(
						'id'          => 'mbaio-sec-hide-usernames',
						'name'        => $option . '[hide_usernames]',
						'label'       => __( 'Benutzernamen verbergen', 'mediabees-all-in-one' ),
						'description' => __( 'Für Websites ohne Autorenseiten: Autorenarchive (/author/name/ und ?author=1) liefern „Seite nicht gefunden“, Autoren-Links führen zur Startseite, die Benutzerliste der REST-Schnittstelle ist für nicht angemeldete Besucher gesperrt, und die Benutzer-Sitemap entfällt. So erfahren Angreifer keine Benutzernamen für Passwort-Angriffe.', 'mediabees-all-in-one' ),
						'checked'     => $settings['hide_usernames'],
					)
				);
				?>
			<?php Admin_Ui::card_end(); ?>

			<?php Admin_Ui::card_start( 'mbaio-sec-interfaces', __( 'Schnittstellen', 'mediabees-all-in-one' ) ); ?>
				<?php
				Admin_Ui::toggle(
					array(
						'id'          => 'mbaio-sec-xmlrpc',
						'name'        => $option . '[disable_xmlrpc]',
						'label'       => __( 'XML-RPC abschalten', 'mediabees-all-in-one' ),
						'description' => __( 'Sperrt die alte Schnittstelle xmlrpc.php, die oft für Passwort-Angriffe und Pingback-Spam missbraucht wird. Elementor, der Editor und die REST-API funktionieren weiter. Nur nötig, wenn z. B. Jetpack oder die alte WordPress-App genutzt wird.', 'mediabees-all-in-one' ),
						'checked'     => $settings['disable_xmlrpc'],
					)
				);
				Admin_Ui::toggle(
					array(
						'id'          => 'mbaio-sec-feeds',
						'name'        => $option . '[disable_feeds]',
						'label'       => __( 'Feeds abschalten', 'mediabees-all-in-one' ),
						'description' => __( 'Schaltet alle RSS-, Atom- und RDF-Feeds ab – für Beiträge, Kategorien, Schlagwörter, Kommentare, Autoren und Suche – und entfernt die Feed-Links aus dem Seitenkopf. Wer eine Feed-Adresse aufruft, landet dauerhaft (301) auf der passenden Seite. Nicht einschalten, wenn z. B. ein Newsletter-Tool (RSS-to-E-Mail), eine App oder ein Nachrichtendienst den Feed abruft.', 'mediabees-all-in-one' ),
						'checked'     => $settings['disable_feeds'],
					)
				);
				Admin_Ui::toggle(
					array(
						'id'          => 'mbaio-sec-embeds',
						'name'        => $option . '[disable_embeds]',
						'label'       => __( 'Einbettungen abschalten', 'mediabees-all-in-one' ),
						'description' => __( 'Andere Websites können eure Seiten nicht mehr als Vorschau-Karte einbetten; auf dieser Website werden nur noch bekannte Anbieter wie YouTube, Vimeo oder Spotify eingebettet. Das zugehörige Skript (wp-embed) und der Block „WordPress einbetten“ entfallen. Elementor-Video-Widgets sind nicht betroffen.', 'mediabees-all-in-one' ),
						'checked'     => $settings['disable_embeds'],
					)
				);
				?>
			<?php Admin_Ui::card_end(); ?>

		</form>
		<?php
		$this->render_headers_check( $settings );
		if ( $settings['login_guard'] ) {
			$this->render_guard_status();
		}
		Admin_Ui::page_end();
	}

	/**
	 * Karte „Login-Schutz“ (Teil des Formulars).
	 *
	 * @param array<string, mixed> $settings Einstellungen.
	 */
	private function render_guard_settings( array $settings ): void {
		$option = Security_Module::SETTINGS_OPTION;
		$my_ip  = \MediaBees\AIO\Client_Ip::get();
		Admin_Ui::card_start(
			'mbaio-sec-guard',
			__( 'Login-Schutz', 'mediabees-all-in-one' ),
			__( 'Sperrt eine IP-Adresse nach zu vielen falschen Passwörtern für eine Weile. Gilt für die Anmeldeseite, Anmelde-Formulare von Plugins, XML-RPC und App-Passwörter. Die Fehlermeldung verrät nicht mehr, ob ein Benutzername existiert.', 'mediabees-all-in-one' )
		);
		if ( Login_Guard::disabled_by_constant() ) {
			Admin_Ui::notice( 'warning', __( 'Der Login-Schutz ist per wp-config.php abgeschaltet (MBAIO_DISABLE_LOGIN_GUARD). Entferne die Zeile, um ihn wieder zu nutzen.', 'mediabees-all-in-one' ) );
		}
		Admin_Ui::toggle(
			array(
				'id'          => 'mbaio-sec-login-guard',
				'name'        => $option . '[login_guard]',
				'label'       => __( 'Login-Schutz aktivieren', 'mediabees-all-in-one' ),
				'description' => __( 'Empfohlen. Wer sich vertippt, wird nicht gleich ausgesperrt – automatisierte Passwort-Angriffe kommen aber praktisch nicht weiter.', 'mediabees-all-in-one' ),
				'checked'     => $settings['login_guard'],
			)
		);
		self::number_row( 'login_attempts', __( 'Fehlversuche bis zur Sperre', 'mediabees-all-in-one' ), __( 'So viele falsche Anmeldungen sind erlaubt, bevor die IP-Adresse gesperrt wird.', 'mediabees-all-in-one' ), __( 'Versuche', 'mediabees-all-in-one' ), $settings );
		self::number_row( 'login_window', __( 'Zeitfenster', 'mediabees-all-in-one' ), __( 'Innerhalb dieser Zeit werden die Fehlversuche gezählt.', 'mediabees-all-in-one' ), __( 'Minuten', 'mediabees-all-in-one' ), $settings );
		self::number_row( 'login_lockout', __( 'Dauer der Sperre', 'mediabees-all-in-one' ), __( 'So lange kann sich die gesperrte IP-Adresse nicht anmelden – auch nicht mit dem richtigen Passwort.', 'mediabees-all-in-one' ), __( 'Minuten', 'mediabees-all-in-one' ), $settings );
		self::number_row( 'login_long_after', __( 'Lange Sperre ab', 'mediabees-all-in-one' ), __( 'Wird eine IP-Adresse innerhalb von 24 Stunden so oft gesperrt, greift die lange Sperre.', 'mediabees-all-in-one' ), __( 'Sperren', 'mediabees-all-in-one' ), $settings );
		self::number_row( 'login_long_hours', __( 'Dauer der langen Sperre', 'mediabees-all-in-one' ), __( 'Gegen hartnäckige Bots.', 'mediabees-all-in-one' ), __( 'Stunden', 'mediabees-all-in-one' ), $settings );
		?>
		<div class="mbaio-setting mbaio-setting--field">
			<div class="mbaio-setting__text">
				<label class="mbaio-setting__label" for="mbaio-sec-allowlist"><?php esc_html_e( 'Freigabeliste', 'mediabees-all-in-one' ); ?></label>
				<p class="mbaio-setting__desc" id="mbaio-sec-allowlist-desc"><?php esc_html_e( 'Diese IP-Adressen werden nie gesperrt, z. B. euer Büro. Eine Adresse oder ein Netz (z. B. 203.0.113.0/24) pro Zeile.', 'mediabees-all-in-one' ); ?></p>
			</div>
			<div>
				<textarea id="mbaio-sec-allowlist" class="mbaio-textarea mbaio-sec-allowlist" name="<?php echo esc_attr( $option ); ?>[login_allowlist]" rows="4" spellcheck="false" autocomplete="off" aria-describedby="mbaio-sec-allowlist-desc"><?php echo esc_textarea( implode( "\n", (array) $settings['login_allowlist'] ) ); ?></textarea>
				<?php if ( '' !== $my_ip ) : ?>
					<p class="mbaio-sec-myip">
						<span>
							<?php
							/* translators: %s: IP-Adresse */
							echo esc_html( sprintf( __( 'Deine aktuelle IP-Adresse: %s', 'mediabees-all-in-one' ), $my_ip ) );
							?>
						</span>
						<button type="button" class="button mbaio-button-ghost" id="mbaio-sec-add-ip" data-ip="<?php echo esc_attr( $my_ip ); ?>" data-done="<?php esc_attr_e( 'Eingetragen – bitte speichern.', 'mediabees-all-in-one' ); ?>" hidden><?php esc_html_e( 'Eintragen', 'mediabees-all-in-one' ); ?></button>
						<span class="screen-reader-text" id="mbaio-sec-add-ip-status" role="status"></span>
					</p>
				<?php endif; ?>
			</div>
		</div>
		<details class="mbaio-details">
			<summary><?php esc_html_e( 'Selbst ausgesperrt? So kommst du wieder rein', 'mediabees-all-in-one' ); ?></summary>
			<p class="mbaio-setting__desc"><?php esc_html_e( 'Warte, bis die Sperre abgelaufen ist, oder melde dich aus einem anderen Netz an (z. B. Handy ohne WLAN). Sofort hilft diese Zeile in der wp-config.php (oberhalb von „That’s all, stop editing!“):', 'mediabees-all-in-one' ); ?></p>
			<pre class="mbaio-code">define( 'MBAIO_DISABLE_LOGIN_GUARD', true );</pre>
			<p class="mbaio-setting__desc"><?php esc_html_e( 'Nach der Anmeldung die Sperre hier aufheben, die eigene IP-Adresse in die Freigabeliste eintragen und die Zeile wieder entfernen.', 'mediabees-all-in-one' ); ?></p>
		</details>
		<?php
		Admin_Ui::card_end();
	}

	/**
	 * Karte mit gesperrten IPs und Protokoll (eigene kleine Formulare).
	 */
	private function render_guard_status(): void {
		Login_Guard::maybe_install();
		$locked = Login_Guard::locked();
		$recent = Login_Guard::recent( 50 );
		$labels = array(
			'failed'       => __( 'Fehlversuch', 'mediabees-all-in-one' ),
			'lockout'      => __( 'Gesperrt', 'mediabees-all-in-one' ),
			'lockout_long' => __( 'Lange gesperrt', 'mediabees-all-in-one' ),
			'blocked'      => __( 'Abgewiesen (gesperrt)', 'mediabees-all-in-one' ),
			'unlocked'     => __( 'Entsperrt', 'mediabees-all-in-one' ),
		);
		$format = get_option( 'date_format' ) . ' ' . get_option( 'time_format' );

		Admin_Ui::card_start(
			'mbaio-sec-guard-status',
			__( 'Gesperrte IP-Adressen und Protokoll', 'mediabees-all-in-one' ),
			/* translators: %d: Tage */
			sprintf( __( 'Gespeichert werden IP-Adresse, Zeitpunkt und eingegebener Benutzername fehlgeschlagener Anmeldungen – zum Schutz vor Angriffen und höchstens %d Tage lang.', 'mediabees-all-in-one' ), Login_Guard::LOG_DAYS )
		);
		?>
		<dl class="mbaio-sec-kpi">
			<div><dt><?php esc_html_e( 'Fehlversuche (24 Stunden)', 'mediabees-all-in-one' ); ?></dt><dd><?php echo esc_html( number_format_i18n( Login_Guard::failures_24h() ) ); ?></dd></div>
			<div><dt><?php esc_html_e( 'Aktuell gesperrt', 'mediabees-all-in-one' ); ?></dt><dd><?php echo esc_html( number_format_i18n( count( $locked ) ) ); ?></dd></div>
		</dl>

		<h3 class="mbaio-sec-subtitle"><?php esc_html_e( 'Aktuell gesperrt', 'mediabees-all-in-one' ); ?></h3>
		<?php if ( ! $locked ) : ?>
			<p class="mbaio-card__desc"><?php esc_html_e( 'Zurzeit ist keine IP-Adresse gesperrt.', 'mediabees-all-in-one' ); ?></p>
		<?php else : ?>
			<div class="mbaio-table-wrap">
				<table class="mbaio-table">
					<caption class="screen-reader-text"><?php esc_html_e( 'Gesperrte IP-Adressen', 'mediabees-all-in-one' ); ?></caption>
					<thead><tr><th scope="col"><?php esc_html_e( 'IP-Adresse', 'mediabees-all-in-one' ); ?></th><th scope="col"><?php esc_html_e( 'Gesperrt bis', 'mediabees-all-in-one' ); ?></th><th scope="col"><?php esc_html_e( 'Zuletzt versuchter Benutzername', 'mediabees-all-in-one' ); ?></th><th scope="col"><span class="screen-reader-text"><?php esc_html_e( 'Aktion', 'mediabees-all-in-one' ); ?></span></th></tr></thead>
					<tbody>
						<?php foreach ( $locked as $row ) : ?>
							<tr>
								<td><code><?php echo esc_html( (string) $row['ip'] ); ?></code></td>
								<td><?php echo esc_html( wp_date( $format, (int) $row['locked_until'] ) ); ?></td>
								<td><?php echo esc_html( '' !== (string) $row['last_user'] ? (string) $row['last_user'] : '–' ); ?></td>
								<td>
									<form class="mbaio-sec-inline-form" method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
										<input type="hidden" name="action" value="<?php echo esc_attr( self::UNLOCK_ACTION ); ?>" />
										<input type="hidden" name="ip" value="<?php echo esc_attr( (string) $row['ip'] ); ?>" />
										<?php wp_nonce_field( self::UNLOCK_ACTION ); ?>
										<button type="submit" class="button mbaio-button-ghost">
											<?php esc_html_e( 'Entsperren', 'mediabees-all-in-one' ); ?>
											<span class="screen-reader-text"><?php echo esc_html( (string) $row['ip'] ); ?></span>
										</button>
									</form>
								</td>
							</tr>
						<?php endforeach; ?>
					</tbody>
				</table>
			</div>
		<?php endif; ?>

		<h3 class="mbaio-sec-subtitle"><?php esc_html_e( 'Letzte Ereignisse', 'mediabees-all-in-one' ); ?></h3>
		<?php if ( ! $recent ) : ?>
			<p class="mbaio-card__desc"><?php esc_html_e( 'Noch keine fehlgeschlagenen Anmeldungen.', 'mediabees-all-in-one' ); ?></p>
		<?php else : ?>
			<div class="mbaio-table-wrap">
				<table class="mbaio-table">
					<caption class="screen-reader-text"><?php esc_html_e( 'Letzte Ereignisse des Login-Schutzes', 'mediabees-all-in-one' ); ?></caption>
					<thead><tr><th scope="col"><?php esc_html_e( 'Zeitpunkt', 'mediabees-all-in-one' ); ?></th><th scope="col"><?php esc_html_e( 'IP-Adresse', 'mediabees-all-in-one' ); ?></th><th scope="col"><?php esc_html_e( 'Benutzername', 'mediabees-all-in-one' ); ?></th><th scope="col"><?php esc_html_e( 'Ereignis', 'mediabees-all-in-one' ); ?></th></tr></thead>
					<tbody>
						<?php foreach ( $recent as $row ) : ?>
							<?php $event = (string) $row['event']; ?>
							<tr>
								<td><?php echo esc_html( wp_date( $format, (int) $row['time'] ) ); ?></td>
								<td><code><?php echo esc_html( (string) $row['ip'] ); ?></code></td>
								<td><?php echo esc_html( '' !== (string) $row['username'] ? (string) $row['username'] : '–' ); ?></td>
								<td><span class="mbaio-sec-event mbaio-sec-event--<?php echo esc_attr( sanitize_key( $event ) ); ?>"><?php echo esc_html( $labels[ $event ] ?? $event ); ?></span></td>
							</tr>
						<?php endforeach; ?>
					</tbody>
				</table>
			</div>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="margin-top:12px">
				<input type="hidden" name="action" value="<?php echo esc_attr( self::CLEAR_ACTION ); ?>" />
				<?php wp_nonce_field( self::CLEAR_ACTION ); ?>
				<button type="submit" class="button mbaio-button-ghost"><?php esc_html_e( 'Protokoll leeren', 'mediabees-all-in-one' ); ?></button>
			</form>
		<?php endif; ?>
		<?php
		Admin_Ui::card_end();
	}

	/**
	 * Header-Prüfung starten (Startseite abrufen).
	 */
	public function handle_headers_check(): void {
		if ( ! current_user_can( Admin_Dashboard::CAPABILITY ) ) {
			wp_die( esc_html__( 'Du hast keine Berechtigung für diese Aktion.', 'mediabees-all-in-one' ), 403 );
		}
		check_admin_referer( self::CHECK_ACTION );
		set_transient( 'mbaio_headers_check_' . get_current_user_id(), Security_Headers::check( Security_Module::settings() ), HOUR_IN_SECONDS );
		wp_safe_redirect( Admin_Dashboard::page_url( self::SLUG ) . '#mbaio-sec-headers-check' );
		exit;
	}

	/**
	 * Karte „Security-Header“ (Teil des Formulars).
	 *
	 * @param array<string, mixed> $settings Einstellungen.
	 */
	private function render_headers_settings( array $settings ): void {
		$option = Security_Module::SETTINGS_OPTION;
		Admin_Ui::card_start(
			'mbaio-sec-headers',
			__( 'Security-Header', 'mediabees-all-in-one' ),
			__( 'Kleine Anweisungen an den Browser, die bei jeder Seite mitgeschickt werden. Sie schließen typische Angriffswege und verbessern die Bewertung bei Prüf-Diensten wie securityheaders.com. Updates und sichere Passwörter ersetzen sie nicht.', 'mediabees-all-in-one' )
		);
		?>
		<p class="mbaio-sec-headers-tools">
			<button type="button" class="button mbaio-button-ghost" id="mbaio-sec-headers-recommended" data-done="<?php esc_attr_e( 'Empfohlene Header eingeschaltet – bitte speichern.', 'mediabees-all-in-one' ); ?>" hidden><?php esc_html_e( 'Empfohlene Einstellung übernehmen', 'mediabees-all-in-one' ); ?></button>
			<span class="screen-reader-text" id="mbaio-sec-headers-status" role="status"></span>
		</p>
		<?php
		$toggles = array(
			'hdr_nosniff'     => array( __( 'Dateityp nicht erraten lassen (X-Content-Type-Options)', 'mediabees-all-in-one' ), __( 'Der Browser behandelt Dateien nur als das, was sie laut Server sind – z. B. wird ein hochgeladenes Bild nie als Skript ausgeführt. Ohne Nebenwirkungen.', 'mediabees-all-in-one' ) ),
			'hdr_referrer'    => array( __( 'Weniger Daten an fremde Seiten (Referrer-Policy)', 'mediabees-all-in-one' ), __( 'Klickt jemand auf einen externen Link, erfährt die Zielseite nur eure Domain, nicht die genaue Unterseite. Ohne Nebenwirkungen.', 'mediabees-all-in-one' ) ),
			'hdr_frame'       => array( __( 'Einbetten in fremde Seiten verhindern (X-Frame-Options)', 'mediabees-all-in-one' ), __( 'Schützt vor „Clickjacking“, bei dem eure Seite unsichtbar über eine fremde gelegt wird. Der Elementor-Editor funktioniert weiter. Nicht einschalten, wenn Seiten bewusst auf anderen Domains eingebettet werden (z. B. ein Formular per iFrame).', 'mediabees-all-in-one' ) ),
			'hdr_permissions' => array( __( 'Browser-Funktionen sperren (Permissions-Policy)', 'mediabees-all-in-one' ), __( 'Kamera, Mikrofon, Standort, USB und Werbe-Themen (Topics) sind gesperrt – auch für eingebettete Inhalte. Vollbild und Autoplay für YouTube/Vimeo sowie Apple Pay/Google Pay bleiben erlaubt. Nicht einschalten, wenn die Website den Standort des Besuchers abfragt (z. B. Filialfinder).', 'mediabees-all-in-one' ) ),
			'hdr_csp'         => array( __( 'Grundschutz per Content-Security-Policy', 'mediabees-all-in-one' ), __( 'Nur die harmlosen Teile: Inhalte über unverschlüsseltes HTTP werden auf HTTPS umgestellt, veraltete Plugins (<object>/<embed>) und das Umbiegen von Adressen über <base> sind gesperrt, Einbetten nur auf der eigenen Domain (zusammen mit der Funktion oben). Skripte, Schriften und Elementor bleiben unberührt.', 'mediabees-all-in-one' ) ),
			'hdr_powered_by'  => array( __( 'PHP-Version verbergen (X-Powered-By entfernen)', 'mediabees-all-in-one' ), __( 'Der Server verrät nicht mehr, welche PHP-Version läuft. Ohne Nebenwirkungen.', 'mediabees-all-in-one' ) ),
		);
		foreach ( $toggles as $key => $text ) {
			Admin_Ui::toggle(
				array(
					'id'          => 'mbaio-sec-' . str_replace( '_', '-', $key ),
					'name'        => $option . '[' . $key . ']',
					'label'       => $text[0],
					'description' => $text[1],
					'checked'     => ! empty( $settings[ $key ] ),
				)
			);
		}
		?>
		<div class="mbaio-sec-hsts">
			<?php
			if ( ! is_ssl() && 0 !== strpos( home_url(), 'https://' ) ) {
				Admin_Ui::notice( 'info', __( 'Die Website läuft nicht über HTTPS – HSTS wird deshalb nicht gesendet.', 'mediabees-all-in-one' ) );
			}
			Admin_Ui::toggle(
				array(
					'id'          => 'mbaio-sec-hdr-hsts',
					'name'        => $option . '[hdr_hsts]',
					'label'       => __( 'Immer HTTPS erzwingen (HSTS)', 'mediabees-all-in-one' ),
					'description' => __( 'Der Browser merkt sich, dass die Website nur über HTTPS aufgerufen werden darf, und ruft sie nie mehr unverschlüsselt auf. Achtung: Fällt das SSL-Zertifikat aus, ist die Website für Besucher nicht erreichbar, bis es erneuert ist – das lässt sich während der Laufzeit nicht abschalten. Deshalb mit kurzer Laufzeit testen und erst dann erhöhen.', 'mediabees-all-in-one' ),
					'checked'     => ! empty( $settings['hdr_hsts'] ),
				)
			);
			$ages = array(
				300      => __( '5 Minuten (zum Testen)', 'mediabees-all-in-one' ),
				86400    => __( '1 Tag', 'mediabees-all-in-one' ),
				2592000  => __( '30 Tage', 'mediabees-all-in-one' ),
				31536000 => __( '1 Jahr (empfohlen, wenn alles läuft)', 'mediabees-all-in-one' ),
			);
			?>
			<div class="mbaio-setting">
				<div class="mbaio-setting__text">
					<label class="mbaio-setting__label" for="mbaio-sec-hsts-age"><?php esc_html_e( 'Laufzeit von HSTS', 'mediabees-all-in-one' ); ?></label>
					<p class="mbaio-setting__desc" id="mbaio-sec-hsts-age-desc"><?php esc_html_e( 'So lange merkt sich der Browser die Regel nach dem letzten Besuch.', 'mediabees-all-in-one' ); ?></p>
				</div>
				<select id="mbaio-sec-hsts-age" class="mbaio-select" name="<?php echo esc_attr( $option ); ?>[hsts_max_age]" aria-describedby="mbaio-sec-hsts-age-desc">
					<?php foreach ( $ages as $value => $label ) : ?>
						<option value="<?php echo esc_attr( (string) $value ); ?>" <?php selected( (int) $settings['hsts_max_age'], $value ); ?>><?php echo esc_html( $label ); ?></option>
					<?php endforeach; ?>
				</select>
			</div>
			<?php
			Admin_Ui::toggle(
				array(
					'id'          => 'mbaio-sec-hsts-subdomains',
					'name'        => $option . '[hsts_subdomains]',
					'label'       => __( 'HSTS auch für Subdomains', 'mediabees-all-in-one' ),
					'description' => __( 'Nur einschalten, wenn wirklich alle Subdomains (z. B. shop., mail., alt.) ein gültiges SSL-Zertifikat haben – sonst sind sie nicht mehr erreichbar.', 'mediabees-all-in-one' ),
					'checked'     => ! empty( $settings['hsts_subdomains'] ),
				)
			);
			?>
		</div>
		<?php $this->render_htaccess_setting( $settings ); ?>
		<?php
		Admin_Ui::card_end();
	}

	/**
	 * Schalter „Header auch über die .htaccess setzen“ mit Zustand.
	 *
	 * @param array<string, mixed> $settings Einstellungen.
	 */
	private function render_htaccess_setting( array $settings ): void {
		$option = Security_Module::SETTINGS_OPTION;
		$reason = Htaccess_Headers::unavailable_reason();
		$cache  = Htaccess_Headers::cache_plugin();
		$on     = ! empty( $settings['hdr_htaccess'] );
		$notice = get_option( Htaccess_Headers::NOTICE_OPTION, '' );
		$desc   = __( 'Für Websites mit Cache-Plugin (z. B. WP Fastest Cache): Gecachte Seiten kommen ohne PHP vom Webserver – dann fehlen die Header. Das Plugin trägt sie zusätzlich als markierten Block in die .htaccess ein, passend zu den Schaltern oben. Vor jeder Änderung wird der alte Stand gemerkt; meldet die Website danach einen Fehler, wird er sofort wiederhergestellt. Beim Ausschalten, Modul aus oder Deaktivieren wird der Block wieder entfernt.', 'mediabees-all-in-one' );
		?>
		<div class="mbaio-sec-htaccess" id="mbaio-sec-htaccess">
			<?php
			if ( is_string( $notice ) && '' !== $notice ) {
				Admin_Ui::notice( 'warning', $notice );
			}
			if ( null !== $cache && ! $on && null === $reason ) {
				/* translators: %s: Name des Cache-Plugins */
				Admin_Ui::notice( 'info', sprintf( __( '%s ist aktiv. Damit die Header auch bei gecachten Seiten ankommen, diese Funktion einschalten.', 'mediabees-all-in-one' ), $cache ) );
			}
			Admin_Ui::toggle(
				array(
					'id'          => 'mbaio-sec-hdr-htaccess',
					'name'        => $option . '[hdr_htaccess]',
					'label'       => __( 'Header auch über die .htaccess setzen (für Caching-Plugins)', 'mediabees-all-in-one' ),
					'description' => $desc,
					'checked'     => $on,
				)
			);
			if ( null !== $reason ) {
				Admin_Ui::notice( 'info', $reason );
			} elseif ( $on ) {
				if ( Htaccess_Headers::is_current( $settings ) ) {
					Admin_Ui::notice( 'success', __( 'Der Block steht aktuell in der .htaccess. Nach Änderungen den Seiten-Cache leeren und unten „Header jetzt prüfen“.', 'mediabees-all-in-one' ) );
				} elseif ( Security_Headers::any( $settings ) ) {
					Admin_Ui::notice( 'warning', __( 'Der Block in der .htaccess fehlt oder ist veraltet. Einmal speichern, dann wird er neu eingetragen.', 'mediabees-all-in-one' ) );
				}
			}
			?>
		</div>
		<?php
	}

	/**
	 * Karte „Header prüfen“ und nginx-Block (eigenes Formular).
	 *
	 * @param array<string, mixed> $settings Einstellungen.
	 */
	private function render_headers_check( array $settings ): void {
		$result = get_transient( 'mbaio_headers_check_' . get_current_user_id() );
		$labels = array(
			'ok'        => __( 'kommt an', 'mediabees-all-in-one' ),
			'missing'   => __( 'fehlt', 'mediabees-all-in-one' ),
			'duplicate' => __( 'doppelt', 'mediabees-all-in-one' ),
			'different' => __( 'anderer Wert', 'mediabees-all-in-one' ),
			'off'       => __( 'aus', 'mediabees-all-in-one' ),
			'info'      => __( 'vom Server gesetzt', 'mediabees-all-in-one' ),
			'present'   => __( 'noch sichtbar', 'mediabees-all-in-one' ),
			'removed'   => __( 'nicht sichtbar', 'mediabees-all-in-one' ),
		);
		Admin_Ui::card_start(
			'mbaio-sec-headers-check',
			__( 'Header prüfen', 'mediabees-all-in-one' ),
			__( 'Ruft die Startseite so ab wie ein Besucher und zeigt, welche Header wirklich ankommen. Wichtig, weil Cache-Plugins, der Hoster oder Cloudflare Header weglassen oder zusätzlich setzen können. Nach dem Speichern ggf. erst den Seiten-Cache leeren.', 'mediabees-all-in-one' )
		);
		?>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<input type="hidden" name="action" value="<?php echo esc_attr( self::CHECK_ACTION ); ?>" />
			<?php wp_nonce_field( self::CHECK_ACTION ); ?>
			<button type="submit" class="button mbaio-button"><?php esc_html_e( 'Header jetzt prüfen', 'mediabees-all-in-one' ); ?></button>
		</form>
		<?php if ( is_array( $result ) ) : ?>
			<?php if ( ! empty( $result['error'] ) ) : ?>
				<?php
				/* translators: %s: Fehlermeldung */
				Admin_Ui::notice( 'warning', sprintf( __( 'Die Startseite konnte vom Server aus nicht abgerufen werden (%s). Manche Hoster blockieren solche Abrufe – dann bitte mit securityheaders.com prüfen.', 'mediabees-all-in-one' ), (string) $result['error'] ) );
				?>
			<?php else : ?>
				<p class="mbaio-setting__desc mbaio-sec-check-meta">
					<?php
					/* translators: 1: Adresse, 2: HTTP-Status, 3: Zeitpunkt */
					echo esc_html( sprintf( __( 'Geprüft: %1$s (Status %2$d) am %3$s', 'mediabees-all-in-one' ), (string) $result['url'], (int) $result['code'], wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), (int) $result['time'] ) ) );
					?>
				</p>
				<div class="mbaio-table-wrap">
					<table class="mbaio-table">
						<caption class="screen-reader-text"><?php esc_html_e( 'Ergebnis der Header-Prüfung', 'mediabees-all-in-one' ); ?></caption>
						<thead><tr><th scope="col"><?php esc_html_e( 'Header', 'mediabees-all-in-one' ); ?></th><th scope="col"><?php esc_html_e( 'Status', 'mediabees-all-in-one' ); ?></th><th scope="col"><?php esc_html_e( 'Empfangen', 'mediabees-all-in-one' ); ?></th></tr></thead>
						<tbody>
							<?php foreach ( (array) $result['rows'] as $row ) : ?>
								<?php $status = (string) $row['status']; ?>
								<tr>
									<th scope="row"><code><?php echo esc_html( (string) $row['name'] ); ?></code></th>
									<td><span class="mbaio-sec-event mbaio-sec-hdr--<?php echo esc_attr( sanitize_key( $status ) ); ?>"><?php echo esc_html( $labels[ $status ] ?? $status ); ?></span></td>
									<td class="mbaio-sec-hdr-value"><?php echo $row['got'] ? esc_html( implode( ' | ', (array) $row['got'] ) ) : '–'; ?></td>
								</tr>
							<?php endforeach; ?>
						</tbody>
					</table>
				</div>
				<?php
				$statuses = wp_list_pluck( (array) $result['rows'], 'status' );
				if ( in_array( 'missing', $statuses, true ) ) {
					if ( empty( $settings['hdr_htaccess'] ) && null === Htaccess_Headers::unavailable_reason() ) {
						Admin_Ui::notice( 'warning', __( 'Eingeschaltete Header fehlen. Meist liefert ein Cache-Plugin die Seite ohne PHP aus. Lösung: oben „Header auch über die .htaccess setzen“ einschalten, speichern, Seiten-Cache leeren und erneut prüfen.', 'mediabees-all-in-one' ) );
					} else {
						Admin_Ui::notice( 'warning', __( 'Eingeschaltete Header fehlen. Meist liefert ein Cache die Seite ohne PHP aus. Erst den Seiten-Cache leeren und erneut prüfen; fehlen sie dann noch, den nginx-Block unten beim Hoster eintragen lassen.', 'mediabees-all-in-one' ) );
					}
				}
				if ( in_array( 'duplicate', $statuses, true ) || in_array( 'different', $statuses, true ) ) {
					Admin_Ui::notice( 'info', __( 'Einige Header kommen doppelt oder mit anderem Wert an – vermutlich setzt der Hoster oder Cloudflare sie zusätzlich. Dann den Header hier ausschalten oder beim Hoster entfernen lassen.', 'mediabees-all-in-one' ) );
				}
				?>
			<?php endif; ?>
		<?php endif; ?>

		<?php if ( Security_Headers::any( $settings ) ) : ?>
			<h3 class="mbaio-sec-subtitle"><?php esc_html_e( 'Für nginx und Seiten-Cache', 'mediabees-all-in-one' ); ?></h3>
			<p class="mbaio-setting__desc"><?php esc_html_e( 'Liefert ein Cache-Plugin Seiten direkt über den Webserver aus, kann das Plugin dort keine Header setzen. Diesen Block mit den aktuellen Einstellungen kann der Hoster in die nginx-Konfiguration der Website eintragen – dann gelten die Header auch für gecachte Seiten, Bilder und Dateien.', 'mediabees-all-in-one' ); ?></p>
			<label class="screen-reader-text" for="mbaio-sec-nginx"><?php esc_html_e( 'nginx-Konfiguration', 'mediabees-all-in-one' ); ?></label>
			<textarea id="mbaio-sec-nginx" class="mbaio-textarea mbaio-sec-nginx" rows="8" readonly spellcheck="false"><?php echo esc_textarea( Security_Headers::nginx( $settings ) ); ?></textarea>
			<p class="mbaio-sec-headers-tools">
				<button type="button" class="button mbaio-button-ghost" id="mbaio-sec-nginx-copy" data-done="<?php esc_attr_e( 'Kopiert', 'mediabees-all-in-one' ); ?>" hidden><?php esc_html_e( 'Kopieren', 'mediabees-all-in-one' ); ?></button>
				<span class="screen-reader-text" id="mbaio-sec-nginx-status" role="status"></span>
			</p>
		<?php endif; ?>
		<?php
		Admin_Ui::card_end();
	}
}
