<?php

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class ProfileUpdateTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolePermissionSeeder::class);

        $this->user = User::factory()->create([
            'email' => 'me@example.test',
            'status' => 'active',
            'password' => Hash::make('Old-Pass-123'),
        ]);
        $this->user->assignRole('student');
        Sanctum::actingAs($this->user);
    }

    public function test_name_and_phone_change_without_password(): void
    {
        $this->putJson('/api/profile', [
            'name' => 'New Name',
            'email' => 'ME@example.test',
            'phone' => '0300-1234567',
        ])->assertOk()->assertJsonPath('data.user.name', 'New Name');

        $this->assertSame('0300-1234567', $this->user->fresh()->phone);
    }

    public function test_email_change_requires_the_current_password(): void
    {
        $this->putJson('/api/profile', [
            'name' => $this->user->name,
            'email' => 'other@example.test',
        ])->assertStatus(422)->assertJsonValidationErrors(['current_password']);

        $this->putJson('/api/profile', [
            'name' => $this->user->name,
            'email' => 'other@example.test',
            'current_password' => 'wrong',
        ])->assertStatus(422)->assertJsonValidationErrors(['current_password']);

        $this->assertSame('me@example.test', $this->user->fresh()->email);

        $this->putJson('/api/profile', [
            'name' => $this->user->name,
            'email' => 'other@example.test',
            'current_password' => 'Old-Pass-123',
        ])->assertOk();

        $this->assertSame('other@example.test', $this->user->fresh()->email);
    }

    public function test_duplicate_email_is_reported_on_the_email_field(): void
    {
        User::factory()->create(['email' => 'taken@example.test']);

        $this->putJson('/api/profile', [
            'name' => $this->user->name,
            'email' => 'taken@example.test',
            'current_password' => 'Old-Pass-123',
        ])->assertStatus(422)->assertJsonValidationErrors(['email']);
    }

    public function test_password_errors_name_the_field(): void
    {
        $this->putJson('/api/profile/password', [
            'current_password' => 'Old-Pass-123',
            'password' => 'short',
            'password_confirmation' => 'short',
        ])->assertStatus(422)->assertJsonValidationErrors(['password']);
    }
}
