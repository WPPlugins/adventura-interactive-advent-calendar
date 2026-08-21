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

	/* ---- repeatable prize rows ---- */
	function renumberPrizes() {
		$( '#advk-prizes .advk-prize' ).each( function ( i ) {
			$( this ).find( '.advk-prize-n' ).first().text( i + 1 );
		} );
	}

	var prizeUid = 0;

	$( document ).on( 'click', '#advk-add-prize', function ( e ) {
		e.preventDefault();
		var tpl = $( '#advk-prize-tpl' ).html() || '';
		prizeUid++;
		$( '#advk-prizes' ).append( tpl.replace( /__i__/g, 'new' + prizeUid ) );
		renumberPrizes();
	} );

	$( document ).on( 'click', '.advk-prize-remove', function ( e ) {
		e.preventDefault();
		var $rows = $( '#advk-prizes .advk-prize' );
		if ( $rows.length <= 1 ) {
			// Keep at least one prize row — just clear the fields instead.
			var $row = $( this ).closest( '.advk-prize' );
			$row.find( 'input[type=text], textarea, input[type=hidden]' ).val( '' );
			$row.find( '[id^="advk_prize_prev_"]' ).empty();
			return;
		}
		$( this ).closest( '.advk-prize' ).remove();
		renumberPrizes();
	} );

	$( function () { renumberPrizes(); } );
} )( jQuery );
