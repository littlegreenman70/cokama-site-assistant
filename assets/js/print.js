( function () {
	'use strict';
	var buttons = document.querySelectorAll( '[data-print]' );
	Array.prototype.forEach.call( buttons, function ( button ) {
		button.addEventListener( 'click', function () {
			window.print();
		} );
	} );
}() );
