<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>{{ $report['title'] }}</title>
    <style>
        @page { margin: 24px 18px 32px; }

        body {
            font-family: DejaVu Sans, sans-serif;
            font-size: 10px;
            color: #18181b;
            margin: 0;
        }

        .masthead {
            display: table;
            width: 100%;
            border-bottom: 2px solid #18181b;
            padding-bottom: 8px;
            margin-bottom: 14px;
        }

        .masthead-left { display: table-cell; vertical-align: top; }
        .masthead-right { display: table-cell; vertical-align: top; text-align: right; }

        .business-name {
            font-size: 15px;
            font-weight: bold;
            letter-spacing: -0.2px;
        }

        .business-meta { font-size: 9px; color: #52525b; }

        .report-title {
            font-size: 12px;
            font-weight: bold;
            text-transform: uppercase;
            letter-spacing: 0.6px;
        }

        .meta-grid {
            display: table;
            width: 100%;
            margin-bottom: 16px;
        }

        .meta-row { display: table-row; }
        .meta-key { display: table-cell; width: 90px; color: #52525b; padding: 1px 0; }
        .meta-value { display: table-cell; padding: 1px 0; }

        h2.section {
            font-size: 10px;
            font-weight: bold;
            text-transform: uppercase;
            letter-spacing: 0.5px;
            margin: 16px 0 6px;
            padding-bottom: 3px;
            border-bottom: 1px solid #e4e4e7;
        }

        table.data {
            width: 100%;
            border-collapse: collapse;
        }

        table.data th {
            background: #f4f4f5;
            border: 1px solid #d4d4d8;
            padding: 5px 6px;
            text-align: left;
            font-size: 8.5px;
            text-transform: uppercase;
            letter-spacing: 0.4px;
            color: #3f3f46;
        }

        table.data td {
            border: 1px solid #e4e4e7;
            padding: 4px 6px;
        }

        table.data tr.totals td {
            background: #fafafa;
            font-weight: bold;
            border-top: 1.5px solid #a1a1aa;
        }

        .num { text-align: right; white-space: nowrap; }
        .muted { color: #71717a; }
        .empty { padding: 10px 0; color: #71717a; font-style: italic; }

        .footer {
            position: fixed;
            bottom: -14px;
            left: 0;
            right: 0;
            border-top: 1px solid #e4e4e7;
            padding-top: 4px;
            font-size: 8px;
            color: #71717a;
            display: table;
            width: 100%;
        }

        .footer-left { display: table-cell; }
        .footer-right { display: table-cell; text-align: right; }
    </style>
</head>
<body>
    <div class="masthead">
        <div class="masthead-left">
            <div class="business-name">{{ $business->name }}</div>
            <div class="business-meta">
                @if($business->address){{ $business->address }}@endif
                @if($business->phone) &middot; {{ $business->phone }}@endif
                @if($business->email) &middot; {{ $business->email }}@endif
            </div>
        </div>
        <div class="masthead-right">
            <div class="report-title">{{ $report['title'] }}</div>
        </div>
    </div>

    <div class="meta-grid">
        @foreach($meta as $label => $value)
            <div class="meta-row">
                <div class="meta-key">{{ $label }}</div>
                <div class="meta-value">{{ $value }}</div>
            </div>
        @endforeach
    </div>

    @foreach($report['sections'] as $section)
        @if(! empty($section['heading']))
            <h2 class="section">{{ $section['heading'] }}</h2>
        @endif

        <table class="data">
            <thead>
                <tr>
                    @foreach($section['columns'] as $index => $column)
                        <th class="{{ $index > 0 ? 'num' : '' }}">{{ $column }}</th>
                    @endforeach
                </tr>
            </thead>
            <tbody>
                @forelse($section['rows'] as $row)
                    <tr>
                        @foreach($row as $index => $cell)
                            <td class="{{ $index > 0 ? 'num' : '' }}">{{ $cell }}</td>
                        @endforeach
                    </tr>
                @empty
                    <tr>
                        <td colspan="{{ count($section['columns']) }}" class="empty">No records for this period.</td>
                    </tr>
                @endforelse

                @if(! empty($section['totals']))
                    <tr class="totals">
                        @foreach($section['totals'] as $index => $cell)
                            <td class="{{ $index > 0 ? 'num' : '' }}">{{ $cell }}</td>
                        @endforeach
                    </tr>
                @endif
            </tbody>
        </table>
    @endforeach

    <div class="footer">
        <div class="footer-left">{{ $business->name }} &middot; {{ $report['title'] }}</div>
        <div class="footer-right">Generated {{ $generatedAt->format('d/m/Y H:i') }}</div>
    </div>
</body>
</html>
