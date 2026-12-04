( function () {
	'use strict';

	// Reorder language rows.
	document.querySelectorAll( '.mlg-languages .mlg-move' ).forEach( function ( btn ) {
		btn.addEventListener( 'click', function () {
			var row = btn.closest( 'tr' );
			if ( 'up' === btn.dataset.dir && row.previousElementSibling ) {
				row.parentNode.insertBefore( row, row.previousElementSibling );
			} else if ( 'down' === btn.dataset.dir && row.nextElementSibling ) {
				row.parentNode.insertBefore( row.nextElementSibling, row );
			}
		} );
	} );

	// Select all strings.
	document.querySelectorAll( '.mlg-check-all' ).forEach( function ( box ) {
		box.addEventListener( 'change', function () {
			box.closest( 'table' ).querySelectorAll( 'tbody input[type=checkbox]' ).forEach( function ( c ) {
				c.checked = box.checked;
			} );
		} );
	} );

	// Confirm destructive buttons.
	document.querySelectorAll( '[data-confirm]' ).forEach( function ( btn ) {
		btn.addEventListener( 'click', function ( e ) {
			if ( ! window.confirm( btn.dataset.confirm ) ) {
				e.preventDefault();
			}
		} );
	} );

	// Mark edited rows and warn before leaving with unsaved edits.
	var dirty = false;
	document.querySelectorAll( '.mlg-strings textarea' ).forEach( function ( t ) {
		t.addEventListener( 'input', function () {
			dirty = true;
		} );
	} );
	document.querySelectorAll( '.mlg-wrap form' ).forEach( function ( f ) {
		f.addEventListener( 'submit', function () {
			dirty = false;
		} );
	} );
	window.addEventListener( 'beforeunload', function ( e ) {
		if ( dirty ) {
			e.preventDefault();
			e.returnValue = '';
		}
	} );
} )();

/* Settings: live switcher preview and API test. */
( function () {
	'use strict';

	var preview = document.getElementById( 'mlg-ls-preview' );
	if ( preview ) {
		var vars = {
			ls_bg: '--mlg-bg',
			ls_bg_hover: '--mlg-bg-hover',
			ls_text: '--mlg-text',
			ls_text_hover: '--mlg-text-hover',
			ls_border: '--mlg-border',
			ls_border_width: '--mlg-border-width',
			ls_radius: '--mlg-radius',
		};
		var sizes = { small: '12px', normal: '14px', large: '17px' };
		var apply = function () {
			var ls = preview.querySelector( '.mlg-ls' );
			if ( ! ls ) {
				return;
			}
			Object.keys( vars ).forEach( function ( name ) {
				var input = document.querySelector( '[name="' + name + '"]' );
				if ( input ) {
					ls.style.setProperty( vars[ name ], input.value + ( input.type === 'number' ? 'px' : '' ) );
				}
			} );
			var size = document.querySelector( '[name="ls_size"]' );
			if ( size ) {
				ls.style.setProperty( '--mlg-font', sizes[ size.value ] || '14px' );
			}
		};
		document.querySelectorAll( '[data-preview]' ).forEach( function ( input ) {
			input.addEventListener( 'input', apply );
			input.addEventListener( 'change', apply );
		} );
		apply();
	}

	var testBtn = document.getElementById( 'mlg-test-mt' );
	if ( testBtn && window.ajaxurl ) {
		testBtn.addEventListener( 'click', function () {
			var out = document.getElementById( 'mlg-test-mt-result' );
			out.textContent = '…';
			out.className = 'mlg-inline-result';
			var fd = new FormData();
			fd.append( 'action', 'mlg_test_mt' );
			fd.append( 'nonce', testBtn.getAttribute( 'data-nonce' ) );
			fetch( window.ajaxurl, { method: 'POST', credentials: 'same-origin', body: fd } )
				.then( function ( r ) {
					return r.json();
				} )
				.then( function ( json ) {
					out.textContent = ( json.data && json.data.message ) || '';
					out.className = 'mlg-inline-result ' + ( json.success ? 'is-ok' : 'is-error' );
				} )
				.catch( function () {
					out.textContent = 'Request failed';
					out.className = 'mlg-inline-result is-error';
				} );
		} );
	}
} )();
