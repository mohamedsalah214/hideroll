<?php

namespace App\Http\Controllers;

use App\Models\Invite;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * The pages are shells: the browser fills them after decrypting.
 */
class PageController extends Controller
{
    public function login(): View
    {
        return view('auth.login', ['canSignUp' => config('vault.registration') === 'open' || User::query()->doesntExist()]);
    }

    public function signup(Request $request): View
    {
        $first = User::query()->doesntExist();
        $invite = Invite::findUsable($request->query('invite'));

        return view('auth.signup', [
            'first' => $first,
            'allowed' => $first || config('vault.registration') === 'open' || ($invite && config('vault.registration') === 'invite'),
            'invite' => $invite?->token,
            'inviteEmail' => $invite?->email,
        ]);
    }

    public function recover(): View
    {
        return view('auth.recover');
    }

    /** Timeline views: all photos, favourites, trash, one album. */
    public function photos(Request $request, string $view = 'all', ?int $album = null): View
    {
        $titles = ['all' => __('Photos'), 'favorites' => __('Favorites'), 'trash' => __('Trash'), 'album' => __('Album')];

        return view('photos.index', ['view' => $view, 'album' => $album, 'title' => $titles[$view] ?? __('Photos')]);
    }
}
