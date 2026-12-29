<?php
// Changed for HONeill QR Codes: Strauss put the library under the plugin's own prefix. Nothing else differs from the original.
/**
 * Class QRGdImageBMP
 *
 * @created      25.10.2023
 * @author       smiley <smiley@chillerlan.net>
 * @copyright    2023 smiley
 * @license      MIT
 *
 * @noinspection PhpComposerExtensionStubsInspection
 */
declare(strict_types=1);

namespace Honeill\QrCodes\Vendor\chillerlan\QRCode\Output;

use function imagebmp;

/**
 * GdImage bmp output
 *
 * @see \imagebmp()
 */
class QRGdImageBMP extends QRGdImage{

	final public const MIME_TYPE = 'image/bmp';

	/**
	 * @throws \Honeill\QrCodes\Vendor\chillerlan\QRCode\Output\QRCodeOutputException
	 */
	protected function renderImage():void{
		// the $compressed parameter is boolean here
		if(imagebmp(image: $this->image, compressed: ($this->options->quality > 0)) === false){
			throw new QRCodeOutputException('imagebmp() error');
		}
	}

}
