( function() {
	'use strict';

	/**
	 * Show and require the sandbox merchant fields and hide the live ones (or
	 * vice versa) to match the current state of the "Enable Sandbox Mode"
	 * checkbox. Hidden fields must not stay required or they would block saving.
	 */
	function toggleMerchantFields() {
		var checkbox = document.getElementById( 'woocommerce_fonepay_testmode' );

		if ( ! checkbox ) {
			return;
		}

		var isSandbox = checkbox.checked;

		[
			[ 'woocommerce_fonepay_sandbox_merchant_code', isSandbox ],
			[ 'woocommerce_fonepay_sandbox_merchant_secret', isSandbox ],
			[ 'woocommerce_fonepay_merchant_code', ! isSandbox ],
			[ 'woocommerce_fonepay_merchant_secret', ! isSandbox ]
		].forEach( function( entry ) {
			var field = document.getElementById( entry[ 0 ] ),
				row = field && field.closest( 'tr' );

			if ( row ) {
				row.style.display = entry[ 1 ] ? '' : 'none';
				field.required = entry[ 1 ];
			}
		} );
	}

	document.addEventListener( 'DOMContentLoaded', function() {
		var checkbox = document.getElementById( 'woocommerce_fonepay_testmode' );

		if ( ! checkbox ) {
			return;
		}

		checkbox.addEventListener( 'change', toggleMerchantFields );
		toggleMerchantFields();
	} );
} )();
