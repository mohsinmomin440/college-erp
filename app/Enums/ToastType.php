<?php

declare(strict_types=1);

namespace App\Enums;

enum ToastType: string
{
    case Success = 'success';
    case Error = 'error';
    case Warning = 'warning';
    case Info = 'info';

    public function label(): string
    {
        return ucfirst($this->value);
    }

    /** Tailwind classes for the toast container. */
    public function color(): string
    {
        return match ($this) {
            self::Success => 'bg-emerald-600 text-white',
            self::Error => 'bg-rose-600 text-white',
            self::Warning => 'bg-amber-500 text-slate-900',
            self::Info => 'bg-indigo-600 text-white',
        };
    }
}
