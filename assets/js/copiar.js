( function () {
	'use strict';
	function copiar( texto ) {
		if ( navigator.clipboard && window.isSecureContext ) {
			return navigator.clipboard.writeText( texto );
		}
		var area = document.createElement( 'textarea' );
		var copiado = false;
		area.value = texto;
		area.setAttribute( 'readonly', '' );
		area.style.position = 'absolute';
		area.style.left = '-9999px';
		document.body.appendChild( area );
		area.select();
		try {
			copiado = document.execCommand( 'copy' );
		} catch ( e ) {
			copiado = false;
		} finally {
			document.body.removeChild( area );
		}
		return copiado ? Promise.resolve() : Promise.reject( new Error( 'copy' ) );
	}
	// Escribe el resultado en la región «aria-live» para que también lo oigan los lectores de pantalla.
	function anunciar( anuncio, texto ) {
		if ( ! anuncio ) {
			return;
		}
		anuncio.textContent = '';
		// Vaciar y volver a escribir hace que se anuncie de nuevo aunque el texto se repita.
		setTimeout( function () {
			anuncio.textContent = texto;
		}, 50 );
	}
	document.addEventListener( 'click', function ( evento ) {
		var boton = evento.target.closest( '.tsmx-copiar' );
		if ( ! boton ) {
			return;
		}
		var caja = boton.closest( '.tsmx-instrucciones' );
		var anuncio = caja ? caja.querySelector( '.tsmx-anuncio' ) : null;
		var original = boton.getAttribute( 'data-original' ) || boton.textContent;
		boton.setAttribute( 'data-original', original );
		copiar( boton.getAttribute( 'data-valor' ) || '' ).then( function () {
			boton.textContent = ( anuncio && anuncio.getAttribute( 'data-boton' ) ) || '✓';
			anunciar( anuncio, anuncio ? anuncio.getAttribute( 'data-copiado' ) : '' );
			setTimeout( function () {
				boton.textContent = original;
			}, 2000 );
		}, function () {
			anunciar( anuncio, anuncio ? anuncio.getAttribute( 'data-error' ) : '' );
		} );
	} );
} )();
