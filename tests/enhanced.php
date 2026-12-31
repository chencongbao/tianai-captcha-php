<?php

use Chencongbao\Tianai\Enhanced;
use Chencongbao\Tianai\Matcher;
use Chencongbao\Tianai\Renderer;

$loader = require $argv[1] ?? __DIR__.'/../vendor/autoload.php';
$loader->addPsr4('Chencongbao\\Tianai\\', __DIR__.'/../src');
$config = require __DIR__.'/../config/tianai.php';
$config['enhanced_font'] = $argv[2] ?? '/System/Library/Fonts/Supplemental/Arial Unicode.ttf';
foreach (Enhanced::TYPES as $type) {
    [$payload,$answer] = (new Renderer($config))->render($type);
    $points = [];
    $data = ['startTime' => 1000];
    switch ($type) {
        case 'PUZZLE':
            $order = $answer;
            foreach (range(0, 5) as $index) {
                $other = array_search($index, $order, true);
                if ($index === $other) {
                    continue;
                }
                foreach ([$index, $other] as $cell) {
                    $points[] = [50 + $cell % 3 * 100, 45 + intdiv($cell, 3) * 90];
                }
                [$order[$index],$order[$other]] = [$order[$other], $order[$index]];
            }
            break;
        case 'ORDER':case 'ICON':case 'MEANING':
            $points = $answer;
            break;
        case 'SCRATCH':
            $data['code'] = $answer[0];
            for ($i = 0; $i < 22; $i++) {
                $points[] = [45 + 10 * $i, ($i % 2 ? 74 : 105)];
            }
            break;
        case 'RISE':case 'DRAW':
            foreach (range(0, 260, 5) as $x) {
                $points[] = [$x + 20, $answer[$x]];
            }
            break;
        case 'SLIDER_V2':
            $points = [[35, 90], [70, 90], $answer];
            break;
        default:
            $points = [[20, 210], [55, 210], [20 + $answer[0], 210]];
    }
    $click = in_array($type, Enhanced::CLICKS, true);
    foreach ($points as $i => [$x,$y]) {
        $event = $click ? 'click' : ($i === 0 ? 'down' : ($i === count($points) - 1 ? 'up' : 'move'));
        $data['trackList'][] = ['x' => $x, 'y' => $y, 'type' => $event, 't' => $i * 140];
    }
    $data['stopTime'] = 1000 + $i * 140;
    if (! Matcher::matches($type, $answer, $data, '', true)) {
        throw new RuntimeException("$type valid");
    }
    $bad = $data;
    if ($type === 'SCRATCH') {
        $bad['code'] = '0000';
    } elseif ($type === 'PUZZLE') {
        array_splice($bad['trackList'], -2);
    } elseif ($type === 'RISE' || $type === 'DRAW') {
        foreach ($bad['trackList'] as $index => $point) {
            $bad['trackList'][$index]['y'] = 0;
        }
    } else {
        $bad['trackList'][$i]['x'] = 0;
    }
    if (Matcher::matches($type, $answer, $bad, '')) {
        throw new RuntimeException("$type invalid");
    }
    echo "$type OK\n";
}
