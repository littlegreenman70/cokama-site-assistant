( function () {
	'use strict';

	var config = window.cokamaSaiAdmin || {};
	var strings = config.strings || {};

	function request( action, data ) {
		var body = new URLSearchParams();
		body.append( 'action', action );
		body.append( 'nonce', action === 'cokama_sai_dismiss_pro' ? config.proNonce : config.runNonce );
		Object.keys( data || {} ).forEach( function ( key ) {
			body.append( key, data[ key ] );
		} );
		return window.fetch( config.ajaxUrl, {
			method: 'POST',
			credentials: 'same-origin',
			headers: { 'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8' },
			body: body.toString()
		} ).then( function ( response ) {
			return response.json();
		} );
	}

	function setProgress( prompt, label, checked, total ) {
		var wrap = document.querySelector( '[data-progress-for="' + prompt + '"]' );
		if ( ! wrap ) {
			return;
		}
		wrap.hidden = false;
		var labelEl = wrap.querySelector( '.cokama-sai-progress__label' );
		var bar = wrap.querySelector( '.iwt-progress__bar' );
		var errorEl = wrap.querySelector( '.cokama-sai-progress__error' );
		if ( errorEl ) {
			errorEl.hidden = true;
			errorEl.textContent = '';
		}
		if ( labelEl ) {
			var text = label || strings.starting || '';
			if ( total > 0 ) {
				var pattern = strings.progress || '%1$s: %2$d / %3$d';
				text = pattern
					.replace( '%1$s', label || '' )
					.replace( '%2$d', String( checked ) )
					.replace( '%3$d', String( total ) );
			}
			labelEl.textContent = text;
		}
		if ( bar ) {
			var pct = total > 0 ? Math.min( 100, Math.round( ( checked / total ) * 100 ) ) : 100;
			bar.style.width = pct + '%';
		}
	}

	function showError( prompt, message ) {
		var wrap = document.querySelector( '[data-progress-for="' + prompt + '"]' );
		if ( ! wrap ) {
			return;
		}
		wrap.hidden = false;
		var errorEl = wrap.querySelector( '.cokama-sai-progress__error' );
		if ( errorEl ) {
			errorEl.hidden = false;
			errorEl.textContent = message || strings.error || '';
		}
	}

	function viewUrlFor( prompt ) {
		if ( ! config.baseUrl ) {
			return '';
		}
		var url = config.baseUrl + '?page=' + encodeURIComponent( config.slug || '' ) + '&tab=security';
		if ( config.tabNonce ) {
			url += '&_wpnonce=' + encodeURIComponent( config.tabNonce );
		}
		return url;
	}

	function run( prompt, button ) {
		if ( button ) {
			button.disabled = true;
		}
		setProgress( prompt, strings.starting || '', 0, 0 );
		request( 'cokama_sai_run_start', { prompt: prompt } )
			.then( function ( response ) {
				if ( ! response || ! response.success || ! response.data || ! response.data.token ) {
					throw new Error( response && response.data && response.data.message ? response.data.message : ( strings.error || '' ) );
				}
				return step( prompt, response.data.token );
			} )
			.catch( function ( error ) {
				showError( prompt, error && error.message ? error.message : ( strings.error || '' ) );
				if ( button ) {
					button.disabled = false;
				}
			} );
	}

	function step( prompt, token ) {
		return request( 'cokama_sai_run_step', { token: token } ).then( function ( response ) {
			if ( ! response || ! response.success || ! response.data ) {
				throw new Error( response && response.data && response.data.message ? response.data.message : ( strings.error || '' ) );
			}
			var data = response.data;
			if ( data.done ) {
				setProgress( prompt, strings.finishing || '', 1, 1 );
				if ( data.viewUrl ) {
					window.location.href = data.viewUrl;
				} else {
					window.location.href = viewUrlFor( prompt );
				}
				return null;
			}
			var progress = data.progress || {};
			setProgress( prompt, progress.label || '', progress.checked || 0, progress.total || 0 );
			return step( prompt, token );
		} );
	}

	document.addEventListener( 'click', function ( event ) {
		var target = event.target instanceof Element ? event.target : null;
		if ( ! target ) {
			return;
		}
		var runButton = target.closest( '[data-cokama-sai-run]' );
		if ( runButton ) {
			event.preventDefault();
			var prompt = runButton.getAttribute( 'data-cokama-sai-run' );
			if ( prompt ) {
				run( prompt, runButton );
			}
			return;
		}
		var dismiss = target.closest( '[data-cokama-sai-dismiss-pro]' );
		if ( dismiss ) {
			event.preventDefault();
			request( 'cokama_sai_dismiss_pro', {} ).then( function ( response ) {
				if ( response && response.success ) {
					var line = document.getElementById( 'cokama-sai-upsell' );
					if ( line && line.parentNode ) {
						line.parentNode.removeChild( line );
					}
				}
			} ).catch( function () {
				return null;
			} );
		}
	} );
}() );
