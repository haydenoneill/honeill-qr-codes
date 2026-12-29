<?php
// Changed for HONeill QR Codes: Strauss put the library under the plugin's own prefix. Nothing else differs from the original.
/**
 * Class QRGdImageGIF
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

use function imagegif;

/**
 * GdImage gif output
 *
 * @see \imagegif()
 */
class QRGdImageGIF extends QRGdImage{

	final public const MIME_TYPE = 'image/gif';

	/**
	 * @throws \Honeill\QrCodes\Vendor\chillerlan\QRCode\Output\QRCodeOutputException
	 */
	protected function renderImage():void{
		if(imagegif(image: $this->image) === false){
			throw new QRCodeOutputException('imagegif() error');
		}
	}

}
