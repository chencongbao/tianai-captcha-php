<?php

namespace Chencongbao\Tianai;

use GdImage;
use RuntimeException;

final class Renderer
{
    // Work at twice the SDK's 300 × 180 CSS pixel size.
    public function __construct(private array $config) {}

    public function render(string $type, bool $strict = false): array
    {
        if ($type === 'POW') {
            $params = [4, 16, $strict ? 4 : 2];

            return [['data' => ['POW' => $params]], $params];
        }
        $bg = $this->background();
        [$piece,$answer,$extra] = match ($type) {
            'SLIDER' => $this->slider($bg),
            'ROTATE' => $this->rotate($bg),
            'CONCAT' => $this->concat($bg),
            'WORD_IMAGE_CLICK' => $this->words($bg),
            default => in_array($type, Enhanced::TYPES, true) ? Enhanced::create($type, $bg, $this->config['enhanced_font'] ?? null) : throw new RuntimeException('Unsupported TAC type')
        };

        return [[
            'backgroundImage' => $this->encode($bg), 'backgroundImageWidth' => 600, 'backgroundImageHeight' => 360,
            'templateImage' => $piece ? $this->encode($piece) : null, 'templateImageWidth' => $piece ? imagesx($piece) : 0,
            'templateImageHeight' => $piece ? imagesy($piece) : 0, 'data' => (object) $extra,
        ], $answer];
    }

    private function encode(GdImage $image): string
    {
        ob_start();
        try {
            imagepng($image, null, 3);

            return 'data:image/png;base64,'.base64_encode(ob_get_contents());
        } finally {
            ob_end_clean();
        }
    }

    private function background(): GdImage
    {
        $bg = imagecreatetruecolor(600, 360);
        $files = $this->config['backgrounds'];
        if ($files) {
            $path = $files[array_rand($files)];
            Resources::image($path);
            $bytes = file_get_contents($path);
            if ($bytes === false) {
                throw new RuntimeException('Unreadable background');
            }
            $src = imagecreatefromstring($bytes);
            if (! $src) {
                throw new RuntimeException('Invalid captcha background');
            }
            imagecopyresampled($bg, $src, 0, 0, 0, 0, 600, 360, imagesx($src), imagesy($src));

            return $bg;
        }
        imagefill($bg, 0, 0, 0x245675);
        for ($i = 0; $i < 100; $i++) {
            $x = random_int(-50, 650);
            $y = random_int(-50, 410);
            $size = random_int(12, 165);
            imagefilledellipse($bg, $x, $y, $size, $size, random_int(0, 0xFFFFFF) | 0x40000000);
        }
        imagesetthickness($bg, 4);
        for ($i = 0; $i < 18; $i++) {
            imageline($bg, random_int(0, 600), 0, random_int(0, 600), 360, 0x60FFFFFF);
        }

        return $bg;
    }

    private function transparent(int $width): GdImage
    {
        $piece = imagecreatetruecolor($width, 360);
        imagealphablending($piece, false);
        imagesavealpha($piece, true);
        imagefill($piece, 0, 0, 0x7F000000);

        return $piece;
    }

    private function slider(GdImage $bg): array
    {
        $dx = random_int(55, 238);
        $top = random_int(6, 248);
        $piece = $this->transparent(108);
        for ($y = 0; $y < 106; $y++) {
            for ($x = 0; $x < 106; $x++) {
                $inside = $x >= 6 && $x < 86 && $y >= 21 && $y < 101;
                if (! $inside && hypot($x - 46, $y - 21) > 16 && hypot($x - 86, $y - 61) > 16) {
                    continue;
                }
                if (hypot($x - 6, $y - 61) < 14) {
                    continue;
                }
                $sx = $dx * 2 + $x;
                $sy = $top + $y;
                imagesetpixel($piece, $x, $sy, imagecolorat($bg, $sx, $sy));
                imagesetpixel($bg, $sx, $sy, 0x34000000);
            }
        }

        return [$piece, [$dx], []];
    }

    private function rotate(GdImage $bg): array
    {
        $dx = random_int(20, 222);
        $piece = $this->transparent(360);
        $disc = imagecrop($bg, ['x' => 120, 'y' => 0, 'width' => 360, 'height' => 360]);
        $turned = imagerotate($disc, $dx * 360 / 242, 0);
        $offset = intdiv(imagesx($turned) - 360, 2);
        for ($y = 30; $y < 330; $y++) {
            for ($x = 30; $x < 330; $x++) {
                if (hypot($x - 180, $y - 180) > 149) {
                    continue;
                }
                imagesetpixel($piece, $x, $y, imagecolorat($turned, $x + $offset, $y + $offset));
            }
        }
        imagefilledellipse($bg, 300, 180, 300, 300, 0x172433);

        return [$piece, [$dx], []];
    }

    private function concat(GdImage $bg): array
    {
        $dx = random_int(40, 232);
        $height = 2 * random_int(60, 120);
        $strip = imagecrop($bg, ['x' => 0, 'y' => 0, 'width' => 600, 'height' => $height]);
        imagecopy($bg, $strip, 0, 0, 2 * $dx, 0, 600 - 2 * $dx, $height);
        imagecopy($bg, $strip, 600 - 2 * $dx, 0, 0, 0, 2 * $dx, $height);

        return [null, [$dx], ['randomY' => 360 - $height]];
    }

    private function words(GdImage $bg): array
    {
        $letters = preg_split('//u', $this->config['alphabet'], -1, PREG_SPLIT_NO_EMPTY);
        $letters = array_values(array_unique($letters));
        if (count($letters) < 6) {
            throw new RuntimeException('Need six distinct characters');
        }
        $cells = range(0, 5);
        shuffle($cells);
        shuffle($letters);
        $tip = imagecreatetruecolor(200, 70);
        imagefill($tip, 0, 0, 0xFFFFFF);
        $answer = [];
        foreach ($cells as $i => $cell) {
            $x = 100 * ($cell % 3) + random_int(25, 75);
            $y = 90 * intdiv($cell, 3) + random_int(25, 65);
            imagefilledellipse($bg, 2 * $x, 2 * $y, 76, 76, 0x24132232);
            $this->letter($bg, $letters[$i], 2 * $x, 2 * $y, 0xFFFFFF);
            if ($i < 3) {
                $answer[] = [$x, $y];
                $this->letter($tip, $letters[$i], 35 + 65 * $i, 35, 0x162438);
            }
        }

        return [$tip, $answer, []];
    }

    private function letter(GdImage $img, string $letter, int $x, int $y, int $color): void
    {
        if ($font = $this->config['font']) {
            imagettftext($img, 32, 0, $x - 19, $y + 16, $color, $font, $letter);
        } else {
            if (strlen($letter) !== 1) {
                throw new RuntimeException('Configure a TTF font for Unicode');
            }
            $glyph = $this->transparent(10);
            imagestring($glyph, 5, 0, 0, $letter, $color);
            imagecopyresized($img, $glyph, $x - 18, $y - 32, 0, 0, 36, 64, 9, 16);
        }
    }
}
