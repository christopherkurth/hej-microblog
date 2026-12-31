/**
 * HEJ Microblog – gallery slider.
 *
 * Progressive enhancement of the markup from src/Output/GallerySlider.php:
 * the track scrolls and snaps with CSS alone; this script shows the
 * controls (previous/next, dots, counter), handles arrow keys on the
 * focused track and announces "Image 2 of 5" in a live region. All texts
 * come from the markup, so no translations are needed here. No autoplay;
 * scrolling is instant with prefers-reduced-motion.
 *
 * Plain JavaScript without dependencies.
 */

( function () {
	'use strict';

	const reducedMotion = window.matchMedia
		? window.matchMedia( '(prefers-reduced-motion: reduce)' )
		: null;

	function behavior() {
		return reducedMotion && reducedMotion.matches ? 'auto' : 'smooth';
	}

	function format( template, current, total ) {
		return template
			.replace( '%1$s', String( current ) )
			.replace( '%2$s', String( total ) );
	}

	function setup( slider ) {
		if ( slider.dataset.hejMicroblogSliderReady ) {
			return;
		}

		const track = slider.querySelector( '.hej-microblog-slider__track' );
		const slides = track
			? Array.from( track.children ).filter( ( child ) =>
					child.classList.contains( 'hej-microblog-slider__slide' )
				)
			: [];
		const controls = slider.querySelector(
			'.hej-microblog-slider__controls'
		);

		if ( ! track || slides.length < 2 || ! controls ) {
			return;
		}

		slider.dataset.hejMicroblogSliderReady = '1';

		const prev = controls.querySelector(
			'[data-hej-microblog-slider-prev]'
		);
		const next = controls.querySelector(
			'[data-hej-microblog-slider-next]'
		);
		const dots = Array.from(
			controls.querySelectorAll( '[data-hej-microblog-slider-dot]' )
		);
		const counter = controls.querySelector(
			'.hej-microblog-slider__counter'
		);
		const status = slider.querySelector( '.hej-microblog-slider__status' );
		const template = status ? status.dataset.template || '' : '';
		let current = 0;
		let frame = 0;
		let announce = false;

		function isRtl() {
			return window.getComputedStyle( track ).direction === 'rtl';
		}

		function nearest() {
			const start = track.getBoundingClientRect();
			let best = 0;
			let distance = Infinity;

			slides.forEach( ( slide, index ) => {
				const rect = slide.getBoundingClientRect();
				const offset = Math.abs(
					isRtl() ? start.right - rect.right : rect.left - start.left
				);

				if ( offset < distance ) {
					distance = offset;
					best = index;
				}
			} );

			return best;
		}

		function update( index ) {
			current = index;

			if ( prev ) {
				prev.setAttribute( 'aria-disabled', String( index === 0 ) );
			}
			if ( next ) {
				next.setAttribute(
					'aria-disabled',
					String( index === slides.length - 1 )
				);
			}

			dots.forEach( ( dot, dotIndex ) => {
				if ( dotIndex === index ) {
					dot.setAttribute( 'aria-current', 'true' );
				} else {
					dot.removeAttribute( 'aria-current' );
				}
			} );

			if ( counter ) {
				counter.textContent = index + 1 + ' / ' + slides.length;
			}

			if ( status && template && announce ) {
				status.textContent = format(
					template,
					index + 1,
					slides.length
				);
			}
		}

		function go( index ) {
			const target = Math.max( 0, Math.min( slides.length - 1, index ) );

			const start = track.getBoundingClientRect();
			const rect = slides[ target ].getBoundingClientRect();

			announce = true;
			// Scroll only the track (scrollIntoView could also move the page).
			track.scrollBy( {
				left: isRtl()
					? rect.right - start.right
					: rect.left - start.left,
				behavior: behavior(),
			} );

			// Instant scrolling fires no further scroll events in some browsers.
			if ( behavior() === 'auto' ) {
				update( target );
			}
		}

		track.addEventListener(
			'scroll',
			() => {
				if ( frame ) {
					return;
				}
				frame = window.requestAnimationFrame( () => {
					frame = 0;
					const index = nearest();
					if ( index !== current ) {
						announce = true;
						update( index );
					}
				} );
			},
			{ passive: true }
		);

		if ( prev ) {
			prev.addEventListener( 'click', () => go( current - 1 ) );
		}
		if ( next ) {
			next.addEventListener( 'click', () => go( current + 1 ) );
		}
		dots.forEach( ( dot, index ) => {
			dot.addEventListener( 'click', () => go( index ) );
		} );

		track.addEventListener( 'keydown', ( event ) => {
			if (
				event.target !== track ||
				event.altKey ||
				event.ctrlKey ||
				event.metaKey
			) {
				return;
			}

			const forward = isRtl() ? 'ArrowLeft' : 'ArrowRight';
			const backward = isRtl() ? 'ArrowRight' : 'ArrowLeft';
			let index = null;

			if ( event.key === forward ) {
				index = current + 1;
			} else if ( event.key === backward ) {
				index = current - 1;
			} else if ( event.key === 'Home' ) {
				index = 0;
			} else if ( event.key === 'End' ) {
				index = slides.length - 1;
			}

			if ( index !== null ) {
				event.preventDefault();
				go( index );
			}
		} );

		controls.hidden = false;
		slider.classList.add( 'is-ready' );
		update( nearest() );
	}

	function init() {
		document
			.querySelectorAll( '[data-hej-microblog-slider]' )
			.forEach( setup );
	}

	if ( document.readyState === 'loading' ) {
		document.addEventListener( 'DOMContentLoaded', init );
	} else {
		init();
	}
} )();
