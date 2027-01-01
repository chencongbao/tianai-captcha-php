<?php

namespace Chencongbao\Tianai;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class Controller
{
    public function generate(Request $request, Captcha $captcha): JsonResponse
    {
        if ($error = RequestGuard::reject($request)) {
            return $error;
        }
        $scene = $request->query->all()['scene'] ?? 'login';
        $type = $request->query->all()['type'] ?? 'SLIDER';

        return $this->respond(is_string($scene) && is_string($type) ? $captcha->generate($type, $request, $scene) : null);
    }

    public function check(Request $request, Captcha $captcha): JsonResponse
    {
        if ($error = RequestGuard::reject($request)) {
            return $error;
        }
        $body = $request->json()->all();
        $id = $body['id'] ?? null;
        $token = is_string($id) && is_array($body['data'] ?? null) ? $captcha->check($id, $body['data'], $request) : null;

        return $this->respond($token ? ['id' => $token] : null);
    }

    private function respond(?array $data): JsonResponse
    {
        return new JsonResponse(['code' => $data ? 200 : 4001, 'msg' => $data ? 'OK' : '验证失败，请刷新重试', 'data' => $data], 200, ['Cache-Control' => 'no-store, private']);
    }
}
