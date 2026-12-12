<?php
/**
 * Gemeinsame Bausteine für alle Admin-Seiten des Plugins (einheitliches Design).
 *
 * Alle Ausgaben werden escaped. Module sollen diese Bausteine verwenden,
 * damit neue Seiten automatisch gleich aussehen und barrierefrei bleiben.
 *
 * @package MediaBees\AIO
 */

namespace MediaBees\AIO;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * UI-Bausteine.
 */
final class Admin_Ui {

	/**
	 * ID des Einstellungsformulars einer Seite. Der Button „Einstellungen speichern“ im
	 * (beim Scrollen mitlaufenden) Kopfbereich sendet dieses Formular ab.
	 */
	public const FORM_ID = 'mbaio-main-form';

	/**
	 * Seitenanfang: Modul-Leiste links (für Administratoren), Kopfbereich und Hinweise.
	 *
	 * @param string        $title  Seitentitel (H1).
	 * @param string        $intro  Optionaler Einleitungstext.
	 * @param bool          $save   Button „Einstellungen speichern“ im Kopfbereich zeigen
	 *                              (die Seite muss ein Formular mit der ID FORM_ID haben).
	 * @param callable|null $header Optional: gibt zusätzlichen Inhalt im Kopfbereich aus.
	 */
	public static function page_start( string $title, string $intro = '', bool $save = true, ?callable $header = null ): void {
		$current = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Nur Lesen.
		$admin   = current_user_can( Admin_Dashboard::CAPABILITY );
		$module  = Admin_Nav::current_module( $current );
		$icon    = $module ? Admin_Nav::icon( $module ) : ( Admin_Dashboard::SETTINGS_SLUG === $current ? 'dashicons-admin-generic' : ( Go_Live::SLUG === $current ? 'dashicons-yes-alt' : 'dashicons-dashboard' ) );
		?>
		<div class="wrap mbaio-wrap<?php echo $admin ? ' mbaio-shell' : ''; ?>">
			<?php
			if ( $admin ) {
				Admin_Nav::render( $current );
			}
			?>
			<div class="mbaio-main" id="mbaio-main">
			<div class="mbaio-sticky">
			<header class="mbaio-header">
				<?php if ( ! $admin ) : ?>
					<a class="mbaio-header__brandlink" href="https://mediabees.de/" target="_blank" rel="noopener noreferrer">
						<img class="mbaio-header__logo" src="<?php echo esc_url( MBAIO_URL . 'assets/admin/mediabees-logo.svg' ); ?>" width="112" height="40" alt="<?php esc_attr_e( 'MediaBees – Website öffnen (neuer Tab)', 'mediabees-all-in-one' ); ?>" />
					</a>
					<span class="mbaio-header__divider" aria-hidden="true"></span>
				<?php else : ?>
					<span class="mbaio-header__icon dashicons <?php echo esc_attr( $icon ); ?>" aria-hidden="true"></span>
				<?php endif; ?>
				<div class="mbaio-header__text">
					<p class="mbaio-header__brand"><?php esc_html_e( 'MB All-In-One', 'mediabees-all-in-one' ); ?></p>
					<h1 class="mbaio-header__title"><?php echo esc_html( $title ); ?></h1>
				</div>
				<?php
				if ( null !== $header ) {
					$header();
				}
				?>
				<div class="mbaio-header__meta">
					<?php if ( ! $admin ) : ?>
						<span class="mbaio-pill">
							<?php
							/* translators: %s: Plugin-Version */
							echo esc_html( sprintf( __( 'Version %s', 'mediabees-all-in-one' ), MBAIO_VERSION ) );
							?>
						</span>
					<?php endif; ?>
					<?php if ( $save ) : ?>
						<button type="submit" form="<?php echo esc_attr( self::FORM_ID ); ?>" class="button button-primary mbaio-button mbaio-header__save">
							<?php esc_html_e( 'Einstellungen speichern', 'mediabees-all-in-one' ); ?>
						</button>
					<?php endif; ?>
				</div>
			</header>
			</div>
			<hr class="wp-header-end" />
			<?php Admin_Dashboard::render_module_state( $current ); ?>
			<?php // Hinweise wie „Einstellungen gespeichert“ gibt WordPress unter „Einstellungen“ selbst aus. ?>
			<?php if ( '' !== $intro ) : ?>
				<p class="mbaio-intro"><?php echo esc_html( $intro ); ?></p>
			<?php endif; ?>
		<?php
	}

	/**
	 * Öffnender Tag des Einstellungsformulars (Settings API) mit der ID für den Kopf-Button.
	 */
	public static function form_open(): void {
		echo '<form id="' . esc_attr( self::FORM_ID ) . '" method="post" action="' . esc_url( admin_url( 'options.php' ) ) . '">';
	}

	/**
	 * Seitenende.
	 */
	public static function page_end(): void {
		echo '</div></div>';
	}

	/**
	 * Beginn einer Karte (Abschnitt mit Überschrift).
	 *
	 * @param string $id          Eindeutige ID.
	 * @param string $title       Überschrift (H2).
	 * @param string $description Optionale Beschreibung.
	 */
	public static function card_start( string $id, string $title, string $description = '' ): void {
		?>
		<section class="mbaio-card" id="<?php echo esc_attr( $id ); ?>" aria-labelledby="<?php echo esc_attr( $id ); ?>-title">
			<h2 class="mbaio-card__title" id="<?php echo esc_attr( $id ); ?>-title"><?php echo esc_html( $title ); ?></h2>
			<?php if ( '' !== $description ) : ?>
				<p class="mbaio-card__desc"><?php echo esc_html( $description ); ?></p>
			<?php endif; ?>
		<?php
	}

	/**
	 * Ende einer Karte.
	 */
	public static function card_end(): void {
		echo '</section>';
	}

	/**
	 * Ein-/Aus-Schalter als Einstellungszeile.
	 *
	 * Technisch eine echte Checkbox mit role="switch": per Tastatur (Leertaste) bedienbar,
	 * Screenreader lesen Name, Beschreibung und Zustand vor.
	 *
	 * @param array<string, mixed> $args id, name, label, description, checked, value.
	 */
	public static function toggle( array $args ): void {
		$id      = (string) $args['id'];
		$desc_id = $id . '-desc';
		$desc    = (string) ( $args['description'] ?? '' );
		?>
		<div class="mbaio-setting">
			<div class="mbaio-setting__text">
				<label class="mbaio-setting__label" for="<?php echo esc_attr( $id ); ?>"><?php echo esc_html( (string) $args['label'] ); ?></label>
				<?php if ( '' !== $desc ) : ?>
					<p class="mbaio-setting__desc" id="<?php echo esc_attr( $desc_id ); ?>"><?php echo esc_html( $desc ); ?></p>
				<?php endif; ?>
			</div>
			<input
				type="checkbox"
				role="switch"
				class="mbaio-switch"
				id="<?php echo esc_attr( $id ); ?>"
				name="<?php echo esc_attr( (string) $args['name'] ); ?>"
				value="<?php echo esc_attr( (string) ( $args['value'] ?? '1' ) ); ?>"
				<?php echo '' !== $desc ? 'aria-describedby="' . esc_attr( $desc_id ) . '"' : ''; ?>
				<?php checked( ! empty( $args['checked'] ) ); ?>
			/>
		</div>
		<?php
	}

	/**
	 * Einzeiliges Eingabefeld als Einstellungszeile (Beschriftung links, Feld rechts).
	 *
	 * @param array<string, mixed> $args id, name, label, value, type, description, class, attrs (Name => Wert).
	 */
	public static function text_field( array $args ): void {
		$id    = (string) $args['id'];
		$desc  = (string) ( $args['description'] ?? '' );
		$attrs = isset( $args['attrs'] ) && is_array( $args['attrs'] ) ? $args['attrs'] : array();
		$type  = (string) ( $args['type'] ?? 'text' );
		$type  = in_array( $type, array( 'text', 'email', 'url', 'tel', 'number', 'search' ), true ) ? $type : 'text';
		?>
		<div class="mbaio-setting mbaio-setting--field">
			<div class="mbaio-setting__text">
				<label class="mbaio-setting__label" for="<?php echo esc_attr( $id ); ?>"><?php echo esc_html( (string) $args['label'] ); ?></label>
				<?php if ( '' !== $desc ) : ?>
					<p class="mbaio-setting__desc" id="<?php echo esc_attr( $id ); ?>-desc"><?php echo esc_html( $desc ); ?></p>
				<?php endif; ?>
			</div>
			<input
				type="<?php echo esc_attr( $type ); ?>"
				id="<?php echo esc_attr( $id ); ?>"
				class="<?php echo esc_attr( (string) ( $args['class'] ?? 'mbaio-input-wide' ) ); ?>"
				name="<?php echo esc_attr( (string) $args['name'] ); ?>"
				value="<?php echo esc_attr( (string) ( $args['value'] ?? '' ) ); ?>"
				<?php echo '' !== $desc ? 'aria-describedby="' . esc_attr( $id ) . '-desc"' : ''; ?>
				<?php
				foreach ( $attrs as $attr => $attr_value ) {
					$attr = (string) preg_replace( '/[^a-z0-9_-]/i', '', (string) $attr );
					if ( '' !== $attr ) {
						echo ' ' . esc_attr( $attr ) . '="' . esc_attr( (string) $attr_value ) . '"';
					}
				}
				?>
			/>
		</div>
		<?php
	}

	/**
	 * Farbfeld: Farbwähler plus direkt bearbeitbarer HEX-Code (#RRGGBB), beide synchron.
	 * Gespeichert wird der Wert des Farbwählers (immer gültig). Vorher
	 * Admin_Ui::enqueue_color_field() aufrufen.
	 *
	 * @param array<string, mixed> $args id, name, label, value (#RRGGBB), attrs (Name => Wert, für den Farbwähler).
	 */
	public static function color_field( array $args ): void {
		$id    = (string) $args['id'];
		$auto  = isset( $args['auto'] ) && is_array( $args['auto'] ) ? $args['auto'] : null;
		$on    = null !== $auto && ! empty( $auto['on'] );
		$value = strtolower( (string) ( $on ? ( $auto['color'] ?? '' ) : $args['value'] ) );
		$value = preg_match( '/^#[0-9a-f]{6}$/', $value ) ? $value : '#000000';
		$label = (string) $args['label'];
		$attrs = isset( $args['attrs'] ) && is_array( $args['attrs'] ) ? $args['attrs'] : array();
		$name  = (string) $args['name'];
		// „opt[icon_color]“ → „opt[icon_color_auto]“.
		$auto_name = ']' === substr( $name, -1 ) ? substr( $name, 0, -1 ) . '_auto]' : $name . '_auto';
		?>
		<div class="mbaio-color">
			<input
				type="color"
				id="<?php echo esc_attr( $id ); ?>"
				name="<?php echo esc_attr( (string) $args['name'] ); ?>"
				value="<?php echo esc_attr( $value ); ?>"
				aria-label="<?php /* translators: %s: Name der Farbe */ echo esc_attr( sprintf( __( '%s: Farbwähler öffnen', 'mediabees-all-in-one' ), $label ) ); ?>"
				<?php
				foreach ( $attrs as $attr => $attr_value ) {
					$attr = (string) preg_replace( '/[^a-z0-9_-]/i', '', (string) $attr );
					if ( '' !== $attr ) {
						echo ' ' . esc_attr( $attr ) . '="' . esc_attr( (string) $attr_value ) . '"';
					}
				}
				?>
			/>
			<span class="mbaio-color__text">
				<label for="<?php echo esc_attr( $id ); ?>-hex"><?php echo esc_html( $label ); ?></label>
				<input
					type="text"
					class="mbaio-color__hex"
					id="<?php echo esc_attr( $id ); ?>-hex"
					value="<?php echo esc_attr( strtoupper( $value ) ); ?>"
					maxlength="7"
					spellcheck="false"
					autocomplete="off"
					autocapitalize="characters"
					data-color-for="<?php echo esc_attr( $id ); ?>"
					aria-describedby="<?php echo esc_attr( $id ); ?>-hex-error"
				/>
				<span class="mbaio-color__error" id="<?php echo esc_attr( $id ); ?>-hex-error" hidden><?php esc_html_e( 'Bitte als HEX-Code eingeben, z. B. #F7C508.', 'mediabees-all-in-one' ); ?></span>
				<?php if ( null !== $auto ) : ?>
					<span class="mbaio-color__auto">
						<input type="checkbox" id="<?php echo esc_attr( $id ); ?>-auto" name="<?php echo esc_attr( $auto_name ); ?>" value="1" data-auto-for="<?php echo esc_attr( $id ); ?>" data-auto-color="<?php echo esc_attr( (string) ( $auto['color'] ?? '' ) ); ?>" <?php checked( $on ); ?> />
						<label for="<?php echo esc_attr( $id ); ?>-auto"><?php echo esc_html( (string) ( $auto['label'] ?? __( 'Automatisch', 'mediabees-all-in-one' ) ) ); ?></label>
					</span>
				<?php endif; ?>
			</span>
		</div>
		<?php
	}

	/**
	 * Optionen für ein Farbfeld, das automatisch die Elementor-Primärfarbe nutzen kann.
	 *
	 * @param string $value    Gespeicherte Farbe ('' = automatisch).
	 * @param string $fallback Ersatzfarbe ohne Elementor.
	 * @return array{on:bool, color:string, label:string}
	 */
	public static function elementor_auto( string $value, string $fallback ): array {
		$primary = Elementor_Colors::primary();
		return array(
			'on'    => '' === Elementor_Colors::hex( $value ),
			'color' => '' !== $primary ? $primary : Elementor_Colors::hex( $fallback ),
			'label' => '' !== $primary
				? __( 'Automatisch: Elementor Primär', 'mediabees-all-in-one' )
				/* translators: %s: Ersatzfarbe */
				: sprintf( __( 'Automatisch: Elementor Primär (nicht gefunden, sonst %s)', 'mediabees-all-in-one' ), strtoupper( Elementor_Colors::hex( $fallback ) ) ),
		);
	}

	/**
	 * Skript für Admin_Ui::color_field() laden.
	 */
	public static function enqueue_color_field(): void {
		wp_enqueue_script( 'mbaio-color-field', MBAIO_URL . 'assets/admin/color-field.js', array(), MBAIO_VERSION, true );
	}

	/**
	 * Bildauswahl aus der Mediathek (gespeichert wird die Anhang-ID).
	 *
	 * Ohne JavaScript bleibt das gespeicherte Bild erhalten; ausgewählt wird über die
	 * Mediathek von WordPress. Vorher Admin_Ui::enqueue_media_field() aufrufen.
	 *
	 * @param array<string, mixed> $args id, name, label, description, value (Anhang-ID), recommend (z. B. [1200, 630]).
	 */
	public static function image_field( array $args ): void {
		$id      = (string) $args['id'];
		$value   = (int) ( $args['value'] ?? 0 );
		$desc    = (string) ( $args['description'] ?? '' );
		$src     = $value > 0 ? wp_get_attachment_image_src( $value, 'medium' ) : false;
		$full    = $value > 0 ? wp_get_attachment_image_src( $value, 'full' ) : false;
		$alt     = $value > 0 ? (string) get_post_meta( $value, '_wp_attachment_image_alt', true ) : '';
		$rec     = isset( $args['recommend'] ) && is_array( $args['recommend'] ) ? array_map( 'intval', $args['recommend'] ) : array();
		$choose  = __( 'Bild auswählen', 'mediabees-all-in-one' );
		$change  = __( 'Bild ändern', 'mediabees-all-in-one' );
		$has_img = is_array( $src ) && ! empty( $src[0] );
		?>
		<div class="mbaio-setting mbaio-setting--media">
			<div class="mbaio-setting__text">
				<p class="mbaio-setting__label" id="<?php echo esc_attr( $id ); ?>-label"><?php echo esc_html( (string) $args['label'] ); ?></p>
				<?php if ( '' !== $desc ) : ?>
					<p class="mbaio-setting__desc" id="<?php echo esc_attr( $id ); ?>-desc"><?php echo esc_html( $desc ); ?></p>
				<?php endif; ?>
			</div>
			<div
				class="mbaio-media"
				role="group"
				aria-labelledby="<?php echo esc_attr( $id ); ?>-label"
				data-mbaio-media
				data-choose="<?php echo esc_attr( $choose ); ?>"
				data-change="<?php echo esc_attr( $change ); ?>"
				data-frame-title="<?php echo esc_attr( (string) $args['label'] ); ?>"
				data-frame-button="<?php esc_attr_e( 'Dieses Bild verwenden', 'mediabees-all-in-one' ); ?>"
				data-selected="<?php esc_attr_e( 'Bild ausgewählt.', 'mediabees-all-in-one' ); ?>"
				data-removed="<?php esc_attr_e( 'Bild entfernt.', 'mediabees-all-in-one' ); ?>"
				data-empty="<?php esc_attr_e( 'Kein Bild ausgewählt', 'mediabees-all-in-one' ); ?>"
				<?php if ( 2 === count( $rec ) ) : ?>
					data-min-width="<?php echo (int) $rec[0]; ?>"
					data-min-height="<?php echo (int) $rec[1]; ?>"
					data-small="<?php /* translators: 1: Breite, 2: Höhe des Bildes, 3: empfohlene Breite, 4: empfohlene Höhe */ esc_attr_e( 'Das Bild ist mit %1$d × %2$d Pixeln kleiner als empfohlen (%3$d × %4$d).', 'mediabees-all-in-one' ); ?>"
				<?php endif; ?>
			>
				<input type="hidden" class="mbaio-media__input" id="<?php echo esc_attr( $id ); ?>" name="<?php echo esc_attr( (string) $args['name'] ); ?>" value="<?php echo $value > 0 ? (int) $value : ''; ?>" />
				<div class="mbaio-media__preview">
					<?php if ( $has_img ) : ?>
						<img src="<?php echo esc_url( (string) $src[0] ); ?>" alt="<?php echo esc_attr( $alt ); ?>" />
					<?php else : ?>
						<span class="mbaio-media__empty"><?php esc_html_e( 'Kein Bild ausgewählt', 'mediabees-all-in-one' ); ?></span>
					<?php endif; ?>
				</div>
				<p class="mbaio-media__info">
					<?php
					if ( is_array( $full ) && $full[1] > 0 ) {
						echo esc_html( sprintf( '%d × %d px', (int) $full[1], (int) $full[2] ) );
					}
					?>
				</p>
				<p class="mbaio-media__warning" <?php echo ( is_array( $full ) && 2 === count( $rec ) && ( $full[1] < $rec[0] || $full[2] < $rec[1] ) ) ? '' : 'hidden'; ?>>
					<?php
					if ( is_array( $full ) && 2 === count( $rec ) ) {
						/* translators: 1: Breite, 2: Höhe des Bildes, 3: empfohlene Breite, 4: empfohlene Höhe */
						echo esc_html( sprintf( __( 'Das Bild ist mit %1$d × %2$d Pixeln kleiner als empfohlen (%3$d × %4$d).', 'mediabees-all-in-one' ), (int) $full[1], (int) $full[2], $rec[0], $rec[1] ) );
					}
					?>
				</p>
				<div class="mbaio-media__actions">
					<button type="button" class="button mbaio-button-ghost mbaio-media__select" <?php echo '' !== $desc ? 'aria-describedby="' . esc_attr( $id ) . '-desc"' : ''; ?> hidden><?php echo esc_html( $has_img ? $change : $choose ); ?></button>
					<button type="button" class="button mbaio-button-ghost mbaio-media__remove" hidden><?php esc_html_e( 'Bild entfernen', 'mediabees-all-in-one' ); ?></button>
				</div>
				<p class="screen-reader-text mbaio-media__status" role="status" aria-live="polite"></p>
			</div>
		</div>
		<?php
	}

	/**
	 * Mediathek und das Skript für Admin_Ui::image_field() laden.
	 */
	public static function enqueue_media_field(): void {
		wp_enqueue_media();
		wp_enqueue_script( 'mbaio-media-field', MBAIO_URL . 'assets/admin/media-field.js', array( 'media-editor' ), MBAIO_VERSION, true );
	}

	/**
	 * Hinweis innerhalb der Seite (Text wird escaped).
	 *
	 * @param string $type    info, warning oder success.
	 * @param string $message Text.
	 */
	public static function notice( string $type, string $message ): void {
		$type = in_array( $type, array( 'info', 'warning', 'success' ), true ) ? $type : 'info';
		$icon = 'warning' === $type ? 'dashicons-warning' : ( 'success' === $type ? 'dashicons-yes-alt' : 'dashicons-info-outline' );
		echo '<div class="mbaio-notice mbaio-notice--' . esc_attr( $type ) . '"><span class="dashicons ' . esc_attr( $icon ) . '" aria-hidden="true"></span><p>' . esc_html( $message ) . '</p></div>';
	}
}
