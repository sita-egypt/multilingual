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
