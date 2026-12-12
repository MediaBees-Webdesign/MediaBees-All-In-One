/**
 * MediaBees All In One – Back to Top: Fortschritt im Ring, Ein-/Ausblenden, Klick nach oben.
 */
( function () {
	'use strict';

	var btn = document.getElementById( 'mbaio-btt' );
	if ( ! btn ) {
		return;
	}

	var showAfter = parseInt( btn.getAttribute( 'data-show-after' ), 10 ) || 0;
	var reducedOs = window.matchMedia && window.matchMedia( '(prefers-reduced-motion: reduce)' ).matches;
	// Auch „Animationen stoppen“ im Barrierefreiheits-Widget beachten (kann sich jederzeit ändern).
	function isReduced() {
		return reducedOs || document.documentElement.classList.contains( 'mbaio-a11y-calm' );
	}
	var ticking = false;

	function update() {
		ticking = false;
		var doc = document.documentElement;
		var y = window.scrollY || doc.scrollTop || 0;
		var max = Math.max( 1, doc.scrollHeight - window.innerHeight );
		var progress = Math.min( 1, Math.max( 0, y / max ) );
		btn.style.setProperty( '--mbaio-btt-offset', String( 100 - progress * 100 ) );

		var visible = y > showAfter && doc.scrollHeight > window.innerHeight;
		if ( visible !== btn.classList.contains( 'is-visible' ) ) {
			// Beim Ausblenden den Fokus nicht im unsichtbaren Button lassen.
			if ( ! visible && document.activeElement === btn ) {
				btn.blur();
			}
			btn.classList.toggle( 'is-visible', visible );
		}
	}

	function onScroll() {
		if ( ! ticking ) {
			ticking = true;
			window.requestAnimationFrame( update );
		}
	}

	/* Nach dem Hochscrollen den Tastaturfokus an den Seitenanfang setzen. */
	function focusTop() {
		var target = document.querySelector( '.skip-link, a[href]:not([tabindex="-1"]), button:not([disabled]), [tabindex="0"]' );
		if ( target && target !== btn && target.focus ) {
			target.focus( { preventScroll: true } );
		}
	}

	btn.addEventListener( 'click', function () {
		var keyboard = document.activeElement === btn && btn.matches( ':focus-visible' );
		if ( window.mbaioLenis && typeof window.mbaioLenis.scrollTo === 'function' ) {
			// Modul „Smooth Scroll“ aktiv: dessen weiche Bewegung nutzen.
			window.mbaioLenis.scrollTo( 0, {
				onComplete: function () {
					if ( keyboard ) {
						focusTop();
					}
				}
			} );
			return;
		}
		window.scrollTo( { top: 0, behavior: isReduced() ? 'auto' : 'smooth' } );
		if ( keyboard ) {
			window.setTimeout( focusTop, isReduced() ? 0 : 600 );
		}
	} );

	window.addEventListener( 'scroll', onScroll, { passive: true } );
	window.addEventListener( 'resize', onScroll, { passive: true } );
	update();
}() );
