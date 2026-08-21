/* Live e-mail preview on the settings page: renders the chosen mail type from
   the current (possibly unsaved) form values into an iframe. */
( function () {
	'use strict';

	var M   = window.ADVK_MAIL || {};
	var OPT = M.option || 'advk_settings';

	var btn    = document.getElementById( 'advk-mail-preview-btn' );
	var iframe = document.getElementById( 'advk-mail-preview' );
	var which  = document.getElementById( 'advk-mail-which' );
	if ( ! btn || ! iframe ) { return; }

	// Which subject/body fields belong to each mail type.
	var MAP = {
		confirm:  [ 'email_subject', 'email_body' ],
		reminder: [ 'reminder_subject', 'reminder_body' ],
		winner:   [ 'winner_email_subject', 'winner_email_body' ]
	};

	function field( key ) {
		return document.querySelector( '[name="' + OPT + '[' + key + ']"]' );
	}
	function val( key ) {
		var el = field( key );
		return el ? el.value : '';
	}

	btn.addEventListener( 'click', function () {
		var w    = which ? which.value : 'confirm';
		var keys = MAP[ w ] || MAP.confirm;

		var data = new FormData();
		data.append( 'action', 'advk_email_preview' );
		data.append( 'nonce', M.nonce || '' );
		data.append( 'which', w );
		data.append( 'subject', val( keys[ 0 ] ) );
		data.append( 'body', val( keys[ 1 ] ) );
		data.append( 'email_logo_id', val( 'email_logo_id' ) );
		data.append( 'email_footer_text', val( 'email_footer_text' ) );
		data.append( 'theme', val( 'theme' ) );
		data.append( 'custom_accent', val( 'custom_accent' ) );

		btn.disabled = true;
		fetch( M.ajaxUrl, { method: 'POST', credentials: 'same-origin', body: data } )
			.then( function ( r ) { return r.text(); } )
			.then( function ( html ) {
				iframe.srcdoc = html;
				iframe.style.display = 'block';
				btn.disabled = false;
			} )
			.catch( function () { btn.disabled = false; } );
	} );
} )();
