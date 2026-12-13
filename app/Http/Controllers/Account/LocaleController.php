<?php

declare(strict_types=1);

namespace App\Http\Controllers\Account;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Switches the UI language ('en' or 'gu') for the current user or guest session (Phase 7D). */
final class LocaleController extends Controller
{
    public function __invoke(Request $request): RedirectResponse
    {
        $supported = array_keys((array) config('erp.supported_locales', ['en' => 'English', 'gu' => 'ગુજરાતી']));

        $data = $request->validate([
            'locale' => ['required', 'string', Rule::in($supported)],
        ]);

        $locale = (string) $data['locale'];
        $request->session()->put('locale', $locale);

        $user = $request->user();

        if ($user instanceof User) {
            $user->forceFill(['locale' => $locale])->save();
        }

        app()->setLocale($locale);

        return redirect()->back();
    }
}
