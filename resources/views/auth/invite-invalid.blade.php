<x-layouts::guest :title="__('Link not valid')">
    <p class="text-sm text-slate-600 dark:text-slate-300">{{ __('This invitation link is invalid, has expired (links last :hours hours) or has already been used.', ['hours' => config('erp.security.invite_ttl_hours')]) }}</p>
    <p class="mt-3 text-sm text-slate-600 dark:text-slate-300">{{ __('If you already set your password,') }} <a href="{{ route('login') }}" class="text-indigo-600 hover:underline">{{ __('log in') }}</a>. {{ __('Otherwise ask the college office to resend your invitation.') }}</p>
</x-layouts::guest>
