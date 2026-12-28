/**
 * Shows the taxonomy fields on the target edit screen only when they are needed,
 * and suggests terms while typing.
 */
( function ( $, wp ) {
	const type = document.getElementById( 'annual-targets-type' );
	const taxonomy = document.getElementById( 'annual-targets-taxonomy' );
	const term = document.getElementById( 'annual-targets-term' );
	const rows = document.querySelectorAll( '.annual-targets-taxonomy-field' );

	function update() {
		const needed = type.value === 'taxonomy';
		rows.forEach( ( row ) => ( row.hidden = ! needed ) );
		term.required = needed;
	}

	/**
	 * Finds terms in the chosen taxonomy.
	 *
	 * @param {{term: string}} request  What has been typed.
	 * @param {Function}       response Receives the suggestions. Must always be called.
	 */
	function findTerms( request, response ) {
		$.get( window.ajaxurl, {
			action: 'ajax-tag-search',
			tax: taxonomy.value,
			q: request.term,
			number: 20,
		} ).then(
			( data ) => {
				// Core answers -1 when searching the taxonomy is not allowed.
				const names = data && data !== '-1' ? data.split( '\n' ) : [];
				// Categories can share a name.
				response(
					[ ...new Set( names ) ].map( ( name, id ) => ( {
						id,
						name: wp.htmlEntities.decodeEntities( name ),
					} ) )
				);
			},
			() => response( [] )
		);
	}

	type.addEventListener( 'change', update );
	update();

	// Core's suggestions for the Tags box, changed to accept one term from any taxonomy.
	$( term ).wpTagsSuggest( {
		source: findTerms,
		select( event, ui ) {
			term.value = ui.item.name;
			return false;
		},
	} );
} )( window.jQuery, window.wp );
