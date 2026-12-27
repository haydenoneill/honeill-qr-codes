/**
 * What the QR Code block's "Scan tracking" panel says for a saved code, with stand-ins for WordPress's
 * editor packages. Run with `node tests/block.test.js`; `php tests/run.php` runs it when Node is installed.
 */
const file = require( 'path' ).join( __dirname, '..', 'blocks', 'qr-code', 'index.js' );

function text( node ) {
	if ( node === null || node === undefined || node === false ) {
		return '';
	}
	if ( typeof node === 'string' || typeof node === 'number' ) {
		return String( node );
	}
	if ( Array.isArray( node ) ) {
		return node.map( text ).join( ' ' );
	}
	return [ node.props && node.props.title, text( node.children ) ].filter( Boolean ).join( ' ' );
}

function panel( saved, errors ) {
	const states = [];
	let call = 0;
	let edit;
	global.window = { wp: {
		blocks: { registerBlockType: function ( name, settings ) { edit = settings.edit; } },
		element: {
			createElement: function ( type, props ) { return { type: type, props: props || {}, children: Array.prototype.slice.call( arguments, 2 ) }; },
			Fragment: 'Fragment',
			useState: function ( initial ) { const i = call++; if ( ! ( i in states ) ) { states[ i ] = initial; } return [ states[ i ], function () {} ]; },
			useEffect: function () {},
		},
		blockEditor: new Proxy( { useBlockProps: function () { return {}; } }, { get: function ( target, key ) { return key in target ? target[ key ] : key; } } ),
		components: new Proxy( {}, { get: function ( target, key ) { return key; } } ),
		i18n: {
			__: function ( s ) { return s; },
			_n: function ( one, many, n ) { return n === 1 ? one : many; },
			sprintf: function ( format ) { const args = arguments; return format.replace( /%(\d)\$[ds]/g, function ( m, i ) { return args[ i ]; } ).replace( /%[ds]/, function () { return args[ 1 ]; } ); },
		},
		apiFetch: function () { return new Promise( function () {} ); },
		data: { useSelect: function () { return ''; } },
	} };
	delete require.cache[ require.resolve( file ) ];
	require( file );

	const props = { attributes: { codeId: 7, type: 'url', size: 200, style: {}, utm: {} }, setAttributes: function () {}, isSelected: true };
	// The saved code is the one piece of state that starts as null: render once to find it, then again with it filled in.
	edit( props );
	states[ states.indexOf( null ) ] = saved;
	Object.assign( states.find( function ( state ) { return state && state.errors; } ), { loading: false, errors: errors || [] } );
	call = 0;
	let found = null;
	const block = edit( props );
	( function walk( node ) {
		if ( Array.isArray( node ) ) {
			node.forEach( walk );
		} else if ( node && typeof node === 'object' ) {
			if ( node.props && node.props.title === 'Scan tracking' ) {
				found = node;
			}
			walk( node.children );
		}
	} )( block );
	return errors ? text( block ) : text( found );
}

const tracked = panel( { short_url: 'https://example.com/qr/menu', status: 'publish', scans_30: 3, scans_total: 9, edit_url: '#' } );
const untracked = panel( { short_url: '', status: 'publish', scans_30: 0, scans_total: 0, edit_url: '#' } );
const untrackedDraft = panel( { short_url: '', status: 'draft', scans_30: 0, scans_total: 0, edit_url: '#' } );
const trackedDraft = panel( { short_url: 'https://example.com/qr/menu', status: 'pending', scans_30: 0, scans_total: 0, edit_url: '#' } );

let failures = 0;
function check( name, ok ) {
	console.log( ( ok ? 'ok   ' : 'FAIL ' ) + name );
	failures += ok ? 0 : 1;
}

check( 'block: a saved code that counts scans shows its short link', /counts scans at:/.test( tracked ) && tracked.indexOf( 'https://example.com/qr/menu' ) >= 0 );
check( 'block: and its scan figures', /3 scans in the last 30 days, 9 in total\./.test( tracked ) );
check( 'block: a saved code that doesn\'t count scans says so', /doesn't count scans\./.test( untracked ) );
check( 'block: with no short link box and no scan figures', ! /counts scans at/.test( untracked ) && ! /in the last 30 days/.test( untracked ) );
check( 'block: both kinds offer "Edit the saved code" and "Stop using it here"', [ tracked, untracked ].every( function ( t ) { return /Edit the saved code/.test( t ) && /Stop using it here/.test( t ); } ) );
check( 'block: an unpublished code without a short link isn\'t told its short link won\'t work', /isn't published yet/.test( untrackedDraft ) && ! /short link/.test( untrackedDraft ) );
check( 'block: it says why a saved code isn\'t drawn', /tick the box/.test( panel( { short_url: '', status: 'publish', scans_30: 0, scans_total: 0, edit_url: '#' }, [ 'tick the box' ] ) ) );
check( 'block: an unpublished code with one still is', /its short link won't work/.test( trackedDraft ) );

process.exit( failures ? 1 : 0 );
