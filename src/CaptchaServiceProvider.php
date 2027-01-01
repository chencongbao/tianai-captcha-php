<?php

namespace Chencongbao\Tianai;

use Illuminate\Routing\Router;
use Illuminate\Support\ServiceProvider;

final class CaptchaServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__.'/../config/tianai.php', 'tianai');
        $this->app->singleton(Captcha::class, function ($app) {
            $config = $app['config']['tianai'];

            return new Captcha($app['cache']->store($config['store']), $config);
        });
    }

    public function boot(Router $router): void
    {
        $this->publishes([__DIR__.'/../config/tianai.php' => config_path('tianai.php')], 'tianai-config');
        if (config('tianai.routes_enabled') === true) {
            try {
                Resources::validate(config('tianai'));
            } catch (\InvalidArgumentException $e) {
                error_log('Tianai startup: '.$e->getMessage());
            }
            if ($this->app->routesAreCached()) {
                return;
            }
            $router->prefix(config('tianai.prefix'))->middleware([RequestGuard::class, ...config('tianai.middleware')])->group(function () use ($router) {
                $router->post('gen', [Controller::class, 'generate'])->name('tianai.gen');
                $router->post('check', [Controller::class, 'check'])->name('tianai.check');
            });
        }
    }
}
