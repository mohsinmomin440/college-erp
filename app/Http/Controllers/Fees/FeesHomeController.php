<?php

declare(strict_types=1);

namespace App\Http\Controllers\Fees;

use App\Enums\RoleName;
use App\Http\Controllers\Controller;
use App\Models\Student;
use App\Models\User;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/** /fees: Accounts and Admin get the invoice list, a student their ledger, a parent their child(ren). */
final class FeesHomeController extends Controller
{
    public function __invoke(Request $request): RedirectResponse|View
    {
        /** @var User $user */
        $user = $request->user();

        if ($user->canAny(['fees.collect', 'fees.structure.manage'])) {
            return redirect()->route('fees.invoices');
        }

        $children = Student::query()->visibleTo($user)->with(['user:id,name', 'division.course:id,code', 'division.semester:id,number'])->orderBy('enrollment_no')->get();
        abort_if($children->isEmpty() || ! $user->hasAnyRole([RoleName::Student->value, RoleName::Parent->value]), 403);

        if ($children->count() === 1) {
            return redirect()->route('fees.student', $children->first());
        }

        return view('fees.children', ['children' => $children]);
    }
}
