<?php
/**
 * Modul-Leiste links auf allen Plugin-Seiten: Suche, Module in Gruppen (Name + Schalter,
 * ggf. Zahl oder Warnpunkt) und unten fest „Einstellungen“ und „Patchnotes“ (mit Version).
 * Die Leiste steht fest am Bildschirm (position: fixed), unabhängig davon, wie weit gescrollt wird.
 *
 * Ein Klick auf ein Modul ist ein normaler Seitenaufruf. Damit sich der Wechsel trotzdem wie
 * ein Nachladen anfühlt, wird beim Überfahren vorgeladen (Speculation Rules), der Wechsel
 * weich überblendet (View Transitions, in admin.css) und die Scrollposition der Leiste
 * beibehalten.
 *
 * @package MediaBees\AIO
 */

namespace MediaBees\AIO;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Modul-Leiste.
 */
final class Admin_Nav {

	/**
	 * Gruppen der Leiste (Modul-IDs in Anzeigereihenfolge).
	 *
	 * @return array<int, array{label:string, ids:string[]}>
	 */
	public static function groups(): array {
		return array(
			array(
				'label' => __( 'SEO & Inhalte', 'mediabees-all-in-one' ),
				'ids'   => array( 'seo', 'redirects', 'link-checker', 'semantics', 'root-files' ),
			),
			array(
				'label' => __( 'Design & Funktionen', 'mediabees-all-in-one' ),
				'ids'   => array( 'lauftext', 'smooth-scroll', 'back-to-top', 'accessibility', 'code-snippets' ),
			),
			array(
				'label' => __( 'Sicherheit & Technik', 'mediabees-all-in-one' ),
				'ids'   => array( 'security', 'activity-log', 'spam-protection', 'smtp', 'media-folders', 'database', 'enhancements' ),
			),
			array(
				'label' => __( 'Daten', 'mediabees-all-in-one' ),
				'ids'   => array( 'statistics', 'connector' ),
			),
		);
	}

	/**
	 * Gruppen mit den tatsächlich vorhandenen Modulen. Module ohne Gruppe landen in „Weitere“.
	 *
	 * @return array<int, array{label:string, modules:array<string, Module>}>
	 */
	public static function grouped_modules(): array {
		$all    = Plugin::instance()->registry()->all();
		$out    = array();
		$placed = array();
		foreach ( self::groups() as $group ) {
			$modules = array();
			foreach ( $group['ids'] as $id ) {
				if ( isset( $all[ $id ] ) ) {
					$modules[ $id ] = $all[ $id ];
					$placed[ $id ]  = true;
				}
			}
			if ( $modules ) {
				$out[] = array(
					'label'   => $group['label'],
					'modules' => $modules,
				);
			}
		}
		$rest = array_diff_key( $all, $placed );
		if ( $rest ) {
			$out[] = array(
				'label'   => __( 'Weitere', 'mediabees-all-in-one' ),
				'modules' => $rest,
			);
		}
		return $out;
	}

	/**
	 * Seiten-Slug aus einer Plugin-URL.
	 *
	 * @param string|null $url URL.
	 */
	public static function slug_of( ?string $url ): string {
		if ( null === $url || '' === $url ) {
			return '';
		}
		$query = (string) wp_parse_url( $url, PHP_URL_QUERY );
		parse_str( $query, $args );
		return isset( $args['page'] ) && is_string( $args['page'] ) ? sanitize_key( $args['page'] ) : '';
	}

	/**
	 * Modul der aktuellen Seite (auch für Unterseiten wie „…-diagnose“).
	 *
	 * @param string $slug Aktueller Seiten-Slug.
	 */
	public static function current_module( string $slug ): ?Module {
		if ( '' === $slug ) {
			return null;
		}
		$best     = null;
		$best_len = 0;
		foreach ( Plugin::instance()->registry()->all() as $module ) {
			$own = self::slug_of( $module->settings_url() );
			if ( '' === $own ) {
				continue;
			}
			if ( ( $own === $slug || 0 === strpos( $slug, $own . '-' ) ) && strlen( $own ) > $best_len ) {
				$best     = $module;
				$best_len = strlen( $own );
			}
		}
		return $best;
	}

	/**
	 * Gültiges Dashicon oder Ersatz.
	 *
	 * @param Module $module Modul.
	 */
	public static function icon( Module $module ): string {
		return preg_match( '/^dashicons-[a-z0-9-]+$/', $module->icon() ) ? $module->icon() : 'dashicons-admin-plugins';
	}

	/**
	 * Markierung eines Moduls (nur eingeschaltet), bereinigt.
	 *
	 * @param Module $module Modul.
	 * @return array{type:string, count:int, label:string}|null
	 */
	public static function badge( Module $module ): ?array {
		try {
			$badge = $module->nav_badge();
		} catch ( \Throwable $e ) {
			return null;
		}
		if ( ! is_array( $badge ) || empty( $badge['label'] ) || ! in_array( $badge['type'] ?? '', array( 'count', 'warning' ), true ) ) {
			return null;
		}
		$count = (int) ( $badge['count'] ?? 0 );
		if ( 'count' === $badge['type'] && $count < 1 ) {
			return null;
		}
		return array(
			'type'  => (string) $badge['type'],
			'count' => $count,
			'label' => (string) $badge['label'],
		);
	}

	/**
	 * Leiste ausgeben.
	 *
	 * @param string $current Aktueller Seiten-Slug.
	 */
	public static function render( string $current ): void {
		$registry = Plugin::instance()->registry();
		$enabled  = $registry->enabled_ids();
		$active   = self::current_module( $current );
		$active   = $active ? $active::id() : '';
		$is_home  = Admin_Dashboard::PAGE_SLUG === $current;
		$is_set   = Admin_Dashboard::SETTINGS_SLUG === $current;
		$is_live  = Go_Live::SLUG === $current;
		$live     = Go_Live::progress();
		$changes  = Changelog::latest();
		$problems = 0;
		try {
			$problems = Overview::problem_count();
		} catch ( \Throwable $e ) {
			$problems = 0;
		}
		/* translators: %d: Anzahl */
		$problems_label = sprintf( _n( '%d Problem auf der Website', '%d Probleme auf der Website', $problems, 'mediabees-all-in-one' ), $problems );
		?>
		<div class="mbaio-nav-slot">
		<aside class="mbaio-nav" id="mbaio-nav" aria-label="<?php esc_attr_e( 'MB All-In-One', 'mediabees-all-in-one' ); ?>">
			<div class="mbaio-nav__top">
				<button type="button" class="mbaio-nav__toggle" id="mbaio-nav-toggle" aria-expanded="false" aria-controls="mbaio-nav-panel" hidden>
					<span class="dashicons dashicons-menu-alt" aria-hidden="true"></span>
					<span><?php esc_html_e( 'Module', 'mediabees-all-in-one' ); ?></span>
				</button>
			</div>

			<div class="mbaio-nav__panel" id="mbaio-nav-panel">
				<form class="mbaio-nav__scroll" id="mbaio-nav-form" method="post" action="<?php echo esc_url( admin_url( 'options.php' ) ); ?>">
					<?php settings_fields( 'mbaio_modules_group' ); ?>
					<p class="screen-reader-text" id="mbaio-nav-status" role="status" aria-live="polite" aria-atomic="true"></p>

					<?php foreach ( self::grouped_modules() as $index => $group ) : ?>
						<?php $heading = 'mbaio-nav-group-' . $index; ?>
						<div class="mbaio-nav__group" role="group" aria-labelledby="<?php echo esc_attr( $heading ); ?>">
							<h2 class="mbaio-nav__heading" id="<?php echo esc_attr( $heading ); ?>"><?php echo esc_html( $group['label'] ); ?></h2>
							<ul class="mbaio-nav__list">
								<?php
								foreach ( $group['modules'] as $id => $module ) {
									self::render_item( $id, $module, in_array( $id, $enabled, true ), $id === $active );
								}
								?>
							</ul>
						</div>
					<?php endforeach; ?>

					<noscript>
						<p class="mbaio-nav__noscript"><?php submit_button( __( 'Module speichern', 'mediabees-all-in-one' ), 'primary mbaio-button', 'submit', false ); ?></p>
					</noscript>
				</form>

				<div class="mbaio-nav__bottom">
					<a class="mbaio-nav__link mbaio-nav__link--plain mbaio-nav__home<?php echo $is_home ? ' is-current' : ''; ?>" href="<?php echo esc_url( Admin_Dashboard::url() ); ?>"<?php echo $is_home ? ' aria-current="page"' : ''; ?>>
						<span class="dashicons dashicons-dashboard" aria-hidden="true"></span>
						<span class="mbaio-nav__name"><?php esc_html_e( 'Dashboard', 'mediabees-all-in-one' ); ?></span>
						<?php if ( $problems > 0 ) : ?>
							<span class="mbaio-nav__count" title="<?php echo esc_attr( $problems_label ); ?>"><span aria-hidden="true"><?php echo esc_html( number_format_i18n( $problems ) ); ?></span><span class="screen-reader-text">: <?php echo esc_html( $problems_label ); ?></span></span>
						<?php endif; ?>
					</a>
					<a class="mbaio-nav__link mbaio-nav__link--plain<?php echo $is_live ? ' is-current' : ''; ?><?php echo $live['complete'] ? ' is-golive-complete' : ''; ?>" id="mbaio-nav-golive-link" href="<?php echo esc_url( Admin_Dashboard::page_url( Go_Live::SLUG ) ); ?>"<?php echo $is_live ? ' aria-current="page"' : ''; ?>>
						<span class="dashicons dashicons-yes-alt" aria-hidden="true"></span>
						<span class="mbaio-nav__name"><?php esc_html_e( 'Go-Live-Checkliste', 'mediabees-all-in-one' ); ?></span>
						<?php // Alles erledigt: Symbol grün, Zähler weg. ?>
						<span class="mbaio-nav__golive" id="mbaio-nav-golive"<?php echo $live['complete'] || $live['total'] < 1 ? ' hidden' : ''; ?> aria-hidden="true"><?php echo esc_html( $live['done'] . '/' . $live['total'] ); ?></span>
						<span class="screen-reader-text" id="mbaio-nav-golive-sr">
							<?php
							/* translators: 1: erledigt, 2: gesamt */
							echo esc_html( $live['complete'] ? __( ': alles erledigt', 'mediabees-all-in-one' ) : sprintf( __( ': %1$d von %2$d erledigt', 'mediabees-all-in-one' ), $live['done'], $live['total'] ) );
							?>
						</span>
					</a>
					<a class="mbaio-nav__link mbaio-nav__link--plain<?php echo $is_set ? ' is-current' : ''; ?>" href="<?php echo esc_url( Admin_Dashboard::page_url( Admin_Dashboard::SETTINGS_SLUG ) ); ?>"<?php echo $is_set ? ' aria-current="page"' : ''; ?>>
						<span class="dashicons dashicons-admin-generic" aria-hidden="true"></span>
						<span class="mbaio-nav__name"><?php esc_html_e( 'Einstellungen', 'mediabees-all-in-one' ); ?></span>
					</a>
					<?php if ( $changes ) : ?>
						<button type="button" class="mbaio-nav__link mbaio-nav__link--plain" id="mbaio-changelog-open" aria-haspopup="dialog" hidden>
							<span class="dashicons dashicons-megaphone" aria-hidden="true"></span>
							<span class="mbaio-nav__name"><?php esc_html_e( 'Patchnotes', 'mediabees-all-in-one' ); ?></span>
							<span class="mbaio-pill mbaio-nav__version">
								<?php
								/* translators: %s: Plugin-Version */
								echo esc_html( sprintf( __( 'v%s', 'mediabees-all-in-one' ), MBAIO_VERSION ) );
								?>
								<span class="screen-reader-text"><?php esc_html_e( '(installierte Version)', 'mediabees-all-in-one' ); ?></span>
							</span>
						</button>
					<?php endif; ?>
				</div>
			</div>
		</aside>
		</div>
		<?php
		self::render_scripts();
		if ( $changes ) {
			Changelog::render_dialog();
		}
	}

	/**
	 * Ein Modul in der Leiste.
	 *
	 * @param string $id      Modul-ID.
	 * @param Module $module  Modul.
	 * @param bool   $on      Eingeschaltet?
	 * @param bool   $current Aktuelle Seite?
	 */
	private static function render_item( string $id, Module $module, bool $on, bool $current ): void {
		$url    = $module->settings_url();
		$badge  = $on ? self::badge( $module ) : null;
		$forced = Module_Guard::is_forced_off( $id );
		if ( ! $on && isset( Module_Guard::crashes()[ $id ] ) ) {
			$badge = array(
				'type'  => 'warning',
				'count' => 0,
				'label' => __( 'Nach einem Fehler automatisch ausgeschaltet', 'mediabees-all-in-one' ),
			);
		} elseif ( $forced ) {
			$badge = array(
				'type'  => 'warning',
				'count' => 0,
				'label' => __( 'Über die wp-config.php abgeschaltet', 'mediabees-all-in-one' ),
			);
		}
		$switch = 'mbaio-nav-switch-' . $id;
		$class  = 'mbaio-nav__item ' . ( $on ? 'is-on' : 'is-off' ) . ( $current ? ' is-current' : '' );
		?>
		<li class="<?php echo esc_attr( $class ); ?>" data-module="<?php echo esc_attr( $id ); ?>">
			<?php if ( $url ) : ?>
				<a class="mbaio-nav__link" href="<?php echo esc_url( $url ); ?>"<?php echo $current ? ' aria-current="page"' : ''; ?>>
			<?php else : ?>
				<span class="mbaio-nav__link">
			<?php endif; ?>
				<span class="dashicons <?php echo esc_attr( self::icon( $module ) ); ?>" aria-hidden="true"></span>
				<span class="mbaio-nav__name"><?php echo esc_html( $module->name() ); ?></span>
				<?php if ( ! $on ) : ?>
					<span class="screen-reader-text"><?php esc_html_e( '(ausgeschaltet)', 'mediabees-all-in-one' ); ?></span>
				<?php endif; ?>
				<?php if ( $badge && 'count' === $badge['type'] ) : ?>
					<span class="mbaio-nav__count" title="<?php echo esc_attr( $badge['label'] ); ?>"><span aria-hidden="true"><?php echo esc_html( $badge['count'] > 99 ? '99+' : number_format_i18n( $badge['count'] ) ); ?></span><span class="screen-reader-text">: <?php echo esc_html( $badge['label'] ); ?></span></span>
				<?php elseif ( $badge ) : ?>
					<span class="mbaio-nav__dot" title="<?php echo esc_attr( $badge['label'] ); ?>"><span class="screen-reader-text">: <?php echo esc_html( $badge['label'] ); ?></span></span>
				<?php endif; ?>
			<?php echo $url ? '</a>' : '</span>'; ?>
			<input
				type="checkbox"
				role="switch"
				class="mbaio-switch mbaio-switch--sm"
				id="<?php echo esc_attr( $switch ); ?>"
				name="<?php echo esc_attr( Module_Registry::OPTION ); ?>[]"
				value="<?php echo esc_attr( $id ); ?>"
				<?php checked( $on ); ?>
				<?php disabled( $forced ); ?>
				<?php echo $forced ? 'title="' . esc_attr__( 'Über die wp-config.php abgeschaltet', 'mediabees-all-in-one' ) . '"' : ''; ?>
			/>
			<?php if ( $forced && in_array( $id, Plugin::instance()->registry()->stored_ids(), true ) ) : ?>
				<?php // Gespeicherten Zustand beim Absenden ohne JavaScript behalten. ?>
				<input type="hidden" name="<?php echo esc_attr( Module_Registry::OPTION ); ?>[]" value="<?php echo esc_attr( $id ); ?>" />
			<?php endif; ?>
			<label class="screen-reader-text" for="<?php echo esc_attr( $switch ); ?>">
				<?php
				/* translators: %s: Modulname */
				echo esc_html( sprintf( __( 'Modul „%s“ aktiv', 'mediabees-all-in-one' ), $module->name() ) );
				?>
			</label>
		</li>
		<?php
	}

	/**
	 * Vorladen beim Überfahren und Scrollposition der Leiste sofort wiederherstellen
	 * (vor dem ersten Zeichnen, damit nichts springt).
	 */
	private static function render_scripts(): void {
		$rules = array(
			'prefetch' => array(
				array(
					'source'    => 'document',
					'where'     => array( 'selector_matches' => '.mbaio-nav a[href]:not([target])' ),
					'eagerness' => 'moderate',
				),
			),
		);
		echo '<script type="speculationrules">' . wp_json_encode( $rules, JSON_UNESCAPED_SLASHES | JSON_HEX_TAG ) . '</script>' . "\n";
		// Patchnotes gibt es nur mit JavaScript; der Knopf wird hier schon eingeblendet,
		// damit die Leiste nicht springt, bevor die Scrollposition gesetzt wird.
		wp_print_inline_script_tag( '(function(){var d=document,o=d.getElementById("mbaio-changelog-open"),f=d.getElementById("mbaio-nav-form");if(o&&"function"===typeof HTMLDialogElement){o.hidden=false;}try{var y=window.sessionStorage.getItem("mbaio_nav_scroll");if(f&&y){f.scrollTop=parseInt(y,10)||0;}}catch(e){}})();' );
	}
}
