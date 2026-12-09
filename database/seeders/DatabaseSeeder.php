<?php

namespace Database\Seeders;

use App\Models\Setting;
use App\Models\User;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $this->call([
            CatalogSeeder::class,
            PlanSeeder::class,
            QuestionSeeder::class,
            ContentSeeder::class,
        ]);

        // Local admin account. Credentials come from .env (see .env.example); change them before deploying.
        $admin = User::query()->firstOrNew(['email' => env('SEED_ADMIN_EMAIL', 'admin@raynuclearning.local')]);
        $admin->fill(['name' => env('SEED_ADMIN_NAME', 'Raynuc Admin')]);
        if (! $admin->exists) {
            $admin->password = env('SEED_ADMIN_PASSWORD', 'change-me-now');
        }
        $admin->role = 'admin';
        $admin->email_verified_at ??= now();
        $admin->save();

        foreach (['ai.enabled' => true, 'site.name' => 'Raynuc Learning'] as $key => $value) {
            if (Setting::get($key) === null) {
                Setting::put($key, $value);
            }
        }
    }
}
