/**
 * MultiLingual – runs inside the editor's preview iframe.
 * Marks strings, shows the pencil, keeps navigation inside edit mode and
 * talks to the editor (parent window) with postMessage.
 */
( function () {
	'use strict';

	var dataEl = document.getElementById( 'mlg-preview-data' );
	if ( ! dataEl || window.parent === window ) {
		return;
	}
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
	data.strings.forEach( function ( s ) {
		originals[ s.h ] = s.o;
	} );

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
		pencil.style.top = Math.max( 4, r.top - 4 ) + 'px';
		// Overlap the element's edge so the mouse can reach the pencil without leaving it.
		pencil.style.left = Math.max( 4, r.left - 30 ) + 'px';
		pencil.style.display = 'block';
	}

	document.addEventListener( 'mouseover', function ( e ) {
		if ( e.target === pencil ) {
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

	pencil.addEventListener( 'mouseenter', function () {
		if ( target ) {
			target.classList.add( 'mlg-hover' );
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
					el.setAttribute( attr, text );
				} else {
					el.textContent = text;
				}
			} );
		}
	} );

	send( { type: 'mlg-loaded', data: data } );
} )();
