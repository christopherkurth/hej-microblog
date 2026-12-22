/**
 * HEJ Microblog – media library: "Remove location data again".
 *
 * Plain JavaScript with the WordPress globals, no build step. Works in the
 * list view, the attachment details of the media modal (markup rendered
 * later by Backbone, so the click is delegated) and the edit screen.
 * Configured through window.hejMicroMediaConfig (REST path).
 *
 * @param {Object} wp     WordPress script globals (window.wp).
 * @param {Object} config Media library configuration (window.hejMicroMediaConfig).
 */

( function ( wp, config ) {
	'use strict';

	if ( ! wp || ! wp.apiFetch || ! config ) {
		return;
	}

	const { __ } = wp.i18n;

	function update( box, item ) {
		const status = box.querySelector( '.hej-micro-gps__status' );
		const button = box.querySelector( '.hej-micro-gps-strip' );
		let reason = box.querySelector( '.hej-micro-gps__reason' );

		box.className =
			'hej-micro-gps hej-micro-gps--' + ( item.status || 'unchecked' );
		status.textContent = item.status_label;

		if ( item.reason_message ) {
			if ( ! reason ) {
				reason = document.createElement( 'span' );
				reason.className = 'hej-micro-gps__reason';
				status.after( reason );
			}
			reason.textContent = item.reason_message;
		} else if ( reason ) {
			reason.remove();
		}

		if (
			button &&
			( 'removed' === item.status || 'none' === item.status )
		) {
			button.remove();
		}
	}

	document.addEventListener( 'click', function ( event ) {
		const button =
			event.target instanceof Element &&
			event.target.closest( '.hej-micro-gps-strip' );

		if ( ! button || button.disabled ) {
			return;
		}

		event.preventDefault();

		const box = button.closest( '.hej-micro-gps' );
		const id = parseInt( button.getAttribute( 'data-id' ), 10 );
		const label = button.textContent;

		if ( ! box || ! id ) {
			return;
		}

		button.disabled = true;
		button.textContent = __( 'Removing…', 'hej-microblog' );

		wp.apiFetch( {
			path: config.path + '/' + id + '/strip',
			method: 'POST',
		} )
			.then( function ( item ) {
				update( box, item );
			} )
			.catch( function ( error ) {
				box.querySelector( '.hej-micro-gps__status' ).textContent =
					( error && error.message ) ||
					__( 'The request failed.', 'hej-microblog' );
			} )
			.finally( function () {
				if ( button.isConnected ) {
					button.disabled = false;
					button.textContent = label;
				}
			} );
	} );
} )( window.wp, window.hejMicroMediaConfig );
