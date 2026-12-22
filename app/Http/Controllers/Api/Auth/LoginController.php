<?php

namespace App\Http\Controllers\Api\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\LoginRequest;
use App\Http\Resources\UserResource;
use App\Services\ActivityLogService;
use App\Traits\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;

class LoginController extends Controller
{
    use ApiResponse;

    /** Failed attempts allowed per email + IP before a lockout. */
    private const MAX_ATTEMPTS = 5;

    /** Lockout length in seconds once the limit is hit. */
    private const DECAY_SECONDS = 60;

    public function store(LoginRequest $request): JsonResponse
    {
        $throttleKey = 'login:'.Str::lower((string) $request->input('email')).'|'.$request->ip();

        if (RateLimiter::tooManyAttempts($throttleKey, self::MAX_ATTEMPTS)) {
            $seconds = RateLimiter::availableIn($throttleKey);

            return $this->error("Too many login attempts. Please try again in {$seconds} seconds.", 429);
        }

        if (! Auth::attempt($request->only('email', 'password'), $request->boolean('remember'))) {
            RateLimiter::hit($throttleKey, self::DECAY_SECONDS);

            return $this->error('Invalid email or password.', 401);
        }

        RateLimiter::clear($throttleKey);

        $user = $request->user();

        if ($user->status !== 'active') {
            Auth::logout();

            return $this->error('Your account is inactive.', 403);
        }

        if ($request->hasSession()) {
            $request->session()->regenerate();
        }

        ActivityLogService::log('login', 'auth', 'User logged in', $user->id);

        return $this->success([
            'user' => new UserResource($user->load([
                'roles',
                'permissions',
                'programRelation.department',
                'departmentRelation',
                'programMemberships.program.department',
            ])),
            'accessible_programs' => \App\Http\Resources\ProgramResource::collection(
                app(\App\Services\ProgramScopeService::class)->accessiblePrograms($user)
            ),
            'is_global_admin' => app(\App\Services\ProgramScopeService::class)->isGlobalAdmin($user),
        ], 'Login successful.');
    }

    public function destroy(Request $request): JsonResponse
    {
        ActivityLogService::log('logout', 'auth', 'User logged out');

        Auth::guard('web')->logout();

        if ($request->hasSession()) {
            $request->session()->invalidate();
            $request->session()->regenerateToken();
        }

        return $this->success(null, 'Logged out successfully.');
    }
}
