/**
 * MediaBees All In One – Editor für das Admin-Menü.
 * Drag & Drop (jQuery UI Sortable aus WordPress) plus Pfeil-Buttons für die Tastatur.
 */
( function ( $ ) {
	'use strict';

	var list = document.getElementById( 'mbaio-menu-editor' );
	var cfg = window.mbaioMenuEditor || {};
	var status = document.getElementById( 'mbaio-menu-editor-status' );

	// Bestätigung für „Zurücksetzen“ (auch wenn die Liste fehlt).
	Array.prototype.forEach.call( document.querySelectorAll( '[data-mbaio-confirm]' ), function ( button ) {
		button.addEventListener( 'click', function ( event ) {
			if ( ! window.confirm( cfg.confirm ) ) {
				event.preventDefault();
			}
		} );
	} );

	if ( ! list ) {
		return;
	}

	function items() {
		return Array.prototype.slice.call( list.children );
	}

	/** Platzhalter %s, %d, %1$s … ersetzen. */
	function fmt( text, args ) {
		var i = 0;
		return String( text || '' ).replace( /%(\d)\$[sd]|%[sd]/g, function ( match, n ) {
			return String( args[ n ? n - 1 : i++ ] );
		} );
	}

	var timer = null;
	function announce( message ) {
		if ( ! status ) {
			return;
		}
		status.textContent = '';
		window.clearTimeout( timer );
		timer = window.setTimeout( function () {
			status.textContent = message;
		}, 100 );
	}

	var changed = document.getElementById( 'mbaio-menu-order-changed' );

	function moved( li ) {
		if ( changed ) {
			changed.value = '1';
		}
		var all = items();
		announce( fmt( cfg.moved, [ li.getAttribute( 'data-label' ), all.indexOf( li ) + 1, all.length ] ) );
	}

	if ( $ && $.fn && $.fn.sortable ) {
		$( list ).sortable( {
			handle: '.mbaio-menu-item__handle',
			axis: 'y',
			placeholder: 'mbaio-menu-item mbaio-menu-item--placeholder',
			forcePlaceholderSize: true,
			tolerance: 'pointer',
			update: function ( event, ui ) {
				moved( ui.item[ 0 ] );
			},
		} );
	}

	list.addEventListener( 'click', function ( event ) {
		var button = event.target.closest( '[data-move]' );
		if ( ! button ) {
			return;
		}
		var li = button.closest( 'li' );
		var label = li.getAttribute( 'data-label' );

		if ( 'up' === button.getAttribute( 'data-move' ) ) {
			if ( ! li.previousElementSibling ) {
				announce( fmt( cfg.top, [ label ] ) );
				return;
			}
			list.insertBefore( li, li.previousElementSibling );
		} else {
			if ( ! li.nextElementSibling ) {
				announce( fmt( cfg.bottom, [ label ] ) );
				return;
			}
			list.insertBefore( li.nextElementSibling, li );
		}
		button.focus();
		moved( li );
	} );

	/* Eigene Trennlinien */

	var tpl = document.getElementById( 'mbaio-menu-sep-template' );
	var add = document.getElementById( 'mbaio-menu-add-sep' );
	var prefix = 'separator-mbaio-';

	function customCount() {
		return list.querySelectorAll( 'li.is-custom' ).length;
	}

	function updateAdd() {
		if ( add ) {
			add.disabled = customCount() >= parseInt( add.getAttribute( 'data-max' ) || '30', 10 );
		}
	}

	function nextNumber() {
		var max = 0;
		Array.prototype.forEach.call( list.querySelectorAll( '.mbaio-menu-item__slug' ), function ( input ) {
			var m = new RegExp( '^' + prefix + '(\\d+)$' ).exec( input.value );
			if ( m ) {
				max = Math.max( max, parseInt( m[ 1 ], 10 ) );
			}
		} );
		return max + 1;
	}

	/** Name einer Trennlinie für Ansagen und Screenreader-Texte aktualisieren. */
	function relabel( li ) {
		var input = li.querySelector( '.mbaio-menu-item__input--sep' );
		var old = li.getAttribute( 'data-label' );
		var text = input && input.value.trim() ? fmt( cfg.sepNamed, [ input.value.trim() ] ) : cfg.sep;
		if ( text === old ) {
			return;
		}
		li.setAttribute( 'data-label', text );
		Array.prototype.forEach.call( li.querySelectorAll( '.mbaio-menu-item__sr-name' ), function ( span ) {
			span.textContent = span.textContent.split( '„' + old + '“' ).join( '„' + text + '“' );
		} );
	}

	if ( tpl && add && tpl.content ) {
		updateAdd();
		add.addEventListener( 'click', function () {
			if ( add.disabled ) {
				announce( cfg.max );
				return;
			}
			var n = nextNumber();
			var slug = prefix + n;
			var id = 'mbaio-menu-new-' + n;
			var li = tpl.content.firstElementChild.cloneNode( true );
			li.querySelector( '.mbaio-menu-item__slug' ).value = slug;
			li.querySelector( '.mbaio-menu-item__sep' ).value = slug;
			Array.prototype.forEach.call( li.querySelectorAll( '[id], [for]' ), function ( el ) {
				[ 'id', 'for' ].forEach( function ( attr ) {
					var v = el.getAttribute( attr );
					if ( v ) {
						el.setAttribute( attr, v.replace( 'mbaio-menu-new', id ) );
					}
				} );
			} );
			li.querySelector( 'input[type=checkbox]' ).value = slug;
			list.appendChild( li );
			if ( changed ) {
				changed.value = '1';
			}
			if ( $ && $.fn && $.fn.sortable ) {
				$( list ).sortable( 'refresh' );
			}
			updateAdd();
			var input = li.querySelector( '.mbaio-menu-item__input--sep' );
			input.focus();
			announce( cfg.added );
		} );
	}

	list.addEventListener( 'click', function ( event ) {
		var button = event.target.closest( '[data-remove]' );
		if ( ! button ) {
			return;
		}
		var li = button.closest( 'li' );
		var focusTarget = li.nextElementSibling || li.previousElementSibling;
		li.parentNode.removeChild( li );
		if ( changed ) {
			changed.value = '1';
		}
		updateAdd();
		var next = focusTarget ? focusTarget.querySelector( '[data-move="up"]' ) : add;
		if ( next ) {
			next.focus();
		}
		announce( cfg.removed );
	} );

	list.addEventListener( 'input', function ( event ) {
		if ( event.target.classList.contains( 'mbaio-menu-item__input--sep' ) ) {
			relabel( event.target.closest( 'li' ) );
		}
	} );

	list.addEventListener( 'change', function ( event ) {
		if ( 'checkbox' === event.target.type ) {
			event.target.closest( 'li' ).classList.toggle( 'is-hidden', event.target.checked );
		}
	} );
}( window.jQuery ) );
