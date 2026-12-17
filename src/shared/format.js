/**
 * Formatting helpers. Dates use the site timezone; numbers use the user's locale.
 */
import { __, sprintf } from '@wordpress/i18n';
import { getSettings } from '@wordpress/date';

export const data = window.inquiryInboxData || {};

const locale = data.locale || undefined;

const siteTimezone = () => {
	try {
		const tz = getSettings().timezone;
		return ( tz && tz.string ) || undefined;
	} catch ( e ) {
		return undefined;
	}
};

export const formatDateTime = ( iso ) => {
	if ( ! iso ) {
		return '';
	}
	try {
		return new Intl.DateTimeFormat( locale, {
			dateStyle: 'medium',
			timeStyle: 'short',
			timeZone: siteTimezone(),
		} ).format( new Date( iso ) );
	} catch ( e ) {
		return new Date( iso ).toLocaleString();
	}
};

export const formatTime = ( iso ) => {
	if ( ! iso ) {
		return '';
	}
	const d = new Date( iso );
	const now = new Date();
	const sameDay = d.toDateString() === now.toDateString();
	try {
		return new Intl.DateTimeFormat(
			locale,
			sameDay
				? { timeStyle: 'short', timeZone: siteTimezone() }
				: { day: 'numeric', month: 'short', timeZone: siteTimezone() }
		).format( d );
	} catch ( e ) {
		return d.toLocaleDateString();
	}
};

/** Y-m-d (no timezone) → localized date. */
export const formatDate = ( ymd ) => {
	if ( ! ymd ) {
		return '';
	}
	try {
		return new Intl.DateTimeFormat( locale, {
			dateStyle: 'medium',
			timeZone: 'UTC',
		} ).format( new Date( ymd + 'T00:00:00Z' ) );
	} catch ( e ) {
		return ymd;
	}
};

export const nights = ( from, to ) => {
	if ( ! from || ! to ) {
		return null;
	}
	const n = Math.round(
		( new Date( to + 'T00:00:00Z' ) - new Date( from + 'T00:00:00Z' ) ) /
			86400000
	);
	return n > 0 ? n : null;
};

export const formatDuration = ( minutes ) => {
	const m = Math.max( 0, Math.round( minutes || 0 ) );
	if ( m < 60 ) {
		/* translators: %d: minutes */
		return sprintf( __( '%d min', 'icode-inquiry-inbox' ), m );
	}
	const h = Math.floor( m / 60 );
	if ( h < 24 ) {
		const rest = m % 60;
		return rest
			? /* translators: 1: hours, 2: minutes */
			  sprintf( __( '%1$d h %2$d min', 'icode-inquiry-inbox' ), h, rest )
			: /* translators: %d: hours */
			  sprintf( __( '%d h', 'icode-inquiry-inbox' ), h );
	}
	const d = Math.floor( h / 24 );
	const rh = h % 24;
	return rh
		? /* translators: 1: days, 2: hours */
		  sprintf( __( '%1$d d %2$d h', 'icode-inquiry-inbox' ), d, rh )
		: /* translators: %d: days */
		  sprintf( __( '%d d', 'icode-inquiry-inbox' ), d );
};

export const formatMoney = ( value, currency ) => {
	if ( value === null || value === undefined || value === '' ) {
		return '';
	}
	try {
		return new Intl.NumberFormat( locale, {
			style: 'currency',
			currency: currency || data.currency || 'EUR',
		} ).format( value );
	} catch ( e ) {
		return `${ value } ${ currency }`;
	}
};

export const formatNumber = ( n ) => {
	try {
		return new Intl.NumberFormat( locale ).format( n );
	} catch ( e ) {
		return String( n );
	}
};

export const segmentOf = ( slug ) =>
	( data.segments || [] ).find( ( s ) => s.slug === slug ) || {
		slug,
		label: slug,
		color: '#646970',
	};

export const statusLabel = ( s ) => ( data.statuses || {} )[ s ] || s;

export const channelLabel = ( c ) => ( data.channels || {} )[ c ] || c;

export const initials = ( name ) =>
	( name || '' )
		.split( /\s+/ )
		.filter( Boolean )
		.slice( 0, 2 )
		.map( ( p ) => p[ 0 ].toUpperCase() )
		.join( '' );

/** Readable text colour for a hex background. */
export const contrastText = ( hex ) => {
	const h = ( hex || '#646970' ).replace( '#', '' );
	const full = h.length === 3 ? h.replace( /./g, '$&$&' ) : h;
	const r = parseInt( full.slice( 0, 2 ), 16 );
	const g = parseInt( full.slice( 2, 4 ), 16 );
	const b = parseInt( full.slice( 4, 6 ), 16 );
	return ( r * 299 + g * 587 + b * 114 ) / 1000 > 150 ? '#1d2327' : '#fff';
};

/** Y-m-d of an ISO time in the site timezone. */
export const siteDay = ( iso ) => {
	try {
		return new Intl.DateTimeFormat( 'en-CA', {
			timeZone: data.timezone || siteTimezone(),
			year: 'numeric',
			month: '2-digit',
			day: '2-digit',
		} ).format( iso ? new Date( iso ) : new Date() );
	} catch ( e ) {
		return ( iso || new Date().toISOString() ).slice( 0, 10 );
	}
};

const dayDiff = ( a, b ) =>
	Math.round( ( new Date( a + 'T00:00:00Z' ) - new Date( b + 'T00:00:00Z' ) ) / 86400000 );

/** Hour (0–23) now in the site timezone. */
export const siteHour = () => {
	try {
		return parseInt(
			new Intl.DateTimeFormat( 'en-GB', { timeZone: data.timezone || siteTimezone(), hour: '2-digit', hourCycle: 'h23' } ).format( new Date() ),
			10
		);
	} catch ( e ) {
		return new Date().getHours();
	}
};

/** Date group of an ISO time: today, yesterday, week (this week), older. */
export const dateGroup = ( iso ) => {
	const today = siteDay();
	const day = siteDay( iso );
	const diff = dayDiff( today, day );
	if ( diff <= 0 ) {
		return 'today';
	}
	if ( diff === 1 ) {
		return 'yesterday';
	}
	let startOfWeek = 1;
	try {
		startOfWeek = getSettings().l10n.startOfWeek ?? 1;
	} catch ( e ) {}
	const weekday = new Date( today + 'T00:00:00Z' ).getUTCDay();
	const sinceWeekStart = ( weekday - startOfWeek + 7 ) % 7;
	return diff <= sinceWeekStart ? 'week' : 'older';
};

/** Short duration for pills: "45 min", "5 h", "1 h 20 min", "3 d". */
export const formatShortDuration = ( minutes ) => formatDuration( minutes );

const rgb = ( hex ) => {
	const h = ( hex || '#5b6474' ).replace( '#', '' );
	const full = h.length === 3 ? h.replace( /./g, '$&$&' ) : h;
	return [ 0, 2, 4 ].map( ( i ) => parseInt( full.slice( i, i + 2 ), 16 ) || 0 );
};
const toHex = ( c ) => '#' + c.map( ( v ) => Math.round( v ).toString( 16 ).padStart( 2, '0' ) ).join( '' );
const luminance = ( c ) => {
	const [ r, g, b ] = c.map( ( v ) => {
		const s = v / 255;
		return s <= 0.03928 ? s / 12.92 : Math.pow( ( s + 0.055 ) / 1.055, 2.4 );
	} );
	return 0.2126 * r + 0.7152 * g + 0.0722 * b;
};
export const contrastRatio = ( a, b ) => {
	const l1 = luminance( rgb( a ) );
	const l2 = luminance( rgb( b ) );
	return ( Math.max( l1, l2 ) + 0.05 ) / ( Math.min( l1, l2 ) + 0.05 );
};

/** Design tints for the default segment colours; other colours get a 10 % tint. */
const TINTS = {
	'#5b3ba8': '#f1ecfb',
	'#1f6b52': '#e5f3ee',
	'#1d5fd1': '#e8f0fd',
	'#8a4b0c': '#fdf0e1',
	'#475467': '#eef0f3',
	'#b42318': '#fdecea',
	'#5b6474': '#eef0f3',
	'#8a2424': '#fbeaea',
};

/** Chip colours for a segment colour: text in the colour on a light tint (contrast ≥ 4.5:1). */
export const chipColors = ( hex ) => {
	const key = ( hex || '' ).toLowerCase();
	const bg = TINTS[ key ] || toHex( rgb( key ).map( ( v ) => v * 0.1 + 255 * 0.9 ) );
	const fg = contrastRatio( key, bg ) >= 4.5 ? key : '#161b26';
	return { background: bg, color: fg };
};

/** "2027-06" → "June 2027" in the site locale. */
export const formatMonth = ( ym ) => {
	try {
		return new Intl.DateTimeFormat( locale, { month: 'long', year: 'numeric', timeZone: 'UTC' } ).format( new Date( ym + '-15T12:00:00Z' ) );
	} catch ( e ) {
		return ym;
	}
};
