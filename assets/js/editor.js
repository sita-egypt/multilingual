/**
 * MultiLingual – visual translation editor (sidebar).
 */
( function () {
	'use strict';

	var cfg = window.mlgEditor;
	var i18n = cfg.i18n;
	var $ = function ( id ) {
		return document.getElementById( id );
	};
	var origin = window.location.origin;
	var frame = $( 'mlg-frame' );
	var targetLangs = cfg.languages.filter( function ( l ) {
		return ! l.default;
	} );

	var state = {
		pageStrings: [], // strings of the page in the iframe.
		byHash: {}, // hash => string object (page + search results).
		current: null, // selected string object.
		viewLang: null, // language shown in the iframe.
		urls: {}, // language => preview URL of the current page.
		pageUrl: cfg.url,
		undo: [],
		redo: [],
		search: { paged: 1, total: 0 },
		memory: {}, // hash => lang => [ suggestions ].
		pendingSelect: null, // hash to select after the preview reloads.
	};

	/* ------------------------------------------------------------------ */
	/* Helpers                                                            */
	/* ------------------------------------------------------------------ */

	function el( tag, attrs, text ) {
		var node = document.createElement( tag );
		Object.keys( attrs || {} ).forEach( function ( k ) {
			node.setAttribute( k, attrs[ k ] );
		} );
		if ( text !== undefined ) {
			node.textContent = text;
		}
		return node;
	}

	function status( msg, isError ) {
		var s = $( 'mlg-status' );
		s.textContent = msg || '';
		s.classList.toggle( 'is-error', !! isError );
	}

	function post( action, body ) {
		var fd = new FormData();
		fd.append( 'action', action );
		fd.append( 'nonce', cfg.nonce );
		Object.keys( body ).forEach( function ( k ) {
			var v = body[ k ];
			if ( v && typeof v === 'object' ) {
				Object.keys( v ).forEach( function ( sub ) {
					fd.append( k + '[' + sub + ']', v[ sub ] );
				} );
			} else {
				fd.append( k, v );
			}
		} );
		return fetch( cfg.ajaxUrl, { method: 'POST', credentials: 'same-origin', body: fd } )
			.then( function ( r ) {
				return r.json();
			} )
			.then( function ( json ) {
				if ( ! json || ! json.success ) {
					throw new Error( ( json && json.data && json.data.message ) || i18n.error );
				}
				return json.data;
			} );
	}

	function sendToFrame( msg ) {
		if ( frame.contentWindow ) {
			frame.contentWindow.postMessage( msg, origin );
		}
	}

	function previewUrl( url, lang ) {
		var u = new URL( lang && state.urls[ lang ] ? state.urls[ lang ] : url, window.location.href );
		u.searchParams.set( 'mlg-preview', cfg.previewNonce );
		var as = $( 'mlg-view-as' ).value;
		if ( as ) {
			u.searchParams.set( 'mlg-view-as', as );
		} else {
			u.searchParams.delete( 'mlg-view-as' );
		}
		return u.toString();
	}

	// A page URL from the preview frame, or null unless it is an http(s) URL on this site.
	function siteUrl( url ) {
		var u;
		try {
			u = new URL( String( url ), window.location.href );
		} catch ( err ) {
			return null;
		}
		return ( u.protocol === 'http:' || u.protocol === 'https:' ) && u.origin === origin ? u.toString() : null;
	}

	function loadFrame( url ) {
		$( 'mlg-loading' ).classList.add( 'is-visible' );
		frame.src = url;
	}

	function typeLabel( type ) {
		return i18n.types[ type ] || type;
	}

	function groupOf( type ) {
		if ( type === 'text' || type === 'option' || type === 'block' ) {
			return 'text';
		}
		if ( type === 'meta' || type === 'title' ) {
			return 'meta';
		}
		return 'attr';
	}

	function langName( code ) {
		for ( var i = 0; i < cfg.languages.length; i++ ) {
			if ( cfg.languages[ i ].code === code ) {
				return cfg.languages[ i ].english;
			}
		}
		return code;
	}

	/* ------------------------------------------------------------------ */
	/* Language selects                                                   */
	/* ------------------------------------------------------------------ */

	cfg.languages.forEach( function ( l ) {
		$( 'mlg-view-lang' ).appendChild( el( 'option', { value: l.code }, l.name + ( l.name !== l.english ? ' (' + l.english + ')' : '' ) ) );
	} );
	targetLangs.forEach( function ( l ) {
		$( 'mlg-search-lang' ).appendChild( el( 'option', { value: l.code }, l.english ) );
	} );

	/* ------------------------------------------------------------------ */
	/* Strings on the page                                                */
	/* ------------------------------------------------------------------ */

	function renderStringSelect() {
		var select = $( 'mlg-string-select' );
		var filter = $( 'mlg-string-filter' ).value.trim().toLowerCase();
		select.innerHTML = '';
		select.appendChild( el( 'option', { value: '' }, i18n.selectString ) );
		var groups = {};
		var shown = 0;
		state.pageStrings.forEach( function ( s ) {
			if ( filter && s.o.toLowerCase().indexOf( filter ) === -1 ) {
				return;
			}
			var g = groupOf( s.type );
			if ( ! groups[ g ] ) {
				groups[ g ] = el( 'optgroup', { label: i18n.groups[ g ] } );
			}
			var plain = s.type === 'block' ? '¶ ' + s.o.replace( /\{\/?\d+\/?\}/g, '' ) : s.o;
			var label = plain.length > 80 ? plain.slice( 0, 80 ) + '…' : plain;
			var done = targetLangs.every( function ( l ) {
				return s.t && s.t[ l.code ];
			} );
			groups[ g ].appendChild( el( 'option', { value: s.h }, ( done ? '✓ ' : '' ) + label ) );
			shown++;
		} );
		[ 'text', 'attr', 'meta' ].forEach( function ( g ) {
			if ( groups[ g ] ) {
				select.appendChild( groups[ g ] );
			}
		} );
		if ( state.current ) {
			select.value = state.current.h;
		}
		var translated = state.pageStrings.filter( function ( s ) {
			return targetLangs.every( function ( l ) {
				return s.t && s.t[ l.code ];
			} );
		} ).length;
		$( 'mlg-count' ).textContent = translated + ' / ' + state.pageStrings.length + ' ' + i18n.translated.toLowerCase() + ( filter ? ' · ' + shown + ' shown' : '' );
		renderProgress();
	}

	/* Page progress: share of this page's strings translated into each language. */
	function percent( code ) {
		if ( ! state.pageStrings.length ) {
			return 100;
		}
		var done = state.pageStrings.filter( function ( s ) {
			return s.t && s.t[ code ];
		} ).length;
		return Math.floor( ( done / state.pageStrings.length ) * 100 );
	}

	function bar( pct ) {
		var b = el( 'span', { class: 'mlg-bar' } );
		var f = el( 'span', { class: 'mlg-bar-fill' } );
		f.style.width = pct + '%';
		b.appendChild( f );
		return b;
	}

	function renderProgress() {
		var box = $( 'mlg-progress' );
		box.innerHTML = '';
		box.hidden = ! targetLangs.length || ! state.viewLang;
		if ( box.hidden ) {
			return;
		}
		var view = targetLangs.filter( function ( l ) {
			return l.code === state.viewLang;
		} );
		if ( view.length ) {
			var pct = percent( view[ 0 ].code );
			box.appendChild( el( 'div', {}, i18n.progress.replace( '%1$s', pct ).replace( '%%', '%' ).replace( '%2$s', view[ 0 ].english ) ) );
			box.appendChild( bar( pct ) );
			return;
		}
		box.appendChild( el( 'div', {}, i18n.progressAll ) );
		targetLangs.forEach( function ( l ) {
			var pct = percent( l.code );
			var row = el( 'div', { class: 'mlg-progress-row' } );
			row.appendChild( el( 'span', { class: 'mlg-progress-lang' }, l.english ) );
			row.appendChild( bar( pct ) );
			row.appendChild( el( 'span', { class: 'mlg-progress-pct' }, pct + '%' ) );
			box.appendChild( row );
		} );
	}

	$( 'mlg-string-filter' ).addEventListener( 'input', renderStringSelect );
	$( 'mlg-string-select' ).addEventListener( 'change', function () {
		if ( this.value ) {
			select( this.value, true );
		}
	} );

	function step( dir ) {
		var opts = Array.prototype.slice.call( $( 'mlg-string-select' ).querySelectorAll( 'option[value]:not([value=""])' ) );
		if ( ! opts.length ) {
			return;
		}
		var idx = -1;
		opts.forEach( function ( o, i ) {
			if ( state.current && o.value === state.current.h ) {
				idx = i;
			}
		} );
		var next = opts[ ( idx + dir + opts.length ) % opts.length ];
		select( next.value, true );
	}
	$( 'mlg-prev' ).addEventListener( 'click', function () {
		step( -1 );
	} );
	$( 'mlg-next' ).addEventListener( 'click', function () {
		step( 1 );
	} );

	/* ------------------------------------------------------------------ */
	/* Edit form                                                          */
	/* ------------------------------------------------------------------ */

	function isDirty() {
		return !! document.querySelector( '#mlg-targets textarea[data-dirty="1"]' );
	}

	function updateSaveButton() {
		$( 'mlg-save' ).disabled = ! isDirty();
	}

	function badge( s, code, dirty ) {
		if ( dirty ) {
			return [ 'is-dirty', '•' ];
		}
		if ( ! s.t || ! s.t[ code ] ) {
			return [ '', i18n.notTranslated ];
		}
		return s.s && +s.s[ code ] === 1 ? [ 'is-machine', i18n.machine ] : [ 'is-done', i18n.translated ];
	}

	// WordPress locale (es_ES, pt_BR, zh_TW) to a Google Translate language code.
	function googleCode( code ) {
		var parts = String( code ).split( '_' );
		if ( parts[ 0 ] === 'zh' ) {
			return parts[ 1 ] === 'TW' || parts[ 1 ] === 'HK' ? 'zh-TW' : 'zh-CN';
		}
		return parts[ 0 ];
	}

	function googleUrl( text, lang ) {
		return 'https://translate.google.com/?op=translate' +
			'&sl=' + encodeURIComponent( googleCode( cfg.default ) ) +
			'&tl=' + encodeURIComponent( googleCode( lang ) ) +
			'&text=' + encodeURIComponent( text );
	}

	function renderForm() {
		var s = state.current;
		$( 'mlg-form' ).hidden = ! s;
		$( 'mlg-empty' ).hidden = !! s;
		if ( ! s ) {
			return;
		}
		$( 'mlg-original' ).value = s.o;
		$( 'mlg-original' ).rows = Math.min( 8, Math.max( 2, Math.ceil( s.o.length / 45 ) ) );
		$( 'mlg-type' ).textContent = typeLabel( s.type );
		$( 'mlg-block-hint' ).hidden = s.type !== 'block';
		$( 'mlg-block-hint' ).textContent = i18n.blockHint;

		var wrap = $( 'mlg-targets' );
		wrap.innerHTML = '';
		targetLangs.forEach( function ( l ) {
			var saved = ( s.t && s.t[ l.code ] ) || '';
			var head = el( 'div', { class: 'mlg-target-head' } );
			head.appendChild( el( 'label', { class: 'mlg-label', for: 'mlg-t-' + l.code }, i18n.to.replace( '%s', l.english ) ) );
			var ta = el( 'textarea', { id: 'mlg-t-' + l.code, class: 'mlg-input', rows: Math.min( 8, Math.max( 2, Math.ceil( s.o.length / 45 ) ) ), 'data-lang': l.code, dir: l.rtl ? 'rtl' : 'ltr', lang: l.code.replace( '_', '-' ) } );
			ta.value = saved;
			var meta = el( 'div', { class: 'mlg-meta' } );
			var b = badge( s, l.code, false );
			var badgeEl = el( 'span', { class: 'mlg-badge ' + b[ 0 ] }, b[ 1 ] );
			var actions = el( 'span' );
			if ( cfg.machine ) {
				var mt = el( 'button', { type: 'button', class: 'mlg-link-btn' }, 'Machine translate' );
				mt.addEventListener( 'click', function () {
					mt.disabled = true;
					status( i18n.loading );
					post( 'mlg_editor_machine', { original: s.o, lang: l.code } )
						.then( function ( d ) {
							if ( d.text ) {
								ta.value = d.text;
								ta.dispatchEvent( new Event( 'input' ) );
							}
							status( '' );
						} )
						.catch( function ( err ) {
							status( err.message, true );
						} )
						.then( function () {
							mt.disabled = false;
						} );
				} );
				actions.appendChild( mt );
				actions.appendChild( document.createTextNode( ' · ' ) );
			}
			actions.appendChild( el( 'a', {
				class: 'mlg-link-btn',
				href: googleUrl( s.o, l.code ),
				target: '_blank',
				rel: 'noopener noreferrer',
				title: i18n.googleTitle
			}, i18n.google ) );
			actions.appendChild( document.createTextNode( ' · ' ) );
			var discard = el( 'button', { type: 'button', class: 'mlg-link-btn', disabled: 'disabled' }, 'Discard changes' );
			discard.addEventListener( 'click', function () {
				ta.value = saved;
				ta.dispatchEvent( new Event( 'input' ) );
			} );
			actions.appendChild( discard );
			ta.addEventListener( 'input', function () {
				var dirty = ta.value !== saved;
				ta.setAttribute( 'data-dirty', dirty ? '1' : '0' );
				discard.disabled = ! dirty;
				var nb = badge( s, l.code, dirty );
				badgeEl.className = 'mlg-badge ' + nb[ 0 ];
				badgeEl.textContent = nb[ 1 ];
				updateSaveButton();
				// Live preview of the text being typed.
				sendToFrame( { type: 'mlg-update', h: s.h, lang: l.code, text: ta.value } );
			} );
			meta.appendChild( badgeEl );
			meta.appendChild( actions );
			wrap.appendChild( head );
			wrap.appendChild( ta );
			wrap.appendChild( meta );
			wrap.appendChild( el( 'div', { class: 'mlg-memory', 'data-lang': l.code, hidden: 'hidden' } ) );
		} );
		loadMemory( s );
		updateSaveButton();
		var firstTa = wrap.querySelector( 'textarea[data-lang="' + state.viewLang + '"]' ) || wrap.querySelector( 'textarea' );
		if ( firstTa ) {
			firstTa.focus();
		}
	}

	/* Translation memory: translations of similar strings, fetched once per string. */
	function loadMemory( s ) {
		if ( state.memory[ s.h ] ) {
			renderMemory( s );
			return;
		}
		post( 'mlg_editor_suggest', { original: s.o } ).then( function ( d ) {
			state.memory[ s.h ] = d.suggestions || {};
			if ( state.current && state.current.h === s.h ) {
				renderMemory( s );
			}
		} ).catch( function () {} );
	}

	function renderMemory( s ) {
		var all = state.memory[ s.h ] || {};
		document.querySelectorAll( '#mlg-targets .mlg-memory' ).forEach( function ( box ) {
			var code = box.getAttribute( 'data-lang' );
			var list = all[ code ] || [];
			box.innerHTML = '';
			box.hidden = ! list.length;
			if ( ! list.length ) {
				return;
			}
			box.appendChild( el( 'div', { class: 'mlg-memory-title' }, i18n.memory ) );
			list.forEach( function ( sug ) {
				var b = el( 'button', { type: 'button', class: 'mlg-memory-item', title: i18n.useSuggestion } );
				b.appendChild( el( 'span', { class: 'mlg-memory-t', dir: 'auto' }, sug.t ) );
				b.appendChild( el( 'span', { class: 'mlg-memory-o' }, sug.score + '% · ' + sug.o ) );
				b.addEventListener( 'click', function () {
					var ta = $( 'mlg-t-' + code );
					if ( ta ) {
						ta.value = sug.t;
						ta.dispatchEvent( new Event( 'input' ) );
						ta.focus();
					}
				} );
				box.appendChild( b );
			} );
		} );
	}

	function select( h, scroll ) {
		var s = state.byHash[ h ];
		if ( ! s ) {
			return;
		}
		if ( state.current && state.current.h !== h && isDirty() ) {
			if ( ! window.confirm( i18n.unsaved ) ) {
				$( 'mlg-string-select' ).value = state.current.h;
				return;
			}
			revertLive();
		}
		state.current = s;
		$( 'mlg-string-select' ).value = h;
		renderForm();
		sendToFrame( { type: 'mlg-highlight', h: h, scroll: !! scroll } );
		document.querySelectorAll( '#mlg-results li' ).forEach( function ( li ) {
			li.classList.toggle( 'is-active', li.getAttribute( 'data-h' ) === h );
		} );
	}

	// Put the saved text back in the preview after discarding unsaved edits.
	function revertLive() {
		var s = state.current;
		if ( ! s ) {
			return;
		}
		targetLangs.forEach( function ( l ) {
			sendToFrame( { type: 'mlg-update', h: s.h, lang: l.code, text: ( s.t && s.t[ l.code ] ) || '' } );
		} );
	}

	/* ------------------------------------------------------------------ */
	/* Save, undo, redo                                                   */
	/* ------------------------------------------------------------------ */

	function applySaved( s, data ) {
		s.t = data.t || {};
		s.s = data.s || {};
		state.byHash[ s.h ] = s;
		state.pageStrings.forEach( function ( p ) {
			if ( p.h === s.h ) {
				p.t = s.t;
				p.s = s.s;
			}
		} );
		Object.keys( s.t ).concat( targetLangs.map( function ( l ) {
			return l.code;
		} ) ).forEach( function ( code ) {
			sendToFrame( { type: 'mlg-update', h: s.h, lang: code, text: s.t[ code ] || '' } );
		} );
	}

	function saveValues( s, values ) {
		status( i18n.saving );
		$( 'mlg-save' ).disabled = true;
		return post( 'mlg_editor_save', { original: s.o, translations: values } ).then( function ( data ) {
			applySaved( s, data );
			status( i18n.saved );
			// Refresh this string's line in the String Translation results.
			var lang = $( 'mlg-search-lang' ).value;
			document.querySelectorAll( '#mlg-results li[data-h="' + s.h + '"] .mlg-r-t' ).forEach( function ( span ) {
				span.textContent = ( s.t && s.t[ lang ] ) || '— ' + i18n.notTranslated + ' (' + langName( lang ) + ')';
			} );
			renderStringSelect();
			if ( state.current && state.current.h === s.h ) {
				renderForm();
			}
			setTimeout( function () {
				if ( $( 'mlg-status' ).textContent === i18n.saved ) {
					status( '' );
				}
			}, 2000 );
		} ).catch( function ( err ) {
			status( err.message, true );
			updateSaveButton();
			throw err;
		} );
	}

	function save() {
		var s = state.current;
		if ( ! s || ! isDirty() ) {
			return;
		}
		var values = {};
		var before = {};
		document.querySelectorAll( '#mlg-targets textarea[data-dirty="1"]' ).forEach( function ( ta ) {
			var code = ta.getAttribute( 'data-lang' );
			values[ code ] = ta.value;
			before[ code ] = ( s.t && s.t[ code ] ) || '';
		} );
		saveValues( s, values ).then( function () {
			state.undo.push( { s: s, before: before, after: values } );
			state.redo = [];
			updateHistoryButtons();
		} ).catch( function () {} );
	}

	function updateHistoryButtons() {
		$( 'mlg-undo' ).disabled = ! state.undo.length;
		$( 'mlg-redo' ).disabled = ! state.redo.length;
	}

	$( 'mlg-save' ).addEventListener( 'click', save );
	$( 'mlg-undo' ).addEventListener( 'click', function () {
		var item = state.undo.pop();
		if ( item ) {
			saveValues( item.s, item.before ).then( function () {
				state.redo.push( item );
				updateHistoryButtons();
				select( item.s.h, true );
			} ).catch( function () {
				state.undo.push( item );
			} );
		}
	} );
	$( 'mlg-redo' ).addEventListener( 'click', function () {
		var item = state.redo.pop();
		if ( item ) {
			saveValues( item.s, item.after ).then( function () {
				state.undo.push( item );
				updateHistoryButtons();
				select( item.s.h, true );
			} ).catch( function () {
				state.redo.push( item );
			} );
		}
	} );

	document.addEventListener( 'keydown', function ( e ) {
		if ( ( e.ctrlKey || e.metaKey ) && e.key.toLowerCase() === 's' ) {
			e.preventDefault();
			save();
		}
	} );

	window.addEventListener( 'beforeunload', function ( e ) {
		if ( isDirty() ) {
			e.preventDefault();
			e.returnValue = '';
		}
	} );

	/* ------------------------------------------------------------------ */
	/* Tabs and String Translation search                                 */
	/* ------------------------------------------------------------------ */

	document.querySelectorAll( '.mlg-tab' ).forEach( function ( tab ) {
		tab.addEventListener( 'click', function () {
			document.querySelectorAll( '.mlg-tab' ).forEach( function ( t ) {
				t.classList.toggle( 'is-active', t === tab );
				t.setAttribute( 'aria-selected', t === tab ? 'true' : 'false' );
			} );
			document.querySelectorAll( '.mlg-panel' ).forEach( function ( p ) {
				p.classList.toggle( 'is-active', p.getAttribute( 'data-panel' ) === tab.getAttribute( 'data-tab' ) );
			} );
			if ( tab.getAttribute( 'data-tab' ) === 'strings' && ! $( 'mlg-results' ).children.length ) {
				runSearch( false );
			}
		} );
	} );

	var searchTimer = null;
	function runSearch( append ) {
		if ( ! targetLangs.length ) {
			return;
		}
		state.search.paged = append ? state.search.paged + 1 : 1;
		var list = $( 'mlg-results' );
		if ( ! append ) {
			list.innerHTML = '';
			list.appendChild( el( 'li', { class: 'mlg-hint' }, i18n.loading ) );
		}
		post( 'mlg_editor_search', {
			q: $( 'mlg-search' ).value,
			status: $( 'mlg-search-status' ).value,
			lang: $( 'mlg-search-lang' ).value,
			paged: state.search.paged,
		} ).then( function ( d ) {
			if ( ! append ) {
				list.innerHTML = '';
			}
			if ( ! d.rows.length && ! append ) {
				list.appendChild( el( 'li', { class: 'mlg-hint' }, i18n.noStrings ) );
			}
			var lang = $( 'mlg-search-lang' ).value;
			d.rows.forEach( function ( row ) {
				var existing = state.byHash[ row.h ];
				if ( existing ) {
					existing.t = row.t;
					existing.s = row.s;
					row = existing;
				} else {
					state.byHash[ row.h ] = row;
				}
				var li = el( 'li', { 'data-h': row.h } );
				li.appendChild( el( 'span', { class: 'mlg-r-o' }, row.o ) );
				li.appendChild( el( 'span', { class: 'mlg-r-t', dir: 'auto' }, ( row.t && row.t[ lang ] ) || '— ' + i18n.notTranslated + ' (' + langName( lang ) + ')' ) );
				li.addEventListener( 'click', function () {
					select( row.h, true );
					$( 'mlg-form' ).scrollIntoView( { block: 'nearest', behavior: 'smooth' } );
				} );
				list.appendChild( li );
			} );
			state.search.total = d.total;
			$( 'mlg-more' ).hidden = list.querySelectorAll( 'li[data-h]' ).length >= d.total;
		} ).catch( function ( err ) {
			status( err.message, true );
		} );
	}
	$( 'mlg-search' ).addEventListener( 'input', function () {
		clearTimeout( searchTimer );
		searchTimer = setTimeout( function () {
			runSearch( false );
		}, 300 );
	} );
	$( 'mlg-search-status' ).addEventListener( 'change', function () {
		runSearch( false );
	} );
	$( 'mlg-search-lang' ).addEventListener( 'change', function () {
		runSearch( false );
	} );
	$( 'mlg-more' ).addEventListener( 'click', function () {
		runSearch( true );
	} );

	/* ------------------------------------------------------------------ */
	/* Preview iframe                                                     */
	/* ------------------------------------------------------------------ */

	$( 'mlg-view-lang' ).addEventListener( 'change', function () {
		loadFrame( previewUrl( state.pageUrl, this.value ) );
	} );
	$( 'mlg-view-as' ).addEventListener( 'change', function () {
		loadFrame( previewUrl( state.urls[ state.viewLang ] || state.pageUrl ) );
	} );

	window.addEventListener( 'message', function ( e ) {
		if ( e.origin !== origin || e.source !== frame.contentWindow || ! e.data || typeof e.data.type !== 'string' ) {
			return;
		}
		var msg = e.data;
		if ( msg.type === 'mlg-loaded' ) {
			$( 'mlg-loading' ).classList.remove( 'is-visible' );
			var d = msg.data || {};
			var pageUrl = siteUrl( d.url );
			if ( ! pageUrl ) {
				return; // Not a page of this site: ignore the whole message.
			}
			d.url = pageUrl;
			state.viewLang = d.lang;
			state.urls = {};
			Object.keys( d.urls || {} ).forEach( function ( code ) {
				var u = siteUrl( d.urls[ code ] );
				if ( u ) {
					state.urls[ code ] = u;
				}
			} );
			state.pageUrl = d.url;
			state.pageStrings = d.strings || [];
			state.pageStrings.forEach( function ( s ) {
				state.byHash[ s.h ] = s;
			} );
			$( 'mlg-view-lang' ).value = d.lang;
			$( 'mlg-close' ).href = d.url;
			// Keep the editor URL in sync so a reload stays on this page.
			var u = new URL( window.location.href );
			u.searchParams.set( 'url', d.url );
			window.history.replaceState( null, '', u.toString() );
			if ( state.current && ! state.byHash[ state.current.h ] ) {
				state.current = null;
			}
			renderStringSelect();
			if ( state.pendingSelect && state.byHash[ state.pendingSelect ] ) {
				var pending = state.pendingSelect;
				state.pendingSelect = null;
				state.current = null;
				select( pending, false );
			} else if ( state.current ) {
				sendToFrame( { type: 'mlg-highlight', h: state.current.h, scroll: false } );
			}
		} else if ( msg.type === 'mlg-select' ) {
			document.querySelector( '.mlg-tab[data-tab="page"]' ).click();
			select( msg.h, false );
		} else if ( msg.type === 'mlg-block' ) {
			blockAction( msg.op, msg.o );
		} else if ( msg.type === 'mlg-strings-added' ) {
			( msg.strings || [] ).forEach( function ( s ) {
				if ( ! state.byHash[ s.h ] || state.pageStrings.indexOf( state.byHash[ s.h ] ) === -1 ) {
					state.byHash[ s.h ] = s;
					state.pageStrings.push( s );
				}
			} );
			renderStringSelect();
		} else if ( msg.type === 'mlg-navigating' ) {
			$( 'mlg-loading' ).classList.add( 'is-visible' );
		}
	} );

	/* Merge an element into one block, or split it, then reload the preview. */
	function blockAction( op, original ) {
		if ( ! original ) {
			return;
		}
		if ( op === 'split' && ! window.confirm( i18n.splitConfirm ) ) {
			return;
		}
		if ( isDirty() ) {
			if ( ! window.confirm( i18n.unsaved ) ) {
				return;
			}
			revertLive();
		}
		status( i18n.saving );
		post( 'mlg_editor_block', { op: op, original: original, url: state.pageUrl } ).then( function ( d ) {
			status( '' );
			state.pendingSelect = op === 'merge' ? d.h : null;
			if ( op === 'split' ) {
				state.current = null;
				renderForm();
			}
			loadFrame( previewUrl( state.pageUrl, state.viewLang ) );
		} ).catch( function ( err ) {
			status( err.message, true );
		} );
	}

	frame.addEventListener( 'load', function () {
		// Pages without the preview script (e.g. non-HTML) still clear the indicator.
		setTimeout( function () {
			$( 'mlg-loading' ).classList.remove( 'is-visible' );
		}, 1500 );
	} );

	if ( ! targetLangs.length ) {
		status( 'Add a translation language in Settings first.', true );
	}
	renderForm();
	loadFrame( previewUrl( cfg.url ) );
} )();
