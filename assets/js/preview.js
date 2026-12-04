/**
 * MultiLingual – runs inside the editor's preview iframe.
 * Marks strings, shows the pencil, keeps navigation inside edit mode and
 * talks to the editor (parent window) with postMessage.
 */
( function () {
	'use strict';

	// The server adds this <script> just before </body>. Page content cannot create a <script>,
	// but it can put an element with the same id earlier in the page, so never look it up by id alone.
	var found = document.querySelectorAll( 'script#mlg-preview-data[type="application/json"]' );
	var dataEl = found.length ? found[ found.length - 1 ] : null;
	if ( ! dataEl || window.parent === window ) {
		return;
	}
	// Attributes the editor may change: the translatable ones (see MLG_Translator::ATTRS).
	var EDITABLE_ATTRS = [ 'alt', 'title', 'placeholder', 'aria-label', 'value' ];
	var HASH = /^[0-9a-f]{32}$/;
	var data = JSON.parse( dataEl.textContent );
	var origin = window.location.origin;
	var params = new URLSearchParams( window.location.search );
	var keep = {};
	[ 'mlg-preview', 'mlg-view-as' ].forEach( function ( k ) {
		if ( params.get( k ) ) {
			keep[ k ] = params.get( k );
		}
	} );
	var originals = {};
	var blockTags = {}; // hash => { n: [ open tag, close tag ] } of merged blocks.
	data.strings.forEach( function ( s ) {
		originals[ s.h ] = s.o;
		if ( s.tags ) {
			blockTags[ s.h ] = s.tags;
		}
	} );
	var blocks = data.blocks || {}; // hash => key of elements that can be merged.

	function send( msg ) {
		window.parent.postMessage( msg, origin );
	}

	/* ---------- Pencil ---------- */
	var pencil = document.createElement( 'button' );
	pencil.id = 'mlg-pencil';
	pencil.type = 'button';
	pencil.title = 'Translate';
	pencil.setAttribute( 'data-no-translation', '' );
	document.body.appendChild( pencil );
	var hovered = null; // element under the mouse (outlined).
	var target = null; // element the pencil currently points at.

	// Second button: merge the element into one block, or split a merged block.
	var blockBtn = document.createElement( 'button' );
	blockBtn.id = 'mlg-merge';
	blockBtn.type = 'button';
	blockBtn.setAttribute( 'data-no-translation', '' );
	document.body.appendChild( blockBtn );
	var blockAction = null; // { op, o }.

	function blockFor( el ) {
		if ( el.tagName === 'MLG-T' && el.hasAttribute( 'data-mlg-block' ) ) {
			return { op: 'split', o: originals[ el.getAttribute( 'data-mlg-h' ) ] };
		}
		var host = el.closest( '[data-mlg-block]:not(mlg-t)' );
		var key = host && blocks[ host.getAttribute( 'data-mlg-block' ) ];
		return key ? { op: 'merge', o: key } : null;
	}

	function targetOf( el ) {
		if ( ! el || ! el.closest ) {
			return null;
		}
		return el.closest( 'mlg-t, [data-mlg-attr]' );
	}

	function hashOf( el ) {
		if ( el.tagName === 'MLG-T' ) {
			return el.getAttribute( 'data-mlg-h' );
		}
		var first = ( el.getAttribute( 'data-mlg-attr' ) || '' ).split( ';' )[ 0 ];
		return first.split( ':' )[ 1 ] || null;
	}

	function placePencil( el ) {
		target = el;
		var r = el.getClientRects()[ 0 ] || el.getBoundingClientRect();
		var top = Math.max( 4, r.top - 4 );
		// Just outside the text so it never covers it (the target is remembered, so the gap is safe).
		var left = Math.max( 4, r.left - 38 );
		position( pencil, left, top );
		blockAction = blockFor( el );
		if ( blockAction ) {
			blockBtn.className = 'is-' + blockAction.op;
			blockBtn.title = blockAction.op === 'merge' ? data.i18n.merge : data.i18n.split;
			position( blockBtn, Math.max( 4, left - 38 ), top );
		} else {
			blockBtn.style.display = 'none';
		}
	}

	function position( btn, left, top ) {
		btn.style.display = 'block';
		btn.style.top = top + 'px';
		btn.style.left = left + 'px';
		// RTL pages put the scrollbar on the left, which shifts fixed positioning: correct by the measured offset.
		var placed = btn.getBoundingClientRect();
		if ( Math.abs( placed.left - left ) > 0.5 || Math.abs( placed.top - top ) > 0.5 ) {
			btn.style.left = ( left - ( placed.left - left ) ) + 'px';
			btn.style.top = ( top - ( placed.top - top ) ) + 'px';
		}
	}

	document.addEventListener( 'mouseover', function ( e ) {
		if ( e.target === pencil || e.target === blockBtn ) {
			return;
		}
		var t = targetOf( e.target );
		if ( t === hovered ) {
			return;
		}
		if ( hovered ) {
			hovered.classList.remove( 'mlg-hover' );
		}
		hovered = t;
		// Moving off a string (e.g. on the way to the pencil) keeps the pencil on the last string.
		if ( t ) {
			t.classList.add( 'mlg-hover' );
			placePencil( t );
		}
	}, true );

	window.addEventListener( 'scroll', function () {
		if ( target && document.contains( target ) ) {
			placePencil( target );
		}
	}, { passive: true } );

	[ pencil, blockBtn ].forEach( function ( btn ) {
		btn.addEventListener( 'mouseenter', function () {
			if ( target ) {
				target.classList.add( 'mlg-hover' );
			}
		} );
	} );

	blockBtn.addEventListener( 'click', function ( e ) {
		e.preventDefault();
		e.stopPropagation();
		if ( blockAction ) {
			send( { type: 'mlg-block', op: blockAction.op, o: blockAction.o } );
		}
	} );

	pencil.addEventListener( 'click', function ( e ) {
		e.preventDefault();
		e.stopPropagation();
		if ( target ) {
			var h = hashOf( target );
			if ( h ) {
				send( { type: 'mlg-select', h: h } );
			}
		}
	} );

	/* ---------- Keep navigation in edit mode ---------- */
	function withParams( href ) {
		var u;
		try {
			u = new URL( href, window.location.href );
		} catch ( err ) {
			return null;
		}
		if ( u.origin !== origin ) {
			return null;
		}
		Object.keys( keep ).forEach( function ( k ) {
			u.searchParams.set( k, keep[ k ] );
		} );
		return u.toString();
	}

	document.addEventListener( 'click', function ( e ) {
		if ( e.defaultPrevented || e.button !== 0 || e.metaKey || e.ctrlKey ) {
			return;
		}
		var a = e.target.closest && e.target.closest( 'a[href]' );
		if ( ! a ) {
			return;
		}
		var href = a.getAttribute( 'href' );
		if ( ! href || href.charAt( 0 ) === '#' || /^(javascript|mailto|tel):/i.test( href ) || /\/wp-(admin|login)/.test( href ) ) {
			return;
		}
		var next = withParams( a.href );
		if ( next ) {
			e.preventDefault();
			send( { type: 'mlg-navigating' } );
			window.location.href = next;
		} else {
			e.preventDefault(); // External links stay out of the editor.
		}
	}, true );

	document.addEventListener( 'submit', function ( e ) {
		var f = e.target;
		if ( ( f.method || 'get' ).toLowerCase() === 'get' ) {
			Object.keys( keep ).forEach( function ( k ) {
				if ( ! f.querySelector( 'input[name="' + k + '"]' ) ) {
					var i = document.createElement( 'input' );
					i.type = 'hidden';
					i.name = k;
					i.value = keep[ k ];
					f.appendChild( i );
				}
			} );
		} else {
			var action = withParams( f.getAttribute( 'action' ) || window.location.href );
			if ( action ) {
				f.setAttribute( 'action', action );
			}
		}
		send( { type: 'mlg-navigating' } );
	}, true );

	/* ---------- Messages from the editor ---------- */
	function eachTarget( h, fn ) {
		document.querySelectorAll( 'mlg-t[data-mlg-h="' + h + '"]' ).forEach( function ( el ) {
			fn( el, null );
		} );
		document.querySelectorAll( '[data-mlg-attr*="' + h + '"]' ).forEach( function ( el ) {
			el.getAttribute( 'data-mlg-attr' ).split( ';' ).forEach( function ( pair ) {
				var p = pair.split( ':' );
				if ( p[ 1 ] === h ) {
					fn( el, p[ 0 ] );
				}
			} );
		} );
	}

	window.addEventListener( 'message', function ( e ) {
		if ( e.origin !== origin || ! e.data || typeof e.data.type !== 'string' ) {
			return;
		}
		var msg = e.data;
		if ( typeof msg.h !== 'string' || ! HASH.test( msg.h ) ) {
			return;
		}
		if ( msg.type === 'mlg-highlight' ) {
			document.querySelectorAll( '.mlg-selected' ).forEach( function ( el ) {
				el.classList.remove( 'mlg-selected' );
			} );
			var first = null;
			eachTarget( msg.h, function ( el ) {
				el.classList.add( 'mlg-selected' );
				first = first || el;
			} );
			if ( first && msg.scroll ) {
				first.scrollIntoView( { block: 'center', behavior: 'smooth' } );
			}
		} else if ( msg.type === 'mlg-update' && msg.lang === data.lang ) {
			var text = msg.text || originals[ msg.h ] || '';
			eachTarget( msg.h, function ( el, attr ) {
				if ( attr ) {
					if ( EDITABLE_ATTRS.indexOf( attr.toLowerCase() ) !== -1 ) {
						el.setAttribute( attr, text );
					}
				} else if ( blockTags[ msg.h ] ) {
					el.innerHTML = blockHtml( text, blockTags[ msg.h ] );
				} else {
					el.textContent = text;
				}
			} );
			// The text width changed: keep the pencil next to it.
			if ( target && document.contains( target ) && pencil.style.display === 'block' ) {
				placePencil( target );
			}
		}
	} );

	/* ---------- Blocks: placeholders back to the page's tags ---------- */
	function esc( t ) {
		var d = document.createElement( 'div' );
		d.textContent = t;
		return d.innerHTML;
	}

	function blockHtml( text, tags ) {
		var parts = text.split( /(\{\/?\d+\/?\})/ );
		var html = '';
		parts.forEach( function ( p, i ) {
			if ( i % 2 === 0 ) {
				html += esc( p );
				return;
			}
			var m = /^\{(\/?)(\d+)(\/?)\}$/.exec( p );
			var tag = tags[ m[ 2 ] ];
			if ( tag ) {
				html += m[ 1 ] ? tag[ 1 ] : tag[ 0 ];
			}
		} );
		return html;
	}

	/* ---------- Text added by scripts (dynamic.js) ---------- */
	document.addEventListener( 'mlg-dynamic-strings', function ( e ) {
		var added = [];
		e.detail.forEach( function ( found ) {
			var item = found.item;
			if ( ! originals[ item.h ] ) {
				originals[ item.h ] = item.o;
				data.strings.push( item );
				added.push( item );
			}
			found.jobs.forEach( function ( job ) {
				if ( job.attr ) {
					var marks = ( job.el.getAttribute( 'data-mlg-attr' ) || '' ).split( ';' ).filter( Boolean );
					var mark = job.attr + ':' + item.h;
					if ( marks.indexOf( mark ) === -1 ) {
						marks.push( mark );
						job.el.setAttribute( 'data-mlg-attr', marks.join( ';' ) );
					}
				} else if ( job.node.parentNode && job.node.parentNode.tagName !== 'MLG-T' ) {
					var wrap = document.createElement( 'mlg-t' );
					wrap.setAttribute( 'data-mlg-h', item.h );
					job.node.parentNode.insertBefore( wrap, job.node );
					wrap.appendChild( job.node );
				}
			} );
		} );
		if ( added.length ) {
			send( { type: 'mlg-strings-added', strings: added } );
		}
	} );

	send( { type: 'mlg-loaded', data: data } );
} )();
