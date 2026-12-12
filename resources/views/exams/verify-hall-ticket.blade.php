<x-layouts::guest title="Hall ticket verification">
    <div class="space-y-3 text-sm">
        <p class="rounded-lg bg-emerald-50 px-3 py-2 font-medium text-emerald-800 dark:bg-emerald-500/10 dark:text-emerald-300">✓ This hall ticket was issued by {{ $college }}.</p>
        <dl class="grid grid-cols-3 gap-y-2">
            <dt class="text-slate-500">Ticket No.</dt><dd class="col-span-2 font-medium">{{ $ticket->ticket_no }}</dd>
            <dt class="text-slate-500">Student</dt><dd class="col-span-2 font-medium">{{ $ticket->student->user->name }}</dd>
            <dt class="text-slate-500">Enrollment</dt><dd class="col-span-2">{{ $ticket->student->enrollment_no }}</dd>
            <dt class="text-slate-500">Course</dt><dd class="col-span-2">{{ $ticket->student->course->code }} · {{ $ticket->exam->semester->name }}</dd>
            <dt class="text-slate-500">Exam</dt><dd class="col-span-2">{{ $ticket->exam->name }} ({{ $ticket->exam->academicYear->name }})</dd>
            <dt class="text-slate-500">Issued On</dt><dd class="col-span-2">{{ $ticket->issued_at?->format('d-m-Y') }}</dd>
        </dl>
    </div>
</x-layouts::guest>
