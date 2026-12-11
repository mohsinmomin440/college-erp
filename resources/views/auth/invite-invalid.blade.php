<x-layouts::guest title="Link not valid">
    <p class="text-sm text-slate-600 dark:text-slate-300">This invitation link is invalid, has expired (links last {{ config('erp.security.invite_ttl_hours') }} hours) or has already been used.</p>
    <p class="mt-3 text-sm text-slate-600 dark:text-slate-300">If you already set your password, <a href="{{ route('login') }}" class="text-indigo-600 hover:underline">log in</a>. Otherwise ask the college office to resend your invitation.</p>
</x-layouts::guest>
