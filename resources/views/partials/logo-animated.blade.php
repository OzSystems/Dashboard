{{-- The OzSystems mark, animated: the ring draws in, the servers go in one by one, then each connects: its light flickers
     2 to 5 times, stays on, and its project's name appears. How often and how fast is picked anew on every page load. Only for the homepage; everywhere else uses
     img/brand/ozsystems-mark-on-dark.svg. Styles are .logo-live in site.css. $projects: the first three are the servers,
     from the top. --}}
@php
    $servers = array_slice(array_values($projects), 0, 3);
    $flickers = collect([2 => 1.1, 3 => 1.5, 4 => 1.8, 5 => 2.1])->map(fn ($seconds, $times) => [$times, round($seconds * mt_rand(85, 120) / 100, 2)])->shuffle();
    $up = 4.7; // seconds: once all three are in
@endphp
{{-- Only the letters in the names, so it is a tiny download --}}
<link href="https://fonts.googleapis.com/css2?family=Chakra+Petch:wght@700&display=swap&text={{ rawurlencode(implode('', array_column($servers, 'name'))) }}" rel="stylesheet">
<svg class="logo-live" viewBox="0 0 32 32" aria-hidden="true">
    <g class="ring">
        <path pathLength="1" d="M4.77 10.28A12.6 12.6 0 0 1 22.86 5.43"/>
        <path pathLength="1" d="M16.66 28.58A12.6 12.6 0 0 1 3.42 15.34"/>
        <path pathLength="1" class="teal" d="M26.57 9.14A12.6 12.6 0 0 1 21.72 27.23"/>
    </g>
    @foreach ($servers as $i => $project)
        @php([$y, [$times, $for]] = [[11.95, 16, 20.05][$i], $flickers[$i]])
        <g class="server s{{ $i + 1 }}" style="--light: {{ $project['accent'] }}; --flicker: logo-flicker-{{ $times }}; --up: {{ $up }}s; --for: {{ $for }}s">
            <rect x="10.8" y="{{ $y - 1.45 }}" width="10.4" height="2.9" rx="1.2"/>
            <circle class="hole" cx="13.05" cy="{{ $y }}" r=".8"/>
            <g class="light">
                <circle cx="13.05" cy="{{ $y }}" r="1.35" opacity=".3"/>
                <circle cx="13.05" cy="{{ $y }}" r=".8"/>
            </g>
            <text x="14.8" y="{{ $y + .44 }}">{{ $project['name'] }}</text>
        </g>
        @php($up = round($up + $for + .4, 2))
    @endforeach
</svg>
