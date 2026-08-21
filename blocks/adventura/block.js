/**
 * Editor integration for the Adventura block.
 * The calendar is rendered entirely client-side on the frontend, so the editor
 * shows an informative placeholder (a live server preview would only return an
 * empty container). Appearance overrides live in the block sidebar; empty
 * values fall back to the plugin's global settings.
 */
( function ( wp ) {
	'use strict';

	var registerBlockType = wp.blocks.registerBlockType;
	var el = wp.element.createElement;
	var Fragment = wp.element.Fragment;
	var InspectorControls = wp.blockEditor.InspectorControls;
	var useBlockProps = wp.blockEditor.useBlockProps;
	var PanelBody = wp.components.PanelBody;
	var SelectControl = wp.components.SelectControl;
	var Placeholder = wp.components.Placeholder;
	var __ = wp.i18n.__;

	var inherit = { label: __( 'Standard (Einstellungen)', 'adventura-interactive-advent-calendar' ), value: '' };

	function labelFor( options, value ) {
		for ( var i = 0; i < options.length; i++ ) {
			if ( options[ i ].value === value ) {
				return options[ i ].label;
			}
		}
		return inherit.label;
	}

	registerBlockType( 'adventura/calendar', {
		edit: function ( props ) {
			var a = props.attributes;
			var set = function ( key ) {
				return function ( value ) {
					var update = {};
					update[ key ] = value;
					props.setAttributes( update );
				};
			};

			var themeOpts = [ inherit,
				{ label: 'Beere', value: 'beere' },
				{ label: 'Tanne', value: 'tanne' },
				{ label: 'Amber', value: 'amber' },
				{ label: 'Winter', value: 'winter' },
				{ label: 'Halloween', value: 'halloween' },
				{ label: 'Ostern', value: 'ostern' },
				{ label: __( 'Eigene Farben', 'adventura-interactive-advent-calendar' ), value: 'custom' }
			];
			var layoutOpts = [ inherit,
				{ label: __( 'Raster', 'adventura-interactive-advent-calendar' ), value: 'grid' },
				{ label: __( 'Versetzt (Szene)', 'adventura-interactive-advent-calendar' ), value: 'scene' }
			];
			var doorOpts = [ inherit,
				{ label: __( 'Kachel', 'adventura-interactive-advent-calendar' ), value: 'classic' },
				{ label: __( 'Kreis', 'adventura-interactive-advent-calendar' ), value: 'ornament' },
				{ label: __( 'Geschenk', 'adventura-interactive-advent-calendar' ), value: 'gift' }
			];
			var quizOpts = [ inherit,
				{ label: __( 'Geführt', 'adventura-interactive-advent-calendar' ), value: 'guided' },
				{ label: __( 'Eine Seite', 'adventura-interactive-advent-calendar' ), value: 'single' }
			];

			var summary = [
				__( 'Theme', 'adventura-interactive-advent-calendar' ) + ': ' + labelFor( themeOpts, a.theme ),
				__( 'Layout', 'adventura-interactive-advent-calendar' ) + ': ' + labelFor( layoutOpts, a.layout ),
				__( 'Türchen', 'adventura-interactive-advent-calendar' ) + ': ' + labelFor( doorOpts, a.door_style ),
				__( 'Quiz', 'adventura-interactive-advent-calendar' ) + ': ' + labelFor( quizOpts, a.quiz_mode )
			].join( '  ·  ' );

			return el(
				Fragment,
				{},
				el(
					InspectorControls,
					{},
					el(
						PanelBody,
						{ title: __( 'Darstellung', 'adventura-interactive-advent-calendar' ), initialOpen: true },
						el( SelectControl, { label: __( 'Farb-Theme', 'adventura-interactive-advent-calendar' ), value: a.theme, options: themeOpts, onChange: set( 'theme' ) } ),
						el( SelectControl, { label: __( 'Layout', 'adventura-interactive-advent-calendar' ), value: a.layout, options: layoutOpts, onChange: set( 'layout' ) } ),
						el( SelectControl, { label: __( 'Türchen-Stil', 'adventura-interactive-advent-calendar' ), value: a.door_style, options: doorOpts, onChange: set( 'door_style' ) } ),
						el( SelectControl, { label: __( 'Quiz-Modus', 'adventura-interactive-advent-calendar' ), value: a.quiz_mode, options: quizOpts, onChange: set( 'quiz_mode' ) } )
					)
				),
				el(
					'div',
					useBlockProps ? useBlockProps() : {},
					el(
						Placeholder,
						{
							icon: 'calendar-alt',
							label: __( 'Adventura', 'adventura-interactive-advent-calendar' ),
							instructions: __( 'Der interaktive Kalender mit 24 Türchen wird auf der veröffentlichten Seite angezeigt. Darstellung in der Seitenleiste anpassen.', 'adventura-interactive-advent-calendar' )
						},
						el( 'p', { style: { margin: 0, opacity: 0.75, fontSize: '12px' } }, summary )
					)
				)
			);
		},
		save: function () {
			// Dynamic block — rendered in PHP.
			return null;
		}
	} );
}( window.wp ) );
