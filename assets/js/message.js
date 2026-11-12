/* global AMET */
( function () {
	'use strict';

	var box = document.getElementById( 'amet-message' );
	if ( ! box || '1' !== box.dataset.active ) {
		return;
	}
	var bar = box.querySelector( '.amet-progress span' );
	var status = document.getElementById( 'amet-status' );
	var timer;

	// While this page is open it also drives sending, in case the background run is late.
	function tick() {
		var data = new FormData();
		data.set( 'action', 'amet_keepalive' );
		data.set( 'nonce', AMET.nonce );
		data.set( 'id', box.dataset.id );
		fetch( AMET.ajax, { method: 'POST', body: data, credentials: 'same-origin' } )
			.then( function ( r ) {
				return r.json();
			} )
			.then( function ( res ) {
				if ( ! res.success ) {
					return;
				}
				[ 'sent', 'waiting', 'failed', 'skipped', 'total' ].forEach( function ( k ) {
					var el = box.querySelector( '[data-count="' + k + '"]' );
					if ( el ) {
						el.textContent = res.data[ k ];
					}
				} );
				bar.style.width = res.data.percent + '%';
				status.innerHTML = res.data.badge;
				if ( ! res.data.active ) {
					clearInterval( timer );
					window.location.reload();
				}
			} );
	}

	timer = setInterval( tick, 15000 );
	setTimeout( tick, 1500 );
}() );
