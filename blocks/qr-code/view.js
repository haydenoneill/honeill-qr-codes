/* Honeill QR Codes: after a tracked scan lands on this site, tell analytics once, if consent allows. No cookies or storage. */
( function () {
	var params = new URLSearchParams( window.location.search );
	var code = params.get( 'utm_content' );
	// Anyone can write the link, so only something that reads like a name is passed on: a short link name, or the editor's own utm_content.
	if ( params.get( 'utm_medium' ) !== ( window.honeillQrMedium || 'qr' ) || ! /^[\p{L}\p{M}\p{N} ._~-]{1,64}$/u.test( code || '' ) ) {
		return;
	}
	var sent = false;
	function send() {
		if ( sent ) {
			return;
		}
		sent = true;
		window.dataLayer = window.dataLayer || [];
		window.dataLayer.push( { event: 'qr_scan', qr_code: code } );
	}
	if ( typeof window.wp_has_consent === 'function' && ! window.wp_has_consent( 'statistics' ) ) {
		// Sent if the visitor allows statistics while still on this page.
		document.addEventListener( 'wp_listen_for_consent_change', function ( e ) {
			if ( e.detail && e.detail.statistics === 'allow' ) {
				send();
			}
		} );
		return;
	}
	send();
} )();
