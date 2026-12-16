<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\AuthenticatorEntry;
use App\Support\Base64Key;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * 2FA codes, synced between devices. The server stores one wrapped key per
 * user and an encrypted blob per code: it never sees a secret or an issuer.
 */
class AuthenticatorController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $request->validate(['since' => ['nullable', 'integer', 'min:0']]);
        $user = $request->user();
        $since = Carbon::createFromTimestampMs((int) $request->input('since', 0));
        $key = DB::table('authenticator_keys')->where('user_id', $user->id)->first(['encrypted_key', 'key_nonce']);

        $entries = AuthenticatorEntry::query()
            ->where('user_id', $user->id)
            ->where('updated_at', '>=', $since)
            ->orderBy('id')
            ->get();

        return response()->json([
            'key' => $key ? (array) $key : null,
            'entries' => $entries->map->toApi()->values(),
            'cursor' => $entries->max(fn ($e) => $e->updated_at->getTimestampMs()) ?? (int) $request->input('since', 0),
        ]);
    }

    /** Create the user's authenticator key, once. */
    public function storeKey(Request $request): JsonResponse
    {
        $data = $request->validate([
            'encrypted_key' => ['required', Base64Key::bytes(48)],
            'key_nonce' => ['required', Base64Key::bytes(24)],
        ]);

        $exists = DB::table('authenticator_keys')->where('user_id', $request->user()->id)->exists();
        abort_if($exists, 409, __('The authenticator key already exists.'));

        DB::table('authenticator_keys')->insert($data + ['user_id' => $request->user()->id, 'created_at' => now(), 'updated_at' => now()]);

        return response()->json(['key' => $data], 201);
    }

    public function store(Request $request): JsonResponse
    {
        $entry = $request->user()->hasMany(AuthenticatorEntry::class)->create($this->validated($request));

        return response()->json(['entry' => $entry->toApi()], 201);
    }

    public function update(Request $request, AuthenticatorEntry $entry): JsonResponse
    {
        $this->own($request, $entry);
        $entry->update($this->validated($request));

        return response()->json(['entry' => $entry->toApi()]);
    }

    public function destroy(Request $request, AuthenticatorEntry $entry): JsonResponse
    {
        $this->own($request, $entry);
        $entry->forceFill(['is_deleted' => true, 'encrypted_data' => null, 'nonce' => null])->save();

        return response()->json(['entry' => $entry->toApi()]);
    }

    protected function validated(Request $request): array
    {
        return $request->validate([
            'encrypted_data' => ['required', Base64Key::upTo(8192)],
            'nonce' => ['required', Base64Key::bytes(24)],
        ]);
    }

    protected function own(Request $request, AuthenticatorEntry $entry): void
    {
        abort_unless($entry->user_id === $request->user()->id && ! $entry->is_deleted, 404);
    }
}
