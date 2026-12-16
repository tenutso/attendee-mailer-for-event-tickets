/* Messaging Settings: colour picker and the Media Library picker for the email logo. */
( function ( $ ) {
	'use strict';
	$( function () {
		$( '.amet-color' ).wpColorPicker();

		$( '.amet-image-field' ).each( function () {
			var field = $( this ),
				input = field.find( 'input[type="hidden"]' ),
				img = field.find( '.amet-image-preview' ),
				remove = field.find( '.amet-image-remove' ),
				frame;

			field.find( '.amet-image-choose' ).on( 'click', function () {
				if ( ! frame ) {
					frame = wp.media( {
						title: field.data( 'title' ),
						button: { text: field.data( 'button' ) },
						library: { type: 'image' },
						multiple: false
					} );
					frame.on( 'select', function () {
						var a = frame.state().get( 'selection' ).first().toJSON(),
							src = a.sizes && a.sizes.medium ? a.sizes.medium.url : a.url;
						input.val( a.id );
						img.attr( 'src', src ).prop( 'hidden', false );
						remove.prop( 'hidden', false );
					} );
				}
				frame.open();
			} );

			remove.on( 'click', function () {
				input.val( '' );
				img.attr( 'src', '' ).prop( 'hidden', true );
				remove.prop( 'hidden', true );
			} );
		} );
	} );
}( jQuery ) );
