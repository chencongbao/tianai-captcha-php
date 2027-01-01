<?php

namespace Chencongbao\Tianai;

use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Predis\Connection\ConnectionException;

final class RequestGuard
{
    // Official TAC may submit 4096 uncompressed events. The embedded admin
    // client samples to 2048 events before its own 128 KiB transport limit.
    public const MAX_BYTES = 262144;

    public static function reject(Request $request): ?JsonResponse
    {
        $status = match (true) {
            (int) $request->headers->get('Content-Length') > self::MAX_BYTES || strlen($request->getContent()) > self::MAX_BYTES => 413,
            ! $request->isJson() => 415,
            default => 0,
        };

        return $status ? new JsonResponse(['code' => 4001, 'msg' => '请求格式或大小不符', 'data' => null], $status, ['Cache-Control' => 'no-store']) : null;
    }

    public function handle(Request $request, \Closure $next)
    {
        if ($error = self::reject($request)) {
            return $error;
        }
        try {
            return $next($request);
        } catch (LockTimeoutException|\RedisException|\PDOException|ConnectionException $e) {
            return new JsonResponse(['code' => 4001, 'msg' => '服务繁忙，请重新取题', 'data' => null], 503, ['Cache-Control' => 'no-store']);
        }
    }
}
