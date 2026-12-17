/* Ledermair Suite Core – Admin (ohne Abhängigkeiten außer wp.media) */
( function () {
	'use strict';

	/* ---------- Bild aus der Mediathek ---------- */
	document.querySelectorAll( '[data-ldm-bild]' ).forEach( function ( box ) {
		var input = box.querySelector( 'input[type=hidden]' );
		var img = box.querySelector( 'img' );
		var weg = box.querySelector( '[data-ldm-bild-entfernen]' );
		var rahmen;
		var format = box.getAttribute( 'data-format' );
		box.querySelector( '[data-ldm-bild-waehlen]' ).addEventListener( 'click', function () {
			if ( ! window.wp || ! wp.media ) {
				return;
			}
			// ab 0.11.0: mit Bildformat → wählen/hochladen, Ausschnitt wählen, als neues Bild speichern
			if ( format && window.LdmBild && wp.apiFetch ) {
				LdmBild.ausMediathek( format ).then( function ( r ) {
					if ( ! r ) {
						return;
					}
					input.value = r.id;
					img.src = r.url;
					img.hidden = false;
					weg.hidden = false;
				} ).catch( function ( err ) {
					window.alert( err && err.message ? err.message : 'Das Bild konnte nicht gespeichert werden.' );
				} );
				return;
			}
			if ( ! rahmen ) {
				rahmen = wp.media( { title: 'Bild wählen', button: { text: 'Übernehmen' }, library: { type: 'image' }, multiple: false } );
				rahmen.on( 'select', function () {
					var a = rahmen.state().get( 'selection' ).first().toJSON();
					input.value = a.id;
					img.src = ( a.sizes && a.sizes.medium ? a.sizes.medium.url : a.url );
					img.hidden = false;
					weg.hidden = false;
				} );
			}
			rahmen.open();
		} );
		weg.addEventListener( 'click', function () {
			input.value = '0';
			img.removeAttribute( 'src' );
			img.hidden = true;
			weg.hidden = true;
		} );
	} );

	/* ---------- Wiederholbare Zeilen (Saisonen, Sondermaut) ---------- */
	var zaehler = 1000;
	document.querySelectorAll( '[data-ldm-wiederholen]' ).forEach( function ( tabelle ) {
		var tbody = tabelle.querySelector( 'tbody' );
		var vorlage = tabelle.querySelector( 'template' );
		var knopf = tabelle.nextElementSibling && tabelle.nextElementSibling.querySelector( '[data-ldm-zeile-neu]' );
		if ( knopf ) {
			knopf.addEventListener( 'click', function () {
				var html = vorlage.innerHTML.replace( /__i__/g, String( zaehler++ ) );
				var t = document.createElement( 'tbody' );
				t.innerHTML = html;
				var zeile = t.firstElementChild;
				tbody.appendChild( zeile );
				var erstes = zeile.querySelector( 'input' );
				if ( erstes ) {
					erstes.focus();
				}
			} );
		}
		tabelle.addEventListener( 'click', function ( e ) {
			var b = e.target.closest( '[data-ldm-zeile-weg]' );
			if ( b ) {
				b.closest( 'tr' ).remove();
			}
		} );
	} );

	/* ---------- Sicherheitsfrage vor dem Absenden ---------- */
	document.querySelectorAll( 'form[data-ldm-frage]' ).forEach( function ( f ) {
		f.addEventListener( 'submit', function ( e ) {
			if ( ! window.confirm( f.getAttribute( 'data-ldm-frage' ) ) ) {
				e.preventDefault();
			}
		} );
	} );

	/* ---------- Sitzplan-Editor ---------- */
	var WERKZEUGE = [
		[ 'S', 'Sitz' ],
		[ 'R', 'Reiseleitung' ],
		[ 'D', 'Tür' ],
		[ 'W', 'WC' ],
		[ '.', 'Leer' ]
	];

	function el( tag, attrs, text ) {
		var e = document.createElement( tag );
		Object.keys( attrs || {} ).forEach( function ( k ) {
			e.setAttribute( k, attrs[ k ] );
		} );
		if ( text !== undefined ) {
			e.textContent = text;
		}
		return e;
	}

	document.querySelectorAll( '[data-ldm-sitzplan]' ).forEach( function ( box ) {
		var input = box.querySelector( 'input[name=sitzplan]' );
		var vorlagen = JSON.parse( box.getAttribute( 'data-vorlagen' ) || '{}' );
		var sitzeTyp = JSON.parse( box.getAttribute( 'data-sitze-typ' ) || '{}' );
		var bustypFeld = document.getElementById( 'ldm-bustyp' );
		var reihen;
		try {
			reihen = JSON.parse( input.value || '[]' );
		} catch ( err ) {
			reihen = [];
		}
		reihen = reihen.filter( function ( r ) {
			return /^[SRDW.]{5}$/.test( r );
		} );
		var werkzeug = 'S';

		var leiste = el( 'div', { 'class': 'ldm-sp-leiste', role: 'toolbar', 'aria-label': 'Werkzeug' } );
		WERKZEUGE.forEach( function ( w ) {
			var b = el( 'button', { type: 'button', 'class': 'button ldm-sp-wz', 'data-wz': w[ 0 ], 'aria-pressed': w[ 0 ] === werkzeug ? 'true' : 'false' } );
			b.appendChild( el( 'i', { 'class': 'ldm-f-' + ( w[ 0 ] === '.' ? 'L' : w[ 0 ] ) } ) );
			b.appendChild( document.createTextNode( ' ' + w[ 1 ] ) );
			leiste.appendChild( b );
		} );
		var vorlageWahl = el( 'select', { 'class': 'ldm-sp-vorlage', 'aria-label': 'Vorlage laden' } );
		vorlageWahl.appendChild( el( 'option', { value: '' }, 'Vorlage laden …' ) );
		Object.keys( vorlagen ).forEach( function ( k ) {
			vorlageWahl.appendChild( el( 'option', { value: k }, vorlagen[ k ].name ) );
		} );
		leiste.appendChild( vorlageWahl );

		var flaeche = el( 'div', { 'class': 'ldm-sp-flaeche' } );
		var raster = el( 'div', { 'class': 'ldm-sp-raster' } );
		var info = el( 'p', { 'class': 'ldm-sp-info', 'aria-live': 'polite' } );
		var hinten = el( 'button', { type: 'button', 'class': 'button' }, '+ Reihe hinten anfügen' );
		flaeche.appendChild( el( 'div', { 'class': 'ldm-sp-front' }, 'Fahrer:in / vorne' ) );
		flaeche.appendChild( raster );
		box.appendChild( leiste );
		box.appendChild( flaeche );
		box.appendChild( hinten );
		box.appendChild( info );

		function speichern() {
			input.value = JSON.stringify( reihen );
		}

		function zeichnen() {
			raster.innerHTML = '';
			var nr = 0;
			reihen.forEach( function ( r, ri ) {
				var zeile = el( 'div', { 'class': 'ldm-sp-reihe' } );
				var plus = el( 'button', { type: 'button', 'class': 'ldm-sp-mini', title: 'Reihe davor einfügen', 'aria-label': 'Reihe vor Reihe ' + ( ri + 1 ) + ' einfügen' }, '+' );
				plus.addEventListener( 'click', function () {
					reihen.splice( ri, 0, 'SS.SS' );
					aktualisieren();
				} );
				zeile.appendChild( plus );
				for ( var k = 0; k < 5; k++ ) {
					var c = r.charAt( k );
					var text = '';
					if ( c === 'S' || c === 'R' ) {
						nr++;
						text = String( nr );
					} else if ( c === 'D' ) {
						text = 'Tür';
					} else if ( c === 'W' ) {
						text = 'WC';
					}
					var feld = el( 'button', { type: 'button', 'class': 'ldm-sp-feld ldm-f-' + ( c === '.' ? 'L' : c ) + ( k === 2 ? ' ldm-sp-gang' : '' ), 'data-r': ri, 'data-k': k, 'aria-label': 'Reihe ' + ( ri + 1 ) + ', Feld ' + ( k + 1 ) + ': ' + ( c === 'R' ? 'Reiseleitung ' + text : ( text || 'leer' ) ) }, text );
					zeile.appendChild( feld );
				}
				var weg = el( 'button', { type: 'button', 'class': 'ldm-sp-mini ldm-sp-weg', title: 'Reihe löschen', 'aria-label': 'Reihe ' + ( ri + 1 ) + ' löschen' }, '×' );
				weg.addEventListener( 'click', function () {
					reihen.splice( ri, 1 );
					aktualisieren();
				} );
				zeile.appendChild( weg );
				raster.appendChild( zeile );
			} );
			var sitze = 0, rl = 0;
			reihen.forEach( function ( r ) {
				sitze += ( r.match( /S/g ) || [] ).length;
				rl += ( r.match( /R/g ) || [] ).length;
			} );
			var txt = reihen.length + ' Reihen · ' + sitze + ' Fahrgastplätze' + ( rl ? ' · ' + rl + ' Reiseleitung' : '' );
			if ( bustypFeld && bustypFeld.value && sitzeTyp[ bustypFeld.value ] !== undefined && sitzeTyp[ bustypFeld.value ] !== sitze ) {
				txt += ' – Achtung: Der gewählte Bustyp rechnet mit ' + sitzeTyp[ bustypFeld.value ] + ' Plätzen.';
				info.classList.add( 'ldm-rot' );
			} else {
				info.classList.remove( 'ldm-rot' );
			}
			info.textContent = txt;
		}

		function aktualisieren() {
			speichern();
			zeichnen();
		}

		raster.addEventListener( 'click', function ( e ) {
			var f = e.target.closest( '.ldm-sp-feld' );
			if ( ! f ) {
				return;
			}
			var ri = +f.getAttribute( 'data-r' ), k = +f.getAttribute( 'data-k' );
			var r = reihen[ ri ];
			var neu = r.charAt( k ) === werkzeug && werkzeug !== '.' ? '.' : werkzeug;
			reihen[ ri ] = r.substring( 0, k ) + neu + r.substring( k + 1 );
			aktualisieren();
			var gleich = raster.querySelector( '[data-r="' + ri + '"][data-k="' + k + '"]' );
			if ( gleich ) {
				gleich.focus();
			}
		} );
		leiste.addEventListener( 'click', function ( e ) {
			var b = e.target.closest( '.ldm-sp-wz' );
			if ( ! b ) {
				return;
			}
			werkzeug = b.getAttribute( 'data-wz' );
			leiste.querySelectorAll( '.ldm-sp-wz' ).forEach( function ( x ) {
				x.setAttribute( 'aria-pressed', x === b ? 'true' : 'false' );
			} );
		} );
		vorlageWahl.addEventListener( 'change', function () {
			var v = vorlagen[ vorlageWahl.value ];
			if ( v && ( ! reihen.length || window.confirm( 'Den aktuellen Sitzplan durch die Vorlage „' + v.name + '“ ersetzen?' ) ) ) {
				reihen = v.reihen.slice();
				aktualisieren();
			}
			vorlageWahl.value = '';
		} );
		hinten.addEventListener( 'click', function () {
			reihen.push( 'SS.SS' );
			aktualisieren();
		} );
		if ( bustypFeld ) {
			bustypFeld.addEventListener( 'change', zeichnen );
		}
		aktualisieren();
	} );
}() );

/* ---------- Adresssuche (trägt Koordinaten ein) ---------- */
( function () {
	'use strict';
	document.querySelectorAll( '[data-ldm-adresse]' ).forEach( function ( box ) {
		var eingabe = box.querySelector( 'input' );
		var knopf = box.querySelector( 'button' );
		var liste = box.querySelector( '.ldm-treffer' );
		var textFeld = box.getAttribute( 'data-text' ) ? document.getElementById( box.getAttribute( 'data-text' ) ) : null;
		function setzen( t ) {
			var lat = document.getElementById( box.getAttribute( 'data-lat' ) );
			var lng = document.getElementById( box.getAttribute( 'data-lng' ) );
			if ( lat ) { lat.value = String( t.lat ).replace( '.', lat.type === 'hidden' ? '.' : ',' ); }
			if ( lng ) { lng.value = String( t.lng ).replace( '.', lng.type === 'hidden' ? '.' : ',' ); }
			if ( textFeld ) { textFeld.value = t.label; }
			liste.innerHTML = '';
			var ok = document.createElement( 'li' );
			ok.className = 'ldm-gewaehlt';
			ok.textContent = '✓ ' + t.label;
			liste.appendChild( ok );
		}
		function suchen() {
			var q = eingabe.value.trim() || ( textFeld ? textFeld.value.trim() : '' );
			if ( q.length < 3 ) { return; }
			knopf.disabled = true;
			liste.innerHTML = '<li class="ldm-klein">Suche …</li>';
			fetch( box.getAttribute( 'data-url' ) + '&q=' + encodeURIComponent( q ), { credentials: 'same-origin' } )
				.then( function ( r ) { return r.json(); } )
				.then( function ( js ) {
					liste.innerHTML = '';
					if ( ! js.success ) { liste.innerHTML = '<li class="ldm-rot"></li>'; liste.firstChild.textContent = js.data || 'Suche fehlgeschlagen.'; return; }
					if ( ! js.data.length ) { liste.innerHTML = '<li class="ldm-klein">Nichts gefunden.</li>'; return; }
					js.data.forEach( function ( t ) {
						var li = document.createElement( 'li' );
						var b = document.createElement( 'button' );
						b.type = 'button';
						b.className = 'button-link';
						b.textContent = t.label;
						b.addEventListener( 'click', function () { setzen( t ); } );
						li.appendChild( b );
						liste.appendChild( li );
					} );
				} )
				.catch( function () { liste.innerHTML = '<li class="ldm-rot">Suche fehlgeschlagen.</li>'; } )
				.then( function () { knopf.disabled = false; } );
		}
		knopf.addEventListener( 'click', suchen );
		eingabe.addEventListener( 'keydown', function ( e ) { if ( e.key === 'Enter' ) { e.preventDefault(); suchen(); } } );
		// Text im Ortsfeld geändert → alte Koordinaten verwerfen (Probe-Rechner)
		if ( textFeld && document.getElementById( box.getAttribute( 'data-lat' ) ).type === 'hidden' ) {
			textFeld.addEventListener( 'input', function () {
				document.getElementById( box.getAttribute( 'data-lat' ) ).value = '';
				document.getElementById( box.getAttribute( 'data-lng' ) ).value = '';
				liste.innerHTML = '';
			} );
		}
	} );
	/* ---------- E-Mail-Vorlagen: Platzhalter einfügen (Betreff oder Editor) ---------- */
	document.querySelectorAll( '.ldm-platzhalter' ).forEach( function ( box ) {
		var form = box.closest( 'form' );
		var betreff = form && form.querySelector( 'input[name=betreff]' );
		var edId = box.getAttribute( 'data-editor' );
		var ziel = 'text';
		if ( betreff ) {
			betreff.addEventListener( 'focus', function () { ziel = 'betreff'; } );
		}
		var ta = document.getElementById( edId );
		if ( ta ) {
			ta.addEventListener( 'focus', function () { ziel = 'text'; } );
		}
		var anbinden = function () {
			var ed = window.tinymce && tinymce.get( edId );
			if ( ed ) {
				ed.on( 'focus', function () { ziel = 'text'; } );
				return true;
			}
			return false;
		};
		if ( ! anbinden() && window.jQuery ) {
			jQuery( document ).on( 'tinymce-editor-init', function () { anbinden(); } );
		}
		box.querySelectorAll( '[data-p]' ).forEach( function ( b ) {
			b.addEventListener( 'click', function () {
				var p = b.getAttribute( 'data-p' );
				var ed = window.tinymce && tinymce.get( edId );
				if ( 'betreff' === ziel && betreff ) {
					var s = betreff.selectionStart || betreff.value.length;
					betreff.value = betreff.value.slice( 0, s ) + p + betreff.value.slice( betreff.selectionEnd || s );
					betreff.focus();
					betreff.setSelectionRange( s + p.length, s + p.length );
				} else if ( ed && ! ed.isHidden() ) {
					ed.focus();
					ed.execCommand( 'mceInsertContent', false, p );
				} else if ( ta ) {
					var t = ta.selectionStart || ta.value.length;
					ta.value = ta.value.slice( 0, t ) + p + ta.value.slice( ta.selectionEnd || t );
					ta.focus();
				}
			} );
		} );
	} );
}() );

/* ---------- ab 0.12.0: Editoren – Reiter „Text“ heißt „HTML“ (Code ansehen, überflüssige Zeichen und Formatierungen löschen) ---------- */
( function () {
	'use strict';
	var umbenennen = function () {
		document.querySelectorAll( '.ldm-design .wp-editor-tabs .switch-html, .wp-editor-wrap .wp-editor-tabs .switch-html' ).forEach( function ( b ) {
			if ( 'HTML' !== b.textContent ) {
				b.textContent = 'HTML';
				b.title = 'HTML-Code ansehen und bearbeiten';
			}
		} );
	};
	document.addEventListener( 'DOMContentLoaded', umbenennen );
	umbenennen();
}() );
