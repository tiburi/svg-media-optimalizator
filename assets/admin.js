/* SVG Media & Optimizer – Media Library panel */
( function ( $ ) {
	'use strict';

	$( document ).on( 'click', '.svgmo-panel [data-svgmo]', function ( e ) {
		e.preventDefault();
		e.stopPropagation();

		var $btn   = $( this );
		var $panel = $btn.closest( '.svgmo-panel' );
		var id     = $panel.data( 'id' );
		var action = $btn.data( 'svgmo' );

		if ( action === 'restore' && ! window.confirm( SVGMO.i18n.confirmRestore ) ) {
			return;
		}

		$panel.addClass( 'is-busy' );

		$.post( SVGMO.ajax, {
			action: 'svgmo_action',
			nonce: SVGMO.nonce,
			id: id,
			svgmo: action,
			fill: $panel.find( '.svgmo-fill' ).is( ':checked' ) ? 'true' : 'false',
			stroke: $panel.find( '.svgmo-stroke' ).is( ':checked' ) ? 'true' : 'false'
		} ).done( function ( res ) {
			if ( res && res.data && res.data.html ) {
				$panel.replaceWith( res.data.html );
			}
			if ( res && res.success && res.data.url ) {
				refreshThumbs( id, res.data.url );
			}
		} ).fail( function ( xhr ) {
			var msg = ( xhr.responseJSON && xhr.responseJSON.data && xhr.responseJSON.data.message ) || SVGMO.i18n.error;
			$panel.removeClass( 'is-busy' );
			$panel.find( '.svgmo-msg' ).remove();
			$panel.append( $( '<p class="svgmo-msg is-error">' ).text( msg ) );
		} );
	} );

	// Keep the panel's checkboxes from triggering the media modal's auto-save
	// (capture phase, so it runs before the modal's own delegated handlers).
	document.addEventListener( 'change', stopInPanel, true );
	document.addEventListener( 'input', stopInPanel, true );
	function stopInPanel( e ) {
		if ( e.target && e.target.closest && e.target.closest( '.svgmo-panel' ) ) {
			e.stopPropagation();
		}
	}

	// Refresh other Media Library previews (bypass browser cache).
	function refreshThumbs( id, url ) {
		var base = url.split( '?' )[ 0 ];
		$( 'img' ).each( function () {
			var src = this.getAttribute( 'src' ) || '';
			if ( src.split( '?' )[ 0 ] === base && ! $( this ).closest( '.svgmo-panel' ).length ) {
				this.setAttribute( 'src', url );
			}
		} );
		// Update the wp.media model so the modal sees the new data.
		try {
			if ( window.wp && wp.media && wp.media.attachment ) {
				var att = wp.media.attachment( id );
				att.set( { url: url }, { silent: true } );
			}
		} catch ( err ) {}
	}
} )( jQuery );
