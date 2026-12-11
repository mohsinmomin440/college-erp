<x-layouts::app title="Faculty dashboard">
    @include('dashboards._skeleton', [
        'cards' => ["Today's lectures" => 'Coming soon', 'Marks to enter' => 'Coming soon', 'Assignments to grade' => 'Coming soon', 'Notices' => 'Coming soon'],
        'welcome' => 'Your Faculty dashboard is ready. Widgets appear here as each module is built.',
    ])
</x-layouts::app>
