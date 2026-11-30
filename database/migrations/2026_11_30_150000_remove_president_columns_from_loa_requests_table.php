<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('loa_requests', function (Blueprint $table) {
            $table->dropConstrainedForeignId('president_by');
            $table->dropIndex(['president_status']);
            $table->dropColumn(['president_status', 'president_at']);
        });
    }

    public function down(): void
    {
        Schema::table('loa_requests', function (Blueprint $table) {
            $table->string('president_status', 20)->nullable()->index()->after('submitted_at');
            $table->timestamp('president_at')->nullable()->after('president_status');
            $table->foreignId('president_by')->nullable()->after('president_at')
                ->constrained('users')->nullOnDelete();
        });
    }
};
