/**
 * CartBrim — the side cart.
 *
 * The page holds an empty panel (safe with page caching). Its inside comes from ?wc-ajax=cartbrim_cart, built from the
 * shopper's own cart. It opens after Add to cart (product page, shop page buttons, blocks), from the corner cart button
 * and from links to the cart page. Quantity and remove go to ?wc-ajax=cartbrim_qty.
 *
 * Add-ons: listen for "cartbrim:updated", "cartbrim:open", "cartbrim:close" on document; call window.cartbrim.open(),
 * .close(), .refresh().
 */
( function () {
	'use strict';

	var cfg = window.cartbrimConfig || {};
	var root = document.getElementById( 'cartbrim' );
	if ( ! root || ! window.fetch || ! window.FormData || ! cfg.ajax ) {
		return;
	}
	var i18n = cfg.i18n || {};
	var panel = root.querySelector( '.cartbrim__panel' );
	var body = root.querySelector( '[data-cartbrim-body]' );
	var label = root.querySelector( '[data-cartbrim-label]' );
	var bubble = document.querySelector( '.cartbrim-bubble' );
	var bubbleCount = bubble && bubble.querySelector( '[data-cartbrim-count]' );
	var bubbleLabel = bubble && bubble.querySelector( '[data-cartbrim-bubble-label]' );
	var reduced = window.matchMedia && window.matchMedia( '(prefers-reduced-motion: reduce)' ).matches;

	var state = { nonce: '', count: 0, loaded: false };
	var seq = 0;
	var busy = false;
	var quiet = 0; // > 0 while we tell the theme and blocks about our own change, so we do not react to it.
	var lastFocus = null;
	var closeTimer = null;
	var addedTimer = null;

	function sep( url ) {
		return url.indexOf( '?' ) === -1 ? '?' : '&';
	}

	function emit( name, detail ) {
		document.dispatchEvent( new window.CustomEvent( name, { detail: detail } ) );
	}

	// Reading the cart.

	function hasCart() {
		return /(?:^|;\s*)woocommerce_items_in_cart=1/.test( document.cookie );
	}

	function setCount( count, text ) {
		state.count = count || 0;
		if ( label ) {
			label.textContent = text || '';
		}
		if ( bubble ) {
			var before = bubbleCount.textContent;
			bubbleCount.textContent = String( state.count );
			bubble.hidden = ! state.count && ! cfg.bubbleEmpty;
			bubbleLabel.textContent = ( i18n.openCart || 'Open cart' ) + ( text ? ', ' + text : '' );
			if ( before !== String( state.count ) && state.count && ! reduced ) {
				bubble.classList.remove( 'is-bump' );
				void bubble.offsetWidth;
				bubble.classList.add( 'is-bump' );
			}
			lift();
		}
	}

	function apply( data, focusKey ) {
		if ( typeof data.html === 'string' ) {
			body.innerHTML = data.html;
			state.loaded = true;
			themeButton();
		}
		if ( data.nonce ) {
			state.nonce = data.nonce;
		}
		setCount( data.count, data.label );
		if ( focusKey && isOpen() ) {
			refocus( focusKey );
		} else if ( isOpen() && ! root.contains( document.activeElement ) ) {
			// The button that was pressed is gone with the old inside: keep keyboard focus in the cart.
			panel.focus( { preventScroll: true } );
		}
		emit( 'cartbrim:updated', data );
	}

	function load() {
		var mine = ++seq;
		return window.fetch( cfg.ajax.cart + sep( cfg.ajax.cart ) + 't=' + Date.now(), { credentials: 'same-origin', headers: { Accept: 'application/json' } } )
			.then( function ( response ) {
				return response.ok ? response.json() : null;
			} )
			.then( function ( data ) {
				// Only the newest answer counts (the cart may have changed again meanwhile).
				if ( data && mine === seq ) {
					apply( data );
					return data;
				}
				return null;
			} )
			.catch( function () {
				return null;
			} );
	}

	// The checkout button uses the theme's button style; if the theme gives it no background, use our own.
	function themeButton() {
		if ( ! root.classList.contains( 'cartbrim--theme-button' ) ) {
			return;
		}
		var button = body.querySelector( '.cartbrim__checkout' );
		if ( ! button ) {
			return;
		}
		var bg = window.getComputedStyle( button ).backgroundColor;
		root.classList.toggle( 'cartbrim--fallback-button', ! bg || bg === 'transparent' || /rgba\(.*,\s*0\)$/.test( bg ) );
	}

	// Opening and closing.

	function isOpen() {
		return root.classList.contains( 'is-open' );
	}

	function open() {
		if ( isOpen() ) {
			return;
		}
		window.clearTimeout( closeTimer );
		lastFocus = document.activeElement;
		root.hidden = false;
		document.documentElement.classList.add( 'cartbrim-locked' );
		void root.offsetWidth; // Start the slide from the closed position.
		root.classList.add( 'is-open' );
		if ( bubble ) {
			bubble.setAttribute( 'aria-expanded', 'true' );
		}
		window.setTimeout( function () {
			panel.focus( { preventScroll: true } );
		}, 40 );
		themeButton();
		emit( 'cartbrim:open' );
	}

	function close() {
		if ( ! isOpen() ) {
			return;
		}
		root.classList.remove( 'is-open' );
		document.documentElement.classList.remove( 'cartbrim-locked' );
		if ( bubble ) {
			bubble.setAttribute( 'aria-expanded', 'false' );
		}
		closeTimer = window.setTimeout( function () {
			root.hidden = true;
		}, reduced ? 0 : 320 );
		if ( lastFocus && lastFocus.focus && document.contains( lastFocus ) ) {
			lastFocus.focus( { preventScroll: true } );
		}
		emit( 'cartbrim:close' );
	}

	// Opens and shows the newest cart (a waiting dot animation until it is there).
	function openFresh() {
		if ( ! state.loaded ) {
			body.innerHTML = '<div class="cartbrim__loading" aria-hidden="true"><span></span><span></span><span></span></div>';
		}
		open();
		load();
	}

	// Something was added somewhere on the page (shop page button, block, another plugin).
	function onAdded() {
		if ( quiet ) {
			return;
		}
		// WooCommerce sends the same add as a jQuery event and as a block event: react once.
		window.clearTimeout( addedTimer );
		addedTimer = window.setTimeout( function () {
			if ( cfg.openOnAdd ) {
				openFresh();
			} else {
				load();
			}
		}, 120 );
	}

	function onChanged() {
		if ( ! quiet ) {
			load();
		}
	}

	// Tell the theme's header cart and the Mini-Cart block that the cart changed.
	function tellOthers( fragments, hash, added ) {
		quiet++;
		var $ = window.jQuery;
		if ( $ ) {
			if ( fragments ) {
				$.each( fragments, function ( selector, html ) {
					$( selector ).replaceWith( html );
				} );
			}
			if ( added ) {
				$( document.body ).trigger( 'added_to_cart', [ fragments || {}, hash || '' ] );
			} else {
				$( document.body ).trigger( 'wc_fragment_refresh' );
			}
		}
		document.body.dispatchEvent( new window.CustomEvent( added ? 'wc-blocks_added_to_cart' : 'wc-blocks_removed_from_cart', { bubbles: true, cancelable: true } ) );
		window.setTimeout( function () {
			quiet--;
		}, 400 );
	}

	// Quantity and remove.

	function refocus( key ) {
		var item = body.querySelector( '.cartbrim__item[data-key="' + key + '"]' );
		var target = item && ( item.querySelector( '.cartbrim__step:not([disabled])' ) || item.querySelector( '.cartbrim__remove' ) );
		( target || panel ).focus( { preventScroll: true } );
	}

	function showError( text ) {
		var old = body.querySelector( '.cartbrim__message' );
		if ( old ) {
			old.parentNode.removeChild( old );
		}
		var p = document.createElement( 'p' );
		p.className = 'cartbrim__message';
		p.setAttribute( 'role', 'alert' );
		p.textContent = text || i18n.error || 'Could not update your cart. Please try again.';
		body.insertBefore( p, body.firstChild );
	}

	/**
	 * Sends a cart action (quantity, and add-ons' own: suggestions, coupons) with the nonce, shows the new cart and
	 * tells the theme. An old nonce is renewed once. Resolves with the answer, or null after an error.
	 *
	 * @param {string} url       The wc-ajax address.
	 * @param {Object} fields    Form fields.
	 * @param {Object} [options] { focusKey: cart item to keep focus on, added: true when something was added }.
	 */
	function post( url, fields, options, retried ) {
		options = options || {};
		if ( busy ) {
			return window.Promise.resolve( null );
		}
		busy = true;
		root.classList.add( 'is-busy' );
		var data = new window.FormData();
		Object.keys( fields || {} ).forEach( function ( name ) {
			data.append( name, String( fields[ name ] ) );
		} );
		data.append( 'nonce', state.nonce );

		function done() {
			busy = false;
			root.classList.remove( 'is-busy' );
		}

		return window.fetch( url, { method: 'POST', body: data, credentials: 'same-origin', headers: { Accept: 'application/json' } } )
			.then( function ( response ) {
				if ( response.status === 403 && ! retried ) {
					return { retry: true };
				}
				return response.json();
			} )
			.then( function ( res ) {
				done();
				if ( res && res.retry ) {
					// An old nonce (the page was open a long time): get a new one and try once more.
					return load().then( function () {
						return post( url, fields, options, true );
					} );
				}
				if ( ! res || typeof res.html !== 'string' ) {
					showError( res && res.message );
					return null;
				}
				seq++; // An older cart answer still on its way must not replace this one.
				apply( res, options.focusKey );
				tellOthers( res.fragments, res.hash, !! options.added );
				return res;
			} )
			.catch( function () {
				done();
				showError();
				return null;
			} );
	}

	function setQty( key, qty ) {
		var item = body.querySelector( '.cartbrim__item[data-key="' + key + '"]' );
		if ( item ) {
			item.classList.add( 'is-updating' );
		}
		post( cfg.ajax.qty, { key: key, qty: qty }, { focusKey: key } ).then( function ( res ) {
			if ( ! res && item ) {
				item.classList.remove( 'is-updating' );
			}
		} );
	}

	root.addEventListener( 'click', function ( event ) {
		var t = event.target;
		if ( ! t || ! t.closest ) {
			return;
		}
		if ( t.closest( '[data-cartbrim-close]' ) ) {
			event.preventDefault();
			close();
			return;
		}
		var item = t.closest( '.cartbrim__item' );
		if ( ! item ) {
			return;
		}
		var key = item.getAttribute( 'data-key' );
		var step = t.closest( '[data-cartbrim-step]' );
		if ( step && ! step.disabled ) {
			setQty( key, Math.max( 0, parseInt( item.getAttribute( 'data-qty' ), 10 ) + parseInt( step.getAttribute( 'data-cartbrim-step' ), 10 ) ) );
		} else if ( t.closest( '[data-cartbrim-remove]' ) ) {
			setQty( key, 0 );
		}
	} );

	// Keyboard: Escape closes; Tab stays inside the open panel.
	root.addEventListener( 'keydown', function ( event ) {
		if ( event.key === 'Escape' ) {
			event.preventDefault();
			close();
			return;
		}
		if ( event.key !== 'Tab' ) {
			return;
		}
		var list = Array.prototype.filter.call(
			panel.querySelectorAll( 'a[href], button:not([disabled]), input:not([disabled]):not([type=hidden]), select, textarea, [tabindex]:not([tabindex="-1"])' ),
			function ( el ) {
				return el.offsetParent !== null || el === document.activeElement;
			}
		);
		if ( ! list.length ) {
			event.preventDefault();
			panel.focus();
			return;
		}
		var first = list[ 0 ];
		var last = list[ list.length - 1 ];
		if ( event.shiftKey && ( document.activeElement === first || document.activeElement === panel ) ) {
			event.preventDefault();
			last.focus();
		} else if ( ! event.shiftKey && document.activeElement === last ) {
			event.preventDefault();
			first.focus();
		}
	} );

	// Corner cart button.

	if ( bubble ) {
		bubble.addEventListener( 'click', function ( event ) {
			event.preventDefault();
			openFresh();
		} );
	}

	// Keep the corner button above bars fixed at the bottom of the screen (Storefront's phone bar, CartPin's bar).
	var liftQueued = false;
	function lift() {
		if ( ! bubble || bubble.hidden ) {
			return;
		}
		var extra = 0;
		document.querySelectorAll( cfg.liftAbove || '.storefront-handheld-footer-bar, #satcbar.is-visible' ).forEach( function ( el ) {
			var style = window.getComputedStyle( el );
			var box = el.getBoundingClientRect();
			if ( style.position === 'fixed' && style.display !== 'none' && style.visibility !== 'hidden' && box.height > 0 && box.bottom >= window.innerHeight - 2 && box.top > window.innerHeight / 2 ) {
				extra = Math.max( extra, Math.round( window.innerHeight - box.top ) );
			}
		} );
		bubble.style.setProperty( '--cartbrim-lift', extra + 'px' );
	}
	function queueLift() {
		if ( ! liftQueued ) {
			liftQueued = true;
			window.requestAnimationFrame( function () {
				liftQueued = false;
				lift();
			} );
		}
	}
	window.addEventListener( 'scroll', queueLift, { passive: true } );
	window.addEventListener( 'resize', queueLift );

	// Links to the cart page and the Mini-Cart block's button open the side cart instead.

	function isCartUrl( href ) {
		try {
			var a = new window.URL( href, window.location.href );
			var c = new window.URL( cfg.cartUrl, window.location.href );
			var path = function ( u ) {
				return u.pathname.replace( /\/+$/, '' );
			};
			return a.origin === c.origin && path( a ) === path( c ) && a.search === c.search;
		} catch ( e ) {
			return false;
		}
	}

	if ( cfg.cartLinks ) {
		document.addEventListener( 'click', function ( event ) {
			if ( event.defaultPrevented || event.button !== 0 || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey ) {
				return;
			}
			var t = event.target;
			if ( ! t || ! t.closest || t.closest( '#cartbrim' ) || t.closest( '[data-cartbrim-skip]' ) ) {
				return;
			}
			var mini = t.closest( '.wc-block-mini-cart__button' );
			var link = mini ? null : t.closest( 'a[href]' );
			if ( ! mini && ( ! link || link.target === '_blank' || link.hasAttribute( 'download' ) || ! isCartUrl( link.href ) ) ) {
				return;
			}
			event.preventDefault();
			event.stopPropagation();
			event.stopImmediatePropagation();
			openFresh();
		}, true );
	}

	// Add to cart on product pages without a page reload.

	function productId( form, submitter ) {
		if ( submitter && submitter.name === 'add-to-cart' && submitter.value ) {
			return submitter.value;
		}
		var field = form.querySelector( '[name="add-to-cart"]' );
		if ( field && field.value ) {
			return field.value;
		}
		return form.getAttribute( 'data-product_id' ) || '';
	}

	function canAjax( form, submitter ) {
		if ( form.hasAttribute( 'data-wp-on--submit' ) || ( form.getAttribute( 'method' ) || 'get' ).toLowerCase() !== 'post' ) {
			return false;
		}
		if ( submitter && submitter.name && submitter.name !== 'add-to-cart' ) {
			return false;
		}
		var buyNow = false;
		new window.FormData( form ).forEach( function ( value, name ) {
			if ( /buy[_-]?now/i.test( name ) ) {
				buyNow = true;
			}
		} );
		return ! buyNow && productId( form, submitter ) !== '';
	}

	function formNotice( form, text ) {
		var box = form.parentNode.querySelector( '.cartbrim-form-notice' );
		if ( ! text ) {
			if ( box ) {
				box.parentNode.removeChild( box );
			}
			return;
		}
		if ( ! box ) {
			box = document.createElement( 'p' );
			box.className = 'cartbrim-form-notice';
			box.setAttribute( 'role', 'alert' );
			form.parentNode.insertBefore( box, form.nextSibling );
		}
		box.textContent = text;
	}

	// Without the script's help (network trouble), send the form the normal way.
	function sendNormally( form, id ) {
		var field = document.createElement( 'input' );
		field.type = 'hidden';
		field.name = 'add-to-cart';
		field.value = id;
		form.appendChild( field );
		form.setAttribute( 'data-cartbrim-normal', '1' );
		window.HTMLFormElement.prototype.submit.call( form );
	}

	function ajaxAdd( form, submitter, retried ) {
		var button = submitter || form.querySelector( '[type="submit"]' );
		var id = productId( form, submitter );
		if ( button ) {
			button.classList.add( 'loading' );
			button.setAttribute( 'aria-busy', 'true' );
			button.disabled = true;
		}
		formNotice( form, '' );

		function idle() {
			if ( button ) {
				button.classList.remove( 'loading' );
				button.removeAttribute( 'aria-busy' );
				button.disabled = false;
			}
		}

		// The add needs the nonce from the cart answer. A page opened with an empty cart has none yet: ask for it first.
		( state.nonce ? window.Promise.resolve() : load() )
			.then( function () {
				var data = new window.FormData( form );
				data.delete( 'add-to-cart' );
				data.append( 'cartbrim_product', id );
				data.append( 'nonce', state.nonce );
				return window.fetch( cfg.ajax.add, { method: 'POST', body: data, credentials: 'same-origin', headers: { Accept: 'application/json' } } );
			} )
			.then( function ( response ) {
				return response.status === 403 ? { retry: true } : response.json();
			} )
			.then( function ( res ) {
				idle();
				if ( res && res.retry ) {
					if ( retried ) {
						sendNormally( form, id );
						return;
					}
					// An old nonce (the page was open a long time, or the shopper logged in): get a new one, try once more.
					state.nonce = '';
					ajaxAdd( form, submitter, true );
					return;
				}
				if ( ! res || ! res.ok ) {
					formNotice( form, ( res && res.message ) || i18n.error );
					return;
				}
				seq++; // An older cart answer still on its way must not replace this one.
				apply( res );
				tellOthers( res.fragments, res.hash, true );
				if ( res.redirect ) {
					window.location.href = res.redirect;
					return;
				}
				if ( cfg.openOnAdd ) {
					open();
				} else if ( button ) {
					button.classList.add( 'added' );
				}
			} )
			.catch( function () {
				idle();
				sendNormally( form, id );
			} );
	}

	if ( cfg.ajaxAdd ) {
		document.addEventListener( 'submit', function ( event ) {
			var form = event.target;
			if ( event.defaultPrevented || ! form || ! form.matches || ! form.matches( 'form.cart' ) || form.hasAttribute( 'data-cartbrim-normal' ) ) {
				return;
			}
			if ( ! canAjax( form, event.submitter ) ) {
				return;
			}
			event.preventDefault();
			ajaxAdd( form, event.submitter );
		} );
	}

	// Cart changes made elsewhere.

	function watch() {
		var $ = window.jQuery;
		if ( $ ) {
			$( document.body ).on( 'added_to_cart', onAdded );
			$( document.body ).on( 'removed_from_cart updated_cart_totals updated_wc_div wc_cart_emptied', onChanged );
		}
		document.body.addEventListener( 'wc-blocks_added_to_cart', onAdded );
		document.body.addEventListener( 'wc-blocks_removed_from_cart', onChanged );
	}

	function start() {
		watch();
		if ( hasCart() ) {
			load().then( function ( data ) {
				// After an add with a page reload, the side cart opens with "… was added to your cart".
				if ( data && data.added && cfg.openOnAdd ) {
					open();
				}
			} );
		} else {
			setCount( 0, '' );
		}
		lift();
	}

	// Coming back with the browser's Back button can show an old page: read the cart again.
	window.addEventListener( 'pageshow', function ( event ) {
		if ( event.persisted ) {
			load();
		}
	} );

	if ( document.readyState === 'loading' ) {
		document.addEventListener( 'DOMContentLoaded', start );
	} else {
		start();
	}

	window.cartbrim = { open: openFresh, close: close, refresh: load, post: post, isOpen: isOpen };
}() );
