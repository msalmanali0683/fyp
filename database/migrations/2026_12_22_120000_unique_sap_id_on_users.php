<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

/**
 * One SAP ID per account. Blank SAP IDs become NULL (many accounts, such as
 * admins, have none). If live data already holds duplicates the index is not
 * added, because that would fail the deploy; the duplicates are logged so they
 * can be merged, and application validation still stops new ones.
 */
return new class extends Migration
{
    private const INDEX = 'users_registration_no_unique';

    public function up(): void
    {
        DB::table('users')->whereRaw("TRIM(COALESCE(registration_no, '')) = ''")->update(['registration_no' => null]);
        DB::table('users')->whereNotNull('registration_no')->update(['registration_no' => DB::raw('TRIM(registration_no)')]);

        $duplicates = DB::table('users')
            ->select('registration_no', DB::raw('COUNT(*) as total'))
            ->whereNotNull('registration_no')
            ->groupBy('registration_no')
            ->havingRaw('COUNT(*) > 1')
            ->pluck('total', 'registration_no');

        if ($duplicates->isNotEmpty()) {
            Log::warning('Unique SAP ID index not added: duplicate SAP IDs exist.', [
                'duplicates' => $duplicates->all(),
            ]);

            return;
        }

        Schema::table('users', function (Blueprint $table) {
            $table->unique('registration_no', self::INDEX);
        });
    }

    public function down(): void
    {
        if (collect(Schema::getIndexes('users'))->contains(fn ($index) => $index['name'] === self::INDEX)) {
            Schema::table('users', function (Blueprint $table) {
                $table->dropUnique(self::INDEX);
            });
        }
    }
};
