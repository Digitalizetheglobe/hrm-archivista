<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('carry_forward_balances') && !Schema::hasColumn('carry_forward_balances', 'used_days_adjustment')) {
            Schema::table('carry_forward_balances', function (Blueprint $table) {
                $table->decimal('used_days_adjustment', 5, 2)->default(0.00)->after('used_days');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('carry_forward_balances') && Schema::hasColumn('carry_forward_balances', 'used_days_adjustment')) {
            Schema::table('carry_forward_balances', function (Blueprint $table) {
                $table->dropColumn('used_days_adjustment');
            });
        }
    }
};
