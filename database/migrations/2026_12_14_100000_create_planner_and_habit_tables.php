<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->date('test_date')->nullable();      // the student's target entry-test date
            $table->timestamp('onboarded_at')->nullable();
        });

        // Day planner. Dates are the student's local dates (Y-m-d), times are "HH:MM".
        Schema::create('planner_blocks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('title', 120);
            $table->string('type', 20); // study | practice | test | revision | break | class | prayer | other
            $table->date('start_date');
            $table->string('start_time', 5);
            $table->string('end_time', 5);
            $table->foreignId('subject_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('topic_id')->nullable()->constrained()->nullOnDelete();
            $table->text('description')->nullable();
            $table->string('color', 20)->nullable();
            $table->string('repeat', 10)->default('none'); // none | daily | weekdays | custom
            $table->json('repeat_days')->nullable();       // 0..6, 0 = Sunday
            $table->date('repeat_until')->nullable();
            $table->unsignedSmallInteger('reminder_minutes')->nullable();
            $table->json('skip_dates')->nullable();
            $table->timestamps();
            $table->index(['user_id', 'start_date']);
        });

        Schema::create('planner_block_statuses', function (Blueprint $table) {
            $table->id();
            $table->foreignId('block_id')->constrained('planner_blocks')->cascadeOnDelete();
            $table->date('date');
            $table->string('status', 10); // planned | done | skipped
            $table->timestamps();
            $table->unique(['block_id', 'date']);
        });

        Schema::create('habits', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('name', 80);
            $table->string('icon', 30)->nullable();
            $table->string('color', 20)->nullable();
            $table->string('frequency', 10)->default('daily'); // daily | days | weekly
            $table->json('days')->nullable();
            $table->unsignedTinyInteger('times_per_week')->nullable();
            $table->unsignedInteger('target_count')->default(1);
            $table->string('unit', 30)->nullable();
            $table->string('time_of_day', 5)->nullable();
            $table->string('status', 10)->default('active')->index(); // active | paused | archived
            $table->timestamps();
        });

        Schema::create('habit_checkins', function (Blueprint $table) {
            $table->id();
            $table->foreignId('habit_id')->constrained()->cascadeOnDelete();
            $table->date('date');
            $table->unsignedInteger('count')->default(0);
            $table->timestamps();
            $table->unique(['habit_id', 'date']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('habit_checkins');
        Schema::dropIfExists('habits');
        Schema::dropIfExists('planner_block_statuses');
        Schema::dropIfExists('planner_blocks');
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['test_date', 'onboarded_at']);
        });
    }
};
