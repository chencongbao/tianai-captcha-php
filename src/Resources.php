<?php

namespace Chencongbao\Tianai;

use InvalidArgumentException;

final class Resources
{
    public static function validate(array $config): void
    {
        $types = $config['types'];
        if (array_diff($types, array_merge(['SLIDER', 'ROTATE', 'CONCAT', 'WORD_IMAGE_CLICK', 'POW'], Enhanced::TYPES))) {
            throw new InvalidArgumentException('Unknown captcha type');
        }
        if (! array_diff($types, ['POW'])) {
            return;
        }
        if (! extension_loaded('gd')) {
            throw new InvalidArgumentException('GD required');
        }
        foreach ($config['backgrounds'] as $path) {
            self::image($path);
        }
        if (array_intersect($types, ['ICON', 'ORDER', 'MEANING', 'SCRATCH'])) {
            self::font($config['enhanced_font'] ?? null);
        }
        if (in_array('WORD_IMAGE_CLICK', $types, true)) {
            $letters = preg_split('//u', $config['alphabet'], -1, PREG_SPLIT_NO_EMPTY);
            if (! $letters || count(array_unique($letters)) < 6 || preg_match('/[\p{C}\p{Z}]/u', $config['alphabet'])) {
                throw new InvalidArgumentException('Need six distinct printable characters');
            }
            if ($config['font'] || preg_match('/[^!-~]/', $config['alphabet'])) {
                self::font($config['font']);
            }
        }
    }

    private static function checkFile(mixed $path): void
    {
        if (! is_string($path) || ! (str_starts_with($path, '/') || preg_match('~^[A-Za-z]:[\\\\/]~', $path)) || ! is_file($path) || ! is_readable($path)) {
            throw new InvalidArgumentException('Missing or unreadable captcha asset');
        }
    }

    private static function font(mixed $path): void
    {
        self::checkFile($path);
        if (! function_exists('imagettfbbox') || ! function_exists('imagettftext') || ! @imagettfbbox(20, 0, $path, 'Aa')) {
            throw new InvalidArgumentException('Invalid captcha font or FreeType unavailable');
        }
    }

    public static function image(mixed $path): void
    {
        self::checkFile($path);
        $info = @getimagesize($path);
        if (! $info || ! in_array($info[2], [IMAGETYPE_JPEG, IMAGETYPE_PNG], true) || $info[0] * $info[1] > 8000000 || filesize($path) > 8388608) {
            throw new InvalidArgumentException('Invalid or oversized captcha image');
        }
    }
}
