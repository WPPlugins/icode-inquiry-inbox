/**
 * Own stroke icon set (24×24, 1.8px, round caps). Inline SVG, no icon font, no external files.
 */
const PATHS = {
	inbox: 'M3 13h5l1.5 3h5L16 13h5M5.5 5h13L21 13v5a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-5l2.5-8Z',
	calendar: 'M7 3v3m10-3v3M4 9h16M6 5h12a2 2 0 0 1 2 2v12a2 2 0 0 1-2 2H6a2 2 0 0 1-2-2V7a2 2 0 0 1 2-2Z',
	alert: 'M12 9v4m0 4h.01M10.3 3.9 2.4 18a2 2 0 0 0 1.7 3h15.8a2 2 0 0 0 1.7-3L13.7 3.9a2 2 0 0 0-3.4 0Z',
	clock: 'M12 21a9 9 0 1 0 0-18 9 9 0 0 0 0 18Zm0-13v4l3 2',
	bell: 'M6 8a6 6 0 1 1 12 0c0 7 3 9 3 9H3s3-2 3-9Zm4.3 13a1.94 1.94 0 0 0 3.4 0',
	download: 'M12 4v11m0 0-4-4m4 4 4-4M4 19h16',
	plus: 'M12 5v14M5 12h14',
	search: 'M11 18a7 7 0 1 0 0-14 7 7 0 0 0 0 14Zm9 2-4-4',
	save: 'M5 3h11l3 3v13a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2V3Zm3 0v5h7V3M8 21v-7h8v7',
	list: 'M4 6h16M4 12h16M4 18h16',
	rows: 'M4 5h16v5H4zM4 14h16v5H4z',
	x: 'M6 6l12 12M18 6 6 18',
	users: 'M16 20v-1.5a3.5 3.5 0 0 0-3.5-3.5h-5A3.5 3.5 0 0 0 4 18.5V20m16 0v-1.5a3.5 3.5 0 0 0-2.5-3.35M15 4.15a3.5 3.5 0 0 1 0 6.7M10 11a3.5 3.5 0 1 0 0-7 3.5 3.5 0 0 0 0 7Z',
	send: 'M21 3 10 14M21 3l-7 18-4-7-7-4 18-7Z',
	checkCircle: 'M12 21a9 9 0 1 0 0-18 9 9 0 0 0 0 18Zm-3.5-9 2.5 2.5 4.5-5',
	check: 'M5 12.5 10 17l9-10',
	pencil: 'M4 20h4L19 9l-4-4L4 16v4Zm9.5-13.5 4 4',
	mail: 'M4 5h16a1 1 0 0 1 1 1v12a1 1 0 0 1-1 1H4a1 1 0 0 1-1-1V6a1 1 0 0 1 1-1Zm-1 1 9 7 9-7',
	phone: 'M5 4h3.5l1.5 4-2 1.5a11 11 0 0 0 6.5 6.5L16 14l4 1.5V19a1 1 0 0 1-1 1A16 16 0 0 1 4 5a1 1 0 0 1 1-1Z',
	copy: 'M9 9h10a1 1 0 0 1 1 1v10a1 1 0 0 1-1 1H9a1 1 0 0 1-1-1V10a1 1 0 0 1 1-1Zm-4 6H4a1 1 0 0 1-1-1V4a1 1 0 0 1 1-1h10a1 1 0 0 1 1 1v1',
	more: 'M5 12h.01M12 12h.01M19 12h.01',
	back: 'M19 12H5m6-6-6 6 6 6',
	arrowRight: 'M5 12h14m-6-6 6 6-6 6',
	trendUp: 'M7 17 17 7m-8 0h8v8',
	trendDown: 'M7 7l10 10m0-8v8H9',
	chevronDown: 'm6 9 6 6 6-6',
	chart: 'M4 20V4m0 16h16M8 16v-4m4 4V8m4 8v-6',
	gear: 'M12 15a3 3 0 1 0 0-6 3 3 0 0 0 0 6Zm7.4-3a7.4 7.4 0 0 0-.1-1.2l2-1.6-2-3.4-2.4 1a7.4 7.4 0 0 0-2-1.2L14.5 3h-5l-.4 2.6a7.4 7.4 0 0 0-2 1.2l-2.4-1-2 3.4 2 1.6a7.4 7.4 0 0 0 0 2.4l-2 1.6 2 3.4 2.4-1a7.4 7.4 0 0 0 2 1.2l.4 2.6h5l.4-2.6a7.4 7.4 0 0 0 2-1.2l2.4 1 2-3.4-2-1.6c.1-.4.1-.8.1-1.2Z',
	globe: 'M12 21a9 9 0 1 0 0-18 9 9 0 0 0 0 18ZM3 12h18M12 3c2.5 2.5 3.5 5.5 3.5 9s-1 6.5-3.5 9c-2.5-2.5-3.5-5.5-3.5-9s1-6.5 3.5-9Z',
	tag: 'M3 12V4a1 1 0 0 1 1-1h8l9 9-9 9-9-9Zm5-4h.01',
	shield: 'M12 3 4 6v6c0 5 3.5 8 8 9 4.5-1 8-4 8-9V6l-8-3Zm-3 9 2 2 4-4',
	plug: 'M9 3v5m6-5v5M6 8h12v3a6 6 0 0 1-12 0V8Zm6 9v4',
	printer: 'M7 8V3h10v5M7 17H5a2 2 0 0 1-2-2v-5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2v5a2 2 0 0 1-2 2h-2M7 14h10v7H7z',
	note: 'M5 4h14v12l-4 4H5V4Zm10 16v-4h4M8 9h8m-8 4h5',
	refresh: 'M20 11a8 8 0 0 0-14.6-4.5M4 4v3h3m-3 6a8 8 0 0 0 14.6 4.5M20 20v-3h-3',
	briefcase: 'M4 8h16v11a1 1 0 0 1-1 1H5a1 1 0 0 1-1-1V8Zm5 0V5a1 1 0 0 1 1-1h4a1 1 0 0 1 1 1v3M4 13h16',
	euro: 'M17 6.5A6.5 6.5 0 1 0 17 17.5M4 10h9m-9 4h9',
	target: 'M12 21a9 9 0 1 0 0-18 9 9 0 0 0 0 18Zm0-4a5 5 0 1 0 0-10 5 5 0 0 0 0 10Zm0-4a1 1 0 1 0 0-2 1 1 0 0 0 0 2Z',
	trash: 'M4 7h16M10 11v6m4-6v6M6 7l1 13h10l1-13M9 7V4h6v3',
	link: 'M10 14a4 4 0 0 0 5.7 0l3-3a4 4 0 0 0-5.7-5.7l-1 1M14 10a4 4 0 0 0-5.7 0l-3 3a4 4 0 0 0 5.7 5.7l1-1',
	user: 'M20 21v-1.5A4.5 4.5 0 0 0 15.5 15h-7A4.5 4.5 0 0 0 4 19.5V21M12 11a4 4 0 1 0 0-8 4 4 0 0 0 0 8Z',
	spark: 'M12 3v4m0 10v4M3 12h4m10 0h4M6 6l2.5 2.5m7 7L18 18M6 18l2.5-2.5m7-7L18 6',
};

export default function Icon( { name, size = 18, className = '' } ) {
	const d = PATHS[ name ];
	if ( ! d ) {
		return null;
	}
	return (
		<svg
			className={ `iib-icon ${ className }` }
			viewBox="0 0 24 24"
			width={ size }
			height={ size }
			aria-hidden="true"
			focusable="false"
			fill="none"
			stroke="currentColor"
			strokeWidth="1.8"
			strokeLinecap="round"
			strokeLinejoin="round"
		>
			<path d={ d } />
		</svg>
	);
}

/** Initials of a name for avatars ("Petra Test" → "PT"). */
export const initials = ( name ) => {
	const parts = String( name || '' )
		.trim()
		.split( /[\s\-_.@]+/ )
		.filter( Boolean );
	if ( ! parts.length ) {
		return '?';
	}
	return ( parts[ 0 ][ 0 ] + ( parts.length > 1 ? parts[ parts.length - 1 ][ 0 ] : '' ) ).toUpperCase();
};

/** Stable soft colour pair per person, from a fixed palette (no random colours). */
const AVATAR = [
	[ '#e5f3ee', '#1f6b52' ],
	[ '#f1ecfb', '#5b3ba8' ],
	[ '#e8f0fd', '#1d5fd1' ],
	[ '#fdf0e1', '#8a4b0c' ],
	[ '#eef0f3', '#475467' ],
];
export const avatarColors = ( id ) => {
	const [ bg, fg ] = AVATAR[ Math.abs( parseInt( id, 10 ) || 0 ) % AVATAR.length ];
	return { background: bg, color: fg };
};

export const Avatar = ( { id, name, size = 'sm' } ) => (
	<span className={ `iib-avatar iib-avatar--${ size }` } style={ avatarColors( id ) } title={ name } aria-hidden="true">
		{ initials( name ) }
	</span>
);
