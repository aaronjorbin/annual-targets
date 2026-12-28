import * as element from '@wordpress/element';
import * as i18n from '@wordpress/i18n';
import {
	cleanup,
	fireEvent,
	render,
	screen,
	waitFor,
} from '@testing-library/react';
import { afterEach, beforeAll, beforeEach, expect, test, vi } from 'vitest';

const { createElement: el } = element;
const blocks = {};
const apiFetch = vi.fn();
const targets = [
	{ id: 7, title: 'Ship 100 things', year: 2027 },
	{ id: 9, title: 'Write 12 essays', year: 2026 },
];

// Plain HTML stand-ins for the editor's components.
const passthrough = ( { children } ) => el( 'div', null, children );
const components = {
	Disabled: passthrough,
	PanelBody: passthrough,
	Placeholder: ( { label, instructions, children } ) =>
		el( 'section', { 'aria-label': label }, instructions, children ),
	SelectControl: ( { label, value, options, onChange } ) =>
		el(
			'label',
			null,
			label,
			el(
				'select',
				{ value, onChange: ( e ) => onChange( e.target.value ) },
				options.map( ( option ) =>
					el(
						'option',
						{ key: option.value, value: option.value },
						option.label
					)
				)
			)
		),
	Spinner: () => el( 'span', { role: 'status' } ),
	ToggleControl: ( { label, checked, onChange } ) =>
		el(
			'label',
			null,
			label,
			el( 'input', {
				type: 'checkbox',
				checked,
				onChange: ( e ) => onChange( e.target.checked ),
			} )
		),
};

beforeAll( async () => {
	window.wp = {
		apiFetch,
		element,
		i18n,
		components,
		blockEditor: {
			InspectorControls: passthrough,
			useBlockProps: () => ( {} ),
		},
		blocks: {
			registerBlockType: ( name, settings ) => {
				blocks[ name ] = settings;
			},
		},
		serverSideRender: ( { block, attributes } ) =>
			el(
				'output',
				null,
				`${ block } ${ JSON.stringify( attributes ) }`
			),
	};
	await import( '../../blocks/editor.js' );
} );

beforeEach( () => {
	apiFetch.mockReset().mockResolvedValue( targets );
} );
afterEach( cleanup );

function edit( name, attributes ) {
	const setAttributes = vi.fn();
	render(
		el( blocks[ `annual-targets/${ name }` ].edit, {
			attributes,
			setAttributes,
		} )
	);
	return setAttributes;
}

test( 'blocks are rendered by the server, so save nothing', () => {
	expect( Object.keys( blocks ) ).toEqual( [
		'annual-targets/progress',
		'annual-targets/posts',
	] );
	Object.values( blocks ).forEach( ( { save } ) =>
		expect( save() ).toBeNull()
	);
} );

test( 'a new block asks for a target', async () => {
	const setAttributes = edit( 'progress', { targetId: 0 } );
	expect( screen.getByRole( 'status' ) ).toBeTruthy();

	const select = await screen.findByLabelText( 'Target' );
	expect( apiFetch ).toHaveBeenCalledWith( {
		path: '/annual-targets/v1/targets',
	} );
	expect( [ ...select.options ].map( ( { text } ) => text ) ).toEqual( [
		'Select a target',
		'Ship 100 things (2027)',
		'Write 12 essays (2026)',
	] );

	fireEvent.change( select, { target: { value: '7' } } );
	expect( setAttributes ).toHaveBeenCalledWith( { targetId: 7 } );
} );

test( 'a block whose target was removed asks for another', async () => {
	edit( 'posts', { targetId: 123 } );
	expect(
		await screen.findByText( 'Choose which target to show.' )
	).toBeTruthy();
} );

test( 'explains when there are no targets', async () => {
	apiFetch.mockResolvedValue( [] );
	edit( 'progress', { targetId: 0 } );
	expect( await screen.findByText( /There are no targets yet/ ) ).toBeTruthy();
} );

test( 'explains when targets cannot be loaded', async () => {
	apiFetch.mockRejectedValue( new Error( 'offline' ) );
	edit( 'progress', { targetId: 7 } );
	expect(
		await screen.findByText( 'The targets could not be loaded.' )
	).toBeTruthy();
} );

test( 'the progress block previews its target, and can change it', async () => {
	const setAttributes = edit( 'progress', { targetId: 7 } );
	await waitFor( () =>
		expect( document.querySelector( 'output' ).textContent ).toBe(
			'annual-targets/progress {"targetId":7}'
		)
	);
	expect( screen.queryByLabelText( 'Order' ) ).toBeNull();

	fireEvent.change( screen.getByLabelText( 'Target' ), {
		target: { value: '9' },
	} );
	expect( setAttributes ).toHaveBeenCalledWith( { targetId: 9 } );
} );

test( 'the posts block has order and date settings', async () => {
	const setAttributes = edit( 'posts', {
		targetId: 7,
		order: 'desc',
		showDate: true,
	} );

	fireEvent.change( await screen.findByLabelText( 'Order' ), {
		target: { value: 'asc' },
	} );
	expect( setAttributes ).toHaveBeenCalledWith( { order: 'asc' } );

	fireEvent.click( screen.getByLabelText( 'Show publish date' ) );
	expect( setAttributes ).toHaveBeenCalledWith( { showDate: false } );
} );
