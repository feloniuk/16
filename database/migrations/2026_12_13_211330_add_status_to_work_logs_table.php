<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('work_logs', function (Blueprint $table) {
            $table->string('status', 20)->default('done');
            $table->timestamp('completed_at')->nullable();
            $table->string('source', 20)->default('web');
            $table->index('status');
        });
    }

    public function down(): void
    {
        Schema::table('work_logs', function (Blueprint $table) {
            $table->dropIndex(['status']);
            $table->dropColumn(['status', 'completed_at', 'source']);
        });
    }
};
