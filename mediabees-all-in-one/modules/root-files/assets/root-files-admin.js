/**
 * MediaBees All In One – Stammdateien: Vorlage einfügen, vorhandene Datei übernehmen.
 */
( function () {
	'use strict';

	var field = document.getElementById( 'mbaio-rf-robots-content' );
	if ( ! field ) {
		return;
	}

	/* Nur eine Ansicht: Editor, wenn die eigene robots.txt an ist, sonst die aktuelle robots.txt. */
	var toggle = document.getElementById( 'mbaio-rf-robots-enabled' );
	var editor = document.getElementById( 'mbaio-rf-editor' );
	var current = document.getElementById( 'mbaio-rf-current' );
	if ( toggle && editor ) {
		toggle.addEventListener( 'change', function () {
			editor.hidden = ! toggle.checked;
			if ( current ) {
				current.hidden = toggle.checked;
			}
		} );
	}

	function fill( text ) {
		field.value = text;
		field.focus();
		field.dispatchEvent( new Event( 'input', { bubbles: true } ) );
	}

	var template = document.getElementById( 'mbaio-rf-template' );
	if ( template ) {
		template.hidden = false;
		template.addEventListener( 'click', function () {
			if ( field.value.trim() && ! window.confirm( template.getAttribute( 'data-confirm' ) ) ) {
				return;
			}
			fill( template.getAttribute( 'data-template' ) );
		} );
	}

	var adopt = document.getElementById( 'mbaio-rf-adopt' );
	var physical = document.getElementById( 'mbaio-rf-physical' );
	if ( adopt && physical ) {
		adopt.hidden = false;
		adopt.addEventListener( 'click', function () {
			if ( field.value.trim() && ! window.confirm( adopt.getAttribute( 'data-confirm' ) ) ) {
				return;
			}
			fill( physical.textContent );
		} );
	}
}() );
