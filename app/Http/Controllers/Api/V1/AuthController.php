<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Support\Present;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Auth\Events\Registered;
use Illuminate\Auth\Events\Verified;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password as PasswordRule;
use Illuminate\Validation\ValidationException;

/**
 * Supports both Sanctum modes:
 *  - SPA cookie: GET /sanctum/csrf-cookie, then POST /api/v1/auth/login (session is started, no token needed)
 *  - Bearer token: POST /api/v1/auth/login with "device_name" -> returns a token for mobile / server use
 */
class AuthController extends Controller
{
    public function register(Request $request): JsonResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'email', 'max:190', 'unique:users,email'],
            'password' => ['required', 'confirmed', PasswordRule::min(8)],
            'city' => ['nullable', 'string', 'max:80'],
            'class_level' => ['nullable', 'string', 'max:40'],
            'target_universities' => ['nullable', 'array', 'max:10'],
            'target_universities.*' => ['string', 'max:60'],
            'device_name' => ['nullable', 'string', 'max:100'],
        ]);
        $user = User::query()->create(collect($data)->except('device_name')->all());
        event(new Registered($user)); // sends the verification email

        return $this->loggedIn($request, $user, 201);
    }

    public function login(Request $request): JsonResponse
    {
        $data = $request->validate([
            'email' => ['required', 'email'],
            'password' => ['required', 'string'],
            'device_name' => ['nullable', 'string', 'max:100'],
            'remember' => ['nullable', 'boolean'],
        ]);
        $user = User::query()->where('email', $data['email'])->first();
        if (! $user || ! Hash::check($data['password'], $user->password)) {
            throw ValidationException::withMessages(['email' => 'These credentials do not match our records.']);
        }
        if ($user->is_banned) {
            throw ValidationException::withMessages(['email' => 'This account has been suspended.']);
        }

        return $this->loggedIn($request, $user);
    }

    private function loggedIn(Request $request, User $user, int $status = 200): JsonResponse
    {
        $payload = ['user' => Present::user($user)];
        if ($request->filled('device_name') || ! $request->hasSession()) {
            $payload['token'] = $user->createToken($request->input('device_name', 'api'))->plainTextToken;
            $payload['token_type'] = 'Bearer';
        } else {
            Auth::guard('web')->login($user, (bool) $request->boolean('remember'));
            $request->session()->regenerate();
        }

        return response()->json($payload, $status);
    }

    public function logout(Request $request): JsonResponse
    {
        $user = $request->user();
        $token = $user?->currentAccessToken();
        if ($token && method_exists($token, 'delete')) {
            $token->delete();
        }
        if ($request->hasSession()) {
            Auth::guard('web')->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();
        }

        return response()->json(['message' => 'Logged out.']);
    }

    public function me(Request $request): JsonResponse
    {
        return response()->json(['user' => Present::user($request->user())]);
    }

    public function updateProfile(Request $request): JsonResponse
    {
        $data = $request->validate([
            'name' => ['sometimes', 'string', 'max:120'],
            'phone' => ['nullable', 'string', 'max:30'],
            'city' => ['nullable', 'string', 'max:80'],
            'class_level' => ['nullable', 'string', 'max:40'],
            'target_universities' => ['nullable', 'array', 'max:10'],
            'target_universities.*' => ['string', 'max:60'],
            'avatar' => ['nullable', 'image', 'max:2048'],
            'test_date' => ['nullable', 'date_format:Y-m-d'],
            'onboarded' => ['sometimes', 'boolean'],
            'prep' => ['nullable', 'array'],
            'prep.active' => ['sometimes', 'integer', 'min:0'],
            'prep.targets' => ['required_with:prep', 'array', 'max:5'],
            'prep.targets.*.test' => ['required', 'string', 'max:80'],
            'prep.targets.*.field' => ['nullable', 'string', 'max:80'],
            'prep.targets.*.subjects' => ['nullable', 'array', 'max:12'],
            'prep.targets.*.subjects.*' => ['string', 'max:60'],
            'prep.targets.*.round' => ['nullable', 'string', 'max:60'],
            'prep.targets.*.test_date' => ['nullable', 'date_format:Y-m-d'],
        ]);
        $user = $request->user();
        if (array_key_exists('prep', $data) && is_array($data['prep'])) {
            // Keep only the known keys so the column can't grow arbitrary data.
            $data['prep'] = [
                'active' => (int) ($data['prep']['active'] ?? 0),
                'targets' => array_map(fn ($t) => [
                    'test' => $t['test'],
                    'field' => $t['field'] ?? null,
                    'subjects' => array_values($t['subjects'] ?? []),
                    'round' => $t['round'] ?? null,
                    'test_date' => $t['test_date'] ?? null,
                ], array_values($data['prep']['targets'] ?? [])),
            ];
        }
        if (array_key_exists('onboarded', $data)) {
            $user->onboarded_at = $request->boolean('onboarded') ? now() : null; // false resets onboarding
            unset($data['onboarded']);
        }
        if ($request->hasFile('avatar')) {
            $data['avatar_path'] = $request->file('avatar')->store('avatars', 'public');
        }
        unset($data['avatar']);
        $user->fill($data)->save();

        return response()->json(['user' => Present::user($user->fresh())]);
    }

    public function changePassword(Request $request): JsonResponse
    {
        $data = $request->validate([
            'current_password' => ['required', 'current_password'],
            'password' => ['required', 'confirmed', PasswordRule::min(8)],
        ]);
        $request->user()->forceFill(['password' => $data['password']])->save();

        return response()->json(['message' => 'Password updated.']);
    }

    public function forgotPassword(Request $request): JsonResponse
    {
        $request->validate(['email' => ['required', 'email']]);
        Password::sendResetLink($request->only('email'));

        // Same reply whether or not the account exists (no account enumeration).
        return response()->json(['message' => 'If that email is registered, a reset link has been sent.']);
    }

    public function resetPassword(Request $request): JsonResponse
    {
        $request->validate([
            'token' => ['required'],
            'email' => ['required', 'email'],
            'password' => ['required', 'confirmed', PasswordRule::min(8)],
        ]);
        $status = Password::reset($request->only('email', 'password', 'password_confirmation', 'token'), function (User $user, string $password) {
            $user->forceFill(['password' => $password, 'remember_token' => Str::random(60)])->save();
            $user->tokens()->delete();
            event(new PasswordReset($user));
        });
        if ($status !== Password::PASSWORD_RESET) {
            throw ValidationException::withMessages(['email' => __($status)]);
        }

        return response()->json(['message' => __($status)]);
    }

    /** Signed link from the verification email. Redirects to the frontend. */
    public function verifyEmail(Request $request, int $id, string $hash): RedirectResponse|JsonResponse
    {
        $user = User::query()->findOrFail($id);
        if (! hash_equals(sha1($user->getEmailForVerification()), $hash)) {
            abort(403, 'Invalid verification link.');
        }
        if (! $user->hasVerifiedEmail()) {
            $user->markEmailAsVerified();
            event(new Verified($user));
        }
        if ($request->expectsJson()) {
            return response()->json(['message' => 'Email verified.']);
        }

        return redirect()->away(rtrim(config('raynuc.frontend_url'), '/').'/dashboard?verified=1');
    }

    public function resendVerification(Request $request): JsonResponse
    {
        $user = $request->user();
        if ($user->hasVerifiedEmail()) {
            return response()->json(['message' => 'Email already verified.']);
        }
        $user->sendEmailVerificationNotification();

        return response()->json(['message' => 'Verification link sent.']);
    }
}
