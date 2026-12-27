/**
 * What blocks/qr-code/view.js adds to the dataLayer for a landing page's address.
 * Run with `node tests/view.test.js`; `php tests/run.php` runs it when Node is installed.
 */
const source = require( 'fs' ).readFileSync( require( 'path' ).join( __dirname, '..', 'blocks', 'qr-code', 'view.js' ), 'utf8' );

function pushed( search, consent ) {
	const window = { location: { search: search }, honeillQrMedium: 'qr' };
	if ( consent !== undefined ) {
		window.wp_has_consent = function () { return consent; };
	}
	new Function( 'window', 'document', 'URLSearchParams', source )( window, { addEventListener: function () {} }, URLSearchParams );
	return JSON.stringify( window.dataLayer || [] );
}

let failures = 0;
function check( label, ok ) {
	console.log( ( ok ? 'ok   ' : 'FAIL ' ) + label );
	failures += ok ? 0 : 1;
}

check( 'a scan landing adds one qr_scan event with the short link name', pushed( '?utm_medium=qr&utm_content=summer-menu' ) === '[{"event":"qr_scan","qr_code":"summer-menu"}]' );
check( 'so does one with the editor\'s own utm_content', [ 'Table_Tent.A5', 'Spring menu', 'Été 2027', 'मेनू' ].every( function ( name ) { return pushed( '?utm_medium=qr&utm_content=' + encodeURIComponent( name ) ) === JSON.stringify( [ { event: 'qr_scan', qr_code: name } ] ); } ) );
check( 'anything that doesn\'t read like a name is ignored', pushed( '?utm_medium=qr&utm_content=' + encodeURIComponent( '<img src=x onerror=alert(1)>' ) ) === '[]' && pushed( '?utm_medium=qr&utm_content=' + 'a'.repeat( 65 ) ) === '[]' && pushed( '?utm_medium=qr' ) === '[]' );
check( 'another medium, or refused consent, adds nothing', pushed( '?utm_medium=email&utm_content=summer-menu' ) === '[]' && pushed( '?utm_medium=qr&utm_content=summer-menu', false ) === '[]' );

process.exit( failures ? 1 : 0 );
