/**
 * Takes the WordPress.org screenshots of HEJ Microblog with Playwright (Chromium).
 *
 * Started by bin/screenshots/run.sh, which starts the Playground and passes:
 *   HEJ_SHOTS_URL   Site URL with trailing slash.
 *   HEJ_SHOTS_USER  Login of the admin (Playground: admin).
 *   HEJ_SHOTS_PASS  Its password (Playground: password).
 *   HEJ_SHOTS_RAW   Folder for the full-resolution PNGs (2560 x 1920).
 *   HEJ_SHOTS_ONLY  Optional, e.g. "1,4": only these screenshots.
 *
 * Besides the screenshots it saves crops of the menu icon in its three states (normal, hover,
 * current) as menu-icon-*.png into the raw folder, to check them by eye; they are not published.
 *
 * Shrinking and optimising (ImageMagick, pngquant) is done by run.sh.
 */

import { chromium } from '@playwright/test';
import { mkdir } from 'node:fs/promises';
import path from 'node:path';

const base = process.env.HEJ_SHOTS_URL;
const user = process.env.HEJ_SHOTS_USER;
const pass = process.env.HEJ_SHOTS_PASS;
const raw = process.env.HEJ_SHOTS_RAW;
const only = ( process.env.HEJ_SHOTS_ONLY || '' )
	.split( ',' )
	.filter( Boolean )
	.map( Number );

if ( ! base || ! user || ! pass || ! raw ) {
	throw new Error( 'HEJ_SHOTS_URL, _USER, _PASS and _RAW are required.' );
}

// Notices of WordPress itself are not what the screenshots are about; the plugin's stay.
const adminCss = `
	.notice:not([class*="hej-microblog"]), .update-nag, #wp-admin-bar-updates, #wp-admin-bar-comments,
	#wp-admin-bar-new-content, #screen-meta-links, #footer-upgrade { display: none !important; }
`;

await mkdir( raw, { recursive: true } );

const browser = await chromium.launch();
const context = await browser.newContext( {
	viewport: { width: 1280, height: 960 },
	deviceScaleFactor: 2,
	locale: 'en-US',
	timezoneId: 'UTC',
	colorScheme: 'light',
	reducedMotion: 'reduce',
} );
const page = await context.newPage();

/**
 * Waits until every image on the page has loaded and the fonts are ready.
 */
async function settled() {
	await page.waitForLoadState( 'networkidle' );
	await page.evaluate( async () => {
		await document.fonts.ready;
		await Promise.all(
			Array.from( document.images ).map( ( image ) => {
				image.loading = 'eager';
				return image.complete
					? null
					: new Promise( ( resolve ) => {
							image.addEventListener( 'load', resolve );
							image.addEventListener( 'error', resolve );
						} );
			} )
		);
	} );
	await page.waitForTimeout( 400 );
}

/**
 * Saves one screenshot.
 *
 * @param {number} n Number of the screenshot.
 */
async function shot( n ) {
	await settled();
	await page.screenshot( {
		path: path.join( raw, `screenshot-${ n }.png` ),
	} );
	// eslint-disable-next-line no-console -- Progress output of a CLI script.
	console.log( `screenshot-${ n }.png` );
}

/**
 * Opens an admin page with the notices hidden.
 *
 * @param {string} url Path below the site URL.
 */
async function admin( url ) {
	await page.goto( base + url, { waitUntil: 'load' } );
	await page.addStyleTag( { content: adminCss } );
}

/**
 * Opens a front-end page.
 *
 * @param {string} url Full URL.
 */
async function front( url ) {
	await page.goto( url, { waitUntil: 'load' } );
}

/**
 * Scrolls an element to a given distance from the top of the viewport.
 *
 * @param {import('@playwright/test').Locator} locator Element.
 * @param {number}                             offset  Pixels above it.
 */
async function top( locator, offset ) {
	await locator.first().waitFor();
	await locator.first().evaluate( ( element, gap ) => {
		window.scrollTo(
			0,
			element.getBoundingClientRect().top + window.scrollY - gap
		);
	}, offset );
}

/**
 * Prepares the block editor: no welcome guide or tips, settings sidebar on the post tab, only
 * the panels that matter next to "Microblog", which is open.
 *
 * @param {boolean} sidebar Whether the settings sidebar is open.
 */
async function editor( sidebar ) {
	await page.waitForFunction( () =>
		window.wp?.data?.select( 'core/editor' )?.getCurrentPostId()
	);
	await page.evaluate( ( open ) => {
		const { dispatch, select } = window.wp.data;
		const preferences = dispatch( 'core/preferences' );
		preferences.set( 'core/edit-post', 'welcomeGuide', false );
		preferences.set( 'core', 'enableChoosePatternModal', false );
		preferences.set( 'core', 'distractionFree', false );
		preferences.set( 'core', 'fixedToolbar', false );
		if ( open ) {
			dispatch( 'core/edit-post' ).openGeneralSidebar(
				'edit-post/document'
			);
		} else {
			dispatch( 'core/edit-post' ).closeGeneralSidebar();
		}
		const editorStore = dispatch( 'core/editor' );
		for ( const panel of [
			'post-excerpt',
			'discussion-panel',
			'post-link',
			'template',
			'featured-image',
			'page-attributes',
		] ) {
			if ( select( 'core/editor' ).isEditorPanelEnabled( panel ) ) {
				editorStore.toggleEditorPanelEnabled( panel );
			}
		}
		const microblog = 'hej-microblog-sidebar/hej-microblog-sidebar';
		if ( ! select( 'core/editor' ).isEditorPanelOpened( microblog ) ) {
			editorStore.toggleEditorPanelOpened( microblog );
		}
	}, sidebar );
	// A guide or modal that was already open.
	await page.keyboard.press( 'Escape' );
	await page.locator( '.hej-microblog-format-bar' ).waitFor();
}

/**
 * The block editor canvas (iframe).
 *
 * @return {import('@playwright/test').FrameLocator} Canvas.
 */
function canvas() {
	return page.frameLocator( 'iframe[name="editor-canvas"]' );
}

// Log in.
await page.goto( base + 'wp-login.php', { waitUntil: 'networkidle' } );
await page.fill( '#user_login', user );
await page.fill( '#user_pass', pass );
await Promise.all( [
	page.waitForNavigation( { waitUntil: 'networkidle' } ),
	page.click( '#wp-submit' ),
] );

// The micro posts of the seed, newest first, to find them by format and text.
const response = await page.request.get(
	base +
		'wp-json/wp/v2/hejmicroblog?per_page=50&_fields=id,link,format,content'
);
const posts = await response.json();

/**
 * Finds a micro post of the seed.
 *
 * @param {string} format Post format.
 * @param {string} text   Part of its text.
 * @return {{id: number, link: string}} Post.
 */
function find( format, text ) {
	const post = posts.find(
		( item ) =>
			item.format === format && item.content.rendered.includes( text )
	);
	if ( ! post ) {
		throw new Error( `No ${ format } micro post with "${ text }".` );
	}
	return post;
}

const steps = {
	// 1. A new status post in the block editor, with the format bar above the canvas.
	1: async () => {
		await admin( 'wp-admin/post-new.php?post_type=hejmicroblog' );
		await editor( true );
		const paragraph = canvas()
			.locator( '[data-type="core/paragraph"]' )
			.first();
		await paragraph.click();
		await page.keyboard.type(
			'Watching the first snow of the season from the kitchen window. The cat is less impressed than I am.',
			{ delay: 8 }
		);
		// No block selected: no block toolbar over the text, and the sidebar shows the post tab
		// with the panel "Microblog" instead of the paragraph settings.
		await page.evaluate( () =>
			window.wp.data.dispatch( 'core/block-editor' ).clearSelectedBlock()
		);
		await page
			.locator( '.editor-sidebar__panel-tabs [role="tab"]' )
			.first()
			.click();
		await page.locator( '.hej-microblog-sidebar' ).waitFor();
		await page.mouse.move( 1140, 900 );
		await page.evaluate( () =>
			window.wp.data.dispatch( 'core/block-editor' ).clearSelectedBlock()
		);
		await page.waitForFunction(
			() =>
				! window.wp.data
					.select( 'core/block-editor' )
					.getSelectedBlockClientId() &&
				! document.querySelector( '.block-editor-block-toolbar' )
		);
		await shot( 1 );
	},

	// 2. An image post: sidebar "Microblog" with "Location data removed".
	2: async () => {
		const post = find( 'image', 'First real hike' );
		await admin( `wp-admin/post.php?post=${ post.id }&action=edit` );
		await editor( true );
		const list = page.locator( '.hej-microblog-gps-list' );
		await list.waitFor();
		await page
			.locator( '.hej-microblog-sidebar' )
			.evaluate( ( panel ) =>
				panel.scrollIntoView( { block: 'start' } )
			);
		await page.mouse.move( 640, 900 );
		await shot( 2 );
	},

	// 3. The archive /micro/ with several formats.
	3: async () => {
		await front( base + 'micro/' );
		await settled();
		await top( page.locator( '.hej-microblog-feed' ), 24 );
		// The page goes on below the fold: entries that would be cut off are hidden, so the
		// picture ends after a whole entry.
		await page.evaluate( () => {
			let cut = false;
			for ( const entry of document.querySelectorAll(
				'.hej-microblog-feed .hej-microblog-entry'
			) ) {
				cut =
					cut ||
					entry.getBoundingClientRect().bottom >
						window.innerHeight - 24;
				if ( cut ) {
					entry.style.visibility = 'hidden';
				}
			}
		} );
		await shot( 3 );
	},

	// 4. A gallery post with the slider.
	4: async () => {
		const post = find( 'gallery', 'coast path' );
		await front( post.link );
		const slider = page.locator( '[data-hej-microblog-slider]' );
		await top( slider, 120 );
		// The second slide, so the counter and the dots show that it is a slider.
		await slider.locator( '[data-hej-microblog-slider-next]' ).click();
		await page.waitForFunction( () =>
			document
				.querySelector( '.hej-microblog-slider__counter' )
				?.textContent.startsWith( '2' )
		);
		await page.mouse.move( 1200, 900 );
		await shot( 4 );
	},

	// 5. A single image post with its camera data.
	5: async () => {
		const post = find( 'image', 'perfectly still' );
		await front( post.link );
		await page.locator( '.hej-microblog-camera' ).first().waitFor();
		await shot( 5 );
	},

	// 6. The admin list with the format column and filter; the menu item is current.
	6: async () => {
		await admin( 'wp-admin/edit.php?post_type=hejmicroblog' );
		// Not over a row, which would show its action links.
		await page.mouse.move( 640, 110 );
		await shot( 6 );
		await page
			.locator( '#menu-posts-hejmicroblog' )
			.screenshot( { path: path.join( raw, 'menu-icon-current.png' ) } );
	},

	// 7. Settings → Microblog, tab "General" (the page opens on it).
	7: async () => {
		await admin( 'wp-admin/options-general.php?page=hej-microblog' );
		await page
			.locator( '.nav-tab[aria-current="page"]', { hasText: 'General' } )
			.waitFor();
		await page.mouse.move( 900, 900 );
		await shot( 7 );
	},
};

for ( const [ n, step ] of Object.entries( steps ) ) {
	if ( only.length && ! only.includes( Number( n ) ) ) {
		continue;
	}
	await step();
}

// The menu icon in its other states, painted by svg-painter.js (checked by eye, not published).
if ( ! only.length ) {
	await admin( 'wp-admin/index.php' );
	await settled();
	const item = page.locator( '#menu-posts-hejmicroblog' );
	await page.mouse.move( 900, 900 );
	await item.screenshot( {
		path: path.join( raw, 'menu-icon-normal.png' ),
	} );
	await item.locator( '> a' ).hover();
	await page.waitForTimeout( 300 );
	await item.screenshot( { path: path.join( raw, 'menu-icon-hover.png' ) } );
}

await browser.close();
