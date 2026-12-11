<x-layouts::app title="Accountant dashboard">
    @include('dashboards._skeleton', [
        'cards' => ["Today's collection" => 'Coming soon', 'Defaulters' => 'Coming soon', 'Receipts today' => 'Coming soon', 'Refund requests' => 'Coming soon'],
        'welcome' => 'Your Accountant dashboard is ready. Widgets appear here as each module is built.',
    ])
</x-layouts::app>
