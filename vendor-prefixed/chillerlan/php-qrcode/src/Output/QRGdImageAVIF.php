<?php
// Changed for HONeill QR Codes: Strauss put the library under the plugin's own prefix. Nothing else differs from the original.
/**
 * Class QRGdImageAVIF
 *
 * @created      26.11.2023
 * @author       smiley <smiley@chillerlan.net>
 * @copyright    2023 smiley
 * @license      MIT
 *
 * @noinspection PhpComposerExtensionStubsInspection
 */
declare(strict_types=1);

namespace Honeill\QrCodes\Vendor\chillerlan\QRCode\Output;

use function imageavif;

/**
 * GDImage avif output
 *
 * @see \imageavif()
 */
class QRGdImageAVIF extends QRGdImage{

	final public const MIME_TYPE = 'image/avif';

	/**
	 * @throws \Honeill\QrCodes\Vendor\chillerlan\QRCode\Output\QRCodeOutputException
	 */
	protected function renderImage():void{
		if(imageavif(image: $this->image, quality: $this->getQuality()) === false){
			throw new QRCodeOutputException('imageavif() error');
		}
	}

}
