<?php

declare(strict_types=1);

namespace App\Support\Validation;

use App\Enums\StaffType;
use App\Models\User;
use App\Services\Accounts\StaffScope;
use Illuminate\Validation\Rule;

/**
 * Staff validation rules shared by the create/edit forms and the Excel import,
 * restricted to the types/departments the actor may use.
 */
final class StaffRules
{
    public function __construct(private readonly StaffScope $scope) {}

    /**
     * @return array<string, mixed>
     */
    public function create(User $actor): array
    {
        $types = array_map(fn (StaffType $t): string => $t->value, $this->scope->allowedTypes($actor));

        return [
            ...$this->common(null),
            'type' => ['required', Rule::in($types)],
            'department_id' => ['nullable', 'required_if:type,'.StaffType::Faculty->value, 'prohibited_unless:type,'.StaffType::Faculty->value, ...$this->departmentRules($actor)],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function update(User $actor, User $target, bool $canMoveDepartment): array
    {
        $rules = $this->common($target);

        if ($canMoveDepartment && $target->faculty !== null) {
            $rules['department_id'] = ['required', ...$this->departmentRules($actor, $target->faculty->department_id)];
        }

        return $rules;
    }

    /**
     * @return array<string, mixed>
     */
    private function common(?User $ignore): array
    {
        return [
            'name' => ['required', 'string', 'max:100'],
            'email' => ['required', 'email:rfc', 'max:150', Rule::unique('users', 'email')->ignore($ignore?->id)],
            'phone' => ['nullable', 'string', 'regex:/^\+?[0-9]{10,15}$/', Rule::unique('users', 'phone')->ignore($ignore?->id)],
            'designation' => ['required', 'string', 'max:100'],
            'qualification' => ['nullable', 'string', 'max:150'],
            'experience_years' => ['nullable', 'integer', 'min:0', 'max:60'],
            'joining_date' => ['nullable', 'date', 'before_or_equal:today'],
        ];
    }

    /**
     * @return list<mixed>
     */
    private function departmentRules(User $actor, ?int $current = null): array
    {
        $allowed = $this->scope->allowedDepartmentIds($actor);
        // Only active departments take new staff; a faculty may stay in their current one.
        $rules = ['integer', Rule::exists('departments', 'id')->where(fn ($q) => $q->where('is_active', true)->orWhere('id', $current ?? 0))];

        if ($allowed !== null) {
            $rules[] = Rule::in($allowed);
        }

        return $rules;
    }

    /** @return array<string, string> */
    public static function messages(): array
    {
        return [
            'department_id.in' => 'You can only add staff to your own department.',
            'department_id.required_if' => 'Faculty must belong to a department.',
            'department_id.prohibited_unless' => 'Only faculty belong to a department.',
            'type.in' => 'You are not allowed to create this type of staff.',
            'phone.regex' => 'Enter a valid phone number (10–15 digits).',
        ];
    }
}
