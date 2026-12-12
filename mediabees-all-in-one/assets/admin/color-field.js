/**
 * MediaBees All In One – Farbfelder: Farbwähler und HEX-Code synchron halten.
 *
 * Markup: Admin_Ui::color_field(). Eine gültige Eingabe (#RGB oder #RRGGBB, „#“
 * optional) übernimmt der Farbwähler sofort und löst dort „input“/„change“ aus,
 * damit Vorschauen mitlaufen. Ändert ein Skript den Farbwähler, sendet es ein
 * „input“-Ereignis – dann wird der HEX-Code nachgeführt.
 */
( function () {
	'use strict';

	var HEX = /^#?([0-9a-f]{3}|[0-9a-f]{6})$/i;

	function normalize( value ) {
		var m = String( value || '' ).trim().match( HEX );
		if ( ! m ) {
			return '';
		}
		var hex = m[ 1 ];
		if ( 3 === hex.length ) {
			hex = hex[ 0 ] + hex[ 0 ] + hex[ 1 ] + hex[ 1 ] + hex[ 2 ] + hex[ 2 ];
		}
		return '#' + hex.toLowerCase();
	}

	function init( text ) {
		var color = document.getElementById( text.getAttribute( 'data-color-for' ) );
		var error = document.getElementById( text.id + '-error' );
		var syncing = false;
		if ( ! color ) {
			return;
		}

		function setInvalid( invalid ) {
			text.setAttribute( 'aria-invalid', invalid ? 'true' : 'false' );
			if ( error ) {
				error.hidden = ! invalid;
			}
		}

		text.addEventListener( 'input', function () {
			var value = normalize( text.value );
			if ( ! value ) {
				// Erst beim Verlassen des Felds als Fehler melden (nicht schon beim Tippen).
				return;
			}
			setInvalid( false );
			if ( value !== color.value.toLowerCase() ) {
				syncing = true;
				color.value = value;
				color.dispatchEvent( new Event( 'input', { bubbles: true } ) );
				color.dispatchEvent( new Event( 'change', { bubbles: true } ) );
				syncing = false;
			}
		} );

		text.addEventListener( 'blur', function () {
			var value = normalize( text.value );
			if ( value ) {
				text.value = value.toUpperCase();
				setInvalid( false );
			} else if ( '' === text.value.trim() ) {
				text.value = color.value.toUpperCase();
				setInvalid( false );
			} else {
				setInvalid( true );
			}
		} );

		// Enter übernimmt den Wert, statt das Formular abzusenden.
		text.addEventListener( 'keydown', function ( event ) {
			if ( 'Enter' === event.key ) {
				event.preventDefault();
				text.blur();
				text.focus();
			}
		} );

		// Paste mit Leerzeichen o. Ä. („ #f7c508 “) bereinigen.
		text.addEventListener( 'paste', function () {
			window.setTimeout( function () {
				text.value = text.value.trim();
				text.dispatchEvent( new Event( 'input', { bubbles: true } ) );
			}, 0 );
		} );

		function fromPicker() {
			if ( syncing ) {
				return;
			}
			text.value = color.value.toUpperCase();
			setInvalid( false );
		}
		color.addEventListener( 'input', fromPicker );
		color.addEventListener( 'change', fromPicker );

		// Ein ungültiger Rest im Feld darf nicht unbemerkt bleiben: vor dem Speichern prüfen.
		if ( color.form ) {
			color.form.addEventListener( 'submit', function ( event ) {
				if ( '' !== text.value.trim() && ! normalize( text.value ) ) {
					event.preventDefault();
					setInvalid( true );
					text.focus();
				}
			} );
		}
	}

	document.querySelectorAll( '.mbaio-color__hex[data-color-for]' ).forEach( init );

	// „Automatisch“ (z. B. Elementor-Primärfarbe): Farbe anzeigen, Felder sperren.
	document.querySelectorAll( 'input[data-auto-for]' ).forEach( function ( box ) {
		var color = document.getElementById( box.getAttribute( 'data-auto-for' ) );
		var text = color ? document.getElementById( color.id + '-hex' ) : null;
		if ( ! color ) {
			return;
		}
		var own = color.value;
		function apply( fire ) {
			var auto = normalize( box.getAttribute( 'data-auto-color' ) );
			if ( box.checked ) {
				if ( ! color.disabled ) {
					own = color.value;
				}
				if ( auto ) {
					color.value = auto;
				}
			} else if ( color.disabled ) {
				color.value = own;
			}
			color.disabled = box.checked;
			if ( text ) {
				text.disabled = box.checked;
				text.value = color.value.toUpperCase();
			}
			if ( fire ) {
				color.dispatchEvent( new Event( 'input', { bubbles: true } ) );
				color.dispatchEvent( new Event( 'change', { bubbles: true } ) );
			}
		}
		box.addEventListener( 'change', function () {
			apply( true );
		} );
		apply( false );
	} );
}() );
