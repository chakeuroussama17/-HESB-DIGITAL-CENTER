<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Companies with in_group_total = false (e.g. HESB headquarters, which has no
     * production) keep their own dashboard but are left out of every group
     * summary: group dashboard, scoreboard, comparison, tracker, group export.
     */
    public function up(): void
    {
        Schema::table('companies', function (Blueprint $table) {
            $table->boolean('in_group_total')->default(true)->after('is_active');
        });
    }

    public function down(): void
    {
        Schema::table('companies', function (Blueprint $table) {
            $table->dropColumn('in_group_total');
        });
    }
};
