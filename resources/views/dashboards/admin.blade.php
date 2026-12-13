<x-layouts::app :title="__('Admin dashboard')">
    @include('dashboards._skeleton', [
        'cards' => [__('Students') => __('Coming soon'), __('Faculty') => __('Coming soon'), __("Today's attendance") => __('Coming soon'), __('Fees collected today') => __('Coming soon')],
        'welcome' => __('Your Admin dashboard is ready. Widgets appear here as each module is built.'),
    ])
</x-layouts::app>
