/**
 * MediaBees All-In-One – Modul-Leiste: Schalter (speichern sofort), Patchnotes,
 * aufklappbare Leiste auf kleinen Bildschirmen und Scrollposition beim Seitenwechsel.
 * Ohne JavaScript sind alle Module sichtbar und der Button „Module speichern“ speichert.
 */
( function () {
	'use strict';

	var nav = document.getElementById( 'mbaio-nav' );
	var form = document.getElementById( 'mbaio-nav-form' );
	var cfg = window.mbaioNav || {};
	if ( ! nav || ! form ) {
		return;
	}

	function store( key, value ) {
		try {
			if ( null === value ) {
				window.sessionStorage.removeItem( key );
			} else {
				window.sessionStorage.setItem( key, value );
			}
		} catch ( e ) {}
	}

	/* Feste Leiste genau über ihrer Spalte ausrichten (WP-Menü ein-/ausgeklappt) */
	var slot = nav.parentNode;
	function place() {
		if ( 'fixed' !== window.getComputedStyle( nav ).position ) {
			nav.style.removeProperty( '--mbaio-nav-left' );
			return;
		}
		nav.style.setProperty( '--mbaio-nav-left', Math.round( slot.getBoundingClientRect().left + window.scrollX ) + 'px' );
	}
	place();
	window.addEventListener( 'resize', place );
	window.addEventListener( 'load', place );
	if ( window.MutationObserver ) {
		new window.MutationObserver( place ).observe( document.body, { attributes: true, attributeFilter: [ 'class' ] } );
	}

	// Alte gespeicherte Suche (bis 1.61.1) entfernen.
	store( 'mbaio_nav_q', null );

	/* Scrollposition merken -------------------------------------------- */
	window.addEventListener( 'pagehide', function () {
		store( 'mbaio_nav_scroll', String( form.scrollTop ) );
	} );

	/* Patchnotes-Dialog ------------------------------------------------ */
	var dialog = document.getElementById( 'mbaio-changelog' );
	var opener = document.getElementById( 'mbaio-changelog-open' );
	if ( dialog && opener && 'function' === typeof dialog.showModal ) {
		opener.hidden = false;
		opener.addEventListener( 'click', function () {
			dialog.showModal();
		} );
		dialog.addEventListener( 'click', function ( event ) {
			if ( event.target === dialog || event.target.closest( '[data-mbaio-close]' ) ) {
				dialog.close();
			}
		} );
		dialog.addEventListener( 'close', function () {
			opener.focus();
		} );
	}

	/* Kleine Bildschirme: Leiste auf- und zuklappen -------------------- */
	var toggle = document.getElementById( 'mbaio-nav-toggle' );
	var panel = document.getElementById( 'mbaio-nav-panel' );
	if ( toggle && panel ) {
		nav.classList.add( 'has-toggle' );
		toggle.hidden = false;
		toggle.setAttribute( 'aria-label', cfg.open || '' );
		toggle.addEventListener( 'click', function () {
			var open = 'true' !== toggle.getAttribute( 'aria-expanded' );
			toggle.setAttribute( 'aria-expanded', open ? 'true' : 'false' );
			toggle.setAttribute( 'aria-label', open ? ( cfg.close || '' ) : ( cfg.open || '' ) );
			nav.classList.toggle( 'is-open', open );
		} );
	}

	/* Schalter --------------------------------------------------------- */
	var items = Array.prototype.slice.call( form.querySelectorAll( '.mbaio-nav__item' ) );
	var live = document.getElementById( 'mbaio-nav-status' );
	function say( message ) {
		if ( ! live ) {
			return;
		}
		live.textContent = '';
		window.setTimeout( function () {
			live.textContent = message;
		}, 50 );
	}

	function setBadge( item, badge ) {
		var link = item.querySelector( '.mbaio-nav__link' );
		Array.prototype.forEach.call( item.querySelectorAll( '.mbaio-nav__count, .mbaio-nav__dot' ), function ( el ) {
			el.parentNode.removeChild( el );
		} );
		if ( ! link || ! badge || ! badge.label ) {
			return;
		}
		var el = document.createElement( 'span' );
		var sr = document.createElement( 'span' );
		sr.className = 'screen-reader-text';
		sr.textContent = ': ' + badge.label;
		el.title = badge.label;
		if ( 'count' === badge.type ) {
			var num = document.createElement( 'span' );
			el.className = 'mbaio-nav__count';
			num.setAttribute( 'aria-hidden', 'true' );
			num.textContent = badge.count > 99 ? '99+' : String( badge.count );
			el.appendChild( num );
		} else {
			el.className = 'mbaio-nav__dot';
		}
		el.appendChild( sr );
		link.appendChild( el );
	}

	function setOffText( item, on ) {
		var link = item.querySelector( '.mbaio-nav__link' );
		var name = link ? link.querySelector( '.mbaio-nav__name' ) : null;
		var old = link ? link.querySelector( '.mbaio-nav__off' ) : null;
		if ( old ) {
			old.parentNode.removeChild( old );
		}
		Array.prototype.forEach.call( link ? link.querySelectorAll( '.screen-reader-text' ) : [], function ( el ) {
			if ( el.textContent === cfg.off ) {
				el.parentNode.removeChild( el );
			}
		} );
		if ( ! on && name ) {
			var sr = document.createElement( 'span' );
			sr.className = 'screen-reader-text';
			sr.textContent = cfg.off || '';
			name.insertAdjacentElement( 'afterend', sr );
		}
	}

	if ( cfg.ajaxUrl && window.fetch ) {
		items.forEach( function ( item ) {
			var sw = item.querySelector( 'input.mbaio-switch' );
			if ( ! sw ) {
				return;
			}
			var busy = false;
			sw.addEventListener( 'click', function ( event ) {
				if ( busy ) {
					event.preventDefault();
				}
			} );
			sw.addEventListener( 'change', function () {
				var on = sw.checked;
				var body = new URLSearchParams();
				body.append( 'action', cfg.action );
				body.append( 'nonce', cfg.nonce );
				body.append( 'module', item.getAttribute( 'data-module' ) || sw.value );
				body.append( 'enabled', on ? '1' : '0' );
				busy = true;
				sw.setAttribute( 'aria-busy', 'true' );
				item.classList.add( 'is-saving' );

				window.fetch( cfg.ajaxUrl, {
					method: 'POST',
					credentials: 'same-origin',
					headers: { 'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8' },
					body: body.toString()
				} )
					.then( function ( response ) {
						return response.json().catch( function () {
							return null;
						} );
					} )
					.then( function ( json ) {
						if ( ! json || ! json.success ) {
							throw new Error( json && json.data && json.data.message ? json.data.message : ( cfg.failed || '' ) );
						}
						var data = json.data || {};
						item.classList.toggle( 'is-on', !! data.enabled );
						item.classList.toggle( 'is-off', ! data.enabled );
						setOffText( item, !! data.enabled );
						setBadge( item, data.enabled ? data.badge : null );
						say( data.message || '' );
						// Aktuelle Seite neu laden, damit Hinweise und Funktionen stimmen.
						if ( item.classList.contains( 'is-current' ) || document.body.classList.contains( 'mbaio-page-home' ) ) {
							window.setTimeout( function () {
								// Nicht reload(): Chrome liefert sonst die vorgeladene (alte) Fassung
								// der Seite erneut aus. Der Zusatz wird von WordPress wieder aus der
								// Adresszeile entfernt.
								var url = new URL( window.location.href );
								url.searchParams.set( 'mbaio-fresh', String( Date.now() ) );
								window.location.replace( url.toString() );
							}, 350 );
						}
					} )
					.catch( function ( error ) {
						sw.checked = ! on;
						say( error && error.message ? error.message : ( cfg.failed || '' ) );
						item.classList.add( 'has-error' );
						window.setTimeout( function () {
							item.classList.remove( 'has-error' );
						}, 2500 );
					} )
					.then( function () {
						busy = false;
						sw.removeAttribute( 'aria-busy' );
						item.classList.remove( 'is-saving' );
					} );
			} );
		} );
	}
}() );
