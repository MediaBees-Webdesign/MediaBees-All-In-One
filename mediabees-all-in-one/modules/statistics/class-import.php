<?php
/**
 * Statistik: Daten aus anderen Statistik-Plugins übernehmen.
 *
 * Unterstützt WP Statistics, Burst Statistics und Independent Analytics. Die Tabellen werden
 * auch erkannt, wenn das Plugin schon gelöscht ist, die Daten aber noch in der Datenbank liegen.
 * Übernommen werden nur Tage vor dem Start der eigenen Zählung, für die es noch keine Zahlen
 * gibt, und höchstens 25 Monate zurück. Das andere Plugin bleibt unverändert (nur Lesen).
 * Große Datenmengen werden in Etappen übernommen (jede Etappe ein Seitenaufruf).
 *
 * Nur MediaBees (Recht mbaio_manage).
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
 * Übernahme.
 */
final class Import {

	/**
	 * Option: Beginn der eigenen Zählung und Liste der Übernahmen.
	 */
	public const OPTION = 'mbaio_stats_imports';

	/**
	 * Option: laufende Übernahme.
	 */
	public const RUN_OPTION = 'mbaio_stats_import_run';

	/**
	 * admin-post-Aktion.
	 */
	public const ACTION = 'mbaio_stats_import';

	/**
	 * Sekunden pro Etappe.
	 */
	private const BUDGET = 10;

	/**
	 * Hooks registrieren.
	 */
	public function register(): void {
		add_action( 'admin_post_' . self::ACTION, array( $this, 'handle' ) );
	}

	/* ---------------------------------------------------------------------
	 * Quellen und Zustand
	 * ------------------------------------------------------------------- */

	/**
	 * Alle unterstützten Quellen.
	 *
	 * @return array<string, Import_Source> Schlüssel => Quelle.
	 */
	public static function sources(): array {
		$out = array();
		foreach ( array( Import_Wp_Statistics::class, Import_Burst::class, Import_Independent_Analytics::class ) as $class ) {
			$out[ $class::id() ] = new $class();
		}
		return $out;
	}

	/**
	 * Quellen, deren Tabellen vorhanden sind.
	 *
	 * @return array<string, Import_Source>
	 */
	public static function detected(): array {
		return array_filter( self::sources(), static fn( Import_Source $s ): bool => $s->available() );
	}

	/**
	 * Gespeicherter Zustand.
	 *
	 * @return array{own_from:string, items:array<int, array{source:string, label:string, from:string, to:string, days:int, views:int, at:int}>}
	 */
	public static function state(): array {
		$raw   = get_option( self::OPTION, array() );
		$raw   = is_array( $raw ) ? $raw : array();
		$items = array();
		foreach ( (array) ( $raw['items'] ?? array() ) as $item ) {
			if ( is_array( $item ) && isset( $item['from'], $item['to'] ) ) {
				$items[] = array(
					'source' => (string) ( $item['source'] ?? '' ),
					'label'  => (string) ( $item['label'] ?? '' ),
					'from'   => (string) $item['from'],
					'to'     => (string) $item['to'],
					'days'   => (int) ( $item['days'] ?? 0 ),
					'views'  => (int) ( $item['views'] ?? 0 ),
					'at'     => (int) ( $item['at'] ?? 0 ),
				);
			}
		}
		$own = (string) ( $raw['own_from'] ?? '' );
		return array(
			'own_from' => preg_match( '/^\d{4}-\d\d-\d\d$/', $own ) ? $own : '',
			'items'    => $items,
		);
	}

	/**
	 * Erster Tag der eigenen Zählung. Vor der ersten Übernahme der erste Tag mit Zahlen
	 * (oder heute), danach der beim ersten Start gespeicherte Wert.
	 */
	public static function own_from(): string {
		$state = self::state();
		if ( '' !== $state['own_from'] ) {
			return $state['own_from'];
		}
		$first = Db::first_day();
		$today = current_time( 'Y-m-d' );
		return '' !== $first && $first < $today ? substr( $first, 0, 10 ) : $today;
	}

	/**
	 * Laufende Übernahme oder null.
	 *
	 * @return array{source:string, from:string, to:string, next:string, days:int, views:int, first:string, last:string}|null
	 */
	public static function run(): ?array {
		$run = get_option( self::RUN_OPTION, null );
		if ( ! is_array( $run ) || empty( $run['source'] ) || empty( $run['next'] ) || ! isset( self::sources()[ (string) $run['source'] ] ) ) {
			return null;
		}
		return array(
			'source' => (string) $run['source'],
			'from'   => (string) $run['from'],
			'to'     => (string) $run['to'],
			'next'   => (string) $run['next'],
			'days'   => (int) $run['days'],
			'views'  => (int) $run['views'],
			'first'  => (string) ( $run['first'] ?? '' ),
			'last'   => (string) ( $run['last'] ?? '' ),
		);
	}

	/**
	 * Alles vergessen (nach „Alle Statistikdaten löschen“ und beim Deinstallieren).
	 */
	public static function reset(): void {
		delete_option( self::OPTION );
		delete_option( self::RUN_OPTION );
	}

	/**
	 * Folgetag.
	 *
	 * @param string $day Tag.
	 * @param int    $add Tage.
	 */
	private static function shift( string $day, int $add ): string {
		return gmdate( 'Y-m-d', (int) strtotime( $day . ' 00:00:00 UTC ' . ( $add >= 0 ? '+' : '' ) . $add . ' days' ) );
	}

	/**
	 * Anzahl Tage von bis (einschließlich).
	 *
	 * @param string $from Erster Tag.
	 * @param string $to   Letzter Tag.
	 */
	private static function span( string $from, string $to ): int {
		return (int) round( ( strtotime( $to . ' 00:00:00 UTC' ) - strtotime( $from . ' 00:00:00 UTC' ) ) / DAY_IN_SECONDS ) + 1;
	}

	/**
	 * Was lässt sich aus einer Quelle übernehmen?
	 *
	 * @param Import_Source $source Quelle.
	 * @return array{first:string, last:string, from:string, to:string, views:int, missing:int, reason:string}
	 */
	public static function plan( Import_Source $source ): array {
		$out   = array(
			'first'   => '',
			'last'    => '',
			'from'    => '',
			'to'      => '',
			'views'   => 0,
			'missing' => 0,
			'reason'  => '',
		);
		$range = $source->range();
		if ( ! $range ) {
			$out['reason'] = __( 'Keine Daten gefunden.', 'mediabees-all-in-one' );
			return $out;
		}
		[ $out['first'], $out['last'] ] = $range;
		$own                            = self::own_from();
		$from                           = max( $range[0], Db::retention_start() );
		$to                             = min( $range[1], self::shift( $own, -1 ) );
		if ( $range[1] < Db::retention_start() ) {
			$out['reason'] = __( 'Alle Daten sind älter als 25 Monate und werden nicht übernommen.', 'mediabees-all-in-one' );
			return $out;
		}
		if ( $from > $to ) {
			$out['reason'] = __( 'Die Daten beginnen erst mit der eigenen Zählung – es gibt nichts zu ergänzen.', 'mediabees-all-in-one' );
			return $out;
		}
		global $wpdb;
		$present        = array_flip( array_map( static fn( $d ) => substr( (string) $d, 0, 10 ), (array) $wpdb->get_col( $wpdb->prepare( 'SELECT day FROM ' . Db::table( 'days' ) . ' WHERE day BETWEEN %s AND %s', $from, $to ) ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared -- Fester Tabellenname.
		$out['from']    = $from;
		$out['to']      = $to;
		$out['missing'] = max( 0, self::span( $from, $to ) - count( $present ) );
		if ( 0 === $out['missing'] ) {
			$out['reason'] = __( 'Für diesen Zeitraum sind schon alle Tage vorhanden.', 'mediabees-all-in-one' );
			return $out;
		}
		// Aufrufe nur an den fehlenden Tagen zählen (zusammenhängende Lücken am Stück).
		$gap_start = '';
		for ( $day = $from, $i = 0; $day <= self::shift( $to, 1 ) && $i < 800; $day = self::shift( $day, 1 ), $i++ ) {
			$missing = $day <= $to && ! isset( $present[ $day ] );
			if ( $missing && '' === $gap_start ) {
				$gap_start = $day;
			} elseif ( ! $missing && '' !== $gap_start ) {
				$out['views'] += $source->count_views( $gap_start, self::shift( $day, -1 ) );
				$gap_start     = '';
			}
		}
		if ( 0 === $out['views'] ) {
			$out['reason'] = __( 'Nichts mehr zu übernehmen – an den noch fehlenden Tagen hat das Plugin keine Aufrufe.', 'mediabees-all-in-one' );
		}
		return $out;
	}

	/* ---------------------------------------------------------------------
	 * Ablauf
	 * ------------------------------------------------------------------- */

	/**
	 * Start, Fortsetzen, Abbrechen.
	 */
	public function handle(): void {
		if ( ! current_user_can( Admin_Dashboard::CAPABILITY ) ) {
			wp_die( esc_html__( 'Du hast keine Berechtigung für diese Seite.', 'mediabees-all-in-one' ), 403 );
		}
		check_admin_referer( self::ACTION );
		Db::maybe_install();
		$op   = isset( $_POST['op'] ) ? sanitize_key( wp_unslash( $_POST['op'] ) ) : '';
		$auto = false;

		if ( 'start' === $op && ! self::run() ) {
			$id     = isset( $_POST['source'] ) ? sanitize_key( wp_unslash( $_POST['source'] ) ) : '';
			$source = self::detected()[ $id ] ?? null;
			$plan   = $source ? self::plan( $source ) : null;
			if ( ! $source || ! $plan || '' !== $plan['reason'] ) {
				self::message( $plan && '' !== $plan['reason'] ? $plan['reason'] : __( 'Diese Quelle wurde nicht gefunden.', 'mediabees-all-in-one' ), 'error' );
			} else {
				$state = self::state();
				if ( '' === $state['own_from'] ) {
					$state['own_from'] = self::own_from();
					update_option( self::OPTION, $state, false );
				}
				update_option(
					self::RUN_OPTION,
					array(
						'source' => $id,
						'from'   => $plan['from'],
						'to'     => $plan['to'],
						'next'   => $plan['from'],
						'days'   => 0,
						'views'  => 0,
						'first'  => '',
						'last'   => '',
					),
					false
				);
				$auto = ! self::step();
			}
		} elseif ( 'continue' === $op && self::run() ) {
			$auto = ! self::step();
		} elseif ( 'cancel' === $op && self::run() ) {
			self::finish( true );
		}

		$args = array( 'settings-updated' => 'true' );
		if ( $auto ) {
			$args['mbaio_import'] = 'next';
		}
		wp_safe_redirect( Stats_Page::url( $args ) . '#mbaio-st-import' );
		exit;
	}

	/**
	 * Eine Etappe übernehmen.
	 *
	 * @return bool Fertig?
	 */
	public static function step(): bool {
		$run = self::run();
		if ( ! $run ) {
			return true;
		}
		$source = self::sources()[ $run['source'] ];
		if ( ! $source->available() ) {
			self::finish( true );
			return true;
		}
		if ( function_exists( 'set_time_limit' ) ) {
			@set_time_limit( 120 ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- Auf manchen Servern gesperrt.
		}
		$start = microtime( true );
		$day   = $run['next'];
		while ( $day <= $run['to'] && ( microtime( true ) - $start ) < self::BUDGET ) {
			if ( ! Db::has_day( $day ) ) {
				$data = $source->day( $day );
				if ( $data && Db::import_day( $day, $data ) ) {
					++$run['days'];
					$run['views'] += $data['views'];
					$run['first']  = '' === $run['first'] ? $day : $run['first'];
					$run['last']   = $day;
				}
			}
			$day = self::shift( $day, 1 );
		}
		$run['next'] = $day;
		update_option( self::RUN_OPTION, $run, false );
		if ( $day > $run['to'] ) {
			self::finish( false );
			return true;
		}
		return false;
	}

	/**
	 * Übernahme abschließen (oder abbrechen) und merken.
	 *
	 * @param bool $cancelled Abgebrochen?
	 */
	private static function finish( bool $cancelled ): void {
		$run = self::run();
		delete_option( self::RUN_OPTION );
		if ( ! $run ) {
			return;
		}
		$label = self::sources()[ $run['source'] ]::label();
		if ( $run['days'] > 0 ) {
			$state            = self::state();
			$state['items'][] = array(
				'source' => $run['source'],
				'label'  => $label,
				'from'   => $run['first'],
				'to'     => $run['last'],
				'days'   => $run['days'],
				'views'  => $run['views'],
				'at'     => time(),
			);
			update_option( self::OPTION, $state, false );
		}
		if ( 0 === $run['days'] ) {
			$text = $cancelled
				? __( 'Übernahme abgebrochen. Es wurden keine Tage übernommen.', 'mediabees-all-in-one' )
				/* translators: %s: Plugin-Name */
				: sprintf( __( 'Aus %s gab es keine neuen Tage zu übernehmen.', 'mediabees-all-in-one' ), $label );
		} else {
			$text = sprintf(
				$cancelled
					/* translators: 1: Anzahl Tage, 2: Plugin, 3: von, 4: bis, 5: Aufrufe */
					? _n( 'Übernahme abgebrochen. Bis dahin übernommen: %1$s Tag aus %2$s (%3$s bis %4$s, %5$s Aufrufe).', 'Übernahme abgebrochen. Bis dahin übernommen: %1$s Tage aus %2$s (%3$s bis %4$s, %5$s Aufrufe).', $run['days'], 'mediabees-all-in-one' )
					/* translators: 1: Anzahl Tage, 2: Plugin, 3: von, 4: bis, 5: Aufrufe */
					: _n( 'Fertig: %1$s Tag aus %2$s übernommen (%3$s bis %4$s, %5$s Aufrufe).', 'Fertig: %1$s Tage aus %2$s übernommen (%3$s bis %4$s, %5$s Aufrufe).', $run['days'], 'mediabees-all-in-one' ),
				number_format_i18n( $run['days'] ),
				$label,
				Report::format_day( $run['first'] ),
				Report::format_day( $run['last'] ),
				number_format_i18n( $run['views'] )
			);
		}
		self::message( $text, $cancelled ? 'info' : 'success' );
	}

	/**
	 * Meldung für den nächsten Seitenaufruf.
	 *
	 * @param string $text Text.
	 * @param string $type success, info oder error.
	 */
	private static function message( string $text, string $type ): void {
		if ( ! function_exists( 'add_settings_error' ) ) {
			require_once ABSPATH . 'wp-admin/includes/template.php';
		}
		add_settings_error( 'mbaio_stats', 'mbaio_stats_import', esc_html( $text ), $type );
		set_transient( 'settings_errors', get_settings_errors(), 30 );
	}

	/* ---------------------------------------------------------------------
	 * Ausgabe
	 * ------------------------------------------------------------------- */

	/**
	 * Übernommene Quellen, die einen Zeitraum berühren.
	 *
	 * @param string $from Erster Tag.
	 * @param string $to   Letzter Tag.
	 * @return array{labels:string[], to:string}|null
	 */
	public static function overlap( string $from, string $to ): ?array {
		$labels = array();
		$last   = '';
		foreach ( self::state()['items'] as $item ) {
			$last = max( $last, $item['to'] );
			if ( $item['from'] <= $to && $item['to'] >= $from ) {
				$labels[ $item['label'] ] = $item['label'];
			}
		}
		return $labels ? array(
			'labels' => array_values( $labels ),
			'to'     => $last,
		) : null;
	}

	/**
	 * Hinweis in der Statistik, wenn der Zeitraum übernommene Zahlen enthält.
	 *
	 * @param string $from Erster Tag.
	 * @param string $to   Letzter Tag.
	 */
	public static function render_notice( string $from, string $to ): void {
		$hit = self::overlap( $from, $to );
		if ( ! $hit ) {
			return;
		}
		Admin_Ui::notice(
			'info',
			sprintf(
				/* translators: 1: Plugin-Namen, 2: Datum */
				__( 'Dieser Zeitraum enthält Zahlen, die aus %1$s übernommen wurden (bis %2$s). Andere Statistik-Plugins zählen etwas anders – diese Werte sind nur ungefähr vergleichbar.', 'mediabees-all-in-one' ),
				self::join( $hit['labels'] ),
				Report::format_day( $hit['to'] )
			)
		);
	}

	/**
	 * Aufzählung „A, B und C“ (unabhängig vom Sprachpaket).
	 *
	 * @param string[] $items Einträge.
	 */
	private static function join( array $items ): string {
		$last = array_pop( $items );
		return $items ? implode( ', ', $items ) . ' ' . __( 'und', 'mediabees-all-in-one' ) . ' ' . $last : (string) $last;
	}

	/**
	 * Formular-Knopf.
	 *
	 * @param string               $op     Vorgang.
	 * @param string               $label  Beschriftung.
	 * @param string               $class  Klassen.
	 * @param array<string, string> $fields Felder.
	 * @param string               $id     ID des Formulars.
	 */
	private static function button( string $op, string $label, string $class, array $fields = array(), string $id = '' ): void {
		?>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>"<?php echo '' !== $id ? ' id="' . esc_attr( $id ) . '"' : ''; ?>>
			<input type="hidden" name="action" value="<?php echo esc_attr( self::ACTION ); ?>" />
			<input type="hidden" name="op" value="<?php echo esc_attr( $op ); ?>" />
			<?php foreach ( $fields as $name => $value ) : ?>
				<input type="hidden" name="<?php echo esc_attr( $name ); ?>" value="<?php echo esc_attr( $value ); ?>" />
			<?php endforeach; ?>
			<?php wp_nonce_field( self::ACTION ); ?>
			<button type="submit" class="button <?php echo esc_attr( $class ); ?>"><?php echo esc_html( $label ); ?></button>
		</form>
		<?php
	}

	/**
	 * Karte „Daten aus anderen Statistik-Plugins“ (nur MediaBees; nur wenn es etwas zu zeigen gibt).
	 */
	public static function render_card(): void {
		if ( ! current_user_can( Admin_Dashboard::CAPABILITY ) ) {
			return;
		}
		$run      = self::run();
		$detected = self::detected();
		$items    = self::state()['items'];
		if ( ! $run && ! $detected && ! $items ) {
			return;
		}
		Admin_Ui::card_start(
			'mbaio-st-import',
			__( 'Daten aus anderen Statistik-Plugins', 'mediabees-all-in-one' ),
			sprintf(
				/* translators: %s: Datum */
				__( 'Zahlen aus WP Statistics, Burst Statistics oder Independent Analytics übernehmen – auch wenn das Plugin schon gelöscht ist, seine Tabellen aber noch da sind. Übernommen werden nur Tage vor dem Start der eigenen Zählung (%s) und höchstens 25 Monate zurück. Das andere Plugin und seine Daten bleiben unverändert.', 'mediabees-all-in-one' ),
				Report::format_day( self::own_from() )
			)
		);

		if ( $run ) {
			$total = self::span( $run['from'], $run['to'] );
			$done  = min( $total, max( 0, self::span( $run['from'], $run['next'] ) - 1 ) );
			$pct   = $total > 0 ? (int) floor( $done / $total * 100 ) : 0;
			$auto  = isset( $_GET['mbaio_import'] ) && 'next' === sanitize_key( wp_unslash( $_GET['mbaio_import'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Nur Anzeige.
			$label = self::sources()[ $run['source'] ]::label();
			?>
			<div class="mbaio-st-import-run" role="status">
				<p>
					<strong>
						<?php
						/* translators: 1: Plugin, 2: Prozent */
						echo esc_html( sprintf( __( 'Übernahme aus %1$s läuft: %2$s %%', 'mediabees-all-in-one' ), $label, $pct ) );
						?>
					</strong>
					<br />
					<?php
					/* translators: 1: Tage, 2: von, 3: bis */
					echo esc_html( sprintf( __( 'Bisher %1$s Tage übernommen. Zeitraum %2$s bis %3$s.', 'mediabees-all-in-one' ), number_format_i18n( $run['days'] ), Report::format_day( $run['from'] ), Report::format_day( $run['to'] ) ) );
					?>
				</p>
				<progress class="mbaio-st-import-bar" max="100" value="<?php echo esc_attr( (string) $pct ); ?>"><?php echo esc_html( $pct . ' %' ); ?></progress>
				<p class="mbaio-card__desc">
					<?php
					echo esc_html(
						$auto
							? __( 'Die Übernahme läuft in Etappen weiter. Bitte diese Seite geöffnet lassen.', 'mediabees-all-in-one' )
							: __( 'Die Übernahme ist pausiert. Mit „Fortsetzen“ geht es an derselben Stelle weiter.', 'mediabees-all-in-one' )
					);
					?>
				</p>
				<div class="mbaio-st-export">
					<?php
					self::button( 'continue', __( 'Fortsetzen', 'mediabees-all-in-one' ), 'mbaio-button-ghost', array(), 'mbaio-st-import-next' );
					self::button( 'cancel', __( 'Abbrechen', 'mediabees-all-in-one' ), 'mbaio-button-ghost mbaio-button-ghost--danger' );
					?>
				</div>
				<?php if ( $auto ) : ?>
					<script>setTimeout(function(){var f=document.getElementById('mbaio-st-import-next');if(f){f.submit();}},400);</script>
				<?php endif; ?>
			</div>
			<?php
		} else {
			foreach ( $detected as $id => $source ) {
				$plan = self::plan( $source );
				?>
				<div class="mbaio-st-import-src">
					<h3 class="mbaio-st-sub"><?php echo esc_html( $source::label() ); ?></h3>
					<?php if ( '' !== $plan['first'] ) : ?>
						<p class="mbaio-card__desc">
							<?php
							/* translators: 1: von, 2: bis */
							echo esc_html( sprintf( __( 'Daten vom %1$s bis %2$s gefunden.', 'mediabees-all-in-one' ), Report::format_day( $plan['first'] ), Report::format_day( $plan['last'] ) ) );
							?>
						</p>
					<?php endif; ?>
					<?php if ( '' !== $plan['reason'] ) : ?>
						<p class="mbaio-card__desc"><?php echo esc_html( $plan['reason'] ); ?></p>
					<?php else : ?>
						<p class="mbaio-card__desc">
							<?php
							/* translators: 1: von, 2: bis, 3: Tage, 4: Aufrufe */
							echo esc_html( sprintf( __( 'Übernehmbar: %1$s bis %2$s – %3$s fehlende Tage, etwa %4$s Aufrufe.', 'mediabees-all-in-one' ), Report::format_day( $plan['from'] ), Report::format_day( $plan['to'] ), number_format_i18n( $plan['missing'] ), number_format_i18n( $plan['views'] ) ) );
							?>
						</p>
						<div class="mbaio-st-export">
							<?php
							/* translators: %s: Plugin-Name */
							self::button( 'start', sprintf( __( 'Aus %s übernehmen', 'mediabees-all-in-one' ), $source::label() ), 'mbaio-button-ghost', array( 'source' => $id ) );
							?>
						</div>
					<?php endif; ?>
				</div>
				<?php
			}
		}

		if ( $items ) {
			echo '<h3 class="mbaio-st-sub">' . esc_html__( 'Bereits übernommen', 'mediabees-all-in-one' ) . '</h3><ul class="mbaio-st-import-done">';
			foreach ( $items as $item ) {
				echo '<li>' . esc_html(
					sprintf(
						/* translators: 1: Plugin, 2: von, 3: bis, 4: Tage, 5: Aufrufe, 6: Datum der Übernahme */
						__( '%1$s: %2$s bis %3$s – %4$s Tage, %5$s Aufrufe (übernommen am %6$s)', 'mediabees-all-in-one' ),
						$item['label'],
						Report::format_day( $item['from'] ),
						Report::format_day( $item['to'] ),
						number_format_i18n( $item['days'] ),
						number_format_i18n( $item['views'] ),
						wp_date( 'd.m.Y', $item['at'] )
					)
				) . '</li>';
			}
			echo '</ul>';
			echo '<p class="mbaio-card__desc">' . esc_html__( 'Übernommene Zahlen werden wie die eigenen nach 25 Monaten gelöscht. „Alle Statistikdaten löschen“ entfernt sie ebenfalls.', 'mediabees-all-in-one' ) . '</p>';
		}
		Admin_Ui::card_end();
	}
}
