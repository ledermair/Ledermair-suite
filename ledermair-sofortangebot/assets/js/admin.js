/**
 * Ledermair Sofortangebot – Admin: Zeilen hinzufügen/entfernen, Bilder aus der Mediathek wählen.
 * Ohne jQuery-Abhängigkeit (wp.media wird von WordPress bereitgestellt).
 */
( function () {
	'use strict';

	var i18n = window.lmqAdmin || {};
	var counter = Date.now();

	document.addEventListener( 'click', function ( event ) {
		var target = event.target;

		// Zeile hinzufügen: Vorlage (template) nach der Tabelle klonen.
		if ( target.closest( '.lmq-add-row' ) ) {
			event.preventDefault();
			var holder = target.closest( 'p' );
			var template = holder && holder.previousElementSibling;
			var table = template && template.previousElementSibling;
			if ( ! template || ! table || 'TEMPLATE' !== template.tagName ) {
				return;
			}
			var index = String( counter++ );
			var fragment = template.content.cloneNode( true );
			fragment.querySelectorAll( '[name]' ).forEach( function ( field ) {
				field.name = field.name.split( '__i__' ).join( index );
			} );
			table.querySelector( 'tbody' ).appendChild( fragment );
			return;
		}

		// Zeile entfernen.
		if ( target.closest( '.lmq-remove-row' ) ) {
			event.preventDefault();
			if ( window.confirm( i18n.confirm || 'Remove?' ) ) {
				target.closest( 'tr' ).remove();
			}
			return;
		}

		// Bild wählen.
		if ( target.closest( '.lmq-media-pick' ) ) {
			event.preventDefault();
			if ( ! window.wp || ! window.wp.media ) {
				return;
			}
			var box = target.closest( '.lmq-media' );
			var frame = window.wp.media( {
				title: i18n.chooseImage || '',
				button: { text: i18n.useImage || '' },
				library: { type: [ 'image', 'application/pdf' ] },
				multiple: false
			} );
			frame.on( 'select', function () {
				var file = frame.state().get( 'selection' ).first().toJSON();
				box.querySelector( '.lmq-media-id' ).value = file.id;
				var preview = box.querySelector( '.lmq-media-preview' );
				preview.textContent = '';
				var url = file.sizes && file.sizes.thumbnail ? file.sizes.thumbnail.url : file.icon;
				if ( url ) {
					var img = document.createElement( 'img' );
					img.src = url;
					img.alt = '';
					preview.appendChild( img );
				}
			} );
			frame.open();
			return;
		}

		// Bild entfernen.
		if ( target.closest( '.lmq-media-clear' ) ) {
			event.preventDefault();
			var media = target.closest( '.lmq-media' );
			media.querySelector( '.lmq-media-id' ).value = '0';
			media.querySelector( '.lmq-media-preview' ).textContent = '';
		}
	} );
}() );
