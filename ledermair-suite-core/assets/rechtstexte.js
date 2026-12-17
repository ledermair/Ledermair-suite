/* Ledermair Suite – AGB/Reisebedingungen und Datenschutz im Fenster (ab Core 0.14.0).
   Jeder Link auf die in Ledermair › Einstellungen hinterlegten Seiten (oder mit data-ldm-recht="agb|datenschutz")
   öffnet den Text in einem Fenster. Steht der Link in einem Häkchen-Feld, setzt „Akzeptieren“ das Häkchen –
   sind dort AGB und Datenschutz verlinkt, führt das Fenster nacheinander durch beide. */
( function () {
	'use strict';
	var C = window.LDM_RECHT || {}, cache = {}, offen = null;
	var norm = function ( u ) {
		try { var x = new URL( u, location.href ); return x.host.replace( /^www\./, '' ) + x.pathname.replace( /\/+$/, '' ); } catch ( e ) { return ''; }
	};
	var ziele = {};
	Object.keys( C.urls || {} ).forEach( function ( k ) { if ( C.urls[ k ] ) { ziele[ norm( C.urls[ k ] ) ] = k; } } );
	var artVon = function ( a ) {
		var d = a.getAttribute( 'data-ldm-recht' );
		if ( d === 'agb' || d === 'datenschutz' ) { return d; }
		var h = a.getAttribute( 'href' );
		return h ? ziele[ norm( h ) ] || '' : '';
	};
	var laden = function ( art ) {
		if ( ! cache[ art ] ) {
			cache[ art ] = fetch( C.rest + art, { credentials: 'omit' } ).then( function ( r ) { return r.json(); } ).catch( function () { return {}; } );
		}
		return cache[ art ];
	};
	var esc = function ( s ) { return String( s ).replace( /[&<>"]/g, function ( c ) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' }[ c ]; } ); };

	function schliessen() {
		if ( ! offen ) { return; }
		offen.el.remove(); document.documentElement.classList.remove( 'ldm-recht-offen' );
		document.removeEventListener( 'keydown', offen.taste, true );
		if ( offen.zurueck && offen.zurueck.focus ) { offen.zurueck.focus(); }
		offen = null;
	}

	/* art = „agb“|„datenschutz“; o.box = zugehöriges Häkchen, o.folge = weitere Arten im selben Feld */
	function oeffnen( art, o ) {
		o = o || {};
		var zurueck = offen ? offen.zurueck : document.activeElement;
		schliessen();
		var folge = ( o.folge || [] ).filter( function ( a ) { return a !== art; } );
		var titel = ( C.titel || {} )[ art ] || '';
		var el = document.createElement( 'div' );
		el.className = 'ldm-recht ldm-marke';
		el.innerHTML = '<div class="ldm-recht-hg" data-x></div><div class="ldm-recht-fenster" role="dialog" aria-modal="true" aria-labelledby="ldm-recht-t">'
			+ '<div class="ldm-recht-kopf"><h2 id="ldm-recht-t">' + esc( titel ) + '</h2><button type="button" class="ldm-recht-zu" data-x aria-label="Schließen">×</button></div>'
			+ '<div class="ldm-recht-text" tabindex="0"><p class="ldm-recht-laedt">Text wird geladen …</p></div>'
			+ '<div class="ldm-recht-fuss"><a class="ldm-recht-neu" href="' + esc( ( C.urls || {} )[ art ] || '#' ) + '" target="_blank" rel="noopener">In neuem Tab öffnen</a><span class="ldm-recht-knoepfe">'
			+ ( o.box ? '<button type="button" class="ldm-recht-k zweit" data-x>Schließen</button><button type="button" class="ldm-recht-k haupt" data-ok>'
				+ ( folge.length ? 'Akzeptieren und weiter zur ' + esc( ( C.kurz || {} )[ folge[ 0 ] ] || '' ) : ( art === 'datenschutz' ? 'Gelesen und akzeptieren' : 'Akzeptieren' ) ) + '</button>'
				: '<button type="button" class="ldm-recht-k haupt" data-x>Schließen</button>' )
			+ '</span></div></div>';
		document.body.appendChild( el );
		document.documentElement.classList.add( 'ldm-recht-offen' );
		var fenster = el.querySelector( '.ldm-recht-fenster' ), text = el.querySelector( '.ldm-recht-text' );
		var taste = function ( e ) {
			if ( e.key === 'Escape' ) { e.preventDefault(); schliessen(); return; }
			if ( e.key === 'Tab' ) { // Fokus im Fenster halten
				var f = fenster.querySelectorAll( 'a[href],button,[tabindex="0"]' ); if ( ! f.length ) { return; }
				var a = f[ 0 ], z = f[ f.length - 1 ];
				if ( e.shiftKey && document.activeElement === a ) { e.preventDefault(); z.focus(); } else if ( ! e.shiftKey && document.activeElement === z ) { e.preventDefault(); a.focus(); }
			}
		};
		document.addEventListener( 'keydown', taste, true );
		offen = { el: el, taste: taste, zurueck: zurueck };
		el.querySelectorAll( '[data-x]' ).forEach( function ( b ) { b.addEventListener( 'click', schliessen ); } );
		var ok = el.querySelector( '[data-ok]' );
		if ( ok ) {
			ok.addEventListener( 'click', function () {
				var box = o.box; box.ldmRecht = box.ldmRecht || {}; box.ldmRecht[ art ] = true;
				if ( folge.length ) { oeffnen( folge[ 0 ], { box: box, folge: folge } ); return; }
				if ( ! box.checked ) {
					box.checked = true;
					box.dispatchEvent( new Event( 'input', { bubbles: true } ) ); box.dispatchEvent( new Event( 'change', { bubbles: true } ) );
				}
				schliessen();
			} );
		}
		( ok || el.querySelector( '.ldm-recht-zu' ) ).focus();
		laden( art ).then( function ( d ) {
			if ( ! offen || offen.el !== el ) { return; }
			text.innerHTML = d && d.html ? d.html : '<p>Der Text konnte gerade nicht geladen werden. Bitte über „In neuem Tab öffnen“ lesen.</p>';
			if ( d && d.version ) { text.insertAdjacentHTML( 'beforeend', '<p class="ldm-recht-version">Fassung ' + esc( d.version ) + '</p>' ); }
		} );
	}

	document.addEventListener( 'click', function ( e ) {
		if ( e.defaultPrevented || e.button !== 0 || e.ctrlKey || e.metaKey || e.shiftKey ) { return; }
		var a = e.target.closest && e.target.closest( 'a[href],a[data-ldm-recht]' );
		if ( ! a || a.closest( '.ldm-recht' ) ) { return; }
		var art = artVon( a ); if ( ! art ) { return; }
		e.preventDefault(); e.stopPropagation();
		var feld = a.closest( 'label' ), box = feld && ( feld.querySelector( 'input[type=checkbox]' ) || ( feld.htmlFor && document.getElementById( feld.htmlFor ) ) );
		if ( ! box && feld === null ) { // Link neben dem Häkchen (nicht im label)
			var p = a.parentElement; box = p && p.querySelector( 'input[type=checkbox]' );
			feld = box ? p : null;
		}
		var folge = [];
		if ( box ) { ( feld || a.parentElement ).querySelectorAll( 'a' ).forEach( function ( x ) { var k = artVon( x ); if ( k && folge.indexOf( k ) < 0 ) { folge.push( k ); } } ); }
		var erledigt = ( box && box.ldmRecht ) || {};
		oeffnen( art, { box: box || null, folge: folge.filter( function ( k ) { return k !== art && ! erledigt[ k ]; } ) } );
	}, true );

	window.LdmRecht = { oeffnen: function ( art, box ) { oeffnen( art, { box: box || null } ); }, schliessen: schliessen };
}() );
