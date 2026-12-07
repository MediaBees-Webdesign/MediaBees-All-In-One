<?php
/**
 * Einstellungsseite des Moduls „Stammdateien“.
 *
 * @package MediaBees\AIO
 */

namespace MediaBees\AIO\Modules\Root_Files;

use MediaBees\AIO\Admin_Dashboard;
use MediaBees\AIO\Admin_Ui;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Stammdateien-Einstellungen.
 */
final class Settings_Page {

	/**
	 * Seiten-Slug.
	 */
	public const SLUG = 'mbaio-root-files';

	/**
	 * Gruppe für die Settings API.
	 */
	private const GROUP = 'mbaio_root_files_group';

	/**
	 * Hooks registrieren.
	 */
	public function register(): void {
		add_action( 'admin_menu', array( $this, 'add_page' ), 20 );
		add_action( 'admin_init', array( $this, 'register_setting' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue' ), 20 );
	}

	/**
	 * Unterseite (unsichtbar im Menü).
	 */
	public function add_page(): void {
		add_submenu_page(
			Admin_Dashboard::HIDDEN_PARENT,
			__( 'Stammdateien – MB All-In-One', 'mediabees-all-in-one' ),
			__( 'Stammdateien', 'mediabees-all-in-one' ),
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
			Root_Files_Module::SETTINGS_OPTION,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( Root_Files_Module::class, 'sanitize_settings' ),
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
		wp_enqueue_script( 'mbaio-root-files-admin', MBAIO_URL . 'modules/root-files/assets/root-files-admin.js', array(), MBAIO_VERSION, true );
		wp_add_inline_style(
			'mbaio-admin',
			'.mbaio-wrap .mbaio-code-editor{width:100%;max-width:none;min-height:16rem;padding:12px 14px;font-family:Consolas,Monaco,monospace;font-size:13px;line-height:1.6;tab-size:4;white-space:pre;resize:vertical}'
			. '.mbaio-rf-tools{display:flex;flex-wrap:wrap;gap:10px 16px;align-items:center;margin:12px 0 4px}'
			. '.mbaio-rf-notes{margin:14px 0 0;padding:0;list-style:none}'
			. '.mbaio-rf-notes li{display:flex;gap:8px;margin:0 0 6px;color:var(--mbaio-text)}'
			. '.mbaio-rf-notes .mbaio-badge{flex:none}'
			. '.mbaio-badge--info{color:var(--mbaio-info)}'
			. '.mbaio-badge--warning{color:var(--mbaio-accent)}'
			. '.mbaio-badge--danger{color:var(--mbaio-danger)}'
			. '.mbaio-rf-presets{display:flex;flex-direction:column;gap:12px;clear:both;padding-top:6px}'
			. '.mbaio-rf-presets .mbaio-choice{align-items:flex-start}'
			. '.mbaio-rf-presets .mbaio-choice input{margin-top:3px}'
			. '.mbaio-rf-presets label strong{display:block;color:var(--mbaio-ink)}'
			. '.mbaio-rf-presets label .mbaio-setting__desc{display:block;margin:2px 0 0}'
			. '.mbaio-wrap .mbaio-rf-view{max-height:24rem;overflow:auto;white-space:pre;margin:8px 0 0}'
			. '.mbaio-rf-appended{margin-top:14px}.mbaio-wrap .mbaio-rf-appended .mbaio-rf-view{opacity:.75;border-style:dashed}'
			. '.mbaio-wrap [hidden]{display:none!important}'
		);
	}

	/**
	 * Seite ausgeben.
	 */
	public function render(): void {
		if ( ! current_user_can( Admin_Dashboard::CAPABILITY ) ) {
			wp_die( esc_html__( 'Du hast keine Berechtigung für diese Seite.', 'mediabees-all-in-one' ), 403 );
		}

		$s         = Root_Files_Module::settings();
		$o         = Root_Files_Module::SETTINGS_OPTION;
		$physical  = Root_Files_Module::physical_robots();
		$url       = home_url( '/robots.txt' );
		$home_path = (string) wp_parse_url( home_url( '/' ), PHP_URL_PATH );
		$new_tab   = __( '(öffnet in neuem Tab)', 'mediabees-all-in-one' );
		$current   = null === $physical ? Root_Files_Module::delivered_robots()['content'] : '';

		Admin_Ui::page_start(
			__( 'Stammdateien', 'mediabees-all-in-one' ),
			__( 'Dateien, die direkt unter deiner Domain liegen müssen – bearbeitet im Backend, ohne FTP. WordPress liefert sie aus, auf dem Server wird keine Datei angelegt oder verändert.', 'mediabees-all-in-one' )
		);

		if ( '/' !== $home_path && '' !== $home_path ) {
			Admin_Ui::notice( 'warning', __( 'WordPress ist in einem Unterordner installiert. Suchmaschinen lesen die robots.txt nur direkt unter der Domain – dort kann WordPress sie nicht ausliefern.', 'mediabees-all-in-one' ) );
		}
		if ( '' === (string) get_option( 'permalink_structure' ) ) {
			Admin_Ui::notice( 'warning', __( 'Unter Einstellungen → Permalinks ist „Einfach“ gewählt. Damit WordPress /robots.txt beantworten kann, bitte eine andere Struktur wählen (z. B. „Beitragsname“).', 'mediabees-all-in-one' ) );
		}
		if ( ! get_option( 'blog_public' ) ) {
			Admin_Ui::notice( 'info', __( 'Unter Einstellungen → Lesen ist „Suchmaschinen davon abhalten …“ aktiv. WordPress setzt dann zusätzlich „noindex“ auf alle Seiten – unabhängig von der robots.txt.', 'mediabees-all-in-one' ) );
		}
		?>
		<?php Admin_Ui::form_open(); ?>
			<?php settings_fields( self::GROUP ); ?>

			<?php Admin_Ui::card_start( 'mbaio-rf-robots', __( 'robots.txt', 'mediabees-all-in-one' ), __( 'Sagt Suchmaschinen-Crawlern, welche Bereiche sie nicht abrufen sollen, und nennt die Sitemap. Ist die eigene robots.txt aus, gilt die von WordPress erzeugte.', 'mediabees-all-in-one' ) ); ?>

				<?php if ( null !== $physical ) : ?>
					<?php Admin_Ui::notice( 'warning', __( 'Auf dem Server liegt bereits eine echte robots.txt. Der Webserver liefert diese aus – die hier gepflegte kommt erst zum Zug, wenn die Datei per FTP oder im Hosting-Bereich gelöscht wird. Tipp: Inhalt unten übernehmen, speichern, dann die Datei löschen.', 'mediabees-all-in-one' ) ); ?>
					<details class="mbaio-details" open>
						<summary><?php esc_html_e( 'Inhalt der vorhandenen Datei', 'mediabees-all-in-one' ); ?></summary>
						<pre class="mbaio-code" id="mbaio-rf-physical"><?php echo esc_html( $physical ); ?></pre>
						<p><button type="button" class="button mbaio-button-ghost" id="mbaio-rf-adopt" data-confirm="<?php esc_attr_e( 'Den aktuellen Inhalt durch den Inhalt der vorhandenen Datei ersetzen?', 'mediabees-all-in-one' ); ?>" hidden><?php esc_html_e( 'In das Feld übernehmen', 'mediabees-all-in-one' ); ?></button></p>
					</details>
				<?php endif; ?>

				<?php
				Admin_Ui::toggle(
					array(
						'id'          => 'mbaio-rf-robots-enabled',
						'name'        => $o . '[robots_enabled]',
						'label'       => __( 'Eigene robots.txt ausliefern', 'mediabees-all-in-one' ),
						'description' => __( 'Ersetzt die von WordPress (oder einem SEO-Plugin) erzeugte robots.txt durch den Inhalt unten.', 'mediabees-all-in-one' ),
						'checked'     => $s['robots_enabled'],
					)
				);
				?>
				<div class="mbaio-field" id="mbaio-rf-editor"<?php echo $s['robots_enabled'] ? '' : ' hidden'; ?>>
					<label class="mbaio-setting__label" for="mbaio-rf-robots-content"><?php esc_html_e( 'Inhalt der robots.txt', 'mediabees-all-in-one' ); ?></label>
					<p class="mbaio-setting__desc" id="mbaio-rf-robots-desc"><?php esc_html_e( 'Eine Anweisung pro Zeile, z. B. „User-agent: *“, „Disallow: /intern/“, „Sitemap: https://…“. Kommentare beginnen mit #. Höchstens 64 KB.', 'mediabees-all-in-one' ); ?></p>
					<textarea id="mbaio-rf-robots-content" class="mbaio-textarea mbaio-code-editor" name="<?php echo esc_attr( $o ); ?>[robots_content]" rows="14" spellcheck="false" autocapitalize="off" autocomplete="off" wrap="off" aria-describedby="mbaio-rf-robots-desc"><?php echo esc_textarea( $s['robots_content'] ); ?></textarea>
					<div class="mbaio-rf-tools">
						<button type="button" class="button mbaio-button-ghost" id="mbaio-rf-template" data-template="<?php echo esc_attr( Root_Files_Module::template() ); ?>" data-confirm="<?php esc_attr_e( 'Den aktuellen Inhalt durch die Vorlage ersetzen?', 'mediabees-all-in-one' ); ?>" hidden><?php esc_html_e( 'Vorlage einfügen', 'mediabees-all-in-one' ); ?></button>
					</div>
					<?php if ( $s['ai_enabled'] ) : ?>
						<div class="mbaio-rf-appended">
							<p class="mbaio-setting__desc"><?php esc_html_e( 'Wird automatisch angehängt (KI-Crawler). Zusätzlich bekommt jede Gruppe oben ein „Content-Signal“, falls sie noch keins hat.', 'mediabees-all-in-one' ); ?></p>
							<pre class="mbaio-code mbaio-rf-view" id="mbaio-rf-appended"><?php echo esc_html( Ai_Rules::block( $s['robots_content'], $s['ai_preset'] ) ); ?></pre>
						</div>
					<?php endif; ?>
				</div>

				<?php if ( null === $physical ) : ?>
					<div class="mbaio-field" id="mbaio-rf-current"<?php echo $s['robots_enabled'] ? ' hidden' : ''; ?>>
						<p class="mbaio-setting__label"><?php esc_html_e( 'Aktuelle robots.txt', 'mediabees-all-in-one' ); ?></p>
						<p class="mbaio-setting__desc"><?php echo esc_html( $s['ai_enabled'] ? __( 'So liefert WordPress sie aus – inklusive der KI-Regeln.', 'mediabees-all-in-one' ) : __( 'So liefert WordPress sie aus.', 'mediabees-all-in-one' ) ); ?></p>
						<pre class="mbaio-code mbaio-rf-view" id="mbaio-rf-current-text"><?php echo esc_html( $current ); ?></pre>
					</div>
				<?php endif; ?>
				<p class="mbaio-rf-tools">
					<a class="mbaio-link" href="<?php echo esc_url( $url ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Ausgelieferte robots.txt ansehen', 'mediabees-all-in-one' ); ?><span class="screen-reader-text"> <?php echo esc_html( $new_tab ); ?></span><span class="dashicons dashicons-external" aria-hidden="true"></span></a>
				</p>

				<?php
				$notes = Root_Files_Module::check( $s['robots_content'] );
				if ( $s['robots_enabled'] && '' === trim( $s['robots_content'] ) ) {
					Admin_Ui::notice( 'info', __( 'Das Feld ist leer – solange gilt weiter die robots.txt von WordPress.', 'mediabees-all-in-one' ) );
				}
				if ( $notes ) :
					$labels = array(
						'info'    => __( 'Hinweis', 'mediabees-all-in-one' ),
						'warning' => __( 'Prüfen', 'mediabees-all-in-one' ),
						'danger'  => __( 'Achtung', 'mediabees-all-in-one' ),
					);
					?>
					<h3 class="mbaio-setting__label"><?php esc_html_e( 'Prüfung des gespeicherten Inhalts', 'mediabees-all-in-one' ); ?></h3>
					<ul class="mbaio-rf-notes">
						<?php foreach ( $notes as $note ) : ?>
							<li>
								<span class="mbaio-badge mbaio-badge--<?php echo esc_attr( $note['level'] ); ?>"><?php echo esc_html( $labels[ $note['level'] ] ); ?></span>
								<span>
									<?php
									if ( $note['line'] > 0 ) {
										/* translators: %d: Zeilennummer */
										echo esc_html( sprintf( __( 'Zeile %d:', 'mediabees-all-in-one' ), $note['line'] ) ) . ' ';
									}
									echo esc_html( $note['text'] );
									?>
								</span>
							</li>
						<?php endforeach; ?>
					</ul>
				<?php endif; ?>
			<?php Admin_Ui::card_end(); ?>

			<?php
			Admin_Ui::card_start( 'mbaio-rf-ai', __( 'KI-Crawler', 'mediabees-all-in-one' ), __( 'Legt fest, was KI-Anbieter mit den Inhalten machen dürfen. Das Plugin hängt dafür einen eigenen Block an die robots.txt an und ergänzt in jeder Gruppe ein „Content-Signal“ – dein eigener Text oben bleibt unverändert. Die Liste der Bots kommt mit Plugin-Updates automatisch auf den neuesten Stand.', 'mediabees-all-in-one' ) );
			if ( null !== $physical ) {
				Admin_Ui::notice( 'warning', __( 'Auf dem Server liegt eine echte robots.txt – dort kann das Plugin nichts anhängen. Die KI-Regeln wirken erst, wenn die Datei gelöscht ist.', 'mediabees-all-in-one' ) );
			}
			Admin_Ui::toggle(
				array(
					'id'          => 'mbaio-rf-ai-enabled',
					'name'        => $o . '[ai_enabled]',
					'label'       => __( 'KI-Regeln in die robots.txt schreiben', 'mediabees-all-in-one' ),
					'description' => __( 'Seriöse Anbieter halten sich daran; technisch verhindern lässt sich das Abrufen damit nicht.', 'mediabees-all-in-one' ),
					'checked'     => $s['ai_enabled'],
				)
			);
			?>
				<fieldset class="mbaio-field">
					<legend class="mbaio-setting__label"><?php esc_html_e( 'Voreinstellung', 'mediabees-all-in-one' ); ?></legend>
					<div class="mbaio-rf-presets">
						<?php foreach ( Ai_Rules::presets() as $key => [ $label, $desc ] ) : ?>
							<span class="mbaio-choice">
								<input type="radio" id="mbaio-rf-ai-<?php echo esc_attr( $key ); ?>" name="<?php echo esc_attr( $o ); ?>[ai_preset]" value="<?php echo esc_attr( $key ); ?>" aria-describedby="mbaio-rf-ai-<?php echo esc_attr( $key ); ?>-desc" <?php checked( $s['ai_preset'], $key ); ?> />
								<label for="mbaio-rf-ai-<?php echo esc_attr( $key ); ?>"><strong><?php echo esc_html( $label ); ?></strong><span class="mbaio-setting__desc" id="mbaio-rf-ai-<?php echo esc_attr( $key ); ?>-desc"><?php echo esc_html( $desc ); ?></span></label>
							</span>
						<?php endforeach; ?>
					</div>
				</fieldset>
				<details class="mbaio-details">
					<summary><?php esc_html_e( 'Welche Bots gesperrt werden', 'mediabees-all-in-one' ); ?></summary>
					<p><strong><?php esc_html_e( 'KI-Training (bei „Empfohlen“ und „Alle KI-Bots sperren“):', 'mediabees-all-in-one' ); ?></strong> <code><?php echo esc_html( implode( ', ', Ai_Rules::TRAINING_BOTS ) ); ?></code></p>
					<p><strong><?php esc_html_e( 'KI-Suche und Abruf (nur bei „Alle KI-Bots sperren“):', 'mediabees-all-in-one' ); ?></strong> <code><?php echo esc_html( implode( ', ', Ai_Rules::ANSWER_BOTS ) ); ?></code></p>
					<p class="mbaio-setting__desc"><?php esc_html_e( 'Google-Extended sperrt nur das Training von Gemini. Die Google-Suche und die KI-Übersichten in der Suche laufen über den normalen Googlebot und bleiben unberührt.', 'mediabees-all-in-one' ); ?></p>
				</details>
				<p class="mbaio-rf-tools">
					<a class="mbaio-link" href="#mbaio-rf-robots"><?php esc_html_e( 'Aktuelle robots.txt oben ansehen', 'mediabees-all-in-one' ); ?><span aria-hidden="true"> ↑</span></a>
				</p>
			<?php Admin_Ui::card_end(); ?>
		</form>
		<?php
		Admin_Ui::page_end();
	}
}
