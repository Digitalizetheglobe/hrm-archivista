<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('time_sheets')) {
            return;
        }

        $existingIndexes = collect(DB::select('SHOW INDEX FROM `time_sheets`'))
            ->pluck('Key_name')
            ->unique()
            ->all();

        Schema::table('time_sheets', function (Blueprint $table) use ($existingIndexes) {
            if (!in_array('idx_time_sheets_date', $existingIndexes, true)) {
                $table->index('date', 'idx_time_sheets_date');
            }
            if (!in_array('idx_time_sheets_employee_date', $existingIndexes, true)) {
                $table->index(['employee_id', 'date'], 'idx_time_sheets_employee_date');
            }
            if (Schema::hasColumn('time_sheets', 'client_id') && !in_array('idx_time_sheets_client_id', $existingIndexes, true)) {
                $table->index('client_id', 'idx_time_sheets_client_id');
            }
            if (Schema::hasColumn('time_sheets', 'project_id') && !in_array('idx_time_sheets_project_id', $existingIndexes, true)) {
                $table->index('project_id', 'idx_time_sheets_project_id');
            }
        });
    }

    public function down(): void
    {
        if (!Schema::hasTable('time_sheets')) {
            return;
        }

        $existingIndexes = collect(DB::select('SHOW INDEX FROM `time_sheets`'))
            ->pluck('Key_name')
            ->unique()
            ->all();

        Schema::table('time_sheets', function (Blueprint $table) use ($existingIndexes) {
            foreach ([
                'idx_time_sheets_date',
                'idx_time_sheets_employee_date',
                'idx_time_sheets_client_id',
                'idx_time_sheets_project_id',
            ] as $indexName) {
                if (in_array($indexName, $existingIndexes, true)) {
                    $table->dropIndex($indexName);
                }
            }
        });
    }
};
