<?php

declare(strict_types=1);

namespace App\Support;

use App\Enums\ToastType;
use Illuminate\Contracts\Session\Session;
use Livewire\Component;

/**
 * One way to show toasts everywhere:
 *  - controllers / redirects: Toast::success('Saved') → flashed to session, shown on next page load;
 *  - Livewire: Toast::success('Saved', $this) → browser event "toast", shown immediately.
 * The <x-ui.toast /> Alpine component renders both.
 */
final class Toast
{
    public const SESSION_KEY = 'toasts';

    public const EVENT = 'toast';

    public static function success(string $message, ?Component $component = null): void
    {
        self::push(ToastType::Success, $message, $component);
    }

    public static function error(string $message, ?Component $component = null): void
    {
        self::push(ToastType::Error, $message, $component);
    }

    public static function warning(string $message, ?Component $component = null): void
    {
        self::push(ToastType::Warning, $message, $component);
    }

    public static function info(string $message, ?Component $component = null): void
    {
        self::push(ToastType::Info, $message, $component);
    }

    public static function push(ToastType $type, string $message, ?Component $component = null): void
    {
        if ($component !== null) {
            $component->dispatch(self::EVENT, type: $type->value, message: $message);

            return;
        }

        $session = app(Session::class);
        $queued = self::flashed();
        $queued[] = ['type' => $type->value, 'message' => $message];
        $session->flash(self::SESSION_KEY, $queued);
    }

    /**
     * Toasts flashed for this request (read by the toast component).
     *
     * @return list<array{type: string, message: string}>
     */
    public static function flashed(): array
    {
        /** @var list<array{type: string, message: string}> $toasts */
        $toasts = app(Session::class)->get(self::SESSION_KEY, []);

        return $toasts;
    }
}
