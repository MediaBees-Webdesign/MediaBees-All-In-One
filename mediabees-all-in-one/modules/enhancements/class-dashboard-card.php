<?php
/**
 * MediaBees-Karte oben im WordPress-Dashboard: Begrüßung mit Datum und Uhrzeit, Kontaktdaten,
 * eine kurze Übersicht (Besucher, Link-Prüfung, letztes Backup, System), die Zeile „Auf einen
 * Blick“ (Seiten, Beiträge, Medien; für Administratoren zusätzlich Benutzer und Plugins) und
 * für Administratoren die Schutz-Zeile (Spam und Anmeldeversuche der letzten 7 Tage).
 *
 * Die Karte ist fest (nicht wegklickbar) und für alle sichtbar, die das Dashboard sehen.
 * Die Zahlen sieht nur, wer Beiträge bearbeiten darf; Links zu Seiten, die jemand nicht
 * öffnen darf, fehlen. Kacheln zu ausgeschalteten Modulen bzw. ohne WPvivid entfallen.
 *
 * @package MediaBees\AIO
 */

namespace MediaBees\AIO\Modules\Enhancements;

use MediaBees\AIO\Plugin;
use MediaBees\AIO\Modules\Statistics;
use MediaBees\AIO\Modules\Link_Checker;
use MediaBees\AIO\Modules\Security;
use MediaBees\AIO\Modules\Spam_Protection;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Dashboard-Karte.
 */
final class Dashboard_Card {

	/**
	 * HTML-ID der Karte.
	 */
	public const ID = 'mbaio-dash-card';

	/**
	 * Kontaktdaten.
	 */
	private const PHONE      = '02323 5851085';
	private const PHONE_LINK = '+4923235851085';
	private const EMAIL      = 'info@mediabees.de';

	/**
	 * Wer die Zahlen sieht.
	 */
	private const DATA_CAPABILITY = 'edit_posts';

	/**
	 * Wer Benutzer, Plugins und die Schutz-Zeile sieht (Administratoren).
	 */
	private const ADMIN_CAPABILITY = 'manage_options';

	/**
	 * Website von MediaBees (Logo-Link).
	 */
	private const WEBSITE = 'https://mediabees.de/';

	/**
	 * Zwischenspeicher für die Größe des Upload-Ordners.
	 */
	private const UPLOAD_SIZE_TRANSIENT = 'mbaio_dash_upload_size';

	/**
	 * Aufgaben-Hook von WPvivid und Liste der Backups.
	 */
	private const WPVIVID_EVENT = 'wpvivid_main_schedule_event';
	private const WPVIVID_LIST  = 'wpvivid_backup_list';

	/**
	 * Hooks registrieren.
	 */
	public function register(): void {
		if ( ! is_admin() ) {
			return;
		}
		add_action( 'admin_notices', array( $this, 'render' ), 1 );
		add_action( 'admin_enqueue_scripts', array( $this, 'assets' ) );
	}

	/**
	 * Nur auf dem Dashboard.
	 */
	private static function on_dashboard(): bool {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		return $screen && 'dashboard' === $screen->id && ! is_network_admin();
	}

	/**
	 * Styles und das kleine Skript, das die Karte unter die Überschrift „Dashboard“ setzt.
	 *
	 * @param string $hook_suffix Seite.
	 */
	public function assets( $hook_suffix ): void {
		if ( 'index.php' !== $hook_suffix ) {
			return;
		}
		wp_enqueue_style( 'mbaio-dash-card', MBAIO_URL . 'modules/enhancements/assets/dashboard-card.css', array( 'dashicons' ), MBAIO_VERSION );
		// Ohne JavaScript steht die Karte über der Überschrift – das ist auch in Ordnung.
		wp_register_script( 'mbaio-dash-card', false, array(), MBAIO_VERSION, true );
		wp_enqueue_script( 'mbaio-dash-card' );
		wp_add_inline_script(
			'mbaio-dash-card',
			'(function(){var c=document.getElementById("' . self::ID . '"),h=document.querySelector("#wpbody-content .wrap > h1");if(c&&h){h.parentNode.insertBefore(c,h.nextSibling);}c&&c.classList.add("is-placed");}());'
		);
	}

	/**
	 * Karte ausgeben.
	 */
	public function render(): void {
		if ( ! self::on_dashboard() ) {
			return;
		}
		$user = wp_get_current_user();
		$name = trim( (string) $user->first_name );
		$name = '' !== $name ? $name : (string) $user->display_name;

		$tiles  = current_user_can( self::DATA_CAPABILITY ) ? self::tiles() : array();
		$glance = current_user_can( self::DATA_CAPABILITY ) ? self::safe( array( self::class, 'glance' ) ) : '';
		$shield = current_user_can( self::ADMIN_CAPABILITY ) ? self::safe( array( self::class, 'shield' ) ) : '';
		$now    = time();
		?>
		<section id="<?php echo esc_attr( self::ID ); ?>" class="mbaio-dash" aria-labelledby="mbaio-dash-title">
			<span class="mbaio-dash__deco" aria-hidden="true"></span>
			<div class="mbaio-dash__top">
				<div class="mbaio-dash__welcome">
					<a class="mbaio-dash__logo-link" href="<?php echo esc_url( self::WEBSITE ); ?>" target="_blank" rel="noopener"><img class="mbaio-dash__logo" src="<?php echo esc_url( MBAIO_URL . 'assets/admin/mediabees-logo.svg' ); ?>" alt="<?php esc_attr_e( 'MediaBees – Website öffnen (neuer Tab)', 'mediabees-all-in-one' ); ?>" width="112" height="40" /></a>
					<p class="mbaio-dash__now"><time datetime="<?php echo esc_attr( wp_date( 'c', $now ) ); ?>">
						<?php
						/* translators: 1: Datum, 2: Uhrzeit */
						echo esc_html( sprintf( __( '%1$s · %2$s Uhr', 'mediabees-all-in-one' ), wp_date( 'l, j. F Y', $now ), wp_date( 'H:i', $now ) ) );
						?>
					</time></p>
					<h2 id="mbaio-dash-title" class="mbaio-dash__title">
						<?php
						echo esc_html(
							'' !== $name
								/* translators: %s: Vorname */
								? sprintf( __( 'Willkommen zurück, %s!', 'mediabees-all-in-one' ), $name )
								: __( 'Willkommen zurück!', 'mediabees-all-in-one' )
						);
						?>
					</h2>
					<p class="mbaio-dash__lead"><?php esc_html_e( 'Du hast Fragen, Änderungswünsche oder etwas funktioniert nicht?', 'mediabees-all-in-one' ); ?><br /><?php esc_html_e( 'Melde dich gern bei uns.', 'mediabees-all-in-one' ); ?></p>
				</div>
				<div class="mbaio-dash__contact">
					<h3 class="mbaio-dash__kicker"><?php esc_html_e( 'So erreichst du uns', 'mediabees-all-in-one' ); ?></h3>
					<ul class="mbaio-dash__contact-list">
						<li>
							<span class="mbaio-dash__ci dashicons dashicons-phone" aria-hidden="true"></span>
							<a href="<?php echo esc_url( 'tel:' . self::PHONE_LINK ); ?>"><span class="screen-reader-text"><?php esc_html_e( 'Telefon:', 'mediabees-all-in-one' ); ?> </span><?php echo esc_html( self::PHONE ); ?></a>
						</li>
						<li>
							<span class="mbaio-dash__ci dashicons dashicons-email-alt" aria-hidden="true"></span>
							<a href="<?php echo esc_url( 'mailto:' . self::EMAIL ); ?>"><span class="screen-reader-text"><?php esc_html_e( 'E-Mail:', 'mediabees-all-in-one' ); ?> </span><?php echo esc_html( self::EMAIL ); ?></a>
						</li>
						<li>
							<span class="mbaio-dash__ci dashicons dashicons-clock" aria-hidden="true"></span>
							<dl class="mbaio-dash__hours">
								<dt><span class="screen-reader-text"><?php esc_html_e( 'Bürozeiten:', 'mediabees-all-in-one' ); ?> </span><abbr title="<?php esc_attr_e( 'Montag bis Donnerstag', 'mediabees-all-in-one' ); ?>"><?php esc_html_e( 'Mo – Do', 'mediabees-all-in-one' ); ?></abbr>:</dt>
								<dd><?php esc_html_e( '9:00 – 16:00 Uhr', 'mediabees-all-in-one' ); ?></dd>
								<dt><abbr title="<?php esc_attr_e( 'Freitag', 'mediabees-all-in-one' ); ?>"><?php esc_html_e( 'Fr', 'mediabees-all-in-one' ); ?></abbr>:</dt>
								<dd><?php esc_html_e( '9:00 – 13:00 Uhr', 'mediabees-all-in-one' ); ?></dd>
							</dl>
						</li>
					</ul>
				</div>
			</div>
			<?php if ( $tiles ) : ?>
				<div class="mbaio-dash__tiles">
					<?php
					foreach ( $tiles as $tile ) {
						echo $tile; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Kacheln maskieren alle Werte.
					}
					?>
				</div>
			<?php endif; ?>
			<?php
			echo $glance; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Alle Werte maskiert.
			echo $shield; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Alle Werte maskiert.
			?>
		</section>
		<?php
	}

	/**
	 * Alle Kacheln (fertiges HTML).
	 *
	 * @return string[]
	 */
	private static function tiles(): array {
		$registry = Plugin::instance()->registry();
		$tiles    = array();
		$builders = array(
			'visitors' => $registry->is_enabled( 'statistics' ) && class_exists( Statistics\Db::class ),
			'links'    => $registry->is_enabled( 'link-checker' ) && class_exists( Link_Checker\Db::class ),
			'backup'   => self::wpvivid_active(),
			'system'   => true,
		);
		foreach ( $builders as $key => $show ) {
			if ( ! $show ) {
				continue;
			}
			try {
				$html = match ( $key ) {
					'visitors' => self::tile_visitors(),
					'links'    => self::tile_links(),
					'backup'   => self::tile_backup(),
					default    => self::tile_system(),
				};
			} catch ( \Throwable $e ) {
				$html = '';
			}
			if ( '' !== $html ) {
				$tiles[] = $html;
			}
		}
		return $tiles;
	}

	/**
	 * Teil der Karte erzeugen; ein Fehler darin lässt nur diesen Teil weg.
	 *
	 * @param callable $builder Erzeuger.
	 */
	private static function safe( callable $builder ): string {
		try {
			return (string) $builder();
		} catch ( \Throwable $e ) {
			return '';
		}
	}

	/**
	 * Entwürfe und geplante Einträge als kurzer Text („2 Entwürfe · 1 geplant“).
	 *
	 * @param object $counts Ergebnis von wp_count_posts().
	 */
	private static function drafts_text( object $counts ): string {
		$parts  = array();
		$drafts = (int) ( $counts->draft ?? 0 ) + (int) ( $counts->pending ?? 0 );
		$future = (int) ( $counts->future ?? 0 );
		if ( $drafts ) {
			/* translators: %s: Anzahl */
			$parts[] = sprintf( _n( '%s Entwurf', '%s Entwürfe', $drafts, 'mediabees-all-in-one' ), number_format_i18n( $drafts ) );
		}
		if ( $future ) {
			/* translators: %s: Anzahl */
			$parts[] = sprintf( __( '%s geplant', 'mediabees-all-in-one' ), number_format_i18n( $future ) );
		}
		return $parts ? implode( ' · ', $parts ) : __( 'keine Entwürfe', 'mediabees-all-in-one' );
	}

	/**
	 * Größe des Upload-Ordners (einmal täglich berechnet; bei sehr großen Ordnern höchstens
	 * 3 Sekunden, sonst ohne Angabe).
	 *
	 * @return int|null Bytes.
	 */
	public static function upload_size(): ?int {
		$cached = get_transient( self::UPLOAD_SIZE_TRANSIENT );
		if ( is_array( $cached ) && array_key_exists( 'bytes', $cached ) ) {
			return null === $cached['bytes'] ? null : (int) $cached['bytes'];
		}
		$dir   = wp_upload_dir( null, false );
		$bytes = null;
		if ( empty( $dir['error'] ) && is_dir( $dir['basedir'] ) && function_exists( 'recurse_dirsize' ) ) {
			// Eigener leerer Zwischenspeicher: frisch rechnen, nicht den von WordPress nutzen
			// (der wird nur bei Uploads über WordPress geleert, nicht z. B. per FTP).
			$cache = array();
			$size  = recurse_dirsize( $dir['basedir'], null, 3, $cache );
			$bytes = is_numeric( $size ) ? (int) $size : null;
		}
		set_transient( self::UPLOAD_SIZE_TRANSIENT, array( 'bytes' => $bytes ), null === $bytes ? HOUR_IN_SECONDS : DAY_IN_SECONDS );
		return $bytes;
	}

	/**
	 * Eintrag der Zeile „Auf einen Blick“.
	 *
	 * @param string $key   Schlüssel (CSS-Klasse).
	 * @param int    $num   Zahl.
	 * @param string $label Bezeichnung.
	 * @param string $sub   Zusatz.
	 * @param string $url   Link (leer = keiner).
	 * @param bool   $warn  Zusatz hervorheben.
	 */
	private static function glance_item( string $key, int $num, string $label, string $sub, string $url, bool $warn = false ): string {
		$main = '<span class="mbaio-dash__gl-num">' . esc_html( number_format_i18n( $num ) ) . '</span><span class="mbaio-dash__gl-label">' . esc_html( $label ) . '</span>';
		$main = '' !== $url ? '<a class="mbaio-dash__gl-main" href="' . esc_url( $url ) . '">' . $main . '</a>' : '<span class="mbaio-dash__gl-main">' . $main . '</span>';
		$sub  = '' !== $sub ? '<span class="mbaio-dash__gl-sub' . ( $warn ? ' is-warn' : '' ) . '">' . esc_html( $sub ) . '</span>' : '';
		return '<li class="mbaio-dash__gl mbaio-dash__gl--' . esc_attr( $key ) . '">' . $main . $sub . '</li>';
	}

	/**
	 * Zeile „Auf einen Blick“.
	 */
	public static function glance(): string {
		$items = array();

		$pages   = wp_count_posts( 'page' );
		$items[] = self::glance_item( 'pages', (int) ( $pages->publish ?? 0 ), _n( 'Seite', 'Seiten', (int) ( $pages->publish ?? 0 ), 'mediabees-all-in-one' ), self::drafts_text( $pages ), current_user_can( 'edit_pages' ) ? admin_url( 'edit.php?post_type=page' ) : '' );

		// Beiträge nur, wenn die Website welche nutzt.
		$posts = wp_count_posts( 'post' );
		$used  = (int) ( $posts->publish ?? 0 ) + (int) ( $posts->future ?? 0 ) + (int) ( $posts->draft ?? 0 ) + (int) ( $posts->pending ?? 0 ) + (int) ( $posts->private ?? 0 );
		if ( $used > 0 ) {
			$items[] = self::glance_item( 'posts', (int) ( $posts->publish ?? 0 ), _n( 'Beitrag', 'Beiträge', (int) ( $posts->publish ?? 0 ), 'mediabees-all-in-one' ), self::drafts_text( $posts ), admin_url( 'edit.php' ) );
		}

		$media = 0;
		foreach ( (array) wp_count_attachments() as $mime => $count ) {
			if ( 'trash' !== $mime ) {
				$media += (int) $count;
			}
		}
		$bytes = self::upload_size();
		/* translators: %s: Größe, z. B. „1,2 GB“ */
		$sub     = null !== $bytes ? sprintf( __( '%s belegt', 'mediabees-all-in-one' ), size_format( $bytes, $bytes >= GB_IN_BYTES ? 1 : 0 ) ) : '';
		$items[] = self::glance_item( 'media', $media, _n( 'Medium', 'Medien', $media, 'mediabees-all-in-one' ), $sub, current_user_can( 'upload_files' ) ? admin_url( 'upload.php' ) : '' );

		if ( current_user_can( self::ADMIN_CAPABILITY ) ) {
			$users   = count_users();
			$total   = (int) ( $users['total_users'] ?? 0 );
			$admins  = (int) ( $users['avail_roles']['administrator'] ?? 0 );
			$items[] = self::glance_item(
				'users',
				$total,
				_n( 'Benutzer', 'Benutzer', $total, 'mediabees-all-in-one' ),
				/* translators: %s: Anzahl */
				sprintf( _n( 'davon %s Administrator', 'davon %s Administratoren', $admins, 'mediabees-all-in-one' ), number_format_i18n( $admins ) ),
				current_user_can( 'list_users' ) ? admin_url( 'users.php' ) : ''
			);

			if ( ! function_exists( 'get_plugins' ) ) {
				require_once ABSPATH . 'wp-admin/includes/plugin.php';
			}
			$plugins = count( get_plugins() );
			$update  = get_site_transient( 'update_plugins' );
			$pending = is_object( $update ) && isset( $update->response ) && is_array( $update->response ) ? count( $update->response ) : 0;
			$url     = $pending && current_user_can( 'update_plugins' ) ? admin_url( 'update-core.php' ) : ( current_user_can( 'activate_plugins' ) ? admin_url( 'plugins.php' ) : '' );
			$items[] = self::glance_item(
				'plugins',
				$plugins,
				_n( 'Plugin', 'Plugins', $plugins, 'mediabees-all-in-one' ),
				$pending
					/* translators: %s: Anzahl */
					? sprintf( _n( '%s Update verfügbar', '%s Updates verfügbar', $pending, 'mediabees-all-in-one' ), number_format_i18n( $pending ) )
					: __( 'alle aktuell', 'mediabees-all-in-one' ),
				$url,
				$pending > 0
			);
		}

		return '<div class="mbaio-dash__glance"><h3 class="mbaio-dash__th"><span class="dashicons dashicons-visibility" aria-hidden="true"></span>' . esc_html__( 'Auf einen Blick', 'mediabees-all-in-one' ) . '</h3>'
			. '<div class="mbaio-dash__glance-clip"><ul class="mbaio-dash__glance-list">' . implode( '', $items ) . '</ul></div></div>';
	}

	/**
	 * Schutz-Zeile: abgefangener Spam (Modul Spamschutz) und abgewehrte Anmeldeversuche
	 * (Modul Sicherheit, Login-Schutz) der letzten 7 Tage. Teile ausgeschalteter Module entfallen.
	 */
	public static function shield(): string {
		$registry = Plugin::instance()->registry();
		$parts    = array();
		if ( $registry->is_enabled( 'spam-protection' ) && class_exists( Spam_Protection\Spam_Protection_Module::class ) ) {
			$spam = Spam_Protection\Spam_Protection_Module::blocked_recent( 7 );
			/* translators: %s: Anzahl */
			$parts[] = sprintf( _n( '%s Spam-Nachricht abgefangen', '%s Spam-Nachrichten abgefangen', $spam, 'mediabees-all-in-one' ), '<strong>' . esc_html( number_format_i18n( $spam ) ) . '</strong>' );
		}
		if ( $registry->is_enabled( 'security' ) && class_exists( Security\Login_Guard::class ) ) {
			$settings = Security\Security_Module::settings();
			if ( ! empty( $settings['login_guard'] ) && ! Security\Login_Guard::disabled_by_constant() ) {
				$tries = Security\Login_Guard::recent_attempts( 7 );
				/* translators: %s: Anzahl */
				$parts[] = sprintf( _n( '%s Anmeldeversuch blockiert', '%s Anmeldeversuche blockiert', $tries, 'mediabees-all-in-one' ), '<strong>' . esc_html( number_format_i18n( $tries ) ) . '</strong>' );
			}
		}
		if ( ! $parts ) {
			return '';
		}
		return '<p class="mbaio-dash__shield"><span class="dashicons dashicons-shield" aria-hidden="true"></span><span>'
			. esc_html__( 'Geschützt in den letzten 7 Tagen:', 'mediabees-all-in-one' ) . ' ' . implode( ' · ', $parts ) . '</span></p>';
	}

	/**
	 * Rahmen einer Kachel.
	 *
	 * @param string $key   Schlüssel (für die CSS-Klasse).
	 * @param string $icon  Dashicon.
	 * @param string $title Überschrift.
	 * @param string $body  Inhalt (HTML, bereits maskiert).
	 * @param string $url   Link unten (leer = keiner).
	 * @param string $label Linktext.
	 */
	private static function tile( string $key, string $icon, string $title, string $body, string $url = '', string $label = '' ): string {
		$html  = '<div class="mbaio-dash__tile mbaio-dash__tile--' . esc_attr( $key ) . '">';
		$html .= '<h3 class="mbaio-dash__th"><span class="dashicons ' . esc_attr( $icon ) . '" aria-hidden="true"></span>' . esc_html( $title ) . '</h3>';
		$html .= $body;
		if ( '' !== $url ) {
			$html .= '<a class="mbaio-dash__more" href="' . esc_url( $url ) . '">' . esc_html( $label ) . ' <span aria-hidden="true">→</span></a>';
		}
		return $html . '</div>';
	}

	/**
	 * Kachel „Besucher“.
	 */
	private static function tile_visitors(): string {
		Statistics\Db::maybe_install();
		$today = current_time( 'Y-m-d' );
		$from  = Statistics\Report::shift( $today, -6 );
		$week  = Statistics\Db::totals( $from, $today );
		$month = Statistics\Db::totals( Statistics\Report::shift( $today, -29 ), $today );
		$daily = Statistics\Db::daily( $from, $today );
		$top   = Statistics\Db::pages( $from, $today, 1 );

		// Groß die letzten 7 Tage (bei wenig besuchten Seiten wirkt „0 heute“ ungünstig), klein die letzten 30 Tage.
		$body = '<p class="mbaio-dash__big">' . esc_html( number_format_i18n( $week['visitors'] ) ) . '<small>' . esc_html__( 'in den letzten 7 Tagen', 'mediabees-all-in-one' ) . '</small></p>';
		/* translators: %s: Anzahl */
		$sub = sprintf( __( '%s in den letzten 30 Tagen', 'mediabees-all-in-one' ), number_format_i18n( $month['visitors'] ) );
		if ( $top && (int) $top[0]['views'] > 0 ) {
			/* translators: %s: Seite */
			$sub .= ' · ' . sprintf( __( 'meistbesucht: %s', 'mediabees-all-in-one' ), Statistics\Report::page_label( $top[0] )['title'] );
		}
		$body .= '<p class="mbaio-dash__sub">' . esc_html( $sub ) . '</p>';

		$max = 1;
		foreach ( $daily as $v ) {
			$max = max( $max, (int) $v['visitors'] );
		}
		$bars = '';
		foreach ( $daily as $day => $v ) {
			$pct   = $v['visitors'] > 0 ? max( 6, (int) round( (int) $v['visitors'] / $max * 100 ) ) : 2;
			$bars .= '<span style="height:' . (int) $pct . '%" title="' . esc_attr( Statistics\Report::format_day( (string) $day, 'D, j.n.' ) . ': ' . number_format_i18n( (int) $v['visitors'] ) ) . '"></span>';
		}
		$body .= '<div class="mbaio-dash__spark" role="img" aria-label="' . esc_attr__( 'Besucher pro Tag, letzte 7 Tage', 'mediabees-all-in-one' ) . '">' . $bars . '</div>';

		$url = current_user_can( Statistics\Stats_Page::CAPABILITY ) ? Statistics\Stats_Page::url() : '';
		return self::tile( 'visitors', 'dashicons-chart-bar', __( 'Besucher', 'mediabees-all-in-one' ), $body, $url, __( 'Zur Statistik', 'mediabees-all-in-one' ) );
	}

	/**
	 * Kachel „Link-Prüfung“.
	 */
	private static function tile_links(): string {
		$summary  = Link_Checker\Db::summary();
		$progress = Link_Checker\Scanner::progress();
		$checked  = $summary['finished']
			/* translators: %s: Datum */
			? sprintf( __( 'letzte Prüfung: %s', 'mediabees-all-in-one' ), self::when( $summary['finished'] ) )
			: '';

		if ( $progress['running'] ) {
			$state = array( 'run', __( 'Prüfung läuft …', 'mediabees-all-in-one' ), (string) $progress['text'] );
		} elseif ( '' !== $summary['error'] && $summary['error_time'] >= $summary['finished'] ) {
			$state = array( 'warn', __( 'Prüfung nicht möglich', 'mediabees-all-in-one' ), $summary['error'] );
		} elseif ( ! $summary['finished'] ) {
			$state = array( 'none', __( 'Noch nicht geprüft', 'mediabees-all-in-one' ), __( 'Die erste Prüfung läuft automatisch in der Nacht.', 'mediabees-all-in-one' ) );
		} elseif ( $summary['broken'] ) {
			/* translators: %s: Anzahl */
			$state = array( 'bad', sprintf( _n( '%s defekter Link', '%s defekte Links', $summary['broken'], 'mediabees-all-in-one' ), number_format_i18n( $summary['broken'] ) ), $checked );
		} else {
			$sub = $summary['total']
				/* translators: %s: Anzahl */
				? sprintf( _n( '%s Link geprüft', '%s Links geprüft', $summary['total'], 'mediabees-all-in-one' ), number_format_i18n( $summary['total'] ) ) . ' · ' . $checked
				: $checked;
			if ( $summary['hints'] ) {
				/* translators: %s: Anzahl */
				$sub .= ' · ' . sprintf( _n( '%s Hinweis', '%s Hinweise', $summary['hints'], 'mediabees-all-in-one' ), number_format_i18n( $summary['hints'] ) );
			}
			$state = array( 'ok', __( 'Keine defekten Links', 'mediabees-all-in-one' ), $sub );
		}
		$icons = array(
			'ok'   => 'dashicons-yes-alt',
			'bad'  => 'dashicons-dismiss',
			'warn' => 'dashicons-warning',
			'run'  => 'dashicons-update',
			'none' => 'dashicons-clock',
		);
		$body  = '<p class="mbaio-dash__status is-' . esc_attr( $state[0] ) . '"><span class="dashicons ' . esc_attr( $icons[ $state[0] ] ) . '" aria-hidden="true"></span>' . esc_html( $state[1] ) . '</p>';
		$body .= '' !== $state[2] ? '<p class="mbaio-dash__sub">' . esc_html( $state[2] ) . '</p>' : '';

		$url   = current_user_can( Link_Checker\Settings_Page::CAPABILITY ) ? Link_Checker\Settings_Page::url() : '';
		$label = $summary['broken'] ? __( 'Defekte Links ansehen', 'mediabees-all-in-one' ) : __( 'Zur Link-Prüfung', 'mediabees-all-in-one' );
		return self::tile( 'links', 'dashicons-admin-links', __( 'Link-Prüfung', 'mediabees-all-in-one' ), $body, $url, $label );
	}

	/**
	 * Ist WPvivid aktiv?
	 */
	private static function wpvivid_active(): bool {
		return defined( 'WPVIVID_PLUGIN_VERSION' ) || class_exists( 'WPvivid' );
	}

	/**
	 * Letztes Backup aus der Liste von WPvivid (Hochgeladene zählen nicht).
	 *
	 * @return array{time:int, auto:bool}|null
	 */
	public static function last_backup(): ?array {
		$list = get_option( self::WPVIVID_LIST, array() );
		if ( ! is_array( $list ) ) {
			return null;
		}
		$last = null;
		foreach ( $list as $item ) {
			if ( ! is_array( $item ) || empty( $item['create_time'] ) || ! is_numeric( $item['create_time'] ) ) {
				continue;
			}
			$type = isset( $item['type'] ) ? (string) $item['type'] : '';
			if ( 'Upload' === $type ) {
				continue;
			}
			$time = (int) $item['create_time'];
			if ( null === $last || $time > $last['time'] ) {
				$last = array(
					'time' => $time,
					'auto' => 'Cron' === $type,
				);
			}
		}
		return $last;
	}

	/**
	 * Zeitplan von WPvivid: Abstand in Sekunden und Text („wöchentlich“) oder null.
	 *
	 * @return array{interval:int, label:string}|null
	 */
	public static function backup_schedule(): ?array {
		$recurrence = wp_get_schedule( self::WPVIVID_EVENT );
		if ( ! is_string( $recurrence ) || '' === $recurrence ) {
			return null;
		}
		$labels    = array(
			'hourly'      => __( 'stündlich', 'mediabees-all-in-one' ),
			'12hours'     => __( 'alle 12 Stunden', 'mediabees-all-in-one' ),
			'twicedaily'  => __( 'alle 12 Stunden', 'mediabees-all-in-one' ),
			'daily'       => __( 'täglich', 'mediabees-all-in-one' ),
			'onceday'     => __( 'täglich', 'mediabees-all-in-one' ),
			'weekly'      => __( 'wöchentlich', 'mediabees-all-in-one' ),
			'fortnightly' => __( 'alle zwei Wochen', 'mediabees-all-in-one' ),
			'monthly'     => __( 'monatlich', 'mediabees-all-in-one' ),
			'montly'      => __( 'monatlich', 'mediabees-all-in-one' ),
		);
		$key       = (string) preg_replace( '/^wpvivid_/', '', $recurrence );
		$schedules = wp_get_schedules();
		$interval  = isset( $schedules[ $recurrence ]['interval'] ) ? (int) $schedules[ $recurrence ]['interval'] : 0;
		$label     = $labels[ $key ] ?? ( isset( $schedules[ $recurrence ]['display'] ) ? (string) $schedules[ $recurrence ]['display'] : __( 'regelmäßig', 'mediabees-all-in-one' ) );
		return array(
			'interval' => $interval,
			'label'    => $label,
		);
	}

	/**
	 * Kachel „Letztes Backup“.
	 */
	private static function tile_backup(): string {
		$last     = self::last_backup();
		$schedule = self::backup_schedule();
		$plan     = $schedule
			/* translators: %s: z. B. „wöchentlich“ */
			? sprintf( __( 'automatisch %s mit WPvivid', 'mediabees-all-in-one' ), $schedule['label'] )
			: __( 'Kein automatisches Backup eingerichtet', 'mediabees-all-in-one' );

		if ( null === $last ) {
			$body = '<p class="mbaio-dash__status is-warn"><span class="dashicons dashicons-warning" aria-hidden="true"></span>' . esc_html__( 'Noch kein Backup gefunden', 'mediabees-all-in-one' ) . '</p>';
			$ok   = false;
		} else {
			// Zu alt: mehr als doppelter Abstand des Zeitplans, ohne Zeitplan mehr als 14 Tage.
			$limit = $schedule && $schedule['interval'] > 0 ? 2 * $schedule['interval'] + DAY_IN_SECONDS : 14 * DAY_IN_SECONDS;
			$ok    = $schedule && ( time() - $last['time'] ) <= $limit;
			$body  = '<p class="mbaio-dash__big mbaio-dash__big--date">' . esc_html( self::when( $last['time'], true ) ) . '</p>';
			if ( ! $last['auto'] ) {
				$body .= '<p class="mbaio-dash__sub">' . esc_html__( 'manuell erstellt', 'mediabees-all-in-one' ) . '</p>';
			}
			if ( $schedule && ! $ok ) {
				$plan = __( 'Das letzte Backup ist älter als geplant', 'mediabees-all-in-one' ) . ' · ' . $plan;
			}
		}
		$body .= '<p class="mbaio-dash__state ' . ( $ok ? 'is-ok' : 'is-warn' ) . '"><span class="dashicons ' . ( $ok ? 'dashicons-yes' : 'dashicons-warning' ) . '" aria-hidden="true"></span>' . esc_html( $plan ) . '</p>';

		$url = current_user_can( 'manage_options' ) ? admin_url( 'admin.php?page=WPvivid' ) : '';
		return self::tile( 'backup', 'dashicons-backup', __( 'Letztes Backup', 'mediabees-all-in-one' ), $body, $url, __( 'Zu WPvivid', 'mediabees-all-in-one' ) );
	}

	/**
	 * Kachel „System“: fünf Werte, der Rest zum Aufklappen.
	 */
	private static function tile_system(): string {
		$rows  = self::system_rows();
		$short = array(
			__( 'WordPress', 'mediabees-all-in-one' ) => (string) get_bloginfo( 'version' ),
			__( 'PHP', 'mediabees-all-in-one' )       => PHP_VERSION,
			__( 'Server', 'mediabees-all-in-one' )    => self::short_server(),
			__( 'Speicher', 'mediabees-all-in-one' )  => self::bytes( (string) ini_get( 'memory_limit' ) ),
			__( 'Max. Upload', 'mediabees-all-in-one' ) => (string) size_format( wp_max_upload_size() ),
		);
		$body = '<dl class="mbaio-dash__sys">';
		foreach ( $short as $label => $value ) {
			$body .= '<dt>' . esc_html( $label ) . '</dt><dd>' . esc_html( '' !== $value ? $value : '–' ) . '</dd>';
		}
		$body .= '</dl>';
		$body .= '<details class="mbaio-dash__details"><summary>' . esc_html__( 'Alle Angaben', 'mediabees-all-in-one' ) . '</summary><dl class="mbaio-dash__sys mbaio-dash__sys--all">';
		foreach ( $rows as $label => $value ) {
			$body .= '<dt>' . esc_html( $label ) . '</dt><dd>' . esc_html( $value ) . '</dd>';
		}
		$body .= '</dl>';
		if ( current_user_can( 'view_site_health_checks' ) ) {
			$body .= '<a class="mbaio-dash__more" href="' . esc_url( admin_url( 'site-health.php?tab=debug' ) ) . '">' . esc_html__( 'Website-Zustand öffnen', 'mediabees-all-in-one' ) . ' <span aria-hidden="true">→</span></a>';
		}
		$body .= '</details>';
		return self::tile( 'system', 'dashicons-performance', __( 'System', 'mediabees-all-in-one' ), $body );
	}

	/**
	 * Webserver kurz („nginx“, „Apache“, „LiteSpeed“).
	 */
	private static function short_server(): string {
		$server = isset( $_SERVER['SERVER_SOFTWARE'] ) && is_string( $_SERVER['SERVER_SOFTWARE'] ) ? sanitize_text_field( wp_unslash( $_SERVER['SERVER_SOFTWARE'] ) ) : '';
		$first  = (string) strtok( $server, ' /(' );
		return '' !== $first ? mb_substr( $first, 0, 30 ) : '';
	}

	/**
	 * „256M“ → „256 MB“.
	 *
	 * @param string $value Wert aus php.ini.
	 */
	private static function bytes( string $value ): string {
		if ( '' === $value || '-1' === $value ) {
			return '-1' === $value ? __( 'unbegrenzt', 'mediabees-all-in-one' ) : '';
		}
		return (string) size_format( wp_convert_hr_to_bytes( $value ) );
	}

	/**
	 * Datum kurz: „Heute, 03:12 Uhr“, „Gestern, …“ oder „So, 09.11.“ (mit Uhrzeit auf Wunsch).
	 *
	 * @param int  $time      Zeitstempel.
	 * @param bool $with_time Uhrzeit auch bei älteren Daten.
	 */
	private static function when( int $time, bool $with_time = false ): string {
		$tz    = wp_timezone();
		$day   = ( new \DateTimeImmutable( '@' . $time ) )->setTimezone( $tz )->format( 'Y-m-d' );
		$today = ( new \DateTimeImmutable( 'now', $tz ) )->format( 'Y-m-d' );
		$diff  = (int) round( ( strtotime( $today . ' 00:00:00 UTC' ) - strtotime( $day . ' 00:00:00 UTC' ) ) / DAY_IN_SECONDS );
		/* translators: %s: Uhrzeit */
		$clock = sprintf( __( '%s Uhr', 'mediabees-all-in-one' ), wp_date( 'H:i', $time ) );
		if ( 0 === $diff ) {
			return __( 'Heute', 'mediabees-all-in-one' ) . ', ' . $clock;
		}
		if ( 1 === $diff ) {
			return __( 'Gestern', 'mediabees-all-in-one' ) . ', ' . $clock;
		}
		$date = (string) wp_date( $diff < 300 ? 'D, d.m.' : 'd.m.Y', $time );
		return $with_time ? $date . ', ' . $clock : $date;
	}

	/**
	 * Alle Systemangaben (Beschriftung => Wert).
	 *
	 * @return array<string, string>
	 */
	public static function system_rows(): array {
		global $wpdb;
		$server = isset( $_SERVER['SERVER_SOFTWARE'] ) && is_string( $_SERVER['SERVER_SOFTWARE'] ) ? sanitize_text_field( wp_unslash( $_SERVER['SERVER_SOFTWARE'] ) ) : '';
		$ip     = isset( $_SERVER['SERVER_ADDR'] ) && is_string( $_SERVER['SERVER_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['SERVER_ADDR'] ) ) : '';
		if ( '' === $ip || ! filter_var( $ip, FILTER_VALIDATE_IP ) ) {
			$host = gethostname();
			$ip   = is_string( $host ) ? (string) gethostbyname( $host ) : '';
			$ip   = filter_var( $ip, FILTER_VALIDATE_IP ) ? $ip : '';
		}

		$db = '';
		if ( is_object( $wpdb ) && method_exists( $wpdb, 'db_server_info' ) ) {
			$info = (string) $wpdb->db_server_info();
			if ( stripos( $info, 'mariadb' ) !== false ) {
				$db = 'MariaDB ' . ( preg_match( '/(\d+\.\d+\.\d+)-MariaDB/i', $info, $m ) ? $m[1] : (string) $wpdb->db_version() );
			} elseif ( defined( 'DB_ENGINE' ) && 'sqlite' === DB_ENGINE ) {
				$db = 'SQLite ' . $info;
			} else {
				$db = 'MySQL ' . (string) $wpdb->db_version();
			}
		}

		$memory = (string) ini_get( 'memory_limit' );
		$wp_mem = defined( 'WP_MEMORY_LIMIT' ) ? (string) WP_MEMORY_LIMIT : '';

		return array(
			__( 'Webserver', 'mediabees-all-in-one' )     => '' !== $server ? $server : '–',
			__( 'PHP', 'mediabees-all-in-one' )           => PHP_VERSION . ' (' . PHP_SAPI . ')',
			__( 'Datenbank', 'mediabees-all-in-one' )     => '' !== $db ? $db : '–',
			__( 'Server-IP', 'mediabees-all-in-one' )     => '' !== $ip ? $ip : '–',
			__( 'WordPress', 'mediabees-all-in-one' )     => (string) get_bloginfo( 'version' ),
			__( 'Speicherlimit', 'mediabees-all-in-one' ) => $memory . ( '' !== $wp_mem && $wp_mem !== $memory ? ' (WordPress: ' . $wp_mem . ')' : '' ),
			__( 'Max. Upload', 'mediabees-all-in-one' )   => (string) size_format( wp_max_upload_size() ),
			__( 'Zeitzone', 'mediabees-all-in-one' )      => (string) wp_timezone_string(),
		);
	}
}
