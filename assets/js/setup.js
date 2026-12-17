/* iCode Inquiry Inbox – setup screen: shows the consent help for the chosen answer. */
( function () {
	var help = document.getElementById( 'iib-consent-help' );
	if ( ! help ) {
		return;
	}
	document.querySelectorAll( 'input[name="consent_banner"]' ).forEach( function ( r ) {
		r.addEventListener( 'change', function () {
			help.hidden = this.value !== 'yes';
		} );
	} );
} )();
