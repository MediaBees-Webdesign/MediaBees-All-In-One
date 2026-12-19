<?php
/**
 * „MediaBees-Standard anwenden“: schaltet die Module und Funktionen ein, die auf unseren
 * Kundenseiten zur Grundausstattung gehören.
 *
 * Regeln:
 *  - Es wird nur eingeschaltet, nie ausgeschaltet. Was auf der Seite zusätzlich an ist, bleibt an.
 *  - Es werden nur die hier genannten Schalter gesetzt. Alle anderen Einstellungen der Module
 *    (Spam-Wörter, Weiterleitungen, Farben …) bleiben unberührt.
 *  - Connector und SMTP gehören bewusst nicht dazu (Zugangsdaten je Kunde).
 *  - Module, die per wp-config.php gesperrt sind oder nach einem Absturz ausgeschaltet
 *    wurden, bleiben aus.
 *
 * Die Liste ändern wir bei Bedarf in einem Patch.
 *
 * @package MediaBees\AIO
 */

namespace MediaBees\AIO;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * MediaBees-Standard.
 */
final class Standard_Profile {

	/**
	 * admin-post-Aktion und Nonce.
	 */
	public const ACTION = 'mbaio_apply_standard';

	/**
	 * Module, die eingeschaltet werden.
	 */
	public const MODULES = array(
		'seo',
		'redirects',
		'link-checker',
		'security',
		'spam-protection',
		'activity-log',
		'media-folders',
		'enhancements',
		'back-to-top',
		'smooth-scroll',
		'root-files',
	);

	/**
	 * Funktionen in Modulen: Modul-ID => [ Option, Klasse mit sanitize_settings(), [ Schlüssel => Beschriftung ] ].
	 *
	 * @return array<string, array{0:string, 1:class-string, 2:array<string, string>}>
	 */
	public static function features(): array {
		return array(
			'security'      => array(
				Modules\Security\Security_Module::SETTINGS_OPTION,
				Modules\Security\Security_Module::class,
				array( 'hide_usernames' => __( 'Benutzernamen verbergen', 'mediabees-all-in-one' ) ),
			),
			'enhancements'  => array(
				Modules\Enhancements\Enhancements_Module::SETTINGS_OPTION,
				Modules\Enhancements\Enhancements_Module::class,
				array(
					'admin_menu'          => __( 'Admin-Menü anpassen (MediaBees-Reihenfolge, „Menü reduzieren“ entfernt)', 'mediabees-all-in-one' ),
					'classic_editor'      => __( 'Gutenberg deaktivieren', 'mediabees-all-in-one' ),
					'remove_block_styles' => __( 'CSS des Block-Editors im Frontend nicht laden', 'mediabees-all-in-one' ),
					'admin_bar'           => __( 'Admin-Bar aufräumen', 'mediabees-all-in-one' ),
					'admin_footer'        => __( 'Fußzeile im Admin-Bereich ausblenden', 'mediabees-all-in-one' ),
					'dashboard_widgets'   => __( 'Dashboard-Widgets ausblenden', 'mediabees-all-in-one' ),
					'mediabees_card'      => __( 'MediaBees-Karte im Dashboard', 'mediabees-all-in-one' ),
					'login_modern'        => __( 'Modernes Login-Design', 'mediabees-all-in-one' ),
					'last_login'          => __( 'Spalte „Letzte Anmeldung“', 'mediabees-all-in-one' ),
					'mute_update_mails'   => __( 'Update-Mails abschalten', 'mediabees-all-in-one' ),
					'maintenance_page'    => __( 'Wartungsseite bei Updates', 'mediabees-all-in-one' ),
					'duplicate_menus'     => __( 'Menüs duplizieren', 'mediabees-all-in-one' ),
				),
			),
			'media-folders' => array(
				Modules\Media_Folders\Media_Folders_Module::SETTINGS_OPTION,
				Modules\Media_Folders\Media_Folders_Module::class,
				array(
					'strip_exif' => __( 'Kameradaten entfernen (EXIF, GPS)', 'mediabees-all-in-one' ),
					'webp'       => __( 'JPG und PNG in WebP umwandeln', 'mediabees-all-in-one' ),
					'resize'     => __( 'Zu große Bilder verkleinern', 'mediabees-all-in-one' ),
					'download'   => __( 'Ordner als ZIP herunterladen', 'mediabees-all-in-one' ),
					'infinite'   => __( 'Unendliches Scrollen', 'mediabees-all-in-one' ),
					'replace'    => __( 'Datei ersetzen erlauben', 'mediabees-all-in-one' ),
					'svg'        => __( 'SVG-Upload erlauben', 'mediabees-all-in-one' ),
				),
			),
			'spam-protection' => array(
				Modules\Spam_Protection\Spam_Protection_Module::SETTINGS_OPTION,
				Modules\Spam_Protection\Spam_Protection_Module::class,
				array( 'obfuscate_emails' => __( 'E-Mail-Adressen verschleiern', 'mediabees-all-in-one' ) ),
			),
			'root-files'    => array(
				Modules\Root_Files\Root_Files_Module::SETTINGS_OPTION,
				Modules\Root_Files\Root_Files_Module::class,
				array( 'ai_enabled' => __( 'KI-Crawler-Regeln (KI-Training sperren)', 'mediabees-all-in-one' ) ),
			),
			'back-to-top'   => array(
				Modules\Back_To_Top\Back_To_Top_Module::SETTINGS_OPTION,
				Modules\Back_To_Top\Back_To_Top_Module::class,
				array(
					'hide_tablet' => __( 'Auf Tablets ausblenden', 'mediabees-all-in-one' ),
					'hide_mobile' => __( 'Auf Smartphones ausblenden', 'mediabees-all-in-one' ),
				),
			),
		);
	}

	/**
	 * Hooks registrieren.
	 */
	public static function register(): void {
		add_action( 'admin_post_' . self::ACTION, array( self::class, 'handle' ) );
	}

	/**
	 * Ist ein Modul gesperrt (wp-config.php) oder nach einem Absturz aus?
	 *
	 * @param string $id Modul-ID.
	 */
	private static function blocked( string $id ): bool {
		return Module_Guard::is_forced_off( $id ) || isset( Module_Guard::crashes()[ $id ] );
	}

	/**
	 * Was der Knopf tun würde.
	 *
	 * @return array<int, array{label:string, state:string, group:string}> state: on (schon an) | change (wird eingeschaltet) | blocked.
	 */
	public static function plan(): array {
		$registry = Plugin::instance()->registry();
		$rows     = array();
		foreach ( self::MODULES as $id ) {
			$module = $registry->get( $id );
			if ( ! $module ) {
				continue;
			}
			$state  = $registry->is_enabled( $id ) ? 'on' : ( self::blocked( $id ) ? 'blocked' : 'change' );
			$rows[] = array(
				'label' => $module->name(),
				'state' => $state,
				'group' => $module->name(),
			);
			if ( ! isset( self::features()[ $id ] ) ) {
				continue;
			}
			[ $option, $class, $keys ] = self::features()[ $id ];
			$current                   = $class::settings();
			foreach ( $keys as $key => $label ) {
				$rows[] = array(
					'label' => $label,
					'state' => ! empty( $current[ $key ] ) ? 'on' : ( 'blocked' === $state ? 'blocked' : 'change' ),
					'group' => $module->name(),
				);
			}
		}
		return $rows;
	}

	/**
	 * Anwenden.
	 *
	 * @return int Anzahl eingeschalteter Module und Funktionen.
	 */
	public static function apply(): int {
		$registry = Plugin::instance()->registry();
		$count    = 0;
		foreach ( self::MODULES as $id ) {
			if ( $registry->is_enabled( $id ) || self::blocked( $id ) || ! $registry->get( $id ) ) {
				continue;
			}
			if ( $registry->set_enabled( $id, true ) ) {
				++$count;
			}
		}
		foreach ( self::features() as $id => [ $option, $class, $keys ] ) {
			if ( ! $registry->is_enabled( $id ) ) {
				continue;
			}
			$current = $class::settings();
			$changed = false;
			foreach ( array_keys( $keys ) as $key ) {
				if ( empty( $current[ $key ] ) ) {
					$current[ $key ] = true;
					$changed         = true;
					++$count;
				}
			}
			if ( $changed ) {
				update_option( $option, $class::sanitize_settings( $current ) );
			}
		}
		return $count;
	}

	/**
	 * Formular absenden.
	 */
	public static function handle(): void {
		if ( ! current_user_can( Admin_Dashboard::CAPABILITY ) ) {
			wp_die( esc_html__( 'Du hast keine Berechtigung für diese Seite.', 'mediabees-all-in-one' ), 403 );
		}
		check_admin_referer( self::ACTION );
		$count = self::apply();
		wp_safe_redirect( add_query_arg( 'mbaio-standard', (string) $count, Admin_Dashboard::page_url( Admin_Dashboard::SETTINGS_SLUG ) ) . '#mbaio-standard' );
		exit;
	}

	/**
	 * Karte „MediaBees-Standard“ auf der Seite Einstellungen.
	 */
	public static function render_card(): void {
		$plan    = self::plan();
		$changes = count( array_filter( $plan, static fn( $row ) => 'change' === $row['state'] ) );
		Admin_Ui::card_start( 'mbaio-standard', __( 'MediaBees-Standard', 'mediabees-all-in-one' ), __( 'Schaltet mit einem Klick die Grundausstattung unserer Kundenseiten ein. Es wird nur eingeschaltet, nie ausgeschaltet, und alle übrigen Einstellungen der Module bleiben, wie sie sind. Connector und SMTP gehören nicht dazu – die richtest du pro Seite ein.', 'mediabees-all-in-one' ) );

		if ( isset( $_GET['mbaio-standard'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Nur Anzeige.
			$done = absint( wp_unslash( $_GET['mbaio-standard'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			Admin_Ui::notice(
				'success',
				$done > 0
					/* translators: %d: Anzahl */
					? sprintf( _n( 'MediaBees-Standard angewendet: %d Modul bzw. Funktion eingeschaltet.', 'MediaBees-Standard angewendet: %d Module und Funktionen eingeschaltet.', $done, 'mediabees-all-in-one' ), $done )
					: __( 'Es war schon alles eingeschaltet.', 'mediabees-all-in-one' )
			);
		}
		$labels = array(
			'on'      => __( 'schon an', 'mediabees-all-in-one' ),
			'change'  => __( 'wird eingeschaltet', 'mediabees-all-in-one' ),
			'blocked' => __( 'gesperrt (wp-config.php oder nach Fehler) – bleibt aus', 'mediabees-all-in-one' ),
		);
		$icons  = array(
			'on'      => 'dashicons-yes',
			'change'  => 'dashicons-arrow-right-alt',
			'blocked' => 'dashicons-lock',
		);
		?>
		<ul class="mbaio-standard-list">
			<?php foreach ( $plan as $row ) : ?>
				<?php $sub = $row['label'] !== $row['group']; ?>
				<li class="mbaio-standard-list__item is-<?php echo esc_attr( $row['state'] ); ?><?php echo $sub ? ' is-sub' : ''; ?>">
					<span class="dashicons <?php echo esc_attr( $icons[ $row['state'] ] ); ?>" aria-hidden="true"></span>
					<span class="mbaio-standard-list__label"><?php echo esc_html( $row['label'] ); ?></span>
					<span class="mbaio-standard-list__state"><?php echo esc_html( $labels[ $row['state'] ] ); ?></span>
				</li>
			<?php endforeach; ?>
		</ul>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" data-mbaio-confirm="<?php /* translators: %d: Anzahl */ echo esc_attr( sprintf( _n( '%d Modul bzw. Funktion einschalten?', '%d Module und Funktionen einschalten?', $changes, 'mediabees-all-in-one' ), $changes ) ); ?>">
			<input type="hidden" name="action" value="<?php echo esc_attr( self::ACTION ); ?>" />
			<?php wp_nonce_field( self::ACTION ); ?>
			<p>
				<button type="submit" class="button mbaio-button-secondary" <?php disabled( 0 === $changes ); ?>>
					<?php echo 0 === $changes ? esc_html__( 'MediaBees-Standard ist komplett aktiv', 'mediabees-all-in-one' ) : esc_html__( 'MediaBees-Standard anwenden', 'mediabees-all-in-one' ); ?>
				</button>
			</p>
		</form>
		<?php
		Admin_Ui::card_end();
	}
}
