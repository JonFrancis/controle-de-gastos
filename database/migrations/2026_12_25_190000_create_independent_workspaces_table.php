<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Config::set('mobile.primary_database', false);

        Schema::create('workspaces', function (Blueprint $table): void {
            $table->id();
            $table->string('name', 100);
            $table->timestamps();
        });

        DB::table('workspaces')->insert([
            'id' => 1,
            'name' => 'Principal',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        Schema::table('users', function (Blueprint $table): void {
            $table->foreignId('workspace_id')->nullable()->constrained()->nullOnDelete();
        });

        DB::table('users')
            ->whereIn('mobile_role', ['owner', 'participant'])
            ->update(['workspace_id' => 1]);
    }

    public function down(): void
    {
        Config::set('mobile.primary_database', false);

        Schema::table('users', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('workspace_id');
        });

        Schema::dropIfExists('workspaces');
    }
};
