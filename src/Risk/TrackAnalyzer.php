<?php

namespace Chencongbao\Tianai\Risk;

use Chencongbao\Tianai\Enhanced;

final class TrackAnalyzer
{
    /** Input has already passed Matcher. Only relative motion enters the fingerprint. */
    public static function analyze(string $type, array $data, int $elapsed): array
    {
        $duration = $data['stopTime'] - $data['startTime'];
        $points = $data['trackList'];
        $click = in_array($type, Enhanced::CLICKS, true);
        if ($click) {
            // Click positions are element-relative, move positions are page-relative.
            $points = array_values(array_filter($points, fn ($p) => $p['type'] === 'click'));
        }

        $drawing = in_array($type, ['RISE', 'DRAW'], true);
        $scratch = $type === 'SCRATCH';
        $signals = [];
        $first = $points[0];
        $last = $points[count($points) - 1];
        $span = $last['t'] - $first['t'];
        if ($duration > $elapsed + 250 || $first['t'] > 100 || (! $click && $type !== 'SCRATCH' && abs($duration - $last['t']) > 100)) {
            $signals['clock'] = 100;
        }
        if ($span < ($click ? 200 : 130)) {
            $signals['short'] = 40;
        }

        $path = 0;
        $intervals = $speeds = $accelerations = [];
        $hash = hash_init('sha256');
        $previous = $first;
        $speed = null;
        foreach (array_slice($points, 1) as $point) {
            $dt = $point['t'] - $previous['t'];
            $dx = $point['x'] - $previous['x'];
            $dy = $point['y'] - $previous['y'];
            hash_update($hash, "$dx,$dy,$dt;");
            $distance = hypot($dx, $dy);
            $path += $distance;
            if ($distance > 0 && $dt > 0) {
                $intervals[] = $dt;
                $current = $distance / $dt;
                $speeds[] = $current;
                if ($speed !== null) {
                    $accelerations[] = abs($current - $speed) / $dt;
                }
                $speed = $current;
            }
            $previous = $point;
        }
        if (! $scratch && ! $click && $path / max(1, $span) > 3) {
            $signals['speed'] = 55;
        }
        if ($click) {
            $times = array_column($points, 't');
            $gaps = array_map(fn ($i) => $times[$i] - $times[$i - 1], range(1, count($times) - 1));
            if (min($gaps) < 65) {
                $signals['click_burst'] = 55;
            }
        } else {
            $direct = hypot($last['x'] - $first['x'], $last['y'] - $first['y']);
            if (count($speeds) < 2) {
                $signals['sparse'] = 75;
            }
            if (! $drawing && ! $scratch && $path > max(500, 6 * $direct)) {
                $signals['detour'] = 45;
            }
            if (! $drawing && ! $scratch && count($speeds) >= 6) {
                if (max($intervals) - min($intervals) <= 1) {
                    $signals['periodic'] = 15;
                }
                if ($path - $direct < 0.1) {
                    $signals['straight'] = 15;
                }
                if (max($speeds) - min($speeds) < 0.05) {
                    $signals['uniform_speed'] = 35;
                }
                if (max($accelerations) < 0.003) {
                    $signals['uniform_acceleration'] = 30;
                }
            }
        }

        return ['score' => min(100, array_sum($signals)), 'signals' => array_keys($signals), 'fingerprint' => hash_final($hash)];
    }
}
