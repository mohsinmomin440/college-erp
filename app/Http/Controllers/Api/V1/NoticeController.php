<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Api\V1\Concerns\AuthorizesApiStudent;
use App\Http\Controllers\Controller;
use App\Http\Resources\V1\NoticeResource;
use App\Models\Notice;
use App\Services\Notices\NoticeService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

final class NoticeController extends Controller
{
    use AuthorizesApiStudent;

    public function index(Request $request): JsonResponse
    {
        $user = $this->apiUser($request);
        abort_unless($user->can('notices.view'), 403);

        $paginator = Notice::query()
            ->live()
            ->visibleTo($user)
            ->with([
                'creator:id,name',
                'attachment:id,original_name,mime,size',
                'reads' => fn ($q) => $q->where('user_id', $user->getKey()),
            ])
            ->ordered()
            ->paginate(ApiResponse::perPage($request));

        return ApiResponse::paginated($paginator, NoticeResource::class);
    }

    public function show(Request $request, Notice $notice, NoticeService $notices): JsonResponse
    {
        $user = $this->apiUser($request);
        abort_unless($user->can('notices.view'), 403);

        if (Gate::forUser($user)->denies('view', $notice)) {
            abort(404);
        }

        $notices->markRead($notice, $user);

        $notice->load([
            'creator:id,name',
            'attachment:id,original_name,mime,size',
            'reads' => fn ($q) => $q->where('user_id', $user->getKey()),
        ]);

        return ApiResponse::success(NoticeResource::make($notice)->resolve($request));
    }
}
