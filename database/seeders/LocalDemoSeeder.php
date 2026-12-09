<?php

namespace Database\Seeders;

use App\Models\ErrorReport;
use App\Models\Payment;
use App\Models\Plan;
use App\Models\Question;
use App\Models\Topic;
use App\Models\User;
use App\Services\AttemptService;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Storage;

/**
 * LOCAL DEMO ONLY (never run in production): one clearly labelled test student
 * with a pending demo payment, a few practice sessions and an error report, so
 * every admin screen can be exercised locally.
 *   php artisan db:seed --class=LocalDemoSeeder
 */
class LocalDemoSeeder extends Seeder
{
    public function run(): void
    {
        if (app()->environment('production')) {
            $this->command?->error('LocalDemoSeeder is for local use only.');

            return;
        }
        $u = User::query()->firstOrCreate(['email' => 'demo.student@raynuclearning.local'], [
            'name' => 'Demo Student (local test)', 'password' => 'demo-pass-123', 'city' => 'Lahore',
            'class_level' => 'FSc Part 2', 'target_universities' => ['NUST', 'GIKI'],
        ]);
        $u->forceFill(['email_verified_at' => now()])->save();

        $img = imagecreatetruecolor(600, 400);
        imagefill($img, 0, 0, imagecolorallocate($img, 255, 255, 255));
        imagestring($img, 5, 160, 190, 'DEMO RECEIPT - local test only', imagecolorallocate($img, 30, 30, 30));
        ob_start();
        imagepng($img);
        Storage::disk('local')->put('receipts/demo.png', ob_get_clean());

        Payment::query()->firstOrCreate(['reference' => 'DEMO-TEST-0001'], [
            'user_id' => $u->id, 'plan_id' => Plan::query()->where('slug', 'pro')->value('id'), 'amount' => 399,
            'method' => 'easypaisa', 'receipt_path' => 'receipts/demo.png', 'status' => 'pending',
            'notes' => 'Local demo record for testing the approval flow',
        ]);

        $svc = app(AttemptService::class);
        foreach (Topic::query()->whereHas('questions')->inRandomOrder()->limit(6)->get() as $t) {
            $a = $svc->startPractice($u, ['topic_id' => $t->id, 'count' => 5]);
            foreach ($a->answers()->with('question')->get() as $i => $ans) {
                $svc->answer($a, $ans->question_id, $i % 3 === 0 ? 'A' : $ans->question->correct_option, random_int(20, 90));
            }
            $svc->submit($a);
        }

        ErrorReport::query()->firstOrCreate(['message' => 'Demo report from the local test student'], [
            'user_id' => $u->id, 'question_id' => Question::query()->value('id'), 'reason' => 'unclear',
        ]);
    }
}
