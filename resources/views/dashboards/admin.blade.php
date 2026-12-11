<x-layouts::app title="Admin dashboard">
    @include('dashboards._skeleton', [
        'cards' => ['Students' => 'Coming soon', 'Faculty' => 'Coming soon', "Today's attendance" => 'Coming soon', 'Fees collected today' => 'Coming soon'],
        'welcome' => 'Your Admin dashboard is ready. Widgets appear here as each module is built.',
    ])
</x-layouts::app>
