/**
 * MediaBees All In One – Lauftext: Texte hinzufügen/löschen, Farben, Live-Vorschau.
 * Die Vorschau wird per DOM aufgebaut; Texte erlauben wie auf der Website nur
 * <strong>, <b>, <em> und <i>.
 */
( function () {
	'use strict';

	var cfg = window.mbaioLauftext || {};
	var form = document.getElementById( 'mbaio-main-form' );
	var list = document.getElementById( 'mbaio-lt-messages' );
	var tpl = document.getElementById( 'mbaio-lt-template' );
	var addBtn = document.getElementById( 'mbaio-lt-add' );
	var empty = document.getElementById( 'mbaio-lt-empty' );
	var preview = document.getElementById( 'mbaio-lt-preview' );
	var status = document.getElementById( 'mbaio-lt-live' );
	var FIELD = 'mbaio_lauftext';

	if ( ! form || ! list || ! tpl || ! preview ) {
		return;
	}

	var MAX = parseInt( cfg.max, 10 ) || 20;
	var HEX = /^#([0-9a-f]{3}|[0-9a-f]{6})$/i;

	function announce( text ) {
		if ( ! status ) {
			return;
		}
		status.textContent = '';
		window.setTimeout( function () {
			status.textContent = text;
		}, 100 );
	}

	function val( name ) {
		var el = form.querySelector( '[name="' + FIELD + '[' + name + ']"]:checked' ) || form.querySelector( '[name="' + FIELD + '[' + name + ']"]' );
		return el ? el.value : '';
	}

	/* ---------- Text mit erlaubten Tags als DOM ---------- */

	function appendFormatted( parent, text ) {
		var re = /<(\/?)(strong|b|em|i)>/gi;
		var stack = [ parent ];
		var last = 0;
		var match;
		while ( ( match = re.exec( text ) ) !== null ) {
			if ( match.index > last ) {
				stack[ stack.length - 1 ].appendChild( document.createTextNode( text.slice( last, match.index ) ) );
			}
			if ( match[ 1 ] ) {
				if ( stack.length > 1 ) {
					stack.pop();
				}
			} else {
				var el = document.createElement( match[ 2 ].toLowerCase() );
				stack[ stack.length - 1 ].appendChild( el );
				stack.push( el );
			}
			last = re.lastIndex;
		}
		if ( last < text.length ) {
			stack[ stack.length - 1 ].appendChild( document.createTextNode( text.slice( last ) ) );
		}
	}

	/* ---------- Farben ---------- */

	var colorBox = document.getElementById( 'mbaio-lt-colors' );
	var contrastWarn = document.getElementById( 'mbaio-lt-contrast' );
	var fontInput = document.getElementById( 'mbaio-lt-font' );
	var fontCustom = document.getElementById( 'mbaio-lt-font-custom' );

	function colorInput( key ) {
		return form.querySelector( 'input[type="color"][data-color="' + key + '"]' );
	}

	function currentColors() {
		var auto = cfg.auto || {};
		if ( val( 'color_mode' ) !== 'custom' ) {
			return auto;
		}
		var out = {};
		[ 'bg', 'fg', 'badge_bg', 'badge_fg' ].forEach( function ( key ) {
			var el = colorInput( key );
			out[ key ] = el && HEX.test( el.value ) ? el.value : auto[ key ];
		} );
		return out;
	}

	function lum( hex ) {
		hex = String( hex || '#000000' ).replace( '#', '' );
		if ( hex.length === 3 ) {
			hex = hex[ 0 ] + hex[ 0 ] + hex[ 1 ] + hex[ 1 ] + hex[ 2 ] + hex[ 2 ];
		}
		var c = [ 0, 2, 4 ].map( function ( i ) {
			var v = parseInt( hex.substr( i, 2 ), 16 ) / 255;
			return v <= 0.03928 ? v / 12.92 : Math.pow( ( v + 0.055 ) / 1.055, 2.4 );
		} );
		return 0.2126 * c[ 0 ] + 0.7152 * c[ 1 ] + 0.0722 * c[ 2 ];
	}

	function contrast( a, b ) {
		var la = lum( a );
		var lb = lum( b );
		return ( Math.max( la, lb ) + 0.05 ) / ( Math.min( la, lb ) + 0.05 );
	}

	function cleanFont( v ) {
		return String( v || '' ).replace( /[^A-Za-z0-9 ,\-_'"]/g, '' ).slice( 0, 120 ).trim();
	}

	function applyVars( bar ) {
		var c = currentColors();
		bar.style.setProperty( '--mbl-bg', c.bg );
		bar.style.setProperty( '--mbl-fg', c.fg );
		bar.style.setProperty( '--mbl-badge-bg', c.badge_bg );
		bar.style.setProperty( '--mbl-badge-fg', c.badge_fg );
		if ( val( 'font_mode' ) === 'custom' && fontInput && cleanFont( fontInput.value ) ) {
			bar.style.setProperty( '--mbl-font', cleanFont( fontInput.value ) );
		}
		if ( contrastWarn ) {
			contrastWarn.hidden = ! ( val( 'color_mode' ) === 'custom' && contrast( c.bg, c.fg ) < 4.5 );
		}
	}


	function toSix( hex ) {
		hex = String( hex || '' ).replace( '#', '' );
		if ( hex.length === 3 ) {
			hex = hex[ 0 ] + hex[ 0 ] + hex[ 1 ] + hex[ 1 ] + hex[ 2 ] + hex[ 2 ];
		}
		return '#' + hex.toLowerCase();
	}

	form.querySelectorAll( '[data-preset]' ).forEach( function ( btn ) {
		btn.addEventListener( 'click', function () {
			var preset = {};
			try {
				preset = JSON.parse( btn.getAttribute( 'data-preset' ) );
			} catch ( e ) {
				return;
			}
			[ 'bg', 'fg', 'badge_bg', 'badge_fg' ].forEach( function ( key ) {
				var el = colorInput( key );
				if ( el && preset[ key ] && HEX.test( preset[ key ] ) ) {
					el.value = toSix( preset[ key ] );
					// HEX-Feld nachführen (color-field.js).
					el.dispatchEvent( new Event( 'input', { bubbles: true } ) );
				}
			} );
			schedulePreview();
		} );
	} );

	form.querySelectorAll( '[name="' + FIELD + '[color_mode]"]' ).forEach( function ( radio ) {
		radio.addEventListener( 'change', function () {
			if ( colorBox ) {
				colorBox.hidden = val( 'color_mode' ) !== 'custom';
			}
		} );
	} );

	if ( fontInput && fontCustom ) {
		fontInput.addEventListener( 'input', function () {
			if ( fontInput.value.trim() ) {
				fontCustom.checked = true;
			}
		} );
	}

	/* ---------- Texte ---------- */

	function rows() {
		return Array.prototype.slice.call( list.querySelectorAll( '.mbaio-lt-msg' ) );
	}

	function nextIndex() {
		var max = -1;
		rows().forEach( function ( row ) {
			var i = parseInt( row.getAttribute( 'data-index' ), 10 );
			if ( ! isNaN( i ) && i > max ) {
				max = i;
			}
		} );
		return max + 1;
	}

	function updateEmpty() {
		var n = rows().length;
		if ( empty ) {
			empty.hidden = n > 0;
		}
		if ( addBtn ) {
			addBtn.hidden = n >= MAX;
		}
	}

	function markDirty( row ) {
		var pill = row && row.querySelector( '[data-status]' );
		if ( pill ) {
			pill.className = 'mbaio-lt-state is-dirty';
			pill.textContent = cfg.dirty || '';
		}
	}

	if ( addBtn ) {
		addBtn.addEventListener( 'click', function () {
			var html = tpl.innerHTML.replace( /__INDEX__/g, String( nextIndex() ) );
			var wrap = document.createElement( 'div' );
			wrap.innerHTML = html.trim();
			var row = wrap.firstElementChild;
			list.appendChild( row );
			markDirty( row );
			updateEmpty();
			row.querySelector( 'textarea' ).focus();
			announce( cfg.added || '' );
			schedulePreview();
		} );
	}

	list.addEventListener( 'click', function ( event ) {
		var btn = event.target.closest( '.mbaio-lt-msg__remove' );
		if ( ! btn ) {
			return;
		}
		var row = btn.closest( '.mbaio-lt-msg' );
		var all = rows();
		var index = all.indexOf( row );
		if ( row ) {
			row.parentNode.removeChild( row );
		}
		updateEmpty();
		announce( cfg.removed || '' );
		// Fokus auf den nächsten sinnvollen Punkt setzen.
		var rest = rows();
		var target = rest[ Math.min( index, rest.length - 1 ) ];
		if ( target ) {
			target.querySelector( 'textarea' ).focus();
		} else if ( addBtn ) {
			addBtn.focus();
		}
		schedulePreview();
	} );

	list.addEventListener( 'input', function ( event ) {
		markDirty( event.target.closest( '.mbaio-lt-msg' ) );
	} );
	list.addEventListener( 'change', function ( event ) {
		markDirty( event.target.closest( '.mbaio-lt-msg' ) );
	} );

	// Enter im Textfeld soll nicht versehentlich speichern bzw. Zeilen einfügen.
	list.addEventListener( 'keydown', function ( event ) {
		if ( event.key === 'Enter' && event.target.tagName === 'TEXTAREA' ) {
			event.preventDefault();
		}
	} );

	/* ---------- Vorschau ---------- */

	function renderPreview() {
		var mode = val( 'mode' ) === 'fest' ? 'fest' : 'laufband';
		var badgeEl = form.querySelector( '[name="' + FIELD + '[badge]"]' );
		var badge = badgeEl ? badgeEl.value.trim() : '';
		var speedEl = form.querySelector( '[name="' + FIELD + '[speed]"]:checked' );
		var speed = speedEl ? speedEl.getAttribute( 'data-px' ) : '60';
		var closable = !! form.querySelector( '[name="' + FIELD + '[dismissible]"]:checked' );

		var items = [];
		rows().forEach( function ( row ) {
			var active = row.querySelector( '[data-field="active"]' );
			var text = row.querySelector( '[data-field="text"]' ).value.replace( /\s+/g, ' ' ).trim();
			var link = row.querySelector( '[data-field="link"]' ).value.trim();
			if ( active && active.checked && text ) {
				items.push( { text: text, link: link } );
			}
		} );

		var old = document.getElementById( 'mbl-preview-bar' );
		if ( old && old.__mblTimer ) {
			window.clearInterval( old.__mblTimer );
		}
		if ( old && old.__mblResize ) {
			window.removeEventListener( 'resize', old.__mblResize );
		}
		preview.textContent = '';

		if ( ! items.length ) {
			var p = document.createElement( 'p' );
			p.className = 'mbaio-lt-preview__empty';
			p.textContent = cfg.empty || '';
			preview.appendChild( p );
			return;
		}

		var bar = document.createElement( 'div' );
		bar.id = 'mbl-preview-bar';
		bar.className = 'mbl mbl--' + mode;
		bar.setAttribute( 'data-mode', mode );
		bar.setAttribute( 'data-speed', speed );
		bar.setAttribute( 'aria-hidden', 'true' );
		applyVars( bar );

		if ( badge ) {
			var b = document.createElement( 'span' );
			b.className = 'mbl__badge';
			b.textContent = badge;
			bar.appendChild( b );
		}
		var viewport = document.createElement( 'div' );
		viewport.className = 'mbl__viewport';
		var track = document.createElement( 'div' );
		track.className = 'mbl__track';
		var group = document.createElement( 'div' );
		group.className = 'mbl__group';
		items.forEach( function ( item, i ) {
			var span = document.createElement( 'span' );
			span.className = 'mbl__item' + ( i === 0 ? ' is-active' : '' );
			var target = span;
			if ( item.link ) {
				target = document.createElement( 'a' );
				target.href = '#';
				target.tabIndex = -1;
				target.addEventListener( 'click', function ( event ) {
					event.preventDefault();
				} );
				span.appendChild( target );
			}
			appendFormatted( target, item.text );
			var sep = document.createElement( 'span' );
			sep.className = 'mbl__sep';
			sep.textContent = '•';
			group.appendChild( span );
			group.appendChild( sep );
		} );
		track.appendChild( group );
		viewport.appendChild( track );
		bar.appendChild( viewport );
		if ( closable ) {
			var close = document.createElement( 'button' );
			close.type = 'button';
			close.className = 'mbl__close';
			close.tabIndex = -1;
			close.textContent = '×';
			bar.appendChild( close );
		}
		preview.appendChild( bar );
		if ( window.mblInit ) {
			window.mblInit( bar );
		}
	}

	var timer = null;
	function schedulePreview() {
		window.clearTimeout( timer );
		timer = window.setTimeout( renderPreview, 200 );
	}

	form.addEventListener( 'input', schedulePreview );
	form.addEventListener( 'change', schedulePreview );

	/* ---------- Status und Zeitplan ---------- */

	var enabled = document.getElementById( 'mbaio-lt-enabled' );
	var enabledLabel = document.querySelector( 'label[for="mbaio-lt-enabled"]' );
	if ( enabled && enabledLabel ) {
		enabled.addEventListener( 'change', function () {
			enabledLabel.textContent = enabled.checked ? cfg.onText : cfg.offText;
		} );
	}

	var sStart = document.getElementById( 'mbaio-lt-schedule-start' );
	var sEnd = document.getElementById( 'mbaio-lt-schedule-end' );
	var sErr = document.getElementById( 'mbaio-lt-schedule-error' );
	function checkSchedule() {
		if ( sStart && sEnd && sErr ) {
			sErr.hidden = ! ( sStart.value && sEnd.value && sEnd.value <= sStart.value );
		}
	}
	if ( sStart && sEnd ) {
		sStart.addEventListener( 'change', checkSchedule );
		sEnd.addEventListener( 'change', checkSchedule );
		checkSchedule();
	}

	var shortcode = document.getElementById( 'mbaio-lt-shortcode' );
	if ( shortcode ) {
		shortcode.addEventListener( 'focus', function () {
			shortcode.select();
		} );
	}

	updateEmpty();
	renderPreview();
}() );
