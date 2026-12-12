<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Enums\ExamStatus;
use App\Enums\ResultStatus;
use App\Http\Controllers\Api\V1\Concerns\AuthorizesApiStudent;
use App\Http\Controllers\Controller;
use App\Http\Resources\V1\ResultResource;
use App\Models\CgpaSnapshot;
use App\Models\Result;
use App\Models\Student;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class ResultController extends Controller
{
    use AuthorizesApiStudent;

    public function index(Request $request, Student $student): JsonResponse
    {
        $user = $this->authorizeStudentScope($request, $student, 'viewAny', Result::class);

        $paginator = Result::query()
            ->visibleTo($user)
            ->where('student_id', $student->id)
            ->whereNotNull('published_at')
            ->where('result_status', '!=', ResultStatus::Withheld)
            ->with(['exam:id,name,type,academic_year_id', 'exam.academicYear:id,name', 'semester:id,number,name'])
            ->orderByDesc('published_at')
            ->orderByDesc('id')
            ->paginate(ApiResponse::perPage($request));

        $cgpaBySemester = CgpaSnapshot::query()
            ->where('student_id', $student->id)
            ->whereHas('exam', fn ($q) => $q->where('status', ExamStatus::Published))
            ->pluck('cgpa', 'semester_id');

        foreach ($paginator->items() as $result) {
            /** @var Result $result */
            $result->setAttribute('api_cgpa', $cgpaBySemester->get($result->semester_id));
        }

        return ApiResponse::paginated($paginator, ResultResource::class);
    }

    public function show(Request $request, Result $result): JsonResponse
    {
        if (! $result->isPublishedAndVisible()) {
            abort(404);
        }

        $result->loadMissing([
            'student',
            'exam:id,name,type,academic_year_id',
            'exam.academicYear:id,name',
            'semester:id,number,name',
            'subjects.subject:id,code,name',
        ]);

        $this->authorizeStudentScope($request, $result->student, 'view', $result);

        $cgpa = CgpaSnapshot::query()
            ->where('student_id', $result->student_id)
            ->where('semester_id', $result->semester_id)
            ->whereHas('exam', fn ($q) => $q->where('status', ExamStatus::Published))
            ->value('cgpa');

        $result->setAttribute('api_cgpa', is_string($cgpa) ? $cgpa : null);

        return ApiResponse::success(ResultResource::make($result)->resolve($request));
    }
}
