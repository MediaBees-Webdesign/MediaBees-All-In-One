<?php
/**
 * Go-Live-Checkliste: abhakbare Liste für die Übergabe einer Website.
 *
 * - Standardpunkte kommen aus dem Plugin (Liste unten, ändern wir per Patch). Sie lassen sich
 *   pro Seite ausblenden, aber nicht löschen – so erscheinen neue Standardpunkte aus späteren
 *   Updates auch auf Seiten, die schon eine Liste haben.
 * - Eigene Punkte lassen sich hinzufügen und löschen.
 * - Häkchen gelten pro Website (gespeichert in einer Option), für alle mit Zugriff gleich.
 * - Viele Punkte prüft das Plugin mit (Go_Live_Checks) – nur als Hinweis, den Haken setzt man selbst.
 *
 * Zugriff wie die Einstellungen (Admin_Dashboard::CAPABILITY, mit Agentur-Sperre nur „mediabees“).
 *
 * @package MediaBees\AIO
 */

namespace MediaBees\AIO;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Go-Live-Checkliste.
 */
final class Go_Live {

	/**
	 * Seiten-Slug.
	 */
	public const SLUG = 'mbaio-golive';

	/**
	 * Option mit dem Stand: done, hidden (je ID => true), custom (Liste [id, text]).
	 */
	public const OPTION = 'mbaio_golive';

	/**
	 * admin-post-/AJAX-Aktion und Nonce.
	 */
	public const ACTION = 'mbaio_golive';

	/**
	 * Höchstzahl eigener Punkte und Länge eines Punkts.
	 */
	private const MAX_CUSTOM = 100;
	private const MAX_LENGTH = 200;

	/**
	 * Kategorien in Reihenfolge (ID => Überschrift).
	 *
	 * @return array<string, string>
	 */
	public static function categories(): array {
		return array(
			'legal'   => __( 'Rechtliches', 'mediabees-all-in-one' ),
			'seo'     => __( 'SEO & Inhalte', 'mediabees-all-in-one' ),
			'design'  => __( 'Design & Darstellung', 'mediabees-all-in-one' ),
			'forms'   => __( 'Formulare', 'mediabees-all-in-one' ),
			'mbaio'   => __( 'MB All-In-One', 'mediabees-all-in-one' ),
			'tech'    => __( 'Technik & Zugänge', 'mediabees-all-in-one' ),
			'done'    => __( 'Abschluss', 'mediabees-all-in-one' ),
			'custom'  => __( 'Eigene Punkte', 'mediabees-all-in-one' ),
		);
	}

	/**
	 * Standardpunkte: ID => [ Text, Prüfung (Methode in Go_Live_Checks) oder '', Kategorie ].
	 * IDs nie ändern – an ihnen hängen die Häkchen. Reihenfolge = Reihenfolge in der Liste.
	 *
	 * @return array<string, array{0:string, 1:string, 2:string}>
	 */
	public static function defaults(): array {
		return array(
			'imprint'    => array( __( 'Impressum', 'mediabees-all-in-one' ), 'imprint', 'legal' ),
			'privacy'    => array( __( 'Datenschutzerklärung', 'mediabees-all-in-one' ), 'privacyfull', 'legal' ),
			'noindex'    => array( __( 'No-Index deaktivieren', 'mediabees-all-in-one' ), 'noindex', 'seo' ),
			'seodata'    => array( __( 'SEO-Daten für alle Seiten eintragen (Beschreibung, Fokus-Keyword)', 'mediabees-all-in-one' ), 'seodata', 'seo' ),
			'ogimage'    => array( __( 'Social-Media-Standardbild eintragen (mind. 1200 × 630 px)', 'mediabees-all-in-one' ), 'ogimage', 'seo' ),
			'orglogo'    => array( __( 'Logo für Google eintragen (mind. 112 × 112 px)', 'mediabees-all-in-one' ), 'orglogo', 'seo' ),
			'headings'   => array( __( 'Semantik überprüfen (H1, H2, H3)', 'mediabees-all-in-one' ), 'semantics', 'seo' ),
			'contact'    => array( __( 'Alle Links überprüft', 'mediabees-all-in-one' ), 'linkcheck', 'seo' ),
			'alt'        => array( __( 'Bilder Alt-Tags', 'mediabees-all-in-one' ), 'alt', 'seo' ),
			'robots'     => array( __( 'robots.txt checken', 'mediabees-all-in-one' ), 'robots', 'seo' ),
			'aibots'     => array( __( 'KI-Crawler-Regeln setzen (KI-Training sperren)', 'mediabees-all-in-one' ), 'aibots', 'seo' ),
			'llms'       => array( __( 'llms.txt im SEO-Modul aktivieren', 'mediabees-all-in-one' ), 'llms', 'seo' ),
			'fonts'      => array( __( 'Schriftarten lokal einbinden', 'mediabees-all-in-one' ), 'fonts', 'design' ),
			'selection'  => array( __( 'Markierungsfarbe an CI anpassen (Customizer CSS)', 'mediabees-all-in-one' ), 'selection', 'design' ),
			'error404'   => array( __( 'Eigene 404-Seite angelegt (Elementor)', 'mediabees-all-in-one' ), 'error404', 'design' ),
			'responsive' => array( __( 'Responsive Check', 'mediabees-all-in-one' ), '', 'design' ),
			'form'       => array( __( 'Kontaktformular: Empfänger-E-Mail checken, Formular umbenennen, Spamschutz aktivieren', 'mediabees-all-in-one' ), 'spam', 'forms' ),
			'statistics' => array( __( 'Statistik aktivieren', 'mediabees-all-in-one' ), 'statistics', 'mbaio' ),
			'connector'  => array( __( 'Connector aktivieren', 'mediabees-all-in-one' ), 'connector', 'mbaio' ),
			'security'   => array( __( 'Sicherheits-Module anpassen (Header aktivieren und prüfen)', 'mediabees-all-in-one' ), 'security', 'mbaio' ),
			'backup'     => array( __( 'Wöchentliches Backup mit WPvivid aktivieren', 'mediabees-all-in-one' ), 'backup', 'tech' ),
			'password'   => array( __( 'Neues Passwort erstellen: in One-Pass „Kunden WP“ speichern', 'mediabees-all-in-one' ), '', 'tech' ),
			'themes'     => array( __( 'Unnötige Themes löschen', 'mediabees-all-in-one' ), 'themes', 'tech' ),
			'licenses'   => array( __( 'Lizenzen aktivieren (Elementor)', 'mediabees-all-in-one' ), 'licenses', 'tech' ),
			'table'      => array( __( 'Webseite eintragen in MediaBees-Tabelle', 'mediabees-all-in-one' ), '', 'done' ),
		);
	}

	/**
	 * Hooks registrieren (nur im Backend).
	 */
	public static function register(): void {
		add_action( 'admin_menu', array( self::class, 'add_page' ), 20 );
		add_action( 'admin_post_' . self::ACTION, array( self::class, 'handle' ) );
		add_action( 'wp_ajax_' . self::ACTION, array( self::class, 'handle' ) );
		add_action( 'admin_enqueue_scripts', array( self::class, 'enqueue' ) );
	}

	/**
	 * Unsichtbare Unterseite (erreichbar über die Modul-Leiste).
	 */
	public static function add_page(): void {
		add_submenu_page(
			Admin_Dashboard::HIDDEN_PARENT,
			__( 'Go-Live-Checkliste – MB All-In-One', 'mediabees-all-in-one' ),
			__( 'Go-Live-Checkliste', 'mediabees-all-in-one' ),
			Admin_Dashboard::CAPABILITY,
			self::SLUG,
			array( self::class, 'render_page' )
		);
	}

	/**
	 * Skript nur auf der Checkliste.
	 *
	 * @param string $hook_suffix Aktuelle Seite.
	 */
	public static function enqueue( $hook_suffix ): void {
		unset( $hook_suffix );
		$page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Nur Lesen.
		if ( self::SLUG !== $page || ! current_user_can( Admin_Dashboard::CAPABILITY ) ) {
			return;
		}
		wp_enqueue_script( 'mbaio-golive', MBAIO_URL . 'assets/admin/golive.js', array(), MBAIO_VERSION, true );
		wp_add_inline_script(
			'mbaio-golive',
			'window.mbaioGoLive = ' . wp_json_encode(
				array(
					'ajax'     => admin_url( 'admin-ajax.php' ),
					'action'   => self::ACTION,
					'nonce'    => wp_create_nonce( self::ACTION ),
					'error'    => __( 'Das hat nicht geklappt. Bitte lade die Seite neu und versuche es noch einmal.', 'mediabees-all-in-one' ),
					/* translators: 1: erledigt, 2: gesamt */
					'navSr'    => __( ': %1$d von %2$d erledigt', 'mediabees-all-in-one' ),
					'navDone'  => __( ': alles erledigt', 'mediabees-all-in-one' ),
					'saved'    => __( 'Gespeichert', 'mediabees-all-in-one' ),
					/* translators: %s: Text des Punkts */
					'removed'  => __( '„%s“ entfernt.', 'mediabees-all-in-one' ),
					/* translators: %s: Text des Punkts */
					'added'    => __( '„%s“ hinzugefügt.', 'mediabees-all-in-one' ),
				)
			) . ';',
			'before'
		);
	}

	/**
	 * Gespeicherter Stand, bereinigt.
	 *
	 * @return array{done:array<string,bool>, hidden:array<string,bool>, custom:array<int,array{id:string,text:string}>}
	 */
	public static function state(): array {
		$raw    = get_option( self::OPTION, array() );
		$raw    = is_array( $raw ) ? $raw : array();
		$custom = array();
		foreach ( (array) ( $raw['custom'] ?? array() ) as $item ) {
			if ( is_array( $item ) && isset( $item['id'], $item['text'] ) && preg_match( '/^c[a-z0-9]{1,20}$/', (string) $item['id'] ) ) {
				$custom[] = array(
					'id'   => (string) $item['id'],
					'text' => (string) $item['text'],
				);
			}
		}
		$clean = static function ( $list ): array {
			$out = array();
			foreach ( (array) $list as $key => $on ) {
				if ( $on && is_string( $key ) && preg_match( '/^[a-z0-9]{1,24}$/', $key ) ) {
					$out[ $key ] = true;
				}
			}
			return $out;
		};
		return array(
			'done'   => $clean( $raw['done'] ?? array() ),
			'hidden' => $clean( $raw['hidden'] ?? array() ),
			'custom' => $custom,
		);
	}

	/**
	 * Stand speichern.
	 *
	 * @param array<string, mixed> $state Stand.
	 */
	private static function save( array $state ): void {
		update_option(
			self::OPTION,
			array(
				'done'   => $state['done'],
				'hidden' => $state['hidden'],
				'custom' => array_values( $state['custom'] ),
			),
			true
		);
	}

	/**
	 * Alle Punkte in Reihenfolge (Standard, dann eigene).
	 *
	 * @param array<string, mixed>|null $state Stand (null = gespeicherter).
	 * @return array<int, array{id:string, text:string, check:string, cat:string, custom:bool, hidden:bool, done:bool}>
	 */
	public static function items( ?array $state = null ): array {
		$state = $state ?? self::state();
		$items = array();
		foreach ( self::defaults() as $id => [ $text, $check, $cat ] ) {
			$items[] = array(
				'id'     => $id,
				'text'   => $text,
				'check'  => $check,
				'cat'    => $cat,
				'custom' => false,
				'hidden' => isset( $state['hidden'][ $id ] ),
				'done'   => isset( $state['done'][ $id ] ),
			);
		}
		foreach ( $state['custom'] as $item ) {
			$items[] = array(
				'id'     => $item['id'],
				'text'   => $item['text'],
				'check'  => '',
				'cat'    => 'custom',
				'custom' => true,
				'hidden' => false,
				'done'   => isset( $state['done'][ $item['id'] ] ),
			);
		}
		return $items;
	}

	/**
	 * Fortschritt der sichtbaren Punkte.
	 *
	 * @param array<string, mixed>|null $state Stand.
	 * @return array{done:int, total:int, percent:int, complete:bool}
	 */
	public static function progress( ?array $state = null ): array {
		$visible = array_filter( self::items( $state ), static fn( $item ) => ! $item['hidden'] );
		$total   = count( $visible );
		$done    = count( array_filter( $visible, static fn( $item ) => $item['done'] ) );
		return array(
			'done'     => $done,
			'total'    => $total,
			'percent'  => $total > 0 ? (int) round( $done / $total * 100 ) : 0,
			'complete' => $total > 0 && $done === $total,
		);
	}

	/**
	 * Formular/AJAX: Häkchen setzen, Punkte hinzufügen, löschen, ausblenden, zurücksetzen.
	 */
	public static function handle(): void {
		$ajax = wp_doing_ajax();
		if ( ! current_user_can( Admin_Dashboard::CAPABILITY ) ) {
			if ( $ajax ) {
				wp_send_json_error( null, 403 );
			}
			wp_die( esc_html__( 'Du hast keine Berechtigung für diese Seite.', 'mediabees-all-in-one' ), 403 );
		}
		if ( $ajax ) {
			check_ajax_referer( self::ACTION );
		} else {
			check_admin_referer( self::ACTION );
		}

		// phpcs:disable WordPress.Security.NonceVerification.Missing -- Oben geprüft.
		$op    = isset( $_POST['op'] ) ? sanitize_text_field( wp_unslash( $_POST['op'] ) ) : '';
		$parts = explode( ':', $op, 2 );
		$op    = $parts[0];
		$id    = isset( $parts[1] ) ? sanitize_key( $parts[1] ) : ( isset( $_POST['id'] ) ? sanitize_key( wp_unslash( $_POST['id'] ) ) : '' );
		$state = self::state();
		$known = array_column( self::items( $state ), 'custom', 'id' );
		$focus = '';

		// Ohne JavaScript schickt jeder Knopf auch alle Häkchen mit – die zuerst übernehmen.
		if ( ! empty( $_POST['nojs'] ) && 'save' !== $op ) {
			$checked       = isset( $_POST['done'] ) && is_array( $_POST['done'] ) ? array_map( 'sanitize_key', wp_unslash( $_POST['done'] ) ) : array();
			$state['done'] = array();
			foreach ( $checked as $key ) {
				if ( isset( $known[ $key ] ) ) {
					$state['done'][ $key ] = true;
				}
			}
		}

		switch ( $op ) {
			case 'toggle':
				if ( isset( $known[ $id ] ) ) {
					if ( ! empty( $_POST['done'] ) ) {
						$state['done'][ $id ] = true;
					} else {
						unset( $state['done'][ $id ] );
					}
				}
				break;

			case 'save': // Ohne JavaScript: alle Häkchen auf einmal.
				$checked       = isset( $_POST['done'] ) && is_array( $_POST['done'] ) ? array_map( 'sanitize_key', wp_unslash( $_POST['done'] ) ) : array();
				$state['done'] = array();
				foreach ( $checked as $key ) {
					if ( isset( $known[ $key ] ) ) {
						$state['done'][ $key ] = true;
					}
				}
				break;

			case 'add':
				$text = isset( $_POST['text'] ) ? sanitize_text_field( wp_unslash( $_POST['text'] ) ) : '';
				$text = trim( mb_substr( $text, 0, self::MAX_LENGTH ) );
				if ( '' !== $text && count( $state['custom'] ) < self::MAX_CUSTOM ) {
					$new               = 'c' . strtolower( wp_generate_password( 10, false, false ) );
					$state['custom'][] = array(
						'id'   => $new,
						'text' => $text,
					);
					$focus             = 'add';
				}
				break;

			case 'delete':
				if ( ! empty( $known[ $id ] ) ) {
					$state['custom'] = array_values( array_filter( $state['custom'], static fn( $item ) => $item['id'] !== $id ) );
					unset( $state['done'][ $id ] );
				}
				break;

			case 'hide':
				if ( isset( $known[ $id ] ) && false === $known[ $id ] ) {
					$state['hidden'][ $id ] = true;
				}
				break;

			case 'unhide':
				unset( $state['hidden'][ $id ] );
				$focus = $id;
				break;

			case 'reset':
				$state['done'] = array();
				break;

			case 'defaults':
				$state = array(
					'done'   => array(),
					'hidden' => array(),
					'custom' => array(),
				);
				break;
		}
		// phpcs:enable

		self::save( $state );

		if ( $ajax ) {
			wp_send_json_success(
				array(
					'progress' => self::progress( $state ),
					'html'     => 'toggle' === $op ? '' : self::list_html( $state ),
					'focus'    => $focus,
				)
			);
		}
		wp_safe_redirect( Admin_Dashboard::page_url( self::SLUG ) . '#mbaio-golive-list' );
		exit;
	}

	/**
	 * Seite.
	 */
	public static function render_page(): void {
		if ( ! current_user_can( Admin_Dashboard::CAPABILITY ) ) {
			wp_die( esc_html__( 'Du hast keine Berechtigung für diese Seite.', 'mediabees-all-in-one' ), 403 );
		}
		$state    = self::state();
		$progress = self::progress( $state );
		Admin_Ui::page_start( __( 'Go-Live-Checkliste', 'mediabees-all-in-one' ), '', false );
		?>
		<section class="mbaio-card mbaio-golive-head" aria-labelledby="mbaio-golive-title">
			<h2 class="mbaio-card__title" id="mbaio-golive-title"><?php esc_html_e( 'Bereit für die Übergabe?', 'mediabees-all-in-one' ); ?></h2>
			<p class="mbaio-card__desc"><?php esc_html_e( 'Hake ab, was erledigt ist. Wo das Plugin selbst etwas prüfen kann, steht ein Hinweis am Punkt – den Haken setzt du trotzdem selbst. Der Stand gilt für diese Website und ist für alle mit Zugriff gleich.', 'mediabees-all-in-one' ); ?></p>
			<div class="mbaio-golive-progress<?php echo $progress['complete'] ? ' is-complete' : ''; ?>" id="mbaio-golive-progress" aria-live="polite">
				<div class="mbaio-golive-progress__top">
					<span class="mbaio-golive-progress__pct" id="mbaio-golive-pct"><?php echo esc_html( $progress['percent'] . ' %' ); ?></span>
					<span class="mbaio-golive-progress__count" id="mbaio-golive-count">
						<?php
						/* translators: 1: erledigt, 2: gesamt */
						echo esc_html( sprintf( __( '%1$d von %2$d erledigt', 'mediabees-all-in-one' ), $progress['done'], $progress['total'] ) );
						?>
					</span>
				</div>
				<div class="mbaio-golive-progress__bar"><span id="mbaio-golive-bar" style="width: <?php echo esc_attr( (string) $progress['percent'] ); ?>%"></span></div>
				<p class="mbaio-golive-progress__done"><span class="dashicons dashicons-yes-alt" aria-hidden="true"></span> <?php esc_html_e( 'Alles erledigt – die Seite ist bereit für die Übergabe.', 'mediabees-all-in-one' ); ?></p>
			</div>
		</section>

		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" id="mbaio-golive-form" class="mbaio-golive-form">
			<input type="hidden" name="action" value="<?php echo esc_attr( self::ACTION ); ?>" />
			<?php wp_nonce_field( self::ACTION ); ?>
			<?php // Enter im Formular = „Hinzufügen“ (der erste Absende-Knopf zählt). ?>
			<button type="submit" name="op" value="add" class="mbaio-golive-default" tabindex="-1" aria-hidden="true"></button>
			<noscript><input type="hidden" name="nojs" value="1" /></noscript>
			<div id="mbaio-golive-list">
				<?php echo self::list_html( $state ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- In list_html() maskiert. ?>
			</div>
			<noscript>
				<p><button type="submit" name="op" value="save" class="button button-primary mbaio-button"><?php esc_html_e( 'Häkchen speichern', 'mediabees-all-in-one' ); ?></button></p>
			</noscript>
			<div class="mbaio-golive-tools">
				<button type="submit" name="op" value="reset" class="button mbaio-button-secondary" data-mbaio-golive-confirm="<?php esc_attr_e( 'Alle Häkchen entfernen? Die Punkte selbst bleiben.', 'mediabees-all-in-one' ); ?>">
					<span class="dashicons dashicons-image-rotate" aria-hidden="true"></span>
					<?php esc_html_e( 'Häkchen zurücksetzen', 'mediabees-all-in-one' ); ?>
				</button>
				<button type="submit" name="op" value="defaults" class="button mbaio-button-secondary" data-mbaio-golive-confirm="<?php esc_attr_e( 'Liste auf die Standardpunkte zurücksetzen? Eigene Punkte und alle Häkchen gehen verloren, ausgeblendete Punkte erscheinen wieder.', 'mediabees-all-in-one' ); ?>">
					<span class="dashicons dashicons-backup" aria-hidden="true"></span>
					<?php esc_html_e( 'Standardliste wiederherstellen', 'mediabees-all-in-one' ); ?>
				</button>
			</div>
		</form>
		<?php
		Admin_Ui::page_end();
	}

	/**
	 * Liste, Formular für neue Punkte und ausgeblendete Punkte.
	 *
	 * @param array<string, mixed> $state Stand.
	 */
	public static function list_html( array $state ): string {
		$items   = self::items( $state );
		$visible = array_values( array_filter( $items, static fn( $item ) => ! $item['hidden'] ) );
		$hidden  = array_values( array_filter( $items, static fn( $item ) => $item['hidden'] ) );
		$checks  = Go_Live_Checks::run( array_filter( array_column( $visible, 'check' ) ) );
		ob_start();
		?>
		<section class="mbaio-card mbaio-golive-card" aria-labelledby="mbaio-golive-list-title">
			<h2 class="mbaio-card__title screen-reader-text" id="mbaio-golive-list-title"><?php esc_html_e( 'Punkte', 'mediabees-all-in-one' ); ?></h2>
			<?php if ( array() === $visible ) : ?>
				<p class="mbaio-golive-empty"><?php esc_html_e( 'Keine Punkte. Füge unten den ersten hinzu.', 'mediabees-all-in-one' ); ?></p>
			<?php else : ?>
				<?php
				$number = 0;
				foreach ( self::categories() as $cat_id => $cat_title ) :
					$group = array_values( array_filter( $visible, static fn( $item ) => $cat_id === $item['cat'] ) );
					if ( ! $group ) {
						continue;
					}
					$group_done = count( array_filter( $group, static fn( $item ) => $item['done'] ) );
					?>
				<section class="mbaio-golive-group<?php echo count( $group ) === $group_done ? ' is-complete' : ''; ?>" aria-labelledby="<?php echo esc_attr( 'mbaio-golive-cat-' . $cat_id ); ?>">
					<h3 class="mbaio-golive-group__title" id="<?php echo esc_attr( 'mbaio-golive-cat-' . $cat_id ); ?>">
						<span><?php echo esc_html( $cat_title ); ?></span>
						<span class="mbaio-golive-group__count"><?php echo esc_html( $group_done . '/' . count( $group ) ); ?></span>
					</h3>
				<ol class="mbaio-golive-list">
					<?php foreach ( $group as $item ) : ?>
						<?php
						$index = $number++;
						$check = '' !== $item['check'] ? ( $checks[ $item['check'] ] ?? null ) : null;
						$cb_id = 'mbaio-golive-' . $item['id'];
						?>
						<li class="mbaio-golive-item<?php echo $item['done'] ? ' is-done' : ''; ?>" data-id="<?php echo esc_attr( $item['id'] ); ?>">
							<span class="mbaio-golive-item__num" aria-hidden="true"><?php echo esc_html( str_pad( (string) ( $index + 1 ), 2, '0', STR_PAD_LEFT ) ); ?></span>
							<input type="checkbox" class="mbaio-golive-item__cb" id="<?php echo esc_attr( $cb_id ); ?>" name="done[]" value="<?php echo esc_attr( $item['id'] ); ?>" <?php checked( $item['done'] ); ?> />
							<div class="mbaio-golive-item__body">
								<label class="mbaio-golive-item__text" for="<?php echo esc_attr( $cb_id ); ?>"><?php echo esc_html( $item['text'] ); ?></label>
								<?php if ( $item['custom'] ) : ?>
									<span class="mbaio-golive-item__tag"><?php esc_html_e( 'Eigener Punkt', 'mediabees-all-in-one' ); ?></span>
								<?php endif; ?>
								<?php if ( is_array( $check ) ) : ?>
									<p class="mbaio-golive-check is-<?php echo esc_attr( $check['state'] ); ?>">
										<span class="dashicons <?php echo esc_attr( 'ok' === $check['state'] ? 'dashicons-yes' : ( 'warn' === $check['state'] ? 'dashicons-warning' : 'dashicons-info-outline' ) ); ?>" aria-hidden="true"></span>
										<span class="screen-reader-text"><?php echo esc_html( 'ok' === $check['state'] ? __( 'Automatische Prüfung: sieht gut aus.', 'mediabees-all-in-one' ) : ( 'warn' === $check['state'] ? __( 'Automatische Prüfung: bitte prüfen.', 'mediabees-all-in-one' ) : __( 'Automatische Prüfung:', 'mediabees-all-in-one' ) ) ); ?></span>
										<span><?php echo esc_html( $check['text'] ); ?></span>
										<?php if ( ! empty( $check['url'] ) ) : ?>
											<a href="<?php echo esc_url( $check['url'] ); ?>"><?php echo esc_html( $check['link'] ?? __( 'Öffnen', 'mediabees-all-in-one' ) ); ?></a>
										<?php endif; ?>
									</p>
								<?php endif; ?>
							</div>
							<?php if ( $item['custom'] ) : ?>
								<button type="submit" name="op" value="<?php echo esc_attr( 'delete:' . $item['id'] ); ?>" class="mbaio-golive-item__action" title="<?php esc_attr_e( 'Löschen', 'mediabees-all-in-one' ); ?>">
									<span class="dashicons dashicons-trash" aria-hidden="true"></span>
									<?php /* translators: %s: Text des Punkts */ ?>
									<span class="screen-reader-text"><?php echo esc_html( sprintf( __( '„%s“ löschen', 'mediabees-all-in-one' ), $item['text'] ) ); ?></span>
								</button>
							<?php else : ?>
								<button type="submit" name="op" value="<?php echo esc_attr( 'hide:' . $item['id'] ); ?>" class="mbaio-golive-item__action" title="<?php esc_attr_e( 'Auf dieser Seite nicht nötig – ausblenden', 'mediabees-all-in-one' ); ?>">
									<span class="dashicons dashicons-hidden" aria-hidden="true"></span>
									<?php /* translators: %s: Text des Punkts */ ?>
									<span class="screen-reader-text"><?php echo esc_html( sprintf( __( '„%s“ ausblenden (auf dieser Seite nicht nötig)', 'mediabees-all-in-one' ), $item['text'] ) ); ?></span>
								</button>
							<?php endif; ?>
						</li>
					<?php endforeach; ?>
				</ol>
				</section>
				<?php endforeach; ?>
			<?php endif; ?>

			<div class="mbaio-golive-add">
				<label class="screen-reader-text" for="mbaio-golive-new"><?php esc_html_e( 'Neuer Punkt', 'mediabees-all-in-one' ); ?></label>
				<input type="text" id="mbaio-golive-new" name="text" maxlength="<?php echo esc_attr( (string) self::MAX_LENGTH ); ?>" autocomplete="off" placeholder="<?php esc_attr_e( 'Eigenen Punkt hinzufügen …', 'mediabees-all-in-one' ); ?>" />
				<button type="submit" name="op" value="add" class="button button-primary mbaio-button" id="mbaio-golive-add"><?php esc_html_e( 'Hinzufügen', 'mediabees-all-in-one' ); ?></button>
			</div>
		</section>

		<?php if ( array() !== $hidden ) : ?>
			<details class="mbaio-card mbaio-golive-hidden">
				<summary>
					<?php
					/* translators: %d: Anzahl */
					echo esc_html( sprintf( _n( '%d ausgeblendeter Punkt (auf dieser Seite nicht nötig)', '%d ausgeblendete Punkte (auf dieser Seite nicht nötig)', count( $hidden ), 'mediabees-all-in-one' ), count( $hidden ) ) );
					?>
				</summary>
				<ul>
					<?php foreach ( $hidden as $item ) : ?>
						<li>
							<span><?php echo esc_html( $item['text'] ); ?></span>
							<button type="submit" name="op" value="<?php echo esc_attr( 'unhide:' . $item['id'] ); ?>" class="button-link mbaio-golive-unhide">
								<?php esc_html_e( 'Wieder einblenden', 'mediabees-all-in-one' ); ?>
								<?php /* translators: %s: Text des Punkts */ ?>
								<span class="screen-reader-text"><?php echo esc_html( sprintf( __( ': „%s“', 'mediabees-all-in-one' ), $item['text'] ) ); ?></span>
							</button>
						</li>
					<?php endforeach; ?>
				</ul>
			</details>
		<?php endif; ?>
		<?php
		return (string) ob_get_clean();
	}
}
