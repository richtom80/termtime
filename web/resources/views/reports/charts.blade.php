@php
    // Daily stacked columns: recorded (green) + adjusted (amber) + rounding added (hatched), billable on the axis.
    $n = max(1, count($daily));
    $W = 720; $H = 190; $L = 36; $B = 22; $T = 8; $R = 4;
    $peak = max(3600, collect($daily)->max('seconds') ?? 0);
    $step = $peak <= 4 * 3600 ? 3600 : ($peak <= 12 * 3600 ? 3 * 3600 : ($peak <= 40 * 3600 ? 10 * 3600 : 40 * 3600));
    $top = (int) (ceil($peak / $step) * $step);
    $plotH = $H - $T - $B; $plotW = $W - $L - $R;
    $slot = $plotW / $n; $bw = max(1.5, min(28, $slot * 0.68));
    $y = fn (int $s) => $T + $plotH - ($s / $top) * $plotH;
    $hLabel = fn (int $s) => intdiv($s, 3600).'h';
    $every = max(1, (int) ceil($n / 8));
    $anyDaily = collect($daily)->sum('seconds') > 0;

    // Share donut.
    $shareTotal = max(1, array_sum(array_column($share, 'seconds')));
    $C = 2 * M_PI * 38; $acc = 0;
    $hmS = fn (int $s) => intdiv(intdiv($s + 30, 60), 60).':'.sprintf('%02d', intdiv($s + 30, 60) % 60);
@endphp
<div class="grid gap-4 lg:grid-cols-3">
    <section class="card p-4 lg:col-span-2" aria-labelledby="ch-days">
        <div class="mb-2 flex items-baseline justify-between">
            <h2 id="ch-days" class="font-medium">Time by day</h2>
            <p class="flex items-center gap-3 text-xs text-mute">
                <span class="inline-flex items-center gap-1.5"><span class="inline-block h-2 w-2 rounded-full bg-prompt"></span>recorded</span>
                <span class="inline-flex items-center gap-1.5"><span class="inline-block h-2 w-2 rounded-full bg-clock"></span>adjusted</span>
                <span class="inline-flex items-center gap-1.5"><span class="inline-block h-2 w-2 rounded-full border border-faint"></span>rounding</span>
            </p>
        </div>
        @if ($anyDaily)
        <svg viewBox="0 0 {{ $W }} {{ $H }}" class="h-auto w-full" role="img" aria-label="Billable time per day, stacked by recorded, adjusted and rounding">
            <defs>
                <pattern id="rnd" width="4" height="4" patternUnits="userSpaceOnUse" patternTransform="rotate(45)">
                    <rect width="2" height="4" fill="rgb(var(--c-faint) / .6)"/>
                </pattern>
            </defs>
            @for ($t = 0; $t <= $top; $t += $step)
                <line x1="{{ $L }}" x2="{{ $W - $R }}" y1="{{ $y($t) }}" y2="{{ $y($t) }}" stroke="rgb(var(--c-line))" stroke-width="1" @if($t > 0) stroke-dasharray="2 3" @endif/>
                <text x="{{ $L - 6 }}" y="{{ $y($t) + 3 }}" text-anchor="end" class="num" font-size="10" fill="rgb(var(--c-faint))">{{ $hLabel($t) }}</text>
            @endfor
            @foreach ($daily as $i => $d)
                @php
                    $adj = min(max($d['ledger_seconds'], 0), $d['real_seconds']);
                    $rec = $d['real_seconds'] - $adj;
                    $rnd = max(0, $d['seconds'] - $d['real_seconds']);
                    $x = $L + $i * $slot + ($slot - $bw) / 2;
                    $yRec = $y($rec); $yAdj = $y($rec + $adj); $yRnd = $y($rec + $adj + $rnd);
                @endphp
                <g data-day="{{ $d['date'] }}">
                    <title>{{ $d['date'] }}: {{ $hmS($d['seconds']) }} billable ({{ $hmS($d['real_seconds']) }} real)</title>
                    <rect x="{{ $x }}" y="{{ $T }}" width="{{ $bw }}" height="{{ $plotH }}" fill="transparent"/>
                    @if ($rec > 0)<rect x="{{ $x }}" y="{{ $yRec }}" width="{{ $bw }}" height="{{ $y(0) - $yRec }}" rx="1.5" fill="rgb(var(--c-prompt))"/>@endif
                    @if ($adj > 0)<rect x="{{ $x }}" y="{{ $yAdj }}" width="{{ $bw }}" height="{{ $yRec - $yAdj }}" fill="rgb(var(--c-clock))"/>@endif
                    @if ($rnd > 0)<rect x="{{ $x }}" y="{{ $yRnd }}" width="{{ $bw }}" height="{{ $yAdj - $yRnd }}" fill="url(#rnd)" stroke="rgb(var(--c-faint) / .7)" stroke-width=".75"/>@endif
                    @if ($i % $every === 0 || $i === $n - 1)
                        <text x="{{ $x + $bw / 2 }}" y="{{ $H - 6 }}" text-anchor="middle" class="num" font-size="10" fill="rgb(var(--c-faint))">{{ \Illuminate\Support\Str::after($d['date'], '-') }}</text>
                    @endif
                </g>
            @endforeach
        </svg>
        @else
            <p class="flex h-40 items-center justify-center text-mute">No time to chart in this range.</p>
        @endif
    </section>

    <section class="card p-4" aria-labelledby="ch-share">
        <h2 id="ch-share" class="mb-2 font-medium">Share of billable time</h2>
        @if ($share)
            <div class="flex items-center gap-4">
                <svg viewBox="0 0 100 100" class="h-28 w-28 shrink-0 -rotate-90" role="img" aria-label="Share of billable time by {{ $view === 'clients' ? 'client' : ($view === 'people' ? 'person' : 'project') }}">
                    <circle cx="50" cy="50" r="38" fill="none" stroke="rgb(var(--c-raised))" stroke-width="14"/>
                    @foreach ($share as $i => $s)
                        @php $len = $s['seconds'] / $shareTotal * $C; @endphp
                        <circle cx="50" cy="50" r="38" fill="none" stroke="rgb(var(--c-s{{ min($i + 1, 7) }}))" stroke-width="14"
                                stroke-dasharray="{{ max(0, $len - 1.2) }} {{ $C - max(0, $len - 1.2) }}" stroke-dashoffset="{{ -$acc }}"><title>{{ $s['name'] }}: {{ $hmS($s['seconds']) }}</title></circle>
                        @php $acc += $len; @endphp
                    @endforeach
                </svg>
                <ul class="min-w-0 flex-1 space-y-1.5 text-sm">
                    @foreach ($share as $i => $s)
                        <li class="flex items-center gap-2">
                            <span class="inline-block h-2.5 w-2.5 shrink-0 rounded-sm" style="background: rgb(var(--c-s{{ min($i + 1, 7) }}))"></span>
                            <span class="min-w-0 flex-1 truncate" title="{{ $s['name'] }}">{{ $s['name'] }}</span>
                            <span class="num text-mute">{{ round($s['seconds'] / $shareTotal * 100) }}%</span>
                        </li>
                    @endforeach
                </ul>
            </div>
        @else
            <p class="flex h-28 items-center justify-center text-mute">No time to chart in this range.</p>
        @endif
    </section>
</div>
