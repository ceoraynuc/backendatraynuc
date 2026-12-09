<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('subjects', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('slug')->unique();
            $table->string('icon', 60)->nullable(); // Lucide icon name for the frontend
            $table->text('description')->nullable();
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();
        });

        Schema::create('topics', function (Blueprint $table) {
            $table->id();
            $table->foreignId('subject_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->string('slug')->unique();
            $table->text('description')->nullable();
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();
        });

        Schema::create('entry_tests', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('short_name', 60);
            $table->string('slug')->unique();
            $table->string('university');
            $table->text('description')->nullable();
            $table->unsignedInteger('duration_minutes');
            $table->unsignedInteger('total_mcqs');
            $table->decimal('marks_per_correct', 6, 2)->default(1);
            $table->decimal('negative_marking', 6, 2)->default(0); // marks deducted per wrong answer
            $table->string('official_url')->nullable();
            $table->json('source_urls')->nullable();
            $table->string('confidence', 10)->default('medium'); // high | medium | low (how sure the stored pattern is)
            $table->text('notes')->nullable();
            $table->boolean('is_active')->default(true);
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();
        });

        Schema::create('test_sections', function (Blueprint $table) {
            $table->id();
            $table->foreignId('entry_test_id')->constrained()->cascadeOnDelete();
            $table->foreignId('subject_id')->nullable()->constrained()->nullOnDelete();
            $table->string('name');
            $table->unsignedInteger('mcq_count');
            $table->unsignedInteger('duration_minutes')->nullable(); // per-section timer (optional)
            $table->decimal('marks_per_correct', 6, 2)->nullable(); // overrides test value
            $table->decimal('negative_marking', 6, 2)->nullable();
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();
        });

        Schema::create('questions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('subject_id')->constrained()->cascadeOnDelete();
            $table->foreignId('topic_id')->nullable()->constrained()->nullOnDelete();
            $table->text('stem');
            $table->json('options'); // [{"key":"A","text":"..."}]
            $table->string('correct_option', 2);
            $table->text('explanation')->nullable();
            $table->string('difficulty', 10)->default('medium')->index(); // easy | medium | hard
            $table->json('tags')->nullable();
            $table->string('image_path')->nullable();
            $table->boolean('has_latex')->default(false);
            $table->string('status', 12)->default('published')->index(); // draft | published | archived
            $table->boolean('is_sample')->default(false); // seed content flagged as sample in admin
            $table->string('source', 40)->default('original');
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->unsignedInteger('times_answered')->default(0);
            $table->unsignedInteger('times_correct')->default(0);
            $table->timestamps();
            $table->index(['subject_id', 'topic_id', 'status']);
        });

        Schema::create('entry_test_question', function (Blueprint $table) {
            $table->foreignId('entry_test_id')->constrained()->cascadeOnDelete();
            $table->foreignId('question_id')->constrained()->cascadeOnDelete();
            $table->primary(['entry_test_id', 'question_id']);
        });

        Schema::create('aggregate_formulas', function (Blueprint $table) {
            $table->id();
            $table->foreignId('entry_test_id')->nullable()->constrained()->nullOnDelete();
            $table->string('university');
            $table->string('program');
            $table->string('slug')->unique();
            $table->json('components'); // [{key,label,weight,max_marks}]
            $table->string('source_url')->nullable();
            $table->string('confidence', 10)->default('medium');
            $table->text('notes')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        foreach (['aggregate_formulas', 'entry_test_question', 'questions', 'test_sections', 'entry_tests', 'topics', 'subjects'] as $t) {
            Schema::dropIfExists($t);
        }
    }
};
