(function () {
	'use strict';

	var ROTATE_MS = 6000;

	function reducedMotion() {
		return !!(window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches) ||
			document.documentElement.classList.contains('mbaio-a11y-calm');
	}

	function storageGet(key) {
		try { return window.sessionStorage.getItem(key); } catch (e) { return null; }
	}
	function storageSet(key, value) {
		try { window.sessionStorage.setItem(key, value); } catch (e) { /* ignorieren */ }
	}

	/* Laufband: Gruppe so oft kopieren, dass sie nahtlos durchläuft */
	function setupRun(bar) {
		var viewport = bar.querySelector('.mbl__viewport');
		var track = bar.querySelector('.mbl__track');
		var group = track && track.querySelector('.mbl__group');
		if (!viewport || !track || !group) { return; }

		var clones = track.querySelectorAll('.mbl__group[data-clone]');
		for (var c = 0; c < clones.length; c++) { track.removeChild(clones[c]); }
		bar.classList.remove('mbl--run');

		var vw = viewport.clientWidth;
		var gw = group.getBoundingClientRect().width;
		if (!vw || !gw) { return; }

		var perSet = Math.max(1, Math.ceil(vw / gw));
		var total = perSet * 2;
		for (var i = 1; i < total; i++) {
			var copy = group.cloneNode(true);
			copy.setAttribute('data-clone', '');
			copy.setAttribute('aria-hidden', 'true');
			var links = copy.querySelectorAll('a');
			for (var l = 0; l < links.length; l++) { links[l].setAttribute('tabindex', '-1'); }
			track.appendChild(copy);
		}

		var shift = gw * perSet;
		var speed = parseFloat(bar.getAttribute('data-speed')) || 60;
		bar.style.setProperty('--mbl-shift', shift + 'px');
		bar.style.setProperty('--mbl-dur', Math.max(6, shift / speed).toFixed(2) + 's');
		bar.classList.add('mbl--run');
		bar.__mblWidth = vw;
	}

	/* Fest stehend: bei mehreren Texten alle paar Sekunden wechseln */
	function setupRotate(bar) {
		var items = bar.querySelectorAll('.mbl__group:not([data-clone]) .mbl__item');
		if (bar.__mblTimer) { clearInterval(bar.__mblTimer); bar.__mblTimer = null; }
		for (var i = 0; i < items.length; i++) { items[i].classList.toggle('is-active', i === 0); }
		if (items.length < 2) { return; }

		var current = 0;
		var paused = false;
		bar.addEventListener('mouseenter', function () { paused = true; });
		bar.addEventListener('mouseleave', function () { paused = false; });
		bar.addEventListener('focusin', function () { paused = true; });
		bar.addEventListener('focusout', function () { paused = false; });

		bar.__mblTimer = setInterval(function () {
			// Barrierefreiheits-Widget: "Animationen stoppen" hält auch das Wechseln an.
			if (paused || document.hidden || document.documentElement.classList.contains('mbaio-a11y-calm')) { return; }
			items[current].classList.remove('is-active');
			current = (current + 1) % items.length;
			items[current].classList.add('is-active');
		}, ROTATE_MS);
	}

	/* Zeitplan im Browser: abgelaufene Texte bzw. die ganze Leiste ausblenden
	   (falls die Seite aus einem Cache kommt, der noch nicht geleert wurde). */
	function isExpired(el) {
		var end = parseInt(el.getAttribute('data-end'), 10);
		return !!end && Date.now() / 1000 >= end;
	}
	function prune(bar) {
		if (isExpired(bar)) { bar.style.display = 'none'; return -1; }
		var group = bar.querySelector('.mbl__group:not([data-clone])');
		if (!group) { return 0; }
		var removed = 0;
		var items = group.querySelectorAll('.mbl__item[data-end]');
		for (var i = 0; i < items.length; i++) {
			if (isExpired(items[i])) {
				var sep = items[i].nextElementSibling;
				if (sep && sep.classList.contains('mbl__sep')) { group.removeChild(sep); }
				group.removeChild(items[i]);
				removed++;
			}
		}
		if (!group.querySelector('.mbl__item')) { bar.style.display = 'none'; return -1; }
		return removed;
	}
	function watchSchedule(bar, mode) {
		if (!bar.hasAttribute('data-end') && !bar.querySelector('.mbl__item[data-end]')) { return; }
		setInterval(function () {
			var r = prune(bar);
			if (r > 0) { if (mode === 'laufband') { setupRun(bar); } else { setupRotate(bar); } }
		}, 30000);
	}

	function init(bar) {
		if (!bar) { return; }
		if (prune(bar) === -1) { return; }

		if (bar.getAttribute('data-move') === '1' && document.body && document.body.firstChild !== bar) {
			document.body.insertBefore(bar, document.body.firstChild);
		}

		var key = bar.getAttribute('data-key') || '';
		var close = bar.querySelector('.mbl__close');
		if (close && bar.id === 'mbl-bar') {
			if (storageGet('mbl-closed') === key) {
				bar.style.display = 'none';
				return;
			}
			close.addEventListener('click', function () {
				storageSet('mbl-closed', key);
				bar.style.display = 'none';
			});
		}

		var mode = bar.getAttribute('data-mode');
		if (mode === 'laufband' && reducedMotion()) {
			// Wer "weniger Bewegung" eingestellt hat, bekommt die feste Anzeige.
			bar.classList.remove('mbl--laufband');
			bar.classList.add('mbl--fest');
			mode = 'fest';
		}

		watchSchedule(bar, mode);

		if (mode === 'laufband') {
			setupRun(bar);
			if (!bar.__mblResize) {
				var t;
				bar.__mblResize = function () {
					clearTimeout(t);
					t = setTimeout(function () {
						var viewport = bar.querySelector('.mbl__viewport');
						if (viewport && viewport.clientWidth !== bar.__mblWidth) { setupRun(bar); }
					}, 150);
				};
				window.addEventListener('resize', bar.__mblResize);
			}
			if (document.fonts && document.fonts.ready) {
				document.fonts.ready.then(function () { setupRun(bar); });
			}
		} else {
			setupRotate(bar);
		}
	}

	// Für die Vorschau im Admin-Bereich
	window.mblInit = init;

	function initAll(root) {
		var bars = (root || document).querySelectorAll('.mbl[data-mode]');
		for (var i = 0; i < bars.length; i++) {
			if (bars[i].id === 'mbl-preview-bar' || bars[i].__mblDone) { continue; }
			bars[i].__mblDone = true;
			init(bars[i]);
		}
	}

	function boot() { initAll(document); }
	if (document.readyState === 'loading') {
		document.addEventListener('DOMContentLoaded', boot);
	} else {
		boot();
	}

	// Elementor (Editor): Shortcode-Widgets werden nachgeladen – dann ebenfalls starten.
	function hookElementor() {
		if (!window.elementorFrontend || !window.elementorFrontend.hooks) { return; }
		window.elementorFrontend.hooks.addAction('frontend/element_ready/global', function ($scope) {
			var el = $scope && $scope[0];
			if (el) { initAll(el); }
		});
	}
	if (window.elementorFrontend && window.elementorFrontend.hooks) {
		hookElementor();
	} else {
		window.addEventListener('elementor/frontend/init', hookElementor);
	}
})();
