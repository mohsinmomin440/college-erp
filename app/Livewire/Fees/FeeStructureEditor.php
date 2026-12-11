<?php

declare(strict_types=1);

namespace App\Livewire\Fees;

use App\Enums\StudentCategory;
use App\Exceptions\Domain\DomainException;
use App\Models\AcademicYear;
use App\Models\Course;
use App\Models\FeeHead;
use App\Models\FeeInstallmentTemplate;
use App\Models\FeeStructure;
use App\Models\FeeStructureItem;
use App\Models\Semester;
use App\Services\Fees\FeeSetupService;
use App\Support\AcademicContext;
use App\Support\Money;
use App\Support\Toast;
use Illuminate\Contracts\View\View;
use Illuminate\Validation\Rule;
use InvalidArgumentException;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * Create / edit a fee structure: heads with amounts (₹), installments (% and
 * due date) and the late-fine policy. Rupees and percentages are typed as
 * text and converted to integer paise / basis points without floats.
 */
final class FeeStructureEditor extends Component
{
    #[Locked]
    public ?int $structureId = null;

    public string $academic_year_id = '';

    public string $course_id = '';

    public string $semester_id = '';

    public string $category = '';

    public string $name = '';

    public string $fine_per_day = '';

    public string $grace_days = '';

    public string $max_fine = '';

    public bool $is_active = true;

    /** @var list<array{fee_head_id: string, amount: string}> */
    public array $items = [];

    /** @var list<array{percent: string, due_date: string}> */
    public array $installments = [];

    public function mount(?FeeStructure $structure = null): void
    {
        if ($structure?->exists) {
            $this->authorize('view', $structure);
            $structure->load(['items', 'installments']);
            $this->structureId = $structure->id;
            $this->academic_year_id = (string) $structure->academic_year_id;
            $this->course_id = (string) $structure->course_id;
            $this->semester_id = (string) ($structure->semester_id ?? '');
            $this->category = $structure->category->value ?? '';
            $this->name = $structure->name;
            $this->fine_per_day = $structure->fine_per_day_paise->toDecimal();
            $this->grace_days = (string) $structure->grace_days;
            $this->max_fine = $structure->max_fine_paise->toDecimal();
            $this->is_active = $structure->is_active;
            $this->items = $structure->items->map(fn (FeeStructureItem $i): array => ['fee_head_id' => (string) $i->fee_head_id, 'amount' => $i->amount_paise->toDecimal()])->all();
            $this->installments = $structure->installments->map(fn (FeeInstallmentTemplate $t): array => ['percent' => Money::ofPaise($t->percent_bp)->toDecimal(), 'due_date' => $t->due_date->toDateString()])->all();

            return;
        }

        $this->authorize('create', FeeStructure::class);
        $this->academic_year_id = (string) app(AcademicContext::class)->yearId();
        $this->fine_per_day = Money::ofPaise((int) setting('fees.fine_per_day_paise', 1000))->toDecimal();
        $this->grace_days = (string) setting('fees.grace_days', 3);
        $this->max_fine = Money::ofPaise((int) setting('fees.max_fine_paise', 500000))->toDecimal();
        $this->items = [['fee_head_id' => '', 'amount' => '']];
        $this->installments = [['percent' => '100', 'due_date' => '']];
    }

    public function addItem(): void
    {
        $this->items[] = ['fee_head_id' => '', 'amount' => ''];
    }

    public function removeItem(int $index): void
    {
        unset($this->items[$index]);
        $this->items = array_values($this->items);
    }

    public function addInstallment(): void
    {
        $this->installments[] = ['percent' => '', 'due_date' => ''];
    }

    public function removeInstallment(int $index): void
    {
        unset($this->installments[$index]);
        $this->installments = array_values($this->installments);
    }

    public function updatedCourseId(): void
    {
        $this->semester_id = '';
    }

    public function save(FeeSetupService $setup): void
    {
        $structure = $this->structureId !== null ? FeeStructure::query()->findOrFail($this->structureId) : null;
        $structure !== null ? $this->authorize('update', $structure) : $this->authorize('create', FeeStructure::class);

        $amount = ['required', 'regex:/^\d{1,8}(\.\d{1,2})?$/'];
        $v = $this->validate([
            'academic_year_id' => ['required', 'exists:academic_years,id'],
            'course_id' => ['required', 'exists:courses,id'],
            'semester_id' => ['nullable', 'exists:semesters,id'],
            'category' => ['nullable', Rule::enum(StudentCategory::class)],
            'name' => ['required', 'string', 'max:255'],
            'fine_per_day' => $amount,
            'grace_days' => ['required', 'integer', 'between:0,365'],
            'max_fine' => $amount,
            'is_active' => ['boolean'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.fee_head_id' => ['required', 'distinct', 'exists:fee_heads,id'],
            'items.*.amount' => $amount,
            'installments' => ['required', 'array', 'min:1', 'max:12'],
            'installments.*.percent' => ['required', 'regex:/^\d{1,3}(\.\d{1,2})?$/'],
            'installments.*.due_date' => ['required', 'date'],
        ], [], [
            'items.*.fee_head_id' => 'fee head', 'items.*.amount' => 'amount',
            'installments.*.percent' => 'share', 'installments.*.due_date' => 'due date',
        ]);

        try {
            $saved = $setup->save($structure, [
                'academic_year_id' => (int) $v['academic_year_id'],
                'course_id' => (int) $v['course_id'],
                'semester_id' => $v['semester_id'] !== null && $v['semester_id'] !== '' ? (int) $v['semester_id'] : null,
                'category' => $v['category'] !== null && $v['category'] !== '' ? $v['category'] : null,
                'name' => $v['name'],
                'fine_per_day_paise' => $this->paise($v['fine_per_day']),
                'grace_days' => (int) $v['grace_days'],
                'max_fine_paise' => $this->paise($v['max_fine']),
                'is_active' => (bool) $v['is_active'],
                'items' => array_map(fn (array $i): array => ['fee_head_id' => (int) $i['fee_head_id'], 'amount_paise' => $this->paise($i['amount'])], array_values($v['items'])),
                // "33.33" % → 3333 basis points: same exact parsing as rupees → paise
                'installments' => array_map(fn (array $i): array => ['percent_bp' => $this->paise($i['percent']), 'due_date' => (string) $i['due_date']], array_values($v['installments'])),
            ]);
        } catch (DomainException $e) {
            $this->addError('form', $e->getMessage());

            return;
        }

        Toast::success('Fee structure saved.', $this);
        $this->redirectRoute('fees.structures.edit', $saved, navigate: true);
    }

    private function paise(string $value): int
    {
        try {
            return Money::fromRupees($value)->paise;
        } catch (InvalidArgumentException) {
            return -1; // rejected by the service
        }
    }

    public function render(): View
    {
        $total = 0;

        foreach ($this->items as $item) {
            $total += max(0, $this->paise((string) $item['amount']));
        }

        $share = 0;

        foreach ($this->installments as $installment) {
            $share += max(0, $this->paise((string) $installment['percent']));
        }

        return view('livewire.fees.structure-editor', [
            'years' => AcademicYear::options(),
            'courses' => Course::query()->orderBy('code')->get()->mapWithKeys(fn (Course $c): array => [(string) $c->id => $c->code.' — '.$c->name])->all(),
            'semesters' => $this->course_id === '' ? [] : Semester::query()->where('course_id', (int) $this->course_id)->orderBy('number')->get()
                ->mapWithKeys(fn (Semester $s): array => [(string) $s->id => 'Semester '.$s->number])->all(),
            'categories' => StudentCategory::options(),
            'heads' => FeeHead::query()->where('is_active', true)->orWhereIn('id', array_filter(array_column($this->items, 'fee_head_id')))
                ->orderBy('name')->pluck('name', 'id')->all(),
            'total' => Money::ofPaise($total),
            'shareTotal' => Money::ofPaise($share)->toDecimal(),
            'canEdit' => $this->structureId === null || auth()->user()?->can('fees.structure.manage'),
            'invoiced' => $this->structureId !== null && FeeStructure::query()->whereKey($this->structureId)->whereHas('invoices')->exists(),
        ])->title($this->structureId === null ? 'New fee structure' : 'Fee structure');
    }
}
