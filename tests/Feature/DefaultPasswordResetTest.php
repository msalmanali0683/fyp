<?php

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class DefaultPasswordResetTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolePermissionSeeder::class);
    }

    private function user(string $role, string $password): User
    {
        $user = User::factory()->create(['status' => 'active', 'password' => Hash::make($password)]);
        $user->assignRole($role);

        return $user;
    }

    public function test_scan_finds_only_accounts_on_the_default_password(): void
    {
        $admin = $this->user('admin', 'password');
        $weak = $this->user('faculty', 'password');
        $this->user('faculty', 'Str0ng!Pass');
        Sanctum::actingAs($admin);

        $response = $this->postJson('/api/users/default-passwords/scan')->assertOk()
            ->assertJsonPath('data.done', true);

        $found = collect($response->json('data.matches'))->keyBy('id');
        $this->assertCount(2, $found);
        $this->assertTrue($found[$admin->id]['is_self']);
        $this->assertFalse($found[$weak->id]['is_self']);
    }

    public function test_reset_gives_random_passwords_and_skips_the_admin_themselves(): void
    {
        $admin = $this->user('admin', 'password');
        $weak = $this->user('faculty', 'password');
        $strong = $this->user('faculty', 'Str0ng!Pass');
        Sanctum::actingAs($admin);

        $response = $this->postJson('/api/users/default-passwords/reset', [
            'user_ids' => [$admin->id, $weak->id, $strong->id],
        ])->assertOk();

        $this->assertCount(1, $response->json('data.reset'));
        $temporary = $response->json('data.reset.0.temporary_password');
        $this->assertTrue(Hash::check($temporary, $weak->fresh()->password));
        $this->assertFalse(Hash::check('password', $weak->fresh()->password));

        // The admin keeps their session; the strong account is untouched.
        $this->assertTrue(Hash::check('password', $admin->fresh()->password));
        $this->assertTrue(Hash::check('Str0ng!Pass', $strong->fresh()->password));
        $this->assertCount(2, $response->json('data.skipped'));
    }

    public function test_only_global_admins_can_use_it(): void
    {
        Sanctum::actingAs($this->user('fyp-committee-head', 'Str0ng!Pass'));

        $this->postJson('/api/users/default-passwords/scan')->assertForbidden();
        $this->postJson('/api/users/default-passwords/reset', ['user_ids' => [1]])->assertForbidden();
    }
}
