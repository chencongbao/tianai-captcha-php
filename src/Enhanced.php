<?php

namespace Chencongbao\Tianai;

use GdImage;

final class Enhanced
{
    public const TYPES = ['RISE', 'DRAW', 'CURVE', 'CURVE2', 'CURVE3', 'SLIDER_V2', 'ANGLE', 'SCRATCH', 'ICON', 'ORDER', 'MEANING', 'PUZZLE'];

    public const CLICKS = ['ICON', 'ORDER', 'MEANING', 'PUZZLE', 'WORD_IMAGE_CLICK'];

    public static function create(string $type, GdImage $bg, ?string $font): array
    {
        $ink = 0x143D49;
        $white = 0xFFFFFF;
        $accent = 0xF9BA52;
        if ($type === 'PUZZLE') {
            $piece = imagescale($bg, 180, 108);
            $order = range(0, 5);
            do {
                shuffle($order);
            } while (count(array_diff_assoc($order, range(0, 5))) < 4);
            $copy = imagecrop($bg, ['x' => 0, 'y' => 0, 'width' => 600, 'height' => 360]);
            foreach ($order as $i => $n) {
                imagecopy($bg, $copy, ($i % 3) * 200, intdiv($i, 3) * 180, ($n % 3) * 200, intdiv($n, 3) * 180, 200, 180);
            }

            return [$piece, $order, ['hint' => '参照小图，依次点两块交换位置']];
        }
        if ($type === 'SLIDER_V2') {
            $x = random_int(115, 265);
            $y = random_int(32, 148);
            $piece = imagecrop($bg, ['x' => 2 * $x - 48, 'y' => 2 * $y - 48, 'width' => 96, 'height' => 96]);
            imagefilledrectangle($bg, 2 * $x - 48, 2 * $y - 48, 2 * $x + 47, 2 * $y + 47, 0x25132130);

            return [$piece, [$x, $y], ['hint' => '拖动左侧拼块，放入阴影缺口']];
        }
        if (in_array($type, ['ICON', 'ORDER', 'MEANING', 'SCRATCH'], true)) {
            if (! $font || ! is_readable($font)) {
                throw new \RuntimeException('Configure enhanced_font with CJK glyphs');
            }
            if ($type === 'SCRATCH') {
                $code = (string) random_int(1000, 9999);
                imagefilledrectangle($bg, 88, 96, 512, 264, $ink);
                foreach (str_split($code) as $i => $c) {
                    imagettftext($bg, 65, random_int(-9, 9), 125 + 95 * $i, 211, $white, $font, $c);
                }

                return [null, [$code], ['hint' => '按住刮开中央区域，输入四位数字']];
            }
            $hint = '';
            $piece = null;
            $cells = range(0, 5);
            shuffle($cells);
            if ($type === 'ICON') {
                $items = ['★', '●', '▲', '◆', '■', '♥'];
                shuffle($items);
                $piece = imagecreatetruecolor(230, 70);
                imagefill($piece, 0, 0, $ink);
                foreach (array_slice($items, 0, 3) as $i => $c) {
                    imagettftext($piece, 31, 0, 17 + 75 * $i, 52, $accent, $font, $c);
                }
                $hint = '按示例顺序点选三个图标';
            } elseif ($type === 'ORDER') {
                $phrases = ['春暖花开', '一帆风顺', '风和日丽', '山清水秀', '鸟语花香', '万事如意', '海阔天空', '四季平安'];
                $items = preg_split('//u', $phrases[array_rand($phrases)].'星云', -1, PREG_SPLIT_NO_EMPTY);
                $hint = '找出四字成语，按语序点选';
            } else {
                $pairs = ['雨伞' => '下雨时用来遮雨', '钥匙' => '用来打开门锁', '铅笔' => '用来写字', '时钟' => '用来看时间', '剪刀' => '用来裁剪纸张', '杯子' => '用来喝水', '火车' => '沿铁轨行驶', '毛巾' => '用来擦脸'];
                $items = array_keys($pairs);
                shuffle($items);
                $hint = implode(' → ', array_map(fn ($k) => $pairs[$k], array_slice($items, 0, 3)));
            }
            $answer = [];
            foreach ($cells as $i => $cell) {
                $x = 50 + 100 * ($cell % 3) + random_int(-6, 6);
                $y = 45 + 90 * intdiv($cell, 3) + random_int(-8, 8);
                imagefilledellipse($bg, 2 * $x, 2 * $y, 146, 116, $ink);
                $size = $type === 'MEANING' ? 31 : 43;
                $bounds = imagettfbbox($size, 0, $font, $items[$i]);
                imagettftext($bg, $size, 0, (int) (2 * $x - ($bounds[2] + $bounds[0]) / 2), (int) (2 * $y - ($bounds[1] + $bounds[7]) / 2), $white, $font, $items[$i]);
                if ($i < ($type === 'ORDER' ? 4 : 3)) {
                    $answer[] = [$x, $y];
                }
            }

            return [$piece, $answer, ['hint' => $hint]];
        }
        imagefilledrectangle($bg, 0, 0, 599, 359, $ink);
        imagesetthickness($bg, 1);
        for ($i = 0; $i < 600; $i += 40) {
            imageline($bg, $i, 0, $i, 360, 0x265360);
            imageline($bg, 0, $i, 600, $i, 0x265360);
        }
        $goal = random_int(72, 245);
        if ($type === 'ANGLE') {
            $angle = deg2rad($goal);
            imageellipse($bg, 300, 180, 280, 280, 0x80AAB1);
            for ($i = 0; $i < 360; $i += 10) {
                imageline($bg, (int) (300 + 130 * cos(deg2rad($i))), (int) (180 + 130 * sin(deg2rad($i))), (int) (300 + 140 * cos(deg2rad($i))), (int) (180 + 140 * sin(deg2rad($i))), $white);
            }
            imagesetthickness($bg, 9);
            imageline($bg, 300, 180, (int) (300 + 136 * cos($angle)), (int) (180 + 136 * sin($angle)), $accent);

            return [null, [$goal], ['hint' => '拖动下方滑杆，让白针与金色指针重合']];
        }
        $phase = random_int(0, 50) / 10;
        $trace = in_array($type, ['DRAW', 'RISE'], true);
        $path = [];
        imagesetthickness($bg, $trace ? 16 : 5);
        for ($x = 0; $x <= 260; $x++) {
            $u = $x / 260;
            $y = (int) round(match ($type) {
                'RISE' => 145 - 110 * $u + 13 * sin(15 * $u + $phase),
                'DRAW' => 90 + 46 * sin(7 * $u + $phase) + 13 * cos(14 * $u),
                'CURVE' => 140 - 100 * sin(M_PI * $u),
                'CURVE2' => 90 + 50 * sin(9 * $u + $phase),
                'CURVE3' => 90 + 38 * sin(16 * $u + $phase) + 21 * sin(7 * $u),
            });
            $path[] = $y;
            if ($x) {
                imageline($bg, 38 + 2 * $x, 2 * $path[$x - 1], 40 + 2 * $x, 2 * $y, 0x81DACC);
            }
        }
        if ($trace) {
            imagefilledellipse($bg, 40, 2 * $path[0], 41, 41, $white);
            imagefilledellipse($bg, 560, 2 * $path[260], 41, 41, $accent);

            return [null, $path, ['hint' => '从白点起笔，沿线画到金色终点']];
        }
        imagesetthickness($bg, 6);
        imageellipse($bg, 40 + 2 * $goal, 2 * $path[$goal], 44, 44, $accent);

        return [null, [$goal], ['hint' => '拖动滑杆，让白球落入金色圆环', 'path' => $path]];
    }

    public static function matches(string $type, array $answer, array $points, array $data, bool $strict): bool
    {
        if (count($points) < 3) {
            return false;
        }
        $first = $points[0];
        $last = end($points);
        $tol = $strict ? 5 : 8;
        foreach ($points as $p) {
            if ($p['x'] < 0 || $p['x'] > 300 || $p['y'] < 0 || $p['y'] > 240) {
                return false;
            }
        }
        if ($type === 'PUZZLE') {
            if (count($points) % 2) {
                return false;
            }
            foreach ($points as $i => $p) {
                if ($p['x'] >= 300 || $p['y'] >= 180) {
                    return false;
                }
                $cell = intdiv($p['x'], 100) + 3 * intdiv($p['y'], 90);
                if ($i % 2) {
                    [$answer[$cell],$answer[$prev]] = [$answer[$prev], $answer[$cell]];
                }
                $prev = $cell;
            }

            return $answer === range(0, 5);
        }
        if ($type === 'SCRATCH') {
            $cells = [];
            foreach ($points as $p) {
                if ($p['x'] >= 40 && $p['x'] < 260 && $p['y'] >= 50 && $p['y'] < 130) {
                    $cells[intdiv($p['x'] - 40, 20).'-'.intdiv($p['y'] - 50, 20)] = true;
                }
            }

            return count($cells) >= ($strict ? 13 : 9) && ($data['code'] ?? null) === $answer[0];
        }
        if ($type === 'SLIDER_V2') {
            return hypot($first['x'] - 35, $first['y'] - 90) <= 34 && hypot($last['x'] - $answer[0], $last['y'] - $answer[1]) <= $tol + 4;
        }
        if (in_array($type, ['DRAW', 'RISE'], true)) {
            if (abs($first['x'] - 20) > 14 || abs($last['x'] - 280) > 14) {
                return false;
            }
            $bins = [];
            $miss = 0;
            foreach ($points as $p) {
                $x = max(0, min(260, $p['x'] - 20));
                if (abs($p['y'] - $answer[$x]) > ($strict ? 12 : 17)) {
                    $miss++;
                } else {
                    $bins[intdiv($x, 20)] = true;
                }
            }

            return count($bins) >= 12 && $miss <= count($points) * 0.15;
        }

        return abs($first['x'] - 20) <= 18 && abs($last['x'] - 20 - $answer[0]) <= $tol;
    }
}
