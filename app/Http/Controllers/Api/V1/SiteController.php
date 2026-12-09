<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\AggregateFormula;
use App\Models\Announcement;
use App\Models\ContactMessage;
use App\Models\Faq;
use App\Models\Setting;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class SiteController extends Controller
{
    public function faqs(): JsonResponse
    {
        $faqs = Faq::query()->where('is_published', true)->orderBy('category')->orderBy('sort_order')->get(['id', 'question', 'answer', 'category']);

        return response()->json(['data' => $faqs]);
    }

    public function announcements(): JsonResponse
    {
        return response()->json(['data' => Announcement::query()->visible()->latest()->get(['id', 'title', 'body', 'level', 'link_url', 'starts_at', 'ends_at'])]);
    }

    /** Public site settings for the frontend (contact email, social links...). */
    public function settings(): JsonResponse
    {
        return response()->json(['data' => [
            'site_name' => Setting::get('site.name', 'Raynuc Learning'),
            'contact_email' => Setting::get('site.contact_email'),
            'whatsapp' => Setting::get('site.whatsapp'),
            'socials' => Setting::get('site.socials', []),
            'ai_enabled' => (bool) Setting::get('ai.enabled', true),
        ]]);
    }

    public function contact(Request $request): JsonResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'email', 'max:190'],
            'subject' => ['nullable', 'string', 'max:190'],
            'message' => ['required', 'string', 'max:5000'],
        ]);
        ContactMessage::query()->create($data);

        return response()->json(['message' => 'Thanks, we will get back to you soon.'], 201);
    }

    public function formulas(): JsonResponse
    {
        $rows = AggregateFormula::query()->where('is_active', true)->with('entryTest')->orderBy('university')->get();

        return response()->json(['data' => $rows->map(fn ($f) => [
            'slug' => $f->slug, 'university' => $f->university, 'program' => $f->program,
            'entry_test' => $f->entryTest ? ['short_name' => $f->entryTest->short_name, 'slug' => $f->entryTest->slug] : null,
            'components' => $f->components, 'source_url' => $f->source_url, 'confidence' => $f->confidence, 'notes' => $f->notes,
        ])]);
    }

    /**
     * Aggregate = sum(weight_i * obtained_i / total_i).
     * Body: {"formula":"nust-...", "values":{"net":{"obtained":150,"total":200},"hssc":{"obtained":950,"total":1100},...}}
     */
    public function calculate(Request $request): JsonResponse
    {
        $data = $request->validate([
            'formula' => ['required', 'string', 'exists:aggregate_formulas,slug'],
            'values' => ['required', 'array'],
            'values.*.obtained' => ['required', 'numeric', 'min:0'],
            'values.*.total' => ['required', 'numeric', 'gt:0'],
        ]);
        $f = AggregateFormula::query()->where('slug', $data['formula'])->firstOrFail();
        $total = 0.0;
        $breakdown = [];
        foreach ($f->components as $c) {
            $v = $data['values'][$c['key']] ?? null;
            if (! $v) {
                throw ValidationException::withMessages(["values.{$c['key']}" => "Enter your {$c['label']}."]);
            }
            if ($v['obtained'] > $v['total']) {
                throw ValidationException::withMessages(["values.{$c['key']}.obtained" => 'Obtained marks cannot exceed total marks.']);
            }
            $part = $c['weight'] * $v['obtained'] / $v['total'];
            $total += $part;
            $breakdown[] = ['key' => $c['key'], 'label' => $c['label'], 'weight' => $c['weight'], 'contribution' => round($part, 3)];
        }

        return response()->json(['data' => ['aggregate' => round($total, 3), 'breakdown' => $breakdown, 'formula' => $f->slug]]);
    }
}
