/* iCode Inquiry Inbox – help panel: closes on Escape and on a click outside. */
( function () {
	var d = document.querySelector( '.iib-help' );
	if ( ! d ) {
		return;
	}
	document.addEventListener( 'keydown', function ( e ) {
		if ( e.key === 'Escape' && d.open ) {
			d.open = false;
			d.querySelector( 'summary' ).focus();
		}
	} );
	document.addEventListener( 'click', function ( e ) {
		if ( d.open && ! d.contains( e.target ) ) {
			d.open = false;
		}
	} );
} )();
