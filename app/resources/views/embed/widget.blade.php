<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>{{ $title }} - {{ $region }}</title>
    <style>
        :root {
            --bg: #ffffff;
            --surface: #f8fafc;
            --ink: #0f172a;
            --muted: #475569;
            --subtle: #64748b;
            --border: #e2e8f0;
            --accent: #1d4ed8;
        }
        * { box-sizing: border-box; }
        body {
            margin: 0;
            padding: 0;
            background: var(--bg);
            color: var(--ink);
            font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif;
            font-size: 14px;
            line-height: 1.5;
        }
        .widget {
            border: 1px solid var(--border);
            border-radius: 10px;
            overflow: hidden;
            background: var(--bg);
        }
        .widget-header {
            padding: 12px 16px;
            background: var(--surface);
            border-bottom: 1px solid var(--border);
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 8px;
        }
        .widget-title {
            margin: 0;
            font-size: 14px;
            font-weight: 700;
            color: var(--ink);
        }
        .widget-badge {
            font-size: 11px;
            font-weight: 600;
            color: var(--accent);
            background: #eff6ff;
            border: 1px solid #bfdbfe;
            padding: 2px 8px;
            border-radius: 999px;
            white-space: nowrap;
        }
        .widget-list {
            list-style: none;
            margin: 0;
            padding: 0;
        }
        .widget-item {
            padding: 12px 16px;
            border-bottom: 1px solid var(--border);
        }
        .widget-item:last-child {
            border-bottom: none;
        }
        .widget-link {
            text-decoration: none;
            color: var(--ink);
            font-weight: 600;
            display: block;
            margin-bottom: 2px;
        }
        .widget-link:hover {
            color: var(--accent);
            text-decoration: underline;
        }
        .widget-sub {
            margin: 0 0 4px;
            font-size: 12.5px;
            color: var(--muted);
        }
        .widget-meta {
            font-size: 11.5px;
            color: var(--subtle);
            font-variant-numeric: tabular-nums;
        }
        .widget-empty {
            padding: 24px 16px;
            text-align: center;
            color: var(--subtle);
            font-size: 13px;
        }
        .widget-footer {
            padding: 10px 16px;
            background: var(--surface);
            border-top: 1px solid var(--border);
            display: flex;
            justify-content: space-between;
            align-items: center;
            font-size: 12px;
            color: var(--subtle);
        }
        .widget-footer a {
            color: var(--accent);
            text-decoration: none;
            font-weight: 600;
        }
        .widget-footer a:hover {
            text-decoration: underline;
        }
    </style>
</head>
<body>
    <div class="widget">
        <div class="widget-header">
            <h1 class="widget-title">{{ $title }}</h1>
            <span class="widget-badge">{{ $region }}</span>
        </div>

        @if(count($items) > 0)
            <ul class="widget-list">
                @foreach($items as $item)
                    <li class="widget-item">
                        <a class="widget-link" href="{{ $item['url'] }}" target="_blank" rel="noopener noreferrer">
                            {{ $item['title'] }}
                        </a>
                        @if(!empty($item['subtitle']))
                            <p class="widget-sub">{{ $item['subtitle'] }}</p>
                        @endif
                        @if(!empty($item['meta']))
                            <div class="widget-meta">{{ $item['meta'] }}</div>
                        @endif
                    </li>
                @endforeach
            </ul>
        @else
            <div class="widget-empty">Belum ada data yang dipublikasikan.</div>
        @endif

        <div class="widget-footer">
            <span>Sumber resmi: {{ appProfile()->app_name ?: 'Kecamatan SAE' }}</span>
            <a href="{{ $moreUrl }}" target="_blank" rel="noopener noreferrer">Lihat selengkapnya &rarr;</a>
        </div>
    </div>
</body>
</html>
