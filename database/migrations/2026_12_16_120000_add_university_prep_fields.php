<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * University page data the admin manages (official logo, fields of study, admission rounds)
 * and the student's saved prep choices (university, field, subjects, round, test date).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('entry_tests', function (Blueprint $table) {
            if (! Schema::hasColumn('entry_tests', 'logo_path')) {
                $table->string('logo_path')->nullable();
            }
            if (! Schema::hasColumn('entry_tests', 'fields')) {
                $table->json('fields')->nullable(); // [{name, subjects: [subject slugs]}]
            }
            if (! Schema::hasColumn('entry_tests', 'rounds')) {
                $table->json('rounds')->nullable(); // [{name, test_date: Y-m-d|null}]
            }
        });
        Schema::table('users', function (Blueprint $table) {
            if (! Schema::hasColumn('users', 'prep')) {
                $table->json('prep')->nullable(); // {targets: [{test, field, subjects, round, test_date}], active}
            }
        });
    }

    public function down(): void
    {
        Schema::table('entry_tests', fn (Blueprint $table) => $table->dropColumn(['logo_path', 'fields', 'rounds']));
        Schema::table('users', fn (Blueprint $table) => $table->dropColumn('prep'));
    }
};
