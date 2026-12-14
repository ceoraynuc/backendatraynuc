<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\URL;
use Tests\Concerns\BuildsContent;
use Tests\TestCase;

class AuthTest extends TestCase
{
    use BuildsContent, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->plans();
    }

    public function test_register_returns_token_and_sends_verification_email(): void
    {
        Notification::fake();
        $res = $this->postJson('/api/v1/auth/register', [
            'name' => 'Ayesha Khan', 'email' => 'ayesha@example.com', 'password' => 'secret-pass-1',
            'password_confirmation' => 'secret-pass-1', 'city' => 'Lahore', 'target_universities' => ['NUST', 'GIKI'],
        ]);
        $res->assertCreated()->assertJsonStructure(['user' => ['id', 'email', 'plan'], 'token'])
            ->assertJsonPath('user.email_verified', false)
            ->assertJsonPath('user.role', 'student')
            ->assertJsonPath('user.plan.slug', 'free');
        Notification::assertSentTo(User::query()->where('email', 'ayesha@example.com')->first(), VerifyEmail::class);
    }

    public function test_role_cannot_be_mass_assigned_on_register(): void
    {
        $this->postJson('/api/v1/auth/register', [
            'name' => 'X', 'email' => 'x@example.com', 'password' => 'secret-pass-1', 'password_confirmation' => 'secret-pass-1', 'role' => 'admin',
        ])->assertCreated();
        $this->assertSame('student', User::query()->where('email', 'x@example.com')->value('role'));
    }

    public function test_login_logout_and_me(): void
    {
        $user = $this->student(['email' => 'ali@example.com']);
        $this->postJson('/api/v1/auth/login', ['email' => 'ali@example.com', 'password' => 'wrong'])
            ->assertStatus(422)->assertJsonPath('error.code', 'validation_failed');

        $token = $this->postJson('/api/v1/auth/login', ['email' => 'ali@example.com', 'password' => 'password', 'device_name' => 'test'])
            ->assertOk()->json('token');
        $this->withToken($token)->getJson('/api/v1/auth/me')->assertOk()->assertJsonPath('user.id', $user->id);
        $this->withToken($token)->postJson('/api/v1/auth/logout')->assertOk();
        $this->assertCount(0, $user->tokens()->get());
    }

    public function test_guest_gets_json_401(): void
    {
        $this->getJson('/api/v1/auth/me')->assertStatus(401)->assertJsonPath('error.code', 'unauthenticated');
    }

    public function test_password_reset_flow(): void
    {
        Notification::fake();
        $user = $this->student(['email' => 'reset@example.com']);
        $this->postJson('/api/v1/auth/forgot-password', ['email' => 'reset@example.com'])->assertOk();
        $this->postJson('/api/v1/auth/forgot-password', ['email' => 'nobody@example.com'])->assertOk(); // no enumeration

        $token = null;
        Notification::assertSentTo($user, ResetPassword::class, function ($n) use (&$token) {
            $token = $n->token;

            return str_contains($n->toMail(User::query()->first())->actionUrl, '/reset-password?token=');
        });
        $this->postJson('/api/v1/auth/reset-password', [
            'token' => $token, 'email' => 'reset@example.com', 'password' => 'brand-new-pass', 'password_confirmation' => 'brand-new-pass',
        ])->assertOk();
        $this->postJson('/api/v1/auth/login', ['email' => 'reset@example.com', 'password' => 'brand-new-pass', 'device_name' => 't'])->assertOk();
    }

    public function test_email_verification_link(): void
    {
        $user = $this->student(['email_verified_at' => null]);
        $url = URL::temporarySignedRoute('api.v1.verification.verify', now()->addHour(), ['id' => $user->id, 'hash' => sha1($user->email)]);
        $this->get($url)->assertRedirect();
        $this->assertTrue($user->fresh()->hasVerifiedEmail());

        $bad = URL::temporarySignedRoute('api.v1.verification.verify', now()->addHour(), ['id' => $user->id, 'hash' => 'nope']);
        $this->getJson($bad)->assertForbidden();
    }

    public function test_profile_update(): void
    {
        $user = $this->student();
        $this->actingAs($user)->putJson('/api/v1/auth/me', ['city' => 'Quetta', 'class_level' => 'FSc Part 2', 'target_universities' => ['UET']])
            ->assertOk()->assertJsonPath('user.city', 'Quetta')->assertJsonPath('user.target_universities.0', 'UET');
    }

    public function test_profile_test_date_and_onboarding(): void
    {
        $user = $this->student();
        $this->actingAs($user)->getJson('/api/v1/auth/me')->assertOk()
            ->assertJsonPath('user.test_date', null)->assertJsonPath('user.onboarded_at', null);

        $this->putJson('/api/v1/auth/me', ['test_date' => '2027-07-05', 'onboarded' => true])->assertOk()
            ->assertJsonPath('user.test_date', '2027-07-05')
            ->assertJsonPath('user.onboarded_at', fn ($v) => is_string($v) && str_starts_with($v, now()->toDateString()));
        $this->getJson('/api/v1/auth/me')->assertJsonPath('user.test_date', '2027-07-05');

        $this->putJson('/api/v1/auth/me', ['city' => 'Lahore'])->assertOk()
            ->assertJsonPath('user.test_date', '2027-07-05')->assertJsonPath('user.onboarded_at', fn ($v) => $v !== null);
        $this->putJson('/api/v1/auth/me', ['test_date' => null, 'onboarded' => false])->assertOk()
            ->assertJsonPath('user.test_date', null)->assertJsonPath('user.onboarded_at', null);

        $this->putJson('/api/v1/auth/me', ['test_date' => '05/07/2027'])->assertStatus(422)
            ->assertJsonValidationErrors('test_date', 'error.details.fields');
        $this->putJson('/api/v1/auth/me', ['onboarded' => 'maybe'])->assertStatus(422);
    }
}
