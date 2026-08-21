/**
 * Live preview for the Adventura settings page.
 * Renders a miniature calendar that reacts instantly to theme, custom colours,
 * layout, door style and the header texts — no save/reload required.
 */
(function () {
	'use strict';

	var root = document.getElementById( 'advk-preview' );
	if ( ! root ) {
		return;
	}

	var OPT = ( window.ADVK_PREVIEW && window.ADVK_PREVIEW.option ) || 'advk_settings';

	// Theme token presets mirror assets/css/adventura.css.
	var THEMES = {
		beere: {
			'--bg': 'oklch(0.96 0.013 70)',
			'--bg-2': 'oklch(0.93 0.018 65)',
			'--ink': 'oklch(0.24 0.02 55)',
			'--ink-soft': 'oklch(0.47 0.02 55)',
			'--accent': 'oklch(0.52 0.165 22)',
			'--accent-ink': 'oklch(0.985 0.01 75)',
			'--accent-2': 'oklch(0.46 0.075 155)'
		},
		tanne: {
			'--bg': 'oklch(0.96 0.013 70)',
			'--bg-2': 'oklch(0.93 0.018 65)',
			'--ink': 'oklch(0.24 0.02 55)',
			'--ink-soft': 'oklch(0.47 0.02 55)',
			'--accent': 'oklch(0.45 0.085 156)',
			'--accent-ink': 'oklch(0.985 0.01 75)',
			'--accent-2': 'oklch(0.52 0.16 24)'
		},
		amber: {
			'--bg': 'oklch(0.955 0.02 70)',
			'--bg-2': 'oklch(0.925 0.026 62)',
			'--ink': 'oklch(0.24 0.02 55)',
			'--ink-soft': 'oklch(0.47 0.02 55)',
			'--accent': 'oklch(0.62 0.13 55)',
			'--accent-ink': 'oklch(0.985 0.01 75)',
			'--accent-2': 'oklch(0.48 0.13 30)'
		},
		winter: {
			'--bg': 'oklch(0.97 0.018 235)',
			'--bg-2': 'oklch(0.94 0.03 240)',
			'--ink': 'oklch(0.24 0.02 55)',
			'--ink-soft': 'oklch(0.47 0.02 55)',
			'--accent': 'oklch(0.55 0.12 245)',
			'--accent-ink': 'oklch(0.985 0.01 235)',
			'--accent-2': 'oklch(0.62 0.09 210)'
		},
		ostern: {
			'--bg': 'oklch(0.975 0.02 145)',
			'--bg-2': 'oklch(0.95 0.035 150)',
			'--ink': 'oklch(0.24 0.02 55)',
			'--ink-soft': 'oklch(0.47 0.02 55)',
			'--accent': 'oklch(0.62 0.12 150)',
			'--accent-ink': 'oklch(0.995 0.008 145)',
			'--accent-2': 'oklch(0.72 0.12 20)'
		},
		halloween: {
			'--bg': 'oklch(0.22 0.03 300)',
			'--bg-2': 'oklch(0.17 0.03 300)',
			'--ink': 'oklch(0.95 0.02 80)',
			'--ink-soft': 'oklch(0.80 0.03 80)',
			'--accent': 'oklch(0.72 0.17 55)',
			'--accent-ink': 'oklch(0.20 0.02 60)',
			'--accent-2': 'oklch(0.58 0.16 300)'
		}
	};

	function field( key ) {
		return root.ownerDocument.querySelector( '[name="' + OPT + '[' + key + ']"]' );
	}

	function val( key, fallback ) {
		var el = field( key );
		if ( ! el ) {
			return fallback;
		}
		return el.value || fallback;
	}

	function applyTokens( stage ) {
		var theme = val( 'theme', 'beere' );
		var tokens;
		if ( 'custom' === theme ) {
			tokens = {
				'--bg': val( 'custom_bg', '#f4ede3' ),
				'--bg-2': val( 'custom_bg', '#f4ede3' ),
				'--ink': val( 'custom_ink', '#2a211c' ),
				'--ink-soft': val( 'custom_ink', '#2a211c' ),
				'--accent': val( 'custom_accent', '#b4452e' ),
				'--accent-2': val( 'custom_accent2', '#2f6b4f' ),
				'--accent-ink': '#fffaf5'
			};
		} else {
			tokens = THEMES[ theme ] || THEMES.beere;
		}
		Object.keys( tokens ).forEach( function ( k ) {
			stage.style.setProperty( k, tokens[ k ] );
		} );
	}

	function buildDoors( layout, doorStyle ) {
		var wrap = document.createElement( 'div' );
		wrap.className = 'advk-pv-grid' + ( 'scene' === layout ? ' is-scene' : '' );
		var cols = parseInt( val( 'grid_columns', '6' ), 10 ) || 6;
		wrap.style.gridTemplateColumns = 'repeat(' + cols + ', minmax(0, 1fr))';
		var today = 12;
		for ( var d = 1; d <= 24; d++ ) {
			var door = document.createElement( 'div' );
			var state = d < today ? 'done' : ( d === today ? 'today' : 'future' );
			door.className = 'advk-pv-door is-' + state + ' style-' + doorStyle;
			if ( 'scene' === layout ) {
				door.style.marginTop = ( ( d % 3 ) * 6 ) + 'px';
			}
			var num = document.createElement( 'span' );
			num.className = 'advk-pv-num';
			num.textContent = d;
			door.appendChild( num );
			wrap.appendChild( door );
		}
		return wrap;
	}

	function render() {
		var stage = document.createElement( 'div' );
		stage.className = 'advk-pv-stage';
		stage.setAttribute( 'data-theme', val( 'theme', 'beere' ) );
		applyTokens( stage );

		var head = document.createElement( 'div' );
		head.className = 'advk-pv-head';

		var eyebrow = document.createElement( 'span' );
		eyebrow.className = 'advk-pv-eyebrow';
		eyebrow.appendChild( document.createTextNode( ( val( 'eyebrow', 'Adventura' ) || 'Adventura' ) + ' ' ) );
		var eyebrowYear = document.createElement( 'i' );
		eyebrowYear.textContent = val( 'year', '' ) || '';
		eyebrow.appendChild( eyebrowYear );
		head.appendChild( eyebrow );

		var title = document.createElement( 'h3' );
		title.className = 'advk-pv-title';
		var t1 = document.createTextNode( ( val( 'title_line1', '' ) || '' ) + ' ' );
		var em = document.createElement( 'em' );
		em.textContent = val( 'title_line2', '' ) || '';
		title.appendChild( t1 );
		title.appendChild( em );
		head.appendChild( title );

		var sub = document.createElement( 'p' );
		sub.className = 'advk-pv-sub';
		sub.textContent = val( 'subtitle', '' ) || '';
		head.appendChild( sub );

		stage.appendChild( head );
		stage.appendChild( buildDoors( val( 'layout', 'grid' ), val( 'door_style', 'classic' ) ) );

		root.innerHTML = '';
		root.appendChild( stage );
	}

	// Re-render on any relevant field change.
	var keys = [ 'theme', 'layout', 'door_style', 'grid_columns', 'calendar_width', 'custom_accent', 'custom_accent2', 'custom_bg', 'custom_ink', 'year', 'eyebrow', 'title_line1', 'title_line2', 'subtitle' ];
	keys.forEach( function ( key ) {
		var el = field( key );
		if ( ! el ) {
			return;
		}
		el.addEventListener( 'input', render );
		el.addEventListener( 'change', render );
	} );

	// The settings page dispatches this after wpColorPicker change/clear.
	root.ownerDocument.addEventListener( 'advk:preview', render );

	render();
}());

/**
 * Melody preview: lets the admin hear the selected celebration sound without
 * leaving the settings page. Mirrors the MELODIES map in
 * assets/js/adventura.js — keep both in sync.
 */
(function () {
	'use strict';

	var btn = document.getElementById( 'advk-melody-preview' );
	var select = document.getElementById( 'advk_celebrate_melody' );
	if ( ! btn || ! select ) {
		return;
	}

	// [ frequencyHz, startOffsetSec, durationSec ] per note.
	var MELODIES = {
		chime:   { wave: 'sine',     notes: [ [ 523.25, 0, 0.5 ], [ 659.25, 0.12, 0.5 ], [ 783.99, 0.24, 0.55 ] ] },
		fanfare: { wave: 'triangle', notes: [ [ 392.00, 0, 0.18 ], [ 523.25, 0.15, 0.18 ], [ 659.25, 0.30, 0.18 ], [ 783.99, 0.45, 0.6 ] ] },
		bells:   { wave: 'sine',     notes: [ [ 1046.50, 0, 0.5 ], [ 783.99, 0.16, 0.5 ], [ 659.25, 0.32, 0.65 ] ] },
		twinkle: { wave: 'sine',     notes: [ [ 523.25, 0, 0.28 ], [ 523.25, 0.3, 0.28 ], [ 783.99, 0.6, 0.28 ], [ 783.99, 0.9, 0.28 ], [ 880.00, 1.2, 0.28 ], [ 880.00, 1.5, 0.28 ], [ 783.99, 1.8, 0.5 ] ] },
		arcade:  { wave: 'square',   notes: [ [ 523.25, 0, 0.1 ], [ 659.25, 0.1, 0.1 ], [ 783.99, 0.2, 0.1 ], [ 1046.50, 0.3, 0.4 ] ] }
	};

	var ctx = null;

	btn.addEventListener( 'click', function () {
		try {
			var AC = window.AudioContext || window.webkitAudioContext;
			if ( ! AC ) {
				return;
			}
			if ( ! ctx ) {
				ctx = new AC();
			}
			if ( ctx.state === 'suspended' && ctx.resume ) {
				ctx.resume();
			}
			var m = MELODIES[ select.value ] || MELODIES.chime;
			var base = ctx.currentTime + 0.03;
			m.notes.forEach( function ( n ) {
				var o = ctx.createOscillator(), g = ctx.createGain();
				o.type = m.wave;
				o.frequency.value = n[ 0 ];
				o.connect( g );
				g.connect( ctx.destination );
				var t = base + n[ 1 ];
				var d = n[ 2 ];
				g.gain.setValueAtTime( 0.0001, t );
				g.gain.exponentialRampToValueAtTime( 0.12, t + 0.03 );
				g.gain.exponentialRampToValueAtTime( 0.0001, t + d );
				o.start( t );
				o.stop( t + d + 0.05 );
			} );
		} catch ( e ) {}
	} );
}());
