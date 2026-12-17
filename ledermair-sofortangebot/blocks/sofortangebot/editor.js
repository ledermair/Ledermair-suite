/**
 * Editor-Ansicht des Blocks „Ledermair Sofortangebot“ – ohne Build-Schritt (kein JSX).
 * Im Editor wird ein Platzhalter gezeigt; Überschrift und Einleitung sind in der Seitenleiste änderbar.
 */
( function ( wp ) {
	'use strict';

	var el = wp.element.createElement;
	var __ = wp.i18n.__;
	var useBlockProps = wp.blockEditor.useBlockProps;
	var InspectorControls = wp.blockEditor.InspectorControls;
	var PanelBody = wp.components.PanelBody;
	var TextControl = wp.components.TextControl;
	var TextareaControl = wp.components.TextareaControl;
	var Placeholder = wp.components.Placeholder;

	wp.blocks.registerBlockType( 'ledermair/sofortangebot', {
		edit: function ( props ) {
			var a = props.attributes;
			return el(
				'div',
				useBlockProps(),
				el(
					InspectorControls,
					null,
					el(
						PanelBody,
						{ title: __( 'Texte', 'ledermair-quote' ) },
						el( TextControl, {
							label: __( 'Überschrift', 'ledermair-quote' ),
							value: a.title,
							onChange: function ( v ) { props.setAttributes( { title: v } ); }
						} ),
						el( TextareaControl, {
							label: __( 'Einleitung', 'ledermair-quote' ),
							value: a.intro,
							onChange: function ( v ) { props.setAttributes( { intro: v } ); }
						} )
					)
				),
				el(
					Placeholder,
					{
						icon: 'location-alt',
						label: a.title || __( 'Ledermair Sofortangebot', 'ledermair-quote' ),
						instructions: __( 'Hier erscheint auf der Website das Formular für die unverbindliche Preisspanne. Texte rechts in der Seitenleiste anpassen.', 'ledermair-quote' )
					}
				)
			);
		},
		save: function () {
			return null; // Dynamischer Block – Ausgabe kommt vom Server.
		}
	} );
}( window.wp ) );
