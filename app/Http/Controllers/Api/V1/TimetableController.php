<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Api\V1\Concerns\AuthorizesApiStudent;
use App\Http\Controllers\Controller;
use App\Http\Resources\V1\TimetableEntryResource;
use App\Models\Student;
use App\Services\Timetable\TimetableService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;

final class TimetableController extends Controller
{
    use AuthorizesApiStudent;

    public function __invoke(Request $request, Student $student, TimetableService $timetable): JsonResponse
    {
        $user = $this->authorizeStudentScope($request, $student);
        abort_unless($user->canAny(['timetable.view', 'timetable.manage']), 403);

        $student->loadMissing(['division.course:id,code', 'division.semester:id,number', 'batches:id,name']);

        $entries = ! $student->status->isEnrolled() || $student->division_id === null
            ? new Collection
            : $timetable->grid([
                'division_id' => $student->division_id,
                'batch_ids' => $student->batches->pluck('id')->map(fn ($id): int => (int) $id)->all(),
            ], null, now()->startOfDay());

        return ApiResponse::success([
            'division' => $student->division !== null ? [
                'id' => $student->division->id,
                'name' => $student->division->name,
                'label' => $student->division->label(),
            ] : null,
            'entries' => TimetableEntryResource::collection($entries)->resolve($request),
        ]);
    }
}
