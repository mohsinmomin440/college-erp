<x-layouts::guest title="Result verification">
    <div class="space-y-3 text-sm">
        <p class="rounded-lg bg-emerald-50 px-3 py-2 font-medium text-emerald-800 dark:bg-emerald-500/10 dark:text-emerald-300">✓ Official published result from {{ $college }}.</p>
        <dl class="grid grid-cols-3 gap-y-2">
            <dt class="text-slate-500">Name</dt><dd class="col-span-2 font-medium">{{ $result->student->user->name }}</dd>
            <dt class="text-slate-500">Enrollment</dt><dd class="col-span-2">{{ $result->student->enrollment_no }}</dd>
            <dt class="text-slate-500">Course</dt><dd class="col-span-2">{{ $result->student->course->code }} — {{ $result->student->course->name }}</dd>
            <dt class="text-slate-500">Semester</dt><dd class="col-span-2">{{ $result->semester->name }}</dd>
            <dt class="text-slate-500">Exam</dt><dd class="col-span-2">{{ $result->exam->name }}</dd>
            <dt class="text-slate-500">SGPA</dt><dd class="col-span-2 font-medium">{{ $result->sgpa ?? '—' }}</dd>
            <dt class="text-slate-500">Status</dt><dd class="col-span-2"><x-ui.badge :color="$result->result_status->color()">{{ $result->result_status->label() }}</x-ui.badge></dd>
        </dl>
    </div>
</x-layouts::guest>
