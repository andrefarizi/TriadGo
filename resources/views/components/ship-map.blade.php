{{-- Animated shipping map. $voyages: list of CheckoutOrder::voyage() --}}
@props(['voyages'])
<div {{ $attributes->merge(['class' => 'ship-map']) }} data-voyages="{{ json_encode(array_values($voyages)) }}">
    <div class="ship-map-sea"></div>
    <div class="ship-map-bar">
        <div>
            <p class="font-semibold" data-title>{{ $voyages[0]['title'] ?? '' }}</p>
            <p class="text-sm" data-caption aria-live="off">{{ $voyages[0]['status'] ?? '' }}</p>
        </div>
        <button type="button" data-replay class="px-4 py-2 bg-gray-200 hover:bg-gray-300 text-gray-700 rounded-lg text-sm font-semibold transition-colors">Replay</button>
    </div>
</div>
@once
    <link rel="stylesheet" href="{{ asset('css/ship-map.css') }}?v={{ filemtime(public_path('css/ship-map.css')) }}">
    <script defer src="{{ asset('js/ship-map.js') }}?v={{ filemtime(public_path('js/ship-map.js')) }}" data-land="{{ asset('data/land.json') }}"></script>
@endonce
