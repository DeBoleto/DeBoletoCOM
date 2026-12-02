@php
    $glyphs = [
        '0' => ['01110', '10001', '10011', '10101', '11001', '10001', '01110'],
        '3' => ['11110', '00001', '00001', '01110', '00001', '00001', '11110'],
        '4' => ['00010', '00110', '01010', '10010', '11111', '00010', '00010'],
        '5' => ['11111', '10000', '11110', '00001', '00001', '10001', '01110'],
    ];
    $palette = [
        'brand' => ['#4ecba0', 'rgba(78, 203, 160, 0.55)', 'rgba(78, 203, 160, 0.09)'],
        'danger' => ['#ef4444', 'rgba(239, 68, 68, 0.55)', 'rgba(239, 68, 68, 0.08)'],
        'warning' => ['#f59e0b', 'rgba(245, 158, 11, 0.55)', 'rgba(245, 158, 11, 0.08)'],
    ][$tone] ?? null;
    $palette ??= ['#4ecba0', 'rgba(78, 203, 160, 0.55)', 'rgba(78, 203, 160, 0.09)'];
    $digits = str_split($code);
    $margin = 2;
    $width = count($digits) * 5 + count($digits) - 1;
    $cols = $width + $margin * 2;
    $rows = 7 + $margin * 2;
    $lit = [];
    foreach ($digits as $index => $digit) {
        foreach ($glyphs[$digit] as $row => $line) {
            foreach (str_split($line) as $col => $on) {
                if ($on === '1') {
                    $lit[($row + $margin).':'.($margin + $index * 6 + $col)] = true;
                }
            }
        }
    }
@endphp
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title>{{ $title }} — DeBoleto</title>
    @include('partials.favicons')
    <style>
        :root {
            --bg: #0a0a0f;
            --surface: #111118;
            --border: rgba(255, 255, 255, 0.08);
            --border-strong: rgba(255, 255, 255, 0.15);
            --text: #f0f0f8;
            --text-2: #9898b8;
            --text-3: #5a5a78;
            --brand: #4ecba0;
            --accent: #22c55e;
            --lit: {{ $palette[0] }};
            --lit-glow: {{ $palette[1] }};
            --cols: {{ $cols }};
            --sweep: 1400ms;
        }

        *, *::before, *::after { box-sizing: border-box; }

        html, body { height: 100%; }

        body {
            margin: 0;
            min-height: 100dvh;
            display: flex;
            flex-direction: column;
            background:
                radial-gradient(ellipse 70% 45% at 50% 0%, {{ $palette[2] }}, transparent 70%),
                var(--bg);
            color: var(--text);
            font-family: "Inter", system-ui, -apple-system, "Segoe UI", sans-serif;
            -webkit-font-smoothing: antialiased;
        }

        .top {
            padding: 20px clamp(16px, 4vw, 40px);
        }

        .top a { display: inline-block; border-radius: 8px; }

        .top img { display: block; height: 30px; width: auto; }

        main {
            flex: 1;
            display: flex;
            flex-direction: column;
            align-items: center;
            justify-content: center;
            gap: clamp(28px, 5vh, 44px);
            padding: 12px 16px 56px;
            text-align: center;
        }

        .venue {
            width: min(100%, 560px);
            margin: 0;
        }

        .stage {
            position: relative;
            width: 58%;
            height: 30px;
            margin: 0 auto clamp(18px, 3vw, 26px);
            border: 1px solid var(--border-strong);
            border-bottom: 0;
            border-radius: 50% 50% 0 0 / 100% 100% 0 0;
            background: linear-gradient(to bottom, rgba(255, 255, 255, 0.06), transparent);
        }

        .stage span {
            position: absolute;
            inset: 9px 0 0;
            color: var(--text-3);
            font-size: 11px;
            font-weight: 600;
            letter-spacing: 0.04em;
        }

        .seats {
            position: relative;
            display: grid;
            grid-template-columns: repeat(var(--cols), 1fr);
            gap: clamp(3px, 0.9vw, 6px);
            overflow: hidden;
            padding: 2px;
        }

        .seat {
            aspect-ratio: 1;
            border-radius: 38% 38% 22% 22%;
            background: rgba(255, 255, 255, 0.06);
        }

        .seat.on {
            animation: light 420ms ease-out both;
            animation-delay: calc(var(--c) * (var(--sweep) / var(--cols)));
        }

        .seat.on.flicker {
            animation:
                light 420ms ease-out both,
                flicker 3.2s steps(1) infinite;
            animation-delay:
                calc(var(--c) * (var(--sweep) / var(--cols))),
                calc(var(--sweep) + var(--f) * 0.7s);
        }

        .scan {
            position: absolute;
            top: 0;
            bottom: 0;
            left: 0;
            width: 2px;
            background: #b9f5dd;
            box-shadow: 0 0 14px 2px var(--brand), -40px 0 40px rgba(78, 203, 160, 0.18);
            opacity: 0;
            animation: scan var(--sweep) linear 120ms both;
            pointer-events: none;
        }

        @keyframes light {
            from { background: rgba(255, 255, 255, 0.06); box-shadow: none; transform: scale(1); }
            60% { background: #ffffff; box-shadow: 0 0 16px var(--lit-glow); transform: scale(1.12); }
            to { background: var(--lit); box-shadow: 0 0 10px var(--lit-glow); transform: scale(1); }
        }

        @keyframes flicker {
            0%, 100% { opacity: 1; }
            4% { opacity: 0.25; }
            7% { opacity: 1; }
            9% { opacity: 0.4; }
            12% { opacity: 1; }
        }

        @keyframes scan {
            0% { opacity: 1; left: 0; }
            92% { opacity: 1; }
            100% { opacity: 0; left: 100%; }
        }

        .copy {
            max-width: 34rem;
            animation: rise 500ms ease-out calc(var(--sweep) * 0.55) both;
        }

        h1 {
            margin: 0;
            font-size: clamp(1.6rem, 1.1rem + 2.2vw, 2.4rem);
            font-weight: 800;
            line-height: 1.15;
            letter-spacing: -0.02em;
        }

        .copy p {
            margin: 14px auto 0;
            max-width: 30rem;
            color: var(--text-2);
            font-size: 1rem;
            line-height: 1.6;
        }

        .actions {
            display: flex;
            flex-wrap: wrap;
            justify-content: center;
            gap: 12px;
            margin-top: 28px;
        }

        .btn {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            min-height: 46px;
            padding: 0 22px;
            border-radius: 999px;
            border: 1px solid var(--border-strong);
            background: transparent;
            color: var(--text);
            font: inherit;
            font-size: 0.95rem;
            font-weight: 700;
            text-decoration: none;
            cursor: pointer;
            transition: background-color 160ms ease, border-color 160ms ease, transform 160ms ease;
        }

        .btn:hover { border-color: rgba(255, 255, 255, 0.35); background: rgba(255, 255, 255, 0.04); }

        .btn:active { transform: translateY(1px); }

        .btn--primary {
            border-color: transparent;
            background: var(--brand);
            color: #06140f;
        }

        .btn--primary:hover { background: var(--accent); border-color: transparent; }

        .btn:focus-visible,
        .top a:focus-visible {
            outline: 2px solid var(--brand);
            outline-offset: 3px;
        }

        footer {
            padding: 0 16px 24px;
            color: var(--text-3);
            font-size: 0.8rem;
            text-align: center;
        }

        @keyframes rise {
            from { opacity: 0; transform: translateY(10px); }
            to { opacity: 1; transform: none; }
        }

        @media (prefers-reduced-motion: reduce) {
            .seat.on,
            .seat.on.flicker {
                animation: none;
                background: var(--lit);
                box-shadow: 0 0 10px var(--lit-glow);
            }

            .scan { display: none; }

            .copy { animation: none; }
        }
    </style>
</head>
<body>
    <header class="top">
        <a href="{{ url('/') }}" aria-label="DeBoleto, ir al inicio">
            <img src="{{ asset('logo_blanco.png') }}" alt="DeBoleto" width="120" height="30">
        </a>
    </header>

    <main>
        <figure class="venue" role="img" aria-label="Error {{ $code }}">
            <div class="stage" aria-hidden="true"><span>Escenario</span></div>
            <div class="seats" aria-hidden="true">
                @php $flick = 0; @endphp
                @for ($r = 0; $r < $rows; $r++)
                    @for ($c = 0; $c < $cols; $c++)
                        @php
                            $on = isset($lit["{$r}:{$c}"]);
                            $flickers = $on && $tone === 'danger' && (($r * 7 + $c * 3) % 9 === 0);
                        @endphp
                        <span class="seat{{ $on ? ' on' : '' }}{{ $flickers ? ' flicker' : '' }}" @if ($on) style="--c: {{ $c }};{{ $flickers ? ' --f: '.($flick++).';' : '' }}" @endif></span>
                    @endfor
                @endfor
                <span class="scan"></span>
            </div>
        </figure>

        <div class="copy">
            <h1>{{ $title }}</h1>
            <p>{{ $message }}</p>
            <div class="actions">
                @foreach ($actions as $action)
                    @if (! empty($action['reload']))
                        <button type="button" class="btn{{ ! empty($action['primary']) ? ' btn--primary' : '' }}" onclick="window.location.reload()">{{ $action['label'] }}</button>
                    @else
                        <a class="btn{{ ! empty($action['primary']) ? ' btn--primary' : '' }}" href="{{ $action['href'] }}">{{ $action['label'] }}</a>
                    @endif
                @endforeach
            </div>
        </div>
    </main>

    <footer>Error {{ $code }}</footer>
</body>
</html>
