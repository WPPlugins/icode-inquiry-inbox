/**
 * Inquiry Inbox – source attribution (vanilla JS, no dependencies). File: assets/js/iib-source.js
 *
 * Stores the first touch (never overwritten) and the last touch (only overwritten when a
 * new campaign or an external referrer appears) in localStorage and a first-party cookie
 * that the PHP form adapters read in the same request as the form submission.
 *
 * Runs client-side, so it works with page caching. Config comes from window.inquiryInboxConfig:
 *   wait   – wait for consent (InquiryInbox.grantConsent() or the "iib:consent-granted" event)
 *   cookie – cookie / storage name (default "iib_attr")
 *   days   – cookie lifetime (default 90)
 *   ignore – hostnames treated as internal (e.g. your booking engine)
 */
( function ( w, d ) {
	'use strict';

	var cfg = w.inquiryInboxConfig || w.iibConfig || {}; // iibConfig: pages cached before 1.0.
	var NAME = cfg.cookie || 'iib_attr';
	var DAYS = cfg.days || 90;
	var IGNORE = ( cfg.ignore || [] ).concat( [ location.hostname ] );
	var KEYS = {
		utm_source: 's',
		utm_medium: 'm',
		utm_campaign: 'c',
		utm_term: 't',
		utm_content: 'n',
		gclid: 'g',
		gbraid: 'gb',
		wbraid: 'wb',
		fbclid: 'fb',
		msclkid: 'ms',
	};
	var api = ( w.InquiryInbox = w.InquiryInbox || {} );
	var done = false;

	function clip( v, n ) {
		return String( v || '' ).slice( 0, n || 150 );
	}

	function parse( v ) {
		try {
			var o = JSON.parse( v );
			return o && typeof o === 'object' ? o : null;
		} catch ( e ) {
			return null;
		}
	}

	function readCookie() {
		var m = d.cookie.match( new RegExp( '(?:^|; )' + NAME + '=([^;]*)' ) );
		return m ? parse( decodeURIComponent( m[ 1 ] ) ) : null;
	}

	function readStore() {
		try {
			return parse( w.localStorage.getItem( NAME ) );
		} catch ( e ) {
			return null;
		}
	}

	function write( data ) {
		var v = JSON.stringify( data );
		try {
			w.localStorage.setItem( NAME, v );
		} catch ( e ) {}
		d.cookie =
			NAME +
			'=' +
			encodeURIComponent( v ) +
			'; path=/; max-age=' +
			DAYS * 86400 +
			'; SameSite=Lax' +
			( location.protocol === 'https:' ? '; Secure' : '' );
	}

	function externalReferrer() {
		if ( ! d.referrer ) {
			return '';
		}
		try {
			var r = new URL( d.referrer );
			var host = r.hostname.replace( /^www\./, '' );
			for ( var i = 0; i < IGNORE.length; i++ ) {
				var ig = String( IGNORE[ i ] ).replace( /^www\./, '' );
				if ( host === ig || host.slice( -ig.length - 1 ) === '.' + ig ) {
					return '';
				}
			}
			return clip( r.origin + r.pathname, 200 );
		} catch ( e ) {
			return '';
		}
	}

	function currentTouch() {
		var q = new URLSearchParams( location.search );
		var t = {};
		var hit = false;
		for ( var k in KEYS ) {
			if ( q.get( k ) ) {
				t[ KEYS[ k ] ] = clip( q.get( k ) );
				hit = true;
			}
		}
		var ref = externalReferrer();
		if ( ref ) {
			t.r = ref;
			hit = true;
		}
		t.l = clip( location.pathname, 200 );
		t.ts = Math.round( Date.now() / 1000 );
		return { t: t, hit: hit };
	}

	function run() {
		if ( done ) {
			return;
		}
		done = true;
		var data = readStore() || readCookie() || {};
		var c = currentTouch();
		if ( ! data.f ) {
			data.f = c.t;
		}
		if ( c.hit || ! data.l ) {
			data.l = c.t;
		}
		write( data );
	}

	api.grantConsent = run;
	api.revokeConsent = function () {
		done = false;
		try {
			w.localStorage.removeItem( NAME );
		} catch ( e ) {}
		d.cookie = NAME + '=; path=/; max-age=0; SameSite=Lax';
	};

	if ( ! cfg.wait || w.iibConsentGranted ) {
		run();
	} else {
		d.addEventListener( 'iib:consent-granted', run );
	}
} )( window, document );
