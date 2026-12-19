<?php
/**
 * Einstellungsseite des Moduls „Spamschutz“ mit Spam-Protokoll.
 *
 * @package MediaBees\AIO
 */

namespace MediaBees\AIO\Modules\Spam_Protection;

use MediaBees\AIO\Admin_Dashboard;
use MediaBees\AIO\Admin_Ui;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Spamschutz-Einstellungen.
 */
final class Settings_Page {

	/**
	 * Seiten-Slug.
	 */
	public const SLUG = 'mbaio-spam-protection';

	/**
	 * Gruppe für die Settings API.
	 */
	private const GROUP = 'mbaio_spam_group';

	/**
	 * admin-post-Aktionen.
	 */
	private const ACTION_DELIVER = 'mbaio_spam_deliver';
	private const ACTION_DELETE  = 'mbaio_spam_delete';
	private const ACTION_CLEAR   = 'mbaio_spam_clear';

	/**
	 * Einträge pro Seite.
	 */
	private const PER_PAGE = 20;

	/**
	 * Hooks registrieren.
	 */
	public function register(): void {
		add_action( 'admin_menu', array( $this, 'add_page' ), 20 );
		add_action( 'admin_init', array( $this, 'register_setting' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue' ), 20 );
		add_action( 'admin_post_' . self::ACTION_DELIVER, array( $this, 'handle_deliver' ) );
		add_action( 'admin_post_' . self::ACTION_DELETE, array( $this, 'handle_delete' ) );
		add_action( 'admin_post_' . self::ACTION_CLEAR, array( $this, 'handle_clear' ) );
	}

	/**
	 * Unterseite (unsichtbar im Menü).
	 */
	public function add_page(): void {
		add_submenu_page(
			Admin_Dashboard::HIDDEN_PARENT,
			__( 'Spamschutz – MB All-In-One', 'mediabees-all-in-one' ),
			__( 'Spamschutz', 'mediabees-all-in-one' ),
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
			Spam_Protection_Module::SETTINGS_OPTION,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( Spam_Protection_Module::class, 'sanitize_settings' ),
				'show_in_rest'      => false,
			)
		);
	}

	/**
	 * Skript und CSS nur auf dieser Seite.
	 */
	public function enqueue(): void {
		$page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Nur Lesen.
		if ( self::SLUG !== $page ) {
			return;
		}
		wp_enqueue_script( 'mbaio-spam-admin', MBAIO_URL . 'modules/spam-protection/assets/spam-admin.js', array(), MBAIO_VERSION, true );
		wp_add_inline_style(
			'mbaio-admin',
			'.mbaio-sp-stats{display:flex;flex-wrap:wrap;align-items:baseline;gap:6px 14px;margin:0}'
			. '.mbaio-sp-stats strong{color:var(--mbaio-accent);font-size:32px;line-height:1.1}'
			. '.mbaio-sp-group{margin:8px 0 0;padding:6px 0 0;border-top:1px solid var(--mbaio-border)}'
			. '.mbaio-sp-group__title{margin:10px 0 0;color:var(--mbaio-ink);font-size:14px;font-weight:600}'
			. '.mbaio-sp-group__desc{margin:2px 0 0}'
			. '.mbaio-sp-group .mbaio-setting:first-of-type{border-top:0}'
			. '.mbaio-wrap .mbaio-sp-words{min-height:9rem;font-family:Consolas,Monaco,monospace;font-size:13px}'
			. '.mbaio-sp-fields{margin:8px 0 0;padding:0}'
			. '.mbaio-sp-fields dt{margin:8px 0 2px;color:var(--mbaio-muted);font-size:12px;font-weight:600}'
			. '.mbaio-sp-fields dd{margin:0;color:var(--mbaio-ink);white-space:pre-wrap;overflow-wrap:anywhere}'
			. '.mbaio-sp-actions{display:flex;flex-wrap:wrap;gap:6px}'
			. '.mbaio-sp-actions form{margin:0}'
			. '.mbaio-sp-reason{display:block;color:var(--mbaio-muted);font-size:12px}'
			. '.mbaio-table .mbaio-details summary{cursor:pointer}'
		);
	}

	/**
	 * Adresse der Seite.
	 *
	 * @param array<string, mixed> $args   Zusätzliche Parameter.
	 * @param string               $anchor Sprungmarke.
	 */
	private static function url( array $args = array(), string $anchor = '' ): string {
		$url = add_query_arg( $args, Admin_Dashboard::page_url( self::SLUG ) );
		return '' !== $anchor ? $url . '#' . $anchor : $url;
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
	 * Meldung merken und zurück zum Protokoll.
	 *
	 * @param string $message Meldung.
	 * @param string $type    success oder error.
	 */
	private static function back( string $message, string $type = 'success' ): void {
		add_settings_error( 'mbaio_spam', 'mbaio_spam', $message, $type );
		set_transient( 'settings_errors', get_settings_errors(), 30 );
		wp_safe_redirect( self::url( array( 'settings-updated' => 'true' ), 'mbaio-sp-log' ) );
		exit;
	}

	/**
	 * Eintrag aus dem POST lesen.
	 *
	 * @return array<string, mixed>|null
	 */
	private static function posted_row(): ?array {
		$id = isset( $_POST['id'] ) ? absint( wp_unslash( $_POST['id'] ) ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Nonce in verify().
		return $id > 0 ? Spam_Log::get( $id ) : null;
	}

	/**
	 * „Kein Spam“: Nachricht per E-Mail an den Empfänger des Formulars zustellen.
	 */
	public function handle_deliver(): void {
		self::verify( self::ACTION_DELIVER );
		Spam_Log::maybe_install();
		$row = self::posted_row();
		if ( null === $row ) {
			self::back( esc_html__( 'Der Eintrag wurde nicht gefunden.', 'mediabees-all-in-one' ), 'error' );
		}

		$to = array();
		foreach ( explode( ',', (string) $row['email_to'] ) as $address ) {
			$address = sanitize_email( trim( $address ) );
			if ( is_email( $address ) ) {
				$to[] = $address;
			}
		}
		if ( ! $to ) {
			$to[] = (string) get_option( 'admin_email' );
		}

		$site    = html_entity_decode( (string) get_bloginfo( 'name' ), ENT_QUOTES | ENT_HTML5, 'UTF-8' );
		$form    = '' !== (string) $row['form_name'] ? (string) $row['form_name'] : __( 'Formular', 'mediabees-all-in-one' );
		/* translators: 1: Website, 2: Formular */
		$subject = sprintf( __( '[%1$s] Nachricht über „%2$s“ (aus dem Spam-Protokoll zugestellt)', 'mediabees-all-in-one' ), $site, $form );
		$lines   = array();
		$reply   = '';
		foreach ( Spam_Log::fields( $row ) as $field ) {
			$lines[] = $field['label'] . ': ' . $field['value'];
			if ( '' === $reply && is_email( trim( $field['value'] ) ) ) {
				$reply = trim( $field['value'] );
			}
		}
		$lines[] = '';
		$lines[] = '---';
		/* translators: %s: Datum */
		$lines[] = sprintf( __( 'Gesendet am %s', 'mediabees-all-in-one' ), self::format_date( (string) $row['created_at'] ) );
		if ( '' !== (string) $row['page_url'] ) {
			/* translators: %s: Adresse */
			$lines[] = sprintf( __( 'Seite: %s', 'mediabees-all-in-one' ), (string) $row['page_url'] );
		}
		$lines[] = __( 'Diese Nachricht wurde vom Spamschutz zunächst zurückgehalten und manuell freigegeben.', 'mediabees-all-in-one' );

		$headers = array();
		if ( '' !== $reply ) {
			$headers[] = 'Reply-To: ' . $reply;
		}
		$sent = wp_mail( $to, $subject, implode( "\n", $lines ), $headers );
		if ( ! $sent ) {
			self::back( esc_html__( 'Die Nachricht konnte nicht per E-Mail zugestellt werden. Bitte den E-Mail-Versand prüfen (z. B. Modul „SMTP“).', 'mediabees-all-in-one' ), 'error' );
		}
		Spam_Log::mark_delivered( (int) $row['id'] );
		/* translators: %s: Empfänger */
		self::back( esc_html( sprintf( __( 'Die Nachricht wurde an %s zugestellt.', 'mediabees-all-in-one' ), implode( ', ', $to ) ) ) );
	}

	/**
	 * Eintrag löschen.
	 */
	public function handle_delete(): void {
		self::verify( self::ACTION_DELETE );
		Spam_Log::maybe_install();
		$row = self::posted_row();
		if ( null !== $row ) {
			Spam_Log::delete( (int) $row['id'] );
		}
		self::back( esc_html__( 'Der Eintrag wurde gelöscht.', 'mediabees-all-in-one' ) );
	}

	/**
	 * Protokoll leeren.
	 */
	public function handle_clear(): void {
		self::verify( self::ACTION_CLEAR );
		Spam_Log::maybe_install();
		Spam_Log::clear();
		self::back( esc_html__( 'Das Spam-Protokoll wurde geleert.', 'mediabees-all-in-one' ) );
	}

	/**
	 * Zahlenfeld.
	 *
	 * @param string               $key   Schlüssel.
	 * @param string               $label Beschriftung.
	 * @param string               $desc  Beschreibung.
	 * @param string               $unit  Einheit.
	 * @param array<string, mixed> $s     Einstellungen.
	 */
	private static function number( string $key, string $label, string $desc, string $unit, array $s ): void {
		$id    = 'mbaio-sp-' . str_replace( '_', '-', $key );
		$limit = Spam_Protection_Module::LIMITS[ $key ];
		$o     = Spam_Protection_Module::SETTINGS_OPTION;
		?>
		<div class="mbaio-setting">
			<div class="mbaio-setting__text">
				<label class="mbaio-setting__label" for="<?php echo esc_attr( $id ); ?>"><?php echo esc_html( $label ); ?></label>
				<p class="mbaio-setting__desc" id="<?php echo esc_attr( $id ); ?>-desc">
					<?php
					echo esc_html( $desc ) . ' ';
					/* translators: 1: Minimum, 2: Maximum, 3: Standard */
					echo esc_html( sprintf( __( '(%1$d bis %2$d, Standard: %3$d)', 'mediabees-all-in-one' ), $limit[0], $limit[1], $limit[2] ) );
					?>
				</p>
			</div>
			<span class="mbaio-number">
				<input type="number" id="<?php echo esc_attr( $id ); ?>" name="<?php echo esc_attr( $o . '[' . $key . ']' ); ?>" value="<?php echo esc_attr( (string) $s[ $key ] ); ?>" min="<?php echo (int) $limit[0]; ?>" max="<?php echo (int) $limit[1]; ?>" step="1" inputmode="numeric" required aria-describedby="<?php echo esc_attr( $id ); ?>-desc" />
				<span aria-hidden="true"><?php echo esc_html( $unit ); ?></span>
			</span>
		</div>
		<?php
	}

	/**
	 * Seite ausgeben.
	 */
	public function render(): void {
		if ( ! current_user_can( Admin_Dashboard::CAPABILITY ) ) {
			wp_die( esc_html__( 'Du hast keine Berechtigung für diese Seite.', 'mediabees-all-in-one' ), 403 );
		}
		Spam_Log::maybe_install();
		$s     = Spam_Protection_Module::settings();
		$o     = Spam_Protection_Module::SETTINGS_OPTION;
		$stats = Spam_Protection_Module::stats();

		Admin_Ui::page_start(
			__( 'Spamschutz', 'mediabees-all-in-one' ),
			__( 'Schützt alle Elementor-Pro-Formulare automatisch – ohne Captcha, ohne externe Dienste und ohne Cookies. Für Besucher ändert sich nichts.', 'mediabees-all-in-one' )
		);

		if ( ! Guard::elementor_pro_active() ) {
			Admin_Ui::notice( 'warning', __( 'Elementor Pro ist nicht aktiv. Der Spamschutz greift, sobald Elementor Pro mit seinen Formularen läuft.', 'mediabees-all-in-one' ) );
		}
		?>
		<?php Admin_Ui::card_start( 'mbaio-sp-overview', __( 'Übersicht', 'mediabees-all-in-one' ) ); ?>
			<p class="mbaio-sp-stats">
				<strong><?php echo esc_html( number_format_i18n( $stats['count'] ) ); ?></strong>
				<span>
					<?php
					echo esc_html(
						$stats['since'] > 0
							/* translators: %s: Datum */
							? sprintf( __( 'Spam-Nachrichten abgewehrt seit %s', 'mediabees-all-in-one' ), wp_date( 'd.m.Y', $stats['since'] ) )
							: __( 'Spam-Nachrichten abgewehrt', 'mediabees-all-in-one' )
					);
					?>
				</span>
			</p>
		<?php Admin_Ui::card_end(); ?>

		<?php Admin_Ui::form_open(); ?>
			<?php settings_fields( self::GROUP ); ?>

			<?php Admin_Ui::card_start( 'mbaio-sp-bots', __( 'Unsichtbare Prüfungen', 'mediabees-all-in-one' ), __( 'Erkennen automatische Programme (Bots). Sie bekommen trotzdem „Vielen Dank“ angezeigt – verschickt wird aber nichts. So merken Bots nicht, dass sie erkannt wurden.', 'mediabees-all-in-one' ) ); ?>
				<?php
				Admin_Ui::toggle(
					array(
						'id'          => 'mbaio-sp-honeypot',
						'name'        => $o . '[honeypot]',
						'label'       => __( 'Honigtopf-Feld', 'mediabees-all-in-one' ),
						'description' => __( 'Ein für Menschen unsichtbares Feld. Bots füllen es meist aus und verraten sich damit.', 'mediabees-all-in-one' ),
						'checked'     => $s['honeypot'],
					)
				);
				Admin_Ui::toggle(
					array(
						'id'          => 'mbaio-sp-js',
						'name'        => $o . '[js_check]',
						'label'       => __( 'Browser-Nachweis', 'mediabees-all-in-one' ),
						'description' => __( 'Echte Browser holen beim Laden der Seite einen signierten Nachweis ab. Bots, die das Formular direkt an den Server schicken, haben keinen.', 'mediabees-all-in-one' ),
						'checked'     => $s['js_check'],
					)
				);
				Admin_Ui::toggle(
					array(
						'id'          => 'mbaio-sp-time',
						'name'        => $o . '[time_check]',
						'label'       => __( 'Mindestzeit', 'mediabees-all-in-one' ),
						'description' => __( 'Wer ein Formular schneller absendet, als ein Mensch es ausfüllen kann, ist ein Bot.', 'mediabees-all-in-one' ),
						'checked'     => $s['time_check'],
					)
				);
				self::number( 'min_seconds', __( 'Mindestzeit nach dem Laden der Seite', 'mediabees-all-in-one' ), __( 'Sekunden zwischen Seitenaufruf und Absenden.', 'mediabees-all-in-one' ), __( 'Sek.', 'mediabees-all-in-one' ), $s );
				?>
			<?php Admin_Ui::card_end(); ?>

			<?php Admin_Ui::card_start( 'mbaio-sp-content', __( 'Inhaltsregeln', 'mediabees-all-in-one' ), __( 'Prüfen den Text der Nachricht. Trifft eine Regel zu, erscheint eine Fehlermeldung – so kann ein Mensch seine Nachricht anpassen.', 'mediabees-all-in-one' ) ); ?>
				<?php
				Admin_Ui::toggle(
					array(
						'id'          => 'mbaio-sp-links',
						'name'        => $o . '[link_limit]',
						'label'       => __( 'Links begrenzen', 'mediabees-all-in-one' ),
						'description' => __( 'Spam enthält fast immer Links. Gezählt werden Adressen mit http://, https:// oder www.', 'mediabees-all-in-one' ),
						'checked'     => $s['link_limit'],
					)
				);
				self::number( 'max_links', __( 'Erlaubte Links pro Nachricht', 'mediabees-all-in-one' ), __( 'Mehr Links gelten als Spam.', 'mediabees-all-in-one' ), __( 'Links', 'mediabees-all-in-one' ), $s );
				Admin_Ui::toggle(
					array(
						'id'          => 'mbaio-sp-name-links',
						'name'        => $o . '[name_links]',
						'label'       => __( 'Keine Links im Namensfeld', 'mediabees-all-in-one' ),
						'description' => __( 'Ein Name enthält keine Internetadresse – ein typisches Merkmal von Werbe-Spam.', 'mediabees-all-in-one' ),
						'checked'     => $s['name_links'],
					)
				);
				Admin_Ui::toggle(
					array(
						'id'          => 'mbaio-sp-scripts',
						'name'        => $o . '[foreign_scripts]',
						'label'       => __( 'Fremde Schriftzeichen blockieren', 'mediabees-all-in-one' ),
						'description' => __( 'Nachrichten mit kyrillischen, chinesischen, japanischen oder koreanischen Zeichen gelten als Spam. Nicht einschalten, wenn ihr Anfragen in diesen Sprachen erwartet.', 'mediabees-all-in-one' ),
						'checked'     => $s['foreign_scripts'],
					)
				);
				Admin_Ui::toggle(
					array(
						'id'          => 'mbaio-sp-words-enabled',
						'name'        => $o . '[words_enabled]',
						'label'       => __( 'Sperrwörter', 'mediabees-all-in-one' ),
						'description' => __( 'Nachrichten mit einem dieser Wörter, Wortfolgen oder Sätze gelten als Spam. Groß- und Kleinschreibung und Satzzeichen sind egal; gesucht wird nach ganzen Wörtern.', 'mediabees-all-in-one' ),
						'checked'     => $s['words_enabled'],
					)
				);
				?>
				<div class="mbaio-field">
					<label class="mbaio-setting__label" for="mbaio-sp-words"><?php esc_html_e( 'Sperrwörter (eines pro Zeile)', 'mediabees-all-in-one' ); ?></label>
					<p class="mbaio-setting__desc" id="mbaio-sp-words-desc">
						<?php
						/* translators: %d: Höchstzahl */
						echo esc_html( sprintf( __( 'Höchstens %d Einträge. Tipp: nur eindeutige Begriffe eintragen, die in echten Anfragen nicht vorkommen.', 'mediabees-all-in-one' ), Spam_Protection_Module::MAX_WORDS ) );
						?>
					</p>
					<textarea id="mbaio-sp-words" class="mbaio-textarea mbaio-sp-words" name="<?php echo esc_attr( $o ); ?>[words]" rows="8" spellcheck="false" aria-describedby="mbaio-sp-words-desc"><?php echo esc_textarea( implode( "\n", (array) $s['words'] ) ); ?></textarea>
				</div>
				<div class="mbaio-field">
					<label class="mbaio-setting__label" for="mbaio-sp-msg-content"><?php esc_html_e( 'Fehlermeldung bei Inhaltsregeln', 'mediabees-all-in-one' ); ?></label>
					<textarea id="mbaio-sp-msg-content" class="mbaio-textarea" name="<?php echo esc_attr( $o ); ?>[message_content]" rows="2" maxlength="300"><?php echo esc_textarea( (string) $s['message_content'] ); ?></textarea>
				</div>
			<?php Admin_Ui::card_end(); ?>

			<?php Admin_Ui::card_start( 'mbaio-sp-rate', __( 'Sendebremse', 'mediabees-all-in-one' ), __( 'Begrenzt, wie viele Nachrichten derselbe Absender pro Stunde schicken kann. Dafür wird kurzzeitig ein verschlüsselter Wert aus der IP-Adresse gespeichert – nie die IP-Adresse selbst.', 'mediabees-all-in-one' ) ); ?>
				<?php
				Admin_Ui::toggle(
					array(
						'id'          => 'mbaio-sp-rate-enabled',
						'name'        => $o . '[rate_limit]',
						'label'       => __( 'Sendebremse aktivieren', 'mediabees-all-in-one' ),
						'description' => __( 'Gilt für alle Formulare der Website zusammen.', 'mediabees-all-in-one' ),
						'checked'     => $s['rate_limit'],
					)
				);
				self::number( 'rate_per_hour', __( 'Nachrichten pro Stunde', 'mediabees-all-in-one' ), __( 'Danach erscheint eine Fehlermeldung.', 'mediabees-all-in-one' ), __( 'pro Std.', 'mediabees-all-in-one' ), $s );
				?>
				<div class="mbaio-field">
					<label class="mbaio-setting__label" for="mbaio-sp-msg-rate"><?php esc_html_e( 'Fehlermeldung der Sendebremse', 'mediabees-all-in-one' ); ?></label>
					<textarea id="mbaio-sp-msg-rate" class="mbaio-textarea" name="<?php echo esc_attr( $o ); ?>[message_rate]" rows="2" maxlength="300"><?php echo esc_textarea( (string) $s['message_rate'] ); ?></textarea>
				</div>
			<?php Admin_Ui::card_end(); ?>

			<?php Admin_Ui::card_start( 'mbaio-sp-emails', __( 'E-Mail-Adressen', 'mediabees-all-in-one' ), __( 'Schützt die E-Mail-Adressen auf der Website vor einfachen Sammel-Bots, die Spam-Listen anlegen.', 'mediabees-all-in-one' ) ); ?>
				<?php
				Admin_Ui::toggle(
					array(
						'id'          => 'mbaio-sp-obfuscate',
						'name'        => $o . '[obfuscate_emails]',
						'label'       => __( 'E-Mail-Adressen verschleiern', 'mediabees-all-in-one' ),
						'description' => __( 'E-Mail-Adressen und E-Mail-Links im Seiteninhalt werden im Quelltext unkenntlich gemacht (HTML-Zeichencodes). Besucher und Screenreader sehen und nutzen sie ganz normal, Links bleiben anklickbar. Ohne JavaScript, ohne Bilder. Formulare, Schema-Daten und Telefonnummern bleiben unverändert. Hilft gegen einfache Bots, nicht gegen jeden.', 'mediabees-all-in-one' ),
						'checked'     => $s['obfuscate_emails'],
					)
				);
				?>
			<?php Admin_Ui::card_end(); ?>

			<?php Admin_Ui::card_start( 'mbaio-sp-general', __( 'Allgemein', 'mediabees-all-in-one' ) ); ?>
				<?php
				Admin_Ui::toggle(
					array(
						'id'          => 'mbaio-sp-skip',
						'name'        => $o . '[skip_logged_in]',
						'label'       => __( 'Angemeldete Redakteure nicht prüfen', 'mediabees-all-in-one' ),
						'description' => __( 'Praktisch zum Testen der Formulare: Wer angemeldet ist und Beiträge bearbeiten darf, wird nicht geprüft.', 'mediabees-all-in-one' ),
						'checked'     => $s['skip_logged_in'],
					)
				);
				Admin_Ui::toggle(
					array(
						'id'          => 'mbaio-sp-log-enabled',
						'name'        => $o . '[log_enabled]',
						'label'       => __( 'Spam-Protokoll führen', 'mediabees-all-in-one' ),
						'description' => __( 'Speichert blockierte Nachrichten mit Inhalt, damit versehentlich blockierte echte Anfragen zugestellt werden können. Keine IP-Adressen.', 'mediabees-all-in-one' ),
						'checked'     => $s['log_enabled'],
					)
				);
				self::number( 'retention_days', __( 'Aufbewahrung', 'mediabees-all-in-one' ), __( 'Danach werden Einträge automatisch gelöscht.', 'mediabees-all-in-one' ), __( 'Tage', 'mediabees-all-in-one' ), $s );
				?>
			<?php Admin_Ui::card_end(); ?>
		</form>

		<?php $this->render_log(); ?>
		<?php
		Admin_Ui::page_end();
	}

	/**
	 * Gründe (Schlüssel => Beschriftung, Art).
	 *
	 * @return array<string, array{0:string, 1:string}>
	 */
	private static function reasons(): array {
		return array(
			'honeypot'  => array( __( 'Honigtopf-Feld ausgefüllt', 'mediabees-all-in-one' ), 'bot' ),
			'no_js'     => array( __( 'Kein Browser-Nachweis', 'mediabees-all-in-one' ), 'bot' ),
			'too_fast'  => array( __( 'Zu schnell abgeschickt', 'mediabees-all-in-one' ), 'bot' ),
			'nofetch'   => array( __( 'Nachweis nicht geladen', 'mediabees-all-in-one' ), 'bot' ),
			'links'     => array( __( 'Zu viele Links', 'mediabees-all-in-one' ), 'content' ),
			'name_link' => array( __( 'Link im Namensfeld', 'mediabees-all-in-one' ), 'content' ),
			'script'    => array( __( 'Fremde Schriftzeichen', 'mediabees-all-in-one' ), 'content' ),
			'word'      => array( __( 'Sperrwort', 'mediabees-all-in-one' ), 'content' ),
			'rate'      => array( __( 'Sendebremse', 'mediabees-all-in-one' ), 'content' ),
		);
	}

	/**
	 * Karte „Spam-Protokoll“.
	 */
	private function render_log(): void {
		$page    = isset( $_GET['spage'] ) ? max( 1, absint( wp_unslash( $_GET['spage'] ) ) ) : 1; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Nur Anzeige.
		$data    = Spam_Log::query( $page, self::PER_PAGE );
		$reasons = self::reasons();
		$s       = Spam_Protection_Module::settings();

		Admin_Ui::card_start(
			'mbaio-sp-log',
			__( 'Spam-Protokoll', 'mediabees-all-in-one' ),
			/* translators: %d: Tage */
			sprintf( __( 'Blockierte Nachrichten der letzten %d Tage. Ist eine echte Anfrage dabei, „Zustellen“ wählen – sie wird dann per E-Mail an den Empfänger des Formulars geschickt. Andere Aktionen des Formulars (z. B. Newsletter-Anmeldung) werden dabei nicht nachgeholt.', 'mediabees-all-in-one' ), (int) $s['retention_days'] )
		);

		if ( empty( $s['log_enabled'] ) ) {
			Admin_Ui::notice( 'info', __( 'Das Spam-Protokoll ist ausgeschaltet.', 'mediabees-all-in-one' ) );
		}
		if ( 0 === $data['total'] ) {
			echo '<p class="mbaio-card__desc">' . esc_html__( 'Noch keine blockierten Nachrichten.', 'mediabees-all-in-one' ) . '</p>';
			Admin_Ui::card_end();
			return;
		}
		?>
		<div class="mbaio-table-wrap">
			<table class="mbaio-table">
				<caption class="screen-reader-text"><?php esc_html_e( 'Blockierte Nachrichten', 'mediabees-all-in-one' ); ?></caption>
				<thead>
					<tr>
						<th scope="col"><?php esc_html_e( 'Datum', 'mediabees-all-in-one' ); ?></th>
						<th scope="col"><?php esc_html_e( 'Formular', 'mediabees-all-in-one' ); ?></th>
						<th scope="col"><?php esc_html_e( 'Grund', 'mediabees-all-in-one' ); ?></th>
						<th scope="col"><?php esc_html_e( 'Nachricht', 'mediabees-all-in-one' ); ?></th>
						<th scope="col"><?php esc_html_e( 'Aktionen', 'mediabees-all-in-one' ); ?></th>
					</tr>
				</thead>
				<tbody>
					<?php foreach ( $data['rows'] as $row ) : ?>
						<?php
						$reason    = $reasons[ (string) $row['reason'] ] ?? array( (string) $row['reason'], 'bot' );
						$fields    = Spam_Log::fields( $row );
						$preview   = '';
						foreach ( $fields as $field ) {
							// Bevorzugt das Nachrichtenfeld, sonst der längste Wert.
							if ( preg_match( '/nachricht|message|mitteilung|anliegen|text/i', $field['label'] ) && '' !== trim( $field['value'] ) ) {
								$preview = $field['value'];
								break;
							}
							if ( mb_strlen( $field['value'] ) > mb_strlen( $preview ) ) {
								$preview = $field['value'];
							}
						}
						$preview   = wp_html_excerpt( (string) preg_replace( '/\s+/u', ' ', $preview ), 80, '…' );
						$delivered = 'delivered' === $row['status'];
						$row_id    = (int) $row['id'];
						?>
						<tr>
							<td class="mbaio-table__date"><?php echo esc_html( self::format_date( (string) $row['created_at'] ) ); ?></td>
							<td>
								<?php echo esc_html( '' !== (string) $row['form_name'] ? (string) $row['form_name'] : '–' ); ?>
								<?php if ( '' !== (string) $row['page_url'] ) : ?>
									<span class="mbaio-sp-reason"><?php echo esc_html( (string) wp_parse_url( (string) $row['page_url'], PHP_URL_PATH ) ); ?></span>
								<?php endif; ?>
							</td>
							<td>
								<span class="mbaio-badge <?php echo 'bot' === $reason[1] ? 'mbaio-badge--410' : 'mbaio-badge--302'; ?>"><?php echo esc_html( $reason[0] ); ?></span>
								<?php if ( '' !== (string) $row['detail'] ) : ?>
									<span class="mbaio-sp-reason"><?php echo esc_html( (string) $row['detail'] ); ?></span>
								<?php endif; ?>
							</td>
							<td class="mbaio-table__url">
								<details class="mbaio-details">
									<summary><?php echo esc_html( '' !== $preview ? $preview : __( 'Ansehen', 'mediabees-all-in-one' ) ); ?></summary>
									<dl class="mbaio-sp-fields">
										<?php foreach ( $fields as $field ) : ?>
											<dt><?php echo esc_html( '' !== $field['label'] ? $field['label'] : '–' ); ?></dt>
											<dd><?php echo esc_html( $field['value'] ); ?></dd>
										<?php endforeach; ?>
									</dl>
								</details>
							</td>
							<td>
								<div class="mbaio-sp-actions">
									<?php if ( $delivered ) : ?>
										<span class="mbaio-badge mbaio-badge--301"><?php esc_html_e( 'Zugestellt', 'mediabees-all-in-one' ); ?></span>
									<?php else : ?>
										<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" data-mbaio-confirm="<?php esc_attr_e( 'Diese Nachricht als „kein Spam“ per E-Mail zustellen?', 'mediabees-all-in-one' ); ?>">
											<input type="hidden" name="action" value="<?php echo esc_attr( self::ACTION_DELIVER ); ?>" />
											<input type="hidden" name="id" value="<?php echo (int) $row_id; ?>" />
											<input type="hidden" name="_wpnonce" value="<?php echo esc_attr( wp_create_nonce( self::ACTION_DELIVER ) ); ?>" />
											<button type="submit" class="button mbaio-button-ghost"><?php esc_html_e( 'Zustellen', 'mediabees-all-in-one' ); ?><span class="screen-reader-text"> <?php /* translators: %s: Datum */ echo esc_html( sprintf( __( '(Nachricht vom %s)', 'mediabees-all-in-one' ), self::format_date( (string) $row['created_at'] ) ) ); ?></span></button>
										</form>
									<?php endif; ?>
									<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
										<input type="hidden" name="action" value="<?php echo esc_attr( self::ACTION_DELETE ); ?>" />
										<input type="hidden" name="id" value="<?php echo (int) $row_id; ?>" />
										<input type="hidden" name="_wpnonce" value="<?php echo esc_attr( wp_create_nonce( self::ACTION_DELETE ) ); ?>" />
										<button type="submit" class="button mbaio-button-ghost mbaio-button-ghost--danger"><?php esc_html_e( 'Löschen', 'mediabees-all-in-one' ); ?><span class="screen-reader-text"> <?php /* translators: %s: Datum */ echo esc_html( sprintf( __( '(Nachricht vom %s)', 'mediabees-all-in-one' ), self::format_date( (string) $row['created_at'] ) ) ); ?></span></button>
									</form>
								</div>
							</td>
						</tr>
					<?php endforeach; ?>
				</tbody>
			</table>
		</div>
		<?php
		$pages = (int) ceil( $data['total'] / self::PER_PAGE );
		if ( $pages > 1 ) :
			?>
			<nav class="mbaio-pagination mbaio-table-footer" aria-label="<?php esc_attr_e( 'Seiten des Spam-Protokolls', 'mediabees-all-in-one' ); ?>">
				<?php if ( $page > 1 ) : ?>
					<a class="mbaio-link" href="<?php echo esc_url( self::url( array( 'spage' => $page - 1 ), 'mbaio-sp-log' ) ); ?>"><?php esc_html_e( '← Zurück', 'mediabees-all-in-one' ); ?></a>
				<?php endif; ?>
				<?php /* translators: 1: Seite, 2: Seiten */ ?>
				<span><?php echo esc_html( sprintf( __( 'Seite %1$d von %2$d', 'mediabees-all-in-one' ), $page, $pages ) ); ?></span>
				<?php if ( $page < $pages ) : ?>
					<a class="mbaio-link" href="<?php echo esc_url( self::url( array( 'spage' => $page + 1 ), 'mbaio-sp-log' ) ); ?>"><?php esc_html_e( 'Weiter →', 'mediabees-all-in-one' ); ?></a>
				<?php endif; ?>
			</nav>
		<?php endif; ?>

		<form class="mbaio-log-clear" method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" data-mbaio-confirm="<?php esc_attr_e( 'Das gesamte Spam-Protokoll leeren?', 'mediabees-all-in-one' ); ?>">
			<input type="hidden" name="action" value="<?php echo esc_attr( self::ACTION_CLEAR ); ?>" />
			<input type="hidden" name="_wpnonce" value="<?php echo esc_attr( wp_create_nonce( self::ACTION_CLEAR ) ); ?>" />
			<?php wp_referer_field(); ?>
			<button type="submit" class="button mbaio-button-ghost mbaio-button-ghost--danger"><?php esc_html_e( 'Protokoll leeren', 'mediabees-all-in-one' ); ?></button>
		</form>
		<?php
		Admin_Ui::card_end();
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
