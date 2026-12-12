/**
 * MediaBees All In One – Barrierefreiheit: Widget für Besucher.
 *
 * Einstellungen werden nur im Browser gespeichert (localStorage, keine Cookies, keine
 * Übertragung). Das Widget liegt in einem Shadow DOM, damit Theme-Styles es nicht verändern
 * und die Anpassungen der Seite (Kontrast, Schrift …) es nicht treffen.
 */
( function () {
	'use strict';

	var cfg = window.mbaioA11y;
	if ( ! cfg || ! document.body || ! document.body.attachShadow || document.getElementById( 'mbaio-a11y' ) ) {
		return;
	}

	var t = cfg.i18n || {};
	var html = document.documentElement;
	var KEY = cfg.key || 'mbaio_a11y';
	var features = Array.isArray( cfg.features ) ? cfg.features : [];

	/* ------------------------------------------------------------------
	 * Zustand
	 * ---------------------------------------------------------------- */

	// Schlüssel im Speicher => Funktion in den Einstellungen.
	var FEATURE = {
		fs: 'font_size',
		lh: 'line_height',
		ls: 'letter_spacing',
		font: 'readable_font',
		align: 'align_left',
		contrast: 'contrast',
		links: 'links',
		headings: 'headings',
		guide: 'reading_guide',
		mask: 'reading_mask',
		cursor: 'big_cursor',
		calm: 'stop_animations',
		noimg: 'hide_images'
	};
	var DEFAULTS = { fs: 0, lh: 0, ls: 0, font: false, align: false, contrast: '', links: false, headings: false, guide: false, mask: false, cursor: false, calm: false, noimg: false };
	var MAX = { fs: 4, lh: 3, ls: 3 };
	var FS = [ 1, 1.1, 1.2, 1.35, 1.5 ];
	var CONTRAST = [ 'high', 'dark', 'light', 'gray', 'invert' ];

	function has( feature ) {
		return features.indexOf( feature ) !== -1;
	}

	function clean( key, value ) {
		if ( ! has( FEATURE[ key ] ) ) {
			return DEFAULTS[ key ];
		}
		if ( 'boolean' === typeof DEFAULTS[ key ] ) {
			return true === value;
		}
		if ( 'number' === typeof DEFAULTS[ key ] ) {
			var n = parseInt( value, 10 );
			return n >= 0 && n <= MAX[ key ] ? n : 0;
		}
		return CONTRAST.indexOf( value ) !== -1 ? value : '';
	}

	function load() {
		var raw = {};
		try {
			raw = JSON.parse( window.localStorage.getItem( KEY ) || '{}' ) || {};
		} catch ( e ) {
			raw = {};
		}
		var out = {};
		Object.keys( DEFAULTS ).forEach( function ( key ) {
			out[ key ] = clean( key, raw[ key ] );
		} );
		return out;
	}

	var state = load();

	function anyActive() {
		return Object.keys( state ).some( function ( key ) {
			return !! state[ key ];
		} );
	}

	function save() {
		var out = {};
		Object.keys( state ).forEach( function ( key ) {
			if ( state[ key ] ) {
				out[ key ] = state[ key ];
			}
		} );
		try {
			if ( Object.keys( out ).length ) {
				window.localStorage.setItem( KEY, JSON.stringify( out ) );
			} else {
				window.localStorage.removeItem( KEY );
			}
		} catch ( e ) {}
	}

	/* ------------------------------------------------------------------
	 * Anpassungen der Seite
	 * ---------------------------------------------------------------- */

	function ensurePageCss() {
		if ( document.getElementById( 'mbaio-a11y-page-css' ) || ! cfg.pageCss ) {
			return;
		}
		var link = document.createElement( 'link' );
		link.rel = 'stylesheet';
		link.id = 'mbaio-a11y-page-css';
		link.href = cfg.pageCss;
		document.head.appendChild( link );
	}

	function applyClasses() {
		var keep = html.className.split( /\s+/ ).filter( function ( c ) {
			return c && 0 !== c.indexOf( 'mbaio-a11y-' );
		} );
		var add = [];
		Object.keys( state ).forEach( function ( key ) {
			var v = state[ key ];
			if ( true === v ) {
				add.push( 'mbaio-a11y-' + key );
			} else if ( v ) {
				add.push( 'mbaio-a11y-' + key + '-' + v );
			}
		} );
		if ( add.length ) {
			add.unshift( 'mbaio-a11y-on' );
			ensurePageCss();
		}
		html.className = keep.concat( add ).join( ' ' );
	}

	/* Schriftgröße: Elementor & Co. arbeiten meist mit festen Pixelwerten, daher wird jede
	 * Textstelle einzeln vergrößert (Originalgröße × Faktor). Gemessen wird immer bei Faktor 1,
	 * damit nichts doppelt wächst – auch bei nachgeladenen Inhalten (Popups, Slider). */
	var SKIP = /^(SCRIPT|STYLE|NOSCRIPT|TEMPLATE|IFRAME|BR|IMG|VIDEO|AUDIO|CANVAS|PICTURE|SOURCE|OBJECT|EMBED|LINK|META|HEAD)$/;
	var host = null;

	function textBearing( el ) {
		if ( /^(INPUT|TEXTAREA|SELECT|BUTTON)$/.test( el.tagName ) ) {
			return true;
		}
		for ( var n = el.firstChild; n; n = n.nextSibling ) {
			if ( 3 === n.nodeType && /\S/.test( n.nodeValue ) ) {
				return true;
			}
		}
		return false;
	}

	function acceptable( el ) {
		return 1 === el.nodeType && el !== host && 'http://www.w3.org/1999/xhtml' === el.namespaceURI && ! SKIP.test( el.tagName );
	}

	function collect( root, list ) {
		if ( ! acceptable( root ) ) {
			return;
		}
		if ( root !== document.body && ! root.mbaioFs && textBearing( root ) ) {
			list.push( root );
		}
		var walker = document.createTreeWalker( root, 1, {
			acceptNode: function ( node ) {
				return acceptable( node ) ? 1 : 2; // 1 = annehmen, 2 = mit Inhalt überspringen
			}
		} );
		var node;
		while ( ( node = walker.nextNode() ) ) {
			// Kopien bereits vergrößerter Elemente (z. B. von Slidern) haben das Attribut, aber nicht
			// die gemerkten Originalwerte – sie werden wie neue Elemente behandelt.
			if ( ! node.mbaioFs && textBearing( node ) ) {
				list.push( node );
			}
		}
	}

	function ours( value ) {
		return -1 !== String( value || '' ).indexOf( 'mbaio-fs' );
	}

	function unscale() {
		// Alle markierten Elemente – auch Kopien, die andere Skripte erzeugt haben.
		Array.prototype.forEach.call( document.querySelectorAll( '[data-mbaio-fs]' ), function ( el ) {
			var o = el.mbaioFs;
			if ( ! o ) {
				// Kopie: nur die eigene Schriftgröße entfernen.
				el.style.removeProperty( '--mbaio-fs-o' );
				if ( ours( el.style.getPropertyValue( 'font-size' ) ) ) {
					el.style.removeProperty( 'font-size' );
				}
				el.removeAttribute( 'data-mbaio-fs' );
				return;
			}
			el.style.removeProperty( '--mbaio-fs-o' );
			el.style.removeProperty( 'font-size' );
			el.style.removeProperty( 'line-height' );
			if ( o.fs ) {
				el.style.setProperty( 'font-size', o.fs, o.fsp );
			}
			if ( o.lh ) {
				el.style.setProperty( 'line-height', o.lh, o.lhp );
			}
			el.removeAttribute( 'data-mbaio-fs' );
			delete el.mbaioFs;
		} );
		html.style.removeProperty( '--mbaio-fs' );
	}

	function scale( roots ) {
		var factor = FS[ state.fs ] || 1;
		if ( 1 === factor ) {
			unscale();
			return;
		}
		var list = [];
		( roots || [ document.body ] ).forEach( function ( root ) {
			collect( root, list );
		} );
		if ( ! list.length ) {
			html.style.setProperty( '--mbaio-fs', String( factor ) );
			return;
		}
		// Messen bei Faktor 1 (bereits vergrößerte Stellen zeigen dann ihre Originalgröße).
		html.style.setProperty( '--mbaio-fs', '1' );
		var data = list.map( function ( el ) {
			var cs = window.getComputedStyle( el );
			var size = parseFloat( cs.fontSize );
			var lh = String( cs.lineHeight );
			return [ el, size, /px$/.test( lh ) && size ? parseFloat( lh ) / size : 0 ];
		} );
		data.forEach( function ( d ) {
			var el = d[ 0 ];
			if ( ! d[ 1 ] ) {
				return;
			}
			var copied = el.hasAttribute( 'data-mbaio-fs' );
			el.mbaioFs = {
				fs: ours( el.style.getPropertyValue( 'font-size' ) ) ? '' : el.style.getPropertyValue( 'font-size' ),
				fsp: el.style.getPropertyPriority( 'font-size' ),
				lh: copied ? '' : el.style.getPropertyValue( 'line-height' ),
				lhp: el.style.getPropertyPriority( 'line-height' )
			};
			el.setAttribute( 'data-mbaio-fs', '' );
			el.style.setProperty( '--mbaio-fs-o', d[ 1 ] + 'px' );
			el.style.setProperty( 'font-size', 'calc(var(--mbaio-fs-o) * var(--mbaio-fs, 1))', 'important' );
			// Feste Zeilenhöhen in Pixeln mitwachsen lassen (sonst überlappen Zeilen).
			if ( d[ 2 ] && ! el.mbaioFs.lh ) {
				el.style.setProperty( 'line-height', String( Math.round( d[ 2 ] * 1000 ) / 1000 ) );
			}
		} );
		html.style.setProperty( '--mbaio-fs', String( factor ) );
	}

	var pending = [];
	var timer = null;
	var observer = window.MutationObserver ? new window.MutationObserver( function ( records ) {
		records.forEach( function ( r ) {
			Array.prototype.forEach.call( r.addedNodes, function ( n ) {
				if ( 1 === n.nodeType && n !== host ) {
					pending.push( n );
				}
			} );
		} );
		if ( pending.length && ! timer ) {
			timer = window.setTimeout( function () {
				var nodes = pending.filter( function ( n ) {
					return n.isConnected;
				} );
				pending = [];
				timer = null;
				if ( state.fs ) {
					scale( nodes );
				}
			}, 120 );
		}
	} ) : null;

	var appliedFs = 0;
	function applyScale( force ) {
		if ( ! force && appliedFs === state.fs ) {
			return;
		}
		appliedFs = state.fs;
		if ( state.fs ) {
			unscale();
			scale();
			if ( observer ) {
				observer.observe( document.body, { childList: true, subtree: true } );
			}
		} else {
			if ( observer ) {
				observer.disconnect();
			}
			unscale();
		}
	}

	/* Neu messen, wenn sich das Layout ändert (Elementor-Breakpoints, clamp()/vw-Schriften)
	 * oder nachgeladenes CSS greift. Nur bei geänderter Breite – die Adressleiste auf
	 * Smartphones ändert ständig die Höhe. */
	var lastWidth = window.innerWidth;
	var resizeTimer = null;
	window.addEventListener( 'resize', function () {
		if ( ! state.fs || window.innerWidth === lastWidth ) {
			return;
		}
		lastWidth = window.innerWidth;
		window.clearTimeout( resizeTimer );
		resizeTimer = window.setTimeout( function () {
			applyScale( true );
		}, 250 );
	} );
	window.addEventListener( 'load', function () {
		if ( state.fs ) {
			applyScale( true );
		}
		if ( state.noimg ) {
			applyNoImages();
		}
	} );

	/* Bilder ausblenden: Hintergrundbilder nur dort entfernen, wo wirklich ein Bild ist
	 * (Verläufe bleiben), und eine ruhige Fläche passend zur Textfarbe setzen, damit
	 * weiße Schrift auf einem Foto nicht plötzlich auf Weiß steht. */
	function applyNoImages() {
		Array.prototype.forEach.call( document.querySelectorAll( '[data-mbaio-noimg]' ), function ( node ) {
			node.removeAttribute( 'data-mbaio-noimg' );
		} );
		if ( ! state.noimg ) {
			return;
		}
		var marks = [];
		Array.prototype.forEach.call( document.body.getElementsByTagName( '*' ), function ( node ) {
			if ( node === host ) {
				return;
			}
			var cs = window.getComputedStyle( node );
			if ( -1 !== cs.backgroundImage.indexOf( 'url(' ) ) {
				var m = /rgba?\(([\d.]+),\s*([\d.]+),\s*([\d.]+)/.exec( cs.color );
				var light = m ? ( 0.299 * m[ 1 ] + 0.587 * m[ 2 ] + 0.114 * m[ 3 ] ) > 150 : false;
				marks.push( [ node, light ? 'dark' : 'light' ] );
			}
		} );
		marks.forEach( function ( mark ) {
			mark[ 0 ].setAttribute( 'data-mbaio-noimg', mark[ 1 ] );
		} );
	}

	/* Animationen: Videos, Slider und Smooth Scroll anhalten. */
	var stopped = [];
	function applyCalm() {
		if ( state.calm ) {
			document.dispatchEvent( new window.CustomEvent( 'mbaio:a11y-calm' ) );
			Array.prototype.forEach.call( document.querySelectorAll( 'video' ), function ( v ) {
				if ( ! v.paused && ( v.autoplay || v.muted || v.loop ) && stopped.indexOf( v ) === -1 ) {
					v.pause();
					stopped.push( v );
				}
			} );
			Array.prototype.forEach.call( document.querySelectorAll( '.swiper, .swiper-container' ), function ( el ) {
				var s = el.swiper;
				if ( s && s.autoplay && s.autoplay.running ) {
					s.autoplay.stop();
					stopped.push( s );
				}
			} );
		} else {
			stopped.forEach( function ( item ) {
				try {
					if ( item.play ) {
						var p = item.play();
						if ( p && p.catch ) {
							p.catch( function () {} );
						}
					} else if ( item.autoplay ) {
						item.autoplay.start();
					}
				} catch ( e ) {}
			} );
			stopped = [];
		}
	}

	/* Lesehilfe-Linie und Lesemaske folgen dem Mauszeiger. */
	var guideEl = null;
	var maskTop = null;
	var maskBottom = null;
	var pointerY = Math.round( window.innerHeight / 2 );
	var BAND = 60;

	function placeOverlays() {
		if ( guideEl ) {
			guideEl.style.top = pointerY + 'px';
		}
		if ( maskTop ) {
			maskTop.style.height = Math.max( 0, pointerY - BAND ) + 'px';
			maskBottom.style.height = Math.max( 0, window.innerHeight - pointerY - BAND ) + 'px';
		}
	}

	function onPointer( event ) {
		pointerY = event.clientY;
		window.requestAnimationFrame( placeOverlays );
	}

	function applyOverlays() {
		guideEl.hidden = ! state.guide;
		maskTop.hidden = ! state.mask;
		maskBottom.hidden = ! state.mask;
		if ( state.guide || state.mask ) {
			document.addEventListener( 'pointermove', onPointer, { passive: true } );
			window.addEventListener( 'resize', placeOverlays );
			placeOverlays();
		} else {
			document.removeEventListener( 'pointermove', onPointer );
			window.removeEventListener( 'resize', placeOverlays );
		}
	}

	var appliedNoimg = false;
	function applyAll() {
		applyClasses();
		applyScale();
		if ( appliedNoimg !== state.noimg ) {
			appliedNoimg = state.noimg;
			applyNoImages();
		}
		applyCalm();
		applyOverlays();
		updateControls();
	}

	/* ------------------------------------------------------------------
	 * Oberfläche
	 * ---------------------------------------------------------------- */

	var ICONS = {
		close: '<path d="M6 6l12 12M18 6L6 18"/>',
		plus: '<path d="M12 5v14M5 12h14"/>',
		minus: '<path d="M5 12h14"/>',
		check: '<path d="M6.5 12.5l3.5 3.5 7.5-8" stroke-width="2.4"/>',
		reset: '<path d="M4.5 12a7.5 7.5 0 1 0 2.2-5.3"/><path d="M4.5 4.5v4h4"/>',
		back: '<path d="M14.5 6l-6 6 6 6"/>',
		font: '<path d="M3 19l5-14 5 14"/><path d="M5 14.5h6"/><path d="M15.5 11.5a3 3 0 0 1 5.5 1.6V19"/><circle cx="18" cy="16.3" r="2.7"/>',
		align: '<path d="M4 6h16M4 10h10M4 14h16M4 18h10"/>',
		links: '<path d="M10 14a4 4 0 0 0 5.7 0l3-3a4 4 0 0 0-5.7-5.7l-1 1"/><path d="M14 10a4 4 0 0 0-5.7 0l-3 3a4 4 0 0 0 5.7 5.7l1-1"/>',
		headings: '<path d="M6 5v14M16 5v14M6 12h10"/><path d="M19.5 10.5l1.5-1v9.5"/>',
		guide: '<path d="M3 10h18v4H3z"/><path d="M5 6h14M5 18h14" opacity=".5"/>',
		mask: '<path d="M3 4h18v5H3zM3 15h18v5H3z"/><path d="M6 12h12" opacity=".5"/>',
		cursor: '<path d="M6 3l13 7-6 1.8L10.5 18z"/>',
		structure: '<path d="M9 6h11M9 12h11M9 18h11"/><path d="M4 6h.01M4 12h.01M4 18h.01" stroke-width="3"/>',
		calm: '<circle cx="12" cy="12" r="9"/><path d="M10 9v6M14 9v6"/>',
		noimg: '<rect x="3.5" y="5" width="17" height="14" rx="2"/><path d="M3.5 16l5-5 4 4 2-2 6 6"/><path d="M3 3l18 18"/>',
		cStandard: '<circle cx="12" cy="12" r="9"/>',
		cHigh: '<circle cx="12" cy="12" r="9" stroke-width="2.6"/><path d="M12 3a9 9 0 0 1 0 18z" fill="currentColor"/>',
		cDark: '<path d="M20 14.5A8.5 8.5 0 1 1 9.5 4a6.5 6.5 0 0 0 10.5 10.5z"/>',
		cLight: '<circle cx="12" cy="12" r="4"/><path d="M12 2.5v2M12 19.5v2M2.5 12h2M19.5 12h2M5.3 5.3l1.4 1.4M17.3 17.3l1.4 1.4M5.3 18.7l1.4-1.4M17.3 6.7l1.4-1.4"/>',
		cGray: '<circle cx="12" cy="12" r="9"/><path d="M12 3v18M7 5.5v13M17 5.5v13" opacity=".6"/>',
		cInvert: '<rect x="3" y="3" width="18" height="18" rx="4"/><path d="M3 21L21 3v14a4 4 0 0 1-4 4z" fill="currentColor"/>'
	};

	function svg( name ) {
		return '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">' + ( ICONS[ name ] || '' ) + '</svg>';
	}

	function el( tag, attrs, children ) {
		var node = document.createElement( tag );
		Object.keys( attrs || {} ).forEach( function ( key ) {
			if ( 'text' === key ) {
				node.textContent = attrs[ key ];
			} else if ( 'svg' === key ) {
				node.insertAdjacentHTML( 'afterbegin', svg( attrs[ key ] ) );
			} else if ( 'cls' === key ) {
				node.className = attrs[ key ];
			} else if ( false !== attrs[ key ] && null !== attrs[ key ] ) {
				node.setAttribute( key, attrs[ key ] );
			}
		} );
		( children || [] ).forEach( function ( child ) {
			if ( child ) {
				node.appendChild( 'string' === typeof child ? document.createTextNode( child ) : child );
			}
		} );
		return node;
	}

	function fmt( text, args ) {
		var i = 0;
		return String( text || '' ).replace( /%(\d)\$s|%s/g, function ( m, n ) {
			return String( args[ n ? n - 1 : i++ ] );
		} );
	}

	host = el( 'div', { id: 'mbaio-a11y', 'data-lenis-prevent': '' } );
	// Grundstil sofort (vor dem Laden des Stylesheets), damit nichts im Seitenfluss landet.
	host.style.cssText = String( cfg.vars || '' ) + 'position:fixed;inset:0;pointer-events:none;z-index:2147483000;';
	var shadow = host.attachShadow( { mode: 'open' } );

	var root = el( 'div', { cls: 'pos-' + ( cfg.position || 'bottom-left' ) } );
	root.style.visibility = 'hidden';
	var css = el( 'link', { rel: 'stylesheet', href: cfg.css } );
	css.addEventListener( 'load', function () {
		root.style.visibility = '';
	} );
	css.addEventListener( 'error', function () {
		root.style.visibility = '';
	} );
	shadow.appendChild( css );
	shadow.appendChild( root );

	var status = el( 'div', { cls: 'sr', role: 'status', 'aria-live': 'polite' } );

	function announce( message ) {
		status.textContent = '';
		window.setTimeout( function () {
			status.textContent = message;
		}, 60 );
	}

	/* Button */
	var trigger = el( 'button', { type: 'button', cls: 'trigger', 'aria-expanded': 'false', 'aria-controls': 'mbaio-a11y-panel' } );
	trigger.insertAdjacentHTML( 'afterbegin', String( cfg.icon || '' ) );
	var dot = el( 'span', { cls: 'active-dot', 'aria-hidden': 'true', hidden: '' } );
	trigger.appendChild( dot );

	/* Panel */
	var title = el( 'h2', { id: 'mbaio-a11y-title', tabindex: '-1', text: t.title } );
	var closeBtn = el( 'button', { type: 'button', cls: 'icon-btn', svg: 'close' }, [ el( 'span', { cls: 'sr', text: t.close } ) ] );
	var body = el( 'div', { cls: 'body' } );
	var resetBtn = el( 'button', { type: 'button', cls: 'reset', svg: 'reset' }, [ t.reset ] );
	var panel = el( 'div', { cls: 'panel', id: 'mbaio-a11y-panel', role: 'dialog', 'aria-modal': 'false', 'aria-labelledby': 'mbaio-a11y-title', hidden: '' }, [
		el( 'div', { cls: 'head' }, [ title, closeBtn ] ),
		body,
		el( 'div', { cls: 'foot' }, [ resetBtn ] )
	] );

	var mainView = el( 'div' );
	var structView = el( 'div', { hidden: '' } );
	body.appendChild( mainView );
	body.appendChild( structView );

	guideEl = el( 'div', { cls: 'guide', 'aria-hidden': 'true', hidden: '' } );
	maskTop = el( 'div', { cls: 'mask mask--top', 'aria-hidden': 'true', hidden: '' } );
	maskBottom = el( 'div', { cls: 'mask mask--bottom', 'aria-hidden': 'true', hidden: '' } );

	root.appendChild( maskTop );
	root.appendChild( maskBottom );
	root.appendChild( guideEl );
	root.appendChild( trigger );
	root.appendChild( panel );
	root.appendChild( status );

	mainView.appendChild( el( 'p', { cls: 'intro', text: t.intro } ) );

	var controls = [];

	/* Stufen */
	function stepper( key, label, values ) {
		var value = el( 'span', { cls: 'step__value' } );
		var minus = el( 'button', { type: 'button', svg: 'minus' }, [ el( 'span', { cls: 'sr', text: ( 'fs' === key ? t.smaller : t.less ) + ': ' + label } ) ] );
		var plus = el( 'button', { type: 'button', svg: 'plus' }, [ el( 'span', { cls: 'sr', text: ( 'fs' === key ? t.larger : t.more ) + ': ' + label } ) ] );
		var row = el( 'div', { cls: 'step', role: 'group', 'aria-label': label }, [ el( 'span', { cls: 'step__label', 'aria-hidden': 'true', text: label } ), minus, value, plus ] );
		function change( delta ) {
			var next = Math.max( 0, Math.min( MAX[ key ], state[ key ] + delta ) );
			if ( next === state[ key ] ) {
				return;
			}
			state[ key ] = next;
			save();
			applyAll();
			announce( fmt( t.changed, [ label, values[ next ] ] ) );
		}
		minus.addEventListener( 'click', function () {
			change( -1 );
		} );
		plus.addEventListener( 'click', function () {
			change( 1 );
		} );
		controls.push( function () {
			value.textContent = values[ state[ key ] ];
			// aria-disabled statt disabled: Der Fokus bleibt auf dem Button.
			minus.setAttribute( 'aria-disabled', 0 === state[ key ] ? 'true' : 'false' );
			plus.setAttribute( 'aria-disabled', MAX[ key ] === state[ key ] ? 'true' : 'false' );
			row.classList.toggle( 'is-on', state[ key ] > 0 );
		} );
		return row;
	}

	/* Schalter-Kacheln */
	function tile( key, label, icon, wide ) {
		var button = el( 'button', { type: 'button', cls: 'tile' + ( wide ? ' tile--wide' : '' ), 'aria-pressed': 'false', svg: icon }, [
			el( 'span', { text: label } ),
			el( 'span', { cls: 'check', 'aria-hidden': 'true', svg: 'check' } )
		] );
		button.addEventListener( 'click', function () {
			state[ key ] = ! state[ key ];
			save();
			applyAll();
		} );
		controls.push( function () {
			button.setAttribute( 'aria-pressed', state[ key ] ? 'true' : 'false' );
		} );
		return button;
	}

	function group( heading, nodes ) {
		var id = 'mbaio-a11y-g' + ( mainView.children.length );
		var section = el( 'section', { cls: 'group', 'aria-labelledby': id }, [ el( 'h3', { id: id, text: heading } ) ] );
		nodes.forEach( function ( n ) {
			section.appendChild( n );
		} );
		mainView.appendChild( section );
	}

	var levels = [ t.standard, t.level1, t.level2, t.level3 ];

	/* Lesbarkeit */
	var readNodes = [];
	if ( has( 'font_size' ) ) {
		readNodes.push( stepper( 'fs', t.fontSize, FS.map( function ( f ) {
			return Math.round( f * 100 ) + ' %';
		} ) ) );
	}
	if ( has( 'line_height' ) ) {
		readNodes.push( stepper( 'lh', t.lineHeight, levels ) );
	}
	if ( has( 'letter_spacing' ) ) {
		readNodes.push( stepper( 'ls', t.spacing, levels ) );
	}
	var readTiles = [];
	if ( has( 'readable_font' ) ) {
		readTiles.push( tile( 'font', t.readable, 'font' ) );
	}
	if ( has( 'align_left' ) ) {
		readTiles.push( tile( 'align', t.alignLeft, 'align' ) );
	}
	if ( readTiles.length ) {
		readNodes.push( el( 'div', { cls: 'tiles' }, readTiles ) );
	}
	if ( readNodes.length ) {
		group( t.groupRead, readNodes );
	}

	/* Kontrast & Farben (Optionsfelder: genau ein Modus) */
	if ( has( 'contrast' ) ) {
		var modes = [ [ '', t.cStandard, 'cStandard' ], [ 'high', t.cHigh, 'cHigh' ], [ 'dark', t.cDark, 'cDark' ], [ 'light', t.cLight, 'cLight' ], [ 'gray', t.cGray, 'cGray' ], [ 'invert', t.cInvert, 'cInvert' ] ];
		var radios = [];
		var grid = el( 'div', { cls: 'tiles' } );
		modes.forEach( function ( m, i ) {
			var id = 'mbaio-a11y-c' + i;
			var input = el( 'input', { type: 'radio', name: 'mbaio-a11y-contrast', id: id, value: m[ 0 ] } );
			var label = el( 'label', { for: id, cls: 'tile', svg: m[ 2 ] }, [ el( 'span', { text: m[ 1 ] } ), el( 'span', { cls: 'check', 'aria-hidden': 'true', svg: 'check' } ) ] );
			input.addEventListener( 'change', function () {
				if ( input.checked ) {
					state.contrast = m[ 0 ];
					save();
					applyAll();
				}
			} );
			radios.push( input );
			grid.appendChild( el( 'div', { cls: 'radio' }, [ input, label ] ) );
		} );
		controls.push( function () {
			radios.forEach( function ( r ) {
				r.checked = r.value === state.contrast;
			} );
		} );
		var fieldset = el( 'fieldset', { cls: 'group' }, [ el( 'legend', { text: t.groupContr } ), grid ] );
		mainView.appendChild( fieldset );
	}

	/* Orientierung */
	var orient = [];
	if ( has( 'links' ) ) {
		orient.push( tile( 'links', t.links, 'links' ) );
	}
	if ( has( 'headings' ) ) {
		orient.push( tile( 'headings', t.headings, 'headings' ) );
	}
	if ( has( 'reading_guide' ) ) {
		orient.push( tile( 'guide', t.guide, 'guide' ) );
	}
	if ( has( 'reading_mask' ) ) {
		orient.push( tile( 'mask', t.mask, 'mask' ) );
	}
	if ( has( 'big_cursor' ) ) {
		orient.push( tile( 'cursor', t.cursor, 'cursor' ) );
	}
	if ( has( 'page_structure' ) ) {
		var structBtn = el( 'button', { type: 'button', cls: 'tile', 'data-structure': '', svg: 'structure' }, [ el( 'span', { text: t.structure } ) ] );
		structBtn.addEventListener( 'click', showStructure );
		orient.push( structBtn );
	}
	if ( orient.length ) {
		group( t.groupOrient, [ el( 'div', { cls: 'tiles' }, orient ) ] );
	}

	/* Ruhe */
	var calmTiles = [];
	if ( has( 'stop_animations' ) ) {
		calmTiles.push( tile( 'calm', t.calm, 'calm' ) );
	}
	if ( has( 'hide_images' ) ) {
		calmTiles.push( tile( 'noimg', t.noImages, 'noimg' ) );
	}
	if ( calmTiles.length ) {
		group( t.groupCalm, [ el( 'div', { cls: 'tiles' }, calmTiles ) ] );
	}

	function updateControls() {
		controls.forEach( function ( fn ) {
			fn();
		} );
		var active = anyActive();
		dot.hidden = ! active;
		trigger.setAttribute( 'aria-label', t.open );
	}

	/* Seitenübersicht */
	function visible( node ) {
		return node.getClientRects().length > 0 && ! node.closest( '[aria-hidden="true"], [hidden]' );
	}

	/* Höhe fester/sticky Kopfbereiche oben (damit das Ziel nicht darunter verschwindet). */
	function topOffset() {
		var bottom = 0;
		var nodes = document.elementsFromPoint ? document.elementsFromPoint( window.innerWidth / 2, 4 ) : [];
		nodes.forEach( function ( node ) {
			for ( var n = node; n && n !== document.body && n !== html; n = n.parentElement ) {
				if ( n === host ) {
					return;
				}
				var pos = window.getComputedStyle( n ).position;
				if ( 'fixed' === pos || 'sticky' === pos ) {
					var r = n.getBoundingClientRect();
					if ( r.top <= 4 && r.bottom < window.innerHeight / 2 ) {
						bottom = Math.max( bottom, r.bottom );
					}
					return;
				}
			}
		} );
		return Math.round( bottom );
	}

	function jumpTo( target ) {
		closePanel( false );
		var added = false;
		if ( ! target.hasAttribute( 'tabindex' ) && ! /^(A|BUTTON|INPUT|SELECT|TEXTAREA)$/.test( target.tagName ) ) {
			target.setAttribute( 'tabindex', '-1' );
			added = true;
		}
		var reduce = state.calm || ( window.matchMedia && window.matchMedia( '(prefers-reduced-motion: reduce)' ).matches );
		var before = target.style.scrollMarginTop;
		target.style.scrollMarginTop = ( topOffset() + 12 ) + 'px';
		target.scrollIntoView( { block: 'start', behavior: reduce ? 'auto' : 'smooth' } );
		try {
			target.focus( { preventScroll: true } );
		} catch ( e ) {
			target.focus();
		}
		window.setTimeout( function () {
			target.style.scrollMarginTop = before;
		}, 1500 );
		if ( added ) {
			target.addEventListener( 'blur', function () {
				target.removeAttribute( 'tabindex' );
			}, { once: true } );
		}
	}

	function showStructure() {
		structView.textContent = '';
		var back = el( 'button', { type: 'button', cls: 'tile tile--wide', svg: 'back' }, [ el( 'span', { text: t.back } ) ] );
		back.addEventListener( 'click', showMain );
		var heading = el( 'h3', { cls: 'group-title', tabindex: '-1', text: t.structure } );
		structView.appendChild( back );
		structView.appendChild( el( 'div', { cls: 'group' }, [ heading, el( 'p', { cls: 'intro', text: t.structIntro } ) ] ) );

		var list = el( 'ul', { cls: 'struct-list' } );
		var main = document.querySelector( 'main, [role="main"]' );
		if ( main && visible( main ) ) {
			var mainBtn = el( 'button', { type: 'button', text: t.mainContent } );
			mainBtn.addEventListener( 'click', function () {
				jumpTo( main );
			} );
			list.appendChild( el( 'li', {}, [ mainBtn ] ) );
		}
		var count = 0;
		Array.prototype.forEach.call( document.querySelectorAll( 'h1, h2, h3, h4' ), function ( h ) {
			var text = ( h.textContent || '' ).replace( /\s+/g, ' ' ).trim();
			if ( ! text || ! visible( h ) || count >= 60 ) {
				return;
			}
			count++;
			var level = parseInt( h.tagName.slice( 1 ), 10 );
			var btn = el( 'button', { type: 'button' }, [ el( 'small', { text: h.tagName } ), text.length > 90 ? text.slice( 0, 88 ) + '…' : text ] );
			btn.addEventListener( 'click', function () {
				jumpTo( h );
			} );
			list.appendChild( el( 'li', { cls: 'lvl-' + level }, [ btn ] ) );
		} );
		if ( ! count ) {
			structView.appendChild( el( 'p', { cls: 'intro', text: t.structEmpty } ) );
		}
		structView.appendChild( list );
		mainView.hidden = true;
		structView.hidden = false;
		body.scrollTop = 0;
		heading.focus();
	}

	function showMain() {
		structView.hidden = true;
		mainView.hidden = false;
		var again = mainView.querySelector( '[data-structure]' );
		if ( again ) {
			again.focus();
		}
	}

	/* Öffnen und Schließen */
	function outside( event ) {
		var path = event.composedPath ? event.composedPath() : [];
		if ( path.indexOf( host ) === -1 ) {
			closePanel( false );
		}
	}

	function openPanel() {
		panel.hidden = false;
		trigger.setAttribute( 'aria-expanded', 'true' );
		structView.hidden = true;
		mainView.hidden = false;
		title.focus();
		document.addEventListener( 'pointerdown', outside, true );
	}

	function closePanel( returnFocus ) {
		if ( panel.hidden ) {
			return;
		}
		panel.hidden = true;
		trigger.setAttribute( 'aria-expanded', 'false' );
		document.removeEventListener( 'pointerdown', outside, true );
		if ( returnFocus ) {
			trigger.focus();
		}
	}

	trigger.addEventListener( 'click', function () {
		if ( panel.hidden ) {
			openPanel();
		} else {
			closePanel( true );
		}
	} );
	closeBtn.addEventListener( 'click', function () {
		closePanel( true );
	} );
	document.addEventListener( 'keydown', function ( event ) {
		if ( 'Escape' === event.key && ! panel.hidden ) {
			event.preventDefault();
			event.stopPropagation();
			closePanel( true );
		}
	} );
	// Verlässt der Fokus das Widget (Tab), schließt sich das Panel, damit es nichts verdeckt.
	shadow.addEventListener( 'focusout', function ( event ) {
		var next = event.relatedTarget;
		if ( next && ! shadow.contains( next ) && next !== host ) {
			closePanel( false );
		}
	} );
	resetBtn.addEventListener( 'click', function () {
		Object.keys( DEFAULTS ).forEach( function ( key ) {
			state[ key ] = DEFAULTS[ key ];
		} );
		save();
		applyAll();
		announce( t.resetDone );
	} );

	/* Start */
	document.body.appendChild( host );
	applyAll();
	if ( state.calm ) {
		// Slider und Videos starten oft erst nach dem Laden.
		window.addEventListener( 'load', function () {
			window.setTimeout( applyCalm, 400 );
		} );
	}
}() );
