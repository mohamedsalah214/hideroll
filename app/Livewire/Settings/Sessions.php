<?php

namespace App\Livewire\Settings;

use Illuminate\Support\Facades\DB;
use Livewire\Component;

/** Browsers signed in to this account, and a way to sign the others out. */
class Sessions extends Component
{
    public int $signedOut = -1;

    public function signOutOthers(): void
    {
        $this->signedOut = DB::table('sessions')
            ->where('user_id', auth()->id())
            ->where('id', '!=', session()->getId())
            ->delete();
    }

    /** @return array{browser: string, os: string, icon: string} */
    public static function describe(string $agent): array
    {
        $browser = match (true) {
            str_contains($agent, 'Edg/') => 'Edge',
            str_contains($agent, 'OPR/') => 'Opera',
            str_contains($agent, 'Firefox/') => 'Firefox',
            str_contains($agent, 'Chrome/') => 'Chrome',
            str_contains($agent, 'Safari/') => 'Safari',
            default => __('Unknown browser'),
        };

        [$os, $icon] = match (true) {
            str_contains($agent, 'Android') => ['Android', 'bi-phone'],
            str_contains($agent, 'iPhone'), str_contains($agent, 'iPad') => ['iOS', 'bi-phone'],
            str_contains($agent, 'Windows') => ['Windows', 'bi-laptop'],
            str_contains($agent, 'Mac OS') => ['macOS', 'bi-laptop'],
            str_contains($agent, 'Linux') => ['Linux', 'bi-laptop'],
            default => [__('Unknown system'), 'bi-display'],
        };

        return compact('browser', 'os', 'icon');
    }

    public function render()
    {
        $sessions = config('session.driver') === 'database'
            ? DB::table('sessions')->where('user_id', auth()->id())->orderByDesc('last_activity')->get()
                ->map(fn ($row) => self::describe((string) $row->user_agent) + [
                    'ip' => $row->ip_address,
                    'active' => now()->setTimestamp((int) $row->last_activity),
                    'current' => $row->id === session()->getId(),
                ])
            : collect();

        return view('livewire.settings.sessions', ['sessions' => $sessions]);
    }
}
