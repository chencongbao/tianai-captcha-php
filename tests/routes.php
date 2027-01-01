<?php

use Chencongbao\Tianai\CaptchaServiceProvider;
use Illuminate\Cache\CacheServiceProvider;
use Illuminate\Config\Repository;
use Illuminate\Filesystem\FilesystemServiceProvider;
use Illuminate\Foundation\Application;
use Illuminate\Http\Request;
use Illuminate\Routing\Middleware\ThrottleRequests;

$loader = require $argv[1] ?? __DIR__.'/../../../../vendor/autoload.php';
require __DIR__.'/local-source.php';
$app = new Application(__DIR__);
$app->instance('config', new Repository(['cache.default' => 'array', 'cache.stores.array' => ['driver' => 'array'], 'cache.prefix' => 'tac-test']));
$app->register(FilesystemServiceProvider::class);
$app->register(CacheServiceProvider::class);
$app->register(CaptchaServiceProvider::class);
$app->boot();
$app['router']->aliasMiddleware('throttle', ThrottleRequests::class);
foreach ([['gen?type=SLIDER', '{}', 200], ['check', str_repeat(' ', 262145), 413], ['gen?scene=unknown', '{}', 4001]] as [$url,$body,$expected]) {
    $r = Request::create('/captcha/'.$url, 'POST', [], [], [], ['CONTENT_TYPE' => 'application/json'], $body);
    $app->instance('request', $r);
    $res = $app['router']->dispatch($r);
    $code = $res->getStatusCode() === 200 ? $res->getData()->code : $res->getStatusCode();
    if ($code !== $expected) {
        throw new Exception('Route failed');
    }
    echo "Route $url $code OK\n";
}
