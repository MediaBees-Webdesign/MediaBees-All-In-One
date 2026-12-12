<?php
/**
 * Einstellungsseite des Moduls „Smooth Scroll“.
 *
 * @package MediaBees\AIO
 */

namespace MediaBees\AIO\Modules\Smooth_Scroll;

use MediaBees\AIO\Admin_Dashboard;
use MediaBees\AIO\Admin_Ui;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Smooth-Scroll-Einstellungen.
 */
final class Settings_Page {

	/**
	 * Seiten-Slug.
	 */
	public const SLUG = 'mbaio-smooth-scroll';

	/**
	 * Gruppe für die Settings API.
	 */
	private const GROUP = 'mbaio_smooth_scroll_group';

	/**
	 * Hooks registrieren.
	 */
	public function register(): void {
		add_action( 'admin_menu', array( $this, 'add_page' ), 20 );
		add_action( 'admin_init', array( $this, 'register_setting' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue' ) );
	}

	/**
	 * Unterseite (unsichtbar im Menü).
	 */
	public function add_page(): void {
		add_submenu_page(
			Admin_Dashboard::HIDDEN_PARENT,
			__( 'Smooth Scroll – MB All-In-One', 'mediabees-all-in-one' ),
			__( 'Smooth Scroll', 'mediabees-all-in-one' ),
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
			Smooth_Scroll_Module::SETTINGS_OPTION,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( Smooth_Scroll_Module::class, 'sanitize_settings' ),
				'show_in_rest'      => false,
			)
		);
	}

	/**
	 * Skript zum Ein-/Ausblenden der passenden Felder.
	 */
	public function enqueue(): void {
		$page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Nur Lesen.
		if ( self::SLUG !== $page ) {
			return;
		}
		wp_enqueue_script( 'mbaio-smooth-scroll-admin', MBAIO_URL . 'modules/smooth-scroll/assets/smooth-scroll-admin.js', array(), MBAIO_VERSION, true );
	}

	/**
	 * Zahl für die Anzeige (deutsches Komma, ohne überflüssige Nullen).
	 *
	 * @param float $value Zahl.
	 */
	private static function display_number( float $value ): string {
		return str_replace( '.', ',', rtrim( rtrim( number_format( $value, 3, '.', '' ), '0' ), '.' ) );
	}

	/**
	 * Zeile mit Zahlenfeld.
	 *
	 * @param array<string, mixed> $args id, key, label, description, value, unit, step.
	 */
	private static function number_row( array $args ): void {
		$key     = (string) $args['key'];
		$limit   = Smooth_Scroll_Module::LIMITS[ $key ];
		$id      = (string) $args['id'];
		$desc_id = $id . '-desc';
		?>
		<div class="mbaio-setting" <?php echo isset( $args['group'] ) ? 'data-mbaio-mode="' . esc_attr( (string) $args['group'] ) . '"' : ''; ?>>
			<div class="mbaio-setting__text">
				<label class="mbaio-setting__label" for="<?php echo esc_attr( $id ); ?>"><?php echo esc_html( (string) $args['label'] ); ?></label>
				<p class="mbaio-setting__desc" id="<?php echo esc_attr( $desc_id ); ?>">
					<?php
					echo esc_html( (string) $args['description'] ) . ' ';
					/* translators: 1: Minimum, 2: Maximum, 3: Standardwert */
					echo esc_html( sprintf( __( '(%1$s bis %2$s, Standard: %3$s)', 'mediabees-all-in-one' ), self::display_number( $limit[0] ), self::display_number( $limit[1] ), self::display_number( $limit[2] ) ) );
					?>
				</p>
			</div>
			<span class="mbaio-number">
				<input type="number" id="<?php echo esc_attr( $id ); ?>" name="<?php echo esc_attr( Smooth_Scroll_Module::SETTINGS_OPTION . '[' . $key . ']' ); ?>" value="<?php echo esc_attr( (string) $args['value'] ); ?>" min="<?php echo esc_attr( (string) $limit[0] ); ?>" max="<?php echo esc_attr( (string) $limit[1] ); ?>" step="<?php echo esc_attr( (string) ( $args['step'] ?? '0.01' ) ); ?>" inputmode="decimal" required aria-describedby="<?php echo esc_attr( $desc_id ); ?>" />
				<?php if ( ! empty( $args['unit'] ) ) : ?>
					<span aria-hidden="true"><?php echo esc_html( (string) $args['unit'] ); ?></span>
				<?php endif; ?>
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

		$settings = Smooth_Scroll_Module::settings();
		$option   = Smooth_Scroll_Module::SETTINGS_OPTION;
		$new_tab  = __( '(öffnet in neuem Tab)', 'mediabees-all-in-one' );

		Admin_Ui::page_start(
			__( 'Smooth Scroll', 'mediabees-all-in-one' ),
			__( 'Ersetzt das ruckartige Standard-Scrollen durch eine weiche Bewegung – mit Mausrad, Touchpad und Tastatur. Auf Smartphones und Tablets bleibt das gewohnte Wischen.', 'mediabees-all-in-one' )
		);
		?>
		<?php Admin_Ui::form_open(); ?>
			<?php settings_fields( self::GROUP ); ?>

			<?php Admin_Ui::card_start( 'mbaio-ss-library', __( 'Scroll-Bibliothek', 'mediabees-all-in-one' ) ); ?>
				<div class="mbaio-setting">
					<div class="mbaio-setting__text">
						<label class="mbaio-setting__label" for="mbaio-ss-library-select"><?php esc_html_e( 'JS-Bibliothek', 'mediabees-all-in-one' ); ?></label>
						<p class="mbaio-setting__desc" id="mbaio-ss-library-desc">
							<?php
							/* translators: %s: Versionsnummer */
							echo esc_html( sprintf( __( 'Lenis %s wird mit dem Plugin ausgeliefert und von deinem Server geladen – keine Verbindung zu fremden Servern.', 'mediabees-all-in-one' ), Smooth_Scroll_Module::LENIS_VERSION ) );
							?>
							<a class="mbaio-link" href="https://github.com/darkroomengineering/lenis#instance-settings" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Mehr zu den Einstellungen auf GitHub', 'mediabees-all-in-one' ); ?><span class="screen-reader-text"> <?php echo esc_html( $new_tab ); ?></span><span class="dashicons dashicons-external" aria-hidden="true"></span></a>
						</p>
					</div>
					<select id="mbaio-ss-library-select" name="<?php echo esc_attr( $option ); ?>[library]" aria-describedby="mbaio-ss-library-desc">
						<option value="lenis" selected><?php esc_html_e( 'Lenis von darkroom.engineering', 'mediabees-all-in-one' ); ?></option>
					</select>
				</div>
			<?php Admin_Ui::card_end(); ?>

			<?php Admin_Ui::card_start( 'mbaio-ss-motion', __( 'Bewegung', 'mediabees-all-in-one' ) ); ?>
				<fieldset class="mbaio-field" id="mbaio-ss-mode">
					<legend class="mbaio-setting__label"><?php esc_html_e( 'Art der Bewegung', 'mediabees-all-in-one' ); ?></legend>
					<p class="mbaio-setting__desc"><?php esc_html_e( 'Lenis nutzt entweder ein weiches Nachlaufen (lerp) oder eine feste Dauer mit Easing-Kurve – beides gleichzeitig geht nicht.', 'mediabees-all-in-one' ); ?></p>
					<div class="mbaio-choices">
						<span class="mbaio-choice">
							<input type="radio" id="mbaio-ss-mode-lerp" name="<?php echo esc_attr( $option ); ?>[mode]" value="lerp" <?php checked( 'lerp', $settings['mode'] ); ?> />
							<label for="mbaio-ss-mode-lerp"><?php esc_html_e( 'Weich nachlaufend (lerp)', 'mediabees-all-in-one' ); ?></label>
						</span>
						<span class="mbaio-choice">
							<input type="radio" id="mbaio-ss-mode-duration" name="<?php echo esc_attr( $option ); ?>[mode]" value="duration" <?php checked( 'duration', $settings['mode'] ); ?> />
							<label for="mbaio-ss-mode-duration"><?php esc_html_e( 'Feste Dauer mit Easing', 'mediabees-all-in-one' ); ?></label>
						</span>
					</div>
				</fieldset>
				<?php
				self::number_row(
					array(
						'id'          => 'mbaio-ss-lerp',
						'key'         => 'lerp',
						'group'       => 'lerp',
						'label'       => __( 'lerp', 'mediabees-all-in-one' ),
						'description' => __( 'Stärke des Nachlaufens. Kleiner = weicher und länger, größer = direkter.', 'mediabees-all-in-one' ),
						'value'       => $settings['lerp'],
					)
				);
				self::number_row(
					array(
						'id'          => 'mbaio-ss-duration',
						'key'         => 'duration',
						'group'       => 'duration',
						'label'       => __( 'duration', 'mediabees-all-in-one' ),
						'description' => __( 'Dauer der Scroll-Animation in Sekunden.', 'mediabees-all-in-one' ),
						'value'       => $settings['duration'],
						'unit'        => __( 's', 'mediabees-all-in-one' ),
						'step'        => '0.1',
					)
				);
				?>
				<div class="mbaio-setting" data-mbaio-mode="duration">
					<div class="mbaio-setting__text">
						<label class="mbaio-setting__label" for="mbaio-ss-easing"><?php esc_html_e( 'easing', 'mediabees-all-in-one' ); ?></label>
						<p class="mbaio-setting__desc" id="mbaio-ss-easing-desc">
							<?php esc_html_e( 'Verlauf der Bewegung. Standard: easeOutExpo.', 'mediabees-all-in-one' ); ?>
							<a class="mbaio-link" href="https://easings.net/de" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Kurven auf easings.net ansehen', 'mediabees-all-in-one' ); ?><span class="screen-reader-text"> <?php echo esc_html( $new_tab ); ?></span><span class="dashicons dashicons-external" aria-hidden="true"></span></a>
						</p>
					</div>
					<select id="mbaio-ss-easing" name="<?php echo esc_attr( $option ); ?>[easing]" aria-describedby="mbaio-ss-easing-desc">
						<?php foreach ( Smooth_Scroll_Module::easings() as $key => $label ) : ?>
							<option value="<?php echo esc_attr( $key ); ?>" <?php selected( $settings['easing'], $key ); ?>><?php echo esc_html( $label ); ?></option>
						<?php endforeach; ?>
					</select>
				</div>
				<?php
				self::number_row(
					array(
						'id'          => 'mbaio-ss-wheel',
						'key'         => 'wheel_multiplier',
						'label'       => __( 'wheelMultiplier', 'mediabees-all-in-one' ),
						'description' => __( 'Wie weit ein Dreh am Mausrad bzw. eine Touchpad-Geste scrollt.', 'mediabees-all-in-one' ),
						'value'       => $settings['wheel_multiplier'],
						'step'        => '0.1',
					)
				);
				?>
			<?php Admin_Ui::card_end(); ?>

			<?php Admin_Ui::card_start( 'mbaio-ss-input', __( 'Bedienung', 'mediabees-all-in-one' ) ); ?>
				<?php
				Admin_Ui::toggle(
					array(
						'id'          => 'mbaio-ss-keyboard',
						'name'        => $option . '[keyboard]',
						'label'       => __( 'Tastatur weich scrollen', 'mediabees-all-in-one' ),
						'description' => __( 'Pfeiltasten, Bild auf/ab, Leertaste sowie Pos1/Ende scrollen ebenfalls weich. In Eingabefeldern, Menüs und Slidern behalten die Tasten ihre normale Funktion.', 'mediabees-all-in-one' ),
						'checked'     => $settings['keyboard'],
					)
				);
				Admin_Ui::toggle(
					array(
						'id'          => 'mbaio-ss-anchors',
						'name'        => $option . '[anchors]',
						'label'       => __( 'Ankerlinks weich scrollen', 'mediabees-all-in-one' ),
						'description' => __( 'Links auf Abschnitte derselben Seite (z. B. #kontakt) scrollen weich zum Ziel. Übernimmt Elementor einen Anker selbst, bleibt es bei Elementor.', 'mediabees-all-in-one' ),
						'checked'     => $settings['anchors'],
					)
				);
				?>
			<?php Admin_Ui::card_end(); ?>

			<?php Admin_Ui::card_start( 'mbaio-ss-exclude', __( 'Ausnahmen', 'mediabees-all-in-one' ) ); ?>
				<div class="mbaio-field">
					<label class="mbaio-setting__label" for="mbaio-ss-exclude-ids"><?php esc_html_e( 'Auf diesen Seiten ausschalten', 'mediabees-all-in-one' ); ?></label>
					<p class="mbaio-setting__desc" id="mbaio-ss-exclude-desc"><?php esc_html_e( 'IDs von Seiten oder Beiträgen, durch Komma getrennt, z. B. 12, 345. Die ID steht beim Bearbeiten in der Adresszeile (post=…).', 'mediabees-all-in-one' ); ?></p>
					<input type="text" id="mbaio-ss-exclude-ids" class="mbaio-input-wide" name="<?php echo esc_attr( $option ); ?>[exclude_ids]" value="<?php echo esc_attr( implode( ', ', $settings['exclude_ids'] ) ); ?>" inputmode="numeric" autocomplete="off" aria-describedby="mbaio-ss-exclude-desc" placeholder="12, 345" />
				</div>
				<?php Admin_Ui::notice( 'info', __( 'Einzelne Bereiche mit eigenem Scrollen (z. B. eine Liste in einem Popup) lassen sich mit der CSS-Klasse „mbaio-no-smooth-scroll“ oder dem Attribut „data-lenis-prevent“ ausnehmen. Elementor-Popups, Lightboxen und Karten sind automatisch ausgenommen. Wer im Betriebssystem „Bewegung reduzieren“ eingestellt hat, bekommt immer das normale Scrollen.', 'mediabees-all-in-one' ) ); ?>
			<?php Admin_Ui::card_end(); ?>
		</form>
		<?php
		Admin_Ui::page_end();
	}
}
