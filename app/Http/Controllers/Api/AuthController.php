<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Library\AccountEraser;
use App\Models\Collection;
use App\Models\Invite;
use App\Models\User;
use App\Support\Base64Key;
use App\Support\KeyRules;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Sign-up, sign-in and recovery without the server ever seeing a password.
 *
 * The browser turns the password into a key-encryption key with Argon2id,
 * then derives a login key from it. The server stores a hash of the login
 * key, exactly like a password hash, and hands back the wrapped master key.
 */
class AuthController extends Controller
{
    /** Salt and KDF cost for an e-mail. Unknown e-mails get a stable fake, so nobody can probe for accounts. */
    public function params(Request $request): JsonResponse
    {
        $email = $this->email($request);
        $user = User::query()->where('email', $email)->first();

        return response()->json($user
            ? ['kek_salt' => $user->kek_salt, 'ops_limit' => $user->ops_limit, 'mem_limit' => $user->mem_limit]
            : ['kek_salt' => base64_encode($this->fake($email, 'salt', 16)), 'ops_limit' => config('hideroll.kdf.ops'), 'mem_limit' => config('hideroll.kdf.mem')]);
    }

    public function signup(Request $request): JsonResponse
    {
        $first = User::query()->doesntExist();
        $invite = Invite::findUsable($request->input('invite'));

        if (! $first && config('hideroll.registration') !== 'open' && ! ($invite && config('hideroll.registration') === 'invite')) {
            abort(403, $request->filled('invite') ? __('This invite link is not valid any more.') : __('Sign-up is closed on this server.'));
        }

        if ($invite && ! $invite->allows((string) $request->input('email'))) {
            throw ValidationException::withMessages(['email' => __('This invite is for another e-mail address.')]);
        }

        $data = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'email' => ['required', 'email', 'max:255', 'unique:users,email'],
            'login_key' => KeyRules::secret(),
            'recovery_auth' => KeyRules::secret(),
            'uploads_collection' => ['required', 'array'],
            'uploads_collection.encrypted_key' => ['required', Base64Key::bytes(48)],
            'uploads_collection.key_nonce' => ['required', Base64Key::bytes(24)],
            'uploads_collection.encrypted_name' => ['required', Base64Key::upTo(600)],
            'uploads_collection.name_nonce' => ['required', Base64Key::bytes(24)],
        ] + KeyRules::account());

        $user = DB::transaction(function () use ($data, $first, $invite) {
            $user = new User(collect($data)->only(['name', ...User::KEY_ATTRIBUTES])->all());
            $user->email = Str::lower($data['email']);
            $user->login_key_hash = Hash::make($data['login_key']);
            $user->recovery_auth_hash = Hash::make($data['recovery_auth']);
            $user->is_admin = $first;
            $user->storage_limit = $invite?->storage_limit ?? $this->defaultLimit($first);
            $user->save();

            $invite?->forceFill(['used_by' => $user->id, 'used_at' => now()])->save();

            $user->collections()->create(['type' => Collection::UPLOADS] + $data['uploads_collection']);

            return $user;
        });

        Auth::login($user, $request->boolean('remember'));
        $request->session()->regenerate();

        return response()->json(['user' => $this->profile($user)], 201);
    }

    public function login(Request $request): JsonResponse
    {
        $email = $this->email($request);
        $request->validate(['login_key' => KeyRules::secret(), 'remember' => ['boolean']]);
        $throttle = 'login:'.$email.'|'.$request->ip();

        if (RateLimiter::tooManyAttempts($throttle, 5)) {
            throw ValidationException::withMessages(['email' => __('Too many attempts. Try again in :seconds seconds.', ['seconds' => RateLimiter::availableIn($throttle)])]);
        }

        $user = User::query()->where('email', $email)->first();

        if (! $user || ! Hash::check($request->input('login_key'), $user->login_key_hash)) {
            RateLimiter::hit($throttle);

            throw ValidationException::withMessages(['email' => __('Wrong e-mail or password.')]);
        }

        if ($user->isDisabled()) {
            throw ValidationException::withMessages(['email' => __('This account is disabled.')]);
        }

        RateLimiter::clear($throttle);
        Auth::login($user, $request->boolean('remember'));
        $request->session()->regenerate();

        return response()->json(['user' => $this->profile($user), 'keys' => $user->keyAttributes()]);
    }

    public function logout(Request $request): JsonResponse
    {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return response()->json(['ok' => true]);
    }

    /** The current user's keys, to unlock again after a reload. */
    public function keys(Request $request): JsonResponse
    {
        return response()->json(['user' => $this->profile($request->user()), 'keys' => $request->user()->keyAttributes()]);
    }

    /** The master key wrapped with the recovery key (useless without the 24 words). */
    public function recoveryParams(Request $request): JsonResponse
    {
        $email = $this->email($request);
        $user = User::query()->where('email', $email)->first();

        return response()->json($user
            ? ['master_key_with_recovery' => $user->master_key_with_recovery, 'master_key_with_recovery_nonce' => $user->master_key_with_recovery_nonce]
            : ['master_key_with_recovery' => base64_encode($this->fake($email, 'mkr', 48)), 'master_key_with_recovery_nonce' => base64_encode($this->fake($email, 'mkrn', 24))]);
    }

    /** A new password, proven by the recovery phrase. */
    public function recover(Request $request): JsonResponse
    {
        $email = $this->email($request);
        $data = $request->validate(['recovery_auth' => KeyRules::secret(), 'login_key' => KeyRules::secret()] + KeyRules::password());
        $throttle = 'recover:'.$email.'|'.$request->ip();

        if (RateLimiter::tooManyAttempts($throttle, 5)) {
            throw ValidationException::withMessages(['recovery' => __('Too many attempts. Try again in :seconds seconds.', ['seconds' => RateLimiter::availableIn($throttle)])]);
        }

        $user = User::query()->where('email', $email)->first();

        if (! $user || ! Hash::check($data['recovery_auth'], $user->recovery_auth_hash)) {
            RateLimiter::hit($throttle);

            throw ValidationException::withMessages(['recovery' => __('That recovery phrase does not match this account.')]);
        }

        $this->setPassword($user, $data);
        DB::table('sessions')->where('user_id', $user->id)->delete();

        Auth::login($user);
        $request->session()->regenerate();

        return response()->json(['user' => $this->profile($user), 'keys' => $user->keyAttributes()]);
    }

    /** Change the password: same master key, wrapped by a new KEK. */
    public function changePassword(Request $request): JsonResponse
    {
        $user = $request->user();
        $data = $request->validate(['current_login_key' => KeyRules::secret(), 'login_key' => KeyRules::secret()] + KeyRules::password());

        if (! Hash::check($data['current_login_key'], $user->login_key_hash)) {
            throw ValidationException::withMessages(['current_password' => __('The current password is wrong.')]);
        }

        $this->setPassword($user, $data);

        // Other browsers must sign in again with the new password.
        DB::table('sessions')->where('user_id', $user->id)->where('id', '!=', $request->session()->getId())->delete();

        return response()->json(['keys' => $user->keyAttributes()]);
    }

    /** Delete the account and every file in it. Proven with the password (as a login key). */
    public function deleteAccount(Request $request, AccountEraser $eraser): JsonResponse
    {
        $user = $request->user();
        $request->validate(['login_key' => KeyRules::secret()]);

        if (! Hash::check($request->input('login_key'), $user->login_key_hash)) {
            throw ValidationException::withMessages(['password' => __('Wrong password.')]);
        }

        if ($user->is_admin && User::query()->where('is_admin', true)->count() === 1 && User::query()->count() > 1) {
            throw ValidationException::withMessages(['password' => __('You are the only admin. Make someone else an admin first.')]);
        }

        Auth::logout();
        $eraser->erase($user);
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return response()->json(['ok' => true]);
    }

    protected function setPassword(User $user, array $data): void
    {
        $user->forceFill([
            'kek_salt' => $data['kek_salt'],
            'ops_limit' => $data['ops_limit'],
            'mem_limit' => $data['mem_limit'],
            'encrypted_master_key' => $data['encrypted_master_key'],
            'master_key_nonce' => $data['master_key_nonce'],
            'login_key_hash' => Hash::make($data['login_key']),
            'remember_token' => Str::random(60),
        ])->save();
    }

    public static function profileOf(User $user): array
    {
        return [
            'id' => $user->id,
            'name' => $user->name,
            'email' => $user->email,
            'is_admin' => $user->is_admin,
            'storage_limit' => $user->storage_limit,
        ];
    }

    protected function profile(User $user): array
    {
        return self::profileOf($user);
    }

    protected function email(Request $request): string
    {
        $request->validate(['email' => ['required', 'email', 'max:255']]);

        return Str::lower(trim($request->input('email')));
    }

    protected function fake(string $email, string $purpose, int $bytes): string
    {
        return substr(hash_hmac('sha512', $purpose.'|'.$email, (string) config('app.key'), true), 0, $bytes);
    }

    protected function defaultLimit(bool $admin): ?int
    {
        $gb = config('hideroll.default_storage_gb');

        return $admin || $gb === null || $gb === '' ? null : (int) round((float) $gb * 1024 ** 3);
    }
}
