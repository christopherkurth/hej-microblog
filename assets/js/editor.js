/**
 * HEJ Microblog – block editor of micro posts.
 *
 * Plain JavaScript with the WordPress globals, no build step. Loaded only in
 * the editor of hejmicroblog (see src/Editor/Editor.php), configured through
 * window.hejmicroblogEditorConfig (templates, allowed blocks, meta key).
 *
 * - hides block patterns (REST responses are emptied for this screen),
 * - removes panels that micro posts do not need,
 * - applies the template of a post format when the format changes,
 * - adds the sidebar panel "Microblog" (camera data, indexing) with the
 *   extension slot window.hejmicroblog.editor.SidebarFill,
 * - adds the format bar above the editor canvas,
 * - shows the location data status of the images and videos (sidebar and
 *   check before publishing) with "Remove location data again", and a quiet
 *   note for videos in formats the plugin cannot check,
 * - "Location from photo" and the location of the post (Geodata fields),
 * - notices for the Fediverse (federation held back, number of images), only
 *   if ActivityPub federates micro posts (config.activitypub)
 *   and for missing alternative texts.
 *
 * @param {Object} wp     WordPress script globals (window.wp).
 * @param {Object} config Editor configuration (window.hejmicroblogEditorConfig).
 */

( function ( wp, config ) {
	'use strict';

	if ( ! wp || ! config ) {
		return;
	}

	const { __, _n, sprintf } = wp.i18n;
	const { createElement: el, createPortal, useEffect, useState } = wp.element;
	const { select, dispatch, subscribe, useSelect } = wp.data;
	const { createBlocksFromInnerBlocksTemplate, getBlockType } = wp.blocks;
	const { Button, SelectControl, createSlotFill } = wp.components;
	const { registerPlugin } = wp.plugins;
	const { useEntityProp } = wp.coreData;
	const PluginDocumentSettingPanel =
		( wp.editor && wp.editor.PluginDocumentSettingPanel ) ||
		( wp.editPost && wp.editPost.PluginDocumentSettingPanel );

	const NOTICE_ID = 'hej-microblog-format-template';
	const REMOVED_PANELS = [
		'post-excerpt',
		'page-attributes',
		'template',
		'featured-image',
		'post-link',
	];
	const templates = config.templates || {};

	/*
	 * 1) No block patterns: the editor loads them through the REST API without
	 *    post type context, so the responses are emptied on this screen only.
	 *    Single reusable blocks (/wp/v2/blocks/<id>) are still loaded.
	 */
	const EMPTY_COLLECTION =
		/^\/wp\/v2\/(block-patterns\/(patterns|categories)|blocks)\/?(\?.*)?$/;

	wp.apiFetch.use( function ( options, next ) {
		const method = ( options.method || 'GET' ).toUpperCase();
		const path = options.path || '';

		if ( 'GET' !== method || ! EMPTY_COLLECTION.test( path ) ) {
			return next( options );
		}

		if (
			false === options.parse &&
			'function' === typeof window.Response
		) {
			return Promise.resolve(
				new window.Response( '[]', {
					status: 200,
					headers: {
						'Content-Type': 'application/json',
						'X-WP-Total': '0',
						'X-WP-TotalPages': '0',
					},
				} )
			);
		}

		return Promise.resolve( [] );
	} );

	/*
	 * Helpers for templates.
	 */

	// Template of a format, or the fallback template.
	function templateFor( format ) {
		return (
			templates[ format ] ||
			templates[ config.fallback ] || [ [ 'core/paragraph', {} ] ]
		);
	}

	// Block names of the template that are locked (main blocks), with their lock.
	function mainBlocks( template ) {
		return template
			.filter( function ( item ) {
				return item[ 1 ] && item[ 1 ].lock;
			} )
			.map( function ( item ) {
				return { name: item[ 0 ], lock: item[ 1 ].lock };
			} );
	}

	// Main blocks of the template that are missing at the top level.
	function missingMainBlocks( blocks, template ) {
		return mainBlocks( template ).filter( function ( main ) {
			return ! blocks.some( function ( block ) {
				return block.name === main.name;
			} );
		} );
	}

	function isEmptyValue( value ) {
		if ( undefined === value || null === value || '' === value ) {
			return true;
		}
		if ( Array.isArray( value ) ) {
			return 0 === value.length;
		}
		if ( 'object' === typeof value ) {
			// RichTextData and similar values.
			if ( 'function' === typeof value.toHTMLString ) {
				return '' === value.toHTMLString();
			}
			return 0 === Object.keys( value ).length;
		}
		return false;
	}

	// Attributes that do not count as content.
	const IGNORED_ATTRIBUTES = [ 'lock', 'placeholder', 'metadata' ];

	// Whether a block (with its inner blocks) holds no content.
	function isBlank( block ) {
		const type = getBlockType( block.name );

		if ( ! type ) {
			return false;
		}

		const schema = type.attributes || {};
		const attributesBlank = Object.keys( block.attributes || {} ).every(
			function ( key ) {
				if ( -1 !== IGNORED_ATTRIBUTES.indexOf( key ) ) {
					return true;
				}
				const value = block.attributes[ key ];
				const definition = schema[ key ];
				if (
					definition &&
					undefined !== definition.default &&
					JSON.stringify( value ) ===
						JSON.stringify( definition.default )
				) {
					return true;
				}
				return isEmptyValue( value );
			}
		);

		return attributesBlank && block.innerBlocks.every( isBlank );
	}

	function sameLock( a, b ) {
		return JSON.stringify( a || null ) === JSON.stringify( b || null );
	}

	// Inserts the missing main blocks of a format template at the top.
	function insertTemplate( format ) {
		const blocks = select( 'core/block-editor' ).getBlocks();
		const missing = missingMainBlocks( blocks, templateFor( format ) ).map(
			function ( main ) {
				return main.name;
			}
		);
		const items = templateFor( format ).filter( function ( item ) {
			return -1 !== missing.indexOf( item[ 0 ] );
		} );

		if ( items.length ) {
			dispatch( 'core/block-editor' ).insertBlocks(
				createBlocksFromInnerBlocksTemplate( items ),
				0
			);
		}
		dispatch( 'core/notices' ).removeNotice( NOTICE_ID );
	}

	/*
	 * 3) Format switch.
	 */
	function onFormatChange( previous, format ) {
		const notices = dispatch( 'core/notices' );
		const blockEditor = select( 'core/block-editor' );
		const blocks = blockEditor.getBlocks();

		notices.removeNotice( NOTICE_ID );

		// Empty or untouched template: replace it with the new template.
		if ( blocks.every( isBlank ) ) {
			dispatch( 'core/editor' ).resetEditorBlocks(
				createBlocksFromInnerBlocksTemplate( templateFor( format ) )
			);
			return;
		}

		// Real content stays. Unlock the main blocks of the previous template.
		const previousMain = mainBlocks( templateFor( previous ) );
		blocks.forEach( function ( block ) {
			const match = previousMain.some( function ( main ) {
				return (
					main.name === block.name &&
					sameLock( main.lock, block.attributes.lock )
				);
			} );
			if ( match ) {
				dispatch( 'core/block-editor' ).updateBlockAttributes(
					block.clientId,
					{ lock: undefined }
				);
			}
		} );

		if ( ! missingMainBlocks( blocks, templateFor( format ) ).length ) {
			return;
		}

		notices.createNotice(
			'info',
			__(
				'Your content was kept. You can add the blocks of the new format.',
				'hej-microblog'
			),
			{
				id: NOTICE_ID,
				isDismissible: true,
				actions: [
					{
						label: __( 'Insert template', 'hej-microblog' ),
						onClick() {
							insertTemplate( format );
						},
					},
				],
			}
		);
	}

	/*
	 * Watches the edited format. Only a change by the user counts: the first
	 * load, saving, autosaves and resets after saving update the known state
	 * silently (the edited format equals the saved one or did not change).
	 */
	let known = null;
	let knownSaved = null;

	subscribe( function () {
		const editor = select( 'core/editor' );

		if (
			! editor.getCurrentPostId() ||
			config.postType !== editor.getCurrentPostType() ||
			( editor.__unstableIsEditorReady &&
				! editor.__unstableIsEditorReady() )
		) {
			return;
		}

		const format = editor.getEditedPostAttribute( 'format' ) || 'standard';
		const saved = editor.getCurrentPostAttribute( 'format' ) || 'standard';
		const previous = known;
		const savedChanged = null !== knownSaved && saved !== knownSaved;

		if ( format === known && saved === knownSaved ) {
			return;
		}

		known = format;
		knownSaved = saved;

		if (
			null === previous ||
			format === previous ||
			editor.isSavingPost() ||
			editor.isAutosavingPost() ||
			( savedChanged && format === saved )
		) {
			return;
		}

		onFormatChange( previous, format );
	} );

	/*
	 * 2) Reduced panels, after the editor was initialized (wp.domReady runs
	 *    the callbacks in order, the editor registers its own first).
	 */
	wp.domReady( function () {
		const editor = dispatch( 'core/editor' );
		const editPost = dispatch( 'core/edit-post' );
		const remove =
			( editor && editor.removeEditorPanel ) ||
			( editPost && editPost.removeEditorPanel );

		if ( remove ) {
			REMOVED_PANELS.forEach( function ( name ) {
				remove( name );
			} );
		}
	} );

	/*
	 * 4) Sidebar panel "Microblog" with the extension slot.
	 */
	const { Fill: SidebarFill, Slot: SidebarSlot } = createSlotFill(
		'HejMicroblogSidebar'
	);

	/**
	 * Returns the label of the option "Default" of the indexing select.
	 *
	 * @param {string} format Format slug ("standard" without format).
	 * @return {string} E.g. "Default (Image: noindex)".
	 */
	function robotsDefaultLabel( format ) {
		const defaults = config.robots || {};
		const index = 'index' === defaults[ format ];
		const knownFormat = ( config.formats || [] ).find( function ( item ) {
			return item.slug === format;
		} );

		if ( ! knownFormat ) {
			return index
				? __( 'Default (index)', 'hej-microblog' )
				: __( 'Default (noindex)', 'hej-microblog' );
		}

		return index
			? sprintf(
					/* translators: %s: post format, e.g. Image. */
					__( 'Default (%s: index)', 'hej-microblog' ),
					knownFormat.label
				)
			: sprintf(
					/* translators: %s: post format, e.g. Image. */
					__( 'Default (%s: noindex)', 'hej-microblog' ),
					knownFormat.label
				);
	}

	/**
	 * Returns the help text of the indexing select.
	 *
	 * @return {string} Which plugin decides about the robots tag.
	 */
	function robotsHelp() {
		const other = config.otherSeo;

		if ( other && ! other.count ) {
			return __(
				'No effect on the robots tag, another SEO plugin sets it. Set the indexing there.',
				'hej-microblog'
			);
		}

		if ( other ) {
			return sprintf(
				/* translators: %s: name of the SEO plugin, or a list of names. */
				_n(
					'No effect on the robots tag while %s is active. Set the indexing there.',
					'No effect on the robots tag while %s are active. Set the indexing there.',
					other.count,
					'hej-microblog'
				),
				other.names
			);
		}

		return config.seopress
			? __(
					'Passed to SEOPress. Its option “noindex” of this post also applies.',
					'hej-microblog'
				)
			: __(
					'Whether search engines may index this micro post.',
					'hej-microblog'
				);
	}

	function MicroblogPanel() {
		const data = useSelect( function ( selectStore ) {
			const editor = selectStore( 'core/editor' );
			return {
				postType: editor.getCurrentPostType(),
				postId: editor.getCurrentPostId(),
				format: editor.getEditedPostAttribute( 'format' ) || 'standard',
				blocks: selectStore( 'core/block-editor' ).getBlocks(),
			};
		}, [] );
		const [ meta, setMeta ] = useEntityProp(
			'postType',
			config.postType,
			'meta'
		);

		if (
			config.postType !== data.postType ||
			! PluginDocumentSettingPanel
		) {
			return null;
		}

		const key = config.metaShowExif;
		const value = ( meta && meta[ key ] ) || '';
		const robotsKey = config.metaRobots;
		const robotsValue = ( robotsKey && meta && meta[ robotsKey ] ) || '';
		const missing = missingMainBlocks(
			data.blocks,
			templateFor( data.format )
		);

		return el(
			PluginDocumentSettingPanel,
			{
				name: 'hej-microblog-sidebar',
				title: __( 'Microblog', 'hej-microblog' ),
				className: 'hej-microblog-sidebar',
			},
			el( SelectControl, {
				label: __( 'Show camera data', 'hej-microblog' ),
				help: __(
					'Camera, lens and exposure of the images in this micro post.',
					'hej-microblog'
				),
				value,
				options: [
					{
						value: '',
						label: config.showExif
							? __( 'Default (show)', 'hej-microblog' )
							: __( 'Default (hide)', 'hej-microblog' ),
					},
					{ value: 'show', label: __( 'Show', 'hej-microblog' ) },
					{ value: 'hide', label: __( 'Hide', 'hej-microblog' ) },
				],
				onChange( next ) {
					setMeta( Object.assign( {}, meta, { [ key ]: next } ) );
				},
				__next40pxDefaultSize: true,
				__nextHasNoMarginBottom: true,
			} ),
			robotsKey
				? el( SelectControl, {
						label: __( 'Indexing', 'hej-microblog' ),
						help: robotsHelp(),
						value: robotsValue,
						options: [
							{
								value: '',
								label: robotsDefaultLabel( data.format ),
							},
							{
								value: 'index',
								label: __( 'Index', 'hej-microblog' ),
							},
							{
								value: 'noindex',
								label: __( 'Noindex', 'hej-microblog' ),
							},
						],
						onChange( next ) {
							setMeta(
								Object.assign( {}, meta, {
									[ robotsKey ]: next,
								} )
							);
						},
						__next40pxDefaultSize: true,
						__nextHasNoMarginBottom: true,
					} )
				: null,
			missing.length
				? el(
						'p',
						{ className: 'hej-microblog-sidebar__template' },
						el(
							Button,
							{
								variant: 'secondary',
								__next40pxDefaultSize: true,
								onClick() {
									insertTemplate( data.format );
								},
							},
							__( 'Insert template', 'hej-microblog' )
						)
					)
				: null,
			el( SidebarSlot, {
				fillProps: {
					postId: data.postId,
					postType: data.postType,
					format: data.format,
				},
			} )
		);
	}

	registerPlugin( 'hej-microblog-sidebar', {
		render: MicroblogPanel,
	} );

	/*
	 * 5) Format bar above the editor canvas, outside of the iframe. It is
	 *    rendered through a portal into its own container, inserted before the
	 *    visual (or code) editor. Without that anchor it is not rendered; the
	 *    format selection of the sidebar stays. Both set the same attribute.
	 */
	const FORMAT_BAR_ANCHORS = [
		'.interface-interface-skeleton__content > .editor-visual-editor',
		'.interface-interface-skeleton__content > .editor-text-editor',
	];
	const formats = Array.isArray( config.formats ) ? config.formats : [];

	function findFormatBarAnchor() {
		for ( let i = 0; i < FORMAT_BAR_ANCHORS.length; i++ ) {
			const node = document.querySelector( FORMAT_BAR_ANCHORS[ i ] );
			if ( node && node.parentNode ) {
				return node;
			}
		}
		return null;
	}

	// Container before the anchor, kept in place while the editor re-renders.
	function useFormatBarHost() {
		const [ host, setHost ] = useState( null );

		useEffect( function () {
			let container = null;
			let frame = 0;

			function place() {
				frame = 0;
				const anchor = findFormatBarAnchor();

				if ( ! anchor ) {
					if ( container && container.parentNode ) {
						container.parentNode.removeChild( container );
					}
					setHost( null );
					return;
				}
				if ( ! container ) {
					container = document.createElement( 'div' );
					container.className = 'hej-microblog-format-bar-host';
				}
				if ( anchor.previousElementSibling !== container ) {
					anchor.parentNode.insertBefore( container, anchor );
				}
				setHost( container );
			}

			function schedule() {
				if ( ! frame ) {
					frame = window.requestAnimationFrame( place );
				}
			}

			place();

			const observer = new window.MutationObserver( schedule );
			observer.observe( document.body, {
				childList: true,
				subtree: true,
			} );

			return function () {
				observer.disconnect();
				if ( frame ) {
					window.cancelAnimationFrame( frame );
				}
				if ( container && container.parentNode ) {
					container.parentNode.removeChild( container );
				}
			};
		}, [] );

		return host;
	}

	function FormatBar() {
		const data = useSelect( function ( selectStore ) {
			const editor = selectStore( 'core/editor' );
			return {
				postType: editor.getCurrentPostType(),
				format: editor.getEditedPostAttribute( 'format' ) || 'standard',
			};
		}, [] );
		const host = useFormatBarHost();

		if ( ! host || ! formats.length || config.postType !== data.postType ) {
			return null;
		}

		return createPortal(
			el(
				'div',
				{
					className: 'hej-microblog-format-bar',
					role: 'group',
					'aria-label': __( 'Post format', 'hej-microblog' ),
				},
				formats.map( function ( item ) {
					const active = item.slug === data.format;
					return el(
						'button',
						{
							key: item.slug,
							type: 'button',
							className:
								'hej-microblog-format-bar__chip' +
								( active ? ' is-active' : '' ),
							'aria-pressed': active ? 'true' : 'false',
							onClick() {
								if ( ! active ) {
									dispatch( 'core/editor' ).editPost( {
										format: item.slug,
									} );
								}
							},
						},
						item.icon
							? el( 'span', {
									className: 'hej-microblog-format-bar__icon',
									'aria-hidden': 'true',
									dangerouslySetInnerHTML: {
										__html: item.icon,
									},
								} )
							: null,
						el(
							'span',
							{ className: 'hej-microblog-format-bar__label' },
							item.label
						)
					);
				} )
			),
			host
		);
	}

	if ( 'function' === typeof createPortal && window.MutationObserver ) {
		registerPlugin( 'hej-microblog-format-bar', {
			render: FormatBar,
		} );
	}

	/*
	 * 6) Images and videos: location data status with "Remove location data again",
	 *    "Location from photo" with the location of the post, Fediverse
	 *    notices (held back federation, number of attachments) and
	 *    alternative texts. In the sidebar "Microblog" (through the
	 *    extension slot below) and in the check before publishing; one
	 *    request per area serves all of them. The server removes location
	 *    data on upload and on save; this shows the result.
	 */
	const { Fragment, useMemo } = wp.element;
	const { Notice, Spinner, ToggleControl } = wp.components;
	const PluginPrePublishPanel =
		( wp.editor && wp.editor.PluginPrePublishPanel ) ||
		( wp.editPost && wp.editPost.PluginPrePublishPanel );
	// Only present if ActivityPub is active and federates micro posts.
	const fediverse = config.activitypub || {};
	const locationConfig = config.location || {};
	const GEO = Object.assign(
		{
			latitude: 'geo_latitude',
			longitude: 'geo_longitude',
			address: 'geo_address',
			public: 'geo_public',
		},
		locationConfig.keys || {}
	);
	const ALT_PATTERNS = ( config.altPatterns || [] )
		.map( function ( pattern ) {
			try {
				return new RegExp( pattern, 'i' );
			} catch {
				return null;
			}
		} )
		.filter( Boolean );

	/**
	 * Collects the images of the blocks with their alternative text.
	 *
	 * @param {Array} blocks Blocks.
	 * @param {Array} list   Collected images ({ id, alt }); alt null if unknown.
	 * @return {Array} The list.
	 */
	function collectImages( blocks, list ) {
		( blocks || [] ).forEach( function ( block ) {
			const attrs = block.attributes || {};

			if (
				( 'core/image' === block.name ||
					( 'core/cover' === block.name &&
						'video' !== attrs.backgroundType ) ) &&
				attrs.id
			) {
				list.push( { id: Number( attrs.id ), alt: attrs.alt || '' } );
			}
			if (
				'core/media-text' === block.name &&
				attrs.mediaId &&
				'video' !== attrs.mediaType
			) {
				list.push( {
					id: Number( attrs.mediaId ),
					alt: attrs.mediaAlt || '',
				} );
			}
			if ( 'core/gallery' === block.name ) {
				// Galleries before WordPress 5.9 keep their images in attributes.
				if ( Array.isArray( attrs.images ) && attrs.images.length ) {
					attrs.images.forEach( function ( image ) {
						list.push( {
							id: Number( image.id ),
							alt: image.alt || '',
						} );
					} );
				} else if ( Array.isArray( attrs.ids ) ) {
					attrs.ids.forEach( function ( id ) {
						list.push( { id: Number( id ), alt: null } );
					} );
				}
			}
			collectImages( block.innerBlocks, list );
		} );

		return list;
	}

	/**
	 * Collects the IDs of the videos of the blocks (video blocks, media &
	 * text and cover blocks with a video).
	 *
	 * @param {Array} blocks Blocks.
	 * @param {Array} list   Collected IDs.
	 * @return {Array} The list.
	 */
	function collectVideos( blocks, list ) {
		( blocks || [] ).forEach( function ( block ) {
			const attrs = block.attributes || {};

			if ( 'core/video' === block.name && attrs.id ) {
				list.push( Number( attrs.id ) );
			}
			if (
				'core/media-text' === block.name &&
				attrs.mediaId &&
				'video' === attrs.mediaType
			) {
				list.push( Number( attrs.mediaId ) );
			}
			if (
				'core/cover' === block.name &&
				attrs.id &&
				'video' === attrs.backgroundType
			) {
				list.push( Number( attrs.id ) );
			}
			collectVideos( block.innerBlocks, list );
		} );

		return list;
	}

	function useImages() {
		const state = useSelect( function ( selectStore ) {
			const editor = selectStore( 'core/editor' );
			const blocks = selectStore( 'core/block-editor' ).getBlocks();
			const images = collectImages( blocks, [] ).filter(
				function ( image ) {
					return image.id > 0;
				}
			);
			const videos = collectVideos( blocks, [] ).filter( function ( id ) {
				return id > 0;
			} );

			return {
				images: JSON.stringify( images ),
				videos: videos.join( ',' ),
				featured:
					Number(
						editor.getEditedPostAttribute( 'featured_media' )
					) || 0,
				saving: editor.isSavingPost() && ! editor.isAutosavingPost(),
			};
		}, [] );
		const images = useMemo(
			function () {
				return JSON.parse( state.images );
			},
			[ state.images ]
		);
		const ids = useMemo(
			function () {
				const all = images.map( function ( image ) {
					return image.id;
				} );

				if ( state.featured ) {
					all.unshift( state.featured );
				}

				return all.filter( function ( id, index ) {
					return all.indexOf( id ) === index;
				} );
			},
			[ images, state.featured ]
		);
		const videoIds = useMemo(
			function () {
				return state.videos
					? state.videos.split( ',' ).map( Number )
					: [];
			},
			[ state.videos ]
		);
		// Images and videos are checked; only images count as Fediverse attachments (ids).
		const idList = ids
			.concat( videoIds )
			.filter( function ( id, index, all ) {
				return all.indexOf( id ) === index;
			} )
			.join( ',' );
		const [ items, setItems ] = useState( [] );
		const [ loading, setLoading ] = useState( false );
		const [ version, setVersion ] = useState( 0 );
		const [ wasSaving, setWasSaving ] = useState( false );

		// Reload after saving: the server processes the images on save.
		useEffect(
			function () {
				if ( wasSaving && ! state.saving ) {
					setVersion( function ( value ) {
						return value + 1;
					} );
				}
				setWasSaving( state.saving );
			},
			// Only a change of state.saving counts; wasSaving is its previous value.
			// eslint-disable-next-line react-hooks/exhaustive-deps
			[ state.saving ]
		);

		useEffect(
			function () {
				if ( ! idList || ! config.gpsPath ) {
					setItems( [] );
					return undefined;
				}

				let active = true;
				setLoading( true );

				wp.apiFetch( {
					path:
						config.gpsPath + '?ids=' + encodeURIComponent( idList ),
				} )
					.then( function ( response ) {
						if ( active ) {
							setItems(
								Array.isArray( response ) ? response : []
							);
						}
					} )
					.catch( function () {
						if ( active ) {
							setItems( [] );
						}
					} )
					.finally( function () {
						if ( active ) {
							setLoading( false );
						}
					} );

				return function () {
					active = false;
				};
			},
			[ idList, version ]
		);

		function strip( id ) {
			return wp
				.apiFetch( {
					path: config.gpsPath + '/' + id + '/strip',
					method: 'POST',
				} )
				.then( function ( item ) {
					setItems( function ( current ) {
						return current.map( function ( entry ) {
							return entry.id === item.id ? item : entry;
						} );
					} );
				} );
		}

		return {
			images,
			ids,
			items,
			gpsItems: items.filter( function ( item ) {
				return item.supported;
			} ),
			// Videos in formats the plugin cannot check (WebM, Ogg …).
			uncheckedVideos: items.filter( function ( item ) {
				return ! item.supported && videoIds.indexOf( item.id ) >= 0;
			} ),
			loading,
			strip,
		};
	}

	function StripButton( { id, strip } ) {
		const [ busy, setBusy ] = useState( false );
		const [ error, setError ] = useState( '' );

		return el(
			'span',
			{ className: 'hej-microblog-gps__action' },
			el(
				Button,
				{
					variant: 'secondary',
					size: 'small',
					isBusy: busy,
					disabled: busy,
					onClick() {
						setBusy( true );
						setError( '' );
						strip( id )
							.catch( function ( response ) {
								setError(
									( response && response.message ) ||
										__(
											'The request failed.',
											'hej-microblog'
										)
								);
							} )
							.finally( function () {
								setBusy( false );
							} );
					},
				},
				__( 'Remove location data again', 'hej-microblog' )
			),
			error
				? el(
						'span',
						{ className: 'hej-microblog-gps__reason' },
						error
					)
				: null
		);
	}

	function ImageList( { items, strip } ) {
		return el(
			'ul',
			{ className: 'hej-microblog-gps-list' },
			items.map( function ( item ) {
				return el(
					'li',
					{
						key: item.id,
						className:
							'hej-microblog-gps hej-microblog-gps--' +
							( item.status || 'unchecked' ),
					},
					el(
						'span',
						{ className: 'hej-microblog-gps__file' },
						item.filename
					),
					el(
						'span',
						{ className: 'hej-microblog-gps__status' },
						item.status_label
					),
					'failed' === item.status && item.reason_message
						? el(
								'span',
								{ className: 'hej-microblog-gps__reason' },
								item.reason_message
							)
						: null,
					'failed' === item.status || 'pending' === item.status
						? el( StripButton, { id: item.id, strip } )
						: null
				);
			} )
		);
	}

	function failedNames( items ) {
		return items
			.filter( function ( item ) {
				return 'failed' === item.status;
			} )
			.map( function ( item ) {
				return item.filename;
			} );
	}

	/**
	 * Whether ActivityPub is active and federates micro posts.
	 *
	 * @return {boolean} Whether micro posts are federated.
	 */
	function federates() {
		return !! ( fediverse.active && fediverse.supported );
	}

	/**
	 * Whether federation waits for clean images (micro posts federated,
	 * option on).
	 *
	 * @return {boolean} Whether the notice applies.
	 */
	function holdsFederation() {
		return federates() && !! fediverse.hold;
	}

	function holdNotice() {
		return el(
			Notice,
			{ status: 'warning', isDismissible: false },
			__(
				'This micro post is not federated until the location data is removed from all images and videos. Remove it and save again.',
				'hej-microblog'
			)
		);
	}

	/**
	 * Quiet note about videos whose format the plugin cannot check, or null.
	 *
	 * @param {Array} videos REST items of these videos.
	 * @return {Object|null} Element.
	 */
	function uncheckedVideosNote( videos ) {
		if ( ! videos.length ) {
			return null;
		}

		return el(
			'p',
			{ className: 'hej-microblog-gps-panel__note' },
			sprintf(
				/* translators: %s: comma-separated file names */
				__(
					'HEJ Microblog cannot check videos in this format for location data: %s',
					'hej-microblog'
				),
				videos
					.map( function ( item ) {
						return item.filename;
					} )
					.join( ', ' )
			)
		);
	}

	/**
	 * Normalizes a text or file name like the server (Media\AltText).
	 *
	 * @param {string} text Text.
	 * @return {string} Lower case, without extension, separators as spaces.
	 */
	function normalizeName( text ) {
		return String( text || '' )
			.toLowerCase()
			.trim()
			.replace( /\.(jpe?g|png|webp|gif|heic|heif|avif|tiff?)$/, '' )
			.replace( /[\s._-]+/g, ' ' )
			.trim();
	}

	function altNeedsAttention( alt, filename, title ) {
		const normalized = normalizeName( alt );

		if ( '' === normalized ) {
			return true;
		}

		if (
			[ filename, title ].some( function ( name ) {
				return name && normalizeName( name ) === normalized;
			} )
		) {
			return true;
		}

		return ALT_PATTERNS.some( function ( pattern ) {
			return pattern.test( normalized );
		} );
	}

	/**
	 * Returns the file names of images whose alternative text is missing or
	 * looks like a file name.
	 *
	 * @param {Array} images Images of the blocks ({ id, alt }).
	 * @param {Array} items  Responses of the server (file name, title).
	 * @return {string[]} File names (or "#ID" before the response).
	 */
	function altProblems( images, items ) {
		const byId = {};
		const seen = {};

		items.forEach( function ( item ) {
			byId[ item.id ] = item;
		} );

		return images
			.filter( function ( image ) {
				const item = byId[ image.id ];
				const key = image.id + '|' + image.alt;

				if ( null === image.alt || seen[ key ] ) {
					return false;
				}
				seen[ key ] = true;

				return altNeedsAttention(
					image.alt,
					item ? item.filename : '',
					item ? item.title : ''
				);
			} )
			.map( function ( image ) {
				const item = byId[ image.id ];
				return ( item && item.filename ) || '#' + image.id;
			} );
	}

	function AltNotice( { names } ) {
		if ( ! names.length ) {
			return null;
		}

		return el(
			Fragment,
			null,
			el(
				Notice,
				{ status: 'warning', isDismissible: false },
				sprintf(
					/* translators: %s: comma-separated file names */
					__(
						'Alternative text missing or looks like a file name: %s',
						'hej-microblog'
					),
					names.join( ', ' )
				)
			),
			el(
				'p',
				{ className: 'hej-microblog-alt__help' },
				federates()
					? __(
							'Describe what the image shows (image block → Alternative text). Screen readers read it, and the Fediverse shows it as image description.',
							'hej-microblog'
						)
					: __(
							'Describe what the image shows (image block → Alternative text). Screen readers read it to people who cannot see the image.',
							'hej-microblog'
						)
			)
		);
	}

	/**
	 * Returns the notice about the number of federated images, or null.
	 *
	 * @param {number} count Number of images of the post.
	 * @return {?Object} Notice.
	 */
	function attachmentsNotice( count ) {
		const max = Number( fediverse.maxAttachments );

		if ( ! federates() || isNaN( max ) || count <= max ) {
			return null;
		}

		return el(
			Notice,
			{ status: 'info', isDismissible: false },
			0 === max
				? __( 'No images are shown in the Fediverse.', 'hej-microblog' )
				: sprintf(
						/* translators: %d: maximum number of images. */
						_n(
							'Only the first %d image is shown in the Fediverse.',
							'Only the first %d images are shown in the Fediverse.',
							max,
							'hej-microblog'
						),
						max
					)
		);
	}

	function LocationSection( { items } ) {
		const postId = useSelect( function ( selectStore ) {
			return selectStore( 'core/editor' ).getCurrentPostId();
		}, [] );
		const [ meta, setMeta ] = useEntityProp(
			'postType',
			config.postType,
			'meta'
		);
		const [ choice, setChoice ] = useState( 0 );
		const [ busy, setBusy ] = useState( false );
		const [ error, setError ] = useState( '' );
		const [ message, setMessage ] = useState( '' );

		if ( ! locationConfig.ui || ! locationConfig.meta || ! meta ) {
			return null;
		}

		const latitude = meta[ GEO.latitude ] || '';
		const longitude = meta[ GEO.longitude ] || '';
		const address = meta[ GEO.address ] || '';
		const isPublic = 1 === Number( meta[ GEO.public ] );
		const hasLocation =
			'' !== address || ( '' !== latitude && '' !== longitude );
		const photos = items.filter( function ( item ) {
			return item.has_coordinates;
		} );
		// The REST route refuses as well: HEJ Location set this location.
		const refusal = photos.length ? locationConfig.photoRefusal || '' : '';
		const candidates = refusal ? [] : photos;
		const selected =
			candidates.find( function ( item ) {
				return item.id === choice;
			} ) || candidates[ 0 ];

		function edit( values ) {
			setMeta( Object.assign( {}, meta, values ) );
		}

		function takeLocation() {
			if ( ! selected ) {
				return;
			}

			setBusy( true );
			setError( '' );
			setMessage( '' );

			wp.apiFetch( {
				path:
					locationConfig.path + '/' + postId + '/location-from-image',
				method: 'POST',
				data: { attachment_id: selected.id },
			} )
				.then( function ( values ) {
					// Same values as stored, so the editor does not overwrite them on save.
					edit( {
						[ GEO.latitude ]: values.latitude,
						[ GEO.longitude ]: values.longitude,
						[ GEO.address ]: values.address,
						[ GEO.public ]: Number( values.public ) ? 1 : 0,
					} );
					setMessage(
						Number( values.public )
							? ''
							: __(
									'The location is private until you show it publicly.',
									'hej-microblog'
								)
					);
				} )
				.catch( function ( response ) {
					setError(
						( response && response.message ) ||
							__( 'The request failed.', 'hej-microblog' )
					);
				} )
				.finally( function () {
					setBusy( false );
				} );
		}

		function candidateLabel( item ) {
			return item.place_label
				? sprintf(
						/* translators: 1: file name, 2: place name, e.g. "Jena, Thüringen, Deutschland". */
						__( '%1$s (%2$s)', 'hej-microblog' ),
						item.filename,
						item.place_label
					)
				: item.filename;
		}

		let current;
		if ( '' !== address ) {
			current = address;
		} else if ( hasLocation ) {
			current = __( 'Coordinates set', 'hej-microblog' );
		} else {
			current = __( 'No location', 'hej-microblog' );
		}

		return el(
			'div',
			{ className: 'hej-microblog-gps-panel hej-microblog-location' },
			el(
				'h3',
				{ className: 'hej-microblog-gps-panel__title' },
				__( 'Location', 'hej-microblog' )
			),
			el(
				'p',
				{ className: 'hej-microblog-location__current' },
				current
			),
			hasLocation
				? el( ToggleControl, {
						label: __( 'Show location publicly', 'hej-microblog' ),
						checked: isPublic,
						onChange( next ) {
							setMessage( '' );
							edit( { [ GEO.public ]: next ? 1 : 0 } );
						},
						__nextHasNoMarginBottom: true,
					} )
				: null,
			candidates.length > 1
				? el( SelectControl, {
						label: __( 'Photo or video', 'hej-microblog' ),
						value: String( selected.id ),
						options: candidates.map( function ( item ) {
							return {
								value: String( item.id ),
								label: candidateLabel( item ),
							};
						} ),
						onChange( next ) {
							setChoice( Number( next ) );
						},
						__next40pxDefaultSize: true,
						__nextHasNoMarginBottom: true,
					} )
				: null,
			1 === candidates.length
				? el(
						'p',
						{ className: 'hej-microblog-location__source' },
						candidateLabel( candidates[ 0 ] )
					)
				: null,
			candidates.length
				? el(
						Button,
						{
							variant: 'secondary',
							isBusy: busy,
							disabled: busy,
							__next40pxDefaultSize: true,
							onClick: takeLocation,
						},
						__(
							'Use location from photo or video',
							'hej-microblog'
						)
					)
				: null,
			refusal
				? el(
						'p',
						{ className: 'hej-microblog-location__message' },
						refusal
					)
				: null,
			hasLocation
				? el(
						Button,
						{
							variant: 'tertiary',
							isDestructive: true,
							__next40pxDefaultSize: true,
							onClick() {
								setMessage( '' );
								// null deletes the meta when the post is saved.
								edit( {
									[ GEO.latitude ]: null,
									[ GEO.longitude ]: null,
									[ GEO.address ]: null,
									[ GEO.public ]: null,
								} );
							},
						},
						__( 'Remove location', 'hej-microblog' )
					)
				: null,
			message
				? el(
						'p',
						{ className: 'hej-microblog-location__message' },
						message
					)
				: null,
			error
				? el( Notice, { status: 'error', isDismissible: false }, error )
				: null
		);
	}

	function GpsSection( { data } ) {
		const items = data.gpsItems;

		if (
			! items.length &&
			! data.uncheckedVideos.length &&
			! data.loading
		) {
			return null;
		}

		const failed = failedNames( items );

		return el(
			'div',
			{ className: 'hej-microblog-gps-panel' },
			el(
				'h3',
				{ className: 'hej-microblog-gps-panel__title' },
				__( 'Location data in images and videos', 'hej-microblog' )
			),
			failed.length
				? el(
						Notice,
						{ status: 'error', isDismissible: false },
						sprintf(
							/* translators: %s: comma-separated file names */
							__(
								'Location data could not be removed from: %s',
								'hej-microblog'
							),
							failed.join( ', ' )
						)
					)
				: null,
			failed.length && holdsFederation() ? holdNotice() : null,
			el( ImageList, { items, strip: data.strip } ),
			uncheckedVideosNote( data.uncheckedVideos ),
			data.loading ? el( Spinner ) : null
		);
	}

	function ImagesSidebar() {
		const data = useImages();
		const alt = altProblems( data.images, data.items );
		const attachments = attachmentsNotice( data.ids.length );

		return el(
			Fragment,
			null,
			el( LocationSection, { items: data.items } ),
			attachments
				? el(
						'div',
						{
							className:
								'hej-microblog-gps-panel hej-microblog-fediverse',
						},
						el(
							'h3',
							{ className: 'hej-microblog-gps-panel__title' },
							__( 'Fediverse', 'hej-microblog' )
						),
						attachments
					)
				: null,
			alt.length
				? el(
						'div',
						{
							className:
								'hej-microblog-gps-panel hej-microblog-alt',
						},
						el(
							'h3',
							{ className: 'hej-microblog-gps-panel__title' },
							__( 'Alternative text', 'hej-microblog' )
						),
						el( AltNotice, { names: alt } )
					)
				: null,
			el( GpsSection, { data } )
		);
	}

	function GpsPrePublish( { data } ) {
		const items = data.gpsItems;

		if ( ! items.length && ! data.uncheckedVideos.length ) {
			return null;
		}

		const failed = failedNames( items );
		const unchecked = items.filter( function ( item ) {
			return ! item.status || 'pending' === item.status;
		} );
		let message;

		if ( failed.length && holdsFederation() ) {
			message = holdNotice();
		} else if ( failed.length ) {
			message = el(
				Notice,
				{ status: 'error', isDismissible: false },
				federates()
					? __(
							'Location data could not be removed from some images or videos. ActivityPub can federate the post right after publishing: other servers would receive the location.',
							'hej-microblog'
						)
					: __(
							'Location data could not be removed from some images or videos. Anyone who downloads the published files can read the location.',
							'hej-microblog'
						)
			);
		} else if ( unchecked.length ) {
			message = el(
				'p',
				null,
				__(
					'Some images or videos were not checked yet. Their location data is removed when the post is published.',
					'hej-microblog'
				)
			);
		} else if ( items.length ) {
			message = el(
				'p',
				null,
				__(
					'The images and videos contain no location data.',
					'hej-microblog'
				)
			);
		} else {
			message = null;
		}

		return el(
			PluginPrePublishPanel,
			{
				title: __(
					'Location data in images and videos',
					'hej-microblog'
				),
				initialOpen: failed.length > 0,
				className: 'hej-microblog-gps-prepublish',
			},
			message,
			failed.length || unchecked.length
				? el( ImageList, { items, strip: data.strip } )
				: null,
			uncheckedVideosNote( data.uncheckedVideos )
		);
	}

	function ImagesPrePublish() {
		const postType = useSelect( function ( selectStore ) {
			return selectStore( 'core/editor' ).getCurrentPostType();
		}, [] );
		const data = useImages();

		if ( config.postType !== postType ) {
			return null;
		}

		const alt = altProblems( data.images, data.items );
		const attachments = attachmentsNotice( data.ids.length );

		return el(
			Fragment,
			null,
			el( GpsPrePublish, { data } ),
			attachments
				? el(
						PluginPrePublishPanel,
						{
							title: __( 'Fediverse', 'hej-microblog' ),
							initialOpen: true,
							className: 'hej-microblog-fediverse-prepublish',
						},
						attachments
					)
				: null,
			alt.length
				? el(
						PluginPrePublishPanel,
						{
							title: __( 'Alternative text', 'hej-microblog' ),
							initialOpen: true,
							className: 'hej-microblog-alt-prepublish',
						},
						el( AltNotice, { names: alt } )
					)
				: null
		);
	}

	registerPlugin( 'hej-microblog-gps', {
		render() {
			return el( SidebarFill, null, function () {
				return el( ImagesSidebar );
			} );
		},
	} );

	if ( PluginPrePublishPanel ) {
		registerPlugin( 'hej-microblog-gps-prepublish', {
			render: ImagesPrePublish,
		} );
	}

	/*
	 * 7) Extension API for later stages and integrations:
	 *
	 *     const { SidebarFill } = window.hejmicroblog.editor;
	 *     wp.plugins.registerPlugin( 'my-micro-addon', {
	 *         render: () => wp.element.createElement( SidebarFill, null, ( { postId, format } ) => … ),
	 *     } );
	 *
	 * Scripts that use it depend on the handle hejmicroblog-editor.
	 */
	window.hejmicroblog = window.hejmicroblog || {};
	window.hejmicroblog.editor = Object.freeze( {
		SidebarFill,
		templates,
		formats,
		insertTemplate,
	} );
} )( window.wp, window.hejmicroblogEditorConfig );
