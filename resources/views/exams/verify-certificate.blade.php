<x-layouts::guest title="Certificate verification">
    <div class="space-y-3 text-sm">
        <p class="rounded-lg bg-emerald-50 px-3 py-2 font-medium text-emerald-800 dark:bg-emerald-500/10 dark:text-emerald-300">
            ✓ This certificate was issued by {{ $college }}.
        </p>
        @if ($certificate->copy_no > 1)
            <p class="rounded-lg bg-amber-50 px-3 py-2 font-medium text-amber-800 dark:bg-amber-500/10 dark:text-amber-200">
                Duplicate copy #{{ $certificate->copy_no }}
            </p>
        @endif
        <dl class="grid grid-cols-3 gap-y-2">
            <dt class="text-slate-500">Type</dt><dd class="col-span-2 font-medium">{{ $certificate->type->label() }}</dd>
            <dt class="text-slate-500">Number</dt><dd class="col-span-2 font-medium">{{ $certificate->certificate_no }}</dd>
            <dt class="text-slate-500">Student</dt><dd class="col-span-2 font-medium">{{ $certificate->student->user->name }}</dd>
            <dt class="text-slate-500">Enrollment</dt><dd class="col-span-2">{{ $certificate->student->enrollment_no }}</dd>
            <dt class="text-slate-500">Course</dt><dd class="col-span-2">{{ $certificate->student->course->code }} — {{ $certificate->student->course->name }}</dd>
            <dt class="text-slate-500">Issued On</dt><dd class="col-span-2">{{ $certificate->issued_at?->format('d-m-Y') }}</dd>
        </dl>
    </div>
</x-layouts::guest>
