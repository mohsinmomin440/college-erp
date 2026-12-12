<x-layouts::app title="Account security">
    <div class="grid gap-6 md:grid-cols-2">
        <x-ui.card title="Password" description="Changing it logs you out of every other device.">
            <x-ui.button :href="route('account.password.edit')">Change password</x-ui.button>
        </x-ui.card>
        <x-ui.card title="Two-factor authentication" :description="auth()->user()->hasTwoFactorEnabled() ? 'On' : 'Off'">
            <x-ui.button variant="secondary" :href="route('account.two-factor.show')">Manage</x-ui.button>
        </x-ui.card>
        <x-ui.card title="Notification preferences" description="Choose which categories also send email notifications.">
            <x-ui.button variant="secondary" :href="route('account.notifications.preferences')">Manage preferences</x-ui.button>
        </x-ui.card>
    </div>
</x-layouts::app>
