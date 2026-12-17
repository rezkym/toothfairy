<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <title>{{ __('reports.title') }}</title>
    {{-- Dokumen cetak monokrom. Warna mentah di sini diizinkan khusus PDF (dompdf tidak mendukung variabel CSS) [D-193]; aturan token berlaku untuk layar aplikasi. --}}
    <style>
        @page { margin: 48px 48px 64px 48px; }
        body { font-family: 'DejaVu Sans', sans-serif; font-size: 11px; line-height: 1.5; color: #000000; }
        h1 { font-size: 18px; margin: 0 0 2px 0; }
        h2 { font-size: 13px; margin: 22px 0 8px 0; padding-bottom: 4px; border-bottom: 1px solid #000000; }
        .internal { margin: 0 0 14px 0; color: #444444; }
        .note { margin: 6px 0 0 0; color: #444444; }
        table { width: 100%; border-collapse: collapse; page-break-inside: avoid; }
        td { border: 1px solid #999999; padding: 4px 6px; vertical-align: top; }
        td.number { width: 90px; text-align: right; }
        .footer { position: fixed; bottom: -40px; left: 0; right: 0; font-size: 9px; color: #444444; border-top: 1px solid #999999; padding-top: 4px; }
    </style>
</head>
<body>
    <h1>{{ __('reports.title') }}</h1>
    <p class="internal">{{ __('reports.internal') }}</p>

    @foreach ($sections as $section)
        <h2>{{ $section['title'] }}</h2>
        <table>
            <tbody>
                @foreach ($section['rows'] as [$label, $value])
                    <tr>
                        <td>{{ $label }}</td>
                        @if (is_int($value))
                            <td class="number">{{ number_format($value, 0, ',', '.') }}</td>
                        @elseif (($section['numeric'] ?? false) && is_string($value))
                            <td class="number">{{ $value }}</td>
                        @else
                            <td>{{ $value }}</td>
                        @endif
                    </tr>
                @endforeach
            </tbody>
        </table>
        @if (! empty($section['note']))
            <p class="note">{{ $section['note'] }}</p>
        @endif
    @endforeach

    <div class="footer">{{ __('reports.footer', ['name' => $created_by, 'datetime' => $created_at]) }}</div>
</body>
</html>
