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

	/* Insert an <img> tag into the nearest rich-text textarea (sponsor / prize /
	   donation description). The frontend makes such images click-to-enlarge. */
	$( document ).on( 'click', '.advk-insert-img', function ( e ) {
		e.preventDefault();
		var $ta = $( this ).closest( '.advk-field' ).find( 'textarea' ).first();
		if ( ! $ta.length ) { return; }

		var imgFrame = wp.media( {
			title: 'Bild einfügen',
			button: { text: 'Einfügen' },
			multiple: false,
		} );

		imgFrame.on( 'select', function () {
			var att = imgFrame.state().get( 'selection' ).first().toJSON();
			var url = ( att.sizes && att.sizes.large ) ? att.sizes.large.url : att.url;
			var alt = ( att.alt || att.title || '' ).replace( /"/g, '&quot;' );
			var tag = '<img src="' + url + '" alt="' + alt + '" />';

			var el = $ta.get( 0 );
			var start = el.selectionStart;
			var end   = el.selectionEnd;
			if ( typeof start === 'number' && typeof end === 'number' ) {
				el.value = el.value.slice( 0, start ) + tag + el.value.slice( end );
				el.selectionStart = el.selectionEnd = start + tag.length;
			} else {
				el.value += tag;
			}
			$ta.trigger( 'change' );
			el.focus();
		} );

		imgFrame.open();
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
		updateWinnerTotal();
	}

	/* Live hint: total number of prize items = sum of per-prize "Anzahl".
	   (The number of winners is a separate, manually set field.) */
	function updateWinnerTotal() {
		var total = 0;
		$( '#advk-prizes .advk-qty-input' ).each( function () {
			var n = parseInt( $( this ).val(), 10 );
			total += ( isNaN( n ) || n < 1 ) ? 1 : n;
		} );
		$( '#advk-prize-total' ).text( total );
	}

	$( document ).on( 'input change', '.advk-qty-input', updateWinnerTotal );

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
			$row.find( '.advk-qty-input' ).val( 1 );
			$row.find( '[id^="advk_prize_prev_"]' ).empty();
			updateWinnerTotal();
			return;
		}
		$( this ).closest( '.advk-prize' ).remove();
		renumberPrizes();
	} );

	$( function () { renumberPrizes(); } );
} )( jQuery );
