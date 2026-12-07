<?php
/**
 * Konfiguriert PHPMailer (SMTP) und den Absender von wp_mail().
 *
 * @package MediaBees\AIO
 */

namespace MediaBees\AIO\Modules\Smtp;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Mailer.
 */
final class Mailer {

	/**
	 * SMTP-Befehle, die im Debug-Protokoll stehen dürfen (Argumente werden gekürzt).
	 */
	private const SAFE_COMMANDS = array( 'EHLO', 'HELO', 'STARTTLS', 'MAIL', 'RCPT', 'DATA', 'RSET', 'NOOP', 'QUIT', 'AUTH' );

	/**
	 * Mitschnitt für die Test-E-Mail (null = aus).
	 *
	 * @var string[]|null
	 */
	private static ?array $transcript = null;

	/**
	 * Wird gerade der E-Mail-Inhalt übertragen (zwischen „354“ und der nächsten Antwort)?
	 *
	 * @var bool
	 */
	private static bool $in_data = false;

	/**
	 * Durch „Absender erzwingen“ ersetzter Absender einer E-Mail (für Reply-To).
	 *
	 * @var array{email:string, name:string}|null
	 */
	private static ?array $replaced = null;

	/**
	 * Hooks registrieren.
	 */
	public function register(): void {
		add_action( 'phpmailer_init', array( $this, 'configure' ), 1000 );
		add_action( 'phpmailer_init', array( $this, 'reply_to' ), 1001 );
		add_filter( 'wp_mail_from', array( $this, 'from_email' ), 1000 );
		add_filter( 'wp_mail_from_name', array( $this, 'from_name' ), 1000 );
	}

	/**
	 * Mitschnitt starten (für die Test-E-Mail).
	 */
	public static function start_transcript(): void {
		self::$transcript = array();
		self::$in_data    = false;
	}

	/**
	 * Mitschnitt beenden und zurückgeben.
	 *
	 * @return string[]
	 */
	public static function stop_transcript(): array {
		$lines            = self::$transcript ?? array();
		self::$transcript = null;
		return $lines;
	}

	/**
	 * Absender-Adresse: ersetzt die WordPress-Standardadresse (wordpress@…), andere Plugins
	 * (z. B. Formulare) behalten ihre Angabe – außer „Erzwingen“ ist aktiv.
	 *
	 * @param string $email Adresse.
	 */
	public function from_email( $email ): string {
		self::$replaced = null;
		$s              = Smtp_Module::settings();
		$email          = (string) $email;
		if ( '' === $s['from_email'] ) {
			return $email;
		}
		$is_default = '' === $email || 0 === stripos( $email, 'wordpress@' );
		if ( $is_default ) {
			return $s['from_email'];
		}
		if ( $s['force_from'] ) {
			if ( 0 !== strcasecmp( $email, $s['from_email'] ) && is_email( $email ) ) {
				// Erzwungener Absender: Antworten sollen trotzdem an den ursprünglichen Absender gehen.
				self::$replaced = array(
					'email' => $email,
					'name'  => '',
				);
			}
			return $s['from_email'];
		}
		return $email;
	}

	/**
	 * Absender-Name (wie die Adresse).
	 *
	 * @param string $name Name.
	 */
	public function from_name( $name ): string {
		$s = Smtp_Module::settings();
		if ( null !== self::$replaced && 'WordPress' !== (string) $name ) {
			self::$replaced['name'] = (string) $name;
		}
		if ( '' === $s['from_name'] ) {
			return (string) $name;
		}
		if ( $s['force_from'] || 'WordPress' === (string) $name || '' === (string) $name ) {
			return $s['from_name'];
		}
		return (string) $name;
	}

	/**
	 * PHPMailer für SMTP einrichten.
	 *
	 * @param \PHPMailer\PHPMailer\PHPMailer $phpmailer PHPMailer.
	 */
	public function configure( $phpmailer ): void {
		$config   = Smtp_Module::config();
		$settings = Smtp_Module::settings();
		if ( '' === $config['host'] || ! is_object( $phpmailer ) ) {
			return;
		}

		$phpmailer->isSMTP();
		$phpmailer->Host       = $config['host']; // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase
		$phpmailer->Port       = $config['port']; // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase
		$phpmailer->Timeout    = 15; // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase
		$phpmailer->SMTPSecure = 'none' === $config['security'] ? '' : $config['security']; // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase
		// „Keine“ bedeutet wirklich unverschlüsselt (kein automatisches STARTTLS).
		$phpmailer->SMTPAutoTLS = 'none' !== $config['security']; // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase

		if ( '' !== $config['username'] ) {
			$phpmailer->SMTPAuth = true; // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase
			$phpmailer->Username = $config['username']; // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase
			$phpmailer->Password = $config['password']; // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase
		} else {
			$phpmailer->SMTPAuth = false; // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase
			$phpmailer->Username = ''; // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase
			$phpmailer->Password = ''; // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase
		}

		// WordPress verwendet dasselbe PHPMailer-Objekt für alle E-Mails eines Seitenaufrufs –
		// daher jede Einstellung immer ausdrücklich setzen (auch auf „aus“).
		$phpmailer->SMTPOptions = $settings['skip_ssl_verify'] // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase
			? array(
				'ssl' => array(
					'verify_peer'       => false,
					'verify_peer_name'  => false,
					'allow_self_signed' => true,
				),
			)
			: array();

		// Envelope-Absender (MAIL FROM) immer die eigene Adresse – auch wenn z. B. ein Formular
		// die Adresse des Besuchers als „From“ setzt. Sonst lehnen viele Server („sender not
		// owned“) die E-Mail ab und SPF/DMARC schlagen fehl.
		$envelope = '' !== $settings['from_email'] ? $settings['from_email'] : ( is_email( $config['username'] ) ? $config['username'] : '' );
		$phpmailer->Sender = $envelope; // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase

		if ( null !== self::$transcript || $settings['debug'] ) {
			$phpmailer->SMTPDebug   = 2; // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase
			$phpmailer->Debugoutput = array( self::class, 'debug_line' ); // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase
		} else {
			$phpmailer->SMTPDebug = 0; // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase
		}
	}

	/**
	 * Reply-To auf den ursprünglichen Absender setzen, wenn „Absender erzwingen“ ihn ersetzt hat.
	 *
	 * @param \PHPMailer\PHPMailer\PHPMailer $phpmailer PHPMailer.
	 */
	public function reply_to( $phpmailer ): void {
		$replaced       = self::$replaced;
		self::$replaced = null;
		if ( null === $replaced || ! is_object( $phpmailer ) || ! method_exists( $phpmailer, 'getReplyToAddresses' ) ) {
			return;
		}
		if ( ! $phpmailer->getReplyToAddresses() ) {
			try {
				$phpmailer->addReplyTo( $replaced['email'], $replaced['name'] );
			} catch ( \Throwable $e ) { // phpcs:ignore Generic.CodeAnalysis.EmptyStatement.DetectedCatch -- Ohne Reply-To weiter.
			}
		}
	}

	/**
	 * Eine Zeile des SMTP-Dialogs – ohne Zugangsdaten und ohne E-Mail-Inhalt.
	 *
	 * @param string $line  Zeile.
	 * @param int    $level Debug-Level.
	 */
	public static function debug_line( $line, $level = 0 ): void {
		$line = self::mask( (string) $line );
		if ( '' === $line ) {
			return;
		}
		if ( null !== self::$transcript ) {
			if ( count( self::$transcript ) < 200 ) {
				self::$transcript[] = $line;
			}
			return;
		}
		// Mehrzeilige Antworten in eine Zeile, damit niemand falsche Log-Zeilen einschleusen kann.
		error_log( '[MB All-In-One SMTP] ' . str_replace( array( "\r\n", "\n", "\r" ), ' | ', $line ) ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- Gewollter Debug-Modus.
	}

	/**
	 * Entfernt Zugangsdaten und Inhalte aus einer Debug-Zeile.
	 *
	 * @param string $line Zeile.
	 */
	public static function mask( string $line ): string {
		$line = trim( (string) preg_replace( '/[\x00-\x08\x0B-\x1F\x7F]/', '', $line ) );
		if ( '' === $line ) {
			return '';
		}
		if ( preg_match( '/^CLIENT -> SERVER:\s*(.*)$/s', $line, $m ) ) {
			if ( self::$in_data ) {
				return ''; // E-Mail-Inhalt.
			}
			$parts   = preg_split( '/\s+/', trim( $m[1] ), 3 );
			$command = strtoupper( (string) ( $parts[0] ?? '' ) );
			if ( 'AUTH' === $command ) {
				// Nur das Verfahren (z. B. LOGIN/PLAIN), nie die Daten dahinter.
				return 'CLIENT -> SERVER: AUTH ' . preg_replace( '/[^A-Z0-9_-]/', '', strtoupper( (string) ( $parts[1] ?? '' ) ) ) . ' [Anmeldedaten ausgeblendet]';
			}
			if ( in_array( $command, self::SAFE_COMMANDS, true ) ) {
				return 'CLIENT -> SERVER: ' . mb_substr( trim( $m[1] ), 0, 200, 'UTF-8' );
			}
			// Benutzername/Passwort (Base64) und E-Mail-Inhalt nicht protokollieren.
			return '';
		}
		if ( preg_match( '/^SERVER -> CLIENT:\s*(\d{3})/', $line, $m ) ) {
			self::$in_data = '354' === $m[1];
		}
		// Antworten des Servers (Status-Codes, Fehlermeldungen) bleiben – gekürzt.
		return mb_substr( $line, 0, 300, 'UTF-8' );
	}
}
