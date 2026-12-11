<?php

declare(strict_types=1);

namespace App\Livewire\Fees;

use App\Enums\ApprovalStatus;
use App\Exceptions\Domain\DomainException;
use App\Models\Concession;
use App\Models\Refund;
use App\Models\User;
use App\Services\Fees\ConcessionService;
use App\Services\Fees\RefundService;
use App\Support\Toast;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Url;
use Livewire\Component;

/** Admin decides concession and refund requests (Module 9). Rejection needs remarks. */
final class FeeApprovals extends Component
{
    #[Url]
    public string $tab = 'concessions';

    #[Url]
    public string $status = 'requested';

    /** @var array<int|string, string> */
    public array $remarks = [];

    public function mount(): void
    {
        abort_unless($this->actor()->canAny(['fees.concession.approve', 'fees.refund.approve']), 403);

        if (! $this->actor()->can('fees.concession.approve')) {
            $this->tab = 'refunds';
        }
    }

    public function decideConcession(int $id, bool $approve, ConcessionService $concessions): void
    {
        abort_unless($this->actor()->can('fees.concession.approve'), 403);
        $this->run(fn () => $concessions->decide(Concession::query()->findOrFail($id), $approve, $this->actor(), $this->remarks['c'.$id] ?? null),
            $approve ? 'Concession approved and applied.' : 'Concession rejected.');
    }

    public function decideRefund(int $id, bool $approve, RefundService $refunds): void
    {
        abort_unless($this->actor()->can('fees.refund.approve'), 403);
        $this->run(fn () => $refunds->decide(Refund::query()->findOrFail($id), $approve, $this->actor(), $this->remarks['r'.$id] ?? null),
            $approve ? 'Refund approved; credit note issued.' : 'Refund rejected.');
    }

    private function run(callable $action, string $success): void
    {
        try {
            $action();
            Toast::success($success, $this);
        } catch (DomainException $e) {
            Toast::error($e->getMessage(), $this);
        }
    }

    private function actor(): User
    {
        /** @var User $user */
        $user = auth()->user();

        return $user;
    }

    public function render(): View
    {
        $status = ApprovalStatus::tryFrom($this->status);

        return view('livewire.fees.approvals', [
            'concessions' => $this->tab === 'concessions'
                ? Concession::query()->with(['student.user:id,name', 'requester:id,name', 'approver:id,name', 'invoice:id,invoice_no'])
                    ->when($status !== null, fn ($q) => $q->where('status', $status))->latest('id')->limit(100)->get()
                : collect(),
            'refunds' => $this->tab === 'refunds'
                ? Refund::query()->with(['payment.student.user:id,name', 'payment.receipt', 'payment.invoice.items.head:id,name,is_refundable', 'requester:id,name', 'approver:id,name'])
                    ->when($status !== null, fn ($q) => $q->where('status', $status))->latest('id')->limit(100)->get()
                : collect(),
            'statuses' => ApprovalStatus::options(),
        ])->title('Fee approvals');
    }
}
