( function () {
    var settings = window.honeillQrAdmin || {};
    var type = document.getElementById( 'honeill-qr-type' );
    if ( type ) {
        var show = function () {
            document.querySelectorAll( '.honeill-qr-fields' ).forEach( function ( fieldset ) {
                fieldset.hidden = fieldset.getAttribute( 'data-type' ) !== type.value;
            } );
            var tracking = document.getElementById( 'honeill-qr-tracking-fields' );
            if ( tracking ) {
                tracking.hidden = ( settings.trackable || [] ).indexOf( type.value ) < 0;
            }
        };
        type.addEventListener( 'change', show );
        show();
    }

    var input = document.getElementById( 'honeill-qr-logo' );
    var choose = document.getElementById( 'honeill-qr-logo-choose' );
    var remove = document.getElementById( 'honeill-qr-logo-remove' );
    var site = document.getElementById( 'honeill-qr-logo-site' );
    var preview = document.getElementById( 'honeill-qr-logo-preview' );
    if ( ! input || ! choose ) {
        return;
    }
    var set = function ( id, url ) {
        input.value = id || '';
        preview.textContent = '';
        if ( id && url ) {
            var img = document.createElement( 'img' );
            img.src = url;
            img.alt = '';
            img.width = 40;
            img.height = 40;
            preview.appendChild( img );
        }
        choose.textContent = id ? settings.change : settings.chooseButton;
        remove.hidden = ! id;
    };
    var frame;
    choose.addEventListener( 'click', function () {
        if ( ! window.wp || ! window.wp.media ) {
            return;
        }
        if ( ! frame ) {
            frame = window.wp.media( { title: settings.choose, button: { text: settings.use }, library: { type: [ 'image/png', 'image/jpeg', 'image/webp', 'image/gif' ] }, multiple: false } );
            frame.on( 'select', function () {
                var item = frame.state().get( 'selection' ).first().toJSON();
                var thumb = item.sizes && item.sizes.thumbnail ? item.sizes.thumbnail.url : item.url;
                set( item.id, thumb );
                choose.focus();
            } );
        }
        frame.open();
    } );
    remove.addEventListener( 'click', function () {
        set( 0 );
        choose.focus();
    } );
    if ( site ) {
        site.addEventListener( 'click', function () {
            set( site.getAttribute( 'data-id' ) );
            preview.textContent = '';
            choose.focus();
        } );
    }
} )();
