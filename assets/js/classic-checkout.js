/**
 * Classic checkout: shows the VAT invoice fields only while
 * "Request a VAT invoice" is ticked. Without JavaScript every field stays
 * visible and the server still validates them only when the box is ticked.
 */
( function () {
	'use strict';

	function sync() {
		var request = document.getElementById( 'vn_vat_invoice_request' );
		if ( ! request ) {
			return;
		}
		var rows = document.querySelectorAll( '#vn-vat-invoice-fields .vn-vat-invoice-field' );
		for ( var i = 0; i < rows.length; i++ ) {
			rows[ i ].style.display = request.checked ? '' : 'none';
		}
	}

	document.addEventListener( 'change', function ( event ) {
		if ( event.target && event.target.id === 'vn_vat_invoice_request' ) {
			sync();
		}
	} );

	if ( document.readyState === 'loading' ) {
		document.addEventListener( 'DOMContentLoaded', sync );
	} else {
		sync();
	}
}() );
