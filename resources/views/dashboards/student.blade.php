<x-layouts::app title="Student dashboard">
    @include('dashboards._skeleton', [
        'cards' => ['Attendance' => 'Coming soon', 'Fee due' => 'Coming soon', 'Next exam' => 'Coming soon', 'Latest SGPA' => 'Coming soon'],
        'welcome' => 'Your Student dashboard is ready. Widgets appear here as each module is built.',
    ])
</x-layouts::app>
