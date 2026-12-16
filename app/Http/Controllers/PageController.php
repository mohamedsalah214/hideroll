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
        return view('auth.login', ['canSignUp' => config('hideroll.registration') === 'open' || User::query()->doesntExist()]);
    }

    public function signup(Request $request): View
    {
        $first = User::query()->doesntExist();
        $invite = Invite::findUsable($request->query('invite'));

        return view('auth.signup', [
            'first' => $first,
            'allowed' => $first || config('hideroll.registration') === 'open' || ($invite && config('hideroll.registration') === 'invite'),
            'invite' => $invite?->token,
            'inviteEmail' => $invite?->email,
        ]);
    }

    public function recover(): View
    {
        return view('auth.recover');
    }

    /** Timeline views: all photos, favourites, trash, one album. */
    public function photos(): View
    {
        return $this->timeline('all', __('Photos'));
    }

    public function favorites(): View
    {
        return $this->timeline('favorites', __('Favorites'));
    }

    public function trash(): View
    {
        return $this->timeline('trash', __('Trash'));
    }

    public function album(int $album): View
    {
        return $this->timeline('album', __('Album'), $album);
    }

    protected function timeline(string $view, string $title, ?int $album = null): View
    {
        return view('photos.index', compact('view', 'title', 'album'));
    }
}
