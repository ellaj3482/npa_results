<?php

/*
 * Signature extraction: compares each pixel with the paper AROUND it,
 * so tinted paper and uneven lighting are handled.
 */

const SIG_MAX_SIDE = 1600;  // larger photos are scaled down to save memory
const SIG_LOW      = 35;    // difference from paper at or below this = transparent
const SIG_HIGH     = 90;    // difference at or above this = fully opaque

function processSignature($inputPath, $outputPath)
{
    if (!extension_loaded('gd')) {
        throw new Exception("GD library is not available.");
    }

    $info = getimagesize($inputPath);
    if (!$info) {
        throw new Exception("Invalid image file.");
    }

    switch ($info['mime']) {
        case 'image/jpeg': $image = imagecreatefromjpeg($inputPath); break;
        case 'image/png':  $image = imagecreatefrompng($inputPath);  break;
        case 'image/webp': $image = imagecreatefromwebp($inputPath); break;
        default: throw new Exception("Unsupported image format.");
    }
    if (!$image) {
        throw new Exception("Could not read image.");
    }
    imagepalettetotruecolor($image);

    // Respect phone camera rotation
    if ($info['mime'] === 'image/jpeg' && function_exists('exif_read_data')) {
        $exif  = @exif_read_data($inputPath);
        $turns = [3 => 180, 6 => -90, 8 => 90];
        if (isset($exif['Orientation'], $turns[$exif['Orientation']])) {
            $image = imagerotate($image, $turns[$exif['Orientation']], 0);
        }
    }

    $width  = imagesx($image);
    $height = imagesy($image);
    if (max($width, $height) > SIG_MAX_SIDE) {
        $scale  = SIG_MAX_SIDE / max($width, $height);
        $width  = (int) round($width * $scale);
        $height = (int) round($height * $scale);
        $image  = imagescale($image, $width, $height);
    }

    /* 1. Estimate the paper colour in each block */
    $block = max(32, intdiv(max($width, $height), 16));
    $cols  = (int) ceil($width / $block);
    $rows  = (int) ceil($height / $block);
    $paper = [];

    for ($by = 0; $by < $rows; $by++) {
        for ($bx = 0; $bx < $cols; $bx++) {
            $r = $g = $b = [];
            for ($y = $by * $block; $y < min($height, ($by + 1) * $block); $y += 3) {
                for ($x = $bx * $block; $x < min($width, ($bx + 1) * $block); $x += 3) {
                    $c = imagecolorat($image, $x, $y);
                    $r[] = ($c >> 16) & 255;
                    $g[] = ($c >> 8) & 255;
                    $b[] = $c & 255;
                }
            }
            sort($r); sort($g); sort($b);
            $i = (int) (count($r) * 0.75);
            $paper[$by][$bx] = [$r[$i], $g[$i], $b[$i]];
        }
    }

    /* 2. Opacity (0-255) for every pixel. Strings keep memory low. */
    $opacity = str_repeat("\0", $width * $height);
    $mask    = $opacity;   // 1 = solid ink

    for ($y = 0; $y < $height; $y++) {
        $fy = max(0, min($rows - 1, $y / $block - 0.5));
        $y0 = (int) $fy;
        $y1 = min($rows - 1, $y0 + 1);
        $ty = $fy - $y0;

        for ($x = 0; $x < $width; $x++) {
            $fx = max(0, min($cols - 1, $x / $block - 0.5));
            $x0 = (int) $fx;
            $x1 = min($cols - 1, $x0 + 1);
            $tx = $fx - $x0;

            $c = imagecolorat($image, $x, $y);
            $pixel = [($c >> 16) & 255, ($c >> 8) & 255, $c & 255];
            $sum = 0;

            for ($k = 0; $k < 3; $k++) {
                $top    = $paper[$y0][$x0][$k] * (1 - $tx) + $paper[$y0][$x1][$k] * $tx;
                $bottom = $paper[$y1][$x0][$k] * (1 - $tx) + $paper[$y1][$x1][$k] * $tx;
                $diff   = max(0, $top * (1 - $ty) + $bottom * $ty - $pixel[$k]);
                $sum   += $diff * $diff;
            }

            $a = (sqrt($sum) - SIG_LOW) / (SIG_HIGH - SIG_LOW);
            if ($a <= 0) continue;

            $a = min(1, $a);
            $i = $y * $width + $x;
            $opacity[$i] = chr((int) round($a * 255));
            if ($a >= 0.5) $mask[$i] = "\1";
        }
    }

    /* 3. Remove small specks, keep real strokes */
    $minSize = max(12, intdiv($width * $height, 8000));
    $keep    = str_repeat("\0", $width * $height);
    $minX = $width; $minY = $height; $maxX = -1; $maxY = -1;
    $start = 0;

    while (($start = strpos($mask, "\1", $start)) !== false) {
        $stack = [$start];
        $group = [];
        $mask[$start] = "\0";

        while ($stack) {
            $i = array_pop($stack);
            $group[] = $i;
            $px = $i % $width;
            $py = intdiv($i, $width);

            for ($ny = max(0, $py - 1); $ny <= min($height - 1, $py + 1); $ny++) {
                for ($nx = max(0, $px - 1); $nx <= min($width - 1, $px + 1); $nx++) {
                    $n = $ny * $width + $nx;
                    if ($mask[$n] === "\1") {
                        $mask[$n] = "\0";
                        $stack[] = $n;
                    }
                }
            }
        }

        if (count($group) < $minSize) continue;

        foreach ($group as $i) {
            $px = $i % $width;
            $py = intdiv($i, $width);
            $minX = min($minX, $px); $maxX = max($maxX, $px);
            $minY = min($minY, $py); $maxY = max($maxY, $py);

            // also keep the soft edge around each stroke
            for ($ny = max(0, $py - 2); $ny <= min($height - 1, $py + 2); $ny++) {
                for ($nx = max(0, $px - 2); $nx <= min($width - 1, $px + 2); $nx++) {
                    $keep[$ny * $width + $nx] = "\1";
                }
            }
        }
    }

    if ($maxX < 0) {
        return false;   // no signature found
    }

    /* 4. Write the cropped, transparent result */
    $pad  = 10;
    $minX = max(0, $minX - $pad);
    $minY = max(0, $minY - $pad);
    $maxX = min($width - 1, $maxX + $pad);
    $maxY = min($height - 1, $maxY + $pad);

    $output = imagecreatetruecolor($maxX - $minX + 1, $maxY - $minY + 1);
    imagealphablending($output, false);
    imagesavealpha($output, true);
    imagefill($output, 0, 0, imagecolorallocatealpha($output, 255, 255, 255, 127));

    for ($y = $minY; $y <= $maxY; $y++) {
        for ($x = $minX; $x <= $maxX; $x++) {
            $i = $y * $width + $x;
            $a = ord($opacity[$i]);
            if ($a === 0 || $keep[$i] === "\0") continue;

            // GD alpha: 0 = opaque, 127 = transparent
            $alpha = 127 - intdiv($a * 127, 255);
            imagesetpixel($output, $x - $minX, $y - $minY,
                ($alpha << 24) | (imagecolorat($image, $x, $y) & 0xFFFFFF));
        }
    }

    $quality = defined('IMG_WEBP_LOSSLESS') ? IMG_WEBP_LOSSLESS : 90;
    return imagewebp($output, $outputPath, $quality);
}
