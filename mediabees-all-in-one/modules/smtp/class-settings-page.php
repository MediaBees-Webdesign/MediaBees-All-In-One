<?php
/**
 * Einstellungsseite des Moduls „SMTP“.
 *
 * @package MediaBees\AIO
 */

namespace MediaBees\AIO\Modules\Smtp;

use MediaBees\AIO\Admin_Dashboard;
use MediaBees\AIO\Admin_Ui;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * SMTP-Einstellungen.
 */
final class Settings_Page {

	/**
	 * Seiten-Slug.
	 */
	public const SLUG = 'mbaio-smtp';

	/**
	 * Gruppe für die Settings API.
	 */
	private const GROUP = 'mbaio_smtp_group';

	/**
	 * Aktionen für admin-post.php.
	 */
	public const ACTION_TEST      = 'mbaio_smtp_test';
	public const ACTION_LOG_CLEAR = 'mbaio_smtp_log_clear';

	/**
	 * Einträge pro Seite im Protokoll.
	 */
	private const PER_PAGE = 50;

	/**
	 * Hooks registrieren.
	 */
	public function register(): void {
		add_action( 'admin_menu', array( $this, 'add_page' ), 20 );
		add_action( 'admin_init', array( $this, 'register_setting' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue' ), 20 );
		add_action( 'admin_post_' . self::ACTION_TEST, array( $this, 'handle_test' ) );
		add_action( 'admin_post_' . self::ACTION_LOG_CLEAR, array( $this, 'handle_log_clear' ) );
	}

	/**
	 * Unterseite (unsichtbar im Menü).
	 */
	public function add_page(): void {
		add_submenu_page(
			Admin_Dashboard::HIDDEN_PARENT,
			__( 'SMTP – MB All-In-One', 'mediabees-all-in-one' ),
			__( 'SMTP', 'mediabees-all-in-one' ),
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
			Smtp_Module::SETTINGS_OPTION,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( Smtp_Module::class, 'sanitize_settings' ),
				'show_in_rest'      => false,
			)
		);
	}

	/**
	 * Skript (Port-Vorschlag, Rückfragen) nur auf dieser Seite.
	 */
	public function enqueue(): void {
		$page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Nur Lesen.
		if ( self::SLUG !== $page ) {
			return;
		}
		wp_enqueue_script( 'mbaio-smtp-admin', MBAIO_URL . 'modules/smtp/assets/smtp-admin.js', array(), MBAIO_VERSION, true );
		wp_add_inline_style(
			'mbaio-admin',
			'.mbaio-wrap .mbaio-input-port{flex:none;width:7rem;min-height:36px;padding:0 10px;text-align:right}'
			. '.mbaio-wrap input:disabled{opacity:.75;cursor:not-allowed}'
			. '.mbaio-smtp-clear{display:flex;margin:-6px 0 12px}'
			. '.mbaio-smtp-pass-state{font-weight:600;color:var(--mbaio-text)}'
			. '.mbaio-smtp-pass-state--saved,.mbaio-smtp-pass-state--constant{color:var(--mbaio-success)}'
			. '.mbaio-smtp-pass-state--broken,.mbaio-smtp-pass-state--mismatch{color:var(--mbaio-danger)}'
			. '.mbaio-smtp-test .mbaio-setting__label{display:block;margin:4px 0 8px}'
			. '.mbaio-smtp-test__row{display:flex;flex-wrap:wrap;gap:10px;align-items:center}'
			. '.mbaio-smtp-error{display:block;margin-top:4px;color:var(--mbaio-muted);font-size:12px}'
		);
	}

	/**
	 * URL dieser Seite.
	 *
	 * @param array<string, scalar> $args   Parameter.
	 * @param string                $anchor Sprungmarke.
	 */
	private static function url( array $args = array(), string $anchor = '' ): string {
		$url = Admin_Dashboard::page_url( self::SLUG );
		if ( $args ) {
			$url = add_query_arg( array_map( 'rawurlencode', array_map( 'strval', $args ) ), $url );
		}
		return '' !== $anchor ? $url . '#' . $anchor : $url;
	}

	/**
	 * Name des Zwischenspeichers für das Testergebnis (pro Benutzer).
	 */
	private static function test_transient(): string {
		return 'mbaio_smtp_test_' . get_current_user_id();
	}

	/**
	 * Rechte und Nonce prüfen.
	 *
	 * @param string $action Aktion.
	 */
	private static function verify( string $action ): void {
		if ( ! current_user_can( Admin_Dashboard::CAPABILITY ) ) {
			wp_die( esc_html__( 'Du hast keine Berechtigung für diese Aktion.', 'mediabees-all-in-one' ), 403 );
		}
		check_admin_referer( $action );
	}

	/**
	 * Test-E-Mail senden.
	 */
	public function handle_test(): void {
		self::verify( self::ACTION_TEST );
		$to = isset( $_POST['mbaio_test_to'] ) ? sanitize_email( wp_unslash( $_POST['mbaio_test_to'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- verify() prüft die Nonce.

		$result = array(
			'to'         => $to,
			'success'    => false,
			'message'    => '',
			'transcript' => array(),
		);

		if ( ! is_email( $to ) ) {
			$result['message'] = __( 'Bitte gib eine gültige E-Mail-Adresse an.', 'mediabees-all-in-one' );
		} else {
			$error   = null;
			$catcher = static function ( $wp_error ) use ( &$error ) {
				$error = $wp_error;
			};
			add_action( 'wp_mail_failed', $catcher );
			Mailer::start_transcript();

			$config  = Smtp_Module::config();
			$subject = sprintf(
				/* translators: %s: Name der Website */
				__( 'Test-E-Mail von %s', 'mediabees-all-in-one' ),
				wp_specialchars_decode( (string) get_bloginfo( 'name' ), ENT_QUOTES )
			);
			$body = __( 'Hallo,', 'mediabees-all-in-one' ) . "\n\n"
				. __( 'diese Test-E-Mail wurde vom Modul „SMTP“ in MB All-In-One verschickt. Wenn du sie liest, funktioniert der Versand.', 'mediabees-all-in-one' ) . "\n\n"
				/* translators: %s: Server oder „Server der Website“ */
				. sprintf( __( 'Versand über: %s', 'mediabees-all-in-one' ), '' !== $config['host'] ? $config['host'] . ':' . $config['port'] : __( 'Server der Website (PHP mail)', 'mediabees-all-in-one' ) ) . "\n"
				. home_url( '/' ) . "\n";

			$sent = wp_mail( $to, $subject, $body );

			$result['transcript'] = Mailer::stop_transcript();
			remove_action( 'wp_mail_failed', $catcher );

			if ( $sent ) {
				$result['success'] = true;
				/* translators: %s: E-Mail-Adresse */
				$result['message'] = sprintf( __( 'Die Test-E-Mail wurde an %s übergeben. Bitte prüfe das Postfach (auch den Spam-Ordner).', 'mediabees-all-in-one' ), $to );
			} else {
				$detail = $error instanceof \WP_Error ? $error->get_error_message() : '';
				/* translators: %s: Fehlermeldung */
				$result['message'] = '' !== $detail ? sprintf( __( 'Die Test-E-Mail konnte nicht gesendet werden: %s', 'mediabees-all-in-one' ), $detail ) : __( 'Die Test-E-Mail konnte nicht gesendet werden.', 'mediabees-all-in-one' );
			}
		}

		set_transient( self::test_transient(), $result, 10 * MINUTE_IN_SECONDS );
		wp_safe_redirect( self::url( array(), 'mbaio-smtp-test' ) );
		exit;
	}

	/**
	 * Protokoll leeren.
	 */
	public function handle_log_clear(): void {
		self::verify( self::ACTION_LOG_CLEAR );
		Mail_Log::maybe_install();
		Mail_Log::clear();
		add_settings_error( 'mbaio_smtp', 'mbaio_smtp_log', esc_html__( 'Das Versandprotokoll wurde geleert.', 'mediabees-all-in-one' ), 'success' );
		set_transient( 'settings_errors', get_settings_errors(), 30 );
		wp_safe_redirect( self::url( array( 'settings-updated' => 'true' ), 'mbaio-smtp-log' ) );
		exit;
	}

	/**
	 * Mailserver auf demselben Rechner?
	 *
	 * @param string $host Host.
	 */
	private static function is_local_host( string $host ): bool {
		return in_array( strtolower( trim( $host, '[]' ) ), array( 'localhost', '127.0.0.1', '::1' ), true );
	}

	/**
	 * Textfeld-Zeile.
	 *
	 * @param array<string, mixed> $args id, name, label, value, type, desc, locked, attrs, class.
	 */
	private static function field( array $args ): void {
		$id     = (string) $args['id'];
		$locked = ! empty( $args['locked'] );
		$desc   = (string) ( $args['desc'] ?? '' );
		if ( $locked ) {
			$desc = trim( $desc . ' ' . ( is_multisite() ? __( 'Bei Multisite nur über die wp-config.php einstellbar.', 'mediabees-all-in-one' ) : __( 'Festgelegt in der wp-config.php.', 'mediabees-all-in-one' ) ) );
		}
		?>
		<div class="mbaio-setting mbaio-setting--field">
			<div class="mbaio-setting__text">
				<label class="mbaio-setting__label" for="<?php echo esc_attr( $id ); ?>"><?php echo esc_html( (string) $args['label'] ); ?></label>
				<?php if ( '' !== $desc ) : ?>
					<p class="mbaio-setting__desc" id="<?php echo esc_attr( $id ); ?>-desc"><?php echo esc_html( $desc ); ?></p>
				<?php endif; ?>
			</div>
			<input
				type="<?php echo esc_attr( (string) ( $args['type'] ?? 'text' ) ); ?>"
				id="<?php echo esc_attr( $id ); ?>"
				class="<?php echo esc_attr( (string) ( $args['class'] ?? 'mbaio-input-wide' ) ); ?>"
				<?php if ( ! $locked ) : ?>
					name="<?php echo esc_attr( (string) $args['name'] ); ?>"
				<?php endif; ?>
				value="<?php echo esc_attr( (string) $args['value'] ); ?>"
				<?php echo '' !== $desc ? 'aria-describedby="' . esc_attr( $id ) . '-desc"' : ''; ?>
				<?php disabled( $locked ); ?>
				<?php echo isset( $args['attrs'] ) ? $args['attrs'] : ''; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Feste Attribute aus diesem Code. ?>
			/>
		</div>
		<?php
		if ( $locked && isset( $args['keep'] ) ) {
			// Gespeicherten Wert behalten, falls die Konstante später entfernt wird.
			echo '<input type="hidden" name="' . esc_attr( (string) $args['name'] ) . '" value="' . esc_attr( (string) $args['keep'] ) . '" />';
		}
	}

	/**
	 * Seite ausgeben.
	 */
	public function render(): void {
		if ( ! current_user_can( Admin_Dashboard::CAPABILITY ) ) {
			wp_die( esc_html__( 'Du hast keine Berechtigung für diese Seite.', 'mediabees-all-in-one' ), 403 );
		}
		Mail_Log::maybe_install();

		$s      = Smtp_Module::settings();
		$config = Smtp_Module::config();
		$locked = $config['locked'];
		$o      = Smtp_Module::SETTINGS_OPTION;
		$state  = Smtp_Module::password_state();
		$other  = Smtp_Module::other_plugin();

		Admin_Ui::page_start(
			__( 'SMTP', 'mediabees-all-in-one' ),
			__( 'Legt Absendername und -adresse fest und verschickt die E-Mails der Website auf Wunsch über einen SMTP-Server. So landen Formular- und System-E-Mails zuverlässig im Postfach statt im Spam.', 'mediabees-all-in-one' )
		);

		if ( null !== $other ) {
			/* translators: %s: Plugin-Name */
			Admin_Ui::notice( 'warning', sprintf( __( 'Das Plugin „%s“ ist ebenfalls aktiv. Zwei Mail-Plugins stören sich gegenseitig – bitte nur eines verwenden.', 'mediabees-all-in-one' ), $other ) );
		}
		if ( 'none' === $config['security'] && '' !== $config['username'] && '' !== $config['host'] && ! self::is_local_host( $config['host'] ) ) {
			Admin_Ui::notice( 'warning', __( 'Sicherheit „Keine“ mit Anmeldung: Benutzername und Passwort werden unverschlüsselt übertragen. Bitte SSL oder TLS wählen.', 'mediabees-all-in-one' ) );
		}
		if ( ! defined( 'AUTH_KEY' ) || ! defined( 'SECURE_AUTH_KEY' ) || false !== strpos( (string) AUTH_KEY, 'put your unique phrase' ) || strlen( (string) AUTH_KEY ) < 32 ) {
			Admin_Ui::notice( 'warning', __( 'In der wp-config.php fehlen eigene Sicherheitsschlüssel (AUTH_KEY usw.). Das SMTP-Passwort ist dann schwächer geschützt – bitte Schlüssel ergänzen oder das Passwort per MBAIO_SMTP_PASS in der wp-config.php festlegen.', 'mediabees-all-in-one' ) );
		}
		?>
		<?php Admin_Ui::form_open(); ?>
			<?php settings_fields( self::GROUP ); ?>

			<?php Admin_Ui::card_start( 'mbaio-smtp-from', __( 'Absender', 'mediabees-all-in-one' ), __( 'Ersetzt den WordPress-Standard („WordPress“ <wordpress@…>). Plugins mit eigener Absenderangabe – z. B. Formulare – behalten ihre Angabe, außer „Absender erzwingen“ ist aktiv.', 'mediabees-all-in-one' ) ); ?>
				<?php
				self::field(
					array(
						'id'    => 'mbaio-smtp-from-name',
						'name'  => $o . '[from_name]',
						'label' => __( 'Name des Absenders', 'mediabees-all-in-one' ),
						'value' => $s['from_name'],
						'attrs' => 'maxlength="100" autocomplete="organization"',
					)
				);
				self::field(
					array(
						'id'    => 'mbaio-smtp-from-email',
						'name'  => $o . '[from_email]',
						'type'  => 'email',
						'label' => __( 'E-Mail-Adresse des Absenders', 'mediabees-all-in-one' ),
						'desc'  => __( 'Am besten eine Adresse der eigenen Domain, die auch zum SMTP-Konto gehört.', 'mediabees-all-in-one' ),
						'value' => $s['from_email'],
						'attrs' => 'autocomplete="email"',
					)
				);
				Admin_Ui::toggle(
					array(
						'id'          => 'mbaio-smtp-force',
						'name'        => $o . '[force_from]',
						'label'       => __( 'Absender erzwingen', 'mediabees-all-in-one' ),
						'description' => __( 'Name und Adresse oben gelten für alle E-Mails und überschreiben auch Angaben anderer Plugins.', 'mediabees-all-in-one' ),
						'checked'     => $s['force_from'],
					)
				);
				?>
			<?php Admin_Ui::card_end(); ?>

			<?php Admin_Ui::card_start( 'mbaio-smtp-server', __( 'SMTP-Server', 'mediabees-all-in-one' ), __( 'Ist ein Host eingetragen, werden alle E-Mails über diesen Server bzw. dieses Konto verschickt. Leer lassen, um weiter den Server der Website zu nutzen.', 'mediabees-all-in-one' ) ); ?>
				<?php
				self::field(
					array(
						'id'     => 'mbaio-smtp-host',
						'name'   => $o . '[host]',
						'label'  => __( 'Host', 'mediabees-all-in-one' ),
						'desc'   => __( 'z. B. smtp.ionos.de, smtp.strato.de, smtp-relay.brevo.com', 'mediabees-all-in-one' ),
						'value'  => $config['host'],
						'locked' => $locked['host'],
						'keep'   => $s['host'],
						'attrs'  => 'autocomplete="off" spellcheck="false" placeholder="smtp.example.de"',
					)
				);
				self::field(
					array(
						'id'     => 'mbaio-smtp-port',
						'name'   => $o . '[port]',
						'type'   => 'number',
						'class'  => 'mbaio-input-port',
						'label'  => __( 'Port', 'mediabees-all-in-one' ),
						'desc'   => __( 'Üblich: 587 bei TLS, 465 bei SSL.', 'mediabees-all-in-one' ),
						'value'  => $config['port'],
						'locked' => $locked['port'],
						'keep'   => $s['port'],
						'attrs'  => 'min="1" max="65535" step="1" inputmode="numeric"',
					)
				);
				?>
				<fieldset class="mbaio-field" id="mbaio-smtp-security">
					<legend class="mbaio-setting__label"><?php esc_html_e( 'Sicherheit', 'mediabees-all-in-one' ); ?></legend>
					<?php if ( $locked['security'] ) : ?>
						<p class="mbaio-setting__desc"><?php echo esc_html( is_multisite() ? __( 'Bei Multisite nur über die wp-config.php einstellbar.', 'mediabees-all-in-one' ) : __( 'Festgelegt in der wp-config.php.', 'mediabees-all-in-one' ) ); ?></p>
						<input type="hidden" name="<?php echo esc_attr( $o ); ?>[security]" value="<?php echo esc_attr( $s['security'] ); ?>" />
					<?php endif; ?>
					<div class="mbaio-choices">
						<?php
						$labels = array(
							'none' => __( 'Keine', 'mediabees-all-in-one' ),
							'ssl'  => __( 'SSL', 'mediabees-all-in-one' ),
							'tls'  => __( 'TLS (STARTTLS)', 'mediabees-all-in-one' ),
						);
						foreach ( $labels as $value => $label ) :
							?>
							<span class="mbaio-choice">
								<input type="radio" id="mbaio-smtp-sec-<?php echo esc_attr( $value ); ?>" <?php echo $locked['security'] ? '' : 'name="' . esc_attr( $o ) . '[security]"'; ?> value="<?php echo esc_attr( $value ); ?>" data-port="<?php echo esc_attr( (string) Smtp_Module::SECURITY_PORTS[ $value ] ); ?>" <?php checked( $config['security'], $value ); ?> <?php disabled( $locked['security'] ); ?> />
								<label for="mbaio-smtp-sec-<?php echo esc_attr( $value ); ?>"><?php echo esc_html( $label ); ?></label>
							</span>
						<?php endforeach; ?>
					</div>
				</fieldset>
				<?php
				self::field(
					array(
						'id'     => 'mbaio-smtp-user',
						'name'   => $o . '[username]',
						'label'  => __( 'Benutzername', 'mediabees-all-in-one' ),
						'desc'   => __( 'Meist die vollständige E-Mail-Adresse des Postfachs. Leer lassen, wenn der Server keine Anmeldung verlangt.', 'mediabees-all-in-one' ),
						'value'  => $config['username'],
						'locked' => $locked['username'],
						'keep'   => $s['username'],
						'attrs'  => 'autocomplete="off" spellcheck="false"',
					)
				);

				$states = array(
					'constant' => __( 'Status: aus der wp-config.php.', 'mediabees-all-in-one' ),
					'saved'    => __( 'Status: gespeichert (verschlüsselt).', 'mediabees-all-in-one' ),
					'broken'   => __( 'Status: Das gespeicherte Passwort kann nicht mehr entschlüsselt werden (die Sicherheitsschlüssel der wp-config.php wurden geändert). Bitte neu eingeben.', 'mediabees-all-in-one' ),
					'mismatch' => __( 'Status: Host, Benutzername oder Verschlüsselung wurden geändert – aus Sicherheitsgründen wird das gespeicherte Passwort dafür nicht verwendet. Bitte neu eingeben.', 'mediabees-all-in-one' ),
					'network'  => __( 'Bei Multisite nur über die wp-config.php einstellbar.', 'mediabees-all-in-one' ),
					'none'     => __( 'Status: kein Passwort gespeichert.', 'mediabees-all-in-one' ),
				);
				?>
				<div class="mbaio-setting mbaio-setting--field">
					<div class="mbaio-setting__text">
						<label class="mbaio-setting__label" for="mbaio-smtp-pass"><?php esc_html_e( 'Passwort', 'mediabees-all-in-one' ); ?></label>
						<p class="mbaio-setting__desc" id="mbaio-smtp-pass-desc">
							<?php
							if ( ! in_array( $state, array( 'constant', 'network' ), true ) ) {
								esc_html_e( 'Leer lassen, um das gespeicherte Passwort zu behalten. Es wird verschlüsselt gespeichert, nie angezeigt und nicht exportiert.', 'mediabees-all-in-one' );
								echo ' ';
							}
							echo '<strong class="mbaio-smtp-pass-state mbaio-smtp-pass-state--' . esc_attr( $state ) . '">' . esc_html( $states[ $state ] ) . '</strong>';
							?>
						</p>
					</div>
					<input type="password" id="mbaio-smtp-pass" class="mbaio-input-wide" <?php echo in_array( $state, array( 'constant', 'network' ), true ) ? 'disabled' : 'name="' . esc_attr( $o ) . '[password]"'; ?> value="" autocomplete="new-password" spellcheck="false" aria-describedby="mbaio-smtp-pass-desc" placeholder="<?php echo esc_attr( in_array( $state, array( 'saved', 'constant' ), true ) ? '••••••••' : '' ); ?>" />
				</div>
				<?php if ( in_array( $state, array( 'saved', 'broken', 'mismatch' ), true ) ) : ?>
					<p class="mbaio-choice mbaio-smtp-clear">
						<input type="checkbox" id="mbaio-smtp-pass-clear" name="<?php echo esc_attr( $o ); ?>[password_clear]" value="1" />
						<label for="mbaio-smtp-pass-clear"><?php esc_html_e( 'Gespeichertes Passwort löschen', 'mediabees-all-in-one' ); ?></label>
					</p>
				<?php endif; ?>
				<?php
				Admin_Ui::toggle(
					array(
						'id'          => 'mbaio-smtp-skip-ssl',
						'name'        => $o . '[skip_ssl_verify]',
						'label'       => __( 'SSL-Zertifikat nicht prüfen', 'mediabees-all-in-one' ),
						'description' => __( 'Unsicher, wenn die E-Mails übers Internet gehen. Nur für Sonderfälle, z. B. einen Mailserver im selben Netzwerk mit eigenem Zertifikat.', 'mediabees-all-in-one' ),
						'checked'     => $s['skip_ssl_verify'],
					)
				);
				Admin_Ui::toggle(
					array(
						'id'          => 'mbaio-smtp-debug',
						'name'        => $o . '[debug]',
						'label'       => __( 'Debug-Modus', 'mediabees-all-in-one' ),
						'description' => __( 'Schreibt den Dialog mit dem SMTP-Server in die debug.log von WordPress – ohne Passwort und ohne E-Mail-Inhalt. Nur zur Fehlersuche einschalten.', 'mediabees-all-in-one' ),
						'checked'     => $s['debug'],
					)
				);
				if ( $s['debug'] && ! ( defined( 'WP_DEBUG_LOG' ) && WP_DEBUG_LOG ) ) {
					Admin_Ui::notice( 'info', __( 'WP_DEBUG_LOG ist in der wp-config.php nicht aktiv – die Meldungen landen dann im Fehlerprotokoll des Servers statt in wp-content/debug.log.', 'mediabees-all-in-one' ) );
				}
				?>
				<details class="mbaio-details">
					<summary><?php esc_html_e( 'Zugangsdaten stattdessen in der wp-config.php festlegen', 'mediabees-all-in-one' ); ?></summary>
					<p class="mbaio-setting__desc"><?php esc_html_e( 'Festgelegte Werte haben Vorrang und erscheinen hier nur noch zur Ansicht. Alle Zeilen sind optional.', 'mediabees-all-in-one' ); ?></p>
					<pre class="mbaio-code"><?php echo esc_html( "define( 'MBAIO_SMTP_HOST', 'smtp.example.de' );\ndefine( 'MBAIO_SMTP_PORT', 587 );\ndefine( 'MBAIO_SMTP_SECURE', 'tls' ); // 'ssl', 'tls' oder ''\ndefine( 'MBAIO_SMTP_USER', 'info@example.de' );\ndefine( 'MBAIO_SMTP_PASS', 'geheim' );" ); ?></pre>
				</details>
			<?php Admin_Ui::card_end(); ?>

			<?php Admin_Ui::card_start( 'mbaio-smtp-log-settings', __( 'Versandprotokoll', 'mediabees-all-in-one' ) ); ?>
				<?php
				Admin_Ui::toggle(
					array(
						'id'          => 'mbaio-smtp-log-enabled',
						'name'        => $o . '[log_enabled]',
						'label'       => __( 'Versand protokollieren', 'mediabees-all-in-one' ),
						'description' => __( 'Speichert Datum, Empfänger, Betreff und Status jeder E-Mail – ohne Inhalt und Anhänge. Empfänger-Adressen sind personenbezogene Daten, daher werden Einträge automatisch gelöscht.', 'mediabees-all-in-one' ),
						'checked'     => $s['log_enabled'],
					)
				);
				?>
				<div class="mbaio-setting">
					<div class="mbaio-setting__text">
						<label class="mbaio-setting__label" for="mbaio-smtp-retention"><?php esc_html_e( 'Einträge aufbewahren', 'mediabees-all-in-one' ); ?></label>
						<p class="mbaio-setting__desc" id="mbaio-smtp-retention-desc"><?php esc_html_e( 'Anzahl der Tage, nach denen Einträge gelöscht werden (1 bis 365, Standard: 30).', 'mediabees-all-in-one' ); ?></p>
					</div>
					<span class="mbaio-number">
						<input type="number" id="mbaio-smtp-retention" name="<?php echo esc_attr( $o ); ?>[log_retention]" value="<?php echo esc_attr( (string) $s['log_retention'] ); ?>" min="1" max="365" step="1" required inputmode="numeric" aria-describedby="mbaio-smtp-retention-desc" />
						<span aria-hidden="true"><?php esc_html_e( 'Tage', 'mediabees-all-in-one' ); ?></span>
					</span>
				</div>
			<?php Admin_Ui::card_end(); ?>
		</form>

		<?php
		$this->render_test();
		$this->render_log( $s );
		Admin_Ui::page_end();
	}

	/**
	 * Karte „Test-E-Mail“.
	 */
	private function render_test(): void {
		$result = get_transient( self::test_transient() );
		if ( is_array( $result ) ) {
			delete_transient( self::test_transient() );
		}
		$to = is_array( $result ) && ! empty( $result['to'] ) ? (string) $result['to'] : (string) get_option( 'admin_email' );

		Admin_Ui::card_start( 'mbaio-smtp-test', __( 'Test-E-Mail', 'mediabees-all-in-one' ), __( 'Nach dem Speichern der Einstellungen oben hier prüfen, ob alles richtig eingerichtet ist.', 'mediabees-all-in-one' ) );

		if ( is_array( $result ) ) {
			echo '<div class="mbaio-notice mbaio-notice--' . ( ! empty( $result['success'] ) ? 'success' : 'error' ) . '" role="' . ( ! empty( $result['success'] ) ? 'status' : 'alert' ) . '"><span class="dashicons ' . ( ! empty( $result['success'] ) ? 'dashicons-yes-alt' : 'dashicons-warning' ) . '" aria-hidden="true"></span><p>' . esc_html( (string) $result['message'] ) . '</p></div>';
			if ( ! empty( $result['transcript'] ) && is_array( $result['transcript'] ) ) {
				?>
				<details class="mbaio-details" <?php echo empty( $result['success'] ) ? 'open' : ''; ?>>
					<summary><?php esc_html_e( 'Dialog mit dem SMTP-Server anzeigen', 'mediabees-all-in-one' ); ?></summary>
					<pre class="mbaio-code"><?php echo esc_html( implode( "\n", array_map( 'strval', $result['transcript'] ) ) ); ?></pre>
				</details>
				<?php
			}
		}
		?>
		<form class="mbaio-smtp-test" method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<input type="hidden" name="action" value="<?php echo esc_attr( self::ACTION_TEST ); ?>" />
			<input type="hidden" name="_wpnonce" value="<?php echo esc_attr( wp_create_nonce( self::ACTION_TEST ) ); ?>" />
			<?php wp_referer_field(); ?>
			<label class="mbaio-setting__label" for="mbaio-smtp-test-to"><?php esc_html_e( 'Test-E-Mail senden an', 'mediabees-all-in-one' ); ?></label>
			<span class="mbaio-smtp-test__row">
				<input type="email" id="mbaio-smtp-test-to" class="mbaio-input-wide" name="mbaio_test_to" value="<?php echo esc_attr( $to ); ?>" required autocomplete="email" />
				<button type="submit" class="button mbaio-button-ghost"><?php esc_html_e( 'Jetzt senden', 'mediabees-all-in-one' ); ?></button>
			</span>
		</form>
		<?php
		Admin_Ui::card_end();
	}

	/**
	 * Karte „Versandprotokoll“ mit Tabelle.
	 *
	 * @param array<string, mixed> $s Einstellungen.
	 */
	private function render_log( array $s ): void {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Nur Anzeige.
		$only_failed = isset( $_GET['mfilter'] ) && 'failed' === sanitize_key( wp_unslash( $_GET['mfilter'] ) );
		$page        = isset( $_GET['mpage'] ) ? max( 1, absint( wp_unslash( $_GET['mpage'] ) ) ) : 1;
		// phpcs:enable
		$data = Mail_Log::query( $only_failed, $page, self::PER_PAGE );
		$all  = $only_failed ? Mail_Log::query( false, 1, 1 )['total'] : $data['total'];

		Admin_Ui::card_start( 'mbaio-smtp-log', __( 'Gesendete E-Mails', 'mediabees-all-in-one' ) );

		if ( empty( $s['log_enabled'] ) ) {
			Admin_Ui::notice( 'info', __( 'Das Versandprotokoll ist ausgeschaltet.', 'mediabees-all-in-one' ) );
		}
		if ( 0 === $all ) {
			echo '<p class="mbaio-card__desc">' . esc_html__( 'Noch keine Einträge.', 'mediabees-all-in-one' ) . '</p>';
			Admin_Ui::card_end();
			return;
		}
		?>
		<p class="mbaio-sort" role="group" aria-labelledby="mbaio-smtp-filter-label">
			<span id="mbaio-smtp-filter-label"><?php esc_html_e( 'Anzeigen:', 'mediabees-all-in-one' ); ?></span>
			<?php /* translators: %s: Anzahl */ ?>
			<a href="<?php echo esc_url( self::url( array(), 'mbaio-smtp-log' ) ); ?>" <?php echo $only_failed ? '' : 'aria-current="true"'; ?>><?php echo esc_html( sprintf( __( 'Alle (%s)', 'mediabees-all-in-one' ), number_format_i18n( $all ) ) ); ?></a>
			<?php /* translators: %s: Anzahl */ ?>
			<a href="<?php echo esc_url( self::url( array( 'mfilter' => 'failed' ), 'mbaio-smtp-log' ) ); ?>" <?php echo $only_failed ? 'aria-current="true"' : ''; ?>><?php echo esc_html( sprintf( __( 'Nur Fehler (%s)', 'mediabees-all-in-one' ), number_format_i18n( $data['failed'] ) ) ); ?></a>
		</p>
		<?php if ( ! $data['rows'] ) : ?>
			<p class="mbaio-card__desc" role="status"><?php echo esc_html( $only_failed && 1 === $page ? __( 'Keine fehlgeschlagenen E-Mails – prima!', 'mediabees-all-in-one' ) : __( 'Keine Einträge auf dieser Seite.', 'mediabees-all-in-one' ) ); ?></p>
		<?php else : ?>
			<div class="mbaio-table-wrap">
				<table class="mbaio-table">
					<caption class="screen-reader-text"><?php esc_html_e( 'Gesendete E-Mails', 'mediabees-all-in-one' ); ?></caption>
					<thead>
						<tr>
							<th scope="col"><?php esc_html_e( 'Datum', 'mediabees-all-in-one' ); ?></th>
							<th scope="col"><?php esc_html_e( 'Empfänger', 'mediabees-all-in-one' ); ?></th>
							<th scope="col"><?php esc_html_e( 'Betreff', 'mediabees-all-in-one' ); ?></th>
							<th scope="col"><?php esc_html_e( 'Status', 'mediabees-all-in-one' ); ?></th>
						</tr>
					</thead>
					<tbody>
						<?php foreach ( $data['rows'] as $row ) : ?>
							<?php $failed = 'failed' === $row['status']; ?>
							<tr>
								<td class="mbaio-table__date"><?php echo esc_html( self::format_date( (string) $row['sent_at'] ) ); ?></td>
								<td class="mbaio-table__url"><?php echo esc_html( (string) $row['recipients'] ); ?></td>
								<td class="mbaio-table__url"><?php echo esc_html( (string) $row['subject'] ); ?></td>
								<td>
									<span class="mbaio-badge <?php echo $failed ? 'mbaio-badge--410' : 'mbaio-badge--301'; ?>"><?php echo esc_html( $failed ? __( 'Fehler', 'mediabees-all-in-one' ) : __( 'Gesendet', 'mediabees-all-in-one' ) ); ?></span>
									<?php if ( $failed && '' !== (string) $row['error'] ) : ?>
										<span class="mbaio-smtp-error"><?php echo esc_html( (string) $row['error'] ); ?></span>
									<?php endif; ?>
								</td>
							</tr>
						<?php endforeach; ?>
					</tbody>
				</table>
			</div>
			<?php self::pagination( $data['total'], $page, $only_failed ); ?>
		<?php endif; ?>

		<form class="mbaio-log-clear" method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" data-mbaio-confirm="<?php esc_attr_e( 'Das gesamte Versandprotokoll leeren?', 'mediabees-all-in-one' ); ?>">
			<input type="hidden" name="action" value="<?php echo esc_attr( self::ACTION_LOG_CLEAR ); ?>" />
			<input type="hidden" name="_wpnonce" value="<?php echo esc_attr( wp_create_nonce( self::ACTION_LOG_CLEAR ) ); ?>" />
			<?php wp_referer_field(); ?>
			<button type="submit" class="button mbaio-button-ghost mbaio-button-ghost--danger"><?php esc_html_e( 'Protokoll leeren', 'mediabees-all-in-one' ); ?></button>
		</form>
		<?php
		Admin_Ui::card_end();
	}

	/**
	 * Seitennavigation.
	 *
	 * @param int  $total       Gesamtzahl.
	 * @param int  $page        Seite.
	 * @param bool $only_failed Filter.
	 */
	private static function pagination( int $total, int $page, bool $only_failed ): void {
		$pages = (int) ceil( $total / self::PER_PAGE );
		if ( $pages <= 1 ) {
			return;
		}
		$keep = $only_failed ? array( 'mfilter' => 'failed' ) : array();
		?>
		<nav class="mbaio-pagination mbaio-table-footer" aria-label="<?php esc_attr_e( 'Seiten des Versandprotokolls', 'mediabees-all-in-one' ); ?>">
			<?php if ( $page > 1 ) : ?>
				<a class="mbaio-link" href="<?php echo esc_url( self::url( array_merge( $keep, array( 'mpage' => $page - 1 ) ), 'mbaio-smtp-log' ) ); ?>"><?php esc_html_e( '← Zurück', 'mediabees-all-in-one' ); ?></a>
			<?php endif; ?>
			<?php /* translators: 1: Seite, 2: Seiten */ ?>
			<span><?php echo esc_html( sprintf( __( 'Seite %1$d von %2$d', 'mediabees-all-in-one' ), $page, $pages ) ); ?></span>
			<?php if ( $page < $pages ) : ?>
				<a class="mbaio-link" href="<?php echo esc_url( self::url( array_merge( $keep, array( 'mpage' => $page + 1 ) ), 'mbaio-smtp-log' ) ); ?>"><?php esc_html_e( 'Weiter →', 'mediabees-all-in-one' ); ?></a>
			<?php endif; ?>
		</nav>
		<?php
	}

	/**
	 * Datum (UTC) in Ortszeit.
	 *
	 * @param string $gmt Datum.
	 */
	private static function format_date( string $gmt ): string {
		$time = strtotime( $gmt . ' UTC' );
		return false === $time ? '–' : (string) wp_date( 'd.m.Y, H:i', $time );
	}
}
