<?php

namespace App\Services;

use App\Models\User;
use App\Support\TemporaryPassword;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

/**
 * Finds accounts still using a well-known default password (the old faculty
 * import gave everyone "password") and gives them a random one.
 *
 * Checking a bcrypt hash is deliberately slow, so scanning is done in short,
 * time-boxed batches the admin page steps through with a cursor.
 */
class DefaultPasswordService
{
    public const DEFAULT_PASSWORDS = ['password'];

    /** Seconds of hash checking per scan request (stays well under PHP limits). */
    private const SCAN_BUDGET_SECONDS = 8;

    public function scan(int $afterId, User $actor): array
    {
        $started = microtime(true);
        $matches = [];
        $lastId = $afterId;
        $done = true;

        $users = User::query()
            ->where('id', '>', $afterId)
            ->orderBy('id')
            ->select(['id', 'name', 'email', 'registration_no', 'password'])
            ->with('roles:id,name')
            ->cursor();

        foreach ($users as $user) {
            if (microtime(true) - $started > self::SCAN_BUDGET_SECONDS) {
                $done = false;
                break;
            }

            $lastId = $user->id;

            if ($this->usesDefault($user)) {
                $matches[] = [
                    'id' => $user->id,
                    'name' => $user->name,
                    'email' => $user->email,
                    'sap_id' => $user->registration_no,
                    'roles' => $user->roles->pluck('name')->values(),
                    'is_self' => $user->id === $actor->id,
                ];
            }
        }

        return [
            'matches' => $matches,
            'next_after_id' => $lastId,
            'done' => $done,
            'total_users' => User::count(),
            'scanned_up_to' => User::where('id', '<=', $lastId)->count(),
        ];
    }

    /**
     * Reset the given accounts, skipping the signed-in admin (they would be
     * locked out mid-session) and any account that no longer uses a default.
     *
     * @param  array<int>  $userIds
     */
    public function reset(array $userIds, User $actor): array
    {
        $reset = [];
        $skipped = [];

        User::query()->whereIn('id', $userIds)->orderBy('id')->get()
            ->each(function (User $user) use ($actor, &$reset, &$skipped) {
                if ($user->id === $actor->id) {
                    $skipped[] = ['id' => $user->id, 'email' => $user->email, 'reason' => 'This is your own account; change it from your profile.'];

                    return;
                }

                if (! $this->usesDefault($user)) {
                    $skipped[] = ['id' => $user->id, 'email' => $user->email, 'reason' => 'No longer uses the default password.'];

                    return;
                }

                $password = TemporaryPassword::generate();

                DB::transaction(function () use ($user, $password) {
                    $user->forceFill([
                        'password' => Hash::make($password),
                        'remember_token' => null,
                    ])->save();

                    // Sign the account out everywhere.
                    $user->tokens()->delete();
                    if (config('session.driver') === 'database') {
                        DB::table(config('session.table', 'sessions'))->where('user_id', $user->id)->delete();
                    }
                });

                $reset[] = [
                    'name' => $user->name,
                    'email' => $user->email,
                    'sap_id' => $user->registration_no,
                    'temporary_password' => $password,
                ];
            });

        if ($reset !== []) {
            ActivityLogService::log(
                'update',
                'users',
                'Reset default passwords for '.count($reset).' account(s)'
            );
        }

        return ['reset' => $reset, 'skipped' => $skipped];
    }

    private function usesDefault(User $user): bool
    {
        foreach (self::DEFAULT_PASSWORDS as $default) {
            if ($user->password && Hash::check($default, $user->password)) {
                return true;
            }
        }

        return false;
    }
}
