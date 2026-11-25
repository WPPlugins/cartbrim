/**
 * CartBrim — settings screen: tabs, rows that depend on other choices, unsaved-changes hint,
 * color picker and the live preview.
 *
 * Add-ons can change the preview: listen for "cartbrim:preview" on document. detail: { doc, root, value }.
 */
( function ( $ ) {
	'use strict';

	var form = document.querySelector( '[data-cartbrim-settings]' );
	if ( ! form ) {
		return;
	}
	document.documentElement.classList.add( 'cartbrim-js' );
	var data = window.cartbrimAdmin || {};

	var tabs = Array.prototype.slice.call( document.querySelectorAll( '[data-cartbrim-tab]' ) );
	var panels = Array.prototype.slice.call( document.querySelectorAll( '[data-cartbrim-panel]' ) );
	var current = form.querySelector( '[data-cartbrim-current-tab]' );
	var savebar = form.querySelector( '[data-cartbrim-savebar]' );
	var dirty = false;

	// Tabs.

	function activate( id, focus ) {
		if ( ! tabs.some( function ( tab ) {
			return tab.getAttribute( 'data-cartbrim-tab' ) === id;
		} ) ) {
			id = tabs.length ? tabs[ 0 ].getAttribute( 'data-cartbrim-tab' ) : '';
		}
		tabs.forEach( function ( tab ) {
			var on = tab.getAttribute( 'data-cartbrim-tab' ) === id;
			tab.setAttribute( 'aria-selected', on ? 'true' : 'false' );
			tab.tabIndex = on ? 0 : -1;
			if ( on && focus ) {
				tab.focus();
			}
		} );
		panels.forEach( function ( panel ) {
			panel.hidden = panel.getAttribute( 'data-cartbrim-panel' ) !== id;
		} );
		if ( current ) {
			current.value = id;
		}
		// Tabs that only show information (like Pro) do not need a save button.
		var panel = document.querySelector( '[data-cartbrim-panel="' + id + '"]' );
		if ( savebar ) {
			savebar.hidden = !! ( panel && ! panel.querySelector( 'input:not([type=hidden]), select, textarea' ) );
		}
		// The preview only sits next to tabs that change the bar's look.
		var aside = document.querySelector( '[data-cartbrim-preview]' );
		if ( aside ) {
			aside.hidden = ( data.previewTabs || [ 'cart', 'look' ] ).indexOf( id ) === -1;
		}
	}

	tabs.forEach( function ( tab, index ) {
		tab.addEventListener( 'click', function ( event ) {
			event.preventDefault();
			var id = tab.getAttribute( 'data-cartbrim-tab' );
			activate( id );
			if ( window.history.replaceState ) {
				window.history.replaceState( null, '', '#' + id );
			}
		} );
		tab.addEventListener( 'keydown', function ( event ) {
			var next = null;
			if ( event.key === 'ArrowRight' ) {
				next = tabs[ ( index + 1 ) % tabs.length ];
			} else if ( event.key === 'ArrowLeft' ) {
				next = tabs[ ( index - 1 + tabs.length ) % tabs.length ];
			}
			if ( next ) {
				event.preventDefault();
				next.click();
				next.focus();
			}
		} );
	} );

	activate( window.location.hash.replace( '#', '' ) );
	window.addEventListener( 'hashchange', function () {
		activate( window.location.hash.replace( '#', '' ) );
	} );

	// Reading values. Keys are setting names; add-on fields use "group:key" (e.g. "cartbrim_pro:buy_now").

	function field( key ) {
		var group = 'cartbrim';
		var parts = key.split( ':' );
		if ( parts.length === 2 ) {
			group = parts[ 0 ];
			key = parts[ 1 ];
		}
		return form.querySelectorAll( '[name="' + group + '[' + key + ']"]' );
	}

	function value( key ) {
		var els = field( key );
		var result = '';
		Array.prototype.forEach.call( els, function ( el ) {
			if ( el.type === 'checkbox' ) {
				result = el.checked;
			} else if ( el.type === 'radio' ) {
				if ( el.checked ) {
					result = el.value;
				}
			} else if ( el.type !== 'hidden' || els.length === 1 ) {
				result = el.value;
			}
		} );
		return result;
	}

	// Rows shown only for a given choice: data-cartbrim-show-when="key=value" (value "1" for switches that are on).
	function applyConditions() {
		form.querySelectorAll( '[data-cartbrim-show-when]' ).forEach( function ( row ) {
			var rule = row.getAttribute( 'data-cartbrim-show-when' ).split( '=' );
			var v = value( rule[ 0 ] );
			row.hidden = ( v === true ? '1' : ( v === false ? '0' : String( v ) ) ) !== rule[ 1 ];
		} );
	}

	// Unsaved changes.

	var hint = document.createElement( 'span' );
	hint.className = 'cartbrim-savebar__dirty';
	hint.hidden = true;
	hint.textContent = data.unsaved || 'You have unsaved changes.';
	if ( savebar ) {
		savebar.appendChild( hint );
	}

	function changed() {
		dirty = true;
		hint.hidden = false;
		applyConditions();
		preview();
	}
	form.addEventListener( 'input', changed );
	form.addEventListener( 'change', changed );
	form.addEventListener( 'submit', function () {
		dirty = false;
	} );
	window.addEventListener( 'beforeunload', function ( event ) {
		if ( dirty ) {
			event.preventDefault();
			event.returnValue = '';
		}
	} );

	if ( $ && $.fn.wpColorPicker ) {
		$( '[data-cartbrim-color]' ).wpColorPicker( {
			change: function () {
				window.setTimeout( changed, 0 );
			},
			clear: function () {
				window.setTimeout( changed, 0 );
			}
		} );
	}

	// Live preview: the real side cart styles in a small phone, with two of the shop's products.

	var frame = document.querySelector( '[data-cartbrim-preview-frame]' );
	var iframe = document.querySelector( '[data-cartbrim-preview-iframe]' );
	var doc = null;
	var p = data.preview || {};
	var t = p.i18n || {};

	function esc( text ) {
		var div = document.createElement( 'div' );
		div.textContent = text == null ? '' : String( text );
		return div.innerHTML;
	}

	function textColor( hex ) {
		hex = String( hex || '' ).replace( '#', '' );
		if ( hex.length === 3 ) {
			hex = hex.replace( /(.)/g, '$1$1' );
		}
		if ( hex.length !== 6 ) {
			return '#ffffff';
		}
		var lum = [ 0, 2, 4 ].map( function ( i ) {
			var c = parseInt( hex.substr( i, 2 ), 16 ) / 255;
			return c <= 0.03928 ? c / 12.92 : Math.pow( ( c + 0.055 ) / 1.055, 2.4 );
		} );
		var l = 0.2126 * lum[ 0 ] + 0.7152 * lum[ 1 ] + 0.0722 * lum[ 2 ];
		return ( 1.05 / ( l + 0.05 ) ) >= ( ( l + 0.05 ) / 0.05 ) ? '#ffffff' : '#111111';
	}

	function items() {
		return ( p.items || [] ).map( function ( item ) {
			return '<li class="cartbrim__item"><span class="cartbrim__thumb"><img alt="" src="' + esc( item.image ) + '"></span>' +
				'<div class="cartbrim__info"><div class="cartbrim__name">' + esc( item.name ) + '</div><div class="cartbrim__row">' +
				'<div class="cartbrim__qty"><button type="button" class="cartbrim__step"' + ( item.qty <= 1 ? ' disabled' : '' ) + '>&minus;</button>' +
				'<span class="cartbrim__qty-value">' + esc( item.qty ) + '</span><button type="button" class="cartbrim__step">+</button></div>' +
				'<button type="button" class="cartbrim__remove">' + esc( t.remove ) + '</button>' +
				'<span class="cartbrim__price">' + esc( item.priceHtml ) + '</span></div></div></li>';
		} ).join( '' );
	}

	function page() {
		var tiles = '';
		for ( var i = 0; i < 6; i++ ) {
			tiles += '<div class="pv-tile"></div>';
		}
		var first = ( p.items && p.items[ 0 ] ) ? p.items[ 0 ].name : '';
		return '<!doctype html><html><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">' +
			'<link rel="stylesheet" href="' + esc( p.css ) + '">' +
			'<style>' +
			'html,body{margin:0}body{font-family:-apple-system,BlinkMacSystemFont,"Segoe UI",Roboto,Helvetica,Arial,sans-serif;color:#1d2327;background:#fff}' +
			'.pv-head{display:flex;align-items:center;height:52px;padding:0 16px;border-bottom:1px solid #eceef1;font-weight:700}' +
			'.pv-grid{display:grid;grid-template-columns:1fr 1fr;gap:12px;padding:14px}.pv-tile{height:130px;border-radius:10px;background:#eef0f3}' +
			'.cartbrim{position:fixed}.cartbrim__panel{transition:none}.cartbrim__overlay{transition:none}' +
			'.cartbrim--theme-button a.cartbrim__checkout{background:#1d2327;color:#fff}' +
			'.pv-note{position:absolute;left:12px;right:12px;top:64px;padding:10px 12px;border-radius:8px;background:#fff8e5;color:#7a5200;font-size:13px;text-align:center}' +
			'</style></head><body>' +
			'<div class="pv-head">' + esc( t.shop ) + '</div><div class="pv-grid">' + tiles + '</div>' +
			'<div id="cartbrim" class="cartbrim cartbrim--right is-open"><div class="cartbrim__overlay"></div>' +
			'<div class="cartbrim__panel"><div class="cartbrim__head"><h2 class="cartbrim__title"></h2><span class="cartbrim__count">' + esc( t.items ) + '</span>' +
			'<button type="button" class="cartbrim__close" aria-label="' + esc( t.closeCart ) + '"><svg viewBox="0 0 24 24" width="20" height="20"><path d="M6 6l12 12M18 6 6 18" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"/></svg></button></div>' +
			'<div class="cartbrim__body"><p class="cartbrim__added"><span class="cartbrim__tick"></span><span>' + esc( ( t.added || '%s' ) ).replace( '%s', '<strong>' + esc( first ) + '</strong>' ) + '</span></p>' +
			'<ul class="cartbrim__items">' + items() + '</ul>' +
			'<div class="cartbrim__foot"><div class="cartbrim__sum"><span>' + esc( t.subtotal ) + '</span><span>' + esc( p.subtotal ) + '</span></div>' +
			'<p class="cartbrim__note">' + esc( t.note ) + '</p><a class="cartbrim__checkout" href="#"></a><a class="cartbrim__view" href="#">' + esc( t.viewCart ) + '</a></div></div></div></div>' +
			'<button type="button" class="cartbrim-bubble cartbrim-bubble--right">' + ( p.icon || '' ) + '<span class="cartbrim-bubble__count">3</span></button>' +
			'<div class="pv-note" hidden></div>' +
			'</body></html>';
	}

	function mode() {
		return frame ? frame.getAttribute( 'data-mode' ) : 'open';
	}

	function preview() {
		if ( ! doc ) {
			return;
		}
		var root = doc.getElementById( 'cartbrim' );
		var bubble = doc.querySelector( '.cartbrim-bubble' );
		if ( ! root || ! bubble ) {
			return;
		}
		var color = value( 'button_color' );
		var on = !! value( 'enabled' );
		root.className = [ 'cartbrim', 'is-open', 'cartbrim--' + ( value( 'side' ) || 'right' ), color ? 'cartbrim--own-button' : 'cartbrim--theme-button' ].join( ' ' );
		[ root, bubble ].forEach( function ( el ) {
			el.style.setProperty( '--cartbrim-btn', color || '#1d2327' );
			el.style.setProperty( '--cartbrim-btn-text', color ? textColor( color ) : '#ffffff' );
		} );
		root.hidden = ! on || mode() !== 'open';
		root.querySelector( '.cartbrim__title' ).textContent = value( 'title' ) || t.title || '';
		root.querySelector( '.cartbrim__checkout' ).textContent = value( 'checkout_text' ) || t.checkout || '';
		root.querySelector( '.cartbrim__added' ).hidden = ! value( 'show_added' );
		root.querySelector( '.cartbrim__note' ).hidden = ! value( 'show_note' );
		root.querySelector( '.cartbrim__view' ).hidden = ! value( 'show_view_cart' );
		bubble.className = 'cartbrim-bubble cartbrim-bubble--' + ( value( 'bubble_position' ) || 'right' );
		bubble.hidden = ! on || mode() !== 'closed' || ! value( 'bubble' );

		var note = doc.querySelector( '.pv-note' );
		var noBubble = on && mode() === 'closed' && ! value( 'bubble' );
		note.hidden = on && ! noBubble;
		note.textContent = on ? ( t.noBubble || '' ) : ( t.off || '' );

		document.dispatchEvent( new window.CustomEvent( 'cartbrim:preview', { detail: { doc: doc, root: root, value: value, mode: mode() } } ) );
	}

	if ( frame && iframe ) {
		iframe.addEventListener( 'load', function () {
			doc = iframe.contentDocument;
			preview();
		} );
		iframe.srcdoc = page();
		document.querySelectorAll( '[data-cartbrim-preview-mode]' ).forEach( function ( btn ) {
			btn.addEventListener( 'click', function () {
				frame.setAttribute( 'data-mode', btn.getAttribute( 'data-cartbrim-preview-mode' ) );
				document.querySelectorAll( '[data-cartbrim-preview-mode]' ).forEach( function ( other ) {
					other.setAttribute( 'aria-pressed', other === btn ? 'true' : 'false' );
				} );
				preview();
			} );
		} );
	}

	applyConditions();
	window.cartbrimPreview = { update: preview, value: value };
}( window.jQuery ) );
