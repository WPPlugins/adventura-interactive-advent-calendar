/* ============================================================
   Adventura — frontend behaviour (vanilla JS).
   Recreates the design prototype's Calendar + DoorFlow without
   React. Markup/classes mirror the prototype so the ported CSS
   applies pixel-for-pixel.
   ============================================================ */
( function () {
	'use strict';

	var STORE_KEY = 'adventura.completed';
	var EMAIL_RE = /^[^\s@]+@[^\s@]+\.[^\s@]+$/;

	// Read THIS calendar instance's own JSON data island. Each [advk_calendar]
	// embeds its own <script class="advk-data"> INSIDE its .advk-app wrapper, so
	// several calendars on one page stay fully independent. The island is read as
	// text, so it survives consent managers / cache optimizers that rewrite inline
	// <script> to type="text/plain". Falls back to the legacy window.ADVK_DATA
	// (wp_localize_script) for a single-instance page without an inner island.
	function instanceData( appEl ) {
		var el = appEl.querySelector( 'script.advk-data' );
		if ( el && el.textContent ) {
			try { return JSON.parse( el.textContent ); } catch ( e ) {}
		}
		return window.ADVK_DATA || {};
	}

	/* Everything below is created PER calendar instance so that DATA, I18N, LIVE
	   and every closure over them stay isolated between calendars on one page. */
	function createInstance( appEl ) {

	var DATA = instanceData( appEl );
	var I18N = DATA.i18n || {};

	// Per-calendar "already played" storage key, so progress on one calendar
	// never bleeds into another on the same site (e.g. the main Advent calendar
	// and a separate Easter calendar). The default calendar keeps the original
	// key for backward compatibility with existing visitors' saved progress.
	var completedKey = STORE_KEY
		+ ( ( DATA.settings && DATA.settings.calendar ) ? ':' + DATA.settings.calendar : '' );

	/* ------------------------------------------------------------
	   Cache-proof live state.
	   A full-page cache (caching plugin or a Cloudflare/edge cache) can serve
	   logged-out visitors an OLD copy of the page, in which the baked-in "today"
	   day and the security nonce are both stale: doors then stay locked past
	   midnight and participation is rejected with an expired token, while a
	   logged-in admin (who always bypasses the cache) sees everything working.
	   We therefore treat the baked DATA.today / DATA.nonce only as a first-paint
	   fallback and refresh both from an UNCACHED admin-ajax call (admin-ajax.php
	   always sends no-cache headers). The unlock day is additionally derived from
	   the visitor's own date, so the calendar opens at midnight even before that
	   call returns. Security is unaffected: the server re-validates the day and
	   the nonce on submit. */
	function computeClientToday() {
		var s = DATA.settings || {};
		var count = parseInt( s.count, 10 ) || 24;
		var ov = parseInt( s.todayOverride, 10 ) || 0;
		if ( ov >= 1 && ov <= count ) { return ov; }
		var now = new Date();
		var midnight = new Date( now.getFullYear(), now.getMonth(), now.getDate(), 0, 0, 0, 0 );
		if ( 'startdate' === s.revealMode && s.startDate ) {
			var p = String( s.startDate ).split( '-' );
			if ( 3 === p.length ) {
				var start = new Date( parseInt( p[0], 10 ), parseInt( p[1], 10 ) - 1, parseInt( p[2], 10 ), 0, 0, 0, 0 );
				if ( ! isNaN( start.getTime() ) && midnight >= start ) {
					var days = Math.floor( ( midnight - start ) / 86400000 ) + 1;
					// Clamp to one past the last door once the season is over, so
					// every door stays revealed but none counts as "today" (no
					// participation). Matches ADVK_Data::today_day() on the server.
					return Math.max( 0, Math.min( count + 1, days ) );
				}
			}
			return 0;
		}
		// Advent mode: doors map to December dates (month index 11). After the
		// season (Dec 25+ and all months outside December) clamp to count+1 so
		// every door stays revealed but participation is closed — matches the
		// server. Resets to the daily countdown on 1 December.
		if ( 11 === now.getMonth() ) { return Math.min( count + 1, now.getDate() ); }
		return count + 1;
	}

	var LIVE = {
		today: ( function () {
			var c = computeClientToday();
			var baked = parseInt( DATA.today, 10 ) || 0;
			// Before the season the client value is 0; during it, prefer whichever
			// is set so a missing config field can never lock the whole calendar.
			return c || baked;
		} )(),
		nonce: DATA.nonce || ''
	};

	/* Refresh today + nonce from the uncached endpoint. cb() runs on success
	   AND failure, so callers can proceed either way. */
	function refreshState( cb ) {
		var url;
		try {
			var ajax = DATA.ajaxUrl || '';
			var cal = ( DATA.settings && DATA.settings.calendar ) ? DATA.settings.calendar : '';
			url = ajax + ( ajax.indexOf( '?' ) >= 0 ? '&' : '?' )
				+ 'action=advk_state&calendar=' + encodeURIComponent( cal ) + '&_=' + Date.now();
		} catch ( e ) { if ( cb ) { cb(); } return; }
		fetch( url, { method: 'GET', credentials: 'same-origin', cache: 'no-store' } )
			.then( function ( r ) { return r.json(); } )
			.then( function ( res ) {
				if ( res && res.success && res.data ) {
					if ( res.data.nonce ) { LIVE.nonce = res.data.nonce; }
					if ( null != res.data.today ) { LIVE.today = parseInt( res.data.today, 10 ) || 0; }
					// Hydrate door content delivered by the uncached endpoint. Used
					// when future doors are veiled in the (cacheable) data island:
					// as a door opens, its real content arrives here and is merged
					// into the existing door objects in place, so the renderer — which
					// holds a reference to the same array — picks it up on redraw.
					if ( res.data.doors && res.data.doors.length && DATA.doors && DATA.doors.length ) {
						var byDay = {};
						res.data.doors.forEach( function ( dd ) { if ( dd && null != dd.day ) { byDay[ dd.day ] = dd; } } );
						DATA.doors.forEach( function ( d ) {
							if ( ! d || ! byDay[ d.day ] ) { return; }
							// Only flag a redraw when this door was actually veiled
							// (no content yet) — avoids a needless redraw on fresh loads.
							var veiled = ( ! d.quiz || ! d.quiz.length ) && ! d.prize
								&& ( ! d.prizes || ! d.prizes.length );
							var src = byDay[ d.day ];
							for ( var k in src ) {
								if ( Object.prototype.hasOwnProperty.call( src, k ) ) { d[ k ] = src[ k ]; }
							}
							if ( veiled ) { LIVE.hydrated = true; }
						} );
					}
				}
				if ( cb ) { cb(); }
			} )
			.catch( function () { if ( cb ) { cb(); } } );
	}

	/* Translatable string lookup with a (German) fallback so the UI still
	   works if a string is missing from the localized map. */
	function t( key, fallback ) {
		return ( I18N[ key ] != null && I18N[ key ] !== '' ) ? I18N[ key ] : fallback;
	}

	/* printf-style formatter: supports both sequential %s and positional
	   %1$s / %2$s tokens. */
	function fmt( str ) {
		var args = Array.prototype.slice.call( arguments, 1 );
		var seq = 0;
		return String( str ).replace( /%(?:(\d+)\$)?s/g, function ( _m, pos ) {
			var idx = pos ? ( parseInt( pos, 10 ) - 1 ) : seq++;
			return ( args[ idx ] != null ) ? args[ idx ] : '';
		} );
	}

	/* ---------- tiny DOM helper ---------- */
	function h( tag, attrs ) {
		var el = document.createElement( tag );
		attrs = attrs || {};
		Object.keys( attrs ).forEach( function ( k ) {
			var v = attrs[ k ];
			if ( null === v || false === v || undefined === v ) {
				return;
			}
			if ( 'class' === k ) {
				el.className = v;
			} else if ( 'html' === k ) {
				el.innerHTML = v;
			} else if ( 'text' === k ) {
				el.textContent = v;
			} else if ( 0 === k.indexOf( 'on' ) && typeof v === 'function' ) {
				el.addEventListener( k.slice( 2 ).toLowerCase(), v );
			} else if ( 'disabled' === k ) {
				if ( v ) { el.setAttribute( 'disabled', 'disabled' ); }
			} else {
				el.setAttribute( k, v );
			}
		} );
		for ( var i = 2; i < arguments.length; i++ ) {
			var c = arguments[ i ];
			if ( null === c || undefined === c || false === c ) { continue; }
			if ( Array.isArray( c ) ) {
				c.forEach( function ( cc ) { if ( cc ) { el.appendChild( cc ); } } );
			} else if ( typeof c === 'string' || typeof c === 'number' ) {
				el.appendChild( document.createTextNode( String( c ) ) );
			} else {
				el.appendChild( c );
			}
		}
		return el;
	}

	/* ---------- image lightbox (enlarge a prize image) ---------- */
	function openLightbox( src, alt ) {
		if ( ! src ) { return; }
		var ov = document.createElement( 'div' );
		ov.className = 'advk-lightbox';
		var img = document.createElement( 'img' );
		img.src = src;
		img.alt = alt || '';
		ov.appendChild( img );

		function close() {
			if ( ov.parentNode ) { ov.parentNode.removeChild( ov ); }
			document.removeEventListener( 'keydown', onKey );
		}
		function onKey( e ) { if ( e.key === 'Escape' ) { close(); } }

		ov.addEventListener( 'click', close );
		document.addEventListener( 'keydown', onKey );
		document.body.appendChild( ov );
	}

	/* ---------- rich text (admin HTML) with click-to-enlarge images ---------- */
	/* Render an admin-authored HTML string as a .step-text block and make every
	   embedded <img> open in the lightbox on click. */
	function makeRichText( htmlStr, extraClass ) {
		var el = h( 'div', { class: 'step-text' + ( extraClass ? ' ' + extraClass : '' ), html: htmlStr } );
		var imgs = el.querySelectorAll( 'img' );
		Array.prototype.forEach.call( imgs, function ( im ) {
			im.classList.add( 'zoomable' );
			if ( ! im.getAttribute( 'title' ) ) {
				im.setAttribute( 'title', t( 'zoomHint', 'Zum Vergrößern klicken' ) );
			}
			im.addEventListener( 'click', function () {
				openLightbox( im.currentSrc || im.src, im.alt || '' );
			} );
		} );
		return el;
	}

	/* Total prizes/winners for a door: server prizeTotal, else sum of per-prize
	   quantities, else the prize row count. */
	function prizeTotalOf( data ) {
		if ( data && typeof data.prizeTotal === 'number' && data.prizeTotal > 0 ) { return data.prizeTotal; }
		if ( data && Array.isArray( data.prizes ) && data.prizes.length ) {
			return data.prizes.reduce( function ( sum, p ) { return sum + ( ( p && p.qty > 0 ) ? p.qty : 1 ); }, 0 );
		}
		return 1;
	}

	/* ---------- particles (snow) ---------- */
	function startSnow( appEl ) {
		if ( window.matchMedia && window.matchMedia( '(prefers-reduced-motion: reduce)' ).matches ) { return; }
		if ( appEl.querySelector( '.advk-particles' ) ) { return; }
		var canvas = document.createElement( 'canvas' );
		canvas.className = 'advk-particles';
		appEl.appendChild( canvas );
		var ctx = canvas.getContext( '2d' );
		if ( ! ctx ) { return; }

		var flakes = [];
		function resize() {
			canvas.width  = appEl.offsetWidth || 1;
			canvas.height = appEl.offsetHeight || 1;
		}
		resize();
		var count = Math.max( 20, Math.min( 110, Math.round( canvas.width / 14 ) ) );
		for ( var i = 0; i < count; i++ ) {
			flakes.push( {
				x: Math.random() * canvas.width,
				y: Math.random() * canvas.height,
				r: 1 + Math.random() * 3,
				s: 0.4 + Math.random() * 1.3,
				d: Math.random() * Math.PI * 2
			} );
		}
		function draw() {
			ctx.clearRect( 0, 0, canvas.width, canvas.height );
			ctx.fillStyle   = 'rgba(255,255,255,0.9)';
			ctx.shadowColor = 'rgba(120,140,170,0.6)';
			ctx.shadowBlur  = 2;
			for ( var i = 0; i < flakes.length; i++ ) {
				var f = flakes[ i ];
				f.y += f.s; f.x += Math.sin( f.d ) * 0.5; f.d += 0.01;
				if ( f.y > canvas.height + 6 ) { f.y = -6; f.x = Math.random() * canvas.width; }
				ctx.beginPath(); ctx.arc( f.x, f.y, f.r, 0, Math.PI * 2 ); ctx.fill();
			}
			requestAnimationFrame( draw );
		}
		draw();
		window.addEventListener( 'resize', resize );
	}

	/* ---------- social share buttons (share the personal referral link) ---------- */
	function shareButtons( url ) {
		if ( ! url ) { return null; }
		var msg = t( 'shareText', 'Mach mit beim Gewinnspiel!' );
		var u   = encodeURIComponent( url );
		var m   = encodeURIComponent( msg + ' ' + url );
		var links = [
			{ label: 'WhatsApp', href: 'https://wa.me/?text=' + m },
			{ label: 'Facebook', href: 'https://www.facebook.com/sharer/sharer.php?u=' + u },
			{ label: 'X', href: 'https://twitter.com/intent/tweet?text=' + encodeURIComponent( msg ) + '&url=' + u },
			{ label: t( 'shareEmail', 'E-Mail' ), href: 'mailto:?subject=' + encodeURIComponent( msg ) + '&body=' + m }
		];
		var wrap = h( 'div', { class: 'advk-share' } );
		links.forEach( function ( l ) {
			wrap.appendChild( h( 'a', { href: l.href, target: '_blank', rel: 'noopener nofollow' },
				document.createTextNode( l.label ) ) );
		} );
		return wrap;
	}

	/* ---------- Cloudflare Turnstile (explicit render) ---------- */
	function renderTurnstile( el, siteKey, onToken ) {
		if ( ! el || el.getAttribute( 'data-rendered' ) ) { return; }
		function doRender() {
			if ( window.turnstile && window.turnstile.render ) {
				el.setAttribute( 'data-rendered', '1' );
				try {
					window.turnstile.render( el, {
						sitekey: siteKey,
						callback: function ( token ) { onToken( token || '' ); },
						'expired-callback': function () { onToken( '' ); },
						'error-callback': function () { onToken( '' ); }
					} );
				} catch ( err ) {}
				return true;
			}
			return false;
		}
		if ( doRender() ) { return; }
		// The api.js loads async — poll briefly until window.turnstile is ready.
		var tries = 0;
		var iv = setInterval( function () {
			tries++;
			if ( doRender() || tries > 40 ) { clearInterval( iv ); }
		}, 200 );
	}

	/* ---------- icons (ported from icons.jsx) ---------- */
	var ICONS = {
		lock: '<rect x="4.5" y="10.5" width="15" height="10" rx="2.2"/><path d="M8 10.5V7.5a4 4 0 0 1 8 0v3"/><circle cx="12" cy="15.3" r="1.3" fill="currentColor" stroke="none"/>',
		check: '<path d="M5 12.5l4.5 4.5L19 7"/>',
		star: '<path d="M12 2.2l2.7 6.1 6.6.6-5 4.4 1.5 6.5L12 16.9 6.2 20.4l1.5-6.5-5-4.4 6.6-.6z"/>',
		close: '<path d="M6 6l12 12M18 6L6 18"/>',
		chevron: '<path d="M9 6l6 6-6 6"/>',
		external: '<path d="M13 4h7v7"/><path d="M20 4l-9 9"/><path d="M18 14v4a2 2 0 0 1-2 2H6a2 2 0 0 1-2-2V8a2 2 0 0 1 2-2h4"/>',
		arrowLeft: '<path d="M15 6l-6 6 6 6"/>',
		gift: '<rect x="3.5" y="8.5" width="17" height="12" rx="1.6"/><path d="M3.5 12.5h17M12 8.5v12"/><path d="M12 8.5C9.5 8.5 7.5 7 7.5 5.4 7.5 4.3 8.4 4 9 4c2 0 3 4.5 3 4.5zM12 8.5c2.5 0 4.5-1.5 4.5-3.1C16.5 4.3 15.6 4 15 4c-2 0-3 4.5-3 4.5z"/>',
		instagram: '<rect x="3.5" y="3.5" width="17" height="17" rx="5"/><circle cx="12" cy="12" r="4"/><circle cx="17" cy="7" r="1.1" fill="currentColor" stroke="none"/>',
		facebook: '<path d="M14.5 7.5h2V4.5h-2.4C12.3 4.5 11 6 11 8v2H8.8v3H11v6.5h3V13h2.4l.4-3H14V8.3c0-.5.2-.8.8-.8z"/>',
		tiktok: '<path d="M14 4.5v9.8a3.3 3.3 0 1 1-3.3-3.3"/><path d="M14 6.2c.7 1.7 2.2 2.9 4 3.1"/>',
		youtube: '<rect x="3" y="6.5" width="18" height="11" rx="3"/><path d="M10.5 9.5l4 2.5-4 2.5z" fill="currentColor" stroke="none"/>',
		linkedin: '<rect x="3.5" y="3.5" width="17" height="17" rx="3"/><path d="M7.5 10.5V16M7.5 7.6v.01M11 16v-3.2a1.8 1.8 0 0 1 3.6 0V16M11 10.5V16"/>',
		newsletter: '<rect x="3.5" y="5.5" width="17" height="13" rx="2"/><path d="M4 7l8 6 8-6"/>'
	};
	// icons that are filled rather than stroked
	var FILLED = { star: true };

	function icon( name, size ) {
		size = size || 20;
		var inner = ICONS[ name ];
		if ( ! inner ) { return document.createTextNode( '' ); }
		var svg = document.createElementNS( 'http://www.w3.org/2000/svg', 'svg' );
		svg.setAttribute( 'viewBox', '0 0 24 24' );
		svg.setAttribute( 'width', size );
		svg.setAttribute( 'height', size );
		if ( FILLED[ name ] ) {
			svg.setAttribute( 'fill', 'currentColor' );
		} else {
			svg.setAttribute( 'fill', 'none' );
			svg.setAttribute( 'stroke', 'currentColor' );
			svg.setAttribute( 'stroke-width', '1.8' );
			svg.setAttribute( 'stroke-linecap', 'round' );
			svg.setAttribute( 'stroke-linejoin', 'round' );
		}
		svg.innerHTML = inner;
		return svg;
	}

	var SOCIAL_META = {
		instagram: { label: 'Instagram', glyph: 'instagram' },
		facebook: { label: 'Facebook', glyph: 'facebook' },
		tiktok: { label: 'TikTok', glyph: 'tiktok' },
		youtube: { label: 'YouTube', glyph: 'youtube' },
		linkedin: { label: 'LinkedIn', glyph: 'linkedin' },
		newsletter: { label: 'Newsletter', glyph: 'newsletter' }
	};

	/* ---------- striped SVG placeholders (ported from icons.jsx) ---------- */
	function logoPlaceholder( label ) {
		var hh = 60;
		var id = 'lp' + Math.random().toString( 36 ).slice( 2, 7 );
		var wrap = h( 'div', { class: 'advk-ph' } );
		wrap.innerHTML =
			'<svg width="100%" height="' + hh + '" viewBox="0 0 320 ' + hh + '" preserveAspectRatio="xMidYMid meet" style="display:block" role="img" aria-label="' + esc( label ) + '">' +
			'<defs><pattern id="' + id + '" width="10" height="10" patternUnits="userSpaceOnUse" patternTransform="rotate(45)">' +
			'<rect width="10" height="10" fill="var(--surface-2)"/><line x1="0" y1="0" x2="0" y2="10" stroke="var(--line)" stroke-width="6"/></pattern></defs>' +
			'<rect x="0.5" y="0.5" width="319" height="' + ( hh - 1 ) + '" rx="8" fill="url(#' + id + ')" stroke="var(--line)" stroke-dasharray="4 4"/>' +
			'<text x="160" y="' + ( hh / 2 + 4 ) + '" text-anchor="middle" fill="var(--ink-soft)" font-family="ui-monospace, monospace" font-size="12" letter-spacing="0.5">' + esc( label ) + '</text></svg>';
		return wrap;
	}

	function prizePlaceholder( label ) {
		var id = 'pp' + Math.random().toString( 36 ).slice( 2, 7 );
		var W = 600, H = Math.round( W * 0.62 );
		var wrap = h( 'div', { class: 'advk-ph', style: 'width:100%;height:100%' } );
		wrap.innerHTML =
			'<svg width="100%" viewBox="0 0 ' + W + ' ' + H + '" preserveAspectRatio="xMidYMid slice" style="display:block;width:100%;height:100%" role="img" aria-label="' + esc( label ) + '">' +
			'<defs><pattern id="' + id + '" width="16" height="16" patternUnits="userSpaceOnUse" patternTransform="rotate(45)">' +
			'<rect width="16" height="16" fill="var(--surface-2)"/><line x1="0" y1="0" x2="0" y2="16" stroke="var(--line)" stroke-width="9"/></pattern></defs>' +
			'<rect width="' + W + '" height="' + H + '" fill="url(#' + id + ')"/>' +
			'<g opacity="0.85"><rect x="' + ( W / 2 - 30 ) + '" y="' + ( H / 2 - 34 ) + '" width="60" height="48" rx="4" fill="none" stroke="var(--ink-soft)" stroke-width="2"/>' +
			'<path d="M' + ( W / 2 - 30 ) + ' ' + ( H / 2 + 4 ) + ' l20 -18 14 12 12 -10 14 12" fill="none" stroke="var(--ink-soft)" stroke-width="2" stroke-linejoin="round"/>' +
			'<circle cx="' + ( W / 2 + 14 ) + '" cy="' + ( H / 2 - 20 ) + '" r="5" fill="var(--ink-soft)"/></g>' +
			'<text x="' + ( W / 2 ) + '" y="' + ( H / 2 + 34 ) + '" text-anchor="middle" fill="var(--ink-soft)" font-family="ui-monospace, monospace" font-size="13" letter-spacing="0.5">' + esc( label ) + '</text></svg>';
		return wrap;
	}

	function esc( s ) {
		return String( s == null ? '' : s ).replace( /[&<>"']/g, function ( c ) {
			return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[ c ];
		} );
	}

	/* ---------- progress persistence ---------- */
	function loadCompleted() {
		try {
			var raw = localStorage.getItem( completedKey );
			return new Set( raw ? JSON.parse( raw ) : [] );
		} catch ( e ) { return new Set(); }
	}
	function saveCompleted( set ) {
		try { localStorage.setItem( completedKey, JSON.stringify( [].concat( Array.from( set ) ) ) ); } catch ( e ) {}
	}

	function pad2( n ) { return ( n < 10 ? '0' : '' ) + n; }

	/* Longest run of consecutive completed days (the player's "streak"). */
	function longestStreak( set ) {
		if ( ! set.size ) { return 0; }
		var arr = Array.from( set ).map( Number ).sort( function ( a, b ) { return a - b; } );
		var best = 1, cur = 1;
		for ( var i = 1; i < arr.length; i++ ) {
			cur = ( arr[ i ] === arr[ i - 1 ] + 1 ) ? cur + 1 : 1;
			if ( cur > best ) { best = cur; }
		}
		return best;
	}

	function reducedMotion() {
		return window.matchMedia && window.matchMedia( '(prefers-reduced-motion: reduce)' ).matches;
	}

	/* Lightweight canvas confetti burst — no dependencies. */
	function confettiBurst() {
		if ( reducedMotion() ) { return; }
		var canvas = document.createElement( 'canvas' );
		canvas.className = 'advk-confetti';
		canvas.style.cssText = 'position:fixed;inset:0;width:100%;height:100%;pointer-events:none;z-index:100000';
		document.body.appendChild( canvas );
		var ctx = canvas.getContext( '2d' );
		var dpr = window.devicePixelRatio || 1;
		var W = window.innerWidth, H = window.innerHeight;
		canvas.width = W * dpr; canvas.height = H * dpr;
		ctx.setTransform( dpr, 0, 0, dpr, 0, 0 );
		var colors = [ '#b4452e', '#2f6b4f', '#caa24a', '#d65a3c', '#3a6ea5', '#e8c468' ];
		var parts = [];
		for ( var i = 0; i < 150; i++ ) {
			parts.push( {
				x: W / 2 + ( Math.random() - 0.5 ) * 140,
				y: H / 3 + ( Math.random() - 0.5 ) * 40,
				vx: ( Math.random() - 0.5 ) * 9,
				vy: Math.random() * -11 - 4,
				g: 0.22 + Math.random() * 0.16,
				s: 6 + Math.random() * 7,
				rot: Math.random() * Math.PI,
				vr: ( Math.random() - 0.5 ) * 0.35,
				c: colors[ i % colors.length ]
			} );
		}
		var start = performance.now(), dur = 2600;
		function frame( now ) {
			var t = now - start;
			ctx.clearRect( 0, 0, W, H );
			parts.forEach( function ( p ) {
				p.vy += p.g; p.x += p.vx; p.y += p.vy; p.rot += p.vr;
				ctx.save();
				ctx.translate( p.x, p.y );
				ctx.rotate( p.rot );
				ctx.globalAlpha = Math.max( 0, 1 - t / dur );
				ctx.fillStyle = p.c;
				ctx.fillRect( -p.s / 2, -p.s / 2, p.s, p.s * 0.42 );
				ctx.restore();
			} );
			if ( t < dur ) { requestAnimationFrame( frame ); }
			else if ( canvas.parentNode ) { canvas.parentNode.removeChild( canvas ); }
		}
		requestAnimationFrame( frame );
	}

	/* ---- Festive sounds: short synthesized melodies via Web Audio ---- */
	/* Each note is [ frequencyHz, startOffsetSec, durationSec ]. */
	var MELODIES = {
		chime:   { wave: 'sine',     notes: [ [ 523.25, 0, 0.5 ], [ 659.25, 0.12, 0.5 ], [ 783.99, 0.24, 0.55 ] ] },
		fanfare: { wave: 'triangle', notes: [ [ 392.00, 0, 0.18 ], [ 523.25, 0.15, 0.18 ], [ 659.25, 0.30, 0.18 ], [ 783.99, 0.45, 0.6 ] ] },
		bells:   { wave: 'sine',     notes: [ [ 1046.50, 0, 0.5 ], [ 783.99, 0.16, 0.5 ], [ 659.25, 0.32, 0.65 ] ] },
		twinkle: { wave: 'sine',     notes: [ [ 523.25, 0, 0.28 ], [ 523.25, 0.3, 0.28 ], [ 783.99, 0.6, 0.28 ], [ 783.99, 0.9, 0.28 ], [ 880.00, 1.2, 0.28 ], [ 880.00, 1.5, 0.28 ], [ 783.99, 1.8, 0.5 ] ] },
		arcade:  { wave: 'square',   notes: [ [ 523.25, 0, 0.1 ], [ 659.25, 0.1, 0.1 ], [ 783.99, 0.2, 0.1 ], [ 1046.50, 0.3, 0.4 ] ] }
	};
	var advkAudioCtx = null;

	/* Create/resume a shared AudioContext. Must run inside a user gesture
	   (e.g. a click) at least once so browsers allow later playback —
	   otherwise the context stays "suspended" and no sound is heard. */
	function unlockAudio() {
		try {
			var AC = window.AudioContext || window.webkitAudioContext;
			if ( ! AC ) { return null; }
			if ( ! advkAudioCtx ) { advkAudioCtx = new AC(); }
			if ( advkAudioCtx.state === 'suspended' && advkAudioCtx.resume ) { advkAudioCtx.resume(); }
			return advkAudioCtx;
		} catch ( e ) { return null; }
	}

	/* Play one of the predefined melodies on the shared context. */
	function playMelody( name ) {
		var ac = unlockAudio();
		if ( ! ac ) { return; }
		var m = MELODIES[ name ] || MELODIES.chime;
		var base = ac.currentTime + 0.03;
		m.notes.forEach( function ( n ) {
			var o = ac.createOscillator(), g = ac.createGain();
			o.type = m.wave;
			o.frequency.value = n[ 0 ];
			o.connect( g ); g.connect( ac.destination );
			var t = base + n[ 1 ];
			var d = n[ 2 ];
			g.gain.setValueAtTime( 0.0001, t );
			g.gain.exponentialRampToValueAtTime( 0.12, t + 0.03 );
			g.gain.exponentialRampToValueAtTime( 0.0001, t + d );
			o.start( t ); o.stop( t + d + 0.05 );
		} );
	}

	/* ============================================================
	   App
	   ============================================================ */
	function App( appEl ) {
		var root = appEl.querySelector( '.advk-root' );
		// The [advk_winners] block reuses the .advk-app wrapper (for the scoped
		// theme CSS) but has no .advk-root — it is server-rendered, not a calendar.
		// Bail out cleanly so it is never treated as a calendar instance.
		if ( ! root ) { return; }
		var settings = DATA.settings || {};
		var doors = DATA.doors || [];
		var today = LIVE.today;
		var completed = loadCompleted();
		// Keep only completions for days that actually exist in THIS calendar, so a
		// stale or cross-calendar entry can never show nonsense like "2 von 1".
		( function () {
			var valid = {};
			doors.forEach( function ( d ) { if ( d && null != d.day ) { valid[ d.day ] = true; } } );
			var changed = false;
			Array.from( completed ).forEach( function ( day ) {
				if ( ! valid[ day ] ) { completed.delete( day ); changed = true; }
			} );
			if ( changed ) { saveCompleted( completed ); }
		} )();
		var countdownTimer = null;

		function dayState( d ) {
			return d < today ? 'past' : ( d === today ? 'today' : 'future' );
		}

		function startCountdown( timeEl ) {
			if ( countdownTimer ) { clearInterval( countdownTimer ); countdownTimer = null; }
			if ( ! timeEl ) { return; }
			function tick() {
				var now = new Date();
				var next = new Date( now.getFullYear(), now.getMonth(), now.getDate() + 1, 0, 0, 0, 0 );
				var diff = Math.max( 0, next - now );
				var hrs = Math.floor( diff / 3600000 );
				var min = Math.floor( ( diff % 3600000 ) / 60000 );
				var sec = Math.floor( ( diff % 60000 ) / 1000 );
				timeEl.textContent = pad2( hrs ) + ':' + pad2( min ) + ':' + pad2( sec );
			}
			tick();
			countdownTimer = setInterval( tick, 1000 );
		}

		function renderCalendar() {
			root.innerHTML = '';

			var total = doors.length || 24;
			var pct = total ? Math.round( ( completed.size / total ) * 100 ) : 0;
			var streak = longestStreak( completed );

			var progress = h( 'div', { class: 'cal-progress' },
				h( 'div', { class: 'cal-progress-top' },
					h( 'span', { class: 'pc' }, icon( 'star', 15 ) ),
					h( 'span', {},
						h( 'b', { text: String( completed.size ) } ),
						document.createTextNode( fmt( t( 'playedSuffix', ' von %1$s %2$s gespielt' ), total, ( 1 === total ? ( settings.itemSingular || 'Türchen' ) : ( settings.itemPlural || 'Türchen' ) ) ) )
					),
					streak >= 2 ? h( 'span', { class: 'cal-streak', text: fmt( t( 'streak', '🔥 Serie: %s' ), streak ) } ) : null
				),
				h( 'div', { class: 'cal-bar' }, h( 'span', { class: 'cal-bar-fill', style: 'width:' + pct + '%' } ) ),
				completed.size >= total ? h( 'p', { class: 'cal-alldone', text: fmt( t( 'allDone', 'Stark! Du hast alle %s gespielt.' ), ( settings.itemPlural || 'Türchen' ) ) } ) : null
			);

			var headChildren = [
				h( 'span', { class: 'cal-eyebrow' },
					document.createTextNode( ( settings.eyebrow || 'Adventura' ) + ' ' ),
					h( 'span', { class: 'yr', text: String( settings.year || '' ) } )
				),
				h( 'h1', { class: 'cal-title serif', html: esc( settings.title1 || '' ) + '<br/><em>' + esc( settings.title2 || '' ) + '</em>' } ),
				h( 'p', { class: 'cal-sub', text: settings.subtitle || '' } )
			];

			// Live countdown to the next door (only during the active season).
			var cdTime = null;
			if ( today >= 1 && today < ( doors.length || 24 ) ) {
				cdTime = h( 'b', { class: 'cd-time', text: '--:--:--' } );
				headChildren.push( h( 'div', { class: 'cal-countdown' },
					h( 'span', { class: 'cd-dot' } ),
					h( 'span', { class: 'cd-label', text: fmt( t( 'countdownLabel', 'Nächstes %s in ' ), ( settings.itemSingular || 'Türchen' ) ) } ),
					cdTime
				) );
			}
			headChildren.push( progress );

			var head = h.apply( null, [ 'header', { class: 'cal-head' } ].concat( headChildren ) );
			startCountdown( cdTime );

			var layout = ( settings.layout === 'scene' ) ? 'cal-scene' : 'cal-grid';
			var grid = h( 'div', { class: layout } );
			doors.forEach( function ( d ) {
				grid.appendChild( h( 'div', { class: 'door-wrap' }, makeDoor( d ) ) );
			} );

			var shellChildren = [ head, grid ];
			if ( settings.adminPreview ) {
				shellChildren.unshift( h( 'div', { class: 'advk-admin-note',
					text: t( 'adminPreviewNote', 'Adminvorschau: Für dich sind alle Türchen entsperrt und spielbar — Besucher sehen die normale Tages-Sperre.' ) } ) );
			}
			if ( settings.share ) {
				var pageUrl = ( ( window.location && window.location.origin ) || '' ) + ( ( window.location && window.location.pathname ) || '' );
				var sb = shareButtons( pageUrl );
				if ( sb ) {
					shellChildren.push( h( 'div', { class: 'advk-share-row' },
						h( 'span', { class: 'advk-share-label', text: t( 'shareCalendar', 'Kalender teilen:' ) } ),
						sb
					) );
				}
			}
			if ( settings.credit ) {
				shellChildren.push( h( 'div', { class: 'cal-credit' },
					h( 'a', {
						class: 'cal-credit-link',
						href: settings.creditUrl || 'https://dimendia.de/apps.html',
						target: '_blank',
						rel: 'noopener nofollow'
					}, settings.creditText || 'Adventura Plugin by DIMENDIA' )
				) );
			}
			root.appendChild( h.apply( null, [ 'div', { class: 'cal-shell' } ].concat( shellChildren ) ) );
		}

		function makeDoor( d ) {
			var state = dayState( d.day );
			var done = completed.has( d.day );
			var locked = state === 'future' && ! settings.adminPreview;
			var doorStyle = settings.doorStyle || 'classic';
			// Pro: an optional "opened" graphic replaces the tile once the door is done.
			var faceImg = ( done && d.imageOpened && String( d.imageOpened ).length ) ? d.imageOpened : d.image;
			var hasImg = !! ( faceImg && String( faceImg ).length );
			var cls = 'door door--' + doorStyle + ( hasImg ? ' door--custom' : '' ) + ' state--' + state + ( done ? ' is-done' : '' );

			var face = h( 'span', {
				class: 'door-face',
				style: hasImg ? ( 'background-image:url("' + encodeURI( faceImg ) + '")' ) : null
			} );
			if ( ! hasImg && done && doorStyle !== 'ornament' ) {
				face.appendChild( h( 'span', { class: 'topbar' } ) );
			}
			if ( ! hasImg && doorStyle === 'gift' && ! locked ) {
				face.appendChild( h( 'span', { class: 'gift-v' } ) );
				face.appendChild( h( 'span', { class: 'gift-h' } ) );
			}
			face.appendChild( h( 'span', { class: 'door-num', text: String( d.day ) } ) );
			if ( locked ) {
				face.appendChild( h( 'span', { class: 'lock' }, icon( 'lock', 15 ) ) );
			}

			var btn = h( 'button', {
				class: cls,
				disabled: locked,
				'aria-label': locked ? fmt( t( 'doorLockedAria', '%1$s %2$s — noch geschlossen' ), ( settings.itemSingular || 'Türchen' ), d.day ) : fmt( t( 'doorOpenAria', '%1$s %2$s öffnen' ), ( settings.itemSingular || 'Türchen' ), d.day ),
				onClick: function () { if ( ! locked ) { openFlow( d ); } }
			} );
			if ( state === 'today' ) {
				btn.appendChild( h( 'span', { class: 'badge-today', text: t( 'today', 'Heute' ) } ) );
			}
			btn.appendChild( face );
			if ( done ) {
				btn.appendChild( h( 'span', { class: 'badge-done' }, icon( 'check', 16 ) ) );
			}
			return btn;
		}

		function markComplete( day ) {
			completed.add( day );
			saveCompleted( completed );
		}

		/* ---------- door participation flow ---------- */
		function openFlow( data ) {
			new DoorFlow( appEl, data, settings, function ( day ) {
				markComplete( day );
				// Redraw the grid FIRST so the tile immediately shows the "opened"
				// graphic + done state. The celebratory effects are secondary and
				// must never block the redraw (a throw in confetti/audio would
				// otherwise leave the tile stale until a reload).
				try { renderCalendar(); } catch ( e ) {}
				try { confettiBurst(); } catch ( e ) {}
				try { if ( settings.sound ) { playMelody( settings.melody ); } } catch ( e ) {}
			} );
		}

		renderCalendar();
		// Correct the unlock day from the authoritative, uncached endpoint and
		// pick up a fresh nonce — this is what defeats a stale full-page cache.
		refreshState( function () {
			if ( today !== LIVE.today || LIVE.hydrated ) {
				today = LIVE.today;
				LIVE.hydrated = false;
				try { renderCalendar(); } catch ( e ) {}
			}
		} );
		if ( settings.particles === 'snow' ) { startSnow( appEl ); }
	}

	/* ============================================================
	   DoorFlow modal
	   ============================================================ */
	function DoorFlow( appEl, data, settings, onComplete ) {
		var quizMode = settings.quizMode || 'guided';
		var quiz = Array.isArray( data.quiz ) ? data.quiz : [];

		// Participation is only allowed on the door's own day. Past doors can
		// still be opened (sponsor + prize) but show an "entry closed" notice
		// instead of the quiz/form. The server enforces the same rule. Days
		// flagged as "late open" (settings.openDays, e.g. outage make-up days)
		// additionally keep the form available.
		var todayDay   = LIVE.today;
		var thisDay    = parseInt( data.day, 10 );
		var openDays   = Array.isArray( settings.openDays ) ? settings.openDays : [];
		var lateOpen   = openDays.indexOf( thisDay ) !== -1;
		var canEnter   = ( thisDay === todayDay ) || lateOpen || !! settings.adminPreview;

		// Admin can hide the sponsor branding and/or the prizes (e.g. a plain
		// "doors + text" calendar). Defaults: both shown.
		var showSponsor = settings.showSponsor !== false;
		var showPrizes  = settings.showPrizes !== false;
		var showSocial  = settings.showSocial !== false; // the "follow" step can be turned off
		var hasSponsorText = !! ( data.sponsorText && String( data.sponsorText ).length );
		// Keep the first step when there is sponsor branding OR text to show.
		var sponsorStep = showSponsor || hasSponsorText;

		// Build step list (mirrors prototype).
		var steps = [];
		if ( sponsorStep ) { steps.push( { type: 'sponsor' } ); }
		if ( showPrizes ) { steps.push( { type: 'prize' } ); }
		if ( canEnter ) {
			if ( data.donateUrl ) {
				steps.push( { type: 'donate' } );
			}
			// 'off' (Adventura Pro) removes the quiz entirely — the flow skips
			// straight to the social/form steps. 'single' shows every question on
			// one page; default ('guided') is one question per step. Note: even in
			// 'single'/'guided', a door with an empty quiz array yields no quiz steps.
			if ( quizMode === 'off' ) {
				// no quiz steps
			} else if ( quizMode === 'single' ) {
				if ( quiz.length ) { steps.push( { type: 'quizAll' } ); }
			} else {
				quiz.forEach( function ( _, i ) { steps.push( { type: 'quiz', qIndex: i } ); } );
			}
			if ( showSponsor && showSocial ) { steps.push( { type: 'social' } ); } // "Folge <Sponsor>" — only with sponsors, and when enabled in settings
			steps.push( { type: 'form' } );
			steps.push( { type: 'done' } );
		} else {
			steps.push( { type: 'expired' } );
		}

		var idx = 0;
		var answers = {};            // qIndex -> selectedIndex
		var followed = new Set();
		var form = { first: '', last: '', email: '', consent: false, hp: '', newsletter: false, reminder: false, turnstileToken: '', extra: {} };
		var extraFields = Array.isArray( settings.extraFields ) ? settings.extraFields : []; // Pro: custom form fields
		var touched = false;
		var submitting = false;
		var losnr = '';
		var refUrl = '';              // personal invite link (referral feature)
		var serverError = '';
		var startTime = Date.now();   // for the spam time-trap

		// Inbound referral code from the URL (?ref=CODE), persisted for the visit.
		var inboundRef = '';
		try {
			inboundRef = ( new URLSearchParams( window.location.search ).get( 'ref' ) || '' )
				.toUpperCase().replace( /[^A-Z0-9]/g, '' ).slice( 0, 20 );
		} catch ( err ) { inboundRef = ''; }

		// Render the pop-up as a top-level portal on <body> so it always sits
		// above the whole page. Appending it inside the calendar container makes
		// position:fixed relative to the nearest transformed/filtered ancestor
		// (common in themes: sticky headers, animations), which clips the top of
		// the panel. The portal is a fresh .advk-app clone so the scoped CSS and
		// the theme variables still apply.
		var portal = document.createElement( 'div' );
		portal.className = 'advk-app advk-portal';
		var themeAttr = appEl.getAttribute( 'data-theme' );
		if ( themeAttr ) { portal.setAttribute( 'data-theme', themeAttr ); }
		var styleAttr = appEl.getAttribute( 'style' );
		if ( styleAttr ) { portal.setAttribute( 'style', styleAttr ); }

		var overlay = h( 'div', { class: 'flow-overlay', onClick: function ( e ) {
			if ( e.target === overlay ) { close(); }
		} } );
		var panel = h( 'div', { class: 'flow-panel', role: 'dialog', 'aria-modal': 'true' } );
		overlay.appendChild( panel );
		portal.appendChild( overlay );
		document.body.appendChild( portal );
		document.addEventListener( 'keydown', onKey );

		function onKey( e ) { if ( e.key === 'Escape' ) { close(); } }
		function close() {
			document.removeEventListener( 'keydown', onKey );
			if ( portal.parentNode ) { portal.parentNode.removeChild( portal ); }
		}

		function errors() {
			var e = {};
			if ( ! form.first.trim() ) { e.first = t( 'errFirst', 'Bitte Vornamen angeben.' ); }
			if ( ! form.last.trim() ) { e.last = t( 'errLast', 'Bitte Nachnamen angeben.' ); }
			if ( ! EMAIL_RE.test( form.email.trim() ) ) { e.email = t( 'errEmail', 'Bitte gültige E-Mail angeben.' ); }
			if ( ! form.consent ) { e.consent = t( 'errConsent', 'Bitte Datenschutz bestätigen.' ); }
			extraFields.forEach( function ( f ) {
				if ( ! f || ! f.required ) { return; }
				var v = form.extra[ f.key ];
				var empty = ( f.type === 'checkbox' ) ? ! v : ( v == null || String( v ).trim() === '' );
				if ( empty ) { e[ 'extra_' + f.key ] = fmt( t( 'errRequiredField', 'Bitte „%s“ ausfüllen.' ), f.label ); }
			} );
			return e;
		}

		function canContinue() {
			var step = steps[ idx ];
			if ( step.type === 'quiz' ) { return answers[ step.qIndex ] != null; }
			if ( step.type === 'quizAll' ) {
				return quiz.every( function ( _, i ) { return answers[ i ] != null; } );
			}
			if ( step.type === 'form' ) { return Object.keys( errors() ).length === 0; }
			return true;
		}

		function next() {
			var step = steps[ idx ];
			if ( step.type === 'form' ) {
				touched = true;
				if ( Object.keys( errors() ).length ) { render(); return; }
				submit();
				return;
			}
			idx = Math.min( idx + 1, steps.length - 1 );
			render();
		}
		function back() { idx = Math.max( 0, idx - 1 ); render(); }

		function submit() {
			if ( submitting ) { return; }
			// Unlock audio now, while we're still inside the click gesture, so the
			// celebration melody can play after the async request resolves.
			if ( settings.sound ) { unlockAudio(); }
			submitting = true;
			serverError = '';
			render();

			function buildPayload() {
				var payload = new FormData();
				payload.append( 'action', 'advk_submit' );
				// Prefer the freshly fetched nonce; the baked DATA.nonce can be stale
				// on a cached page.
				payload.append( 'nonce', LIVE.nonce || DATA.nonce || '' );
				payload.append( 'day', data.day );
				payload.append( 'calendar', ( DATA.settings && DATA.settings.calendar ) ? DATA.settings.calendar : '' );
				payload.append( 'first', form.first );
				payload.append( 'last', form.last );
				payload.append( 'email', form.email );
				payload.append( 'consent', form.consent ? '1' : '0' );
				payload.append( 'answers', JSON.stringify( answers ) );
				payload.append( 'social', JSON.stringify( Array.from( followed ) ) );
				payload.append( 'hp', form.hp || '' );
				payload.append( 'elapsed', Math.round( ( Date.now() - startTime ) / 1000 ) );
				payload.append( 'newsletter', form.newsletter ? '1' : '0' );
				payload.append( 'reminder', form.reminder ? '1' : '0' );
				payload.append( 'turnstile_token', form.turnstileToken || '' );
				payload.append( 'extra', JSON.stringify( form.extra || {} ) );
				if ( inboundRef ) { payload.append( 'ref', inboundRef ); }
				return payload;
			}

			function postOnce( retried ) {
				fetch( DATA.ajaxUrl, { method: 'POST', credentials: 'same-origin', body: buildPayload() } )
					.then( function ( r ) { return r.json(); } )
					.then( function ( res ) {
						// A stale cached nonce makes WordPress reply with -1 (not an
						// object with a message). We definitely got a response here, so
						// it is safe to refresh the nonce once and retry — this cannot
						// create a duplicate entry (the server rejected the first try).
						var authLike = ( ! res || res === -1 || res === '-1' ||
							( res.success !== true && ! ( res.data && res.data.message ) ) );
						if ( ! retried && authLike ) {
							refreshState( function () { postOnce( true ); } );
							return;
						}
						submitting = false;
						if ( res && res.success && res.data && res.data.losnr ) {
							losnr = res.data.losnr;
							refUrl = ( res.data && res.data.refUrl ) ? res.data.refUrl : '';
							onComplete( data.day );
							idx = steps.length - 1; // done
							render();
						} else {
							serverError = ( res && res.data && res.data.message ) || t( 'errGeneric', 'Es ist ein Fehler aufgetreten. Bitte versuche es erneut.' );
							render();
						}
					} )
					.catch( function () {
						// Network/parse error: we don't know whether the server committed,
						// so we do NOT retry here (would risk a duplicate entry).
						submitting = false;
						serverError = t( 'errNetwork', 'Verbindungsfehler. Bitte versuche es erneut.' );
						render();
					} );
			}

			postOnce( false );
		}

		function answerQ( qi, sel ) { answers[ qi ] = sel; render(); }
		function toggleSocial( key ) {
			if ( followed.has( key ) ) { followed.delete( key ); } else { followed.add( key ); }
			render();
		}
		// When the sponsor provided a profile URL we open it in a new tab and
		// record the "followed" state; without a URL we just toggle the state.
		function followSocial( key, url ) {
			if ( url ) {
				window.open( url, '_blank', 'noopener,noreferrer' );
				followed.add( key );
				render();
				return;
			}
			toggleSocial( key );
		}

		/* ---- step body builders ---- */
		function quizQuestion( q, qi, total ) {
			var block = h( 'div', { class: 'q-block' } );
			if ( total > 1 ) {
				block.appendChild( h( 'p', { class: 'q-count', text: fmt( t( 'qCount', 'Frage %1$s von %2$s' ), qi + 1, total ) } ) );
			}
			block.appendChild( h( 'p', { class: 'q-text', text: q.q } ) );
			var opts = h( 'div', { class: 'opts' } );
			( q.options || [] ).forEach( function ( opt, i ) {
				var selected = answers[ qi ] === i;
				var mark = h( 'span', { class: 'mark' } );
				if ( selected ) { mark.appendChild( icon( 'check', 13 ) ); }
				else { mark.textContent = String.fromCharCode( 65 + i ); }
				opts.appendChild( h( 'button', {
					class: 'opt' + ( selected ? ' sel' : '' ),
					onClick: function () { answerQ( qi, i ); }
				}, mark, document.createTextNode( opt ) ) );
			} );
			block.appendChild( opts );
			return block;
		}

		function bodyContent() {
			var step = steps[ idx ];
			var frag = document.createDocumentFragment();

			if ( step.type === 'sponsor' ) {
				if ( showSponsor ) {
					frag.appendChild( h( 'p', { class: 'step-eyebrow', text: t( 'sponsorEyebrow', 'Heutiger Partner' ) } ) );
					frag.appendChild( h( 'h2', { class: 'step-title', text: t( 'sponsorTitle', 'Präsentiert von …' ) } ) );
					var logoBox = h( 'div', { class: 'sponsor-logo' } );
					var logoInner;
					if ( data.logo ) {
						logoInner = h( 'img', { src: data.logo, alt: data.sponsor } );
					} else {
						logoInner = logoPlaceholder( fmt( t( 'logoAlt', 'Logo · %s' ), data.sponsor ) );
					}
					logoBox.appendChild( logoInner );
					// Sponsor name — linked to the sponsor's site (new tab) with a link icon when a URL is set.
					var nameEl;
					if ( data.sponsorUrl ) {
						nameEl = h( 'a', {
							class: 'sponsor-name sponsor-name-link',
							style: 'margin-top:10px',
							href: data.sponsorUrl,
							target: '_blank',
							rel: 'noopener nofollow',
							title: fmt( t( 'sponsorVisit', '%s besuchen' ), data.sponsor )
						}, h( 'span', { class: 'sponsor-name-text', text: data.sponsor } ), icon( 'external', 20 ) );
					} else {
						nameEl = h( 'div', { class: 'sponsor-name', style: 'margin-top:10px', text: data.sponsor } );
					}
					logoBox.appendChild( nameEl );
					frag.appendChild( logoBox );
				}
				if ( data.sponsorText ) {
					// Sponsor/door description: standard HTML incl. images (click to enlarge).
					frag.appendChild( makeRichText( data.sponsorText ) );
				}
				if ( showPrizes ) {
					var pCount = prizeTotalOf( data );
					var teaserPrize = pCount > 1 ? fmt( t( 'prizesTitle', '%s Preise zu gewinnen' ), pCount ) : data.prize;
						var teaserWinners = ( typeof data.winnerCount === 'number' && data.winnerCount > 0 ) ? data.winnerCount : pCount;
					frag.appendChild( h( 'div', { class: 'teaser' },
						h( 'span', { class: 'ti' }, icon( 'gift', 22 ) ),
						h( 'div', {},
							h( 'small', { text: t( 'teaserLabel', 'Heute zu gewinnen' ) } ),
							h( 'b', { text: teaserPrize } ),
								h( 'small', { style: 'text-transform:none;letter-spacing:0;font-weight:600;color:var(--ink-soft)', text: fmt( t( 'winnersShort', '%s Gewinner' ), teaserWinners ) } )
						)
					) );
				}
						} else if ( step.type === 'prize' ) {
				var prizes = ( Array.isArray( data.prizes ) && data.prizes.length )
					? data.prizes
					: [ { title: data.prize, text: data.prizeText, value: data.value, image: data.prizeImage } ];
				var sumQty = prizes.reduce( function ( sum, p ) { return sum + ( ( p && p.qty > 0 ) ? p.qty : 1 ); }, 0 );
				var pTotal = prizeTotalOf( data );
				var multiTitle = pTotal > 1;
				var multi = prizes.length > 1 || sumQty > prizes.length;
				frag.appendChild( h( 'p', { class: 'step-eyebrow', text: multiTitle ? t( 'prizesEyebrow', 'Die Gewinne' ) : t( 'prizeEyebrow', 'Der Gewinn' ) } ) );
				frag.appendChild( h( 'h2', { class: 'step-title', text: multiTitle ? fmt( t( 'prizesTitle', '%s Preise zu gewinnen' ), pTotal ) : prizes[ 0 ].title } ) );
				var prizeWinners = ( typeof data.winnerCount === 'number' && data.winnerCount > 0 ) ? data.winnerCount : pTotal;
				frag.appendChild( h( 'p', { class: 'step-text', style: 'margin:-6px 0 14px', text: fmt( t( 'winnersShort', '%s Gewinner' ), prizeWinners ) } ) );

				prizes.forEach( function ( p, i ) {
					var card = h( 'div', { class: multi ? 'prize-card' : '' } );
					if ( multi ) {
						card.appendChild( h( 'div', { class: 'prize-card-head' },
							h( 'span', { class: 'prize-idx', text: String( i + 1 ) } ),
							h( 'b', { text: ( p.qty > 1 ? ( p.qty + '\u00d7 ' ) : '' ) + p.title } )
						) );
					}
					var img = h( 'div', { class: 'prize-img' } );
					if ( p.image ) {
						var pSrc = p.image, pAlt = p.title;
						img.appendChild( h( 'img', {
							src: pSrc,
							alt: pAlt,
							class: 'zoomable',
							title: t( 'zoomHint', 'Zum Vergrößern klicken' ),
							onClick: function () { openLightbox( pSrc, pAlt ); }
						} ) );
					} else {
						img.appendChild( prizePlaceholder( fmt( t( 'prizePhotoAlt', 'Gewinn-Foto · %s' ), p.title ) ) );
					}
					card.appendChild( img );
					if ( p.value ) {
						card.appendChild( h( 'span', { class: 'prize-value' },
							h( 'span', { class: 'dot' } ),
							document.createTextNode( fmt( t( 'prizeValue', 'Warenwert %s' ), p.value ) )
						) );
					}
					if ( p.text ) {
							// Prize description: standard HTML incl. images (click to enlarge).
							card.appendChild( makeRichText( p.text ) );
					}
					frag.appendChild( card );
				} );
			} else if ( step.type === 'quiz' ) {
				frag.appendChild( h( 'p', { class: 'step-eyebrow', text: t( 'quizEyebrow', 'Mitmachen' ) } ) );
				frag.appendChild( h( 'h2', { class: 'step-title', text: t( 'quizTitle', 'Quizfrage' ) } ) );
				frag.appendChild( h( 'div', { class: 'q-hint' }, icon( 'star', 15 ),
					document.createTextNode( t( 'quizHint', 'Wähle deine Antwort und tippe auf „Weiter“.' ) ) ) );
				frag.appendChild( quizQuestion( quiz[ step.qIndex ], step.qIndex, quiz.length ) );
			} else if ( step.type === 'quizAll' ) {
				frag.appendChild( h( 'p', { class: 'step-eyebrow', text: t( 'quizEyebrow', 'Mitmachen' ) } ) );
				frag.appendChild( h( 'h2', { class: 'step-title', text: t( 'quizAllTitle', 'Beantworte alle Fragen' ) } ) );
				frag.appendChild( h( 'div', { class: 'q-hint' }, icon( 'star', 15 ),
					document.createTextNode( t( 'quizAllHint', 'Wähle bei jeder Frage eine Antwort.' ) ) ) );
				quiz.forEach( function ( q, i ) { frag.appendChild( quizQuestion( q, i, quiz.length ) ); } );
			} else if ( step.type === 'social' ) {
				frag.appendChild( h( 'p', { class: 'step-eyebrow', text: t( 'socialEyebrow', 'Optionaler Schritt' ) } ) );
				frag.appendChild( h( 'h2', { class: 'step-title', text: fmt( t( 'socialTitle', 'Folge %s' ), data.sponsor ) } ) );
				frag.appendChild( h( 'p', { class: 'step-text', text: t( 'socialText', 'Bleib auf dem Laufenden — das Folgen ist freiwillig und keine Voraussetzung für die Teilnahme, aber erhöht die Gewinnchancen.' ) } ) );
				var list = h( 'div', { class: 'soc-list' } );
				var urls = data.socialUrls || {};
				( data.social || [] ).forEach( function ( key ) {
					var m = SOCIAL_META[ key ];
					if ( ! m ) { return; }
					var on = followed.has( key );
					var url = urls[ key ] || '';
					var handle = url
						? t( 'socialOpen', 'Profil öffnen ↗' )
						: '@' + String( data.sponsor ).toLowerCase().replace( /[^a-z]+/g, '' );
					list.appendChild( h( 'button', {
						class: 'soc-btn' + ( on ? ' on' : '' ),
						onClick: function () { followSocial( key, url ); }
					},
						h( 'span', { class: 'si' }, icon( m.glyph, 22 ) ),
						h( 'span', { class: 'sl' },
							h( 'b', { text: m.label } ),
							h( 'small', { text: on ? t( 'socialNow', 'Du folgst jetzt' ) : handle } )
						),
						h( 'span', { class: 'soc-state', text: on ? t( 'socialFollowing', 'Folge ich ✓' ) : t( 'socialFollow', 'Folgen' ) } )
					) );
				} );
				frag.appendChild( list );
				frag.appendChild( h( 'p', { class: 'soc-skip-note', text: t( 'socialSkipNote', 'Dieser Schritt ist optional, erhöht aber die Gewinnchancen.' ) } ) );
			} else if ( step.type === 'form' ) {
				var e = errors();
				var showErr = function ( k ) { return touched && e[ k ]; };
				frag.appendChild( h( 'p', { class: 'step-eyebrow', text: t( 'formEyebrow', 'Letzter Schritt' ) } ) );
				frag.appendChild( h( 'h2', { class: 'step-title', text: t( 'formTitle', 'Deine Teilnahme' ) } ) );
				frag.appendChild( h( 'p', { class: 'step-text', text: t( 'formText', 'Damit wir dich im Gewinnfall benachrichtigen können.' ) } ) );

				var reqStar = ' <span class="req">*</span>';
				var first = h( 'input', { type: 'text', value: form.first, placeholder: t( 'phFirst', 'Maria' ), class: showErr( 'first' ) ? 'invalid' : '',
					onInput: function ( ev ) { form.first = ev.target.value; } } );
				var last = h( 'input', { type: 'text', value: form.last, placeholder: t( 'phLast', 'Muster' ), class: showErr( 'last' ) ? 'invalid' : '',
					onInput: function ( ev ) { form.last = ev.target.value; } } );
				var row2 = h( 'div', { class: 'field row2' },
					h( 'div', { class: 'field' },
						h( 'label', { html: esc( t( 'labelFirst', 'Vorname' ) ) + reqStar } ), first,
						showErr( 'first' ) ? h( 'div', { class: 'err-msg', text: e.first } ) : null
					),
					h( 'div', { class: 'field' },
						h( 'label', { html: esc( t( 'labelLast', 'Nachname' ) ) + reqStar } ), last,
						showErr( 'last' ) ? h( 'div', { class: 'err-msg', text: e.last } ) : null
					)
				);
				frag.appendChild( row2 );

				var email = h( 'input', { type: 'email', value: form.email, placeholder: t( 'phEmail', 'maria@beispiel.de' ), class: showErr( 'email' ) ? 'invalid' : '',
					onInput: function ( ev ) { form.email = ev.target.value; } } );
				frag.appendChild( h( 'div', { class: 'field' },
					h( 'label', { html: esc( t( 'labelEmail', 'E-Mail-Adresse' ) ) + reqStar } ), email,
					showErr( 'email' ) ? h( 'div', { class: 'err-msg', text: e.email } ) : null
				) );

				// Pro: custom participation-form fields.
				extraFields.forEach( function ( f ) {
					if ( ! f || ! f.key ) { return; }
					var star = f.required ? reqStar : '';
					var ekey = 'extra_' + f.key;
					var ctrl;
					if ( f.type === 'textarea' ) {
						ctrl = h( 'textarea', { onInput: function ( ev ) { form.extra[ f.key ] = ev.target.value; } } );
						ctrl.value = form.extra[ f.key ] || '';
					} else if ( f.type === 'select' ) {
						ctrl = h( 'select', { onChange: function ( ev ) { form.extra[ f.key ] = ev.target.value; } } );
						ctrl.appendChild( h( 'option', { value: '' }, document.createTextNode( '—' ) ) );
						( f.options || [] ).forEach( function ( opt ) {
							var o = h( 'option', { value: opt }, document.createTextNode( opt ) );
							if ( ( form.extra[ f.key ] || '' ) === opt ) { o.selected = true; }
							ctrl.appendChild( o );
						} );
					} else if ( f.type === 'checkbox' ) {
						ctrl = h( 'input', { type: 'checkbox', onChange: function ( ev ) { form.extra[ f.key ] = ev.target.checked; } } );
						ctrl.checked = !! form.extra[ f.key ];
						frag.appendChild( h( 'label', { class: 'consent optin' }, ctrl, h( 'span', { html: esc( f.label ) + star } ) ) );
						if ( showErr( ekey ) ) { frag.appendChild( h( 'div', { class: 'err-msg', text: e[ ekey ] } ) ); }
						return;
					} else {
						var itype = ( f.type === 'email' || f.type === 'number' ) ? f.type : 'text';
						ctrl = h( 'input', { type: itype, value: form.extra[ f.key ] || '', class: showErr( ekey ) ? 'invalid' : '',
							onInput: function ( ev ) { form.extra[ f.key ] = ev.target.value; } } );
					}
					frag.appendChild( h( 'div', { class: 'field' },
						h( 'label', { html: esc( f.label ) + star } ), ctrl,
						showErr( ekey ) ? h( 'div', { class: 'err-msg', text: e[ ekey ] } ) : null
					) );
				} );

				// Honeypot — hidden from humans, irresistible to bots.
				var hpField = h( 'div', { class: 'advk-hp', 'aria-hidden': 'true' },
					h( 'label', { text: t( 'hpLabel', 'Bitte dieses Feld leer lassen' ) },
						h( 'input', { type: 'text', value: form.hp, tabindex: '-1', autocomplete: 'off',
							onInput: function ( ev ) { form.hp = ev.target.value; } } )
					)
				);
				frag.appendChild( hpField );

				var cb = h( 'input', { type: 'checkbox',
					onChange: function ( ev ) { form.consent = ev.target.checked; } } );
				cb.checked = form.consent;
				frag.appendChild( h( 'label', { class: 'consent' }, cb,
					h( 'span', { html: t( 'consentHtml', 'Ich akzeptiere die <a href="#" onclick="return false">Teilnahmebedingungen</a> und die <a href="#" onclick="return false">Datenschutzerklärung</a>. Meine Daten werden ausschließlich zur Gewinnabwicklung verwendet.' ) + ' <span class="req">*</span>' } )
				) );
				if ( showErr( 'consent' ) ) {
					frag.appendChild( h( 'div', { class: 'err-msg', style: 'margin-top:6px', text: e.consent } ) );
				}

				// Optional newsletter opt-in.
				if ( settings.newsletter ) {
					var nlCb = h( 'input', { type: 'checkbox',
						onChange: function ( ev ) { form.newsletter = ev.target.checked; } } );
					nlCb.checked = form.newsletter;
					frag.appendChild( h( 'label', { class: 'consent optin' }, nlCb,
						h( 'span', { text: settings.newsletter.label || t( 'nlFallback', 'Newsletter abonnieren.' ) } )
					) );
				}

				// Optional daily reminder opt-in.
				if ( settings.reminder ) {
					var remCb = h( 'input', { type: 'checkbox',
						onChange: function ( ev ) { form.reminder = ev.target.checked; } } );
					remCb.checked = form.reminder;
					frag.appendChild( h( 'label', { class: 'consent optin' }, remCb,
						h( 'span', { text: settings.reminder.label || t( 'remFallback', 'Erinnere mich an neue Türchen.' ) } )
					) );
				}

				// Cloudflare Turnstile widget (rendered once the DOM node exists).
				if ( settings.turnstile && settings.turnstile.enabled && settings.turnstile.siteKey ) {
					var tsBox = h( 'div', { class: 'advk-turnstile', style: 'margin-top:14px' } );
					frag.appendChild( tsBox );
					setTimeout( function () {
						renderTurnstile( tsBox, settings.turnstile.siteKey, function ( tok ) { form.turnstileToken = tok; } );
					}, 0 );
				}
			} else if ( step.type === 'done' ) {
				var doneMsg = ( showPrizes && data.prize )
					? fmt( t( 'doneText', 'Vielen Dank für deine Teilnahme an %3$s %1$s. Wir drücken die Daumen für deinen Gewinn: %2$s.' ), esc( data.day ), '<b style="color:var(--ink)">' + esc( data.prize ) + '</b>', esc( settings.itemSingular || 'Türchen' ) )
					: fmt( t( 'doneTextNoPrize', 'Vielen Dank für deine Teilnahme an %2$s %1$s.' ), esc( data.day ), esc( settings.itemSingular || 'Türchen' ) );
				var wrap = h( 'div', { class: 'done-wrap' },
					h( 'div', { class: 'done-seal' }, icon( 'check', 40 ) ),
					h( 'h2', { class: 'step-title', style: 'margin-bottom:8px', text: t( 'doneTitle', 'Du bist dabei!' ) } ),
					h( 'p', { class: 'step-text', style: 'margin-bottom:18px', html: doneMsg } ),
					h( 'div', { class: 'losnr-label', text: t( 'losnrLabel', 'Deine Los-Nummer' ) } ),
					h( 'div', { class: 'losnr', text: losnr } ),
					h( 'p', { class: 'step-text', style: 'margin-top:14px;font-size:13.5px', text: fmt( t( 'confirmSent', 'Eine Bestätigung haben wir an %s gesendet.' ), form.email || t( 'yourEmail', 'deine E-Mail' ) ) } )
				);
				frag.appendChild( wrap );

				// Referral / invite link.
				if ( refUrl ) {
					var refInput = h( 'input', { type: 'text', readonly: 'readonly', value: refUrl, class: 'advk-ref-input',
						onFocus: function ( ev ) { ev.target.select(); } } );
					var copyBtn = h( 'button', { class: 'btn btn-ghost', type: 'button', text: t( 'copy', 'Kopieren' ),
						onClick: function ( ev ) {
							refInput.focus(); refInput.select();
							var done = function () { ev.target.textContent = t( 'copied', 'Kopiert ✓' ); };
							if ( navigator.clipboard && navigator.clipboard.writeText ) {
								navigator.clipboard.writeText( refUrl ).then( done, function () { try { document.execCommand( 'copy' ); done(); } catch ( er ) {} } );
							} else { try { document.execCommand( 'copy' ); done(); } catch ( er ) {} }
						} } );
					frag.appendChild( h( 'div', { class: 'advk-ref' },
						h( 'div', { class: 'advk-ref-title', text: t( 'inviteTitle', 'Freunde einladen' ) } ),
						h( 'p', { class: 'step-text', style: 'margin:4px 0 10px;font-size:13.5px', text: t( 'inviteText', 'Teile deinen persönlichen Link — jede Teilnahme über deinen Link zählt als Empfehlung.' ) } ),
						h( 'div', { class: 'advk-ref-row' }, refInput, copyBtn ),
						settings.share ? shareButtons( refUrl ) : null
					) );
				}
			} else if ( step.type === 'donate' ) {
				frag.appendChild( h( 'p', { class: 'step-eyebrow', text: t( 'donateEyebrow', 'Gutes tun & Extra-Chance' ) } ) );
				frag.appendChild( h( 'h2', { class: 'step-title', text: t( 'donateTitle', 'Spenden & Zusatzlos sichern' ) } ) );
				frag.appendChild( makeRichText( data.donateText || t( 'donateText', 'Mit einer Spende erhältst du ein Zusatzlos — eine zweite Gewinnchance. Bei einer größeren Spende gibt es sogar einen Direktgewinn.' ) ) );
				frag.appendChild( h( 'a', {
					class: 'donate-btn',
					href: data.donateUrl,
					target: '_blank',
					rel: 'noopener nofollow'
				}, icon( 'gift', 20 ), document.createTextNode( ' ' + t( 'donateBtn', 'Jetzt spenden' ) ) ) );
				frag.appendChild( h( 'p', { class: 'donate-note', text: t( 'donateNote', 'Die Spende läuft über PayPal. Dein Zusatzlos bzw. der Direktgewinn wird nach Zahlungseingang berücksichtigt.' ) } ) );
			} else if ( step.type === 'expired' ) {
				frag.appendChild( h( 'div', { class: 'done-wrap' },
					h( 'div', { class: 'expired-seal' }, icon( 'lock', 34 ) ),
					h( 'h2', { class: 'step-title', style: 'margin-bottom:8px', text: t( 'expiredTitle', 'Teilnahme nicht mehr möglich' ) } ),
					h( 'p', { class: 'step-text', text: t( 'expiredText', 'Dieses Türchen kann nur am jeweiligen Tag gespielt werden. Ansehen geht weiterhin — eine Teilnahme ist leider nicht mehr möglich.' ) } )
				) );
			}
			return frag;
		}

		/* ---- footer ---- */
		function footer() {
			var step = steps[ idx ];
			var foot = h( 'div', { class: 'flow-foot' } );
			if ( step.type === 'done' || step.type === 'expired' ) {
				foot.appendChild( h( 'button', { class: 'btn btn-primary', text: t( 'toCalendar', 'Zum Kalender' ), onClick: close } ) );
				return foot;
			}
			if ( idx > 0 ) {
				foot.appendChild( h( 'button', { class: 'btn btn-ghost', 'aria-label': t( 'back', 'Zurück' ), onClick: back }, icon( 'arrowLeft', 18 ) ) );
			}
			if ( step.type === 'social' ) {
				foot.appendChild( h( 'button', { class: 'btn btn-text', text: t( 'skip', 'Überspringen' ), onClick: next } ) );
			}
			var label = step.type === 'form' ? ( submitting ? t( 'sending', 'Senden …' ) : t( 'participate', 'Jetzt teilnehmen' ) ) : t( 'next', 'Weiter' );
			// Form is always clickable (validates on submit so focus isn't lost
			// while typing). Other steps gate on canContinue().
			var disabled = submitting || ( step.type !== 'form' && ! canContinue() );
			var primary = h( 'button', {
				class: 'btn btn-primary',
				disabled: disabled,
				onClick: next
			}, document.createTextNode( label ) );
			if ( step.type !== 'form' ) { primary.appendChild( icon( 'chevron', 18 ) ); }
			foot.appendChild( primary );
			return foot;
		}

		function render() {
			var step = steps[ idx ];
			var progress = Math.min( 1, idx / ( steps.length - 1 ) );
			panel.innerHTML = '';

			var top = h( 'div', { class: 'flow-top' },
				h( 'div', { class: 'flow-bar' }, h( 'i', { style: 'width:' + ( progress * 100 ) + '%' } ) ),
				h( 'div', { class: 'flow-meta' },
					h( 'span', { class: 'flow-daytag' },
						h( 'b', { text: String( data.day ) } ),
						document.createTextNode( settings.periodLabel || t( 'december', 'Dezember' ) )
					),
					h( 'button', { class: 'flow-close', 'aria-label': t( 'close', 'Schließen' ), onClick: close }, icon( 'close', 20 ) )
				)
			);
			panel.appendChild( top );

			var body = h( 'div', { class: 'flow-body' } );
			body.appendChild( bodyContent() );
			panel.appendChild( body );

			if ( serverError ) {
				panel.appendChild( h( 'div', { class: 'flow-error', text: serverError } ) );
			}

			panel.appendChild( footer() );
		}

		render();
	}

	App( appEl );

	} /* ---------- end createInstance ---------- */

	/* ---------- boot ---------- */
	// Smooth SVG silhouettes for the egg/pumpkin/star/heart door styles, applied
	// in CSS via `clip-path: url(#advk-shape-*)`. Normalised (objectBoundingBox)
	// so they scale to any door size. Injected once per document. The SAME defs
	// live in admin-preview.js for the admin live preview — keep both in sync.
	var DOOR_SHAPE_SVG =
		'<svg id="advk-shape-defs" width="0" height="0" focusable="false" aria-hidden="true" style="position:absolute;width:0;height:0">' +
		'<defs>' +
		'<clipPath id="advk-shape-egg" clipPathUnits="objectBoundingBox"><path d="M0.5 1 a0.375 0.375 0 0 0 0.375 -0.375 c0 -0.2696 -0.1875 -0.625 -0.375 -0.625 S0.125 0.3554 0.125 0.625 a0.375 0.375 0 0 0 0.375 0.375 Z"/></clipPath>' +
		'<clipPath id="advk-shape-pumpkin" clipPathUnits="objectBoundingBox"><path d="M0.5 0.22 C0.36 0.22 0.22 0.3 0.14 0.4 C0.06 0.48 0.04 0.54 0.04 0.6 C0.04 0.74 0.12 0.86 0.23 0.88 C0.3 0.892 0.34 0.85 0.4 0.855 C0.44 0.86 0.46 0.9 0.5 0.9 C0.54 0.9 0.56 0.86 0.6 0.855 C0.66 0.85 0.7 0.892 0.77 0.88 C0.88 0.86 0.96 0.74 0.96 0.6 C0.96 0.54 0.94 0.48 0.86 0.4 C0.78 0.3 0.64 0.22 0.5 0.22 Z"/></clipPath>' +
		'<clipPath id="advk-shape-star" clipPathUnits="objectBoundingBox"><path d="M0.5 0.03 L0.618 0.38 L0.99 0.38 L0.69 0.605 L0.806 0.96 L0.5 0.74 L0.194 0.96 L0.31 0.605 L0.01 0.38 L0.382 0.38 Z"/></clipPath>' +
		'<clipPath id="advk-shape-heart" clipPathUnits="objectBoundingBox"><path d="M0.5 0.92 C0.2 0.72 0.02 0.52 0.02 0.31 C0.02 0.14 0.15 0.04 0.29 0.04 C0.4 0.04 0.48 0.12 0.5 0.2 C0.52 0.12 0.6 0.04 0.71 0.04 C0.85 0.04 0.98 0.14 0.98 0.31 C0.98 0.52 0.8 0.72 0.5 0.92 Z"/></clipPath>' +
		'</defs></svg>';
	function ensureDoorShapes() {
		if ( ! document.body || document.getElementById( 'advk-shape-defs' ) ) { return; }
		var wrap = document.createElement( 'div' );
		wrap.setAttribute( 'aria-hidden', 'true' );
		wrap.style.cssText = 'position:absolute;width:0;height:0;overflow:hidden';
		wrap.innerHTML = DOOR_SHAPE_SVG;
		document.body.appendChild( wrap );
	}

	function boot() {
		ensureDoorShapes();
		var apps = document.querySelectorAll( '.advk-app' );
		apps.forEach( function ( el ) {
			if ( el.getAttribute( 'data-advk-init' ) ) { return; }
			el.setAttribute( 'data-advk-init', '1' );
			// Isolate each instance: a failure in one calendar must never abort the
			// loop and leave the others (or a calendar below a winners block) blank.
			try { createInstance( el ); } catch ( e ) { if ( window.console ) { console.error( 'Adventura init failed', e ); } }
		} );
	}

	if ( document.readyState === 'loading' ) {
		document.addEventListener( 'DOMContentLoaded', boot );
	} else {
		boot();
	}
} )();
