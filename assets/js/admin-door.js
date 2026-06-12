/* Media picker wiring for the Türchen editor (logo + prize image). */
( function ( $ ) {
	'use strict';

	var frame = null;

	$( document ).on( 'click', '.advk-media-btn', function ( e ) {
		e.preventDefault();
		var $btn   = $( this );
		var target = $btn.data( 'target' );
		var prev   = $btn.data( 'prev' );

		frame = wp.media( {
			title: 'Bild wählen',
			button: { text: 'Übernehmen' },
			multiple: false,
		} );

		frame.on( 'select', function () {
			var att = frame.state().get( 'selection' ).first().toJSON();
			$( '#' + target ).val( att.id );
			var url = att.sizes && att.sizes.medium ? att.sizes.medium.url : att.url;
			$( '#' + prev ).html( '<img src="' + url + '" alt="" />' );
		} );

		frame.open();
	} );

	$( document ).on( 'click', '.advk-media-clear', function ( e ) {
		e.preventDefault();
		var $btn = $( this );
		$( '#' + $btn.data( 'target' ) ).val( '' );
		$( '#' + $btn.data( 'prev' ) ).empty();
	} );
} )( jQuery );
