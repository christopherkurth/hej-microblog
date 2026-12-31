/**
 * HEJ Microblog – editor side of the blocks hej-microblog/format,
 * hej-microblog/camera-data, hej-microblog/location, hej-microblog/format-nav and
 * hej-microblog/comments-link.
 *
 * Plain JavaScript with the WordPress globals, no build step. The blocks are
 * rendered on the server (src/Blocks/); the editor shows them with
 * ServerSideRender for the post of the block context (also inside a Query
 * Loop) and a short hint if there is nothing to show.
 *
 * @param {Object} wp WordPress script globals (window.wp).
 */

( function ( wp ) {
	'use strict';

	if ( ! wp || ! wp.blocks || ! wp.serverSideRender ) {
		return;
	}

	const { __ } = wp.i18n;
	const { registerBlockType } = wp.blocks;
	const { createElement: el, Fragment } = wp.element;
	const { useBlockProps, InspectorControls } = wp.blockEditor;
	const { PanelBody, SelectControl, ToggleControl } = wp.components;
	const ServerSideRender = wp.serverSideRender;

	function preview( name, attributes, context, hint ) {
		const postId = context && context.postId ? context.postId : 0;

		return el( ServerSideRender, {
			block: name,
			attributes,
			skipBlockSupportAttributes: true,
			urlQueryArgs: postId ? { post_id: postId } : {},
			EmptyResponsePlaceholder: () =>
				el( 'span', { className: 'hej-microblog-block-hint' }, hint ),
		} );
	}

	function edit( name, hint, controls ) {
		return function Edit( props ) {
			const blockProps = useBlockProps();

			return el(
				Fragment,
				null,
				controls
					? el(
							InspectorControls,
							null,
							el(
								PanelBody,
								{ title: __( 'Settings', 'hej-microblog' ) },
								controls( props )
							)
						)
					: null,
				el(
					'div',
					blockProps,
					preview( name, props.attributes, props.context, hint )
				)
			);
		};
	}

	registerBlockType( 'hej-microblog/format', {
		edit: edit(
			'hej-microblog/format',
			__( 'Post format of the micro post.', 'hej-microblog' ),
			( { attributes, setAttributes } ) =>
				el(
					Fragment,
					null,
					el( SelectControl, {
						label: __( 'Display', 'hej-microblog' ),
						value: attributes.display,
						options: [
							{
								label: __( 'Icon and label', 'hej-microblog' ),
								value: 'icon-label',
							},
							{
								label: __( 'Icon only', 'hej-microblog' ),
								value: 'icon',
							},
							{
								label: __( 'Label only', 'hej-microblog' ),
								value: 'label',
							},
						],
						onChange: ( display ) => setAttributes( { display } ),
						__next40pxDefaultSize: true,
						__nextHasNoMarginBottom: true,
					} ),
					el( ToggleControl, {
						label: __(
							'Link to the format archive',
							'hej-microblog'
						),
						checked: !! attributes.isLink,
						onChange: ( isLink ) => setAttributes( { isLink } ),
						__nextHasNoMarginBottom: true,
					} )
				)
		),
		save: () => null,
	} );

	registerBlockType( 'hej-microblog/camera-data', {
		edit: edit(
			'hej-microblog/camera-data',
			__(
				'Camera data of the micro post. Shown if the post has an image with camera data and showing camera data is turned on.',
				'hej-microblog'
			)
		),
		save: () => null,
	} );

	registerBlockType( 'hej-microblog/location', {
		edit: edit(
			'hej-microblog/location',
			__(
				'Location of the micro post. Shown only if the location is public.',
				'hej-microblog'
			),
			( { attributes, setAttributes } ) =>
				el( SelectControl, {
					label: __( 'Display', 'hej-microblog' ),
					value: attributes.display,
					options: [
						{
							label: __(
								'Place name, otherwise coordinates',
								'hej-microblog'
							),
							value: 'auto',
						},
						{
							label: __( 'Place name only', 'hej-microblog' ),
							value: 'address',
						},
						{
							label: __( 'Coordinates only', 'hej-microblog' ),
							value: 'coordinates',
						},
					],
					onChange: ( display ) => setAttributes( { display } ),
					__next40pxDefaultSize: true,
					__nextHasNoMarginBottom: true,
				} )
		),
		save: () => null,
	} );

	registerBlockType( 'hej-microblog/format-nav', {
		edit: edit(
			'hej-microblog/format-nav',
			__( 'No post formats with micro posts yet.', 'hej-microblog' ),
			( { attributes, setAttributes } ) =>
				el(
					Fragment,
					null,
					el( ToggleControl, {
						label: __( 'Show “All”', 'hej-microblog' ),
						checked: !! attributes.showAll,
						onChange: ( showAll ) => setAttributes( { showAll } ),
						__nextHasNoMarginBottom: true,
					} ),
					el( ToggleControl, {
						label: __(
							'Only formats with micro posts',
							'hej-microblog'
						),
						checked: !! attributes.onlyWithPosts,
						onChange: ( onlyWithPosts ) =>
							setAttributes( { onlyWithPosts } ),
						__nextHasNoMarginBottom: true,
					} ),
					el( ToggleControl, {
						label: __( 'Show icons', 'hej-microblog' ),
						checked: !! attributes.showIcons,
						onChange: ( showIcons ) =>
							setAttributes( { showIcons } ),
						__nextHasNoMarginBottom: true,
					} )
				)
		),
		save: () => null,
	} );

	registerBlockType( 'hej-microblog/comments-link', {
		edit: edit(
			'hej-microblog/comments-link',
			__(
				'Link to the comments of the micro post. Hidden if comments are closed and there are none.',
				'hej-microblog'
			),
			( { attributes, setAttributes } ) =>
				el( ToggleControl, {
					label: __( 'Show icon', 'hej-microblog' ),
					checked: !! attributes.showIcon,
					onChange: ( showIcon ) => setAttributes( { showIcon } ),
					__nextHasNoMarginBottom: true,
				} )
		),
		save: () => null,
	} );
} )( window.wp );
