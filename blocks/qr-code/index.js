( function ( blocks, element, blockEditor, components, i18n, apiFetch, data ) {
	var el = element.createElement;
	var __ = i18n.__;
	var useState = element.useState;
	var useEffect = element.useEffect;

	var TYPES = [
		{ value: 'url', label: __( 'Link', 'honeill-qr-codes' ) },
		{ value: 'page', label: __( 'This page', 'honeill-qr-codes' ) },
		{ value: 'text', label: __( 'Text', 'honeill-qr-codes' ) },
		{ value: 'wifi', label: __( 'Wi-Fi network', 'honeill-qr-codes' ) },
		{ value: 'vcard', label: __( 'Contact card', 'honeill-qr-codes' ) },
		{ value: 'email', label: __( 'Email', 'honeill-qr-codes' ) },
		{ value: 'phone', label: __( 'Phone call', 'honeill-qr-codes' ) },
		{ value: 'sms', label: __( 'Text message', 'honeill-qr-codes' ) },
		{ value: 'map', label: __( 'Map location', 'honeill-qr-codes' ) },
		{ value: 'event', label: __( 'Calendar event', 'honeill-qr-codes' ) },
	];

	// [key, label, kind] per content type. Kinds: text, url, email, tel, textarea, datetime, number, password, security, mapapp, toggle.
	var FIELDS = {
		url: [ [ 'url', __( 'Web address', 'honeill-qr-codes' ), 'url' ] ],
		page: [],
		text: [ [ 'text', __( 'Text', 'honeill-qr-codes' ), 'textarea' ] ],
		wifi: [
			[ 'ssid', __( 'Network name', 'honeill-qr-codes' ), 'text' ],
			[ 'security', __( 'Security', 'honeill-qr-codes' ), 'security' ],
			[ 'password', __( 'Password', 'honeill-qr-codes' ), 'password' ],
			[ 'hidden', __( 'Hidden network', 'honeill-qr-codes' ), 'toggle' ],
		],
		vcard: [
			[ 'name', __( 'Name', 'honeill-qr-codes' ), 'text' ],
			[ 'org', __( 'Organisation', 'honeill-qr-codes' ), 'text' ],
			[ 'title', __( 'Job title', 'honeill-qr-codes' ), 'text' ],
			[ 'phone', __( 'Phone', 'honeill-qr-codes' ), 'tel' ],
			[ 'email', __( 'Email', 'honeill-qr-codes' ), 'email' ],
			[ 'url', __( 'Website', 'honeill-qr-codes' ), 'url' ],
			[ 'address', __( 'Address', 'honeill-qr-codes' ), 'textarea' ],
			[ 'note', __( 'Note', 'honeill-qr-codes' ), 'textarea' ],
		],
		email: [
			[ 'to', __( 'Email address', 'honeill-qr-codes' ), 'email' ],
			[ 'subject', __( 'Subject', 'honeill-qr-codes' ), 'text' ],
			[ 'body', __( 'Message', 'honeill-qr-codes' ), 'textarea' ],
		],
		phone: [ [ 'number', __( 'Phone number', 'honeill-qr-codes' ), 'tel' ] ],
		sms: [
			[ 'number', __( 'Phone number', 'honeill-qr-codes' ), 'tel' ],
			[ 'message', __( 'Message', 'honeill-qr-codes' ), 'textarea' ],
		],
		map: [
			[ 'lat', __( 'Latitude', 'honeill-qr-codes' ), 'number' ],
			[ 'lng', __( 'Longitude', 'honeill-qr-codes' ), 'number' ],
			[ 'label', __( 'Place name (for the caption)', 'honeill-qr-codes' ), 'text' ],
			[ 'app', __( 'Opens in', 'honeill-qr-codes' ), 'mapapp' ],
		],
		event: [
			[ 'title', __( 'Event name', 'honeill-qr-codes' ), 'text' ],
			[ 'start', __( 'Starts', 'honeill-qr-codes' ), 'datetime' ],
			[ 'end', __( 'Ends', 'honeill-qr-codes' ), 'datetime' ],
			[ 'location', __( 'Location', 'honeill-qr-codes' ), 'text' ],
			[ 'description', __( 'Description', 'honeill-qr-codes' ), 'textarea' ],
		],
	};

	var STYLE_DEFAULTS = { fg: '#000000', bg: '#ffffff', gradient: '', shape: 'square', eye: 'square', quiet: 4, logo: 0, logo_size: 20 };

	function merge( a, b ) {
		var out = {};
		Object.keys( a || {} ).forEach( function ( k ) { out[ k ] = a[ k ]; } );
		Object.keys( b || {} ).forEach( function ( k ) { out[ k ] = b[ k ]; } );
		return out;
	}

	// Kept as HTML, the way WordPress filters a block's settings when someone without unfiltered_html saves them: "&" would
	// come back as "&amp;" and a password would end at a "<". includes/block.php reads them the same way.
	function toHtml( value ) {
		return typeof value === 'string' ? value.replace( /&/g, '&amp;' ).replace( /</g, '&lt;' ).replace( />/g, '&gt;' ) : value;
	}
	function typed( values ) {
		var out = {};
		Object.keys( values || {} ).forEach( function ( k ) {
			var value = values[ k ];
			out[ k ] = typeof value === 'string' ? value.replace( /&lt;/g, '<' ).replace( /&gt;/g, '>' ).replace( /&quot;/g, '"' ).replace( /&#0?39;/g, '\'' ).replace( /&(amp|#0?38);/g, '&' ) : value;
		} );
		return out;
	}

	function fieldControl( def, value, onChange ) {
		var key = def[ 0 ], label = def[ 1 ], kind = def[ 2 ];
		var common = { key: key, label: label, value: value === undefined ? '' : value, onChange: onChange, __nextHasNoMarginBottom: true, __next40pxDefaultSize: true };
		if ( kind === 'textarea' ) {
			delete common.__next40pxDefaultSize;
			return el( components.TextareaControl, common );
		}
		if ( kind === 'toggle' ) {
			return el( components.ToggleControl, { key: key, label: label, checked: !! value, onChange: onChange, __nextHasNoMarginBottom: true } );
		}
		if ( kind === 'security' ) {
			return el( components.SelectControl, merge( common, {
				value: value || 'WPA',
				options: [
					{ value: 'WPA', label: __( 'WPA / WPA2 / WPA3', 'honeill-qr-codes' ) },
					{ value: 'WEP', label: 'WEP' },
					{ value: 'nopass', label: __( 'No password', 'honeill-qr-codes' ) },
				],
			} ) );
		}
		if ( kind === 'mapapp' ) {
			return el( components.SelectControl, merge( common, {
				value: value || 'google',
				options: [
					{ value: 'google', label: __( 'Google Maps (works on any phone)', 'honeill-qr-codes' ) },
					{ value: 'apple', label: __( 'Apple Maps', 'honeill-qr-codes' ) },
					{ value: 'geo', label: __( 'The phone\'s own map app (Android only)', 'honeill-qr-codes' ) },
				],
			} ) );
		}
		if ( kind === 'number' ) {
			common.step = 'any';
		}
		var types = { url: 'url', email: 'email', tel: 'tel', number: 'number', datetime: 'datetime-local', password: 'password', text: 'text' };
		return el( components.TextControl, merge( common, { type: types[ kind ] || 'text', autoComplete: 'off' } ) );
	}

	function download( body, format, cm, setNotice ) {
		apiFetch( { path: '/honeill-qr-codes/v1/download', method: 'POST', data: merge( body, { format: format, cm: cm } ) } ).then( function ( res ) {
			var bin = atob( res.data );
			var bytes = new Uint8Array( bin.length );
			for ( var i = 0; i < bin.length; i++ ) {
				bytes[ i ] = bin.charCodeAt( i );
			}
			var url = URL.createObjectURL( new Blob( [ bytes ], { type: res.mime } ) );
			var a = document.createElement( 'a' );
			a.href = url;
			a.download = res.filename;
			document.body.appendChild( a );
			a.click();
			a.remove();
			setTimeout( function () { URL.revokeObjectURL( url ); }, 1000 );
			setNotice( '' );
		} ).catch( function ( err ) {
			setNotice( ( err && err.message ) || __( 'The download couldn\'t be made.', 'honeill-qr-codes' ) );
		} );
	}

	blocks.registerBlockType( 'honeill-qr-codes/qr-code', {
		edit: function ( props ) {
			var a = props.attributes;
			var fields = typed( a.fields );
			var style = merge( STYLE_DEFAULTS, a.style );
			var utm = typed( a.utm );
			var label = typed( { label: a.label } ).label;
			var preview = useState( { svg: '', print: '', errors: [], warnings: [], loading: true } );
			var downloadNotice = useState( '' );
			var saved = useState( null );
			var trackNotice = useState( '' );
			var tracking = useState( false );
			var postTitle = data.useSelect( function ( select ) {
				var editor = select( 'core/editor' );
				return editor && editor.getEditedPostAttribute ? editor.getEditedPostAttribute( 'title' ) : '';
			}, [] );

			useEffect( function () {
				if ( ! a.codeId ) {
					saved[ 1 ]( null );
					return;
				}
				apiFetch( { path: '/honeill-qr-codes/v1/codes/' + a.codeId } ).then( saved[ 1 ] ).catch( function () {
					saved[ 1 ]( { missing: true } );
				} );
			}, [ a.codeId ] );

			function startTracking() {
				if ( tracking[ 0 ] ) {
					return;
				}
				trackNotice[ 1 ]( '' );
				tracking[ 1 ]( true );
				/* translators: %s: the post's title. */
				apiFetch( { path: '/honeill-qr-codes/v1/codes', method: 'POST', data: merge( request, { title: postTitle ? i18n.sprintf( __( '%s QR code', 'honeill-qr-codes' ), postTitle ) : '' } ) } ).then( function ( code ) {
					tracking[ 1 ]( false );
					props.setAttributes( { codeId: code.id } );
				} ).catch( function ( err ) {
					tracking[ 1 ]( false );
					trackNotice[ 1 ]( ( err && err.message ) || __( 'Scan counting couldn\'t be turned on.', 'honeill-qr-codes' ) );
				} );
			}
			var permalink = data.useSelect( function ( select ) {
				var editor = select( 'core/editor' );
				return editor && editor.getPermalink ? editor.getPermalink() : '';
			}, [] );

			function setField( key ) {
				return function ( value ) { var o = {}; o[ key ] = toHtml( value ); props.setAttributes( { fields: merge( a.fields, o ) } ); };
			}
			function setStyle( key ) {
				return function ( value ) { var o = {}; o[ key ] = value; props.setAttributes( { style: merge( a.style, o ) } ); };
			}
			function setUtm( key ) {
				return function ( value ) { var o = {}; o[ key ] = toHtml( value ); props.setAttributes( { utm: merge( a.utm, o ) } ); };
			}

			var request = {
				type: a.type,
				fields: a.type === 'page' ? merge( fields, { url: permalink || '' } ) : fields,
				style: a.style || {},
				utm: utm,
				label: label,
				codeId: a.codeId || 0,
			};
			var requestKey = JSON.stringify( request );

			useEffect( function () {
				var cancelled = false;
				var timer = setTimeout( function () {
					apiFetch( { path: '/honeill-qr-codes/v1/preview', method: 'POST', data: request } ).then( function ( res ) {
						if ( ! cancelled ) {
							preview[ 1 ]( { svg: res.svg || '', print: res.print || '', errors: res.errors || [], warnings: res.warnings || [], loading: false } );
						}
					} ).catch( function ( err ) {
						if ( ! cancelled ) {
							preview[ 1 ]( { svg: '', errors: [ ( err && err.message ) || __( 'The preview couldn\'t be loaded.', 'honeill-qr-codes' ) ], warnings: [], loading: false } );
						}
					} );
				}, 300 );
				return function () { cancelled = true; clearTimeout( timer ); };
			}, [ requestKey ] );

			var p = preview[ 0 ];
			// A freshly added block has nothing filled in yet: show the placeholder, not an error.
			var untouched = ! a.codeId && a.type !== 'page' && Object.keys( fields ).every( function ( k ) { return ! fields[ k ]; } );
			var notices = untouched ? [] : p.errors.map( function ( m, i ) {
				return el( components.Notice, { key: 'e' + i, status: 'error', isDismissible: false }, m );
			} ).concat( p.warnings.map( function ( m, i ) {
				return el( components.Notice, { key: 'w' + i, status: 'warning', isDismissible: false }, m );
			} ) );

			var inspector = el(
				blockEditor.InspectorControls,
				null,
				a.codeId ? null : el( components.PanelBody, { title: __( 'Content', 'honeill-qr-codes' ) },
					el( components.SelectControl, {
						label: __( 'The code opens', 'honeill-qr-codes' ),
						value: a.type,
						options: TYPES,
						onChange: function ( value ) { props.setAttributes( { type: value } ); },
						__nextHasNoMarginBottom: true,
						__next40pxDefaultSize: true,
					} ),
					a.type === 'page' ? el( 'p', { className: 'components-base-control__help' }, __( 'Links to the page or post this block is on.', 'honeill-qr-codes' ) ) : null,
					( FIELDS[ a.type ] || [] ).map( function ( def ) {
						if ( a.type === 'wifi' && def[ 0 ] === 'password' && fields.security === 'nopass' ) {
							return null;
						}
						return fieldControl( def, fields[ def[ 0 ] ], setField( def[ 0 ] ) );
					} )
				),
				a.codeId ? null : el( components.PanelBody, { title: __( 'Style', 'honeill-qr-codes' ), initialOpen: false },
					el( components.TextControl, { label: __( 'Code colour', 'honeill-qr-codes' ), type: 'color', value: style.fg, onChange: setStyle( 'fg' ), __nextHasNoMarginBottom: true, __next40pxDefaultSize: true } ),
					el( components.TextControl, { label: __( 'Background colour', 'honeill-qr-codes' ), type: 'color', value: style.bg, onChange: setStyle( 'bg' ), __nextHasNoMarginBottom: true, __next40pxDefaultSize: true } ),
					el( components.ToggleControl, {
						label: __( 'Fade to a second colour', 'honeill-qr-codes' ),
						checked: !! style.gradient,
						onChange: function ( on ) { setStyle( 'gradient' )( on ? '#2271b1' : '' ); },
						__nextHasNoMarginBottom: true,
					} ),
					style.gradient ? el( components.TextControl, { label: __( 'Second colour', 'honeill-qr-codes' ), type: 'color', value: style.gradient, onChange: setStyle( 'gradient' ), __nextHasNoMarginBottom: true, __next40pxDefaultSize: true } ) : null,
					el( components.SelectControl, {
						label: __( 'Dots', 'honeill-qr-codes' ),
						value: style.shape,
						options: [
							{ value: 'square', label: __( 'Square', 'honeill-qr-codes' ) },
							{ value: 'rounded', label: __( 'Rounded', 'honeill-qr-codes' ) },
							{ value: 'dots', label: __( 'Circles', 'honeill-qr-codes' ) },
						],
						onChange: setStyle( 'shape' ),
						__nextHasNoMarginBottom: true,
						__next40pxDefaultSize: true,
					} ),
					el( components.SelectControl, {
						label: __( 'Corner squares', 'honeill-qr-codes' ),
						value: style.eye,
						options: [
							{ value: 'square', label: __( 'Square', 'honeill-qr-codes' ) },
							{ value: 'rounded', label: __( 'Rounded', 'honeill-qr-codes' ) },
						],
						onChange: setStyle( 'eye' ),
						__nextHasNoMarginBottom: true,
						__next40pxDefaultSize: true,
					} ),
					el( components.RangeControl, { label: __( 'Margin (in dots)', 'honeill-qr-codes' ), value: style.quiet, min: 2, max: 6, onChange: setStyle( 'quiet' ), __nextHasNoMarginBottom: true, __next40pxDefaultSize: true } ),
					el( blockEditor.MediaUploadCheck, null,
						el( blockEditor.MediaUpload, {
							onSelect: function ( media ) { setStyle( 'logo' )( media && media.id ? media.id : 0 ); },
							allowedTypes: [ 'image/png', 'image/jpeg', 'image/webp', 'image/gif' ],
							value: style.logo,
							render: function ( obj ) {
								return el( 'div', { className: 'components-base-control' },
									el( components.Button, { variant: 'secondary', onClick: obj.open }, style.logo ? __( 'Change logo', 'honeill-qr-codes' ) : __( 'Add a logo', 'honeill-qr-codes' ) ),
									style.logo ? el( components.Button, { variant: 'link', isDestructive: true, onClick: function () { setStyle( 'logo' )( 0 ); }, style: { marginLeft: '8px' } }, __( 'Remove', 'honeill-qr-codes' ) ) : null
								);
							},
						} )
					),
					style.logo ? el( components.RangeControl, { label: __( 'Logo size (% of the code)', 'honeill-qr-codes' ), value: style.logo_size, min: 10, max: 25, onChange: setStyle( 'logo_size' ), __nextHasNoMarginBottom: true, __next40pxDefaultSize: true } ) : null
				),
				el( components.PanelBody, { title: __( 'Size and caption', 'honeill-qr-codes' ), initialOpen: false },
					el( components.RangeControl, { label: __( 'Largest width on the page (px)', 'honeill-qr-codes' ), value: a.size, min: 64, max: 600, onChange: function ( v ) { props.setAttributes( { size: v || 200 } ); }, __nextHasNoMarginBottom: true, __next40pxDefaultSize: true } ),
					el( components.ToggleControl, {
						label: __( 'Show what the code contains underneath it', 'honeill-qr-codes' ),
						help: __( 'Recommended, so people who can\'t scan it can still use it.', 'honeill-qr-codes' ),
						checked: a.caption,
						onChange: function ( v ) { props.setAttributes( { caption: v } ); },
						__nextHasNoMarginBottom: true,
					} ),
					a.type === 'wifi' && a.caption ? el( components.ToggleControl, { label: __( 'Include the password in the caption', 'honeill-qr-codes' ), checked: a.showPassword, onChange: function ( v ) { props.setAttributes( { showPassword: v } ); }, __nextHasNoMarginBottom: true } ) : null,
					el( components.TextControl, {
						label: __( 'Description for screen readers', 'honeill-qr-codes' ),
						help: __( 'Leave empty to describe it automatically, e.g. "QR code: example.com".', 'honeill-qr-codes' ),
						value: label,
						onChange: function ( v ) { props.setAttributes( { label: toHtml( v ) } ); },
						__nextHasNoMarginBottom: true,
						__next40pxDefaultSize: true,
					} )
				),
				! a.codeId && ( a.type === 'url' || a.type === 'page' ) ? el( components.PanelBody, { title: __( 'Campaign tracking (UTM)', 'honeill-qr-codes' ), initialOpen: false },
					el( 'p', { className: 'components-base-control__help' }, __( 'Added to the link so your analytics can tell visits came from this code. Leave empty to add nothing.', 'honeill-qr-codes' ) ),
					[ [ 'utm_source', __( 'Source, e.g. poster', 'honeill-qr-codes' ) ], [ 'utm_medium', __( 'Medium, e.g. qr', 'honeill-qr-codes' ) ], [ 'utm_campaign', __( 'Campaign, e.g. summer-menu', 'honeill-qr-codes' ) ], [ 'utm_content', __( 'Content (optional)', 'honeill-qr-codes' ) ] ].map( function ( def ) {
						return el( components.TextControl, { key: def[ 0 ], label: def[ 1 ], value: utm[ def[ 0 ] ] || '', onChange: setUtm( def[ 0 ] ), __nextHasNoMarginBottom: true, __next40pxDefaultSize: true } );
					} )
				) : null,
				[ 'url', 'page', 'email', 'phone', 'sms', 'map' ].indexOf( a.type ) >= 0 || a.codeId ? el( components.PanelBody, { title: __( 'Scan tracking', 'honeill-qr-codes' ), initialOpen: !! a.codeId },
					a.codeId && saved[ 0 ] && ! saved[ 0 ].missing ? el( 'div', null,
						el( 'p', null, saved[ 0 ].short_url ? __( 'This block shows a saved code that counts scans at:', 'honeill-qr-codes' ) : __( 'This block shows a saved code that doesn\'t count scans.', 'honeill-qr-codes' ) ),
						saved[ 0 ].short_url ? el( 'p', null, el( 'code', { style: { wordBreak: 'break-all' } }, saved[ 0 ].short_url ) ) : null,
						saved[ 0 ].status !== 'publish' ? el( components.Notice, { status: 'warning', isDismissible: false }, saved[ 0 ].short_url ? __( 'The saved code isn\'t published yet, so it won\'t show on the page and its short link won\'t work until someone who can publish approves it.', 'honeill-qr-codes' ) : __( 'The saved code isn\'t published yet, so it won\'t show on the page until someone who can publish approves it.', 'honeill-qr-codes' ) ) : null,
						/* translators: 1: number of scans in the last 30 days, 2: number of scans in total. */
						saved[ 0 ].short_url ? el( 'p', null, i18n.sprintf( i18n._n( '%1$d scan in the last 30 days, %2$d in total.', '%1$d scans in the last 30 days, %2$d in total.', saved[ 0 ].scans_30, 'honeill-qr-codes' ), saved[ 0 ].scans_30, saved[ 0 ].scans_total ) ) : null,
						el( 'p', { className: 'components-base-control__help' }, __( 'Its content and style now come from the saved code; change them there.', 'honeill-qr-codes' ) ),
						el( 'div', { style: { display: 'flex', gap: '8px', flexWrap: 'wrap' } },
							el( components.Button, { variant: 'secondary', href: saved[ 0 ].edit_url, target: '_blank', rel: 'noopener' }, __( 'Edit the saved code', 'honeill-qr-codes' ), el( components.VisuallyHidden, { as: 'span' }, __( '(opens in a new tab)', 'honeill-qr-codes' ) ) ),
							el( components.Button, { variant: 'tertiary', onClick: function () { props.setAttributes( { codeId: 0 } ); } }, __( 'Stop using it here', 'honeill-qr-codes' ) )
						)
					) : a.codeId && saved[ 0 ] && saved[ 0 ].missing ? el( components.Notice, { status: 'warning', isDismissible: false, actions: [ { label: __( 'Use this block\'s own settings', 'honeill-qr-codes' ), onClick: function () { props.setAttributes( { codeId: 0 } ); } } ] }, __( 'The saved code this block used has been deleted.', 'honeill-qr-codes' ) )
					: el( 'div', null,
						el( 'p', { className: 'components-base-control__help' }, __( 'Saves this code under Tools → Honeill QR Codes with a short link on your site that counts each scan, then sends people on. You can change where it goes later without reprinting.', 'honeill-qr-codes' ) ),
						el( components.Button, { variant: 'secondary', onClick: startTracking, disabled: p.errors.length > 0, isBusy: tracking[ 0 ], 'aria-disabled': tracking[ 0 ] }, tracking[ 0 ] ? __( 'Saving…', 'honeill-qr-codes' ) : __( 'Count scans of this code', 'honeill-qr-codes' ) ),
						trackNotice[ 0 ] ? el( components.Notice, { status: 'error', isDismissible: false }, trackNotice[ 0 ] ) : null
					)
				) : null,
				a.codeId ? null : el( components.PanelBody, { title: __( 'Download', 'honeill-qr-codes' ), initialOpen: false },
					el( 'p', { className: 'components-base-control__help' }, __( 'For print. PNG sizes are at 300 dpi.', 'honeill-qr-codes' ) ),
					el( 'div', { style: { display: 'flex', flexWrap: 'wrap', gap: '8px' } },
						el( components.Button, { variant: 'secondary', disabled: p.errors.length > 0, onClick: function () { download( request, 'svg', 5, downloadNotice[ 1 ] ); } }, 'SVG' ),
						[ 2, 5, 10 ].map( function ( cm ) {
							return el( components.Button, { key: cm, variant: 'secondary', disabled: p.errors.length > 0, onClick: function () { download( request, 'png', cm, downloadNotice[ 1 ] ); } }, 'PNG ' + cm + ' cm' );
						} )
					),
					p.print ? el( components.Notice, { status: 'warning', isDismissible: false }, p.print ) : null,
					downloadNotice[ 0 ] ? el( components.Notice, { status: 'error', isDismissible: false }, downloadNotice[ 0 ] ) : null
				)
			);

			var body = p.loading
				? el( 'div', { role: 'status' }, el( components.Spinner ), el( components.VisuallyHidden, null, __( 'Loading the preview…', 'honeill-qr-codes' ) ) )
				: p.svg
					? el( 'figure', { className: 'honeill-qr', style: { maxWidth: a.size + 'px' }, dangerouslySetInnerHTML: { __html: p.svg } } )
					: el( components.Placeholder, { icon: 'screenoptions', label: __( 'QR Code', 'honeill-qr-codes' ) }, __( 'Fill in what the code should open in the block settings.', 'honeill-qr-codes' ) );

			return el( 'div', blockEditor.useBlockProps(), inspector, notices, body );
		},
		save: function () {
			return null;
		},
	} );
} )( window.wp.blocks, window.wp.element, window.wp.blockEditor, window.wp.components, window.wp.i18n, window.wp.apiFetch, window.wp.data );
