<?php
// Changed for HONeill QR Codes: Strauss put the library under the plugin's own prefix. Nothing else differs from the original.
/**
 * Class QRGdImageJPEG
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

use function imagejpeg;

/**
 * GdImage jpeg output
 *
 * @see \imagejpeg()
 */
class QRGdImageJPEG extends QRGdImage{

	final public const MIME_TYPE = 'image/jpg';

	protected function setTransparencyColor():int{
		// noop - transparency is not supported
		return -1;
	}

	/**
	 * @throws \Honeill\QrCodes\Vendor\chillerlan\QRCode\Output\QRCodeOutputException
	 */
	protected function renderImage():void{
		if(imagejpeg(image: $this->image, quality: $this->getQuality()) === false){
			throw new QRCodeOutputException('imagejpeg() error');
		}
	}

}
