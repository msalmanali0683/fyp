<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\DefaultPasswordService;
use App\Traits\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Global-admin tool: find and reset accounts on the old default password. */
class DefaultPasswordController extends Controller
{
    use ApiResponse;

    public function __construct(private DefaultPasswordService $service) {}

    public function scan(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'after_id' => ['nullable', 'integer', 'min:0'],
        ]);

        @set_time_limit(60);

        return $this->success(
            $this->service->scan((int) ($validated['after_id'] ?? 0), $request->user())
        );
    }

    public function reset(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'user_ids' => ['required', 'array', 'min:1', 'max:200'],
            'user_ids.*' => ['integer', 'distinct'],
        ]);

        @set_time_limit(120);

        $result = $this->service->reset($validated['user_ids'], $request->user());

        return $this->success($result, count($result['reset']).' password(s) reset.');
    }
}
