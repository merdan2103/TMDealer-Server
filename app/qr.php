<?php
declare(strict_types=1);

require_once __DIR__ . '/../vendor/autoload.php';

use Endroid\QrCode\Builder\Builder;
use Endroid\QrCode\Writer\PngWriter;

const TM_QR_STORAGE = '/var/www/tmdealer/storage/qr';
const TM_QR_BASE_URL = 'https://tmdealer.nstruebel.com/verify/';

function tm_generate_qr(string $code): string
{
    if (!preg_match('/^[A-Z0-9-]{5,100}$/', $code)) {
        throw new InvalidArgumentException('Invalid QR code value.');
    }

    if (!is_dir(TM_QR_STORAGE) || !is_writable(TM_QR_STORAGE)) {
        throw new RuntimeException('QR storage is not writable.');
    }

    $file = TM_QR_STORAGE . '/' . hash('sha256', $code) . '.png';

    if (is_file($file) && filesize($file) > 0) {
        return $file;
    }

    $result = (new Builder(
        writer: new PngWriter(),
        data: TM_QR_BASE_URL . rawurlencode($code),
        size: 600,
        margin: 20
    ))->build();

    $temporary = $file . '.' . bin2hex(random_bytes(6)) . '.tmp';

    try {
        $result->saveToFile($temporary);

        if (!is_file($temporary) || filesize($temporary) === 0) {
            throw new RuntimeException('QR image generation failed.');
        }

        if (!rename($temporary, $file)) {
            throw new RuntimeException('Unable to save QR image.');
        }
    } finally {
        if (is_file($temporary)) {
            unlink($temporary);
        }
    }

    return $file;
}
