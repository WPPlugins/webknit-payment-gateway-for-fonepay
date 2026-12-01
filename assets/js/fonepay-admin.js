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

	/**
	 * Add a show/hide button after a merchant secret field. The field always
	 * starts hidden; the button only changes how it is displayed, not how it
	 * is saved.
	 *
	 * @param {string} id Field id.
	 */
	function addSecretToggle( id ) {
		var field = document.getElementById( id ),
			__ = wp.i18n.__;

		if ( ! field ) {
			return;
		}

		var wrap = document.createElement( 'span' ),
			button = document.createElement( 'button' ),
			icon = document.createElement( 'span' );

		wrap.className = 'fonepay-secret-wrap';
		field.parentNode.insertBefore( wrap, field );
		wrap.appendChild( field );

		button.type = 'button';
		button.className = 'button fonepay-toggle-secret';
		button.setAttribute( 'aria-controls', id );
		icon.setAttribute( 'aria-hidden', 'true' );
		button.appendChild( icon );
		wrap.appendChild( button );

		function update( visible ) {
			field.type = visible ? 'text' : 'password';
			icon.className = 'dashicons ' + ( visible ? 'dashicons-hidden' : 'dashicons-visibility' );
			button.setAttribute( 'aria-pressed', visible ? 'true' : 'false' );
			button.setAttribute(
				'aria-label',
				visible
					? __( 'Hide secret', 'webknit-payment-gateway-for-fonepay' )
					: __( 'Show secret', 'webknit-payment-gateway-for-fonepay' )
			);
		}

		button.addEventListener( 'click', function() {
			update( 'password' === field.type );
		} );

		update( false );
	}

	document.addEventListener( 'DOMContentLoaded', function() {
		addSecretToggle( 'woocommerce_fonepay_merchant_secret' );
		addSecretToggle( 'woocommerce_fonepay_sandbox_merchant_secret' );

		var checkbox = document.getElementById( 'woocommerce_fonepay_testmode' );

		if ( ! checkbox ) {
			return;
		}

		checkbox.addEventListener( 'change', toggleMerchantFields );
		toggleMerchantFields();
	} );
} )();
