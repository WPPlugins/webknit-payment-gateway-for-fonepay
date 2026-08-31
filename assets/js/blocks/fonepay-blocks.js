( function () {
	'use strict';

	var registerPaymentMethod = window.wc.wcBlocksRegistry.registerPaymentMethod;
	var createElement = window.wp.element.createElement;
	var getSetting = window.wc.wcSettings.getSetting;

	var settings = getSetting( 'fonepay_data', {} );
	var title = settings.title || 'Fonepay';

	var Label = function () {
		if ( ! settings.icon ) {
			return title;
		}

		return createElement( 'img', {
			src: settings.icon,
			alt: title,
			style: { maxHeight: '24px', verticalAlign: 'middle' },
		} );
	};

	var Content = function () {
		return createElement( 'div', {}, settings.description || '' );
	};

	registerPaymentMethod( {
		name: 'fonepay',
		label: createElement( Label ),
		ariaLabel: title,
		content: createElement( Content ),
		edit: createElement( Content ),
		canMakePayment: function () {
			return true;
		},
		supports: {
			features: settings.supports || [ 'products' ],
		},
	} );
} )();
