<x-layouts::app title="HOD dashboard">
    @include('dashboards._skeleton', [
        'cards' => ['Department attendance' => 'Coming soon', 'Marks to verify' => 'Coming soon', 'Leave requests' => 'Coming soon', 'At-risk students' => 'Coming soon'],
        'welcome' => 'Your HOD dashboard is ready. Widgets appear here as each module is built.',
    ])
</x-layouts::app>
