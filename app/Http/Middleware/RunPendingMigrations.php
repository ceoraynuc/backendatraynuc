<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Database\Migrations\Migrator;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

/**
 * Hosts such as Wasmer Edge build and start the app without running
 * `php artisan migrate`. This runs any pending migrations (which also load
 * the production content and admin login on a fresh database) on the first
 * request after a deploy, so a redeploy is all a database needs.
 *
 * Runs before sessions, cache and throttling, because those use database
 * tables that may not exist yet. Turn off with AUTO_MIGRATE=false.
 */
class RunPendingMigrations
{
    public function __construct(private Migrator $migrator) {}

    public function handle(Request $request, Closure $next): Response
    {
        if (config('raynuc.auto_migrate')) {
            $this->migrateIfNeeded();
        }

        return $next($request);
    }

    private function migrateIfNeeded(): void
    {
        $marker = storage_path('framework/cache/migrated-'.$this->fingerprint());
        if (is_file($marker)) {
            return;
        }

        try {
            if (! $this->hasPending()) {
                @touch($marker);

                return;
            }

            $this->withLock(function () use ($marker) {
                // Another request may have finished while we waited for the lock.
                if (! $this->hasPending()) {
                    return;
                }
                @set_time_limit(300);
                Artisan::call('migrate', ['--force' => true]);
                Log::info('Auto-migrate ran pending migrations.', ['output' => trim(Artisan::output())]);
            });

            if (! $this->hasPending()) {
                @touch($marker);
            }
        } catch (Throwable $e) {
            // Keep serving: /api/v1/health reports needs_setup until this succeeds.
            Log::error('Auto-migrate failed: '.$e->getMessage());
        }
    }

    private function migrationFiles(): array
    {
        return array_keys($this->migrator->getMigrationFiles([database_path('migrations')]));
    }

    private function fingerprint(): string
    {
        return substr(sha1(implode('|', $this->migrationFiles())), 0, 12);
    }

    private function hasPending(): bool
    {
        $repository = $this->migrator->getRepository();
        if (! $repository->repositoryExists()) {
            return true;
        }

        return array_diff($this->migrationFiles(), $repository->getRan()) !== [];
    }

    /** One migration at a time, even when several requests arrive at once. */
    private function withLock(Closure $callback): void
    {
        $connection = DB::connection();
        $driver = $connection->getDriverName();

        if (in_array($driver, ['mysql', 'mariadb'], true)) {
            $got = (int) $connection->selectOne("SELECT GET_LOCK('raynuc_migrate', 120) AS l")->l;
            if ($got !== 1) {
                return;
            }
            try {
                $callback();
            } finally {
                $connection->select("SELECT RELEASE_LOCK('raynuc_migrate')");
            }

            return;
        }

        if ($driver === 'pgsql') {
            $connection->select('SELECT pg_advisory_lock(727001)');
            try {
                $callback();
            } finally {
                $connection->select('SELECT pg_advisory_unlock(727001)');
            }

            return;
        }

        $callback();
    }
}
