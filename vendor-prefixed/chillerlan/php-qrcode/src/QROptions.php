<?php
// Changed for HONeill QR Codes: Strauss put the library under the plugin's own prefix. Nothing else differs from the original.
/**
 * Class QROptions
 *
 * @created      08.12.2015
 * @author       Smiley <smiley@chillerlan.net>
 * @copyright    2015 Smiley
 * @license      MIT
 */
declare(strict_types=1);

namespace Honeill\QrCodes\Vendor\chillerlan\QRCode;

use Honeill\QrCodes\Vendor\chillerlan\Settings\SettingsContainerAbstract;

/**
 * The QRCode settings container
 */
class QROptions extends SettingsContainerAbstract{
	use QROptionsTrait, QRCodeReaderOptionsTrait;
}
