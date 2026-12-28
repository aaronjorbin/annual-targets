/**
 * Editor UI for the Annual Targets blocks.
 *
 * Written against the `wp` globals so that the plugin needs no build step.
 */
( function ( wp ) {
	const { createElement: el, Fragment, useEffect, useState } = wp.element;
	const { __, sprintf } = wp.i18n;
	const { InspectorControls, useBlockProps } = wp.blockEditor;
	const {
		Disabled,
		PanelBody,
		Placeholder,
		SelectControl,
		Spinner,
		ToggleControl,
	} = wp.components;
	const ServerSideRender = wp.serverSideRender;

	/**
	 * Loads the targets that can be shown.
	 *
	 * @return {{targets: ?Array, failed: boolean}} Targets are null until loaded.
	 */
	function useTargets() {
		const [ state, setState ] = useState( {
			targets: null,
			failed: false,
		} );

		useEffect( () => {
			wp.apiFetch( { path: '/annual-targets/v1/targets' } ).then(
				( targets ) => setState( { targets, failed: false } ),
				() => setState( { targets: null, failed: true } )
			);
		}, [] );

		return state;
	}

	function TargetSelect( { targets, value, onChange } ) {
		return el( SelectControl, {
			label: __( 'Target', 'annual-targets' ),
			value: String( value ),
			options: [
				{
					label: __( 'Select a target', 'annual-targets' ),
					value: '0',
					disabled: true,
				},
				...targets.map( ( target ) => ( {
					label: sprintf(
						/* translators: 1: Target title. 2: Year. */
						__( '%1$s (%2$s)', 'annual-targets' ),
						target.title,
						target.year
					),
					value: String( target.id ),
				} ) ),
			],
			onChange: ( id ) => onChange( Number( id ) ),
			__nextHasNoMarginBottom: true,
			__next40pxDefaultSize: true,
		} );
	}

	function PostsControls( { attributes, setAttributes } ) {
		return el(
			Fragment,
			null,
			el( SelectControl, {
				label: __( 'Order', 'annual-targets' ),
				value: attributes.order,
				options: [
					{
						label: __( 'Newest first', 'annual-targets' ),
						value: 'desc',
					},
					{
						label: __( 'Oldest first', 'annual-targets' ),
						value: 'asc',
					},
				],
				onChange: ( order ) => setAttributes( { order } ),
				__nextHasNoMarginBottom: true,
				__next40pxDefaultSize: true,
			} ),
			el( ToggleControl, {
				label: __( 'Show publish date', 'annual-targets' ),
				checked: attributes.showDate,
				onChange: ( showDate ) => setAttributes( { showDate } ),
				__nextHasNoMarginBottom: true,
			} )
		);
	}

	function registerTargetBlock( { name, title, icon, Controls } ) {
		function Edit( { attributes, setAttributes } ) {
			const blockProps = useBlockProps();
			const { targets, failed } = useTargets();
			const { targetId } = attributes;
			const placeholder = ( instructions, ...children ) =>
				el(
					'div',
					blockProps,
					el(
						Placeholder,
						{ icon, label: title, instructions },
						...children
					)
				);

			if ( failed ) {
				return placeholder(
					__( 'The targets could not be loaded.', 'annual-targets' )
				);
			}
			if ( ! targets ) {
				return placeholder( undefined, el( Spinner ) );
			}
			if ( ! targets.length ) {
				return placeholder(
					__(
						'There are no targets yet. Add one under Annual Targets in the admin menu.',
						'annual-targets'
					)
				);
			}

			const select = ( value ) =>
				el( TargetSelect, {
					targets,
					value,
					onChange: ( id ) => setAttributes( { targetId: id } ),
				} );

			// Also reached when the chosen target has since been removed.
			if ( ! targets.some( ( { id } ) => id === targetId ) ) {
				return placeholder(
					__( 'Choose which target to show.', 'annual-targets' ),
					select( 0 )
				);
			}

			return el(
				Fragment,
				null,
				el(
					InspectorControls,
					null,
					el(
						PanelBody,
						{ title: __( 'Settings', 'annual-targets' ) },
						select( targetId ),
						Controls &&
							el( Controls, { attributes, setAttributes } )
					)
				),
				el(
					'div',
					blockProps,
					el(
						Disabled,
						null,
						el( ServerSideRender, {
							block: name,
							attributes,
							skipBlockSupportAttributes: true,
						} )
					)
				)
			);
		}

		// Everything else comes from block.json, by way of the server.
		wp.blocks.registerBlockType( name, { edit: Edit, save: () => null } );
	}

	registerTargetBlock( {
		name: 'annual-targets/progress',
		title: __( 'Target Progress', 'annual-targets' ),
		icon: 'chart-bar',
	} );
	registerTargetBlock( {
		name: 'annual-targets/posts',
		title: __( 'Target Posts', 'annual-targets' ),
		icon: 'editor-ol',
		Controls: PostsControls,
	} );
} )( window.wp );
