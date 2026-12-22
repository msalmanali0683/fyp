<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * Per-session workflow steps (which review steps each of Proposal / Phase 1 / Phase 2
 * goes through) plus the permissions to change them, to move a project's stage by hand,
 * and to step a session back one phase. Permissions are created here because production
 * runs migrations but never the seeder.
 */
return new class extends Migration
{
    private const PERMISSIONS = [
        'manage workflow',
        'change workflow stage',
        'reopen session phase',
    ];

    public function up(): void
    {
        Schema::table('proposal_sessions', function (Blueprint $table) {
            $table->json('workflow_config')->nullable()->after('notes');
        });

        app()[PermissionRegistrar::class]->forgetCachedPermissions();

        foreach (self::PERMISSIONS as $permission) {
            Permission::firstOrCreate(['name' => $permission]);
        }

        foreach (['fyp-committee-head', 'admin'] as $roleName) {
            Role::firstOrCreate(['name' => $roleName])->givePermissionTo(self::PERMISSIONS);
        }
    }

    public function down(): void
    {
        Schema::table('proposal_sessions', function (Blueprint $table) {
            $table->dropColumn('workflow_config');
        });

        app()[PermissionRegistrar::class]->forgetCachedPermissions();

        Permission::whereIn('name', self::PERMISSIONS)->delete();
    }
};
