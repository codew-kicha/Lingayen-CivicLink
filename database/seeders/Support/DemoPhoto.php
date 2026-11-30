<?php

namespace Database\Seeders\Support;

/**
 * JPEGs with camera data, for the demo activities and the tests of the automated checks. GD writes
 * JPEGs without EXIF, so the camera data a phone would write (date taken, make and model, editing
 * software, GPS) is added here as a standard Exif APP1 segment that PHP's exif_read_data() reads.
 */
final class DemoPhoto
{
    /**
     * A JPEG of $source (any image GD can open), or of a plain generated picture, scaled to $width.
     *
     * @param  array{taken_at?: string, software?: string, make?: string, model?: string, lat?: float, lng?: float}  $exif
     */
    public static function jpeg(?string $source = null, array $exif = [], int $width = 640, int $quality = 85, int $seed = 1): string
    {
        if ($source) {
            $original = imagecreatefromstring((string) file_get_contents($source));
            $height = (int) round(imagesy($original) * $width / imagesx($original));
            $image = imagecreatetruecolor($width, $height);
            imagecopyresampled($image, $original, 0, 0, 0, 0, $width, $height, imagesx($original), imagesy($original));
            imagedestroy($original);
        } else {
            // Bands and blocks that differ by seed, so two generated pictures don't look alike.
            $height = (int) round($width * 0.75);
            $image = imagecreatetruecolor($width, $height);
            mt_srand($seed);
            for ($i = 0; $i < 24; $i++) {
                $color = imagecolorallocate($image, mt_rand(0, 255), mt_rand(0, 255), mt_rand(0, 255));
                imagefilledrectangle($image, mt_rand(0, $width), mt_rand(0, $height), mt_rand(0, $width), mt_rand(0, $height), $color);
            }
            mt_srand();
        }

        ob_start();
        imagejpeg($image, null, $quality);
        $jpeg = (string) ob_get_clean();
        imagedestroy($image);

        return $exif ? self::withExif($jpeg, $exif) : $jpeg;
    }

    /**
     * A phone screenshot (a chat or app screen: status bar, header, message bubbles, buttons), for
     * testing that the on-device AI tells a screenshot from a photo of an activity. PNG, no camera data.
     */
    public static function screenshot(string $title = 'Group chat'): string
    {
        [$w, $h] = [390, 844];
        $image = imagecreatetruecolor($w, $h);
        $white = imagecolorallocate($image, 255, 255, 255);
        $grey = imagecolorallocate($image, 229, 231, 235);
        $dark = imagecolorallocate($image, 31, 41, 55);
        $blue = imagecolorallocate($image, 37, 99, 235);
        $green = imagecolorallocate($image, 220, 252, 231);
        imagefilledrectangle($image, 0, 0, $w, $h, $white);
        imagefilledrectangle($image, 0, 0, $w, 28, $dark);                  // status bar
        imagestring($image, 2, 12, 7, '9:41', $white);
        imagestring($image, 2, $w - 60, 7, '5G  87%', $white);
        imagefilledrectangle($image, 0, 28, $w, 86, $blue);                 // app header
        imagestring($image, 5, 56, 48, $title, $white);
        for ($i = 0, $y = 110; $y < $h - 120; $i++, $y += 92) {             // message bubbles
            $mine = $i % 2 === 1;
            [$x1, $x2] = $mine ? [120, $w - 16] : [16, $w - 120];
            imagefilledrectangle($image, $x1, $y, $x2, $y + 70, $mine ? $green : $grey);
            imagestring($image, 3, $x1 + 12, $y + 14, $mine ? 'Okay po, see you there!' : 'Meeting at the barangay hall', $dark);
            imagestring($image, 2, $x1 + 12, $y + 38, $mine ? 'Thank you' : 'tomorrow 8 AM, bring IDs', $dark);
        }
        imagefilledrectangle($image, 12, $h - 70, $w - 80, $h - 24, $grey);   // message box and send button
        imagestring($image, 3, 26, $h - 54, 'Type a message', $dark);
        imagefilledellipse($image, $w - 44, $h - 47, 46, 46, $blue);

        return self::png($image);
    }

    /** A photo of a printed page (a typed list on paper, no people), for the same test. JPEG. */
    public static function documentPhoto(string $heading = 'ATTENDANCE SHEET'): string
    {
        [$w, $h] = [900, 1200];
        $image = imagecreatetruecolor($w, $h);
        imagefilledrectangle($image, 0, 0, $w, $h, imagecolorallocate($image, 120, 104, 86));   // a desk
        $paper = imagecolorallocate($image, 246, 244, 236);
        $ink = imagecolorallocate($image, 40, 40, 40);
        $line = imagecolorallocate($image, 170, 170, 170);
        imagefilledrectangle($image, 90, 70, $w - 90, $h - 70, $paper);
        imagestring($image, 5, 330, 120, $heading, $ink);
        imagestring($image, 3, 140, 170, 'Name of Organization: ____________________   Date: __________', $ink);
        for ($row = 0, $y = 230; $y < $h - 140; $row++, $y += 38) {
            imageline($image, 130, $y, $w - 130, $y, $line);
            imagestring($image, 3, 140, $y + 10, ($row + 1).'.  Juan Dela Cruz            Brgy. Poblacion        ________', $ink);
        }

        return self::encode($image);
    }

    private static function png($image): string
    {
        ob_start();
        imagepng($image);
        $bytes = (string) ob_get_clean();
        imagedestroy($image);

        return $bytes;
    }

    private static function encode($image): string
    {
        ob_start();
        imagejpeg($image, null, 85);
        $bytes = (string) ob_get_clean();
        imagedestroy($image);

        return $bytes;
    }

    /** The JPEG with an Exif segment holding the given camera data, right after its start marker. */
    public static function withExif(string $jpeg, array $exif): string
    {
        $ascii = fn (string $value) => [2, strlen($value) + 1, $value."\0"];
        $rational = fn (float $degrees) => [5, 3, pack('VVVVVV',
            (int) floor($degrees), 1,
            (int) floor(fmod($degrees, 1) * 60), 1,
            (int) round(fmod($degrees * 60, 1) * 60 * 100), 100)];

        $ifd0 = array_filter([
            0x010F => isset($exif['make']) ? $ascii($exif['make']) : null,
            0x0110 => isset($exif['model']) ? $ascii($exif['model']) : null,
            0x0131 => isset($exif['software']) ? $ascii($exif['software']) : null,
        ]);
        $exifIfd = isset($exif['taken_at']) ? [0x9003 => $ascii(str_replace('-', ':', substr($exif['taken_at'], 0, 10)).substr($exif['taken_at'], 10))] : [];
        $gps = isset($exif['lat'], $exif['lng']) ? [
            0x0000 => [1, 4, "\x02\x02\x00\x00"],
            0x0001 => $ascii($exif['lat'] < 0 ? 'S' : 'N'),
            0x0002 => $rational(abs($exif['lat'])),
            0x0003 => $ascii($exif['lng'] < 0 ? 'W' : 'E'),
            0x0004 => $rational(abs($exif['lng'])),
        ] : [];

        // Lay out IFD0, then the Exif and GPS directories after it; pointers are fixed-size, so a
        // first pass with placeholder pointers gives the sizes.
        $pointers = fn (int $exifAt, int $gpsAt) => ($exifIfd ? [0x8769 => [4, 1, pack('V', $exifAt)]] : []) + ($gps ? [0x8825 => [4, 1, pack('V', $gpsAt)]] : []);
        $first = self::ifd($ifd0 + $pointers(0, 0), 8);
        $exifAt = 8 + strlen($first);
        $exifBytes = $exifIfd ? self::ifd($exifIfd, $exifAt) : '';
        $gpsAt = $exifAt + strlen($exifBytes);
        $gpsBytes = $gps ? self::ifd($gps, $gpsAt) : '';

        $tiff = "II*\x00".pack('V', 8).self::ifd($ifd0 + $pointers($exifAt, $gpsAt), 8).$exifBytes.$gpsBytes;
        $app1 = "\xFF\xE1".pack('n', 2 + 6 + strlen($tiff))."Exif\x00\x00".$tiff;

        return substr($jpeg, 0, 2).$app1.substr($jpeg, 2);
    }

    /** One directory at $offset: entries sorted by tag, values over four bytes right after it. */
    private static function ifd(array $entries, int $offset): string
    {
        ksort($entries);
        $dataAt = $offset + 2 + 12 * count($entries) + 4;
        $head = pack('v', count($entries));
        $data = '';
        foreach ($entries as $tag => [$type, $count, $value]) {
            $head .= pack('vvV', $tag, $type, $count);
            if (strlen($value) <= 4) {
                $head .= str_pad($value, 4, "\0");
            } else {
                $head .= pack('V', $dataAt + strlen($data));
                $data .= $value.(strlen($value) % 2 ? "\0" : '');
            }
        }

        return $head.pack('V', 0).$data;
    }
}
