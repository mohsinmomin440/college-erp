<x-layouts::app :title="__('Account security')">
    <div class="grid gap-6 md:grid-cols-2">
        <x-ui.card :title="__('Password')" :description="__('Changing it logs you out of every other device.')">
            <x-ui.button :href="route('account.password.edit')">{{ __('Change password') }}</x-ui.button>
        </x-ui.card>
        <x-ui.card :title="__('Two-factor authentication')" :description="auth()->user()->hasTwoFactorEnabled() ? __('On') : __('Off')">
            <x-ui.button variant="secondary" :href="route('account.two-factor.show')">{{ __('Manage') }}</x-ui.button>
        </x-ui.card>
        <x-ui.card :title="__('Notification preferences')" :description="__('Choose which categories also send email notifications.')">
            <x-ui.button variant="secondary" :href="route('account.notifications.preferences')">{{ __('Manage preferences') }}</x-ui.button>
        </x-ui.card>
    </div>
</x-layouts::app>
