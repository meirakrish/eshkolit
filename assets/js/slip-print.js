/**
 * Delivery note buttons in WooCommerce: print in a hidden frame on the same page, without opening a tab.
 * A middle-click or Ctrl-click still opens the note in a new tab.
 */
( function () {
	document.addEventListener( 'click', function ( event ) {
		if ( event.button || event.ctrlKey || event.metaKey || event.shiftKey ) {
			return;
		}
		var link = event.target.closest( 'a.eshkolit-print' );
		if ( ! link ) {
			return;
		}
		event.preventDefault();
		var old = document.getElementById( 'eshkolit-print-frame' );
		if ( old ) {
			old.remove();
		}
		var frame = document.createElement( 'iframe' );
		frame.id = 'eshkolit-print-frame';
		frame.tabIndex = -1;
		frame.setAttribute( 'aria-hidden', 'true' );
		frame.style.cssText = 'position:absolute;width:0;height:0;border:0;opacity:0;pointer-events:none';
		frame.src = link.href;
		document.body.appendChild( frame );
	} );
}() );
