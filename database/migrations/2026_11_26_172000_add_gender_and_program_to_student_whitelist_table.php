<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('student_whitelist', function (Blueprint $table) {
            $table->string('middle_name', 100)->nullable()->change();
            $table->string('gender', 20)->nullable()->after('last_name');
            $table->string('program', 100)->nullable()->after('gender');
        });
    }

    public function down(): void
    {
        Schema::table('student_whitelist', function (Blueprint $table) {
            $table->dropColumn(['gender', 'program']);
        });
    }
};
