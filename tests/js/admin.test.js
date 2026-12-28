import { beforeAll, expect, test, vi } from 'vitest';

const get = vi.fn();
let options;
const field = ( id ) => document.getElementById( `annual-targets-${ id }` );
const suggest = ( term ) =>
	new Promise( ( resolve ) => options.source( { term }, resolve ) );

beforeAll( async () => {
	document.body.innerHTML = `
		<select id="annual-targets-type">
			<option value="posts">Total posts</option>
			<option value="taxonomy">Posts in a taxonomy</option>
		</select>
		<div class="annual-targets-taxonomy-field">
			<select id="annual-targets-taxonomy">
				<option value="category">Category</option>
				<option value="post_tag">Tag</option>
			</select>
		</div>
		<div class="annual-targets-taxonomy-field"><input id="annual-targets-term"></div>`;

	window.ajaxurl = '/ajax';
	window.jQuery = () => ( {
		wpTagsSuggest: ( settings ) => {
			options = settings;
		},
	} );
	window.jQuery.get = get;
	window.wp = {
		htmlEntities: {
			decodeEntities: ( text ) => text.replace( '&amp;', '&' ),
		},
	};
	await import( '../../assets/admin.js' );
} );

test( 'taxonomy fields follow the chosen type', () => {
	const hidden = () =>
		[ ...document.querySelectorAll( '.annual-targets-taxonomy-field' ) ].map(
			( row ) => row.hidden
		);
	expect( hidden() ).toEqual( [ true, true ] );
	expect( field( 'term' ).required ).toBe( false );

	field( 'type' ).value = 'taxonomy';
	field( 'type' ).dispatchEvent( new Event( 'change' ) );
	expect( hidden() ).toEqual( [ false, false ] );
	expect( field( 'term' ).required ).toBe( true );
} );

test( 'suggests terms from the chosen taxonomy', async () => {
	get.mockResolvedValue( 'R&amp;D\nNotes\nNotes' );
	expect( await suggest( 'no' ) ).toEqual( [
		{ id: 0, name: 'R&D' },
		{ id: 1, name: 'Notes' },
	] );
	expect( get ).toHaveBeenLastCalledWith( '/ajax', {
		action: 'ajax-tag-search',
		tax: 'category',
		q: 'no',
		number: 20,
	} );

	field( 'taxonomy' ).value = 'post_tag';
	await suggest( 'no' );
	expect( get.mock.lastCall[ 1 ].tax ).toBe( 'post_tag' );
} );

test( 'suggests nothing when there are no matches or the search fails', async () => {
	get.mockResolvedValueOnce( '' );
	expect( await suggest( 'zz' ) ).toEqual( [] );
	get.mockResolvedValueOnce( '-1' );
	expect( await suggest( 'zz' ) ).toEqual( [] );
	get.mockRejectedValueOnce( new Error( 'offline' ) );
	expect( await suggest( 'zz' ) ).toEqual( [] );
} );

test( 'choosing a suggestion replaces what was typed', () => {
	field( 'term' ).value = 'r&';
	expect( options.select( {}, { item: { name: 'R&D' } } ) ).toBe( false );
	expect( field( 'term' ).value ).toBe( 'R&D' );
} );
