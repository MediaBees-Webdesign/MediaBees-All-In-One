<?php
/**
 * SEO-Box im Classic Editor (funktioniert auch im Block-Editor als klassische Meta-Box).
 *
 * @package MediaBees\AIO
 */

namespace MediaBees\AIO\Modules\Seo;

use WP_Post;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Meta-Box.
 */
final class Meta_Box {

	/**
	 * ID der Meta-Box.
	 */
	public const BOX_ID = 'mbaio_seo_metabox';

	/**
	 * Feldname für die Eingaben.
	 */
	private const FIELD = 'mbaio_seo';

	/**
	 * Nonce-Feld.
	 */
	private const NONCE_FIELD = '_mbaio_seo_nonce';

	/**
	 * AJAX-Aktion für die Analyse.
	 */
	public const AJAX_ACTION = 'mbaio_seo_analyze';

	/**
	 * Hooks registrieren.
	 */
	public function register(): void {
		add_action( 'add_meta_boxes', array( $this, 'add' ) );
		add_action( 'save_post', array( $this, 'save' ), 10, 2 );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue' ) );
		add_action( 'wp_ajax_' . self::AJAX_ACTION, array( $this, 'ajax_analyze' ) );
	}

	/**
	 * Meta-Box hinzufügen.
	 *
	 * @param string $post_type Inhaltstyp.
	 */
	public function add( $post_type ): void {
		if ( ! Meta::is_supported_type( (string) $post_type ) ) {
			return;
		}
		// Die ID darf nicht mit IDs der Felder kollidieren: WordPress vergibt der Überschrift
		// der Box automatisch die ID „<box-id>-title“.
		add_meta_box(
			self::BOX_ID,
			__( 'SEO', 'mediabees-all-in-one' ),
			array( $this, 'render' ),
			$post_type,
			'normal',
			'high'
		);
	}

	/**
	 * Skripte und Styles nur auf der Bearbeitungsseite laden.
	 *
	 * @param string $hook_suffix Admin-Seite.
	 */
	public function enqueue( $hook_suffix ): void {
		if ( ! in_array( $hook_suffix, array( 'post.php', 'post-new.php' ), true ) ) {
			return;
		}
		$screen = get_current_screen();
		$post   = get_post();
		if ( ! $screen || ! $post instanceof WP_Post || ! Meta::is_supported_type( (string) $screen->post_type ) ) {
			return;
		}

		$base = MBAIO_URL . 'modules/seo/assets/';
		wp_enqueue_style( 'mbaio-seo-admin', $base . 'seo-admin.css', array(), MBAIO_VERSION );
		wp_enqueue_script( 'mbaio-seo-admin', $base . 'seo-admin.js', array(), MBAIO_VERSION, true );
		if ( current_user_can( 'upload_files' ) ) {
			\MediaBees\AIO\Admin_Ui::enqueue_media_field();
		}

		$settings      = Seo_Module::settings();
		$default_image = Open_Graph::image( (int) $settings['og_image'] );
		$featured      = Open_Graph::image( (int) get_post_thumbnail_id( $post ) );
		$own_image     = Open_Graph::image( Meta::get_og_image( $post->ID ) );

		$config = array(
			'ajaxUrl'         => admin_url( 'admin-ajax.php' ),
			'action'          => self::AJAX_ACTION,
			'nonce'           => wp_create_nonce( self::AJAX_ACTION . '_' . $post->ID ),
			'postId'          => (int) $post->ID,
			'siteName'        => Meta::site_name(),
			'separator'       => Meta::separator(),
			'isFrontPage'     => Meta::is_front_page( $post ),
			'fallbackTitle'   => Meta::fallback_title( $post ),
			'autoDescription' => Meta::fallback_description( $post ),
			'permalink'       => (string) get_permalink( $post ),
			'maxKeywords'     => Meta::MAX_KEYWORDS,
			'social'          => array(
				'isFront'      => Meta::is_front_page( $post ),
				'postTitle'    => Meta::is_front_page( $post ) ? Meta::site_name() : Text::single_line( wp_strip_all_tags( html_entity_decode( (string) $post->post_title, ENT_QUOTES | ENT_HTML5, 'UTF-8' ) ) ),
				'ownImage'     => $own_image ? $own_image['url'] : '',
				'featured'     => $featured ? $featured['url'] : '',
				'defaultImage' => $default_image ? $default_image['url'] : '',
				'host'         => (string) wp_parse_url( home_url(), PHP_URL_HOST ),
			),
			'i18n'            => array(
				'mainKeyword'    => __( 'Haupt-Keyword', 'mediabees-all-in-one' ),
				/* translators: %d: Nummer */
				'extraKeyword'   => __( 'Weiteres Keyword %d', 'mediabees-all-in-one' ),
				/* translators: %d: Nummer */
				'removeKeyword'  => __( 'Keyword %d entfernen', 'mediabees-all-in-one' ),
				'remove'         => __( 'Entfernen', 'mediabees-all-in-one' ),
				'keywordAdded'   => __( 'Keyword-Feld hinzugefügt.', 'mediabees-all-in-one' ),
				'keywordRemoved' => __( 'Keyword entfernt.', 'mediabees-all-in-one' ),
				'maxReached'     => __( 'Maximal 5 Keywords möglich.', 'mediabees-all-in-one' ),
				'analyzing'      => __( 'Analyse läuft …', 'mediabees-all-in-one' ),
				/* translators: %s: Bewertung */
				'analyzed'       => __( 'Analyse aktualisiert. Gesamtbewertung: %s.', 'mediabees-all-in-one' ),
				'error'          => __( 'Die Analyse konnte nicht ausgeführt werden. Bitte speichere die Seite und versuche es erneut.', 'mediabees-all-in-one' ),
				/* translators: %d: Zeichenzahl */
				'chars'          => __( '%d Zeichen', 'mediabees-all-in-one' ),
				'titleAuto'      => __( 'Leer – der automatische Titel wird verwendet.', 'mediabees-all-in-one' ),
				'descAuto'       => __( 'Leer – die Beschreibung wird automatisch erzeugt.', 'mediabees-all-in-one' ),
				'titleGood'      => __( 'Gute Länge (empfohlen: 30 bis 60 Zeichen).', 'mediabees-all-in-one' ),
				'titleShort'     => __( 'Etwas kurz (empfohlen: 30 bis 60 Zeichen).', 'mediabees-all-in-one' ),
				'titleLong'      => __( 'Zu lang, wird in Google eventuell gekürzt (empfohlen: 30 bis 60 Zeichen).', 'mediabees-all-in-one' ),
				'descGood'       => __( 'Gute Länge (empfohlen: 120 bis 160 Zeichen).', 'mediabees-all-in-one' ),
				'descShort'      => __( 'Etwas kurz (empfohlen: 120 bis 160 Zeichen).', 'mediabees-all-in-one' ),
				'descLong'       => __( 'Zu lang, wird in Google eventuell gekürzt (empfohlen: 120 bis 160 Zeichen).', 'mediabees-all-in-one' ),
				'noImage'        => __( 'Kein Bild – beim Teilen erscheint nur Text.', 'mediabees-all-in-one' ),
			),
		);

		// JSON_HEX_* verhindert, dass Inhalte das <script>-Element verlassen können.
		wp_add_inline_script(
			'mbaio-seo-admin',
			'window.mbaioSeo = ' . wp_json_encode( $config, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT ) . ';',
			'before'
		);
	}

	/**
	 * Inhalt der Meta-Box.
	 *
	 * @param WP_Post $post Beitrag.
	 */
	public function render( $post ): void {
		if ( ! $post instanceof WP_Post ) {
			return;
		}

		wp_nonce_field( 'mbaio_seo_save_' . $post->ID, self::NONCE_FIELD );

		$title       = Meta::get_title( $post->ID );
		$description = Meta::get_description( $post->ID );
		$keywords    = Meta::get_keywords( $post->ID );
		$canonical   = Meta::get_canonical( $post->ID );
		$noindex     = Meta::get_flag( $post->ID, Meta::NOINDEX );
		$nofollow    = Meta::get_flag( $post->ID, Meta::NOFOLLOW );
		$llms_ex     = Meta::get_flag( $post->ID, Meta::LLMS_EXCLUDE );
		$og_title    = Meta::get_og_title( $post->ID );
		$og_desc     = Meta::get_og_description( $post->ID );
		$og_image    = Meta::get_og_image( $post->ID );

		$preview_title = '' !== $title ? $title : Meta::fallback_title( $post );
		$preview_desc  = '' !== $description ? $description : Meta::fallback_description( $post );
		$permalink     = (string) get_permalink( $post );
		$conflict      = Conflict_Detector::message();
		$name          = self::FIELD;

		if ( ! $keywords ) {
			$keywords = array( '' );
		}
		?>
		<div id="mbaio-seo-box" class="mbaio-seo">

			<?php if ( $conflict ) : ?>
				<div class="mbaio-seo__notice" role="note">
					<p><strong><?php esc_html_e( 'Hinweis:', 'mediabees-all-in-one' ); ?></strong> <?php echo esc_html( $conflict ); ?></p>
				</div>
			<?php endif; ?>

			<section class="mbaio-seo__section" aria-labelledby="mbaio-seo-h-preview">
				<h3 id="mbaio-seo-h-preview" class="mbaio-seo__heading"><?php esc_html_e( 'Google-Vorschau', 'mediabees-all-in-one' ); ?></h3>
				<p class="description" id="mbaio-seo-preview-help"><?php esc_html_e( 'So könnte die Seite in den Suchergebnissen erscheinen. Google kann Titel und Beschreibung selbst anpassen.', 'mediabees-all-in-one' ); ?></p>
				<div class="mbaio-snippet" role="group" aria-labelledby="mbaio-seo-h-preview" aria-describedby="mbaio-seo-preview-help">
					<div class="mbaio-snippet__site">
						<span class="mbaio-snippet__favicon" aria-hidden="true"></span>
						<span class="mbaio-snippet__meta">
							<span class="mbaio-snippet__sitename"><?php echo esc_html( Meta::site_name() ); ?></span>
							<span class="mbaio-snippet__url" id="mbaio-seo-snippet-url"><?php echo esc_html( self::display_url( $permalink ) ); ?></span>
						</span>
					</div>
					<div class="mbaio-snippet__title" id="mbaio-seo-snippet-title"><?php echo esc_html( Text::truncate( $preview_title, 60 ) ); ?></div>
					<div class="mbaio-snippet__desc" id="mbaio-seo-snippet-desc"><?php echo esc_html( Text::truncate( $preview_desc, 158 ) ); ?></div>
				</div>
				<?php
				/**
				 * Zusätzliche Hinweise unter der Google-Vorschau (z. B. Modul „Semantik“).
				 *
				 * @param WP_Post $post Beitrag.
				 */
				do_action( 'mbaio_seo_box_notes', $post );
				?>
			</section>

			<section class="mbaio-seo__section" aria-labelledby="mbaio-seo-h-meta">
				<h3 id="mbaio-seo-h-meta" class="mbaio-seo__heading"><?php esc_html_e( 'Titel und Beschreibung', 'mediabees-all-in-one' ); ?></h3>

				<div class="mbaio-field">
					<label for="mbaio-seo-title" class="mbaio-field__label"><?php esc_html_e( 'SEO-Titel', 'mediabees-all-in-one' ); ?></label>
					<input
						type="text"
						id="mbaio-seo-title"
						name="<?php echo esc_attr( $name ); ?>[title]"
						value="<?php echo esc_attr( $title ); ?>"
						class="widefat"
						maxlength="<?php echo (int) Meta::MAX_TITLE_LENGTH; ?>"
						autocomplete="off"
						aria-describedby="mbaio-seo-title-help mbaio-seo-title-count"
					/>
					<p class="description" id="mbaio-seo-title-help">
						<?php
						printf(
							/* translators: %s: Beispiel des automatischen Titels */
							esc_html__( 'Leer lassen für den automatischen Titel: „%s“', 'mediabees-all-in-one' ),
							'<span id="mbaio-seo-title-fallback">' . esc_html( Meta::fallback_title( $post ) ) . '</span>'
						);
						?>
					</p>
					<p class="mbaio-counter" id="mbaio-seo-title-count"></p>
				</div>

				<div class="mbaio-field">
					<label for="mbaio-seo-description" class="mbaio-field__label"><?php esc_html_e( 'Meta-Description', 'mediabees-all-in-one' ); ?></label>
					<textarea
						id="mbaio-seo-description"
						name="<?php echo esc_attr( $name ); ?>[description]"
						class="widefat"
						rows="3"
						maxlength="<?php echo (int) Meta::MAX_DESC_LENGTH; ?>"
						aria-describedby="mbaio-seo-desc-help mbaio-seo-desc-count"
					><?php echo esc_textarea( $description ); ?></textarea>
					<p class="description" id="mbaio-seo-desc-help"><?php esc_html_e( 'Kurze Zusammenfassung für Suchergebnisse. Leer lassen, dann wird der Auszug bzw. der Anfang des Textes verwendet.', 'mediabees-all-in-one' ); ?></p>
					<p class="mbaio-counter" id="mbaio-seo-desc-count"></p>
				</div>
			</section>

			<section class="mbaio-seo__section" aria-labelledby="mbaio-seo-h-keywords">
				<h3 id="mbaio-seo-h-keywords" class="mbaio-seo__heading"><?php esc_html_e( 'Fokus-Keywords', 'mediabees-all-in-one' ); ?></h3>
				<p class="description" id="mbaio-seo-kw-help">
					<?php
					/* translators: %d: maximale Anzahl */
					echo esc_html( sprintf( __( 'Begriffe, unter denen die Seite gefunden werden soll. Das erste ist das Haupt-Keyword. Bis zu %d Keywords. Die Analyse findet die Wörter auch in anderer Reihenfolge; in Anführungszeichen ("…") gilt nur die exakte Wortfolge.', 'mediabees-all-in-one' ), Meta::MAX_KEYWORDS ) );
					?>
				</p>
				<ol class="mbaio-keywords" id="mbaio-seo-keywords">
					<?php foreach ( array_values( $keywords ) as $i => $keyword ) : ?>
						<li class="mbaio-keyword">
							<label class="mbaio-field__label" for="mbaio-seo-kw-<?php echo (int) $i; ?>">
								<?php
								echo esc_html(
									0 === $i
										? __( 'Haupt-Keyword', 'mediabees-all-in-one' )
										/* translators: %d: Nummer */
										: sprintf( __( 'Weiteres Keyword %d', 'mediabees-all-in-one' ), $i + 1 )
								);
								?>
							</label>
							<span class="mbaio-keyword__row">
								<input
									type="text"
									class="regular-text mbaio-keyword__input"
									id="mbaio-seo-kw-<?php echo (int) $i; ?>"
									name="<?php echo esc_attr( $name ); ?>[keywords][]"
									value="<?php echo esc_attr( $keyword ); ?>"
									maxlength="<?php echo (int) Meta::MAX_KEYWORD_LENGTH; ?>"
									autocomplete="off"
									<?php echo 0 === $i ? 'aria-describedby="mbaio-seo-kw-help"' : ''; ?>
								/>
								<?php if ( $i > 0 ) : ?>
									<button type="button" class="button mbaio-keyword__remove">
										<?php
										/* translators: %d: Nummer */
										echo esc_html( sprintf( __( 'Keyword %d entfernen', 'mediabees-all-in-one' ), $i + 1 ) );
										?>
									</button>
								<?php endif; ?>
							</span>
						</li>
					<?php endforeach; ?>
				</ol>
				<p>
					<button type="button" class="button" id="mbaio-seo-kw-add" hidden>
						<span class="dashicons dashicons-plus-alt2" aria-hidden="true"></span>
						<?php esc_html_e( 'Weiteres Keyword hinzufügen', 'mediabees-all-in-one' ); ?>
					</button>
				</p>
			</section>

			<section class="mbaio-seo__section" aria-labelledby="mbaio-seo-h-analysis">
				<h3 id="mbaio-seo-h-analysis" class="mbaio-seo__heading"><?php esc_html_e( 'SEO-Analyse', 'mediabees-all-in-one' ); ?></h3>
				<?php if ( Content_Resolver::is_elementor( $post->ID ) ) : ?>
					<p class="description"><?php esc_html_e( 'Diese Seite wurde mit Elementor gebaut. Analysiert wird der zuletzt in Elementor gespeicherte Inhalt.', 'mediabees-all-in-one' ); ?></p>
				<?php endif; ?>
				<div id="mbaio-seo-analysis" class="mbaio-seo__analysis" aria-busy="false">
					<?php echo Analysis_View::render( Analysis::stored( $post->ID ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Analysis_View escaped alle Werte. ?>
				</div>
				<p>
					<button type="button" class="button button-secondary" id="mbaio-seo-analyze" hidden>
						<?php esc_html_e( 'Analyse aktualisieren', 'mediabees-all-in-one' ); ?>
					</button>
				</p>
				<p class="screen-reader-text" id="mbaio-seo-status" role="status" aria-live="polite"></p>
			</section>

			<?php $this->render_social( $post, $og_title, $og_desc, $og_image ); ?>

			<section class="mbaio-seo__section" aria-labelledby="mbaio-seo-h-advanced">
				<h3 id="mbaio-seo-h-advanced" class="mbaio-seo__heading"><?php esc_html_e( 'Erweitert', 'mediabees-all-in-one' ); ?></h3>

				<div class="mbaio-field">
					<label for="mbaio-seo-canonical" class="mbaio-field__label"><?php esc_html_e( 'Canonical-URL', 'mediabees-all-in-one' ); ?></label>
					<input
						type="url"
						id="mbaio-seo-canonical"
						name="<?php echo esc_attr( $name ); ?>[canonical]"
						value="<?php echo esc_attr( $canonical ); ?>"
						class="widefat"
						inputmode="url"
						autocomplete="off"
						placeholder="<?php echo esc_attr( $permalink ); ?>"
						aria-describedby="mbaio-seo-canonical-help"
					/>
					<p class="description" id="mbaio-seo-canonical-help"><?php esc_html_e( 'Nur ausfüllen, wenn der Inhalt eigentlich unter einer anderen Adresse zu finden ist (z. B. bei Duplikaten). Leer lassen = Adresse dieser Seite.', 'mediabees-all-in-one' ); ?></p>
				</div>

				<fieldset class="mbaio-fieldset">
					<legend class="mbaio-field__label"><?php esc_html_e( 'Suchmaschinen', 'mediabees-all-in-one' ); ?></legend>
					<p class="mbaio-checkbox">
						<input type="checkbox" id="mbaio-seo-noindex" name="<?php echo esc_attr( $name ); ?>[noindex]" value="1" aria-describedby="mbaio-seo-noindex-help" <?php checked( $noindex ); ?> />
						<label for="mbaio-seo-noindex"><?php esc_html_e( 'Seite nicht in Suchmaschinen aufnehmen (noindex)', 'mediabees-all-in-one' ); ?></label>
					</p>
					<p class="description mbaio-checkbox__help" id="mbaio-seo-noindex-help"><?php esc_html_e( 'Entfernt die Seite außerdem aus der XML-Sitemap und der llms.txt.', 'mediabees-all-in-one' ); ?></p>

					<p class="mbaio-checkbox">
						<input type="checkbox" id="mbaio-seo-nofollow" name="<?php echo esc_attr( $name ); ?>[nofollow]" value="1" aria-describedby="mbaio-seo-nofollow-help" <?php checked( $nofollow ); ?> />
						<label for="mbaio-seo-nofollow"><?php esc_html_e( 'Links auf dieser Seite nicht folgen (nofollow)', 'mediabees-all-in-one' ); ?></label>
					</p>
					<p class="description mbaio-checkbox__help" id="mbaio-seo-nofollow-help"><?php esc_html_e( 'Suchmaschinen sollen den Links auf dieser Seite nicht folgen. Nur in Ausnahmefällen sinnvoll.', 'mediabees-all-in-one' ); ?></p>
				</fieldset>

				<fieldset class="mbaio-fieldset">
					<legend class="mbaio-field__label"><?php esc_html_e( 'KI-Systeme (llms.txt)', 'mediabees-all-in-one' ); ?></legend>
					<p class="mbaio-checkbox">
						<input type="checkbox" id="mbaio-seo-llms" name="<?php echo esc_attr( $name ); ?>[llms_exclude]" value="1" <?php checked( $llms_ex ); ?> />
						<label for="mbaio-seo-llms"><?php esc_html_e( 'Diese Seite nicht in die llms.txt aufnehmen', 'mediabees-all-in-one' ); ?></label>
					</p>
				</fieldset>
			</section>
		</div>
		<?php
	}

	/**
	 * Abschnitt „Social-Media-Vorschau“.
	 *
	 * @param WP_Post $post     Beitrag.
	 * @param string  $og_title Eigener Titel.
	 * @param string  $og_desc  Eigene Beschreibung.
	 * @param int     $og_image Eigenes Bild.
	 */
	private function render_social( WP_Post $post, string $og_title, string $og_desc, int $og_image ): void {
		$name     = self::FIELD;
		$settings = Seo_Module::settings();
		$image    = Open_Graph::image( $og_image );
		if ( ! $image && ! post_password_required( $post ) ) {
			$image = Open_Graph::image( (int) get_post_thumbnail_id( $post ) );
		}
		if ( ! $image ) {
			$image = Open_Graph::image( (int) $settings['og_image'] );
		}
		$own_src  = $og_image > 0 ? wp_get_attachment_image_src( $og_image, 'medium' ) : false;
		$own_full = $og_image > 0 ? wp_get_attachment_image_src( $og_image, 'full' ) : false;
		$can_pick = current_user_can( 'upload_files' );
		?>
		<section class="mbaio-seo__section" aria-labelledby="mbaio-seo-h-social">
			<h3 id="mbaio-seo-h-social" class="mbaio-seo__heading"><?php esc_html_e( 'Social-Media-Vorschau', 'mediabees-all-in-one' ); ?></h3>
			<p class="description" id="mbaio-seo-social-help">
				<?php esc_html_e( 'So erscheint ein geteilter Link etwa bei LinkedIn, WhatsApp oder Facebook. Leere Felder übernehmen SEO-Titel, Meta-Description und Beitragsbild.', 'mediabees-all-in-one' ); ?>
				<?php if ( empty( $settings['og_enabled'] ) ) : ?>
					<strong><?php esc_html_e( 'Die Ausgabe ist in den SEO-Einstellungen derzeit ausgeschaltet.', 'mediabees-all-in-one' ); ?></strong>
				<?php endif; ?>
			</p>

			<div class="mbaio-share" role="group" aria-labelledby="mbaio-seo-h-social" aria-describedby="mbaio-seo-social-help">
				<div class="mbaio-share__image" id="mbaio-seo-share-image">
					<?php if ( $image ) : ?>
						<img src="<?php echo esc_url( $image['url'] ); ?>" alt="" />
					<?php else : ?>
						<span class="mbaio-share__noimage"><?php esc_html_e( 'Kein Bild – beim Teilen erscheint nur Text.', 'mediabees-all-in-one' ); ?></span>
					<?php endif; ?>
				</div>
				<div class="mbaio-share__body">
					<span class="mbaio-share__host"><?php echo esc_html( (string) wp_parse_url( home_url(), PHP_URL_HOST ) ); ?></span>
					<span class="mbaio-share__title" id="mbaio-seo-share-title"><?php echo esc_html( Text::truncate( Meta::effective_og_title( $post ), 90 ) ); ?></span>
					<span class="mbaio-share__desc" id="mbaio-seo-share-desc"><?php echo esc_html( Text::truncate( Meta::effective_og_description( $post ), 160 ) ); ?></span>
				</div>
			</div>

			<div class="mbaio-field">
				<label for="mbaio-seo-og-title" class="mbaio-field__label"><?php esc_html_e( 'Titel beim Teilen', 'mediabees-all-in-one' ); ?></label>
				<input type="text" id="mbaio-seo-og-title" name="<?php echo esc_attr( $name ); ?>[og_title]" value="<?php echo esc_attr( $og_title ); ?>" class="widefat" maxlength="<?php echo (int) Meta::MAX_TITLE_LENGTH; ?>" autocomplete="off" aria-describedby="mbaio-seo-og-title-help" />
				<p class="description" id="mbaio-seo-og-title-help"><?php esc_html_e( 'Optional. Darf persönlicher klingen als der SEO-Titel – ohne Firmennamen, der steht ohnehin daneben.', 'mediabees-all-in-one' ); ?></p>
			</div>

			<div class="mbaio-field">
				<label for="mbaio-seo-og-description" class="mbaio-field__label"><?php esc_html_e( 'Beschreibung beim Teilen', 'mediabees-all-in-one' ); ?></label>
				<textarea id="mbaio-seo-og-description" name="<?php echo esc_attr( $name ); ?>[og_description]" class="widefat" rows="2" maxlength="<?php echo (int) Meta::MAX_DESC_LENGTH; ?>" aria-describedby="mbaio-seo-og-desc-help"><?php echo esc_textarea( $og_desc ); ?></textarea>
				<p class="description" id="mbaio-seo-og-desc-help"><?php esc_html_e( 'Optional. Ein bis zwei Sätze, die Lust auf den Klick machen.', 'mediabees-all-in-one' ); ?></p>
			</div>

			<div class="mbaio-field">
				<p class="mbaio-field__label" id="mbaio-seo-og-image-label"><?php esc_html_e( 'Bild beim Teilen', 'mediabees-all-in-one' ); ?></p>
				<p class="description" id="mbaio-seo-og-image-help"><?php esc_html_e( 'Optional. Ideal sind 1200 × 630 Pixel (JPG oder PNG). Ohne eigenes Bild wird das Beitragsbild bzw. das Standardbild aus den SEO-Einstellungen verwendet.', 'mediabees-all-in-one' ); ?></p>
				<div
					class="mbaio-media"
					role="group"
					aria-labelledby="mbaio-seo-og-image-label"
					data-mbaio-media
					data-choose="<?php esc_attr_e( 'Bild auswählen', 'mediabees-all-in-one' ); ?>"
					data-change="<?php esc_attr_e( 'Bild ändern', 'mediabees-all-in-one' ); ?>"
					data-frame-title="<?php esc_attr_e( 'Bild beim Teilen', 'mediabees-all-in-one' ); ?>"
					data-frame-button="<?php esc_attr_e( 'Dieses Bild verwenden', 'mediabees-all-in-one' ); ?>"
					data-selected="<?php esc_attr_e( 'Bild ausgewählt.', 'mediabees-all-in-one' ); ?>"
					data-removed="<?php esc_attr_e( 'Bild entfernt.', 'mediabees-all-in-one' ); ?>"
					data-empty="<?php esc_attr_e( 'Kein eigenes Bild', 'mediabees-all-in-one' ); ?>"
					data-min-width="<?php echo (int) Open_Graph::IMAGE_WIDTH; ?>"
					data-min-height="<?php echo (int) Open_Graph::IMAGE_HEIGHT; ?>"
					data-small="<?php /* translators: 1: Breite, 2: Höhe des Bildes, 3: empfohlene Breite, 4: empfohlene Höhe */ esc_attr_e( 'Das Bild ist mit %1$d × %2$d Pixeln kleiner als empfohlen (%3$d × %4$d).', 'mediabees-all-in-one' ); ?>"
				>
					<input type="hidden" class="mbaio-media__input" id="mbaio-seo-og-image" name="<?php echo esc_attr( $name ); ?>[og_image]" value="<?php echo $og_image > 0 ? (int) $og_image : ''; ?>" />
					<div class="mbaio-media__preview">
						<?php if ( is_array( $own_src ) && ! empty( $own_src[0] ) ) : ?>
							<img src="<?php echo esc_url( (string) $own_src[0] ); ?>" alt="<?php echo esc_attr( (string) get_post_meta( $og_image, '_wp_attachment_image_alt', true ) ); ?>" />
						<?php else : ?>
							<span class="mbaio-media__empty"><?php esc_html_e( 'Kein eigenes Bild', 'mediabees-all-in-one' ); ?></span>
						<?php endif; ?>
					</div>
					<p class="mbaio-media__info"><?php echo is_array( $own_full ) && $own_full[1] > 0 ? esc_html( sprintf( '%d × %d px', (int) $own_full[1], (int) $own_full[2] ) ) : ''; ?></p>
					<p class="mbaio-media__warning" <?php echo ( is_array( $own_full ) && ( $own_full[1] < Open_Graph::IMAGE_WIDTH || $own_full[2] < Open_Graph::IMAGE_HEIGHT ) ) ? '' : 'hidden'; ?>>
						<?php
						if ( is_array( $own_full ) ) {
							/* translators: 1: Breite, 2: Höhe des Bildes, 3: empfohlene Breite, 4: empfohlene Höhe */
							echo esc_html( sprintf( __( 'Das Bild ist mit %1$d × %2$d Pixeln kleiner als empfohlen (%3$d × %4$d).', 'mediabees-all-in-one' ), (int) $own_full[1], (int) $own_full[2], Open_Graph::IMAGE_WIDTH, Open_Graph::IMAGE_HEIGHT ) );
						}
						?>
					</p>
					<?php if ( $can_pick ) : ?>
						<p class="mbaio-media__actions">
							<button type="button" class="button mbaio-media__select" aria-describedby="mbaio-seo-og-image-help" hidden><?php echo esc_html( $og_image > 0 ? __( 'Bild ändern', 'mediabees-all-in-one' ) : __( 'Bild auswählen', 'mediabees-all-in-one' ) ); ?></button>
							<button type="button" class="button mbaio-media__remove" hidden><?php esc_html_e( 'Bild entfernen', 'mediabees-all-in-one' ); ?></button>
						</p>
					<?php endif; ?>
					<p class="screen-reader-text mbaio-media__status" role="status" aria-live="polite"></p>
				</div>
			</div>
		</section>
		<?php
	}

	/**
	 * Speichert die Eingaben.
	 *
	 * @param int     $post_id Beitrags-ID.
	 * @param WP_Post $post    Beitrag.
	 */
	public function save( $post_id, $post ): void {
		$post_id = (int) $post_id;

		if ( ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) || wp_is_post_revision( $post_id ) || wp_is_post_autosave( $post_id ) ) {
			return;
		}
		if ( ! $post instanceof WP_Post || ! Meta::is_supported_type( $post->post_type ) ) {
			return;
		}
		if ( ! isset( $_POST[ self::NONCE_FIELD ] ) ) {
			return;
		}
		$nonce = sanitize_text_field( wp_unslash( $_POST[ self::NONCE_FIELD ] ) );
		if ( ! wp_verify_nonce( $nonce, 'mbaio_seo_save_' . $post_id ) ) {
			return;
		}
		if ( ! current_user_can( 'edit_post', $post_id ) ) {
			return;
		}

		$input = isset( $_POST[ self::FIELD ] ) && is_array( $_POST[ self::FIELD ] )
			? wp_unslash( $_POST[ self::FIELD ] ) // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Jedes Feld wird in Meta::save_from_input() bereinigt.
			: array();

		Meta::save_from_input( $post_id, $input );
	}

	/**
	 * AJAX: Analyse mit den aktuellen (ungespeicherten) Werten aus dem Editor.
	 */
	public function ajax_analyze(): void {
		$post_id = isset( $_POST['post_id'] ) ? absint( wp_unslash( $_POST['post_id'] ) ) : 0;

		if ( ! check_ajax_referer( self::AJAX_ACTION . '_' . $post_id, 'nonce', false ) ) {
			wp_send_json_error( array( 'message' => __( 'Sicherheitsprüfung fehlgeschlagen. Bitte lade die Seite neu.', 'mediabees-all-in-one' ) ), 403 );
		}
		if ( ! $post_id || ! current_user_can( 'edit_post', $post_id ) ) {
			wp_send_json_error( array( 'message' => __( 'Keine Berechtigung.', 'mediabees-all-in-one' ) ), 403 );
		}
		$post = get_post( $post_id );
		if ( ! $post instanceof WP_Post || ! Meta::is_supported_type( $post->post_type ) ) {
			wp_send_json_error( array( 'message' => __( 'Ungültiger Inhalt.', 'mediabees-all-in-one' ) ), 400 );
		}

		// phpcs:disable WordPress.Security.NonceVerification.Missing -- Nonce oben geprüft.
		$overrides = array(
			'title'       => Meta::sanitize_title( isset( $_POST['title'] ) ? wp_unslash( $_POST['title'] ) : '' ), // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
			'description' => Meta::sanitize_description( isset( $_POST['description'] ) ? wp_unslash( $_POST['description'] ) : '' ), // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
			'keywords'    => Meta::sanitize_keywords( isset( $_POST['keywords'] ) && is_array( $_POST['keywords'] ) ? wp_unslash( $_POST['keywords'] ) : array() ), // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
			'noindex'     => ! empty( $_POST['noindex'] ),
		);
		if ( isset( $_POST['post_title'] ) ) {
			$overrides['post_title'] = sanitize_text_field( wp_unslash( $_POST['post_title'] ) );
		}
		if ( isset( $_POST['slug'] ) ) {
			$overrides['slug'] = sanitize_title( wp_unslash( $_POST['slug'] ) );
		}
		if ( isset( $_POST['excerpt'] ) ) {
			$overrides['excerpt'] = sanitize_textarea_field( wp_unslash( $_POST['excerpt'] ) );
		}
		if ( isset( $_POST['content'] ) && is_string( $_POST['content'] ) ) {
			// Wird nur analysiert, nie gespeichert oder ausgegeben.
			$content = wp_unslash( $_POST['content'] ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
			if ( strlen( $content ) <= Content_Resolver::MAX_BYTES ) {
				$overrides['content'] = wp_kses_post( $content );
			}
		}
		// phpcs:enable

		$result = Analysis::for_post( $post, $overrides );

		wp_send_json_success(
			array(
				'html'  => Analysis_View::render( $result ),
				'label' => Analysis::label( $result['score'] ),
			)
		);
	}

	/**
	 * URL wie bei Google: domain.de › pfad › seite.
	 *
	 * @param string $url URL.
	 */
	public static function display_url( string $url ): string {
		$parts = wp_parse_url( $url );
		if ( empty( $parts['host'] ) ) {
			return $url;
		}
		$segments = array_filter( explode( '/', (string) ( $parts['path'] ?? '' ) ), 'strlen' );
		$segments = array_map( 'rawurldecode', $segments );
		$scheme = isset( $parts['scheme'] ) ? $parts['scheme'] : 'https';
		return implode( ' › ', array_merge( array( $scheme . '://' . $parts['host'] ), $segments ) );
	}
}
