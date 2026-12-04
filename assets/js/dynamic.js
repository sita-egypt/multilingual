/**
 * MultiLingual – translate text that scripts add to the page after it loaded.
 * The server already translated the original HTML; this only handles later changes.
 */
( function () {
	'use strict';

	var cfg = window.mlgDynamic;
	if ( ! cfg || ! window.MutationObserver || ! window.fetch ) {
		return;
	}

	var ATTRS = [ 'placeholder', 'title', 'alt', 'aria-label' ];
	var SKIP = 'script,style,textarea,code,kbd,samp,svg,math,noscript,template,mlg-t,[translate="no"],[data-no-translation],[data-mlg-skip],#wpadminbar,#mlg-pencil,#mlg-merge,[contenteditable=""],[contenteditable="true"]';
	if ( cfg.exclude && cfg.exclude.length ) {
		SKIP += ',' + cfg.exclude.map( function ( c ) {
			return '.' + ( window.CSS && CSS.escape ? CSS.escape( c ) : c );
		} ).join( ',' );
	}
	var letters;
	try {
		letters = new RegExp( '\\p{L}\\p{L}|[\\u3040-\\u9FFF\\uAC00-\\uD7AF]', 'u' );
	} catch ( e ) {
		letters = /[A-Za-zÀ-ɏͰ-ϿЀ-ӿ֐-׿؀-ۿ]{2}|[぀-鿿가-힯]/;
	}

	var cache = {}; // text => translation ('' when there is none).
	var queue = {}; // text => [ jobs ].
	var queued = 0;
	var timer = null;
	var written = typeof WeakSet === 'function' ? new WeakSet() : null; // Text nodes we changed.
	var translatedTexts = {}; // Translations we wrote (never sent back).

	function clean( s ) {
		return String( s ).replace( /[\s ]+/g, ' ' ).trim();
	}

	function skipped( el ) {
		try {
			return ! el || !! el.closest( SKIP );
		} catch ( e ) {
			return true;
		}
	}

	function wanted( text ) {
		return text.length > 1 && text.length <= 2000 && letters.test( text ) && ! translatedTexts[ text ];
	}

	function apply( job, t ) {
		if ( job.attr ) {
			if ( clean( job.el.getAttribute( job.attr ) || '' ) === job.text ) {
				job.el.setAttribute( job.attr, t );
			}
			return;
		}
		var node = job.node;
		if ( ! node.parentNode || clean( node.nodeValue ) !== job.text ) {
			return; // Changed again in the meantime.
		}
		var m = /^(\s*)[\s\S]*?(\s*)$/.exec( node.nodeValue );
		if ( written ) {
			written.add( node );
		}
		node.nodeValue = m[ 1 ] + t + m[ 2 ];
	}

	function add( text, job ) {
		if ( ! wanted( text ) ) {
			return;
		}
		if ( Object.prototype.hasOwnProperty.call( cache, text ) && ! cfg.preview ) {
			if ( cache[ text ] ) {
				apply( job, cache[ text ] );
			}
			return;
		}
		if ( ! queue[ text ] ) {
			queue[ text ] = [];
			queued++;
		}
		queue[ text ].push( job );
		clearTimeout( timer );
		timer = setTimeout( flush, queued >= 100 ? 0 : 250 );
	}

	function scanText( node ) {
		if ( written && written.has( node ) ) {
			written.delete( node );
			return;
		}
		if ( skipped( node.parentElement ) ) {
			return;
		}
		add( clean( node.nodeValue ), { node: node, text: clean( node.nodeValue ) } );
	}

	function scanElement( root ) {
		if ( skipped( root ) ) {
			return;
		}
		var walker = document.createTreeWalker( root, NodeFilter.SHOW_TEXT );
		var n;
		while ( ( n = walker.nextNode() ) ) {
			scanText( n );
		}
		var els = [ root ].concat( Array.prototype.slice.call( root.querySelectorAll( '[' + ATTRS.join( '],[' ) + ']' ) ) );
		els.forEach( function ( el ) {
			if ( ! el.getAttribute || skipped( el ) ) {
				return;
			}
			ATTRS.forEach( function ( a ) {
				var v = el.getAttribute( a );
				if ( v ) {
					add( clean( v ), { el: el, attr: a, text: clean( v ) } );
				}
			} );
		} );
	}

	function flush() {
		var texts = Object.keys( queue ).slice( 0, 100 );
		if ( ! texts.length ) {
			return;
		}
		var jobs = {};
		texts.forEach( function ( t ) {
			jobs[ t ] = queue[ t ];
			delete queue[ t ];
			queued--;
		} );
		if ( queued > 0 ) {
			timer = setTimeout( flush, 250 );
		}
		var fd = new FormData();
		fd.append( 'action', 'mlg_dynamic' );
		fd.append( 'lang', cfg.lang );
		fd.append( 'url', window.location.href );
		if ( cfg.nonce ) {
			fd.append( 'nonce', cfg.nonce );
		}
		if ( cfg.preview ) {
			fd.append( 'preview', '1' );
		}
		texts.forEach( function ( t, i ) {
			fd.append( 'strings[' + i + ']', t );
		} );
		fetch( cfg.ajaxUrl, { method: 'POST', credentials: 'same-origin', body: fd } )
			.then( function ( r ) {
				return r.json();
			} )
			.then( function ( json ) {
				if ( ! json || ! json.success ) {
					return;
				}
				var items = json.data.items || {};
				var found = [];
				texts.forEach( function ( text, i ) {
					var item = items[ i ];
					var t = item && item.t && typeof item.t === 'string' ? item.t : '';
					if ( cfg.preview ) {
						t = item && item.t && item.t[ cfg.lang ] ? item.t[ cfg.lang ] : '';
					}
					cache[ text ] = t;
					if ( t ) {
						translatedTexts[ clean( t ) ] = true;
					}
					jobs[ text ].forEach( function ( job ) {
						if ( t ) {
							apply( job, t );
						}
					} );
					if ( cfg.preview && item && item.h ) {
						found.push( { item: item, jobs: jobs[ text ] } );
					}
				} );
				if ( found.length ) {
					// The editor preview (preview.js) marks these so they can be selected.
					document.dispatchEvent( new CustomEvent( 'mlg-dynamic-strings', { detail: found } ) );
				}
			} )
			.catch( function () {} );
	}

	function start() {
		new MutationObserver( function ( records ) {
			records.forEach( function ( r ) {
				if ( r.type === 'characterData' ) {
					scanText( r.target );
					return;
				}
				if ( r.type === 'attributes' ) {
					// Scripts often set placeholders and titles after inserting the element.
					// In the editor, marked elements are updated by the live preview: leave them.
					var v = r.target.getAttribute( r.attributeName );
					if ( v && ! skipped( r.target ) && ! ( cfg.preview && r.target.hasAttribute( 'data-mlg-attr' ) ) ) {
						add( clean( v ), { el: r.target, attr: r.attributeName, text: clean( v ) } );
					}
					return;
				}
				Array.prototype.forEach.call( r.addedNodes, function ( n ) {
					if ( n.nodeType === 3 ) {
						scanText( n );
					} else if ( n.nodeType === 1 ) {
						scanElement( n );
					}
				} );
			} );
		} ).observe( document.body, { childList: true, subtree: true, characterData: true, attributes: true, attributeFilter: ATTRS } );
	}

	if ( document.readyState === 'loading' ) {
		document.addEventListener( 'DOMContentLoaded', start );
	} else {
		start();
	}
} )();
