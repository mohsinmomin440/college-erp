<?php

declare(strict_types=1);

namespace App\Http\Controllers\Dev;

use App\Http\Controllers\Controller;
use App\Support\Money;
use App\View\Components\Ui\Badge;
use Illuminate\Contracts\View\View;

/**
 * /dev/ui — renders every reusable component. Registered only in local/testing.
 */
final class UiKitController extends Controller
{
    public function __invoke(): View
    {
        return view('dev.ui', [
            'badgeColors' => Badge::colors(),
            'sampleMoney' => Money::fromRupees('1234567.89'),
        ]);
    }
}
