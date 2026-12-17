/**
 * Ledermair Sofortangebot – Formular auf der Website.
 *
 * Ohne Abhängigkeiten. Daten vom Server werden ausschließlich als Text (textContent)
 * eingesetzt, nie als HTML.
 */
( function () {
	'use strict';

	var cfg = window.lmqQuote || {};
	var t = cfg.i18n || {};
	var reduceMotion = window.matchMedia && window.matchMedia( '(prefers-reduced-motion: reduce)' ).matches;
	var uid = 0;

	/* ---------- Hilfen ---------- */

	function fmt( str ) {
		var args = arguments;
		var next = 0;
		return String( str || '' ).replace( /%(?:(\d+)\$)?([sd])/g, function ( m, pos ) {
			var idx = pos ? parseInt( pos, 10 ) : ++next;
			return undefined !== args[ idx ] ? String( args[ idx ] ) : '';
		} );
	}

	function el( tag, attrs, children ) {
		var node = document.createElement( tag );
		Object.keys( attrs || {} ).forEach( function ( key ) {
			var value = attrs[ key ];
			if ( null === value || undefined === value || false === value ) {
				return;
			}
			if ( 'text' === key ) {
				node.textContent = value;
			} else if ( 'class' === key ) {
				node.className = value;
			} else if ( 0 === key.indexOf( 'on' ) && 'function' === typeof value ) {
				node.addEventListener( key.slice( 2 ), value );
			} else {
				node.setAttribute( key, true === value ? '' : String( value ) );
			}
		} );
		( children || [] ).forEach( function ( child ) {
			if ( null === child || undefined === child ) {
				return;
			}
			node.appendChild( 'string' === typeof child ? document.createTextNode( child ) : child );
		} );
		return node;
	}

	function apiUrl( path, query ) {
		var base = cfg.api || '/wp-json/ledermair/v1/';
		var sep = -1 === base.indexOf( '?' ) ? '?' : '&';
		return base + path + ( query ? sep + query : '' );
	}

	function addDays( ymd, days ) {
		var p = ymd.split( '-' );
		var d = new Date( Date.UTC( +p[ 0 ], +p[ 1 ] - 1, +p[ 2 ] + days ) );
		return d.toISOString().slice( 0, 10 );
	}

	function shortDate( ymd ) {
		var p = ymd.split( '-' );
		return p[ 2 ] + '.' + p[ 1 ] + '.';
	}

	function safeUrl( url ) {
		return 'string' === typeof url && /^https?:\/\//i.test( url ) ? url : null;
	}

	function longDate( ymd ) {
		var p = String( ymd || '' ).split( '-' );
		if ( 3 !== p.length ) {
			return '';
		}
		try {
			return new Date( Date.UTC( +p[ 0 ], +p[ 1 ] - 1, +p[ 2 ] ) ).toLocaleDateString( document.documentElement.lang || 'de-AT', {
				weekday: 'short',
				day: '2-digit',
				month: '2-digit',
				year: 'numeric',
				timeZone: 'UTC'
			} );
		} catch ( e ) {
			return p[ 2 ] + '.' + p[ 1 ] + '.' + p[ 0 ];
		}
	}

	/* ---------- Karte (ohne fremde Bibliothek) ---------- */

	function decodePolyline( str ) {
		var points = [];
		var index = 0;
		var lat = 0;
		var lng = 0;
		while ( index < str.length ) {
			var values = [ 0, 0 ];
			for ( var k = 0; k < 2; k++ ) {
				var result = 0;
				var shift = 0;
				var b;
				do {
					b = str.charCodeAt( index++ ) - 63;
					result |= ( b & 0x1f ) << shift;
					shift += 5;
				} while ( b >= 0x20 );
				values[ k ] = result & 1 ? ~( result >> 1 ) : result >> 1;
			}
			lat += values[ 0 ];
			lng += values[ 1 ];
			points.push( [ lat / 1e5, lng / 1e5 ] );
		}
		return points;
	}

	// Web-Mercator: Breite/Länge → Pixel auf der Weltkarte bei Zoomstufe z.
	function project( lat, lng, z ) {
		var size = 256 * Math.pow( 2, z );
		var s = Math.sin( Math.max( -85, Math.min( 85, lat ) ) * Math.PI / 180 );
		return [ ( lng + 180 ) / 360 * size, ( 0.5 - Math.log( ( 1 + s ) / ( 1 - s ) ) / ( 4 * Math.PI ) ) * size ];
	}

	function svgEl( tag, attrs ) {
		var node = document.createElementNS( 'http://www.w3.org/2000/svg', tag );
		Object.keys( attrs ).forEach( function ( key ) {
			node.setAttribute( key, String( attrs[ key ] ) );
		} );
		return node;
	}

	function renderMap( box, route ) {
		var points = route.polyline ? decodePolyline( route.polyline ) : [];
		var markers = route.markers || [];
		var all = points.concat( markers.map( function ( m ) {
			return [ m.lat, m.lng ];
		} ) );
		var width = box.clientWidth;
		var height = box.clientHeight;
		if ( ! all.length || ! width || ! height ) {
			return;
		}

		// Größte Zoomstufe, bei der die ganze Route hineinpasst.
		var pad = 30;
		var z;
		var minX;
		var minY;
		var maxX;
		var maxY;
		for ( z = 15; z >= 3; z-- ) {
			minX = minY = Infinity;
			maxX = maxY = -Infinity;
			all.forEach( function ( p ) {
				var q = project( p[ 0 ], p[ 1 ], z );
				minX = Math.min( minX, q[ 0 ] );
				maxX = Math.max( maxX, q[ 0 ] );
				minY = Math.min( minY, q[ 1 ] );
				maxY = Math.max( maxY, q[ 1 ] );
			} );
			if ( maxX - minX <= width - 2 * pad && maxY - minY <= height - 2 * pad ) {
				break;
			}
		}
		z = Math.max( 3, z );
		var left = ( minX + maxX ) / 2 - width / 2;
		var top = ( minY + maxY ) / 2 - height / 2;
		var n = Math.pow( 2, z );

		var tiles = el( 'div', { class: 'lmq-map-tiles', 'aria-hidden': 'true' } );
		for ( var tx = Math.floor( left / 256 ); tx <= Math.floor( ( left + width ) / 256 ); tx++ ) {
			for ( var ty = Math.floor( top / 256 ); ty <= Math.floor( ( top + height ) / 256 ); ty++ ) {
				if ( ty < 0 || ty >= n ) {
					continue;
				}
				var img = el( 'img', {
					src: apiUrl( 'tile/' + z + '/' + ( ( ( tx % n ) + n ) % n ) + '/' + ty ),
					alt: '',
					width: 256,
					height: 256,
					draggable: 'false'
				} );
				img.style.left = Math.round( tx * 256 - left ) + 'px';
				img.style.top = Math.round( ty * 256 - top ) + 'px';
				tiles.appendChild( img );
			}
		}

		var svg = svgEl( 'svg', { width: width, height: height, viewBox: '0 0 ' + width + ' ' + height, class: 'lmq-map-overlay', 'aria-hidden': 'true' } );
		if ( points.length > 1 ) {
			var d = points.map( function ( p, i ) {
				var q = project( p[ 0 ], p[ 1 ], z );
				return ( i ? 'L' : 'M' ) + ( q[ 0 ] - left ).toFixed( 1 ) + ' ' + ( q[ 1 ] - top ).toFixed( 1 );
			} ).join( '' );
			svg.appendChild( svgEl( 'path', { d: d, class: 'lmq-map-casing' } ) );
			svg.appendChild( svgEl( 'path', { d: d, class: 'lmq-map-line' } ) );
		}
		var stopNo = 0;
		markers.forEach( function ( m ) {
			var q = project( m.lat, m.lng, z );
			var label = 'start' === m.type ? 'A' : 'destination' === m.type ? 'B' : String( ++stopNo );
			var g = svgEl( 'g', { class: 'lmq-map-marker is-' + m.type, transform: 'translate(' + ( q[ 0 ] - left ).toFixed( 1 ) + ' ' + ( q[ 1 ] - top ).toFixed( 1 ) + ')' } );
			g.appendChild( svgEl( 'circle', { r: 11 } ) );
			var text = svgEl( 'text', { 'text-anchor': 'middle', dy: '0.35em' } );
			text.textContent = label;
			g.appendChild( text );
			svg.appendChild( g );
		} );

		box.textContent = '';
		box.setAttribute( 'role', 'img' );
		box.setAttribute( 'aria-label', t.mapLabel + ': ' + markers.map( function ( m ) {
			return m.label;
		} ).join( ' → ' ) );
		box.appendChild( tiles );
		box.appendChild( svg );
		box.appendChild(
			el( 'div', { class: 'lmq-map-attr' }, [
				el( 'a', { href: 'https://www.openstreetmap.org/copyright', target: '_blank', rel: 'noopener', text: route.attribution || '© OpenStreetMap' } )
			] )
		);
	}

	/* ---------- Ortsvorschläge (ARIA-Combobox) ---------- */

	function autocomplete( input ) {
		if ( input.dataset.lmqReady ) {
			return;
		}
		input.dataset.lmqReady = '1';
		var list = input.parentNode.querySelector( '.lmq-suggestions' );
		if ( ! list.id ) {
			list.id = 'lmq-list-' + ( ++uid );
		}
		input.setAttribute( 'aria-controls', list.id );

		var items = [];
		var active = -1;
		var timer = null;
		var controller = null;

		function close() {
			list.hidden = true;
			list.textContent = '';
			input.setAttribute( 'aria-expanded', 'false' );
			input.removeAttribute( 'aria-activedescendant' );
			active = -1;
		}

		function highlight( index ) {
			var options = list.querySelectorAll( '[role="option"]' );
			options.forEach( function ( o, i ) {
				o.setAttribute( 'aria-selected', i === index ? 'true' : 'false' );
			} );
			active = index;
			if ( options[ index ] ) {
				input.setAttribute( 'aria-activedescendant', options[ index ].id );
				options[ index ].scrollIntoView( { block: 'nearest' } );
			}
		}

		function choose( item ) {
			input.value = item.label;
			input.dataset.lat = item.lat;
			input.dataset.lng = item.lng;
			clearError( input );
			close();
		}

		function render( found ) {
			items = found;
			list.textContent = '';
			if ( ! found.length ) {
				list.appendChild( el( 'li', { class: 'lmq-suggestion-empty', text: t.noSuggestions } ) );
			}
			found.forEach( function ( item, i ) {
				list.appendChild(
					el( 'li', {
						id: list.id + '-' + i,
						role: 'option',
						'aria-selected': 'false',
						class: 'lmq-suggestion',
						text: item.label,
						onmousedown: function ( e ) {
							e.preventDefault(); // Fokus bleibt im Feld.
							choose( item );
						}
					} )
				);
			} );
			list.hidden = false;
			input.setAttribute( 'aria-expanded', 'true' );
			active = -1;
		}

		function load( query ) {
			if ( controller ) {
				controller.abort();
			}
			controller = 'AbortController' in window ? new AbortController() : null;
			fetch( apiUrl( 'geocode', 'q=' + encodeURIComponent( query ) ), {
				credentials: 'same-origin',
				signal: controller ? controller.signal : undefined
			} )
				.then( function ( r ) {
					return r.json();
				} )
				.then( function ( data ) {
					if ( input.value.trim() === query && document.activeElement === input ) {
						render( ( data && data.items ) || [] );
					}
				} )
				.catch( function () {} );
		}

		input.addEventListener( 'input', function () {
			delete input.dataset.lat;
			delete input.dataset.lng;
			clearError( input );
			clearTimeout( timer );
			var query = input.value.trim();
			if ( query.length < 3 ) {
				close();
				return;
			}
			timer = setTimeout( function () {
				load( query );
			}, 250 );
		} );

		input.addEventListener( 'keydown', function ( e ) {
			if ( list.hidden || ! items.length ) {
				return;
			}
			if ( 'ArrowDown' === e.key ) {
				e.preventDefault();
				highlight( Math.min( items.length - 1, active + 1 ) );
			} else if ( 'ArrowUp' === e.key ) {
				e.preventDefault();
				highlight( Math.max( 0, active - 1 ) );
			} else if ( 'Enter' === e.key && active >= 0 ) {
				e.preventDefault();
				choose( items[ active ] );
			} else if ( 'Escape' === e.key ) {
				close();
			}
		} );

		input.addEventListener( 'blur', function () {
			setTimeout( close, 150 );
		} );
	}

	/* ---------- Fehleranzeige ---------- */

	function errorNode( input ) {
		var field = input.closest( '.lmq-field' );
		return field ? field.querySelector( '.lmq-error' ) : null;
	}

	function setError( input, text ) {
		var node = errorNode( input );
		input.setAttribute( 'aria-invalid', 'true' );
		if ( node ) {
			node.textContent = text;
			node.hidden = false;
		}
	}

	function clearError( input ) {
		var node = errorNode( input );
		input.removeAttribute( 'aria-invalid' );
		if ( node ) {
			node.hidden = true;
			node.textContent = '';
		}
	}

	/* ---------- Formular ---------- */

	function init( root ) {
		var form = root.querySelector( '.lmq-form' );
		var result = root.querySelector( '[data-lmq-result]' );
		var message = root.querySelector( '[data-lmq-message]' );
		var submit = root.querySelector( '[data-lmq-submit]' );
		var stopsBox = root.querySelector( '[data-lmq-stops]' );
		var stopTemplate = root.querySelector( '[data-lmq-stop-template]' );
		var stopLists = {
			out: root.querySelector( '[data-lmq-stops-list="out"]' ),
			back: root.querySelector( '[data-lmq-stops-list="back"]' )
		};
		var addStops = root.querySelectorAll( '[data-lmq-add-stop]' );
		var inquiry = root.querySelector( '[data-lmq-inquiry]' );
		var inquiryForm = root.querySelector( '[data-lmq-inquiry-form]' );
		var state = { chosen: '', token: '', sent: false };

		function field( name ) {
			return form.querySelector( '[name="' + name + '"]' );
		}

		function isMulti() {
			var checked = form.querySelector( 'input[name="trip_type"]:checked' );
			return checked && 'multi' === checked.value;
		}

		function showMessage( text ) {
			message.textContent = text || '';
			message.hidden = ! text;
		}

		form.querySelectorAll( '[data-lmq-place]' ).forEach( autocomplete );

		// Tagesfahrt / mehrtägig.
		function toggleMulti() {
			var multi = isMulti();
			root.querySelectorAll( '[data-lmq-multi]' ).forEach( function ( node ) {
				node.hidden = ! multi;
			} );
			var out = field( 'out_date' );
			var back = field( 'back_date' );
			if ( multi && out.value && ( ! back.value || back.value <= out.value ) ) {
				back.value = addDays( out.value, 1 );
			}
			if ( out.value ) {
				back.min = out.value;
			}
		}
		form.querySelectorAll( 'input[name="trip_type"]' ).forEach( function ( r ) {
			r.addEventListener( 'change', toggleMulti );
		} );
		field( 'out_date' ).addEventListener( 'change', toggleMulti );

		// Zwischenstopps.
		// Ab 1.3.0: Route als Liste wie bei Google Maps – Zwischenziele per Ziehen oder Pfeiltasten verschiebbar.
		function allStops() {
			return Array.prototype.slice.call( stopsBox.querySelectorAll( '[data-lmq-stop]' ) );
		}

		function updateAddStop() {
			var full = allStops().length >= ( cfg.maxStops || 8 );
			addStops.forEach( function ( b ) {
				b.hidden = full;
			} );
		}

		// Richtung aus der Liste übernehmen und Buchstaben A, B, C … in Fahrtreihenfolge vergeben.
		function refreshRoute() {
			[ 'out', 'back' ].forEach( function ( dir ) {
				stopLists[ dir ].querySelectorAll( '[data-lmq-stop]' ).forEach( function ( row ) {
					row.querySelector( '[name="stop_direction"]' ).value = dir;
				} );
			} );
			stopsBox.querySelectorAll( '.lmq-route-point' ).forEach( function ( point, i ) {
				point.setAttribute( 'data-badge', String.fromCharCode( 65 + i ) );
			} );
		}

		addStops.forEach( function ( b ) {
			b.addEventListener( 'click', function () {
				addStopRow( b.getAttribute( 'data-lmq-add-stop' ) ).querySelector( '[name="stop_type"]' ).focus();
			} );
		} );

		function listOf( row ) {
			return row.parentNode === stopLists.back ? 'back' : 'out';
		}

		function announce( text ) {
			var live = root.querySelector( '[data-lmq-live]' );
			if ( ! live ) {
				live = el( 'p', { class: 'lmq-sr-only', 'aria-live': 'polite', 'data-lmq-live': '' } );
				root.appendChild( live );
			}
			live.textContent = text;
		}

		// Tastatur: Pfeil hoch/runter verschiebt, auch zwischen Hin- und Rückfahrt.
		function moveByKey( row, up ) {
			var dir = listOf( row );
			if ( up ) {
				if ( row.previousElementSibling ) {
					row.parentNode.insertBefore( row, row.previousElementSibling );
				} else if ( 'back' === dir ) {
					stopLists.out.appendChild( row );
				} else {
					return;
				}
			} else if ( row.nextElementSibling ) {
				row.parentNode.insertBefore( row.nextElementSibling, row );
			} else if ( 'out' === dir ) {
				stopLists.back.insertBefore( row, stopLists.back.firstChild );
			} else {
				return;
			}
			refreshRoute();
			row.querySelector( '[data-lmq-drag]' ).focus();
			var list = allStops();
			announce( fmt( t.stopMoved, list.indexOf( row ) + 1, list.length ) );
		}

		// Ziehen mit Maus, Finger oder Stift (Pointer Events).
		function dropTarget( y ) {
			var best = null;
			var bestDist = Infinity;
			[ 'out', 'back' ].forEach( function ( dir ) {
				var r = stopLists[ dir ].getBoundingClientRect();
				var dist = y < r.top ? r.top - y : ( y > r.bottom ? y - r.bottom : 0 );
				if ( dist < bestDist ) {
					bestDist = dist;
					best = stopLists[ dir ];
				}
			} );
			return best;
		}

		function startDrag( row, e ) {
			e.preventDefault();
			// Auf document lauschen: beim Umhängen der Zeile im DOM geht ein Pointer-Capture verloren.
			var id = e.pointerId;
			row.classList.add( 'is-dragging' );
			stopsBox.classList.add( 'is-sorting' );

			function move( ev ) {
				if ( ev.pointerId !== id ) {
					return;
				}
				var y = ev.clientY;
				var list = dropTarget( y );
				var before = null;
				Array.prototype.some.call( list.querySelectorAll( '[data-lmq-stop]' ), function ( other ) {
					if ( other === row ) {
						return false;
					}
					var r = other.getBoundingClientRect();
					if ( y < r.top + r.height / 2 ) {
						before = other;
						return true;
					}
					return false;
				} );
				if ( list !== row.parentNode || before !== row.nextElementSibling ) {
					list.insertBefore( row, before );
					refreshRoute();
				}
			}
			function end() {
				row.classList.remove( 'is-dragging' );
				stopsBox.classList.remove( 'is-sorting' );
				document.removeEventListener( 'pointermove', move );
				document.removeEventListener( 'pointerup', end );
				document.removeEventListener( 'pointercancel', end );
				refreshRoute();
			}
			document.addEventListener( 'pointermove', move );
			document.addEventListener( 'pointerup', end );
			document.addEventListener( 'pointercancel', end );
		}

		function addStopRow( dir ) {
			dir = 'back' === dir ? 'back' : 'out';
			var row = stopTemplate.content.firstElementChild.cloneNode( true );
			row.querySelectorAll( '[data-lmq-for]' ).forEach( function ( label ) {
				var input = label.parentNode.querySelector( 'input' );
				var id = 'lmq-stop-' + ( ++uid );
				input.id = id;
				label.setAttribute( 'for', id );
			} );
			var type = row.querySelector( '[name="stop_type"]' );
			type.addEventListener( 'change', function () {
				row.querySelector( '[data-lmq-sight]' ).hidden = 'sight' !== type.value;
			} );
			row.querySelector( '[data-lmq-remove-stop]' ).addEventListener( 'click', function () {
				var d = listOf( row );
				row.remove();
				updateAddStop();
				refreshRoute();
				root.querySelector( '[data-lmq-add-stop="' + d + '"]' ).focus();
			} );
			var handle = row.querySelector( '[data-lmq-drag]' );
			handle.addEventListener( 'pointerdown', function ( e ) {
				if ( e.button > 0 ) {
					return;
				}
				startDrag( row, e );
			} );
			handle.addEventListener( 'keydown', function ( e ) {
				if ( 'ArrowUp' === e.key || 'ArrowDown' === e.key ) {
					e.preventDefault();
					moveByKey( row, 'ArrowUp' === e.key );
				}
			} );
			stopLists[ dir ].appendChild( row );
			autocomplete( row.querySelector( '[data-lmq-place]' ) );
			updateAddStop();
			refreshRoute();
			return row;
		}

		function place( input ) {
			var label = input.value.trim();
			if ( ! label ) {
				return null;
			}
			if ( input.dataset.lat && input.dataset.lng ) {
				return { label: label, lat: parseFloat( input.dataset.lat ), lng: parseFloat( input.dataset.lng ) };
			}
			return { label: label };
		}

		function collect() {
			var multi = isMulti();
			return {
				start: place( field( 'start' ) ),
				destination: place( field( 'destination' ) ),
				stops: Array.prototype.map.call( stopsBox.querySelectorAll( '[data-lmq-stop]' ), function ( row ) {
					var type = row.querySelector( '[name="stop_type"]' ).value;
					return {
						type: type,
						direction: row.querySelector( '[name="stop_direction"]' ).value,
						minutes: 'sight' === type ? parseInt( row.querySelector( '[name="stop_minutes"]' ).value || '0', 10 ) : null,
						place: place( row.querySelector( '[name="stop_place"]' ) )
					};
				} ),
				out_date: field( 'out_date' ).value,
				out_time: field( 'out_time' ).value || '07:00',
				back_date: multi ? field( 'back_date' ).value : '',
				back_time: field( 'back_time' ).value || '18:00',
				persons: parseInt( field( 'persons' ).value || '0', 10 ),
				wishes: Array.prototype.map.call( form.querySelectorAll( 'input[name="wishes"]:checked' ), function ( c ) {
					return c.value;
				} ),
				bus_needed_on_site: multi ? field( 'bus_needed_on_site' ).checked : true,
				chosen_class: state.chosen,
				flexible: field( 'flexible' ).checked
			};
		}

		function clearAllErrors() {
			form.querySelectorAll( '[aria-invalid]' ).forEach( clearError );
			showMessage( '' );
		}

		// Schnelle Prüfung im Browser (die eigentliche Prüfung macht der Server).
		function checkRequired() {
			var first = null;
			[ 'start', 'destination', 'out_date', 'persons' ].forEach( function ( name ) {
				var input = field( name );
				if ( ! input.value.trim() || ( 'persons' === name && parseInt( input.value, 10 ) < 1 ) ) {
					setError( input, t.required );
					first = first || input;
				}
			} );
			if ( first ) {
				first.focus();
			}
			return ! first;
		}

		function showServerErrors( errors ) {
			var first = null;
			Object.keys( errors || {} ).forEach( function ( key ) {
				var input = null;
				var m = key.match( /^stops\.(\d+)\.(\w+)$/ );
				if ( m ) {
					var row = stopsBox.querySelectorAll( '[data-lmq-stop]' )[ +m[ 1 ] ];
					input = row ? row.querySelector( 'minutes' === m[ 2 ] ? '[name="stop_minutes"]' : '[name="stop_place"]' ) : null;
				} else {
					input = field( key );
				}
				if ( input ) {
					setError( input, errors[ key ] );
					first = first || input;
				}
			} );
			if ( first ) {
				first.focus();
			}
		}

		function busy( on ) {
			submit.disabled = on;
			root.setAttribute( 'aria-busy', on ? 'true' : 'false' );
			submit.textContent = on ? t.calculating : ( result.hidden ? t.calculate : t.recalculate );
		}

		function send() {
			clearAllErrors();
			if ( ! checkRequired() ) {
				return;
			}
			busy( true );
			var status = 0;
			var payload = collect();
			fetch( apiUrl( 'quote' ), {
				method: 'POST',
				credentials: 'same-origin',
				headers: { 'Content-Type': 'application/json' },
				body: JSON.stringify( payload )
			} )
				.then( function ( r ) {
					status = r.status;
					return r.json();
				} )
				.then( function ( data ) {
					busy( false );
					if ( 200 === status ) {
						renderResult( data, payload );
					} else if ( 400 === status || 422 === status ) {
						showMessage( data.message );
						showServerErrors( data.errors );
					} else {
						showMessage( ( data && data.message ) || t.network );
					}
				} )
				.catch( function () {
					busy( false );
					showMessage( t.network );
				} );
		}

		form.addEventListener( 'submit', function ( e ) {
			e.preventDefault();
			send();
		} );

		/* ---------- Ergebnis ---------- */

		// Fahrplan (ab 1.3.0): Abfahrt, Zwischenziele und Ankunft mit Uhrzeiten.
		function renderTimetable( tt ) {
			if ( ! tt || ! tt.hin ) {
				return;
			}
			var card = el( 'div', { class: 'lmq-card lmq-card-timetable' } );
			card.appendChild( el( 'h3', { class: 'lmq-card-title', text: t.ttTitle } ) );
			[ [ tt.hin, t.ttOut ], [ tt.rueck, t.ttBack ] ].forEach( function ( part ) {
				var sec = part[ 0 ];
				if ( ! sec || ! sec.zeilen || ! sec.zeilen.length ) {
					return;
				}
				card.appendChild( el( 'h4', { class: 'lmq-tt-head', text: fmt( part[ 1 ], sec.datum ) } ) );
				var firstDay = sec.zeilen[ 0 ].tag;
				var timeCell = function ( value, row ) {
					var td = el( 'td', { class: 'lmq-tt-time', text: value || '' } );
					if ( value && row.tag && row.tag !== firstDay ) {
						td.appendChild( el( 'small', { text: ' (' + row.tag + ')' } ) );
					}
					return td;
				};
				var body = el( 'tbody' );
				sec.zeilen.forEach( function ( z ) {
					body.appendChild(
						el( 'tr', { class: 'lmq-tt-row lmq-tt-' + z.art }, [
							timeCell( z.an, z ),
							timeCell( z.ab, z ),
							el( 'td', { class: 'lmq-tt-place' }, [ el( 'span', { class: 'lmq-tt-dot', 'aria-hidden': 'true' } ), document.createTextNode( z.ort || '' ) ] ),
							el( 'td', { class: 'lmq-tt-note', text: z.hinweis || '' } )
						] )
					);
				} );
				card.appendChild(
					el( 'table', { class: 'lmq-tt' }, [
						el( 'thead', {}, [
							el( 'tr', {}, [
								el( 'th', { scope: 'col', text: t.ttArr } ),
								el( 'th', { scope: 'col', text: t.ttDep } ),
								el( 'th', { scope: 'col', text: t.ttPlace } ),
								el( 'th', { scope: 'col', text: t.ttNote } )
							] )
						] ),
						body
					] )
				);
			} );
			if ( tt.hinweis ) {
				card.appendChild( el( 'p', { class: 'lmq-meta', text: tt.hinweis } ) );
			}
			result.appendChild( card );
		}

		function renderResult( data, payload ) {
			result.textContent = '';
			state.route = data.route || null;
			state.token = data.quote_token || '';

			// Kopf nur für den Ausdruck.
			result.appendChild(
				el( 'div', { class: 'lmq-print-header' }, [
					el( 'p', { class: 'lmq-print-site', text: cfg.siteName || '' } ),
					el( 'p', { class: 'lmq-meta', text: fmt( t.calculatedOn, new Date().toLocaleDateString( document.documentElement.lang || 'de-AT' ) ) } )
				] )
			);

			var card = el( 'div', { class: 'lmq-card lmq-card-price' } );
			card.appendChild( el( 'h3', { class: 'lmq-result-title', text: t.resultTitle } ) );

			if ( 'ok' === data.status && data.range ) {
				card.appendChild( el( 'p', { class: 'lmq-range', text: data.range.formatted } ) );
			} else {
				card.appendChild( el( 'p', { class: 'lmq-onrequest', text: data.message || t.onRequest } ) );
			}
			card.appendChild( el( 'p', { class: 'lmq-notice', text: data.notice } ) );
			if ( data.route ) {
				card.appendChild( el( 'p', { class: 'lmq-meta', text: fmt( t.route, data.route.distance_km, data.route.duration ) } ) );
			}
			result.appendChild( card );
			renderTimetable( data.timetable );

			if ( data.route && data.route.polyline ) {
				result.appendChild( el( 'div', { class: 'lmq-card lmq-card-map' }, [ el( 'div', { class: 'lmq-map', 'data-lmq-map': '' } ) ] ) );
			}
			renderSummary( data, payload );
			renderBuses( data );
			renderUpgrades( data );
			renderFlex( data );

			var actions = el( 'div', { class: 'lmq-actions' } );
			actions.appendChild(
				el( 'button', {
					type: 'button',
					class: 'lmq-button',
					text: t.inquire,
					onclick: function () {
						var event = new CustomEvent( 'lmq:inquire', {
							bubbles: true,
							cancelable: true,
							detail: { token: data.quote_token, quote: data }
						} );
						// Andere Skripte können das Ereignis abfangen (preventDefault), sonst eigenes Formular.
						if ( root.dispatchEvent( event ) ) {
							openInquiry();
						}
					}
				} )
			);
			actions.appendChild(
				el( 'button', {
					type: 'button',
					class: 'lmq-link-button',
					text: t.change,
					onclick: function () {
						form.scrollIntoView( { behavior: reduceMotion ? 'auto' : 'smooth', block: 'start' } );
						field( 'start' ).focus( { preventScroll: true } );
					}
				} )
			);
			if ( state.sent ) {
				actions.firstChild.hidden = true; // Bereits angefragt.
			}
			result.appendChild( actions );
			renderShare( data, payload );

			result.hidden = false;
			drawMap();
			centerFlex();
			submit.textContent = t.recalculate;
			result.focus( { preventScroll: true } );
			result.scrollIntoView( { behavior: reduceMotion ? 'auto' : 'smooth', block: 'start' } );
		}

		function drawMap() {
			var box = result.querySelector( '[data-lmq-map]' );
			if ( box && state.route ) {
				renderMap( box, state.route );
			}
		}

		// Karte bei Größenänderung (z. B. Handy drehen) neu zeichnen.
		var resizeTimer = null;
		var lastWidth = root.clientWidth;
		window.addEventListener( 'resize', function () {
			clearTimeout( resizeTimer );
			resizeTimer = setTimeout( function () {
				if ( root.clientWidth !== lastWidth ) {
					lastWidth = root.clientWidth;
					drawMap();
				}
			}, 200 );
		} );

		/* ---------- Zusammenfassung und Weitergeben ---------- */

		function summaryLines( data, payload ) {
			// Orte kommen vom Server bereits in Fahrtreihenfolge (Start → Stopps → Ziel → Stopps zurück).
			var places = data.places || {};
			var lines = [];
			lines.push( Object.keys( places ).map( function ( k ) {
				return places[ k ];
			} ).filter( Boolean ).join( ' → ' ) );
			var when = longDate( payload.out_date ) + ', ' + payload.out_time + ' – ' + t.returnAt + ' ';
			when += payload.back_date ? longDate( payload.back_date ) + ', ' + payload.back_time : payload.back_time;
			lines.push( when );
			var who = fmt( t.persons, payload.persons );
			if ( data.buses && data.buses.length ) {
				who += ' · ' + data.buses.map( function ( b ) {
					return b.name + ' (' + fmt( t.seats, b.seats ) + ')';
				} ).join( ', ' );
			}
			lines.push( who );
			if ( payload.wishes && payload.wishes.length ) {
				lines.push( t.wishesLabel + ': ' + payload.wishes.map( function ( w ) {
					return ( cfg.wishes && cfg.wishes[ w ] ) || w;
				} ).join( ', ' ) );
			}
			return lines;
		}

		function renderSummary( data, payload ) {
			var card = el( 'div', { class: 'lmq-card lmq-card-summary' } );
			card.appendChild( el( 'h3', { class: 'lmq-card-title', text: t.summaryTitle } ) );
			card.appendChild(
				el( 'ul', { class: 'lmq-summary' }, summaryLines( data, payload ).map( function ( line ) {
					return el( 'li', { text: line } );
				} ) )
			);
			result.appendChild( card );
		}

		function shareLink( payload ) {
			var compact = {
				v: 1,
				s: payload.start,
				d: payload.destination,
				st: payload.stops,
				od: payload.out_date,
				ot: payload.out_time,
				bd: payload.back_date,
				bt: payload.back_time,
				p: payload.persons,
				w: payload.wishes,
				n: payload.bus_needed_on_site,
				c: payload.chosen_class,
				f: payload.flexible
			};
			return window.location.href.split( '#' )[ 0 ] + '#lmq=' + encodeURIComponent( JSON.stringify( compact ) );
		}

		function renderShare( data, payload ) {
			var link = shareLink( payload );
			var lines = [ t.shareSubject, '' ].concat( summaryLines( data, payload ) );
			lines.push( data.range ? t.shareRange + ': ' + data.range.formatted + ' (' + t.shareNote + ')' : ( data.message || t.onRequest ) );
			var textNoLink = lines.concat( [ '', cfg.siteName || '' ] ).join( '\n' );
			var text = lines.concat( [ '', t.shareLink, link, '', cfg.siteName || '' ] ).join( '\n' );

			var card = el( 'div', { class: 'lmq-card lmq-share' } );
			card.appendChild( el( 'h3', { class: 'lmq-card-title', text: t.shareTitle } ) );
			var row = el( 'div', { class: 'lmq-share-buttons' } );
			if ( navigator.share ) {
				row.appendChild(
					el( 'button', {
						type: 'button',
						class: 'lmq-share-button is-primary',
						text: t.share,
						onclick: function () {
							navigator.share( { title: t.shareSubject, text: textNoLink, url: link } ).catch( function () {} );
						}
					} )
				);
			}
			row.appendChild( el( 'a', { class: 'lmq-share-button', href: 'mailto:?subject=' + encodeURIComponent( t.shareSubject ) + '&body=' + encodeURIComponent( text ), text: t.email } ) );
			row.appendChild( el( 'a', { class: 'lmq-share-button', href: 'https://wa.me/?text=' + encodeURIComponent( text ), target: '_blank', rel: 'noopener', text: t.whatsapp } ) );
			row.appendChild(
				el( 'button', {
					type: 'button',
					class: 'lmq-share-button',
					text: t.print,
					onclick: function () {
						window.print();
					}
				} )
			);
			if ( navigator.clipboard ) {
				var copy = el( 'button', {
					type: 'button',
					class: 'lmq-share-button',
					text: t.copy,
					onclick: function () {
						navigator.clipboard.writeText( link ).then( function () {
							copy.textContent = t.copied;
						} ).catch( function () {} );
					}
				} );
				row.appendChild( copy );
			}
			card.appendChild( row );
			result.appendChild( card );
		}

		/* ---------- Link öffnen: Formular vorausfüllen und neu rechnen ---------- */

		function fillPlace( input, value ) {
			if ( ! value || ! value.label ) {
				return;
			}
			input.value = String( value.label ).slice( 0, 200 );
			if ( 'number' === typeof value.lat && 'number' === typeof value.lng ) {
				input.dataset.lat = value.lat;
				input.dataset.lng = value.lng;
			}
		}

		function prefill() {
			var match = window.location.hash.match( /^#lmq=(.+)$/ );
			if ( ! match ) {
				return;
			}
			var s;
			try {
				s = JSON.parse( decodeURIComponent( match[ 1 ] ) );
			} catch ( e ) {
				return;
			}
			if ( ! s || 1 !== s.v ) {
				return;
			}
			fillPlace( field( 'start' ), s.s );
			fillPlace( field( 'destination' ), s.d );
			( Array.isArray( s.st ) ? s.st : [] ).slice( 0, cfg.maxStops || 8 ).forEach( function ( stop ) {
				var row = addStopRow( 'back' === stop.direction ? 'back' : 'out' );
				var type = row.querySelector( '[name="stop_type"]' );
				type.value = [ 'boarding', 'break', 'sight' ].indexOf( stop.type ) >= 0 ? stop.type : 'boarding';
				type.dispatchEvent( new Event( 'change' ) );
				row.querySelector( '[name="stop_direction"]' ).value = 'back' === stop.direction ? 'back' : 'out';
				if ( stop.minutes ) {
					row.querySelector( '[name="stop_minutes"]' ).value = parseInt( stop.minutes, 10 ) || 60;
				}
				fillPlace( row.querySelector( '[name="stop_place"]' ), stop.place );
			} );
			var datePattern = /^\d{4}-\d{2}-\d{2}$/;
			var timePattern = /^\d{2}:\d{2}$/;
			if ( datePattern.test( s.od ) ) {
				field( 'out_date' ).value = s.od;
			}
			if ( timePattern.test( s.ot ) ) {
				field( 'out_time' ).value = s.ot;
			}
			if ( timePattern.test( s.bt ) ) {
				field( 'back_time' ).value = s.bt;
			}
			if ( datePattern.test( s.bd ) ) {
				form.querySelector( 'input[name="trip_type"][value="multi"]' ).checked = true;
				field( 'back_date' ).value = s.bd;
			}
			toggleMulti();
			field( 'persons' ).value = parseInt( s.p, 10 ) || '';
			form.querySelectorAll( 'input[name="wishes"]' ).forEach( function ( c ) {
				c.checked = Array.isArray( s.w ) && s.w.indexOf( c.value ) >= 0;
			} );
			field( 'bus_needed_on_site' ).checked = false !== s.n;
			field( 'flexible' ).checked = !! s.f;
			state.chosen = 'string' === typeof s.c ? s.c : '';
			send();
		}

		/* ---------- Verbindliche Anfrage ---------- */

		function loadCaptcha( done ) {
			if ( ! cfg.captcha ) {
				done( '' );
				return;
			}
			var run = function () {
				window.grecaptcha.ready( function () {
					window.grecaptcha.execute( cfg.captcha, { action: 'inquiry' } ).then( done, function () {
						done( '' );
					} );
				} );
			};
			if ( window.grecaptcha && window.grecaptcha.execute ) {
				run();
				return;
			}
			var script = document.createElement( 'script' );
			script.src = 'https://www.google.com/recaptcha/api.js?render=' + encodeURIComponent( cfg.captcha );
			script.async = true;
			script.onload = run;
			script.onerror = function () {
				done( '' );
			};
			document.head.appendChild( script );
		}

		function openInquiry() {
			if ( ! inquiry ) {
				return;
			}
			inquiry.hidden = false;
			if ( cfg.captcha && ! window.grecaptcha ) {
				loadCaptcha( function () {} ); // Vorladen, damit das Absenden schnell geht.
			}
			inquiry.scrollIntoView( { behavior: reduceMotion ? 'auto' : 'smooth', block: 'start' } );
			var first = inquiryForm && inquiryForm.querySelector( '[name="name"]' );
			if ( first ) {
				first.focus( { preventScroll: true } );
			}
		}

		function inquiryField( name ) {
			return inquiryForm.querySelector( '[name="' + name + '"]' );
		}

		function inquiryMessage( text ) {
			var box = inquiryForm.querySelector( '[data-lmq-inquiry-message]' );
			box.textContent = text || '';
			box.hidden = ! text;
		}

		if ( inquiryForm ) {
			inquiryForm.addEventListener( 'submit', function ( e ) {
				e.preventDefault();
				inquiryForm.querySelectorAll( '[aria-invalid]' ).forEach( clearError );
				inquiryMessage( '' );

				// Schnelle Prüfung im Browser.
				var first = null;
				var check = function ( name, ok, text ) {
					var input = inquiryField( name );
					if ( ! ok ) {
						setError( input, text );
						first = first || input;
					}
				};
				var phone = inquiryField( 'phone' );
				check( 'name', inquiryField( 'name' ).value.trim().length >= 2, t.required );
				check( 'email', /^[^\s@]+@[^\s@]+\.[^\s@]+$/.test( inquiryField( 'email' ).value.trim() ), t.emailInvalid );
				check( 'phone', ! phone.required || phone.value.trim().length >= 6, t.required );
				check( 'privacy', inquiryField( 'privacy' ).checked, t.consent );
				if ( first ) {
					first.focus();
					return;
				}

				var button = inquiryForm.querySelector( '[data-lmq-inquiry-submit]' );
				button.disabled = true;
				button.textContent = t.sending;

				loadCaptcha( function ( captchaToken ) {
					var status = 0;
					fetch( apiUrl( 'inquiry' ), {
						method: 'POST',
						credentials: 'same-origin',
						headers: { 'Content-Type': 'application/json' },
						body: JSON.stringify( {
							token: state.token,
							name: inquiryField( 'name' ).value,
							organization: inquiryField( 'organization' ).value,
							email: inquiryField( 'email' ).value,
							phone: phone.value,
							message: inquiryField( 'message' ).value,
							privacy: inquiryField( 'privacy' ).checked,
							website: inquiryField( 'website' ).value,
							captcha: captchaToken
						} )
					} )
						.then( function ( r ) {
							status = r.status;
							return r.json();
						} )
						.then( function ( data ) {
							button.disabled = false;
							button.textContent = t.send;
							if ( 200 === status && 'ok' === data.status ) {
								state.sent = true;
								inquiry.textContent = '';
								inquiry.appendChild(
									el( 'div', { class: 'lmq-card lmq-thanks', role: 'status' }, [
										el( 'h3', { class: 'lmq-card-title', text: data.title } ),
										el( 'p', { text: data.message } )
									] )
								);
								var cta = result.querySelector( '.lmq-actions .lmq-button' );
								if ( cta ) {
									cta.hidden = true;
								}
								inquiry.focus( { preventScroll: true } );
								inquiry.scrollIntoView( { behavior: reduceMotion ? 'auto' : 'smooth', block: 'center' } );
								return;
							}
							if ( 410 === status || ( data.errors && data.errors.token ) ) {
								inquiryMessage( t.expired );
								return;
							}
							inquiryMessage( data.message || t.network );
							Object.keys( data.errors || {} ).forEach( function ( key ) {
								var input = inquiryField( key );
								if ( input ) {
									setError( input, data.errors[ key ] );
									first = first || input;
								}
							} );
							if ( first ) {
								first.focus();
							}
						} )
						.catch( function () {
							button.disabled = false;
							button.textContent = t.send;
							inquiryMessage( t.network );
						} );
				} );
			} );
		}

		/* ---------- Drucken: nur das Ergebnis ---------- */

		window.addEventListener( 'beforeprint', function () {
			if ( ! result.hidden ) {
				document.documentElement.classList.add( 'lmq-printing' );
				root.classList.add( 'lmq-print-root' );
			}
		} );
		window.addEventListener( 'afterprint', function () {
			document.documentElement.classList.remove( 'lmq-printing' );
			root.classList.remove( 'lmq-print-root' );
		} );

		prefill();

		function renderBuses( data ) {
			var buses = data.buses || [];
			if ( ! buses.length ) {
				return;
			}
			var card = el( 'div', { class: 'lmq-card lmq-card-bus' } );
			card.appendChild( el( 'h3', { class: 'lmq-card-title', text: buses.length > 1 ? fmt( t.buses, buses.length ) : t.busTitle } ) );
			buses.forEach( function ( bus ) {
				var item = el( 'div', { class: 'lmq-bus' } );
				var img = safeUrl( bus.image );
				if ( img ) {
					item.appendChild( el( 'img', { src: img, alt: bus.name, loading: 'lazy', class: 'lmq-bus-image' } ) );
				}
				var info = el( 'div', { class: 'lmq-bus-info' }, [
					el( 'p', { class: 'lmq-bus-name', text: bus.name } ),
					el( 'p', { class: 'lmq-meta', text: fmt( t.seats, bus.seats ) } )
				] );
				if ( bus.equipment && bus.equipment.length ) {
					info.appendChild(
						el( 'ul', { class: 'lmq-tags' }, bus.equipment.map( function ( e ) {
							return el( 'li', { text: e.label } );
						} ) )
					);
				}
				var plan = safeUrl( bus.seatplan );
				if ( plan ) {
					info.appendChild( el( 'a', { href: plan, target: '_blank', rel: 'noopener', text: t.seatplan } ) );
				}
				item.appendChild( info );
				card.appendChild( item );
			} );
			if ( data.drivers >= 2 ) {
				card.appendChild( el( 'p', { class: 'lmq-meta', text: t.twoDrivers } ) );
			}
			if ( state.chosen ) {
				card.appendChild(
					el( 'button', {
						type: 'button',
						class: 'lmq-link-button',
						text: t.resetBus,
						onclick: function () {
							state.chosen = '';
							send();
						}
					} )
				);
			}
			result.appendChild( card );
		}

		function renderUpgrades( data ) {
			var upgrades = data.upgrades || [];
			if ( ! upgrades.length ) {
				return;
			}
			var card = el( 'div', { class: 'lmq-card' } );
			card.appendChild( el( 'h3', { class: 'lmq-card-title', text: t.upgradeTitle } ) );
			var list = el( 'div', { class: 'lmq-options' } );
			upgrades.forEach( function ( u ) {
				list.appendChild(
					el( 'button', {
						type: 'button',
						class: 'lmq-option',
						onclick: function () {
							state.chosen = u.id;
							send();
						}
					}, [
						el( 'span', { class: 'lmq-option-main', text: u.name + ' · ' + fmt( t.seats, u.seats ) } ),
						el( 'span', { class: 'lmq-option-side', text: u.extra_formatted } )
					] )
				);
			} );
			card.appendChild( list );
			result.appendChild( card );
		}

		function renderFlex( data ) {
			var days = data.flex || [];
			if ( ! days.length ) {
				return;
			}
			var card = el( 'div', { class: 'lmq-card' } );
			card.appendChild( el( 'h3', { class: 'lmq-card-title', text: t.flexTitle } ) );
			var strip = el( 'div', { class: 'lmq-flex', role: 'list' } );
			days.forEach( function ( day ) {
				var classes = 'lmq-flex-day' + ( day.best ? ' is-best' : '' ) + ( 0 === day.offset ? ' is-current' : '' ) + ( 'ok' !== day.status ? ' is-unavailable' : '' );
				strip.appendChild(
					el( 'button', {
						type: 'button',
						role: 'listitem',
						class: classes,
						'aria-current': 0 === day.offset ? 'date' : null,
						disabled: 'ok' !== day.status && 'on_request' !== day.status ? true : null,
						onclick: function () {
							if ( 0 === day.offset ) {
								return;
							}
							var out = field( 'out_date' );
							var back = field( 'back_date' );
							out.value = addDays( out.value, day.offset );
							if ( back.value ) {
								back.value = addDays( back.value, day.offset );
							}
							send();
						}
					}, [
						el( 'span', { class: 'lmq-flex-weekday', text: ( day.weekday || '' ).slice( 0, 2 ) + ' ' + shortDate( day.date ) } ),
						el( 'span', { class: 'lmq-flex-price', text: day.formatted } ),
						day.best ? el( 'span', { class: 'lmq-flex-badge', text: t.flexBest } ) : null,
						0 === day.offset ? el( 'span', { class: 'lmq-flex-badge is-current', text: t.flexChosen } ) : null
					] )
				);
			} );
			card.appendChild( strip );
			result.appendChild( card );
		}

		// Wunschdatum in die Mitte der wischbaren Leiste holen (erst wenn das Ergebnis sichtbar ist).
		function centerFlex() {
			var strip = result.querySelector( '.lmq-flex' );
			var current = strip ? strip.querySelector( '.is-current' ) : null;
			if ( current ) {
				strip.scrollLeft = Math.max( 0, current.offsetLeft - strip.offsetLeft - ( strip.clientWidth - current.clientWidth ) / 2 );
			}
		}
	}

	function boot() {
		document.querySelectorAll( '[data-lmq]' ).forEach( function ( root ) {
			if ( ! root.dataset.lmqInit ) {
				root.dataset.lmqInit = '1';
				init( root );
			}
		} );
	}

	if ( 'loading' === document.readyState ) {
		document.addEventListener( 'DOMContentLoaded', boot );
	} else {
		boot();
	}
}() );
