<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Antrian persetujuan: status menunggu diurutkan dari yang terlama.
        Schema::table('leave_requests', function (Blueprint $table) {
            $table->index(['status', 'created_at'], 'leave_requests_status_created_idx');
        });
    }

    public function down(): void
    {
        Schema::table('leave_requests', function (Blueprint $table) {
            $table->dropIndex('leave_requests_status_created_idx');
        });
    }
};
