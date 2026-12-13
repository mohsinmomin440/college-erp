<?php

declare(strict_types=1);

namespace App\Http\Resources\V1;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin User */
final class UserResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'email' => $this->email,
            'login_id' => $this->login_id,
            'roles' => $this->whenLoaded('roles', fn (): array => $this->roles->pluck('name')->values()->all()),
            'student' => $this->whenLoaded(
                'student',
                fn (): ?array => $this->student !== null
                    ? StudentSummaryResource::make($this->student)->resolve($request)
                    : null,
            ),
            'children' => $this->whenLoaded(
                'guardian',
                fn (): array => $this->guardian !== null && $this->guardian->relationLoaded('students')
                    ? StudentSummaryResource::collection($this->guardian->students)->resolve($request)
                    : [],
            ),
            'faculty' => $this->whenLoaded('faculty', function (): ?array {
                if ($this->faculty === null) {
                    return null;
                }

                return [
                    'id' => $this->faculty->id,
                    'employee_code' => $this->faculty->employee_code,
                    'designation' => $this->faculty->designation,
                    'department' => $this->faculty->relationLoaded('department') ? [
                        'id' => $this->faculty->department->id,
                        'code' => $this->faculty->department->code,
                        'name' => $this->faculty->department->name,
                    ] : null,
                ];
            }),
        ];
    }
}
