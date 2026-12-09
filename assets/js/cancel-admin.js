/**
 * Cancellation request screen (admin): ask for confirmation before recording a refund.
 */
( function () {
	document.addEventListener( 'click', function ( event ) {
		var link = event.target.closest( 'a[data-eshkolit-confirm]' );
		if ( link && ! window.confirm( link.getAttribute( 'data-eshkolit-confirm' ) ) ) {
			event.preventDefault();
		}
	} );
}() );
