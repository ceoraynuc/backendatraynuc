<?php

use App\Models\User;
use Database\Seeders\CatalogSeeder;
use Database\Seeders\ContentSeeder;
use Database\Seeders\PlanSeeder;
use Database\Seeders\QuestionSeeder;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;

/**
 * Hosts like Wasmer Edge run only `php artisan migrate --force` on deploy (no `--seed`).
 * On a fresh production database this loads the platform content (entry tests, plans,
 * the question bank, library and FAQs) once, so the API is usable straight away.
 * It creates an admin only when SEED_ADMIN_EMAIL and SEED_ADMIN_PASSWORD are set as secrets
 * (never with a default password).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! app()->environment('production') || DB::table('plans')->exists()) {
            return;
        }
        foreach ([CatalogSeeder::class, PlanSeeder::class, QuestionSeeder::class, ContentSeeder::class] as $seeder) {
            Artisan::call('db:seed', ['--class' => $seeder, '--force' => true]);
        }

        $email = env('SEED_ADMIN_EMAIL');
        $password = env('SEED_ADMIN_PASSWORD');
        if ($email && $password && $password !== 'change-me-now' && strlen($password) >= 10) {
            $admin = User::query()->firstOrNew(['email' => $email]);
            $admin->name = env('SEED_ADMIN_NAME', 'Raynuc Admin');
            $admin->password = $password;
            $admin->role = 'admin';
            $admin->email_verified_at ??= now();
            $admin->save();
        }
    }

    public function down(): void
    {
        // Content stays; nothing to undo.
    }
};
