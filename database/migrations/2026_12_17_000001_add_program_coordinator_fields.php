<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->foreignId('program_id')->nullable()->after('department_id')->constrained('programs')->nullOnDelete();
        });

        Schema::table('loa_requests', function (Blueprint $table) {
            $table->string('program_coordinator_status', 20)->nullable()->index()->after('status');
            $table->timestamp('program_coordinator_at')->nullable()->after('program_coordinator_status');
            $table->foreignId('program_coordinator_by')->nullable()->after('program_coordinator_at')->constrained('users')->restrictOnDelete();
        });

        // Mark already-approved pre-migration DTE requests as approved at Program Coordinator stage
        $dteId = DB::table('departments')->where('code', 'DTE')->value('id');
        if ($dteId) {
            DB::table('loa_requests')
                ->where('department_id', $dteId)
                ->where('status', 'approved')
                ->whereNull('program_coordinator_status')
                ->update(['program_coordinator_status' => 'approved']);
        }
    }

    public function down(): void
    {
        Schema::table('loa_requests', function (Blueprint $table) {
            $table->dropConstrainedForeignId('program_coordinator_by');
            $table->dropIndex(['program_coordinator_status']);
            $table->dropColumn([
                'program_coordinator_status',
                'program_coordinator_at',
            ]);
        });

        Schema::table('users', function (Blueprint $table) {
            $table->dropConstrainedForeignId('program_id');
        });
    }
};
