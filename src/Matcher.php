<?php

namespace Chencongbao\Tianai;

final class Matcher
{
    public static function matches(string $type, array $answer, array $data, string $id, bool $strict = false): bool
    {
        if ($type === 'POW') {
            return self::pow($id, $answer, $data['data'] ?? null);
        }
        $tracks = $data['trackList'] ?? null;
        if (! is_array($tracks) || ! array_is_list($tracks) || count($tracks) < 3 || count($tracks) > 4096) {
            return false;
        }
        if (! is_int($data['startTime'] ?? null) || ! is_int($data['stopTime'] ?? null)) {
            return false;
        }
        $duration = $data['stopTime'] - $data['startTime'];
        if ($duration < 100 || $duration > 300000) {
            return false;
        }
        $last = 0;
        $clicks = [];
        $end = count($tracks) - 1;
        foreach ($tracks as $i => $point) {
            foreach (['x', 'y', 't'] as $key) {
                if (! is_int($point[$key] ?? null) || abs($point[$key]) > 1000000) {
                    return false;
                }
            }
            if ($point['t'] < $last || $point['t'] > $duration + 20) {
                return false;
            }
            $last = $point['t'];
            $event = $point['type'] ?? null;
            if (in_array($type, Enhanced::CLICKS, true)) {
                if ($event === 'click') {
                    $clicks[] = [$point['x'], $point['y']];
                } elseif ($event !== 'move') {
                    return false;
                }
            } elseif ($event !== ($i === 0 ? 'down' : ($i === $end ? 'up' : 'move'))) {
                return false;
            }
        }
        if (in_array($type, Enhanced::CLICKS, true)) {
            if ($type === 'PUZZLE') {
                return Enhanced::matches($type, $answer, array_values(array_filter($tracks, fn ($p) => $p['type'] === 'click')), $data, $strict);
            }
            if (count($clicks) !== count($answer)) {
                return false;
            }
            foreach ($answer as $i => [$x,$y]) {
                // Match the shape drawn at half resolution, including both characters of a label.
                [$rx,$ry] = $type === 'WORD_IMAGE_CLICK' ? [19, 19] : [36.5, 29];
                $scale = $strict ? 0.9 : 1;
                if (hypot(($x - $clicks[$i][0]) / $rx, ($y - $clicks[$i][1]) / $ry) > $scale) {
                    return false;
                }
            }

            return true;
        }
        if (in_array($type, Enhanced::TYPES, true)) {
            return Enhanced::matches($type, $answer, $tracks, $data, $strict);
        }
        $dx = $tracks[$end]['x'] - $tracks[0]['x'];

        return $last >= 100 && abs($dx - $answer[0]) <= ($strict ? 3 : 4) && abs($tracks[$end - 1]['x'] - $tracks[$end]['x']) <= 10;
    }

    private static function pow(string $id, array $params, mixed $value): bool
    {
        [$difficulty,$length,$count] = $params;
        if (! is_string($value) || strlen($value) > $count * 11) {
            return false;
        }
        $solutions = explode('-', $value);
        if (count($solutions) !== $count) {
            return false;
        }
        foreach ($solutions as $i => $nonce) {
            if (! preg_match('/\A[0-9]{1,10}\z/', $nonce)) {
                return false;
            }
            $seed = $id.($i + 1);
            $salt = substr(hash('sha256', $seed), 0, $length);
            $target = substr(hash('sha256', $seed.'d'), 0, $difficulty);
            if (! str_starts_with(hash('sha256', $salt.$nonce), $target)) {
                return false;
            }
        }

        return true;
    }
}
