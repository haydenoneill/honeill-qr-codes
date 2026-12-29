// What a site owner does with HONeill QR Codes, from its readme: puts codes with a logo on a page, saves one that
// counts its scans, prints it and points it somewhere else later, and changes the settings; and what visitors and
// contributors get to see of it. This file is this plugin's own; the other specs are shared. It runs before them,
// so the screens they check have codes, scans and log entries on them.
const fs = require( 'node:fs' );
const path = require( 'node:path' );
const AxeBuilder = require( '@axe-core/playwright' ).default;
const { test, expect, dir, url, wp, signIn } = require( '../support/site' );

const settings = '/wp-admin/tools.php?page=honeill-qr-codes';
const list = '/wp-admin/edit.php?post_type=honeill_qr';

// A saved Wi-Fi code only administrators and editors may edit. plugin.json names it as well: 04-access.spec.js tries
// to download it.
const wifi = 4242;

/** A file for a picture, beside the test site. */
const picture = ( name ) => path.join( dir, name + '.png' );

/** What the QR code in a picture holds, as the bundled library reads it. */
const scan = ( file ) => wp( 'eval', `echo ( new Honeill\\QrCodes\\Vendor\\chillerlan\\QRCode\\QRCode() )->readFromFile( '${ file }' );` );

/** Somebody else's browser window, not signed in. */
const visitor = async ( browser ) => ( await browser.newContext() ).newPage();

/** Adds an image to the media library without opening wp-admin, so nothing has drawn it as a logo yet. */
async function newImage( page, ...more ) {
	await page.goto( '/wp-login.php' );
	await page.screenshot( { path: picture( 'logo' ), clip: { x: 400, y: 100, width: 320, height: 320 } } );
	return wp( 'media', 'import', picture( 'logo' ), '--title=Logo', '--porcelain', '--user=admin', ...more );
}

/** Adds a page, published unless told otherwise, and returns its ID. */
const addPage = ( title, content, ...more ) => wp( 'post', 'create', '--post_type=page', '--post_status=publish', '--post_title=' + title, '--post_content=' + content, '--porcelain', '--user=admin', ...more );

/** Fills in Tools > HONeill QR Codes > Add QR Code, publishes the code and returns its ID. */
async function saveCode( page, { title, link, count = false, siteIcon = false } ) {
	await page.goto( '/wp-admin/post-new.php?post_type=honeill_qr' );
	await page.fill( '#title', title );
	await page.fill( '#honeill-qr-url-url', link );
	// Leaving a new title makes WordPress save a draft, and it ignores a click on Publish until that is done.
	await expect( page.locator( '#delete-action a' ) ).toBeVisible();
	if ( siteIcon ) {
		await page.click( '#honeill-qr-logo-site' );
	}
	await page.setChecked( 'input[name="honeill_qr[tracked]"]', count );
	await page.click( '#publish' );
	await expect( page.locator( '#message' ) ).toContainText( 'QR code published.' );
	return new URL( page.url() ).searchParams.get( 'post' );
}

/** The codes on a page: each is there to see, has its logo, and still scans the way it looks on the screen. */
async function expectCodesWithLogos( page, links ) {
	const codes = page.locator( 'figure.honeill-qr svg[role="img"]' );
	await expect( codes ).toHaveCount( links.length );
	for ( const [ index, link ] of links.entries() ) {
		const code = codes.nth( index );
		await expect( code ).toBeVisible();
		await expect( code.locator( 'image' ) ).toHaveAttribute( 'href', /^data:image\/png;base64,/ );
		const width = await code.locator( 'image' ).evaluate( async ( logo ) => {
			const image = new Image();
			image.src = logo.getAttribute( 'href' );
			await image.decode();
			return image.naturalWidth;
		} );
		expect( width, 'the width of the logo in code ' + ( index + 1 ) ).toBeGreaterThan( 100 );
		await code.screenshot( { path: picture( 'code' ) } );
		expect( scan( picture( 'code' ) ), 'what code ' + ( index + 1 ) + ' holds' ).toBe( link );
	}
}

test.beforeAll( () => {
	wp( 'rewrite', 'structure', '/%postname%/' );
	wp( 'eval', `get_post( ${ wifi } ) || wp_insert_post( array( 'import_id' => ${ wifi }, 'post_type' => 'honeill_qr', 'post_status' => 'publish', 'post_title' => 'Office Wi-Fi', 'post_author' => 1, 'meta_input' => array( '_honeill_qr_type' => 'wifi', '_honeill_qr_fields' => array( 'ssid' => 'Office', 'password' => 'e2e-wifi-password' ) ) ) );` );
} );

test( 'a page shows codes with a logo to visitors, though nobody has seen them in wp-admin', async ( { page, browser } ) => {
	const logo = await newImage( page );
	const id = addPage( 'New logo', `[honeill_qr type="url" url="https://example.com/shortcode" logo="${ logo }" size="400"]\n<!-- wp:honeill-qr-codes/qr-code {"fields":{"url":"https://example.com/block"},"style":{"logo":${ logo }},"size":400} /-->` );

	const reader = await visitor( browser );
	await reader.goto( '/?page_id=' + id );
	await expectCodesWithLogos( reader, [ 'https://example.com/shortcode', 'https://example.com/block' ] );
} );

test( 'codes with a logo keep showing to visitors after the logo\'s title and alt text are edited', async ( { page, browser } ) => {
	const logo = await newImage( page );
	wp( 'option', 'update', 'site_icon', logo );
	await signIn( page, 'administrator' );
	const saved = await saveCode( page, { title: 'Window sticker', link: 'https://example.com/saved', siteIcon: true } );
	await expect( page.locator( '.honeill-qr-preview image' ) ).toHaveCount( 1 );
	const id = addPage( 'Edited logo', `[honeill_qr type="url" url="https://example.com/shortcode" logo="${ logo }" size="400"]\n[honeill_qr id="${ saved }" size="400"]` );
	const links = [ 'https://example.com/shortcode', 'https://example.com/saved?utm_source=honeill-qr-codes&utm_medium=qr' ];

	const reader = await visitor( browser );
	await reader.goto( '/?page_id=' + id );
	await expectCodesWithLogos( reader, links );

	const version = () => wp( 'eval', `echo honeill_qr_logo_version( ${ logo } );` );
	const before = version();
	await page.goto( `/wp-admin/post.php?post=${ logo }&action=edit` );
	await page.fill( '#title', 'Our logo' );
	await page.fill( '#attachment_alt', 'A drawing of our shop front' );
	await page.click( '#publish' );
	await expect( page.locator( '#message' ) ).toBeVisible();
	expect( version(), 'after an edit the logo has to be drawn again' ).not.toBe( before );

	await reader.reload();
	await expectCodesWithLogos( reader, links );
} );

test( 'an address can be typed without https://, and the logo button goes by its own words', async ( { page } ) => {
	await signIn( page, 'administrator' );
	await page.goto( '/wp-admin/post-new.php?post_type=honeill_qr' );
	await page.fill( '#honeill-qr-url-url', 'www.example.com/menu' );
	await page.press( '#honeill-qr-url-url', 'Tab' );
	await expect( page.locator( '#honeill-qr-url-url' ) ).toHaveValue( 'https://www.example.com/menu' );
	await expect( page.getByRole( 'button', { name: 'Choose logo' } ) ).toBeVisible();
} );

test( 'a saved code counts its scans, can be sent somewhere else after printing, and keeps its name in the bin', async ( { page, browser } ) => {
	await signIn( page, 'administrator' );
	const id = await saveCode( page, { title: 'Summer menu', link: url + '/hello-world/', count: true } );
	const edit = `/wp-admin/post.php?post=${ id }&action=edit`;
	await expect( page.locator( '#honeill-qr-preview' ) ).toContainText( url + '/qr/summer-menu/' );
	await expect( page.getByLabel( 'To show it on a page' ) ).toHaveValue( `[honeill_qr id="${ id }"]` );

	// Somebody scans it. The link is pasted into a chat as well, which looks at it twice without anybody scanning.
	const phone = await visitor( browser );
	const landing = await phone.goto( '/qr/summer-menu/' );
	await expect( phone ).toHaveURL( url + '/hello-world/?utm_source=honeill-qr-codes&utm_medium=qr&utm_content=summer-menu' );
	const redirect = await landing.request().redirectedFrom().response();
	expect( redirect.status() ).toBe( 302 );
	expect( redirect.headers()[ 'cache-control' ] ).toContain( 'no-store' );
	expect( redirect.headers()[ 'x-robots-tag' ], 'short links stay out of search engines' ).toBe( 'noindex' );
	for ( const preview of [ { method: 'HEAD' }, { headers: { 'User-Agent': 'Slackbot-LinkExpanding 1.0 (+https://api.slack.com/robots)' } } ] ) {
		expect( ( await phone.request.fetch( '/qr/summer-menu/', { maxRedirects: 0, ...preview } ) ).status() ).toBe( 302 );
	}
	await page.goto( list );
	await expect( page.locator( `#post-${ id } .column-honeill_qr_total` ) ).toHaveText( '1' );

	// The code's own screen, now with a report on it. It has no fixed address for 03-screens.spec.js to open.
	await page.goto( edit );
	await expect( page.locator( '#honeill-qr-report' ) ).toContainText( '1 scan in the last 90 days.' );
	await expect( page.locator( '#honeill-qr-slug' ) ).not.toBeEditable();
	await page.locator( '#poststuff details' ).evaluateAll( ( sections ) => sections.forEach( ( section ) => ( section.open = true ) ) );
	const { violations } = await new AxeBuilder( { page } ).include( '#poststuff' ).withTags( [ 'wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa', 'wcag22aa' ] ).analyze();
	expect( violations.flatMap( ( violation ) => violation.nodes.map( ( node ) => violation.id + ' at ' + node.target.join( ' ' ) ) ) ).toEqual( [] );

	// Print it, and take the figures away.
	const [ png ] = await Promise.all( [ page.waitForEvent( 'download' ), page.click( '#honeill-qr-preview a.button:text-is("PNG 5 cm")' ) ] );
	expect( png.suggestedFilename() ).toBe( 'summer-menu-5cm.png' );
	await png.saveAs( picture( 'print' ) );
	expect( fs.readFileSync( picture( 'print' ) ).readUInt32BE( 16 ), '5 cm at 300 dpi, in pixels' ).toBe( 591 );
	expect( scan( picture( 'print' ) ) ).toBe( url + '/qr/summer-menu/' );
	const [ csv ] = await Promise.all( [ page.waitForEvent( 'download' ), page.click( 'a:text("Export this code\'s scans (CSV)")' ) ] );
	expect( fs.readFileSync( await csv.path(), 'utf8' ) ).toMatch( /^code,short_link,day,scans\n"Summer menu",summer-menu,\d{4}-\d\d-\d\d,1\n$/ );

	await page.fill( '#honeill-qr-url-url', url + '/sample-page/' );
	await page.click( '#publish' );
	await expect( page.locator( '#message' ) ).toContainText( 'QR code updated.' );
	await phone.goto( '/qr/summer-menu/' );
	await expect( phone ).toHaveURL( /\/sample-page\// );

	// In the bin its printed link stops, and no other code can take the name over in the meantime.
	await page.click( '#delete-action a' );
	await expect( page.locator( '#message' ) ).toContainText( '1 QR code moved to the bin.' );
	expect( ( await phone.goto( '/qr/summer-menu/' ) ).status() ).toBe( 404 );
	await saveCode( page, { title: 'Summer menu', link: url + '/somewhere-else/', count: true } );
	await expect( page.locator( '#honeill-qr-slug' ) ).toHaveValue( 'summer-menu-2' );
	await page.goto( list + '&post_status=trash' );
	await page.hover( `#post-${ id }` );
	await page.click( `#post-${ id } .untrash a` );
	await expect( page.locator( '#message' ) ).toContainText( '1 QR code restored from the bin.' );
	await phone.goto( '/qr/summer-menu/' );
	await expect( phone ).toHaveURL( /\/sample-page\// );
} );

test( 'a code holds what was typed, and its short link opens the address as it was typed', async ( { page, browser } ) => {
	await signIn( page, 'administrator' );
	await page.goto( '/wp-admin/post-new.php?post_type=honeill_qr' );
	await page.fill( '#title', 'Guest Wi-Fi' );
	await page.selectOption( '#honeill-qr-type', 'wifi' );
	await page.fill( '#honeill-qr-wifi-ssid', 'Caf\\é; R&D' );
	await page.fill( '#honeill-qr-wifi-password', 'a\\b<c&d--"e' );
	await expect( page.locator( '#delete-action a' ) ).toBeVisible();
	await page.click( '#publish' );
	await expect( page.locator( '#message' ) ).toContainText( 'QR code published.' );
	await page.locator( '.honeill-qr-preview svg' ).screenshot( { path: picture( 'typed' ) } );
	expect( scan( picture( 'typed' ) ) ).toBe( 'WIFI:T:WPA;S:Caf\\\\é\\; R&D;P:a\\\\b<c&d--\\"e;;' );

	// Somebody without unfiltered_html, whose block settings WordPress filters as HTML when they save.
	wp( 'user', 'create', 'writer', 'writer@example.test', '--role=author', '--user_pass=password' );
	const writer = await visitor( browser );
	await writer.request.post( '/wp-login.php', { form: { log: 'writer', pwd: 'password' } } );
	const holds = async ( type, fields ) => {
		await writer.goto( '/wp-admin/post-new.php' );
		await writer.waitForFunction( () => window.wp?.data?.select( 'core/block-editor' ) );
		await writer.evaluate( ( kind ) => {
			const { dispatch } = window.wp.data;
			dispatch( 'core/preferences' ).set( 'core/edit-post', 'welcomeGuide', false );
			const block = window.wp.blocks.createBlock( 'honeill-qr-codes/qr-code', { type: kind, size: 400, showPassword: true } );
			dispatch( 'core/block-editor' ).insertBlocks( block );
			dispatch( 'core/block-editor' ).selectBlock( block.clientId );
			dispatch( 'core/edit-post' ).openGeneralSidebar( 'edit-post/block' );
		}, type );
		for ( const [ label, value ] of Object.entries( fields ) ) {
			await writer.getByLabel( label, { exact: true } ).fill( value );
		}
		const id = await writer.evaluate( async () => {
			window.wp.data.dispatch( 'core/editor' ).editPost( { title: 'Typed' } ); // a draft: WordPress tells other sites about a published post
			await window.wp.data.dispatch( 'core/editor' ).savePost();
			return window.wp.data.select( 'core/editor' ).getCurrentPostId();
		} );
		await writer.goto( `/?p=${ id }&preview=true` );
		await writer.locator( 'figure.honeill-qr svg' ).screenshot( { path: picture( 'typed' ) } );
		return [ scan( picture( 'typed' ) ), await writer.locator( 'figure.honeill-qr figcaption' ).textContent() ];
	};
	expect( await holds( 'url', { 'Web address': 'https://example.com/?table=5&lang=de' } ) ).toEqual( [ 'https://example.com/?table=5&lang=de', 'example.com/?table=5&lang=de' ] );
	expect( await holds( 'wifi', { 'Network name': 'R&D', Password: 'a<b&c--d' } ) ).toEqual( [ 'WIFI:T:WPA;S:R&D;P:a<b&c--d;;', 'Wi-Fi: R&D · Password: a<b&c--d' ] );

	const link = "https://example.com/Levi's?$top=1&ids=1|2&text=one%0Atwo";
	await saveCode( page, { title: 'Odd address', link, count: true } );
	const sent = await page.request.get( '/qr/odd-address/', { maxRedirects: 0 } );
	expect( sent.headers().location ).toBe( link.replace( '|', '%7C' ) + '&utm_source=honeill-qr-codes&utm_medium=qr&utm_content=odd-address' );
} );

test( 'a code that is too dense for a print size says so beside the downloads', async ( { page } ) => {
	await signIn( page, 'administrator' );
	const dense = wp( 'eval', `echo wp_insert_post( array( 'post_type' => 'honeill_qr', 'post_status' => 'publish', 'post_title' => 'Dense', 'meta_input' => array( '_honeill_qr_type' => 'text', '_honeill_qr_fields' => array( 'text' => str_repeat( 'Lorem ipsum ', 60 ) ) ) ) );` );
	await page.goto( `/wp-admin/post.php?post=${ dense }&action=edit` );
	await expect( page.locator( '#honeill-qr-preview' ) ).toContainText( 'At 5.0 cm the dots are very small' );
} );

test( 'the block shows its code in the editor, logo included, and a code it starts counting shows on the page', async ( { page, browser } ) => {
	const logo = await newImage( page );
	await signIn( page, 'administrator' );
	const id = addPage( 'Leaflet', `<!-- wp:honeill-qr-codes/qr-code {"style":{"logo":${ logo }},"size":400} /-->`, '--post_status=draft' );
	await page.goto( `/wp-admin/post.php?post=${ id }&action=edit` );
	await page.waitForFunction( () => window.wp?.data?.select( 'core/block-editor' )?.getBlocks().length );
	await page.evaluate( () => {
		const { dispatch, select } = window.wp.data;
		dispatch( 'core/preferences' ).set( 'core/edit-post', 'welcomeGuide', false );
		dispatch( 'core/block-editor' ).selectBlock( select( 'core/block-editor' ).getBlocks()[ 0 ].clientId );
		dispatch( 'core/edit-post' ).openGeneralSidebar( 'edit-post/block' );
	} );
	await page.getByLabel( 'Web address' ).fill( 'https://example.com/leaflet' );
	const preview = page.frameLocator( 'iframe[name="editor-canvas"]' ).locator( 'figure.honeill-qr svg' );
	await expect( preview ).toBeVisible();
	await expect( preview.locator( 'image' ) ).toHaveCount( 1 );

	await page.getByRole( 'button', { name: 'Scan tracking' } ).click();
	await page.getByRole( 'button', { name: 'Count scans of this code' } ).click();
	await expect( page.getByText( url + '/qr/leaflet-qr-code/' ) ).toBeVisible();
	await page.evaluate( async () => {
		window.wp.data.dispatch( 'core/editor' ).editPost( { status: 'publish' } );
		await window.wp.data.dispatch( 'core/editor' ).savePost();
	} );

	const reader = await visitor( browser );
	await reader.goto( '/?page_id=' + id );
	await expectCodesWithLogos( reader, [ url + '/qr/leaflet-qr-code/' ] );
	await expect( reader.locator( 'figure.honeill-qr figcaption a' ) ).toHaveAttribute( 'href', 'https://example.com/leaflet' );
} );

test( 'a Wi-Fi code stands nowhere on the website until its edit screen says so, and a private image is only seen by those who may', async ( { page, browser } ) => {
	const contributor = wp( 'user', 'create', 'contributor', 'contributor@example.test', '--role=contributor', '--user_pass=password', '--porcelain' );
	const secret = await newImage( page, '--post_id=' + addPage( 'Staff only', 'Private', '--post_status=private' ) );
	const content = `[honeill_qr type="url" url="https://example.com/post" logo="${ secret }"]\n[honeill_qr id="${ wifi }" caption="1" show_password="1"]`;
	const own = addPage( 'Staff page', content );
	const post = addPage( 'A guest post', content, '--post_type=post', '--post_status=pending', '--post_author=' + contributor );

	/** What somebody finds at an address: how many codes, how many of them with the image, and whether the password is there. */
	const finds = async ( who, address ) => {
		await who.goto( address );
		return [ await who.locator( 'figure.honeill-qr svg' ).count(), await who.locator( 'figure.honeill-qr image' ).count(), ( await who.content() ).includes( 'e2e-wifi-password' ) ];
	};
	const reader = await visitor( browser );
	const writer = await visitor( browser );
	await writer.request.post( '/wp-login.php', { form: { log: 'contributor', pwd: 'password' } } );
	await signIn( page, 'administrator' );

	expect( await finds( reader, '/?page_id=' + own ) ).toEqual( [ 1, 0, false ] );
	expect( await finds( writer, `/?p=${ post }&preview=true` ) ).toEqual( [ 1, 0, false ] );
	expect( await finds( page, '/?page_id=' + own ), 'an administrator may see the image, but no more of the Wi-Fi code than a visitor' ).toEqual( [ 1, 1, false ] );
	await expect( page.locator( '.honeill-qr-error' ) ).toContainText( 'tick "Show on the website"' );

	// Nor can the contributor fetch the Wi-Fi code itself.
	const headers = { 'X-WP-Nonce': await ( await writer.request.get( '/wp-admin/admin-ajax.php?action=rest-nonce' ) ).text() };
	const nonce = ( await ( await writer.request.get( '/wp-admin/admin-ajax.php?action=honeill_e2e_nonce&for=honeill_qr_download_' + wifi ) ).text() ).trim();
	for ( const [ address, options ] of [ [ `/wp-admin/admin-post.php?action=honeill_qr_download&code=${ wifi }&_wpnonce=${ nonce }`, {} ], [ '/wp-json/honeill-qr-codes/v1/codes/' + wifi, { headers } ] ] ) {
		expect( ( await writer.request.get( address, options ) ).status(), address ).toBe( 403 );
	}

	await page.goto( `/wp-admin/post.php?post=${ wifi }&action=edit` );
	await expect( page.getByLabel( 'Show on the website' ) ).not.toBeChecked();
	const { violations } = await new AxeBuilder( { page } ).include( '#poststuff' ).withTags( [ 'wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa', 'wcag22aa' ] ).analyze();
	expect( violations.flatMap( ( violation ) => violation.nodes.map( ( node ) => violation.id + ' at ' + node.target.join( ' ' ) ) ) ).toEqual( [] );
	await page.getByLabel( 'Show on the website' ).check();
	await page.click( '#publish' );
	await expect( page.locator( '#message' ) ).toContainText( 'QR code updated.' );
	await expect( page.getByLabel( 'Show on the website' ) ).toBeChecked();
	expect( await finds( reader, '/?page_id=' + own ) ).toEqual( [ 2, 0, true ] );
} );

test( 'settings are kept, and the scan event passes on a name and nothing else', async ( { page, browser } ) => {
	await signIn( page, 'administrator' );
	await page.goto( settings );
	await page.fill( '#honeill-qr-utm_campaign', 'spring' );
	await page.check( 'input[name="ga4"]' );
	await page.click( 'input[value="Save settings"]' );
	await expect( page.locator( '.notice-success' ) ).toContainText( 'Settings saved.' );
	await page.goto( settings );
	await expect( page.locator( '#honeill-qr-utm_campaign' ) ).toHaveValue( 'spring' );
	await expect( page.locator( 'input[name="ga4"]' ) ).toBeChecked();

	const reader = await visitor( browser );
	const events = async ( content ) => {
		await reader.goto( '/hello-world/?utm_medium=qr&utm_content=' + encodeURIComponent( content ) );
		await expect( reader.locator( 'script[src*="/blocks/qr-code/view.js"]' ) ).toHaveCount( 1 );
		return reader.evaluate( () => window.dataLayer || [] );
	};
	expect( await events( 'summer-menu' ) ).toEqual( [ { event: 'qr_scan', qr_code: 'summer-menu' } ] );
	expect( await events( '<img src=x onerror=alert(1)>' ) ).toEqual( [] );
} );
