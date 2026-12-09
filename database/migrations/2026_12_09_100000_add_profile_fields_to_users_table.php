<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('role', 20)->default('student')->index()->after('password'); // admin | editor | student
            $table->string('phone', 30)->nullable();
            $table->string('city', 80)->nullable();
            $table->string('class_level', 40)->nullable(); // e.g. FSc Part 2, A-Level, Gap year
            $table->json('target_universities')->nullable();
            $table->string('avatar_path')->nullable();
            $table->string('google_id')->nullable()->unique();
            $table->unsignedInteger('current_streak')->default(0);
            $table->unsignedInteger('longest_streak')->default(0);
            $table->date('last_active_on')->nullable();
            $table->boolean('is_banned')->default(false);
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['role', 'phone', 'city', 'class_level', 'target_universities', 'avatar_path', 'google_id',
                'current_streak', 'longest_streak', 'last_active_on', 'is_banned']);
        });
    }
};
