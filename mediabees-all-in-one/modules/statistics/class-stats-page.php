<?php
/**
 * Statistik: Auswertungsseite, CSV-Export und Datenschutz-Hinweis.
 *
 * Sichtbar für Administratoren und Redakteure (Recht „edit_others_posts“).
 *
 * @package MediaBees\AIO
 */

namespace MediaBees\AIO\Modules\Statistics;

use MediaBees\AIO\Admin_Dashboard;
use MediaBees\AIO\Admin_Ui;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Auswertung.
 */
final class Stats_Page {

	/**
	 * Seiten-Slug.
	 */
	public const SLUG = 'mbaio-statistics';

	/**
	 * Wer darf die Statistik sehen?
	 */
	public const CAPABILITY = 'edit_others_posts';

	/**
	 * admin-post-Aktionen.
	 */
	private const ACTION_CSV   = 'mbaio_stats_csv';
	private const ACTION_RESET = 'mbaio_stats_reset';

	/**
	 * Hooks registrieren.
	 */
	public function register(): void {
		add_action( 'admin_menu', array( $this, 'add_page' ), 20 );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue' ), 20 );
		add_action( 'admin_post_' . self::ACTION_CSV, array( $this, 'handle_csv' ) );
		add_action( 'admin_post_' . self::ACTION_RESET, array( $this, 'handle_reset' ) );
		( new Import() )->register();
	}

	/**
	 * Unterseite (unsichtbar im Menü; erreichbar über das Dashboard und die Kachel).
	 */
	public function add_page(): void {
		add_submenu_page(
			Admin_Dashboard::HIDDEN_PARENT,
			__( 'Statistik – MB All-In-One', 'mediabees-all-in-one' ),
			__( 'Statistik', 'mediabees-all-in-one' ),
			self::CAPABILITY,
			self::SLUG,
			array( $this, 'render' )
		);
	}

	/**
	 * Adresse der Seite.
	 *
	 * @param array<string, mixed> $args Parameter.
	 */
	public static function url( array $args = array() ): string {
		return add_query_arg( $args, Admin_Dashboard::page_url( self::SLUG ) );
	}

	/**
	 * Zeitraum aus der Adresse.
	 *
	 * @return array{key:string, from:string, to:string, label:string}
	 */
	private static function current_range(): array {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Nur Anzeige.
		$key  = isset( $_GET['range'] ) ? sanitize_key( wp_unslash( $_GET['range'] ) ) : '30d';
		$from = isset( $_GET['from'] ) ? sanitize_text_field( wp_unslash( $_GET['from'] ) ) : '';
		$to   = isset( $_GET['to'] ) ? sanitize_text_field( wp_unslash( $_GET['to'] ) ) : '';
		// phpcs:enable WordPress.Security.NonceVerification.Recommended
		return Report::resolve( $key, $from, $to );
	}

	/**
	 * Skript und CSS.
	 */
	public function enqueue(): void {
		$page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Nur Lesen.
		if ( self::SLUG !== $page ) {
			return;
		}
		wp_enqueue_script( 'mbaio-stats-admin', MBAIO_URL . 'modules/statistics/assets/stats-admin.js', array(), MBAIO_VERSION, true );
		wp_add_inline_script(
			'mbaio-stats-admin',
			'window.mbaioStats = ' . wp_json_encode(
				array(
					'views'    => __( 'Aufrufe', 'mediabees-all-in-one' ),
					'visitors' => __( 'Besucher', 'mediabees-all-in-one' ),
					'copied'   => __( 'Kopiert', 'mediabees-all-in-one' ),
				),
				JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT
			) . ';',
			'before'
		);
		wp_add_inline_style(
			'mbaio-admin',
			'.mbaio-st-ranges{display:flex;flex-wrap:wrap;gap:8px;margin:0;padding:0;list-style:none}'
			. '.mbaio-wrap a.mbaio-st-range{display:inline-flex;align-items:center;min-height:34px;padding:0 14px;border:1px solid var(--mbaio-border-strong);border-radius:999px;color:var(--mbaio-ink);font-weight:600;text-decoration:none}'
			. '.mbaio-wrap a.mbaio-st-range:hover{border-color:var(--mbaio-accent);color:var(--mbaio-accent)}'
			. '.mbaio-wrap a.mbaio-st-range[aria-current="true"]{border-color:var(--mbaio-accent);background:var(--mbaio-accent);color:var(--mbaio-on-accent)}'
			. '.mbaio-st-custom{display:flex;flex-wrap:wrap;align-items:flex-end;gap:10px 14px;margin:14px 0 0}'
			. '.mbaio-st-custom label{display:flex;flex-direction:column;gap:4px;color:var(--mbaio-muted);font-size:12px}'
			. '.mbaio-wrap .mbaio-st-custom input[type="date"]{min-height:36px;padding:0 10px;border:1px solid var(--mbaio-border-strong);border-radius:var(--mbaio-radius-sm);background:var(--mbaio-bg);color:var(--mbaio-ink);color-scheme:dark}'
			. '.mbaio-st-period{margin:10px 0 0;color:var(--mbaio-muted)}'
			. '.mbaio-st-kpis{display:grid;grid-template-columns:repeat(auto-fit,minmax(min(100%,200px),1fr));gap:12px;margin:0 0 18px}'
			. '.mbaio-st-kpi{margin:0;padding:18px 20px;border:1px solid var(--mbaio-border);border-radius:var(--mbaio-radius);background:var(--mbaio-surface)}'
			. '.mbaio-st-kpi dt{color:var(--mbaio-muted);font-size:13px}'
			. '.mbaio-st-kpi dd{margin:4px 0 0}'
			. '.mbaio-st-kpi .mbaio-st-num{display:block;color:var(--mbaio-ink);font-size:30px;font-weight:700;line-height:1.15;font-variant-numeric:tabular-nums}'
			. '.mbaio-st-delta{display:block;margin-top:4px;color:var(--mbaio-muted);font-size:12px}'
			. '.mbaio-st-delta[data-dir="up"]::before{content:"↑ "}.mbaio-st-delta[data-dir="down"]::before{content:"↓ "}'
			. '.mbaio-st-chartwrap{position:relative;overflow-x:auto}'
			. '.mbaio-st-chart{display:block;width:100%;min-width:560px;height:auto}'
			. '.mbaio-st-grid{stroke:var(--mbaio-border);stroke-width:1}'
			. '.mbaio-st-axis{fill:var(--mbaio-muted);font-size:12px;font-variant-numeric:tabular-nums}'
			. '.mbaio-st-bar{fill:#b58b00}'
			. '.mbaio-st-line{fill:none;stroke:#3a86e8;stroke-width:2;stroke-linejoin:round;stroke-linecap:round}'
			. '.mbaio-st-dot{fill:#3a86e8;stroke:var(--mbaio-surface);stroke-width:2;opacity:0}'
			. '.mbaio-st-dot.is-visible{opacity:1}'
			. '.mbaio-st-cross{stroke:var(--mbaio-muted);stroke-width:1;stroke-dasharray:3 3;opacity:0}'
			. '.mbaio-st-hit{outline:none;cursor:default}'
			. '.mbaio-st-hit:hover .mbaio-st-cross,.mbaio-st-hit:focus .mbaio-st-cross,.mbaio-st-hit:hover .mbaio-st-dot,.mbaio-st-hit:focus .mbaio-st-dot{opacity:1}'
			. '.mbaio-st-hit:focus-visible rect{stroke:var(--mbaio-accent);stroke-width:2}'
			. '.mbaio-st-tip{position:absolute;z-index:5;min-width:160px;padding:10px 12px;border:1px solid var(--mbaio-border-strong);border-radius:var(--mbaio-radius-sm);background:var(--mbaio-bg);box-shadow:0 8px 24px rgba(0,0,0,.4);color:var(--mbaio-ink);font-size:12px;pointer-events:none}'
			. '.mbaio-st-tip strong{display:block;margin-bottom:4px}'
			. '.mbaio-st-tip span{display:flex;align-items:center;gap:6px}'
			. '.mbaio-st-key{display:inline-block;width:10px;height:10px;border-radius:2px}'
			. '.mbaio-st-key--views{background:#b58b00}.mbaio-st-key--visitors{height:3px;border-radius:2px;background:#3a86e8}'
			. '.mbaio-st-legend{display:flex;flex-wrap:wrap;gap:6px 18px;margin:0 0 10px;padding:0;list-style:none;color:var(--mbaio-text)}'
			. '.mbaio-st-legend li{display:inline-flex;align-items:center;gap:8px}'
			. '.mbaio-st-cols{display:grid;grid-template-columns:repeat(auto-fit,minmax(min(100%,380px),1fr));gap:18px;margin:0 0 18px}'
			. '.mbaio-st-cols .mbaio-card{margin:0}'
			. '.mbaio-st-bars{margin:10px 0 0;padding:0;list-style:none}'
			. '.mbaio-st-bars li{display:grid;grid-template-columns:minmax(0,1fr) auto;gap:4px 12px;padding:8px 0;border-top:1px solid var(--mbaio-border)}'
			. '.mbaio-st-bars li:first-child{border-top:0}'
			. '.mbaio-st-bars .mbaio-st-val{color:var(--mbaio-ink);font-variant-numeric:tabular-nums;text-align:right}'
			. '.mbaio-st-bars .mbaio-st-val small{color:var(--mbaio-muted);font-size:12px;margin-left:6px}'
			. '.mbaio-st-track{grid-column:1 / -1;height:6px;border-radius:3px;background:var(--mbaio-surface-2);overflow:hidden}'
			. '.mbaio-st-fill{display:block;height:100%;border-radius:3px;background:#b58b00}'
			. '.mbaio-st-sub{margin:18px 0 0;color:var(--mbaio-ink);font-size:14px;font-weight:600}'
			. '.mbaio-st-page{overflow-wrap:anywhere}'
			. '.mbaio-st-page small{display:block;color:var(--mbaio-muted);font-size:12px}'
			. '#mbaio-st-pages .mbaio-table,#mbaio-st-trend .mbaio-table{min-width:0}'
			. '@media (max-width:600px){#mbaio-st-pages .mbaio-table th,#mbaio-st-pages .mbaio-table td{padding-left:8px;padding-right:8px}}'
			. '.mbaio-wrap .mbaio-st-page a{color:var(--mbaio-ink);text-decoration:none}'
			. '.mbaio-wrap .mbaio-st-page a:hover,.mbaio-wrap .mbaio-st-page a:focus{color:var(--mbaio-accent);text-decoration:underline}'
			. '.mbaio-st-export{display:flex;flex-wrap:wrap;gap:8px;margin:12px 0 0}'
			. '.mbaio-st-export form{margin:0}'
			. '.mbaio-wrap textarea.mbaio-st-privacy{width:100%;max-width:none;min-height:220px;line-height:1.5}'
			. '.mbaio-st-shortcode+.mbaio-card__desc{margin-top:12px}.mbaio-st-shortcode{align-items:center}.mbaio-st-shortcode input{width:260px;max-width:100%;font-family:ui-monospace,SFMono-Regular,Menlo,monospace}'
			. '.mbaio-st-note{margin:10px 0 0;color:var(--mbaio-muted);font-size:12px}'
			. '.mbaio-details summary{cursor:pointer}'
			. '.mbaio-st-import-src+.mbaio-st-import-src{margin-top:6px;padding-top:4px;border-top:1px solid var(--mbaio-border)}'
			. '.mbaio-st-import-src .mbaio-card__desc{margin:6px 0 0}'
			. '.mbaio-st-import-run p{margin:0 0 10px;color:var(--mbaio-ink)}'
			. '.mbaio-st-import-bar{display:block;width:100%;max-width:520px;height:10px;margin:0 0 10px;border:0;border-radius:999px;background:var(--mbaio-border);overflow:hidden;-webkit-appearance:none;appearance:none}'
			. '.mbaio-st-import-bar::-webkit-progress-bar{background:var(--mbaio-border);border-radius:999px}'
			. '.mbaio-st-import-bar::-webkit-progress-value{background:var(--mbaio-accent);border-radius:999px}'
			. '.mbaio-st-import-bar::-moz-progress-bar{background:var(--mbaio-accent);border-radius:999px}'
			. '.mbaio-st-import-done{margin:8px 0 0;padding-left:18px;list-style:disc;color:var(--mbaio-ink)}'
			. '.mbaio-st-import-done li{margin:4px 0}'
		);
	}

	/* ---------------------------------------------------------------------
	 * Aktionen
	 * ------------------------------------------------------------------- */

	/**
	 * Wert für CSV absichern (keine Formeln in Tabellenprogrammen).
	 *
	 * @param mixed $value Wert.
	 */
	private static function csv_cell( $value ): string {
		$value = is_scalar( $value ) ? (string) $value : '';
		return preg_match( '/^\s*[=+\-@]/u', $value ) ? "'" . $value : $value;
	}

	/**
	 * CSV-Export.
	 */
	public function handle_csv(): void {
		if ( ! current_user_can( self::CAPABILITY ) ) {
			wp_die( esc_html__( 'Du hast keine Berechtigung für diese Seite.', 'mediabees-all-in-one' ), 403 );
		}
		check_admin_referer( self::ACTION_CSV );
		Db::maybe_install();

		$type  = isset( $_POST['type'] ) ? sanitize_key( wp_unslash( $_POST['type'] ) ) : 'days';
		$range = Report::resolve(
			isset( $_POST['range'] ) ? sanitize_key( wp_unslash( $_POST['range'] ) ) : '30d',
			isset( $_POST['from'] ) ? sanitize_text_field( wp_unslash( $_POST['from'] ) ) : '',
			isset( $_POST['to'] ) ? sanitize_text_field( wp_unslash( $_POST['to'] ) ) : ''
		);
		$rows  = array();
		switch ( $type ) {
			case 'pages':
				$rows[] = array( __( 'Seite', 'mediabees-all-in-one' ), __( 'Adresse', 'mediabees-all-in-one' ), __( 'Aufrufe', 'mediabees-all-in-one' ), __( 'Besucher', 'mediabees-all-in-one' ) );
				foreach ( Db::pages( $range['from'], $range['to'], 0 ) as $row ) {
					$label  = Report::page_label( $row );
					$rows[] = array( $label['title'], $row['path'], $row['views'], $row['visitors'] );
				}
				break;
			case 'sources':
				$rows[] = array( __( 'Herkunft', 'mediabees-all-in-one' ), __( 'Gruppe', 'mediabees-all-in-one' ), __( 'Besucher', 'mediabees-all-in-one' ) );
				$groups = Report::source_groups();
				foreach ( Db::dims( 'source', $range['from'], $range['to'] ) as $value => $hits ) {
					$rows[] = array( Report::source_label( $value ), $groups[ Report::source_group( $value ) ], $hits );
				}
				$rows[]  = array();
				$rows[]  = array( __( 'Gerät', 'mediabees-all-in-one' ), '', __( 'Besucher', 'mediabees-all-in-one' ) );
				$devices = Report::devices();
				foreach ( Db::dims( 'device', $range['from'], $range['to'] ) as $value => $hits ) {
					$rows[] = array( $devices[ $value ] ?? $value, '', $hits );
				}
				break;
			default:
				$type   = 'days';
				$rows[] = array( __( 'Datum', 'mediabees-all-in-one' ), __( 'Aufrufe', 'mediabees-all-in-one' ), __( 'Besucher', 'mediabees-all-in-one' ) );
				foreach ( Db::daily( $range['from'], $range['to'] ) as $day => $v ) {
					$rows[] = array( Report::format_day( $day ), $v['views'], $v['visitors'] );
				}
		}

		$names    = array(
			'days'    => 'tageswerte',
			'pages'   => 'seiten',
			'sources' => 'herkunft-geraete',
		);
		$host     = sanitize_file_name( (string) wp_parse_url( home_url(), PHP_URL_HOST ) );
		$filename = 'statistik-' . $host . '-' . $names[ $type ] . '-' . $range['from'] . '-bis-' . $range['to'] . '.csv';

		nocache_headers();
		header( 'Content-Type: text/csv; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="' . $filename . '"' );
		header( 'X-Content-Type-Options: nosniff' );
		$out = fopen( 'php://output', 'w' );
		if ( $out ) {
			fwrite( $out, "\xEF\xBB\xBF" ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite -- BOM, damit Excel Umlaute richtig zeigt.
			foreach ( $rows as $row ) {
				fputcsv( $out, array_map( array( self::class, 'csv_cell' ), $row ), ';', '"', '' );
			}
			fclose( $out ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
		}
		exit;
	}

	/**
	 * Alle Zahlen löschen (nur Administratoren).
	 */
	public function handle_reset(): void {
		if ( ! current_user_can( Admin_Dashboard::CAPABILITY ) ) {
			wp_die( esc_html__( 'Du hast keine Berechtigung für diese Seite.', 'mediabees-all-in-one' ), 403 );
		}
		check_admin_referer( self::ACTION_RESET );
		Db::maybe_install();
		Db::clear();
		Import::reset();
		add_settings_error( 'mbaio_stats', 'mbaio_stats', esc_html__( 'Alle Statistikdaten wurden gelöscht.', 'mediabees-all-in-one' ), 'success' );
		set_transient( 'settings_errors', get_settings_errors(), 30 );
		wp_safe_redirect( self::url( array( 'settings-updated' => 'true' ) ) );
		exit;
	}

	/* ---------------------------------------------------------------------
	 * Ausgabe
	 * ------------------------------------------------------------------- */

	/**
	 * Textbaustein für die Datenschutzerklärung.
	 */
	public static function privacy_text(): string {
		return Privacy_Text::plain();
	}

	/**
	 * Formular mit Button (admin-post).
	 *
	 * @param string               $action  Aktion.
	 * @param string               $label   Beschriftung.
	 * @param string               $class   Klassen.
	 * @param array<string, mixed> $fields  Zusätzliche Felder.
	 * @param string               $confirm Rückfrage.
	 */
	private static function post_button( string $action, string $label, string $class, array $fields = array(), string $confirm = '' ): void {
		?>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>"<?php echo '' !== $confirm ? ' data-mbaio-confirm="' . esc_attr( $confirm ) . '"' : ''; ?>>
			<input type="hidden" name="action" value="<?php echo esc_attr( $action ); ?>" />
			<?php foreach ( $fields as $name => $value ) : ?>
				<input type="hidden" name="<?php echo esc_attr( (string) $name ); ?>" value="<?php echo esc_attr( (string) $value ); ?>" />
			<?php endforeach; ?>
			<?php wp_nonce_field( $action ); ?>
			<button type="submit" class="button <?php echo esc_attr( $class ); ?>"><?php echo esc_html( $label ); ?></button>
		</form>
		<?php
	}

	/**
	 * Liste mit Balken.
	 *
	 * @param array<int, array{label:string, value:int, sub?:string}> $items Einträge.
	 * @param int                                                      $total Gesamt (für Prozent).
	 * @param string                                                   $aria  Beschriftung.
	 */
	private static function bar_list( array $items, int $total, string $aria ): void {
		echo '<ul class="mbaio-st-bars" aria-label="' . esc_attr( $aria ) . '">';
		foreach ( $items as $item ) {
			$pct = Report::percent( $item['value'], $total );
			echo '<li><span>' . esc_html( $item['label'] ) . '</span>'
				. '<span class="mbaio-st-val">' . esc_html( number_format_i18n( $item['value'] ) ) . '<small>' . esc_html( $pct . ' %' ) . '</small></span>'
				. '<span class="mbaio-st-track" aria-hidden="true"><span class="mbaio-st-fill" style="width:' . esc_attr( (string) $pct ) . '%"></span></span></li>';
		}
		echo '</ul>';
	}

	/**
	 * Seite ausgeben.
	 */
	public function render(): void {
		if ( ! current_user_can( self::CAPABILITY ) ) {
			wp_die( esc_html__( 'Du hast keine Berechtigung für diese Seite.', 'mediabees-all-in-one' ), 403 );
		}
		Db::maybe_install();
		$range  = self::current_range();
		$from   = $range['from'];
		$to     = $range['to'];
		[ $pf, $pt ] = Report::previous( $from, $to );
		$totals = Db::totals( $from, $to );
		$prev   = Db::totals( $pf, $pt );
		$daily  = Db::daily( $from, $to );
		$pages  = Db::pages( $from, $to, 25 );
		$src    = Db::dims( 'source', $from, $to );
		$dev    = Db::dims( 'device', $from, $to );
		$is_one = $from === $to;

		Admin_Ui::page_start(
			__( 'Statistik', 'mediabees-all-in-one' ),
			__( 'Seitenaufrufe und Besucher – ohne Cookies, ohne externe Dienste, ohne gespeicherte IP-Adressen. Angemeldete Benutzer werden nicht gezählt.', 'mediabees-all-in-one' ),
			false
		);

		$csv_fields = array(
			'range' => $range['key'],
			'from'  => $from,
			'to'    => $to,
		);
		?>
		<?php Admin_Ui::card_start( 'mbaio-st-range', __( 'Zeitraum', 'mediabees-all-in-one' ) ); ?>
			<nav aria-label="<?php esc_attr_e( 'Zeitraum wählen', 'mediabees-all-in-one' ); ?>">
				<ul class="mbaio-st-ranges">
					<?php foreach ( Report::ranges() as $key => $label ) : ?>
						<li><a class="mbaio-st-range" href="<?php echo esc_url( self::url( array( 'range' => $key ) ) ); ?>"<?php echo $range['key'] === $key ? ' aria-current="true"' : ''; ?>><?php echo esc_html( $label ); ?></a></li>
					<?php endforeach; ?>
				</ul>
			</nav>
			<form class="mbaio-st-custom" method="get" action="<?php echo esc_url( admin_url( 'options-general.php' ) ); ?>">
				<input type="hidden" name="page" value="<?php echo esc_attr( self::SLUG ); ?>" />
				<input type="hidden" name="range" value="custom" />
				<label for="mbaio-st-from"><?php esc_html_e( 'Von', 'mediabees-all-in-one' ); ?>
					<input type="date" id="mbaio-st-from" name="from" value="<?php echo esc_attr( $from ); ?>" max="<?php echo esc_attr( current_time( 'Y-m-d' ) ); ?>" required />
				</label>
				<label for="mbaio-st-to"><?php esc_html_e( 'Bis', 'mediabees-all-in-one' ); ?>
					<input type="date" id="mbaio-st-to" name="to" value="<?php echo esc_attr( $to ); ?>" max="<?php echo esc_attr( current_time( 'Y-m-d' ) ); ?>" required />
				</label>
				<button type="submit" class="button mbaio-button-ghost"><?php esc_html_e( 'Eigenen Zeitraum anzeigen', 'mediabees-all-in-one' ); ?></button>
			</form>
			<p class="mbaio-st-period" aria-live="polite">
				<?php
				echo esc_html(
					$is_one
						/* translators: %s: Datum */
						? sprintf( __( 'Angezeigt: %s', 'mediabees-all-in-one' ), Report::format_day( $from, 'l, j. F Y' ) )
						/* translators: 1: Beginn, 2: Ende */
						: sprintf( __( 'Angezeigt: %1$s bis %2$s', 'mediabees-all-in-one' ), Report::format_day( $from ), Report::format_day( $to ) )
				);
				?>
			</p>
		<?php Admin_Ui::card_end(); ?>

		<dl class="mbaio-st-kpis">
			<?php
			$kpis = array(
				array( __( 'Aufrufe', 'mediabees-all-in-one' ), $totals['views'], Report::delta( $totals['views'], $prev['views'] ) ),
				array( __( 'Besucher', 'mediabees-all-in-one' ), $totals['visitors'], Report::delta( $totals['visitors'], $prev['visitors'] ) ),
			);
			foreach ( $kpis as $kpi ) :
				?>
				<div class="mbaio-st-kpi">
					<dt><?php echo esc_html( $kpi[0] ); ?></dt>
					<dd>
						<span class="mbaio-st-num"><?php echo esc_html( number_format_i18n( $kpi[1] ) ); ?></span>
						<?php if ( $kpi[2] ) : ?>
							<span class="mbaio-st-delta" data-dir="<?php echo esc_attr( $kpi[2]['dir'] ); ?>"><?php echo esc_html( $kpi[2]['text'] ); ?></span>
						<?php endif; ?>
					</dd>
				</div>
			<?php endforeach; ?>
			<div class="mbaio-st-kpi">
				<dt><?php esc_html_e( 'Aufrufe pro Besucher', 'mediabees-all-in-one' ); ?></dt>
				<dd><span class="mbaio-st-num"><?php echo esc_html( $totals['visitors'] ? number_format_i18n( $totals['views'] / $totals['visitors'], 1 ) : '–' ); ?></span></dd>
			</div>
		</dl>

		<?php Import::render_notice( $from, $to ); ?>

		<?php if ( 0 === $totals['views'] && '' === Db::first_day() ) : ?>
			<?php Admin_Ui::notice( 'info', __( 'Noch keine Daten. Die Zählung läuft ab jetzt – erste Zahlen erscheinen nach den ersten Besuchen. Tipp: Zum Testen ein privates Browserfenster nutzen, angemeldete Benutzer werden nicht gezählt.', 'mediabees-all-in-one' ) ); ?>
		<?php endif; ?>

		<?php if ( ! $is_one ) : ?>
			<?php
			$buckets = Report::buckets( $daily );
			Admin_Ui::card_start( 'mbaio-st-trend', count( $daily ) > 92 ? __( 'Verlauf nach Monaten', 'mediabees-all-in-one' ) : __( 'Verlauf nach Tagen', 'mediabees-all-in-one' ) );
			?>
				<ul class="mbaio-st-legend" aria-hidden="true">
					<li><span class="mbaio-st-key mbaio-st-key--views"></span><?php esc_html_e( 'Aufrufe', 'mediabees-all-in-one' ); ?></li>
					<li><span class="mbaio-st-key mbaio-st-key--visitors"></span><?php esc_html_e( 'Besucher', 'mediabees-all-in-one' ); ?></li>
				</ul>
				<div class="mbaio-st-chartwrap">
					<?php
					/* translators: %s: Zeitraum */
					echo Chart::main( $buckets, sprintf( __( 'Aufrufe (Säulen) und Besucher (Linie), %s', 'mediabees-all-in-one' ), $range['label'] ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Chart maskiert alle Werte.
					?>
					<div class="mbaio-st-tip" id="mbaio-st-tip" hidden></div>
				</div>
				<details class="mbaio-details">
					<summary><?php esc_html_e( 'Zahlen als Tabelle', 'mediabees-all-in-one' ); ?></summary>
					<div class="mbaio-table-wrap" style="margin-top:10px">
						<table class="mbaio-table">
							<thead><tr><th scope="col"><?php esc_html_e( 'Zeitraum', 'mediabees-all-in-one' ); ?></th><th scope="col" class="mbaio-table__num"><?php esc_html_e( 'Aufrufe', 'mediabees-all-in-one' ); ?></th><th scope="col" class="mbaio-table__num"><?php esc_html_e( 'Besucher', 'mediabees-all-in-one' ); ?></th></tr></thead>
							<tbody>
								<?php foreach ( $buckets as $b ) : ?>
									<tr><td><?php echo esc_html( $b['long'] ); ?></td><td class="mbaio-table__num"><?php echo esc_html( number_format_i18n( $b['views'] ) ); ?></td><td class="mbaio-table__num"><?php echo esc_html( number_format_i18n( $b['visitors'] ) ); ?></td></tr>
								<?php endforeach; ?>
							</tbody>
						</table>
					</div>
				</details>
				<p class="mbaio-st-note"><?php esc_html_e( 'Besucher werden pro Tag gezählt: Wer an mehreren Tagen kommt, zählt an jedem Tag einmal.', 'mediabees-all-in-one' ); ?></p>
			<?php Admin_Ui::card_end(); ?>
		<?php endif; ?>

		<?php Admin_Ui::card_start( 'mbaio-st-pages', __( 'Meistbesuchte Seiten', 'mediabees-all-in-one' ) ); ?>
			<?php if ( ! $pages ) : ?>
				<p class="mbaio-card__desc"><?php esc_html_e( 'Keine Aufrufe in diesem Zeitraum.', 'mediabees-all-in-one' ); ?></p>
			<?php else : ?>
				<div class="mbaio-table-wrap">
					<table class="mbaio-table">
						<caption class="screen-reader-text"><?php esc_html_e( 'Meistbesuchte Seiten', 'mediabees-all-in-one' ); ?></caption>
						<thead><tr><th scope="col"><?php esc_html_e( 'Seite', 'mediabees-all-in-one' ); ?></th><th scope="col" class="mbaio-table__num"><?php esc_html_e( 'Aufrufe', 'mediabees-all-in-one' ); ?></th><th scope="col" class="mbaio-table__num"><?php esc_html_e( 'Besucher', 'mediabees-all-in-one' ); ?></th></tr></thead>
						<tbody>
							<?php foreach ( $pages as $row ) : ?>
								<?php $label = Report::page_label( $row ); ?>
								<tr>
									<td class="mbaio-st-page"><a href="<?php echo esc_url( $label['url'] ); ?>" target="_blank" rel="noopener"><?php echo esc_html( $label['title'] ); ?><span class="screen-reader-text"> <?php esc_html_e( '(neuer Tab)', 'mediabees-all-in-one' ); ?></span></a><?php if ( $label['title'] !== $row['path'] ) : ?><small><?php echo esc_html( $row['path'] ); ?></small><?php endif; ?></td>
									<td class="mbaio-table__num"><?php echo esc_html( number_format_i18n( $row['views'] ) ); ?></td>
									<td class="mbaio-table__num"><?php echo esc_html( number_format_i18n( $row['visitors'] ) ); ?></td>
								</tr>
							<?php endforeach; ?>
						</tbody>
					</table>
				</div>
			<?php endif; ?>
		<?php Admin_Ui::card_end(); ?>

		<div class="mbaio-st-cols">
			<?php Admin_Ui::card_start( 'mbaio-st-sources', __( 'Herkunft der Besucher', 'mediabees-all-in-one' ), __( 'Woher Besucher beim ersten Aufruf des Tages kamen.', 'mediabees-all-in-one' ) ); ?>
				<?php
				$src_total = array_sum( $src );
				if ( ! $src_total ) {
					echo '<p class="mbaio-card__desc">' . esc_html__( 'Keine Daten in diesem Zeitraum.', 'mediabees-all-in-one' ) . '</p>';
				} else {
					$groups = array_fill_keys( array_keys( Report::source_groups() ), 0 );
					foreach ( $src as $value => $hits ) {
						$groups[ Report::source_group( $value ) ] += $hits;
					}
					arsort( $groups );
					$items = array();
					foreach ( $groups as $key => $hits ) {
						if ( $hits > 0 ) {
							$items[] = array(
								'label' => Report::source_groups()[ $key ],
								'value' => $hits,
							);
						}
					}
					self::bar_list( $items, $src_total, __( 'Herkunft nach Gruppen', 'mediabees-all-in-one' ) );
					$top = array();
					foreach ( array_slice( array_filter( $src, static fn( $v, $k ) => 'direct' !== $k, ARRAY_FILTER_USE_BOTH ), 0, 10, true ) as $value => $hits ) {
						$top[] = array(
							'label' => Report::source_label( $value ),
							'value' => $hits,
						);
					}
					if ( $top ) {
						echo '<h3 class="mbaio-st-sub">' . esc_html__( 'Wichtigste Quellen', 'mediabees-all-in-one' ) . '</h3>';
						self::bar_list( $top, $src_total, __( 'Wichtigste Quellen', 'mediabees-all-in-one' ) );
					}
				}
				?>
			<?php Admin_Ui::card_end(); ?>

			<?php Admin_Ui::card_start( 'mbaio-st-devices', __( 'Geräte', 'mediabees-all-in-one' ), __( 'Womit Besucher die Website aufgerufen haben.', 'mediabees-all-in-one' ) ); ?>
				<?php
				$dev_total = array_sum( $dev );
				if ( ! $dev_total ) {
					echo '<p class="mbaio-card__desc">' . esc_html__( 'Keine Daten in diesem Zeitraum.', 'mediabees-all-in-one' ) . '</p>';
				} else {
					$items = array();
					foreach ( $dev as $value => $hits ) {
						$items[] = array(
							'label' => Report::devices()[ $value ] ?? $value,
							'value' => $hits,
						);
					}
					self::bar_list( $items, $dev_total, __( 'Geräte', 'mediabees-all-in-one' ) );
				}
				?>
			<?php Admin_Ui::card_end(); ?>
		</div>

		<?php Import::render_card(); ?>

		<?php Admin_Ui::card_start( 'mbaio-st-csv', __( 'Export', 'mediabees-all-in-one' ), __( 'CSV-Datei für Excel & Co. mit den Zahlen des gewählten Zeitraums.', 'mediabees-all-in-one' ) ); ?>
			<div class="mbaio-st-export">
				<?php
				self::post_button( self::ACTION_CSV, __( 'Tageswerte (CSV)', 'mediabees-all-in-one' ), 'mbaio-button-ghost', array_merge( $csv_fields, array( 'type' => 'days' ) ) );
				self::post_button( self::ACTION_CSV, __( 'Seiten (CSV)', 'mediabees-all-in-one' ), 'mbaio-button-ghost', array_merge( $csv_fields, array( 'type' => 'pages' ) ) );
				self::post_button( self::ACTION_CSV, __( 'Herkunft & Geräte (CSV)', 'mediabees-all-in-one' ), 'mbaio-button-ghost', array_merge( $csv_fields, array( 'type' => 'sources' ) ) );
				?>
			</div>
		<?php Admin_Ui::card_end(); ?>

		<?php Admin_Ui::card_start( 'mbaio-st-privacy', __( 'Datenschutz', 'mediabees-all-in-one' ), __( 'Die Statistik arbeitet ohne Cookies, ohne Speicher im Browser, ohne IP-Adressen in der Datenbank und ohne externe Dienste. Ob sie trotzdem eine Einwilligung braucht, wird rechtlich unterschiedlich gesehen – bitte mit dem Datenschutzbeauftragten des Kunden klären (keine Rechtsberatung).', 'mediabees-all-in-one' ) ); ?>
			<h3 class="mbaio-st-sub"><?php esc_html_e( 'Shortcode für die Datenschutzerklärung', 'mediabees-all-in-one' ); ?></h3>
			<p class="mbaio-card__desc"><?php esc_html_e( 'Empfohlen: der Sammel-Shortcode. Er zeigt die Abschnitte aller eingeschalteten Module (Statistik, Barrierefreiheit) – ein Shortcode für alles. Einfach in die Datenschutzerklärung einfügen (Elementor: Shortcode-Widget).', 'mediabees-all-in-one' ); ?></p>
			<div class="mbaio-st-export mbaio-st-shortcode">
				<label class="screen-reader-text" for="mbaio-st-shortcode-all"><?php esc_html_e( 'Sammel-Shortcode', 'mediabees-all-in-one' ); ?></label>
				<input type="text" id="mbaio-st-shortcode-all" class="mbaio-input code" readonly value="<?php echo esc_attr( '[' . \MediaBees\AIO\Privacy_Shortcode::SHORTCODE . ']' ); ?>" />
				<button type="button" class="button mbaio-button-ghost" data-mbaio-st-copy="mbaio-st-shortcode-all"><?php esc_html_e( 'Shortcode kopieren', 'mediabees-all-in-one' ); ?></button>
			</div>
			<p class="mbaio-card__desc"><?php esc_html_e( 'Nur dieser Abschnitt (funktioniert weiterhin). Ist das Statistik-Modul aus, zeigt der Shortcode nichts an.', 'mediabees-all-in-one' ); ?></p>
			<div class="mbaio-st-export mbaio-st-shortcode">
				<label class="screen-reader-text" for="mbaio-st-shortcode"><?php esc_html_e( 'Shortcode', 'mediabees-all-in-one' ); ?></label>
				<input type="text" id="mbaio-st-shortcode" class="mbaio-input code" readonly value="<?php echo esc_attr( '[' . Privacy_Text::SHORTCODE . ']' ); ?>" />
				<button type="button" class="button mbaio-button-ghost" data-mbaio-st-copy="mbaio-st-shortcode"><?php esc_html_e( 'Shortcode kopieren', 'mediabees-all-in-one' ); ?></button>
			</div>
			<p class="mbaio-card__desc"><?php echo wp_kses( __( 'Überschrift ändern: <code>ueberschrift="h2"</code> (h2 bis h6, Standard h3) oder <code>ueberschrift="keine"</code>.', 'mediabees-all-in-one' ), array( 'code' => array() ) ); ?></p>
			<h3 class="mbaio-st-sub"><?php esc_html_e( 'Oder als Text', 'mediabees-all-in-one' ); ?></h3>
			<label class="screen-reader-text" for="mbaio-st-privacy-text"><?php esc_html_e( 'Textbaustein für die Datenschutzerklärung', 'mediabees-all-in-one' ); ?></label>
			<textarea id="mbaio-st-privacy-text" class="mbaio-textarea mbaio-st-privacy" readonly><?php echo esc_textarea( self::privacy_text() ); ?></textarea>
			<div class="mbaio-st-export">
				<button type="button" class="button mbaio-button-ghost" data-mbaio-st-copy="mbaio-st-privacy-text"><?php esc_html_e( 'Text kopieren', 'mediabees-all-in-one' ); ?></button>
				<span class="screen-reader-text" id="mbaio-st-copy-status" role="status"></span>
			</div>
			<?php if ( current_user_can( Admin_Dashboard::CAPABILITY ) ) : ?>
				<h3 class="mbaio-st-sub"><?php esc_html_e( 'Daten löschen', 'mediabees-all-in-one' ); ?></h3>
				<p class="mbaio-card__desc"><?php esc_html_e( 'Zahlen werden nach 25 Monaten automatisch gelöscht. Hier lassen sich alle Statistikdaten sofort entfernen.', 'mediabees-all-in-one' ); ?></p>
				<div class="mbaio-st-export">
					<?php self::post_button( self::ACTION_RESET, __( 'Alle Statistikdaten löschen', 'mediabees-all-in-one' ), 'mbaio-button-ghost mbaio-button-ghost--danger', array(), __( 'Wirklich alle Statistikdaten löschen (auch übernommene Zahlen)? Das lässt sich nicht rückgängig machen.', 'mediabees-all-in-one' ) ); ?>
				</div>
			<?php endif; ?>
		<?php Admin_Ui::card_end(); ?>
		<?php
		Admin_Ui::page_end();
	}
}
