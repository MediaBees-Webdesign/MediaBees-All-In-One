/**
 * MediaBees All In One – SEO-Box im Editor.
 *
 * Google-Vorschau, Zeichenzähler, Keyword-Felder und Analyse per AJAX.
 * Keine Abhängigkeiten. Alle Texte werden per textContent gesetzt; nur das
 * Analyse-HTML kommt vom Server und ist dort vollständig escaped.
 */
( function () {
	'use strict';

	var cfg = window.mbaioSeo;
	var box = document.getElementById( 'mbaio-seo-box' );

	if ( ! cfg || ! box ) {
		return;
	}

	var i18n = cfg.i18n || {};

	function byId( id ) {
		return document.getElementById( id );
	}

	function fmt( str, value ) {
		return String( str || '' ).replace( /%[ds]/, String( value ) );
	}

	/** Zeichen wie mb_strlen() zählen (Umlaute/Emoji = 1). */
	function charCount( text ) {
		return Array.from( text ).length;
	}

	function singleLine( text ) {
		return String( text || '' ).replace( /\s+/g, ' ' ).trim();
	}

	function truncate( text, max ) {
		var chars = Array.from( singleLine( text ) );
		if ( chars.length <= max ) {
			return chars.join( '' );
		}
		var cut = chars.slice( 0, max - 1 ).join( '' );
		var space = cut.lastIndexOf( ' ' );
		if ( space > max * 0.6 ) {
			cut = cut.slice( 0, space );
		}
		return cut.replace( /[\s,.;:–-]+$/, '' ) + '…';
	}

	/* ------------------------------------------------------------------
	 * Elemente
	 * ---------------------------------------------------------------- */

	var titleInput = byId( 'mbaio-seo-title' );
	var descInput = byId( 'mbaio-seo-description' );
	var titleCount = byId( 'mbaio-seo-title-count' );
	var descCount = byId( 'mbaio-seo-desc-count' );
	var snippetTitle = byId( 'mbaio-seo-snippet-title' );
	var snippetDesc = byId( 'mbaio-seo-snippet-desc' );
	var snippetUrl = byId( 'mbaio-seo-snippet-url' );
	var fallbackEl = byId( 'mbaio-seo-title-fallback' );
	var statusEl = byId( 'mbaio-seo-status' );
	var list = byId( 'mbaio-seo-keywords' );
	var addBtn = byId( 'mbaio-seo-kw-add' );
	var analyzeBtn = byId( 'mbaio-seo-analyze' );
	var results = byId( 'mbaio-seo-analysis' );

	/** Meldung für Screenreader (role="status"). */
	var announceTimer = null;
	function announce( message ) {
		if ( ! statusEl ) {
			return;
		}
		statusEl.textContent = '';
		window.clearTimeout( announceTimer );
		announceTimer = window.setTimeout( function () {
			statusEl.textContent = message;
		}, 100 );
	}

	/* ------------------------------------------------------------------
	 * Werte aus dem WordPress-Editor
	 * ---------------------------------------------------------------- */

	function postTitle() {
		var el = byId( 'title' );
		return el ? el.value.trim() : null;
	}

	function excerptValue() {
		var el = byId( 'excerpt' );
		return el ? el.value.trim() : null;
	}

	function slugValue() {
		var input = byId( 'post_name' );
		if ( input && input.value ) {
			return input.value;
		}
		var full = byId( 'editable-post-name-full' );
		return full ? full.textContent.trim() : null;
	}

	function permalink() {
		var link = document.querySelector( '#sample-permalink a' );
		var text = link ? link.textContent.trim() : '';
		return /^https?:\/\//.test( text ) ? text : cfg.permalink;
	}

	function displayUrl( url ) {
		try {
			var u = new URL( url );
			var segments = u.pathname.split( '/' ).filter( Boolean ).map( function ( s ) {
				try {
					return decodeURIComponent( s );
				} catch ( e ) {
					return s;
				}
			} );
			return [ u.protocol + '//' + u.host ].concat( segments ).join( ' › ' );
		} catch ( e ) {
			return url;
		}
	}

	function fallbackTitle() {
		if ( cfg.isFrontPage ) {
			return cfg.fallbackTitle;
		}
		var title = postTitle();
		if ( null === title ) {
			return cfg.fallbackTitle;
		}
		return title ? title + ' ' + cfg.separator + ' ' + cfg.siteName : cfg.siteName;
	}

	// Wie Text::without_emails() in PHP: Sätze mit E-Mail-Adressen fallen aus der automatischen Beschreibung.
	// RegExp zur Laufzeit gebaut, damit sehr alte Browser nicht am Skript scheitern (dann bleibt der Text, wie er ist).
	function withoutEmails( text ) {
		if ( -1 === text.indexOf( '@' ) ) {
			return text;
		}
		try {
			var mail = new RegExp( '(?:mailto:)?[\\p{L}\\p{N}._%+\\-]+@[\\p{L}\\p{N}\\-]+(?:\\.[\\p{L}\\p{N}\\-]+)*\\.\\p{L}{2,}', 'iu' );
			if ( ! mail.test( text ) ) {
				return text;
			}
			return singleLine( text.split( new RegExp( '(?<=[.!?…])\\s+', 'u' ) ).filter( function ( part ) {
				return ! mail.test( part );
			} ).join( ' ' ) );
		} catch ( e ) {
			return text;
		}
	}

	function fallbackDescription() {
		var excerpt = excerptValue();
		return excerpt ? truncate( withoutEmails( singleLine( excerpt ) ), 155 ) : cfg.autoDescription;
	}

	/* ------------------------------------------------------------------
	 * Vorschau und Zähler
	 * ---------------------------------------------------------------- */

	function setCounter( el, own, effective, kind ) {
		if ( ! el ) {
			return;
		}
		var count = charCount( effective );
		var min = 'title' === kind ? 30 : 120;
		var max = 'title' === kind ? 60 : 160;
		var state;
		var text;

		if ( count >= min && count <= max ) {
			state = 'good';
			text = i18n[ kind + 'Good' ];
		} else if ( count < min ) {
			state = 'ok';
			text = i18n[ kind + 'Short' ];
		} else {
			state = 'bad';
			text = i18n[ kind + 'Long' ];
		}

		var prefix = own ? '' : i18n[ kind + 'Auto' ] + ' ';
		el.textContent = prefix + fmt( i18n.chars, count ) + ' – ' + text;
		el.className = 'mbaio-counter mbaio-counter--' + state;
	}

	function update() {
		var own = titleInput ? titleInput.value.trim() : '';
		var title = own || fallbackTitle();
		var ownDesc = descInput ? descInput.value.trim() : '';
		var desc = ownDesc || fallbackDescription();

		if ( snippetTitle ) {
			snippetTitle.textContent = truncate( title, 60 );
		}
		if ( snippetDesc ) {
			snippetDesc.textContent = truncate( desc, 158 );
		}
		if ( snippetUrl ) {
			snippetUrl.textContent = displayUrl( permalink() );
		}
		if ( fallbackEl ) {
			fallbackEl.textContent = fallbackTitle();
		}
		setCounter( titleCount, own, title, 'title' );
		setCounter( descCount, ownDesc, desc, 'desc' );
	}

	[ titleInput, descInput, byId( 'title' ), byId( 'excerpt' ) ].forEach( function ( el ) {
		if ( el ) {
			el.addEventListener( 'input', update );
		}
	} );

	/* ------------------------------------------------------------------
	 * Social-Media-Vorschau
	 * ---------------------------------------------------------------- */

	var social = cfg.social || {};
	var ogTitle = byId( 'mbaio-seo-og-title' );
	var ogDesc = byId( 'mbaio-seo-og-description' );
	var ogImage = byId( 'mbaio-seo-og-image' );
	var shareTitle = byId( 'mbaio-seo-share-title' );
	var shareDesc = byId( 'mbaio-seo-share-desc' );
	var shareImage = byId( 'mbaio-seo-share-image' );
	var ownImage = social.ownImage || '';
	var lastImage = null;

	function featuredImage() {
		var classic = byId( 'postimagediv' );
		if ( classic ) {
			var img = classic.querySelector( 'img' );
			return img ? img.src : '';
		}
		try {
			var editor = window.wp && window.wp.data && window.wp.data.select( 'core/editor' );
			if ( editor ) {
				var id = editor.getEditedPostAttribute( 'featured_media' );
				if ( ! id ) {
					return '';
				}
				var media = window.wp.data.select( 'core' ).getMedia( id );
				if ( media ) {
					var sizes = media.media_details && media.media_details.sizes;
					return sizes && sizes.large ? sizes.large.source_url : media.source_url;
				}
			}
		} catch ( e ) {
			// Kein Block-Editor – Wert vom Server verwenden.
		}
		return social.featured || '';
	}

	function updateSocial() {
		if ( ! shareTitle ) {
			return;
		}
		var title = ogTitle && ogTitle.value.trim();
		if ( ! title ) {
			title = titleInput && titleInput.value.trim();
		}
		if ( ! title ) {
			title = social.isFront ? social.postTitle : postTitle() || social.postTitle || cfg.siteName;
		}
		var desc = ogDesc && ogDesc.value.trim();
		if ( ! desc ) {
			desc = ( descInput && descInput.value.trim() ) || fallbackDescription();
		}
		shareTitle.textContent = truncate( title, 90 );
		if ( shareDesc ) {
			shareDesc.textContent = truncate( desc, 160 );
		}

		var image = ownImage || featuredImage() || social.defaultImage || '';
		if ( shareImage && image !== lastImage ) {
			lastImage = image;
			shareImage.textContent = '';
			if ( image ) {
				var img = document.createElement( 'img' );
				img.src = image;
				img.alt = '';
				shareImage.appendChild( img );
			} else {
				var none = document.createElement( 'span' );
				none.className = 'mbaio-share__noimage';
				none.textContent = i18n.noImage || '';
				shareImage.appendChild( none );
			}
		}
	}

	[ ogTitle, ogDesc, titleInput, descInput, byId( 'title' ), byId( 'excerpt' ) ].forEach( function ( el ) {
		if ( el ) {
			el.addEventListener( 'input', updateSocial );
		}
	} );

	if ( ogImage ) {
		ogImage.closest( '[data-mbaio-media]' ).addEventListener( 'mbaio-media-change', function ( event ) {
			ownImage = event.detail ? event.detail.url : '';
			updateSocial();
		} );
	}

	var thumbBox = byId( 'postimagediv' );
	if ( thumbBox && window.MutationObserver ) {
		new MutationObserver( updateSocial ).observe( thumbBox, { childList: true, subtree: true } );
	} else if ( window.wp && window.wp.data && window.wp.data.subscribe ) {
		window.wp.data.subscribe( function () {
			if ( ( ownImage || featuredImage() || social.defaultImage || '' ) !== lastImage ) {
				updateSocial();
			}
		} );
	}

	var slugBox = byId( 'edit-slug-box' );
	if ( slugBox && window.MutationObserver ) {
		new MutationObserver( update ).observe( slugBox, { childList: true, subtree: true, characterData: true } );
	}

	/* ------------------------------------------------------------------
	 * Keywords
	 * ---------------------------------------------------------------- */

	function items() {
		return list ? Array.prototype.slice.call( list.querySelectorAll( '.mbaio-keyword' ) ) : [];
	}

	function createRemoveButton() {
		var btn = document.createElement( 'button' );
		btn.type = 'button';
		btn.className = 'button mbaio-keyword__remove';
		return btn;
	}

	function renumber() {
		items().forEach( function ( li, index ) {
			var label = li.querySelector( 'label' );
			var input = li.querySelector( 'input' );
			var row = li.querySelector( '.mbaio-keyword__row' );
			var btn = li.querySelector( '.mbaio-keyword__remove' );
			var id = 'mbaio-seo-kw-' + index;

			input.id = id;
			label.htmlFor = id;
			label.textContent = 0 === index ? i18n.mainKeyword : fmt( i18n.extraKeyword, index + 1 );

			if ( 0 === index ) {
				input.setAttribute( 'aria-describedby', 'mbaio-seo-kw-help' );
				if ( btn ) {
					btn.parentNode.removeChild( btn );
				}
			} else {
				input.removeAttribute( 'aria-describedby' );
				if ( ! btn ) {
					btn = createRemoveButton();
					row.appendChild( btn );
				}
				btn.textContent = fmt( i18n.removeKeyword, index + 1 );
			}
		} );

		if ( addBtn ) {
			addBtn.hidden = items().length >= cfg.maxKeywords;
		}
	}

	function addKeyword() {
		if ( items().length >= cfg.maxKeywords ) {
			announce( i18n.maxReached );
			return;
		}
		var li = document.createElement( 'li' );
		li.className = 'mbaio-keyword';

		var label = document.createElement( 'label' );
		label.className = 'mbaio-field__label';

		var row = document.createElement( 'span' );
		row.className = 'mbaio-keyword__row';

		var input = document.createElement( 'input' );
		input.type = 'text';
		input.className = 'regular-text mbaio-keyword__input';
		input.name = 'mbaio_seo[keywords][]';
		input.maxLength = 100;
		input.autocomplete = 'off';

		row.appendChild( input );
		li.appendChild( label );
		li.appendChild( row );
		list.appendChild( li );

		renumber();
		input.focus();
		announce( items().length >= cfg.maxKeywords ? i18n.keywordAdded + ' ' + i18n.maxReached : i18n.keywordAdded );
	}

	function removeKeyword( li ) {
		var all = items();
		var index = all.indexOf( li );
		if ( index < 1 ) {
			return;
		}
		li.parentNode.removeChild( li );
		renumber();
		var remaining = items();
		var target = remaining[ Math.min( index, remaining.length ) - 1 ];
		if ( target ) {
			target.querySelector( 'input' ).focus();
		}
		announce( i18n.keywordRemoved );
	}

	if ( list && addBtn ) {
		addBtn.hidden = false;
		addBtn.addEventListener( 'click', addKeyword );
		list.addEventListener( 'click', function ( event ) {
			var btn = event.target.closest( '.mbaio-keyword__remove' );
			if ( btn ) {
				removeKeyword( btn.closest( '.mbaio-keyword' ) );
			}
		} );
		renumber();
	}

	// Enter in einzeiligen SEO-Feldern soll nicht versehentlich den Beitrag speichern/veröffentlichen.
	box.addEventListener( 'keydown', function ( event ) {
		var target = event.target;
		if ( 'Enter' === event.key && target && 'INPUT' === target.tagName && ( 'text' === target.type || 'url' === target.type ) ) {
			event.preventDefault();
		}
	} );

	/* ------------------------------------------------------------------
	 * Analyse
	 * ---------------------------------------------------------------- */

	function editorContent() {
		if ( window.tinymce && typeof window.tinymce.get === 'function' ) {
			var editor = window.tinymce.get( 'content' );
			if ( editor && ! editor.isHidden() ) {
				return editor.getContent();
			}
		}
		var textarea = byId( 'content' );
		return textarea ? textarea.value : null;
	}

	function showError( message ) {
		var p = document.createElement( 'p' );
		p.className = 'mbaio-analysis__error';
		p.textContent = message;
		var old = results.querySelector( '.mbaio-analysis__error' );
		if ( old ) {
			old.parentNode.removeChild( old );
		}
		results.insertBefore( p, results.firstChild );
		announce( message );
	}

	var busy = false;

	function analyze() {
		if ( busy ) {
			return;
		}
		busy = true;
		analyzeBtn.setAttribute( 'aria-disabled', 'true' );
		results.setAttribute( 'aria-busy', 'true' );
		announce( i18n.analyzing );

		var data = new FormData();
		data.append( 'action', cfg.action );
		data.append( 'nonce', cfg.nonce );
		data.append( 'post_id', String( cfg.postId ) );
		data.append( 'title', titleInput ? titleInput.value : '' );
		data.append( 'description', descInput ? descInput.value : '' );

		items().forEach( function ( li ) {
			data.append( 'keywords[]', li.querySelector( 'input' ).value );
		} );

		var values = {
			post_title: postTitle(),
			slug: slugValue(),
			excerpt: excerptValue(),
			content: editorContent(),
		};
		Object.keys( values ).forEach( function ( key ) {
			if ( null !== values[ key ] ) {
				data.append( key, values[ key ] );
			}
		} );

		var noindex = byId( 'mbaio-seo-noindex' );
		if ( noindex && noindex.checked ) {
			data.append( 'noindex', '1' );
		}

		window.fetch( cfg.ajaxUrl, { method: 'POST', credentials: 'same-origin', body: data } )
			.then( function ( response ) {
				return response.json().catch( function () {
					return null;
				} );
			} )
			.then( function ( json ) {
				if ( json && json.success && json.data && 'string' === typeof json.data.html ) {
					// Das HTML wird vom Server erzeugt und ist dort vollständig escaped.
					results.innerHTML = json.data.html;
					announce( fmt( i18n.analyzed, json.data.label ) );
				} else {
					showError( json && json.data && json.data.message ? json.data.message : i18n.error );
				}
			} )
			.catch( function () {
				showError( i18n.error );
			} )
			.then( function () {
				busy = false;
				analyzeBtn.removeAttribute( 'aria-disabled' );
				results.setAttribute( 'aria-busy', 'false' );
			} );
	}

	if ( analyzeBtn && results ) {
		analyzeBtn.hidden = false;
		analyzeBtn.addEventListener( 'click', analyze );
	}

	update();
	updateSocial();
}() );
