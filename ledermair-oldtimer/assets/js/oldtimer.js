/* Ledermair Oldtimer – Anfrageformular mit Kalender (ohne Bibliotheken). */
( function () {
	'use strict';

	var TAGE = [ 'Mo', 'Di', 'Mi', 'Do', 'Fr', 'Sa', 'So' ];
	var MONATE = [ 'Jänner', 'Februar', 'März', 'April', 'Mai', 'Juni', 'Juli', 'August', 'September', 'Oktober', 'November', 'Dezember' ];
	var WOCHENTAG = [ 'Sonntag', 'Montag', 'Dienstag', 'Mittwoch', 'Donnerstag', 'Freitag', 'Samstag' ];

	function el( tag, attrs, kinder ) {
		var n = document.createElement( tag );
		Object.keys( attrs || {} ).forEach( function ( k ) {
			var v = attrs[ k ];
			if ( v === null || v === undefined || v === false ) return;
			if ( k === 'text' ) n.textContent = v;
			else if ( k === 'class' ) n.className = v;
			else if ( k.indexOf( 'on' ) === 0 && typeof v === 'function' ) n.addEventListener( k.slice( 2 ), v );
			else n.setAttribute( k, v === true ? '' : String( v ) );
		} );
		( kinder || [] ).forEach( function ( c ) {
			if ( c === null || c === undefined ) return;
			n.appendChild( typeof c === 'string' ? document.createTextNode( c ) : c );
		} );
		return n;
	}

	function euro( b ) {
		var n = Math.round( Number( b ) * 100 ) / 100;
		var teile = ( n % 1 ? n.toFixed( 2 ) : String( n ) ).split( '.' );
		return '€ ' + teile[ 0 ].replace( /\B(?=(\d{3})+(?!\d))/g, '.' ) + ( teile[ 1 ] ? ',' + teile[ 1 ] : '' );
	}

	/* REST-Adresse – funktioniert mit und ohne „schöne“ Permalinks (…/wp-json/… bzw. ?rest_route=…) */
	function url( api, pfad, abfrage ) {
		var u = api + pfad;
		if ( abfrage ) u += ( u.indexOf( '?' ) === -1 ? '?' : '&' ) + abfrage;
		return u;
	}

	function pad( n ) {
		return ( n < 10 ? '0' : '' ) + n;
	}

	function iso( d ) {
		return d.getFullYear() + '-' + pad( d.getMonth() + 1 ) + '-' + pad( d.getDate() );
	}

	function tagText( s ) {
		var d = new Date( s + 'T12:00:00' );
		return WOCHENTAG[ d.getDay() ] + ', ' + pad( d.getDate() ) + '.' + pad( d.getMonth() + 1 ) + '.' + d.getFullYear();
	}

	/* ---------- Ortssuche ---------- */
	function ortssuche( input, api ) {
		var liste = el( 'ul', { class: 'ldm-ot-vorschlaege', role: 'listbox', hidden: true } );
		var id = 'ldm-ot-vs-' + Math.random().toString( 36 ).slice( 2 );
		liste.id = id;
		input.setAttribute( 'role', 'combobox' );
		input.setAttribute( 'aria-autocomplete', 'list' );
		input.setAttribute( 'aria-controls', id );
		input.setAttribute( 'aria-expanded', 'false' );
		input.parentNode.appendChild( liste );
		var timer = null;
		var aktiv = -1;
		var treffer = [];

		function zu() {
			liste.hidden = true;
			input.setAttribute( 'aria-expanded', 'false' );
			aktiv = -1;
		}
		function waehle( t ) {
			input.value = t.label;
			input.dataset.lat = t.lat;
			input.dataset.lng = t.lng;
			zu();
			input.dispatchEvent( new Event( 'change', { bubbles: true } ) );
		}
		function zeigen() {
			liste.textContent = '';
			treffer.forEach( function ( t, i ) {
				liste.appendChild( el( 'li', { role: 'option', id: id + '-' + i, 'aria-selected': i === aktiv ? 'true' : 'false', text: t.label, onmousedown: function ( e ) {
					e.preventDefault();
					waehle( t );
				} } ) );
			} );
			liste.hidden = ! treffer.length;
			input.setAttribute( 'aria-expanded', treffer.length ? 'true' : 'false' );
			if ( aktiv >= 0 ) input.setAttribute( 'aria-activedescendant', id + '-' + aktiv );
			else input.removeAttribute( 'aria-activedescendant' );
		}
		input.addEventListener( 'input', function () {
			delete input.dataset.lat;
			delete input.dataset.lng;
			clearTimeout( timer );
			var q = input.value.trim();
			if ( q.length < 3 ) {
				treffer = [];
				zeigen();
				return;
			}
			timer = setTimeout( function () {
				fetch( url( api, 'orte', 'q=' + encodeURIComponent( q ) ) ).then( function ( r ) {
					return r.ok ? r.json() : [];
				} ).then( function ( t ) {
					treffer = Array.isArray( t ) ? t : [];
					aktiv = -1;
					zeigen();
				} ).catch( function () {} );
			}, 250 );
		} );
		input.addEventListener( 'keydown', function ( e ) {
			if ( liste.hidden ) return;
			if ( e.key === 'ArrowDown' || e.key === 'ArrowUp' ) {
				e.preventDefault();
				aktiv = ( aktiv + ( e.key === 'ArrowDown' ? 1 : -1 ) + treffer.length ) % treffer.length;
				zeigen();
			} else if ( e.key === 'Enter' && aktiv >= 0 ) {
				e.preventDefault();
				waehle( treffer[ aktiv ] );
			} else if ( e.key === 'Escape' ) {
				zu();
			}
		} );
		input.addEventListener( 'blur', function () {
			setTimeout( zu, 150 );
		} );
	}

	/* ---------- Formular ---------- */
	function start( root ) {
		var cfg = JSON.parse( root.getAttribute( 'data-ldm-ot' ) || '{}' );
		var form = root.querySelector( 'form' );
		var kal = root.querySelector( '[data-kalender]' );
		var tagInfo = root.querySelector( '[data-tag-info]' );
		var ergebnis = root.querySelector( '[data-ergebnis]' );
		var kontakt = root.querySelector( '[data-kontakt]' );
		var meldung = root.querySelector( '[data-meldung]' );
		var stationen = root.querySelector( '[data-stationen]' );
		var vorlage = root.querySelector( '[data-station-vorlage]' );
		var plus = root.querySelector( '[data-station-plus]' );
		var S = { monat: null, belegung: {}, min: '', max: '', berechnet: false, ansicht: 'monat', start: null, ende: null };
		var RASTER = cfg.raster || 30;

		function feld( n ) {
			return form.querySelector( '[name="' + n + '"]' );
		}
		function bustyp() {
			var r = form.querySelector( 'input[name="bustyp"]:checked' );
			return r ? r.value : '';
		}
		/* Einsatzzeitraum des gewählten Oldtimers (MM-TT; leer = ganzjährig, auch über den Jahreswechsel) */
		function saison() {
			var r = form.querySelector( 'input[name="bustyp"]:checked' );
			return r ? { von: r.getAttribute( 'data-saison-von' ) || '', bis: r.getAttribute( 'data-saison-bis' ) || '', text: r.getAttribute( 'data-saison-text' ) || '', name: r.getAttribute( 'data-name' ) || '' } : { von: '', bis: '' };
		}
		function imEinsatz( tag ) {
			var s = saison();
			if ( ! s.von || ! s.bis ) return true;
			var md = tag.slice( 5 );
			return s.von <= s.bis ? md >= s.von && md <= s.bis : md >= s.von || md <= s.bis;
		}
		/* erster buchbarer Tag ab „ab“ (höchstens ein Jahr voraus) */
		function ersterTag( ab ) {
			var d = new Date( ab + 'T12:00:00' );
			for ( var i = 0; i < 370; i++ ) {
				if ( imEinsatz( iso( d ) ) ) return iso( d );
				d.setDate( d.getDate() + 1 );
			}
			return ab;
		}

		form.querySelectorAll( '[data-ort]' ).forEach( function ( i ) {
			ortssuche( i, cfg.api );
		} );

		/* Fehler anzeigen */
		function fehlerWeg() {
			form.querySelectorAll( '[aria-invalid]' ).forEach( function ( i ) {
				i.removeAttribute( 'aria-invalid' );
			} );
			form.querySelectorAll( '.ldm-ot-fehler' ).forEach( function ( p ) {
				p.hidden = true;
				p.textContent = '';
			} );
			meldung.hidden = true;
		}
		function fehler( name, text ) {
			var ziel = form.querySelector( '[data-fehler-fuer="' + name + '"]' );
			var input = null;
			var m = /^stationen\.(\d+)$/.exec( name );
			if ( m ) input = stationen.querySelectorAll( '[name="station"]' )[ +m[ 1 ] ];
			else input = feld( name );
			if ( ! ziel && input && input.type !== 'radio' && input.type !== 'hidden' ) {
				var box = input.closest( '.ldm-ot-feld, .ldm-ot-check' ) || input.parentNode;
				ziel = box.querySelector( '.ldm-ot-fehler' );
				if ( ! ziel ) {
					ziel = el( 'p', { class: 'ldm-ot-fehler' } );
					box.appendChild( ziel );
				}
			}
			if ( input && input.type !== 'hidden' && input.type !== 'radio' ) input.setAttribute( 'aria-invalid', 'true' );
			if ( ziel ) {
				ziel.textContent = text;
				ziel.hidden = false;
			}
			return input || ziel;
		}
		function fehlerListe( f ) {
			var erstes = null;
			Object.keys( f || {} ).forEach( function ( k ) {
				if ( ! k ) return;
				var x = fehler( k, f[ k ] );
				erstes = erstes || x;
			} );
			if ( erstes ) {
				if ( erstes.focus && erstes.tagName !== 'P' ) erstes.focus();
				else erstes.scrollIntoView( { block: 'center', behavior: 'smooth' } );
			}
		}
		function zeigeMeldung( text, art ) {
			meldung.textContent = text;
			meldung.className = 'ldm-ot-meldung' + ( art ? ' ist-' + art : '' );
			meldung.hidden = ! text;
		}

		/* Kalender */
		function ladeMonat() {
			var bt = bustyp();
			if ( ! bt ) return;
			kal.setAttribute( 'aria-busy', 'true' );
			fetch( url( cfg.api, 'belegung', 'bustyp=' + encodeURIComponent( bt ) + '&monat=' + S.monat ) ).then( function ( r ) {
				return r.json();
			} ).then( function ( d ) {
				S.belegung = d.tage || {};
				S.min = d.min;
				S.max = d.max;
				if ( S.springen ) {
					// Start: liegt heute außerhalb der Saison, gleich den ersten buchbaren Monat zeigen
					S.springen = false;
					var erster = ersterTag( S.min );
					if ( erster.slice( 0, 7 ) !== S.monat && erster <= S.max ) {
						S.monat = erster.slice( 0, 7 );
						ladeMonat();
						return;
					}
				}
				zeichneKalender();
			} ).catch( function () {
				kal.textContent = 'Der Kalender lässt sich gerade nicht laden.';
			} ).then( function () {
				kal.removeAttribute( 'aria-busy' );
			} );
		}
		function minuten( z ) {
			var p = z.split( ':' );
			return +p[ 0 ] * 60 + +p[ 1 ];
		}
		function reserviertMin( liste ) {
			return ( liste || [] ).reduce( function ( s, x ) {
				return s + minuten( x.bis ) - minuten( x.von );
			}, 0 );
		}
		function zeichneKalender() {
			if ( S.ansicht === 'tag' && feld( 'datum' ).value && feld( 'datum' ).value.slice( 0, 7 ) === S.monat ) {
				zeichneTagesansicht();
			} else {
				S.ansicht = 'monat';
				zeichneMonat();
			}
		}

		/* ---------- Tagesansicht (ab 1.3.0): der gewählte Tag im 30-Minuten-Raster ---------- */
		function hm( min ) {
			return pad( Math.floor( min / 60 ) % 24 ) + ':' + pad( min % 60 );
		}
		function dauerText( min ) {
			var h = Math.floor( min / 60 );
			var m = min % 60;
			return ( h ? h + ' Std.' : '' ) + ( m ? ( h ? ' ' : '' ) + m + ' Min.' : '' );
		}
		/* Auch der eigene Puffer muss dazwischen passen (die eigene An- und Rückfahrt prüft der Server). */
		function belegt( tag, von, bis ) {
			var p = cfg.puffer || 0;
			return ( S.belegung[ tag ] || [] ).some( function ( x ) {
				return minuten( x.von ) - p < bis && minuten( x.bis ) + p > von;
			} );
		}
		function buchbar( tag ) {
			return tag >= S.min && tag <= S.max && imEinsatz( tag );
		}
		function nachbarTag( tag, r ) {
			var d = new Date( tag + 'T12:00:00' );
			for ( var i = 0; i < 400; i++ ) {
				d.setDate( d.getDate() + r );
				var t = iso( d );
				if ( t < S.min || t > S.max ) return null;
				if ( imEinsatz( t ) ) return t;
			}
			return null;
		}
		function auswahlAusFeldern() {
			var b = feld( 'beginn' ).value;
			var e = feld( 'ende' ).value;
			S.start = b ? minuten( b ) : null;
			S.ende = e ? minuten( e ) : null;
			if ( S.start !== null && S.ende !== null && S.ende <= S.start ) S.ende += 1440;
		}
		function uebernehmen() {
			feld( 'beginn' ).value = S.start === null ? '' : hm( S.start );
			feld( 'ende' ).value = S.ende === null ? '' : hm( S.ende );
			[ 'beginn', 'ende' ].forEach( function ( n ) {
				var i = feld( n );
				i.classList.remove( 'ist-uebernommen' );
				void i.offsetWidth; // Animation neu starten
				if ( i.value ) i.classList.add( 'ist-uebernommen' );
				i.removeAttribute( 'aria-invalid' );
			} );
			veraltet();
		}
		function geheZuTag( tag ) {
			if ( ! tag ) return;
			feld( 'datum' ).value = tag;
			S.ansicht = 'tag';
			zeigeTag();
			veraltet();
			if ( tag.slice( 0, 7 ) !== S.monat ) {
				S.monat = tag.slice( 0, 7 );
				ladeMonat();
			} else {
				zeichneKalender();
			}
		}
		function slotKlick( t ) {
			var tag = feld( 'datum' ).value;
			if ( S.start === null || S.ende !== null || t < S.start ) {
				S.start = t;
				S.ende = null;
			} else if ( belegt( tag, S.start, t + RASTER ) ) {
				// dazwischen ist reserviert: die angetippte Zeit wird der neue Beginn
				S.start = t;
				S.ende = null;
				uebernehmen();
				zeichneTagesansicht();
				var i = kal.querySelector( '[data-auswahl]' );
				i.textContent = 'Dazwischen ist der Oldtimer schon vergeben. Neuer Beginn: ' + hm( t ) + ' Uhr – jetzt bitte das Ende antippen.';
				i.className = 'ldm-ot-auswahl ist-fehler';
				var k = kal.querySelector( '[data-slot="' + t + '"]' );
				if ( k ) k.focus();
				return;
			} else {
				S.ende = t + RASTER;
			}
			uebernehmen();
			zeichneTagesansicht();
			var knopf = kal.querySelector( '[data-slot="' + t + '"]' );
			if ( knopf ) knopf.focus();
		}
		function zeichneTagesansicht() {
			var tag = feld( 'datum' ).value;
			kal.textContent = '';
			var vor = nachbarTag( tag, -1 );
			var nach = nachbarTag( tag, 1 );
			kal.appendChild( el( 'div', { class: 'ldm-ot-kal-kopf ist-tag' }, [
				el( 'button', { type: 'button', class: 'ldm-ot-kal-nav', 'aria-label': 'Vorheriger buchbarer Tag', text: '‹', disabled: ! vor, onclick: function () {
					geheZuTag( vor );
				} } ),
				el( 'b', { text: tagText( tag ) } ),
				el( 'button', { type: 'button', class: 'ldm-ot-kal-nav', 'aria-label': 'Nächster buchbarer Tag', text: '›', disabled: ! nach, onclick: function () {
					geheZuTag( nach );
				} } )
			] ) );
			kal.appendChild( el( 'button', { type: 'button', class: 'ldm-ot-link ldm-ot-zurueck', text: '← zurück zur Monatsansicht', onclick: function () {
				S.ansicht = 'monat';
				zeichneKalender();
				var g = kal.querySelector( '.ist-gewaehlt' );
				if ( g ) g.focus();
			} } ) );
			kal.appendChild( el( 'p', { class: 'ldm-ot-leise', text: 'Tippen Sie zuerst auf die Abholzeit und dann auf ' + ( RASTER === 60 ? 'die letzte Stunde' : RASTER === 30 ? 'die letzte halbe Stunde' : 'die letzten ' + RASTER + ' Minuten' ) + ' der Fahrt. Die Zeit wird unten ins Formular übernommen.' } ) );
			var gitter = el( 'div', { class: 'ldm-ot-slots', role: 'group', 'aria-label': 'Uhrzeiten am ' + tagText( tag ) } );
			var von = ( cfg.tagVon || 6 ) * 60;
			var bis = ( cfg.tagBis || 24 ) * 60;
			for ( var t = von; t < bis; t += RASTER ) {
				var res = belegt( tag, t, t + RASTER );
				var drin = S.start !== null && t >= S.start && t < ( S.ende !== null ? S.ende : S.start + RASTER );
				var klasse = 'ldm-ot-slot' + ( res ? ' ist-reserviert' : '' ) + ( drin ? ' ist-gewaehlt' : '' ) + ( t === S.start ? ' ist-start' : '' ) + ( S.ende !== null && t + RASTER === S.ende ? ' ist-ende' : '' );
				gitter.appendChild( el( 'button', {
					type: 'button',
					class: klasse,
					'data-slot': t,
					disabled: res,
					'aria-pressed': drin ? 'true' : 'false',
					'aria-label': hm( t ) + ' bis ' + hm( t + RASTER ) + ' Uhr, ' + ( res ? 'belegt' : drin ? 'gewählt' : 'frei' ),
					text: hm( t ),
					onclick: ( function ( z ) {
						return function () {
							slotKlick( z );
						};
					}( t ) )
				} ) );
			}
			kal.appendChild( gitter );
			var text;
			if ( S.start !== null && S.ende !== null ) {
				text = '✓ Gewählt: ' + hm( S.start ) + ' – ' + ( S.ende === 1440 ? '24:00' : hm( S.ende ) ) + ' Uhr (' + dauerText( S.ende - S.start ) + ') – unten ins Formular übernommen.';
			} else if ( S.start !== null ) {
				text = 'Beginn ' + hm( S.start ) + ' Uhr – jetzt bitte das Ende antippen.';
			} else {
				text = ( S.belegung[ tag ] || [] ).length ? 'Grau = schon vergeben (inkl. An- und Rückfahrt).' : 'Der ganze Tag ist frei.';
			}
			kal.appendChild( el( 'p', { class: 'ldm-ot-auswahl' + ( S.ende !== null ? ' ist-ok' : '' ), 'data-auswahl': '', 'aria-live': 'polite', tabindex: '-1', text: text } ) );
			kal.appendChild( el( 'p', { class: 'ldm-ot-legende' }, [
				el( 'span', { class: 'ldm-ot-lg ist-frei' } ), 'frei ',
				el( 'span', { class: 'ldm-ot-lg ist-gewaehlt' } ), 'Ihre Zeit ',
				el( 'span', { class: 'ldm-ot-lg ist-reserviert' } ), 'belegt'
			] ) );
		}

		function zeichneMonat() {
			var p = S.monat.split( '-' );
			var j = +p[ 0 ];
			var m = +p[ 1 ] - 1;
			var erster = new Date( j, m, 1 );
			var tage = new Date( j, m + 1, 0 ).getDate();
			var versatz = ( erster.getDay() + 6 ) % 7;
			var minMonat = S.min.slice( 0, 7 );
			var maxMonat = S.max.slice( 0, 7 );
			kal.textContent = '';
			var zurueck = el( 'button', { type: 'button', class: 'ldm-ot-kal-nav', 'aria-label': 'Voriger Monat', text: '‹', disabled: S.monat <= minMonat, onclick: function () {
				blaettern( -1 );
			} } );
			var vor = el( 'button', { type: 'button', class: 'ldm-ot-kal-nav', 'aria-label': 'Nächster Monat', text: '›', disabled: S.monat >= maxMonat, onclick: function () {
				blaettern( 1 );
			} } );
			kal.appendChild( el( 'div', { class: 'ldm-ot-kal-kopf' }, [ zurueck, el( 'b', { text: MONATE[ m ] + ' ' + j } ), vor ] ) );
			var gitter = el( 'div', { class: 'ldm-ot-kal-gitter', role: 'grid', 'aria-label': MONATE[ m ] + ' ' + j } );
			TAGE.forEach( function ( t ) {
				gitter.appendChild( el( 'span', { class: 'ldm-ot-kal-wt', text: t, 'aria-hidden': 'true' } ) );
			} );
			for ( var i = 0; i < versatz; i++ ) gitter.appendChild( el( 'span' ) );
			var gewaehlt = feld( 'datum' ).value;
			for ( var d = 1; d <= tage; d++ ) {
				var tag = j + '-' + pad( m + 1 ) + '-' + pad( d );
				var res = S.belegung[ tag ];
				var rm = reserviertMin( res );
				var ausserhalb = ! imEinsatz( tag );
				var zu = tag < S.min || tag > S.max || ausserhalb;
				var klasse = 'ldm-ot-kal-tag' + ( zu ? ' ist-zu' : '' ) + ( ausserhalb ? ' ist-ausser-saison' : '' ) + ( rm >= 15 * 60 ? ' ist-voll' : ( rm ? ' ist-teil' : '' ) ) + ( tag === gewaehlt ? ' ist-gewaehlt' : '' );
				var label = tagText( tag ) + ( ausserhalb ? ', außerhalb der Saison' : zu ? ', nicht online buchbar' : ( rm >= 15 * 60 ? ', belegt' : ( rm ? ', teilweise belegt' : ', frei' ) ) );
				gitter.appendChild( el( 'button', { type: 'button', class: klasse, 'data-tag': tag, disabled: zu, 'aria-pressed': tag === gewaehlt ? 'true' : 'false', 'aria-label': label, text: String( d ), onclick: waehleTag } ) );
			}
			kal.appendChild( gitter );
			kal.appendChild( el( 'p', { class: 'ldm-ot-legende' }, [
				el( 'span', { class: 'ldm-ot-lg ist-frei' } ), 'frei ',
				el( 'span', { class: 'ldm-ot-lg ist-teil' } ), 'teilweise belegt ',
				el( 'span', { class: 'ldm-ot-lg ist-voll' } ), 'belegt ',
				saison().von ? el( 'span', { class: 'ldm-ot-lg ist-ausser' } ) : null, saison().von ? 'außerhalb der Saison' : null
			] ) );
		}
		function blaettern( r ) {
			var p = S.monat.split( '-' );
			var d = new Date( +p[ 0 ], +p[ 1 ] - 1 + r, 1 );
			S.monat = d.getFullYear() + '-' + pad( d.getMonth() + 1 );
			ladeMonat();
		}
		function zeigeTag() {
			var tag = feld( 'datum' ).value;
			if ( ! tag ) {
				tagInfo.textContent = '';
				return;
			}
			var res = S.belegung[ tag ] || [];
			tagInfo.textContent = '';
			tagInfo.appendChild( el( 'b', { text: tagText( tag ) + ': ' } ) );
			tagInfo.appendChild( document.createTextNode( res.length ? 'belegt ' + res.map( function ( x ) {
				return x.von + '–' + ( x.bis === '24:00' ? '24:00' : x.bis ) + ' Uhr';
			} ).join( ', ' ) + ' (inkl. An- und Rückfahrt). Davor oder danach ist der Oldtimer frei.' : 'ganzer Tag frei.' ) );
		}
		function waehleTag( e ) {
			var neu = e.currentTarget.getAttribute( 'data-tag' );
			if ( neu !== feld( 'datum' ).value ) auswahlAusFeldern();
			feld( 'datum' ).value = neu;
			S.ansicht = 'tag';
			zeigeTag();
			veraltet();
			zeichneKalender();
			var k = kal.querySelector( '.ldm-ot-kal-kopf b' );
			kal.scrollIntoView( { block: 'start', behavior: 'smooth' } );
			var erster = kal.querySelector( '.ldm-ot-slot.ist-gewaehlt' ) || kal.querySelector( '.ldm-ot-slot:not([disabled])' );
			if ( erster ) erster.focus( { preventScroll: true } );
			else if ( k ) k.focus();
		}
		// Uhrzeit von Hand geändert → Tagesansicht nachziehen
		[ 'beginn', 'ende' ].forEach( function ( n ) {
			feld( n ).addEventListener( 'change', function () {
				auswahlAusFeldern();
				if ( S.ansicht === 'tag' ) zeichneTagesansicht();
			} );
		} );

		form.querySelectorAll( 'input[name="bustyp"]' ).forEach( function ( r ) {
			r.addEventListener( 'change', function () {
				feld( 'personen' ).max = r.getAttribute( 'data-sitze' ) || 99;
				S.ansicht = 'monat';
				var s = saison();
				var hinweis = root.querySelector( '[data-saison-hinweis]' );
				hinweis.textContent = s.text ? 'Der ' + s.name + ' fährt von ' + s.text + '. Für Sonderwünsche außerhalb der Saison rufen Sie uns bitte an' + ( cfg.telefon ? ': ' + cfg.telefon : '' ) + '.' : '';
				hinweis.hidden = ! s.text;
				if ( feld( 'datum' ).value && ! imEinsatz( feld( 'datum' ).value ) ) {
					feld( 'datum' ).value = '';
					zeigeTag();
				}
				if ( ! S.monat || ! feld( 'datum' ).value ) {
					S.monat = ( feld( 'datum' ).value || iso( new Date() ) ).slice( 0, 7 );
					S.springen = true;
				}
				ladeMonat();
				veraltet();
			} );
		} );

		/* Stationen */
		function stationNeu( wert ) {
			var z = vorlage.content.firstElementChild.cloneNode( true );
			var input = z.querySelector( 'input' );
			var id = 'ldm-ot-st-' + Math.random().toString( 36 ).slice( 2 );
			input.id = id;
			z.querySelector( 'label' ).setAttribute( 'for', id );
			z.querySelector( '[data-station-weg]' ).addEventListener( 'click', function () {
				z.remove();
				plusZeigen();
				nummern();
				veraltet();
				if ( plus ) plus.focus();
			} );
			stationen.appendChild( z );
			ortssuche( input, cfg.api );
			if ( wert ) {
				input.value = wert.label;
				if ( wert.lat ) {
					input.dataset.lat = wert.lat;
					input.dataset.lng = wert.lng;
				}
			}
			plusZeigen();
			nummern();
			return input;
		}
		function nummern() {
			stationen.querySelectorAll( '[data-station] label' ).forEach( function ( l, i ) {
				l.textContent = 'Station ' + ( i + 1 );
			} );
		}
		function plusZeigen() {
			if ( plus ) plus.hidden = stationen.children.length >= cfg.maxStationen;
		}
		if ( plus ) {
			plus.addEventListener( 'click', function () {
				stationNeu().focus();
			} );
		}

		/* Daten sammeln */
		function ort( input ) {
			var l = input.value.trim();
			if ( ! l ) return null;
			return input.dataset.lat ? { label: l, lat: +input.dataset.lat, lng: +input.dataset.lng } : { label: l };
		}
		function daten() {
			return {
				bustyp: bustyp(),
				datum: feld( 'datum' ).value,
				beginn: feld( 'beginn' ).value,
				ende: feld( 'ende' ).value,
				personen: parseInt( feld( 'personen' ).value || '0', 10 ),
				anlass: feld( 'anlass' ).value,
				abholort: ort( feld( 'abholort' ) ),
				stationen: Array.prototype.map.call( stationen.querySelectorAll( '[name="station"]' ), ort ).filter( Boolean ),
				ziel: ort( feld( 'ziel' ) )
			};
		}

		/* Bei Änderungen: Preis neu rechnen lassen */
		function veraltet() {
			if ( ! S.berechnet ) return;
			S.berechnet = false;
			ergebnis.classList.add( 'ist-veraltet' );
			kontakt.hidden = true;
			root.querySelector( '[data-berechnen]' ).textContent = 'Neu berechnen';
		}
		form.addEventListener( 'change', function ( e ) {
			if ( kontakt.contains( e.target ) ) return;
			veraltet();
		} );
		form.addEventListener( 'input', function ( e ) {
			if ( kontakt.contains( e.target ) || e.target.name === 'anlass' ) return;
			veraltet();
		} );

		function pruefeVorab() {
			var d = daten();
			var f = {};
			if ( ! d.bustyp ) f.bustyp = 'Bitte wählen Sie einen Oldtimer.';
			if ( ! d.datum ) f.datum = 'Bitte wählen Sie im Kalender einen Tag.';
			if ( ! d.beginn ) f.beginn = 'Bitte angeben.';
			if ( ! d.ende ) f.ende = 'Bitte angeben.';
			if ( ! d.anlass ) f.anlass = 'Bitte wählen.';
			if ( d.personen < 1 ) f.personen = 'Bitte angeben.';
			if ( ! d.abholort ) f.abholort = 'Bitte angeben.';
			if ( ! d.ziel ) f.ziel = 'Bitte angeben.';
			fehlerListe( f );
			return ! Object.keys( f ).length;
		}

		function zeigeErgebnis( p ) {
			ergebnis.textContent = '';
			ergebnis.classList.remove( 'ist-veraltet' );
			var tab = el( 'table', { class: 'ldm-ot-preis' } );
			p.zeilen.forEach( function ( z ) {
				tab.appendChild( el( 'tr', {}, [ el( 'td', { text: z.text } ), el( 'td', { class: 'ldm-ot-betrag', text: z.betrag === null ? 'im Angebot' : euro( z.betrag ) } ) ] ) );
			} );
			tab.appendChild( el( 'tr', { class: 'ldm-ot-summe' }, [ el( 'td', { text: 'Richtpreis inkl. USt.' } ), el( 'td', { class: 'ldm-ot-betrag', text: euro( p.summe ) } ) ] ) );
			ergebnis.appendChild( el( 'h3', { text: 'Ihr Richtpreis' } ) );
			ergebnis.appendChild( tab );
			ergebnis.appendChild( el( 'p', { class: 'ldm-ot-leise', text: 'Strecke ' + String( p.km ).replace( '.', ',' ) + ' km' + ( p.km_ab_hof ? ' ab/bis Betriebshof' : '' ) + ', Einsatzzeit ' + Math.floor( p.minuten / 60 ) + ' h ' + pad( p.minuten % 60 ) + ' min' + ( p.km_ab_hof ? ' inkl. An- und Rückfahrt' : '' ) + '.' } ) );
			( p.hinweise || [] ).forEach( function ( h ) {
				ergebnis.appendChild( el( 'p', { class: 'ldm-ot-warnung', text: h } ) );
			} );
			if ( p.hinweis ) ergebnis.appendChild( el( 'p', { class: 'ldm-ot-leise', text: p.hinweis } ) );
			if ( p.konflikt ) {
				ergebnis.appendChild( el( 'p', { class: 'ldm-ot-konflikt', role: 'alert', text: p.konflikt } ) );
			}
			ergebnis.hidden = false;
			S.berechnet = ! p.konflikt;
			kontakt.hidden = !! p.konflikt;
			root.querySelector( '[data-berechnen]' ).textContent = 'Neu berechnen';
		}

		var knopf = root.querySelector( '[data-berechnen]' );
		knopf.addEventListener( 'click', function () {
			fehlerWeg();
			if ( ! pruefeVorab() ) return;
			knopf.disabled = true;
			knopf.textContent = 'Wird berechnet …';
			var status = 0;
			fetch( url( cfg.api, 'preis' ), { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify( daten() ) } ).then( function ( r ) {
				status = r.status;
				return r.json();
			} ).then( function ( p ) {
				knopf.disabled = false;
				knopf.textContent = 'Richtpreis berechnen';
				if ( status === 200 ) {
					zeigeErgebnis( p );
					ergebnis.scrollIntoView( { block: 'nearest', behavior: 'smooth' } );
				} else {
					zeigeMeldung( p.meldung || 'Das hat nicht geklappt.', 'fehler' );
					fehlerListe( p.fehler );
				}
			} ).catch( function () {
				knopf.disabled = false;
				knopf.textContent = 'Richtpreis berechnen';
				zeigeMeldung( 'Keine Verbindung. Bitte versuchen Sie es noch einmal.', 'fehler' );
			} );
		} );

		form.addEventListener( 'submit', function ( e ) {
			e.preventDefault();
			fehlerWeg();
			if ( ! S.berechnet ) {
				knopf.click();
				return;
			}
			var d = daten();
			d.name = feld( 'name' ).value.trim();
			d.firma = feld( 'firma' ).value.trim();
			d.email = feld( 'email' ).value.trim();
			d.telefon = feld( 'telefon' ).value.trim();
			d.nachricht = feld( 'nachricht' ).value;
			d.website = feld( 'website' ).value;
			d.datenschutz = feld( 'datenschutz' ).checked;
			var senden = root.querySelector( '[data-senden]' );
			senden.disabled = true;
			var alt = senden.textContent;
			senden.textContent = 'Wird gesendet …';
			var status = 0;
			fetch( url( cfg.api, 'anfrage' ), { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify( d ) } ).then( function ( r ) {
				status = r.status;
				return r.json();
			} ).then( function ( a ) {
				senden.disabled = false;
				senden.textContent = alt;
				if ( status === 200 && a.ok ) {
					form.hidden = true;
					var danke = el( 'div', { class: 'ldm-ot-danke', role: 'status', tabindex: '-1' }, [ el( 'h3', { text: 'Vielen Dank!' } ), el( 'p', { text: a.meldung } ) ] );
					root.appendChild( danke );
					danke.focus();
					danke.scrollIntoView( { block: 'start', behavior: 'smooth' } );
				} else {
					zeigeMeldung( a.meldung || 'Das hat nicht geklappt.', 'fehler' );
					fehlerListe( a.fehler );
					if ( status === 409 ) {
						veraltet();
						ladeMonat();
					}
				}
			} ).catch( function () {
				senden.disabled = false;
				senden.textContent = alt;
				zeigeMeldung( 'Keine Verbindung. Bitte versuchen Sie es noch einmal' + ( cfg.telefon ? ' oder rufen Sie uns an: ' + cfg.telefon : '' ) + '.', 'fehler' );
			} );
		} );

		/* Start: vorgewähltes Fahrzeug */
		var vor = form.querySelector( 'input[name="bustyp"]:checked' );
		if ( vor ) vor.dispatchEvent( new Event( 'change', { bubbles: true } ) );
	}

	function los() {
		document.querySelectorAll( '[data-ldm-ot]' ).forEach( start );
	}
	if ( document.readyState === 'loading' ) document.addEventListener( 'DOMContentLoaded', los );
	else los();
}() );
