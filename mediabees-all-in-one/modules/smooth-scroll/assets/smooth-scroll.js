/**
 * MediaBees All In One – Smooth Scroll (Lenis).
 *
 * Mausrad und Touchpad werden von Lenis geglättet, Pfeiltasten/Bild auf/ab/Leertaste
 * und Ankerlinks von diesem Skript. Touch-Geräte scrollen nativ. Bei „Bewegung
 * reduzieren“ im Betriebssystem bleibt alles beim normalen Scrollen.
 */
( function () {
	'use strict';

	var cfg = window.mbaioSmoothScroll || {};

	if ( typeof window.Lenis !== 'function' ) {
		return;
	}
	if ( window.matchMedia && window.matchMedia( '(prefers-reduced-motion: reduce)' ).matches ) {
		return;
	}
	// Barrierefreiheits-Widget: „Animationen stoppen“ ist aktiv.
	if ( document.documentElement.classList.contains( 'mbaio-a11y-calm' ) ) {
		return;
	}

	/* Easing-Kurven (easings.net) – fest hinterlegt, kein eingegebener Code. */
	var EASINGS = {
		easeOutExpo: function ( t ) {
			return Math.min( 1, 1.001 - Math.pow( 2, -10 * t ) );
		},
		easeOutQuart: function ( t ) {
			return 1 - Math.pow( 1 - t, 4 );
		},
		easeOutCubic: function ( t ) {
			return 1 - Math.pow( 1 - t, 3 );
		},
		easeOutQuad: function ( t ) {
			return 1 - ( 1 - t ) * ( 1 - t );
		},
		easeOutSine: function ( t ) {
			return Math.sin( ( t * Math.PI ) / 2 );
		},
		easeOutCirc: function ( t ) {
			return Math.sqrt( 1 - Math.pow( t - 1, 2 ) );
		},
		easeInOutCubic: function ( t ) {
			return t < 0.5 ? 4 * t * t * t : 1 - Math.pow( -2 * t + 2, 3 ) / 2;
		},
		easeInOutQuart: function ( t ) {
			return t < 0.5 ? 8 * t * t * t * t : 1 - Math.pow( -2 * t + 2, 4 ) / 2;
		},
		easeInOutSine: function ( t ) {
			return -( Math.cos( Math.PI * t ) - 1 ) / 2;
		},
		linear: function ( t ) {
			return t;
		}
	};

	/* Bereiche mit eigenem Scrollen (Popups, Off-Canvas, Karten …) nicht glätten. */
	var PREVENT = '[data-lenis-prevent], .mbaio-no-smooth-scroll, .elementor-popup-modal .dialog-message, .elementor-lightbox, .mfp-wrap, .leaflet-container, .gm-style';

	var options = {
		autoRaf: true,
		smoothWheel: true,
		syncTouch: false,
		allowNestedScroll: true,
		autoToggle: true,
		anchors: false,
		wheelMultiplier: Number( cfg.wheelMultiplier ) || 1,
		prevent: function ( node ) {
			return !! ( node && node.matches && node.matches( PREVENT ) );
		}
	};

	if ( 'duration' === cfg.mode ) {
		options.duration = Number( cfg.duration ) || 1.2;
		options.easing = EASINGS[ cfg.easing ] || EASINGS.easeOutExpo;
	} else {
		options.lerp = Number( cfg.lerp ) || 0.1;
	}

	var lenis = new window.Lenis( options );
	window.mbaioLenis = lenis;
	var off = false;

	// Barrierefreiheits-Widget: „Animationen stoppen“ schaltet das Glätten sofort ab.
	document.addEventListener( 'mbaio:a11y-calm', function () {
		if ( off ) {
			return;
		}
		off = true;
		try {
			lenis.destroy();
		} catch ( e ) {}
		window.mbaioLenis = null;
	} );

	function clamp( value ) {
		return Math.max( 0, Math.min( value, lenis.limit ) );
	}

	function scrollBy( delta ) {
		lenis.scrollTo( clamp( lenis.targetScroll + delta ) );
	}

	/* Darf die Seite auf die Taste reagieren, oder gehört sie einem Bedienelement? */
	function isInteractive( el ) {
		if ( ! el || el === document.body || el === document.documentElement ) {
			return false;
		}
		if ( el.isContentEditable ) {
			return true;
		}
		if ( el.closest && el.closest( 'input, textarea, select, button, summary, video, audio, iframe, [contenteditable=""], [contenteditable="true"], [role="slider"], [role="spinbutton"], [role="listbox"], [role="menu"], [role="menubar"], [role="tablist"], [role="radiogroup"], [role="combobox"], [role="grid"], [role="tree"], [role="dialog"], ' + PREVENT ) ) {
			return true;
		}
		return false;
	}

	/* Steht der Fokus in einem eigenen Scrollbereich, scrollt der Browser diesen selbst. */
	function inScrollableBox( el ) {
		while ( el && el !== document.body && el !== document.documentElement ) {
			if ( el.scrollHeight > el.clientHeight + 1 ) {
				var style = window.getComputedStyle( el );
				if ( /(auto|scroll)/.test( style.overflowY ) ) {
					return true;
				}
			}
			el = el.parentElement;
		}
		return false;
	}

	/* Tastatur ------------------------------------------------------------- */
	if ( cfg.keyboard ) {
		window.addEventListener( 'keydown', function ( event ) {
			if ( off || event.defaultPrevented || event.altKey || event.ctrlKey || event.metaKey || lenis.isStopped ) {
				return;
			}
			// Umschalt + Pfeil gehört zur Textauswahl.
			if ( event.shiftKey && 0 === String( event.key ).indexOf( 'Arrow' ) ) {
				return;
			}
			var active = document.activeElement;
			if ( isInteractive( event.target ) || isInteractive( active ) || inScrollableBox( active ) ) {
				return;
			}

			var page = window.innerHeight * 0.85;
			var delta = null;

			switch ( event.key ) {
				case 'ArrowDown':
					delta = 100;
					break;
				case 'ArrowUp':
					delta = -100;
					break;
				case 'PageDown':
					delta = page;
					break;
				case 'PageUp':
					delta = -page;
					break;
				case ' ':
				case 'Spacebar':
					delta = event.shiftKey ? -page : page;
					break;
				case 'Home':
					event.preventDefault();
					lenis.scrollTo( 0 );
					return;
				case 'End':
					event.preventDefault();
					lenis.scrollTo( lenis.limit );
					return;
			}

			if ( null !== delta ) {
				event.preventDefault();
				scrollBy( delta );
			}
		} );
	}

	/* Ankerlinks ----------------------------------------------------------- */
	if ( cfg.anchors ) {
		// Im Bubbling auf window: Andere Skripte (z. B. Elementor-Menüanker, Tabs) haben
		// zuerst reagiert – hat eines davon den Klick übernommen, bleibt es dabei.
		window.addEventListener( 'click', function ( event ) {
			if ( off || event.defaultPrevented || 0 !== event.button || event.altKey || event.ctrlKey || event.metaKey || event.shiftKey ) {
				return;
			}
			var link = event.target && event.target.closest ? event.target.closest( 'a[href*="#"]' ) : null;
			if ( ! link || link.target && '_self' !== link.target || link.hasAttribute( 'download' ) ) {
				return;
			}
			if ( link.matches( '[role="tab"], [data-toggle], [data-bs-toggle], [aria-controls], .mbaio-no-smooth-scroll' ) ) {
				return;
			}

			var url;
			try {
				url = new URL( link.href, window.location.href );
			} catch ( e ) {
				return;
			}
			if ( url.origin !== window.location.origin || url.pathname !== window.location.pathname || url.search !== window.location.search || url.hash.length < 2 ) {
				return;
			}

			var id;
			try {
				id = decodeURIComponent( url.hash.slice( 1 ) );
			} catch ( e ) {
				return;
			}
			var target = document.getElementById( id ) || document.getElementsByName( id )[ 0 ];
			if ( ! target ) {
				return;
			}

			event.preventDefault();
			lenis.scrollTo( target, {
				onComplete: function () {
					// Wie beim normalen Sprung: Fokus auf das Ziel (wichtig für Sprunglinks/Tastatur).
					if ( ! target.matches( 'a[href], button, input, select, textarea, [tabindex]' ) ) {
						target.setAttribute( 'tabindex', '-1' );
					}
					target.focus( { preventScroll: true } );
				}
			} );
			if ( window.history && window.history.pushState && window.location.hash !== url.hash ) {
				window.history.pushState( null, '', url.hash );
			}
		} );
	}
}() );
