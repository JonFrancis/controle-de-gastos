<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->string('username', 50)->nullable()->unique();
            $table->string('mobile_role', 24)->default('disabled')->index();
            $table->foreignId('participant_id')->nullable()->constrained('participants')->nullOnDelete();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->dropForeign(['participant_id']);
            $table->dropUnique(['username']);
            $table->dropIndex(['mobile_role']);
            $table->dropColumn(['username', 'mobile_role', 'participant_id']);
        });
    }
};
