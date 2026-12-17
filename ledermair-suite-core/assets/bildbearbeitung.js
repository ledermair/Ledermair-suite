/*
 * Ledermair Suite – Bildbearbeitung (ab Core 0.11.0). Ohne Bibliotheken.
 *
 * window.LdmBild.hinweis( format )                 → Text mit empfohlener Bildgröße
 * window.LdmBild.bearbeiten( datei|url, format )   → Promise<{ blob, datei, breite, hoehe } | null>  (null = abgebrochen)
 * window.LdmBild.ausMediathek( format )            → Promise<{ id, url } | null>  (nur im WordPress-Admin: wp.media + wp.apiFetch)
 *
 * Der Dialog zeigt das Bild mit einem Rahmen im Seitenverhältnis des Formats. Rahmen verschieben (ziehen oder Pfeiltasten),
 * Größe ändern (Ecke ziehen, Umschalt + Pfeiltasten, Regler), drehen. Ergebnis: Zielgröße des Formats, nie hochskaliert.
 */
( function () {
	'use strict';

	var FORMATE = window.LDM_BILDFORMATE || {};
	var MB = 1024 * 1024;

	function format( key ) {
		var f = FORMATE[ key ];
		if ( f ) return f;
		return { schluessel: key || 'frei', label: 'Bild', breite: 1600, hoehe: 1600, frei: true, ausgabe: 'auto', min_breite: 0, hinweis: '' };
	}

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
			if ( c !== null && c !== undefined ) n.appendChild( typeof c === 'string' ? document.createTextNode( c ) : c );
		} );
		return n;
	}

	function stilLaden() {
		if ( document.getElementById( 'ldm-bild-css' ) || ! window.LDM_BILD_CSS ) return;
		if ( document.querySelector( 'link[href*="bildbearbeitung.css"]' ) ) return;
		document.head.appendChild( el( 'link', { id: 'ldm-bild-css', rel: 'stylesheet', href: window.LDM_BILD_CSS } ) );
	}

	function bildLaden( quelle ) {
		return new Promise( function ( ok, fehler ) {
			var url = typeof quelle === 'string' ? quelle : URL.createObjectURL( quelle );
			var img = new Image();
			if ( typeof quelle === 'string' ) img.crossOrigin = 'anonymous';
			img.onload = function () {
				ok( { img: img, url: url, freigeben: typeof quelle === 'string' ? function () {} : function () { URL.revokeObjectURL( url ); } } );
			};
			img.onerror = function () {
				fehler( new Error( 'Das Bild lässt sich nicht öffnen. Bitte ein JPG, PNG oder WebP verwenden (HEIC-Fotos vom iPhone vorher als JPG exportieren).' ) );
			};
			img.src = url;
		} );
	}

	function dateiname( quelle, endung ) {
		var n = ( quelle && quelle.name ) || ( typeof quelle === 'string' ? quelle.split( '/' ).pop().split( '?' )[ 0 ] : 'bild' );
		n = n.replace( /\.[a-z0-9]+$/i, '' ).replace( /[^a-z0-9_-]+/gi, '-' ).replace( /^-+|-+$/g, '' ) || 'bild';
		return n.slice( 0, 60 ) + '-zugeschnitten.' + endung;
	}

	/* ---------- Dialog ---------- */
	function bearbeiten( quelle, key, opt ) {
		opt = opt || {};
		var F = format( key );
		stilLaden();
		if ( quelle && quelle.size > 40 * MB ) {
			return Promise.reject( new Error( 'Das Bild ist größer als 40 MB. Bitte vorher verkleinern.' ) );
		}
		return bildLaden( quelle ).then( function ( g ) {
			return new Promise( function ( fertig ) {
				dialog( g, F, quelle, opt, function ( ergebnis ) {
					g.freigeben();
					fertig( ergebnis );
				} );
			} );
		} );
	}

	function dialog( g, F, quelle, opt, ende ) {
		var vorher = document.activeElement;
		var drehung = 0; // 0, 90, 180, 270
		var quell; // gedrehtes Bild als Canvas
		var Q = { w: 0, h: 0 }; // Größe des (gedrehten) Bildes
		var sk = 1; // Anzeige-Maßstab
		var R; // Ausschnitt in Bild-Pixeln {x,y,w,h}
		var verh = F.frei ? 0 : F.breite / F.hoehe;

		var hinter = el( 'div', { class: 'ldm-bild-hinter' } );
		var box = el( 'div', { class: 'ldm-bild-dialog', role: 'dialog', 'aria-modal': 'true', 'aria-labelledby': 'ldm-bild-titel' } );
		var titel = el( 'h2', { id: 'ldm-bild-titel', text: ( opt.titel || 'Bild zuschneiden' ) + ' – ' + F.label } );
		var ziel = el( 'p', { class: 'ldm-bild-ziel', text: F.frei ? 'Höchstens ' + F.breite + ' × ' + F.hoehe + ' px, Seitenverhältnis frei.' : 'Ergebnis: ' + F.breite + ' × ' + F.hoehe + ' px (' + F.verhaeltnis + ').' } );
		var buehne = el( 'div', { class: 'ldm-bild-buehne' } );
		var canvas = el( 'canvas', { class: 'ldm-bild-canvas', 'aria-hidden': 'true' } );
		var rahmen = el( 'div', { class: 'ldm-bild-rahmen', tabindex: '0', role: 'group', 'aria-label': 'Ausschnitt. Pfeiltasten verschieben, Umschalt + Pfeiltasten ändern die Größe.' } );
		[ 'nw', 'ne', 'sw', 'se' ].forEach( function ( e ) {
			rahmen.appendChild( el( 'span', { class: 'ldm-bild-ecke ldm-bild-ecke-' + e, 'data-ecke': e } ) );
		} );
		buehne.appendChild( canvas );
		buehne.appendChild( rahmen );
		var regler = el( 'input', { type: 'range', min: '10', max: '100', value: '100', class: 'ldm-bild-regler', 'aria-label': 'Größe des Ausschnitts' } );
		var info = el( 'p', { class: 'ldm-bild-info', 'aria-live': 'polite' } );
		var knopfDrehen = el( 'button', { type: 'button', class: 'ldm-bild-knopf', text: '↻ Drehen' } );
		var knopfGanz = el( 'button', { type: 'button', class: 'ldm-bild-knopf', text: F.frei ? 'Ganzes Bild' : 'Größtmöglich' } );
		var knopfAb = el( 'button', { type: 'button', class: 'ldm-bild-knopf', text: 'Abbrechen' } );
		var knopfOk = el( 'button', { type: 'button', class: 'ldm-bild-knopf ist-haupt', text: 'Übernehmen' } );
		var werkzeuge = el( 'div', { class: 'ldm-bild-werkzeuge' }, [ el( 'label', { class: 'ldm-bild-groesse' }, [ 'Größe ', regler ] ), knopfDrehen, knopfGanz ] );
		var fuss = el( 'div', { class: 'ldm-bild-fuss' }, [ info, el( 'div', { class: 'ldm-bild-aktionen' }, [ knopfAb, knopfOk ] ) ] );
		box.appendChild( titel );
		box.appendChild( ziel );
		box.appendChild( buehne );
		box.appendChild( werkzeuge );
		box.appendChild( fuss );
		hinter.appendChild( box );
		document.body.appendChild( hinter );
		document.documentElement.classList.add( 'ldm-bild-offen' );

		function gedreht() {
			var w = g.img.naturalWidth;
			var h = g.img.naturalHeight;
			var c = document.createElement( 'canvas' );
			var quer = drehung % 180 !== 0;
			c.width = quer ? h : w;
			c.height = quer ? w : h;
			var x = c.getContext( '2d' );
			x.translate( c.width / 2, c.height / 2 );
			x.rotate( drehung * Math.PI / 180 );
			x.drawImage( g.img, -w / 2, -h / 2 );
			return c;
		}

		function maxRahmen() {
			if ( ! verh ) return { x: 0, y: 0, w: Q.w, h: Q.h };
			var w = Q.w;
			var h = w / verh;
			if ( h > Q.h ) {
				h = Q.h;
				w = h * verh;
			}
			return { x: ( Q.w - w ) / 2, y: ( Q.h - h ) / 2, w: w, h: h };
		}

		function vorbereiten() {
			quell = gedreht();
			Q.w = quell.width;
			Q.h = quell.height;
			var maxW = Math.min( buehne.clientWidth || 720, 900 );
			var maxH = Math.min( window.innerHeight * 0.55, 560 );
			sk = Math.min( maxW / Q.w, maxH / Q.h, 1 );
			canvas.width = Math.round( Q.w * sk );
			canvas.height = Math.round( Q.h * sk );
			canvas.getContext( '2d' ).drawImage( quell, 0, 0, canvas.width, canvas.height );
			buehne.style.width = canvas.width + 'px';
			buehne.style.height = canvas.height + 'px';
			R = maxRahmen();
			zeichnen();
		}

		function begrenzen() {
			var minW = Math.min( 40 / sk, Q.w );
			if ( R.w < minW ) {
				R.w = minW;
				if ( verh ) R.h = R.w / verh;
			}
			if ( verh ) {
				if ( R.w > Q.w ) { R.w = Q.w; R.h = R.w / verh; }
				if ( R.h > Q.h ) { R.h = Q.h; R.w = R.h * verh; }
			} else {
				R.w = Math.min( R.w, Q.w );
				R.h = Math.max( Math.min( R.h, Q.h ), Math.min( 40 / sk, Q.h ) );
			}
			R.x = Math.max( 0, Math.min( R.x, Q.w - R.w ) );
			R.y = Math.max( 0, Math.min( R.y, Q.h - R.h ) );
		}

		function ausgabeGroesse() {
			var w = R.w;
			var h = R.h;
			var f = Math.min( 1, F.breite / w, F.hoehe / h );
			if ( verh ) {
				// feste Größe; nur wenn der Ausschnitt kleiner ist, bleibt er so (kein Hochskalieren)
				if ( w >= F.breite ) return { w: F.breite, h: F.hoehe, klein: false };
				return { w: Math.round( w ), h: Math.round( w / verh ), klein: w < F.min_breite };
			}
			return { w: Math.round( w * f ), h: Math.round( h * f ), klein: false };
		}

		function zeichnen() {
			begrenzen();
			rahmen.style.left = R.x * sk + 'px';
			rahmen.style.top = R.y * sk + 'px';
			rahmen.style.width = R.w * sk + 'px';
			rahmen.style.height = R.h * sk + 'px';
			var m = maxRahmen();
			regler.value = String( Math.round( Math.max( 10, Math.min( 100, ( R.w / m.w ) * 100 ) ) ) );
			var a = ausgabeGroesse();
			info.textContent = 'Ausschnitt ' + Math.round( R.w ) + ' × ' + Math.round( R.h ) + ' px → Ergebnis ' + a.w + ' × ' + a.h + ' px' +
				( a.klein ? ' – Achtung: kleiner als empfohlen (mind. ' + F.min_breite + ' px breit), das Bild kann unscharf wirken.' : '' );
			info.classList.toggle( 'ist-warnung', a.klein );
		}

		/* Ziehen und Größe ändern (Maus, Finger, Stift) */
		var zug = null;
		rahmen.addEventListener( 'pointerdown', function ( e ) {
			e.preventDefault();
			rahmen.focus();
			var ecke = e.target.getAttribute( 'data-ecke' );
			zug = { ecke: ecke, x: e.clientX, y: e.clientY, R: { x: R.x, y: R.y, w: R.w, h: R.h } };
			try { rahmen.setPointerCapture( e.pointerId ); } catch ( err ) {}
		} );
		rahmen.addEventListener( 'pointermove', function ( e ) {
			if ( ! zug ) return;
			var dx = ( e.clientX - zug.x ) / sk;
			var dy = ( e.clientY - zug.y ) / sk;
			var a = zug.R;
			if ( ! zug.ecke ) {
				R.x = a.x + dx;
				R.y = a.y + dy;
			} else {
				var links = zug.ecke.indexOf( 'w' ) > -1;
				var oben = zug.ecke.indexOf( 'n' ) > -1;
				var w = a.w + ( links ? -dx : dx );
				var h = a.h + ( oben ? -dy : dy );
				if ( verh ) {
					w = Math.max( w, h * verh );
					h = w / verh;
				}
				w = Math.max( 20 / sk, w );
				h = Math.max( 20 / sk, h );
				// gegenüberliegende Ecke bleibt fest
				var fx = links ? a.x + a.w : a.x;
				var fy = oben ? a.y + a.h : a.y;
				var maxW = links ? fx : Q.w - fx;
				var maxH = oben ? fy : Q.h - fy;
				if ( w > maxW ) { w = maxW; if ( verh ) h = w / verh; }
				if ( h > maxH ) { h = maxH; if ( verh ) w = h * verh; }
				R.w = w;
				R.h = h;
				R.x = links ? fx - w : fx;
				R.y = oben ? fy - h : fy;
			}
			zeichnen();
		} );
		function zugEnde() { zug = null; }
		rahmen.addEventListener( 'pointerup', zugEnde );
		rahmen.addEventListener( 'pointercancel', zugEnde );

		/* Tastatur */
		rahmen.addEventListener( 'keydown', function ( e ) {
			if ( ! R ) return;
			var schritt = ( e.altKey ? 1 : 10 ) / sk;
			var d = { ArrowLeft: [ -1, 0 ], ArrowRight: [ 1, 0 ], ArrowUp: [ 0, -1 ], ArrowDown: [ 0, 1 ] }[ e.key ];
			if ( ! d ) return;
			e.preventDefault();
			if ( e.shiftKey ) {
				var cx = R.x + R.w / 2;
				var cy = R.y + R.h / 2;
				var neu = R.w + ( d[ 0 ] || -d[ 1 ] ) * schritt * 2;
				R.w = neu;
				R.h = verh ? neu / verh : R.h + ( d[ 1 ] ? -d[ 1 ] * schritt * 2 : 0 );
				R.x = cx - R.w / 2;
				R.y = cy - R.h / 2;
			} else {
				R.x += d[ 0 ] * schritt;
				R.y += d[ 1 ] * schritt;
			}
			zeichnen();
		} );

		regler.addEventListener( 'input', function () {
			if ( ! R ) return;
			var m = maxRahmen();
			var cx = R.x + R.w / 2;
			var cy = R.y + R.h / 2;
			var f = +regler.value / 100;
			R.w = m.w * f;
			R.h = verh ? R.w / verh : m.h * f;
			R.x = cx - R.w / 2;
			R.y = cy - R.h / 2;
			zeichnen();
		} );
		knopfDrehen.addEventListener( 'click', function () {
			drehung = ( drehung + 90 ) % 360;
			vorbereiten();
		} );
		knopfGanz.addEventListener( 'click', function () {
			R = maxRahmen();
			zeichnen();
		} );

		function schliessen( ergebnis ) {
			document.removeEventListener( 'keydown', tasten, true );
			window.removeEventListener( 'resize', neuGroesse );
			hinter.remove();
			document.documentElement.classList.remove( 'ldm-bild-offen' );
			if ( vorher && vorher.focus ) vorher.focus();
			ende( ergebnis );
		}
		function tasten( e ) {
			if ( e.key === 'Escape' ) {
				e.preventDefault();
				schliessen( null );
			} else if ( e.key === 'Tab' ) {
				var f = box.querySelectorAll( 'button, input, [tabindex="0"]' );
				var erst = f[ 0 ];
				var letzt = f[ f.length - 1 ];
				if ( e.shiftKey && document.activeElement === erst ) { e.preventDefault(); letzt.focus(); }
				else if ( ! e.shiftKey && document.activeElement === letzt ) { e.preventDefault(); erst.focus(); }
			}
		}
		document.addEventListener( 'keydown', tasten, true );
		var neuGroesseT = null;
		function neuGroesse() {
			clearTimeout( neuGroesseT );
			neuGroesseT = setTimeout( function () {
				if ( ! R ) return;
				var alt = { x: R.x, y: R.y, w: R.w, h: R.h };
				vorbereiten();
				R = alt;
				zeichnen();
			}, 150 );
		}
		window.addEventListener( 'resize', neuGroesse );
		knopfAb.addEventListener( 'click', function () { schliessen( null ); } );
		hinter.addEventListener( 'mousedown', function ( e ) { if ( e.target === hinter ) schliessen( null ); } );

		knopfOk.addEventListener( 'click', function () {
			var a = ausgabeGroesse();
			var c = document.createElement( 'canvas' );
			c.width = a.w;
			c.height = a.h;
			var x = c.getContext( '2d' );
			var png = F.ausgabe === 'auto' && quelle && ( /png$/i.test( quelle.type || '' ) || /\.png(\?|$)/i.test( typeof quelle === 'string' ? quelle : quelle.name || '' ) );
			if ( ! png ) {
				x.fillStyle = '#ffffff';
				x.fillRect( 0, 0, a.w, a.h );
			}
			x.imageSmoothingQuality = 'high';
			// in zwei Schritten verkleinern, wenn das Bild viel größer ist (schärfer)
			var src = quell;
			var sx = R.x;
			var sy = R.y;
			var sw = R.w;
			var sh = R.h;
			if ( sw > a.w * 2.5 ) {
				var z = document.createElement( 'canvas' );
				z.width = Math.round( a.w * 2 );
				z.height = Math.round( a.h * 2 );
				var zx = z.getContext( '2d' );
				zx.imageSmoothingQuality = 'high';
				zx.drawImage( quell, sx, sy, sw, sh, 0, 0, z.width, z.height );
				src = z;
				sx = 0;
				sy = 0;
				sw = z.width;
				sh = z.height;
			}
			x.drawImage( src, sx, sy, sw, sh, 0, 0, a.w, a.h );
			knopfOk.disabled = true;
			knopfOk.textContent = 'Wird erstellt …';
			c.toBlob( function ( blob ) {
				if ( ! blob ) {
					knopfOk.disabled = false;
					knopfOk.textContent = 'Übernehmen';
					info.textContent = 'Das Bild konnte nicht erstellt werden.';
					return;
				}
				var endung = png ? 'png' : 'jpg';
				var datei;
				try {
					datei = new File( [ blob ], dateiname( quelle, endung ), { type: blob.type } );
				} catch ( err ) {
					datei = blob;
					datei.name = dateiname( quelle, endung );
				}
				schliessen( { blob: datei, datei: datei.name, breite: a.w, hoehe: a.h, ausschnitt: { x: Math.round( R.x ), y: Math.round( R.y ), w: Math.round( R.w ), h: Math.round( R.h ), drehung: drehung } } );
			}, png ? 'image/png' : 'image/jpeg', 0.86 );
		} );

		requestAnimationFrame( function () {
			vorbereiten();
			rahmen.focus();
		} );
	}

	/* ---------- WordPress-Mediathek: wählen oder hochladen → zuschneiden → als neues Bild speichern ---------- */
	function ausMediathek( key, opt ) {
		opt = opt || {};
		var F = format( key );
		return new Promise( function ( fertig, fehler ) {
			if ( ! window.wp || ! wp.media ) {
				fehler( new Error( 'Die Mediathek ist hier nicht verfügbar.' ) );
				return;
			}
			var rahmen = wp.media( { title: ( opt.titel || 'Bild wählen' ) + ' – ' + F.label, button: { text: 'Weiter zum Zuschneiden' }, library: { type: 'image' }, multiple: false } );
			var gewaehlt = false;
			rahmen.on( 'select', function () {
				gewaehlt = true;
				var a = rahmen.state().get( 'selection' ).first().toJSON();
				var passt = a.width && a.height && ( F.frei ? a.width <= F.breite && a.height <= F.hoehe : a.width === F.breite && a.height === F.hoehe );
				if ( passt ) { // hat schon genau das Format
					fertig( { id: a.id, url: a.sizes && a.sizes.medium ? a.sizes.medium.url : a.url } );
					return;
				}
				bearbeiten( a.url, key, opt ).then( function ( r ) {
					if ( ! r ) {
						fertig( null );
						return;
					}
					var fd = new FormData();
					fd.append( 'file', r.blob, r.datei );
					fd.append( 'title', ( a.title || 'Bild' ) + ' (' + F.label + ')' );
					if ( a.alt ) fd.append( 'alt_text', a.alt );
					if ( a.caption ) fd.append( 'caption', a.caption );
					return wp.apiFetch( { path: '/wp/v2/media', method: 'POST', body: fd } ).then( function ( m ) {
						fertig( { id: m.id, url: m.media_details && m.media_details.sizes && m.media_details.sizes.medium ? m.media_details.sizes.medium.source_url : m.source_url } );
					} );
				} ).catch( fehler );
			} );
			rahmen.on( 'close', function () {
				setTimeout( function () { if ( ! gewaehlt ) fertig( null ); }, 0 );
			} );
			rahmen.open();
		} );
	}

	window.LdmBild = {
		formate: FORMATE,
		format: format,
		hinweis: function ( key ) { return format( key ).hinweis || ''; },
		bearbeiten: bearbeiten,
		ausMediathek: ausMediathek
	};
}() );
