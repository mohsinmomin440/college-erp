<x-layouts::app title="Parent dashboard">
    @include('dashboards._skeleton', [
        'cards' => ['Attendance' => 'Coming soon', 'Fee due' => 'Coming soon', 'Next exam' => 'Coming soon', 'Latest result' => 'Coming soon'],
        'welcome' => 'Your Parent dashboard is ready. Widgets appear here as each module is built.',
    ])
</x-layouts::app>
