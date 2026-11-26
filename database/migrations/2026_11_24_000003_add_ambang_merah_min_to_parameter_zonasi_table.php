<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        if (! Schema::hasColumn('parameter_zonasi', 'ambang_merah_min')) {
            Schema::table('parameter_zonasi', function (Blueprint $table) {
                $table->integer('ambang_merah_min')->nullable();
            });
        }

        DB::table('parameter_zonasi')
            ->whereNull('ambang_merah_min')
            ->update([
                'ambang_merah_min' => DB::raw('ambang_kuning_maks + 1'),
            ]);
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        if (Schema::hasColumn('parameter_zonasi', 'ambang_merah_min')) {
            Schema::table('parameter_zonasi', function (Blueprint $table) {
                $table->dropColumn('ambang_merah_min');
            });
        }
    }
};
