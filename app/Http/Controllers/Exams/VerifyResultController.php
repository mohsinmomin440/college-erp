<?php

declare(strict_types=1);

namespace App\Http\Controllers\Exams;

use App\Enums\ResultStatus;
use App\Http\Controllers\Controller;
use App\Models\Result;
use App\Support\VerificationToken;
use Illuminate\Contracts\View\View;

/** Public QR target for a result marksheet. Unpublished/withheld/invalid tokens return 404. */
final class VerifyResultController extends Controller
{
    public function __invoke(string $token): View
    {
        $ulid = VerificationToken::verify(VerificationToken::PURPOSE_RESULT, $token);
        abort_if($ulid === null, 404);

        $result = Result::query()
            ->with(['student.user:id,name', 'student.course:id,code,name', 'semester:id,name', 'exam:id,name'])
            ->where('verification_id', $ulid)
            ->whereNotNull('published_at')
            ->where('result_status', '!=', ResultStatus::Withheld->value)
            ->first();

        abort_if($result === null, 404);

        return view('exams.verify-result', [
            'result' => $result,
            'college' => (string) setting('college.name', config('app.name')),
        ]);
    }
}
