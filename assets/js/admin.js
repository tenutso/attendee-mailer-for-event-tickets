/* Ask before following links and buttons that carry a data-confirm message. */
( function () {
	'use strict';
	document.addEventListener( 'click', function ( e ) {
		var el = e.target.closest ? e.target.closest( '[data-confirm]' ) : null;
		if ( el && ! window.confirm( el.getAttribute( 'data-confirm' ) ) ) {
			e.preventDefault();
		}
	} );
}() );
