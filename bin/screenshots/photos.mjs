/**
 * Draws the plain landscape illustrations used as photos in the WordPress.org screenshots.
 *
 * Started by bin/screenshots/run.sh only when .cache/screenshots/photos/ holds no photos of its
 * own. Each scene is an SVG (sky gradient, layered ridges, sun, water, trees) rendered by Chromium
 * and saved as JPEG; run.sh then writes invented camera and GPS data into the files with exiftool.
 *
 *   node bin/screenshots/photos.mjs <folder>
 *
 * Ridges come from a seeded pseudo-random generator, so every run draws the same pictures.
 */

import { chromium } from '@playwright/test';
import { mkdir } from 'node:fs/promises';
import path from 'node:path';

const out = process.argv[ 2 ];

if ( ! out ) {
	throw new Error( 'Usage: node bin/screenshots/photos.mjs <folder>' );
}

const WIDTH = 2400;
const HEIGHT = 1600;

/**
 * Small deterministic generator (Park-Miller).
 *
 * @param {number} seed Seed, 1 or more.
 * @return {() => number} Returns numbers in [0, 1).
 */
function random( seed ) {
	let state = seed % 2147483647;
	return () => {
		state = ( state * 16807 ) % 2147483647;
		return ( state - 1 ) / 2147483646;
	};
}

/**
 * A ridge line as a closed path down to the bottom edge.
 *
 * @param {() => number} rnd    Random generator.
 * @param {number}       base   Mean height of the ridge (y).
 * @param {number}       amp    Height of the peaks.
 * @param {number}       steps  Number of points.
 * @param {boolean}      smooth Rounded hills instead of peaks.
 * @return {string} SVG path data.
 */
function ridge( rnd, base, amp, steps, smooth ) {
	const points = [];
	for ( let i = 0; i <= steps; i++ ) {
		const x = ( WIDTH * i ) / steps;
		const y = base - amp * ( 0.35 + 0.65 * rnd() );
		points.push( [ x, y ] );
	}
	let d = `M0 ${ HEIGHT } L${ points[ 0 ][ 0 ] } ${ points[ 0 ][ 1 ] }`;
	for ( let i = 1; i < points.length; i++ ) {
		const [ x, y ] = points[ i ];
		if ( smooth ) {
			const [ px, py ] = points[ i - 1 ];
			const mx = ( px + x ) / 2;
			d += ` C${ mx } ${ py } ${ mx } ${ y } ${ x } ${ y }`;
		} else {
			d += ` L${ x } ${ y }`;
		}
	}
	return `${ d } L${ WIDTH } ${ HEIGHT } Z`;
}

/**
 * A row of pine trees along a line.
 *
 * @param {() => number} rnd   Random generator.
 * @param {number}       y     Foot of the trees.
 * @param {number}       size  Height of the trees.
 * @param {string}       color Fill.
 * @return {string} SVG elements.
 */
function trees( rnd, y, size, color ) {
	let svg = '';
	for ( let x = -40; x < WIDTH + 40; x += size * ( 0.28 + 0.3 * rnd() ) ) {
		const h = size * ( 0.6 + 0.5 * rnd() );
		const w = h * 0.32;
		svg += `<path d="M${ x } ${ y - h } L${ x + w } ${ y } L${ x - w } ${ y } Z" fill="${ color }"/>`;
	}
	return (
		svg +
		`<rect x="0" y="${ y - 2 }" width="${ WIDTH }" height="${ HEIGHT - y + 2 }" fill="${ color }"/>`
	);
}

/**
 * One scene as SVG.
 *
 * @param {Object} scene Scene settings.
 * @return {string} SVG document.
 */
function draw( scene ) {
	const rnd = random( scene.seed );
	const horizon = scene.horizon ?? HEIGHT * 0.62;
	let body = '';

	if ( scene.sun ) {
		const [ cx, cy, r, color ] = scene.sun;
		body += `<circle cx="${ cx }" cy="${ cy }" r="${ r * 2.4 }" fill="${ color }" opacity="0.18"/>`;
		body += `<circle cx="${ cx }" cy="${ cy }" r="${ r }" fill="${ color }"/>`;
	}

	for ( const layer of scene.layers ) {
		body += `<path d="${ ridge(
			rnd,
			layer.base,
			layer.amp,
			layer.steps,
			layer.smooth
		) }" fill="${ layer.color }"/>`;
	}

	if ( scene.water ) {
		body += `<rect x="0" y="${ horizon }" width="${ WIDTH }" height="${
			HEIGHT - horizon
		}" fill="url(#water)"/>`;
		for ( let i = 0; i < 26; i++ ) {
			const y = horizon + 30 + rnd() * ( HEIGHT - horizon - 60 );
			const x = rnd() * WIDTH;
			body += `<rect x="${ x }" y="${ y }" width="${
				80 + rnd() * 260
			}" height="4" rx="2" fill="#ffffff" opacity="${
				0.12 + rnd() * 0.18
			}"/>`;
		}
	}

	if ( scene.trees ) {
		body += trees(
			rnd,
			scene.trees[ 0 ],
			scene.trees[ 1 ],
			scene.trees[ 2 ]
		);
	}

	const [ skyTop, skyBottom ] = scene.sky;
	const [ waterTop, waterBottom ] = scene.waterColors ?? [
		skyBottom,
		skyTop,
	];

	return `<svg xmlns="http://www.w3.org/2000/svg" width="${ WIDTH }" height="${ HEIGHT }" viewBox="0 0 ${ WIDTH } ${ HEIGHT }">
		<defs>
			<linearGradient id="sky" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="${ skyTop }"/><stop offset="1" stop-color="${ skyBottom }"/></linearGradient>
			<linearGradient id="water" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="${ waterTop }"/><stop offset="1" stop-color="${ waterBottom }"/></linearGradient>
		</defs>
		<rect width="${ WIDTH }" height="${ HEIGHT }" fill="url(#sky)"/>
		${ body }
	</svg>`;
}

// File name, then the scene. Names say what the picture shows; seed.php refers to them.
const scenes = {
	'lake-morning': {
		seed: 11,
		sky: [ '#9cc3e4', '#f7dcc0' ],
		sun: [ 1640, 520, 90, '#fff3d6' ],
		layers: [
			{ base: 760, amp: 360, steps: 9, color: '#8ea3bd' },
			{ base: 900, amp: 260, steps: 12, color: '#61789a' },
			{ base: 1000, amp: 120, steps: 18, color: '#3e5674', smooth: true },
		],
		water: true,
		horizon: 990,
		waterColors: [ '#c9d6e3', '#6f88a8' ],
	},
	'coast-cliffs': {
		seed: 23,
		sky: [ '#7fb2d9', '#dcecf4' ],
		sun: [ 560, 360, 70, '#ffffff' ],
		layers: [
			{ base: 820, amp: 80, steps: 6, color: '#9fb6c4', smooth: true },
		],
		water: true,
		horizon: 820,
		waterColors: [ '#5b93b8', '#1f4f73' ],
		trees: null,
	},
	'coast-dunes': {
		seed: 31,
		sky: [ '#a9cfe8', '#f3ead8' ],
		layers: [
			{ base: 980, amp: 70, steps: 5, color: '#4f86ad', smooth: true },
			{ base: 1180, amp: 160, steps: 6, color: '#e2c99b', smooth: true },
			{ base: 1420, amp: 180, steps: 5, color: '#c9a873', smooth: true },
		],
	},
	'coast-evening': {
		seed: 37,
		sky: [ '#3d4f7a', '#f2a679' ],
		sun: [ 1200, 900, 120, '#ffd9a0' ],
		layers: [
			{ base: 920, amp: 140, steps: 7, color: '#3a3f5c', smooth: true },
		],
		water: true,
		horizon: 920,
		waterColors: [ '#d98d6b', '#2d3550' ],
	},
	'coast-harbour': {
		seed: 41,
		sky: [ '#b9d3e6', '#eef2f2' ],
		layers: [
			{ base: 860, amp: 220, steps: 10, color: '#93a7a0', smooth: true },
			{ base: 960, amp: 120, steps: 14, color: '#5f7d72', smooth: true },
		],
		water: true,
		horizon: 950,
		waterColors: [ '#8fb3c4', '#3c6577' ],
	},
	'forest-hills': {
		seed: 53,
		sky: [ '#c4dbe8', '#eef0e2' ],
		sun: [ 1900, 380, 80, '#fffbe8' ],
		layers: [
			{ base: 820, amp: 240, steps: 7, color: '#9db5a4', smooth: true },
			{ base: 1000, amp: 220, steps: 8, color: '#6f9478', smooth: true },
			{ base: 1220, amp: 200, steps: 9, color: '#4c7357', smooth: true },
		],
		trees: [ 1500, 260, '#2e4a37' ],
	},
	'snow-peaks': {
		seed: 67,
		sky: [ '#5d86b5', '#dbe7f2' ],
		layers: [
			{ base: 820, amp: 520, steps: 8, color: '#e3eaf1' },
			{ base: 1040, amp: 360, steps: 11, color: '#7c90a6' },
			{ base: 1300, amp: 180, steps: 16, color: '#4a5c70', smooth: true },
		],
		trees: [ 1560, 220, '#2b3a44' ],
	},
	'valley-dusk': {
		seed: 79,
		sky: [ '#4a4370', '#e8b79a' ],
		sun: [ 760, 760, 60, '#ffe2bf' ],
		layers: [
			{ base: 860, amp: 300, steps: 9, color: '#8a7595' },
			{ base: 1040, amp: 260, steps: 10, color: '#5f5277', smooth: true },
			{ base: 1260, amp: 200, steps: 12, color: '#3e3654', smooth: true },
		],
	},
};

await mkdir( out, { recursive: true } );

const browser = await chromium.launch();
const page = await browser.newPage( {
	viewport: { width: WIDTH, height: HEIGHT },
	deviceScaleFactor: 1,
} );

for ( const [ name, scene ] of Object.entries( scenes ) ) {
	await page.setContent(
		`<html><body style="margin:0">${ draw( scene ) }</body></html>`
	);
	await page.screenshot( {
		path: path.join( out, `${ name }.jpg` ),
		type: 'jpeg',
		quality: 88,
	} );
	// eslint-disable-next-line no-console -- Progress output of a CLI script.
	console.log( `${ name }.jpg` );
}

await browser.close();
