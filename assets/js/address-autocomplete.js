/**
 * Eshkolit — Israeli city & street autocomplete.
 * Works on the classic checkout, the block checkout and My Account → Addresses.
 * No dependencies. Data: static JSON files shipped with the plugin (no server calls, no PHP).
 */
( function () {
	'use strict';

	var cfg = window.eshkolitAddress || {};
	var MAX = 8;

	var CITY_SEL = '#billing_city,#shipping_city,#billing-city,#shipping-city';
	var STREET_SEL = '#billing_address_1,#shipping_address_1,#billing-address_1,#shipping-address_1';

	var cities = null;          // [{i, n, a, w, _n, _a}]
	var citiesLoading = null;
	var streetsCache = {};      // city id -> [{s, _n}]
	var chosen = { billing: null, shipping: null }; // prefix -> city object

	/* ---------- helpers ---------- */

	// Must stay identical to Eshkolit_Cities::normalize() in PHP.
	function normalize( s ) {
		return String( s || '' )
			.toLowerCase()
			.replace( /["'`״׳’‘”“]/g, '' )
			.replace( /[-–—־.,]/g, ' ' )
			.replace( /קריית/g, 'קרית' )
			.replace( /\s+/g, ' ' )
			.trim();
	}

	function prefixOf( input ) {
		return input.id.indexOf( 'shipping' ) === 0 ? 'shipping' : 'billing';
	}

	function countryOf( prefix ) {
		var el = document.getElementById( prefix + '_country' ) || document.getElementById( prefix + '-country' );
		return ( el && el.value ) ? el.value : ( cfg.defaultCountry || 'IL' );
	}

	// Set a value so that React (block checkout) and jQuery (classic checkout) both notice.
	function setValue( input, value ) {
		var setter = Object.getOwnPropertyDescriptor( HTMLInputElement.prototype, 'value' ).set;
		setter.call( input, value );
		input.dispatchEvent( new Event( 'input', { bubbles: true } ) );
		input.dispatchEvent( new Event( 'change', { bubbles: true } ) );
	}

	function loadCities() {
		if ( cities ) {
			return Promise.resolve( cities );
		}
		if ( ! citiesLoading ) {
			citiesLoading = fetch( cfg.dataUrl + 'cities.json?v=' + cfg.version )
				.then( function ( r ) { return r.json(); } )
				.then( function ( list ) {
					list.forEach( function ( c ) {
						c._n = normalize( c.n );
						c._a = c.a.map( normalize );
					} );
					cities = list;
					return cities;
				} );
		}
		return citiesLoading;
	}

	function loadStreets( city ) {
		if ( streetsCache[ city.i ] ) {
			return Promise.resolve( streetsCache[ city.i ] );
		}
		return fetch( cfg.dataUrl + 'streets/' + city.i + '.json?v=' + cfg.version )
			.then( function ( r ) { return r.ok ? r.json() : []; } )
			.then( function ( list ) {
				streetsCache[ city.i ] = list.map( function ( s ) { return { s: s, _n: normalize( s ) }; } );
				return streetsCache[ city.i ];
			} );
	}

	function findOfficial( typed ) {
		var q = normalize( typed );
		if ( ! q || ! cities ) {
			return null;
		}
		var hit = null;
		cities.some( function ( c ) {
			if ( c._n === q ) { hit = c; return true; }
			return false;
		} );
		if ( ! hit ) {
			cities.some( function ( c ) {
				if ( c._a.indexOf( q ) !== -1 ) { hit = c; return true; }
				return false;
			} );
		}
		return hit;
	}

	// 0 = exact, 1 = starts with, 2 = a word starts with, 3 = contains, -1 = no match.
	function score( text, q ) {
		if ( text === q ) { return 0; }
		if ( text.indexOf( q ) === 0 ) { return 1; }
		if ( text.indexOf( ' ' + q ) !== -1 ) { return 2; }
		if ( text.indexOf( q ) !== -1 ) { return 3; }
		return -1;
	}

	function searchCities( typed ) {
		var q = normalize( typed );
		if ( ! q ) { return []; }
		var out = [];
		cities.forEach( function ( c ) {
			var best = score( c._n, q );
			c._a.forEach( function ( a ) {
				var s = score( a, q );
				if ( s !== -1 && ( best === -1 || s < best ) ) { best = s; }
			} );
			if ( best !== -1 ) { out.push( { c: c, s: best } ); }
		} );
		out.sort( function ( x, y ) { return x.s - y.s || y.c.w - x.c.w; } );
		return out.slice( 0, MAX ).map( function ( x ) { return x.c; } );
	}

	// The street part of "הרצל 12 דירה 3" is "הרצל"; also drop a leading "רחוב"/"רח'".
	function splitStreet( value ) {
		var m = String( value || '' ).match( /^([^\d]*)(.*)$/ );
		var name = ( m ? m[ 1 ] : value ).replace( /^\s*(רחוב|רח'|רח׳|רח)\s+/, '' );
		return { name: name.trim(), rest: m ? m[ 2 ].trim() : '' };
	}

	function searchStreets( list, typed ) {
		var q = normalize( typed );
		if ( ! q ) { return []; }
		var out = [];
		list.forEach( function ( st ) {
			var s = score( st._n, q );
			if ( s !== -1 ) { out.push( { st: st, s: s } ); }
		} );
		out.sort( function ( x, y ) { return x.s - y.s || x.st.s.length - y.st.s.length; } );
		return out.slice( 0, MAX ).map( function ( x ) { return x.st.s; } );
	}

	/* ---------- dropdown ---------- */

	var box = null;
	var boxFor = null;
	var items = [];
	var active = -1;
	var onPick = null;

	function ensureBox() {
		if ( box ) { return box; }
		box = document.createElement( 'div' );
		box.className = 'ilc-ac';
		box.setAttribute( 'role', 'listbox' );
		box.id = 'ilc-ac-list';
		box.dir = 'rtl';
		box.addEventListener( 'mousedown', function ( e ) {
			e.preventDefault(); // keep focus in the input
			var li = e.target.closest( '.ilc-ac-item' );
			if ( li && li.dataset.index !== undefined ) {
				pick( parseInt( li.dataset.index, 10 ) );
			}
		} );
		document.body.appendChild( box );
		window.addEventListener( 'scroll', place, true );
		window.addEventListener( 'resize', place );
		return box;
	}

	function place() {
		if ( ! box || ! boxFor || box.hidden ) { return; }
		var r = boxFor.getBoundingClientRect();
		box.style.top = ( r.bottom + window.scrollY ) + 'px';
		box.style.left = ( r.left + window.scrollX ) + 'px';
		box.style.width = r.width + 'px';
	}

	function show( input, list, pickFn, emptyText ) {
		ensureBox();
		boxFor = input;
		items = list;
		onPick = pickFn;
		active = list.length ? 0 : -1;
		box.innerHTML = '';
		if ( ! list.length ) {
			if ( ! emptyText ) { hide(); return; }
			var empty = document.createElement( 'div' );
			empty.className = 'ilc-ac-empty';
			empty.textContent = emptyText;
			box.appendChild( empty );
		}
		list.forEach( function ( text, i ) {
			var el = document.createElement( 'div' );
			el.className = 'ilc-ac-item' + ( i === active ? ' is-active' : '' );
			el.setAttribute( 'role', 'option' );
			el.id = 'ilc-ac-opt-' + i;
			el.dataset.index = i;
			el.textContent = text;
			box.appendChild( el );
		} );
		box.hidden = false;
		input.setAttribute( 'aria-expanded', 'true' );
		input.setAttribute( 'aria-controls', 'ilc-ac-list' );
		place();
	}

	function hide() {
		if ( box ) { box.hidden = true; }
		if ( boxFor ) { boxFor.setAttribute( 'aria-expanded', 'false' ); }
		items = [];
		active = -1;
	}

	function move( d ) {
		if ( ! items.length ) { return; }
		active = ( active + d + items.length ) % items.length;
		Array.prototype.forEach.call( box.querySelectorAll( '.ilc-ac-item' ), function ( el, i ) {
			el.classList.toggle( 'is-active', i === active );
			if ( i === active ) {
				el.scrollIntoView( { block: 'nearest' } );
				boxFor.setAttribute( 'aria-activedescendant', el.id );
			}
		} );
	}

	function pick( i ) {
		if ( i < 0 || i >= items.length ) { return; }
		var fn = onPick;
		var value = items[ i ];
		hide();
		fn( value );
	}

	function onKey( e ) {
		if ( ! box || box.hidden || boxFor !== e.target ) { return; }
		if ( e.key === 'ArrowDown' ) { e.preventDefault(); move( 1 ); }
		else if ( e.key === 'ArrowUp' ) { e.preventDefault(); move( -1 ); }
		else if ( e.key === 'Enter' && active !== -1 ) { e.preventDefault(); pick( active ); }
		else if ( e.key === 'Escape' ) { hide(); }
		else if ( e.key === 'Tab' && active !== -1 && items.length ) { pick( active ); }
	}

	/* ---------- city field ---------- */

	function bindCity( input ) {
		var prefix = prefixOf( input );
		input.setAttribute( 'autocomplete', 'off' );
		input.setAttribute( 'role', 'combobox' );
		input.setAttribute( 'aria-autocomplete', 'list' );

		loadCities().then( function () {
			chosen[ prefix ] = findOfficial( input.value );
			if ( chosen[ prefix ] ) { loadStreets( chosen[ prefix ] ); }
		} );

		input.addEventListener( 'input', function ( e ) {
			if ( ! e.isTrusted ) { return; } // our own setValue()
			if ( countryOf( prefix ) !== 'IL' ) { hide(); return; }
			chosen[ prefix ] = null;
			loadCities().then( function () {
				if ( document.activeElement !== input ) { return; }
				var list = searchCities( input.value );
				show( input, list.map( function ( c ) { return c.n; } ), function ( name ) {
					var c = findOfficial( name );
					chosen[ prefix ] = c;
					setValue( input, name );
					if ( c ) { loadStreets( c ); }
				}, input.value.trim() ? ( cfg.i18n && cfg.i18n.noCity ) : '' );
			} );
		} );

		input.addEventListener( 'keydown', onKey );

		input.addEventListener( 'blur', function () {
			setTimeout( function () {
				if ( boxFor === input ) { hide(); }
			}, 120 );
			if ( countryOf( prefix ) !== 'IL' ) { return; }
			// Typed a known variant without picking from the list (ת"א, ראשלצ…): show the official name.
			loadCities().then( function () {
				var c = findOfficial( input.value );
				chosen[ prefix ] = c;
				if ( c && c.n !== input.value ) { setValue( input, c.n ); }
				if ( c ) { loadStreets( c ); }
			} );
		} );
	}

	/* ---------- street field ---------- */

	function bindStreet( input ) {
		var prefix = prefixOf( input );
		input.setAttribute( 'autocomplete', 'off' );
		input.setAttribute( 'role', 'combobox' );
		input.setAttribute( 'aria-autocomplete', 'list' );

		function suggest() {
			if ( countryOf( prefix ) !== 'IL' ) { hide(); return; }
			var city = chosen[ prefix ];
			if ( ! city ) {
				// The city field may have been filled by the browser or the account; try it now.
				var cityInput = document.getElementById( prefix + '_city' ) || document.getElementById( prefix + '-city' );
				city = cityInput ? findOfficial( cityInput.value ) : null;
				chosen[ prefix ] = city;
			}
			if ( ! city ) {
				show( input, [], null, cfg.i18n && cfg.i18n.pickCity );
				return;
			}
			var parts = splitStreet( input.value );
			if ( parts.rest ) { hide(); return; } // already typing the house number
			loadStreets( city ).then( function ( list ) {
				if ( document.activeElement !== input ) { return; }
				if ( ! list.length ) { hide(); return; } // village without a street list: free text
				var found = searchStreets( list, parts.name );
				show( input, found, function ( street ) {
					setValue( input, street + ' ' );
					input.focus();
					var end = input.value.length;
					input.setSelectionRange( end, end );
				}, parts.name ? ( cfg.i18n && cfg.i18n.noStreet ) : '' );
			} );
		}

		input.addEventListener( 'input', function ( e ) {
			if ( e.isTrusted ) { loadCities().then( suggest ); }
		} );
		input.addEventListener( 'focus', function () {
			if ( ! input.value.trim() ) { loadCities().then( suggest ); }
		} );
		input.addEventListener( 'keydown', onKey );
		input.addEventListener( 'blur', function () {
			setTimeout( function () {
				if ( boxFor === input ) { hide(); }
			}, 120 );
		} );
	}

	/* ---------- wiring ---------- */

	function bindAll() {
		document.querySelectorAll( CITY_SEL ).forEach( function ( el ) {
			if ( el.tagName === 'INPUT' && ! el.dataset.eshkolitBound ) {
				el.dataset.eshkolitBound = '1';
				bindCity( el );
			}
		} );
		document.querySelectorAll( STREET_SEL ).forEach( function ( el ) {
			if ( el.tagName === 'INPUT' && ! el.dataset.eshkolitBound ) {
				el.dataset.eshkolitBound = '1';
				bindStreet( el );
			}
		} );
	}

	function start() {
		bindAll();
		// The block checkout renders (and re-renders) its fields with React: bind new ones as they appear.
		new MutationObserver( bindAll ).observe( document.body, { childList: true, subtree: true } );
	}

	if ( document.readyState === 'loading' ) {
		document.addEventListener( 'DOMContentLoaded', start );
	} else {
		start();
	}

	// For tests.
	window.eshkolitAddressInternals = { normalize: normalize, splitStreet: splitStreet };
} )();
