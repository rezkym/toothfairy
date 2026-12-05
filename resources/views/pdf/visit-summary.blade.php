<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <title>{{ __('medical-records.summary_pdf_document_title', ['name' => $summary['patient_name']]) }}</title>
    {{-- Dokumen cetak monokrom. Warna mentah di sini diizinkan khusus PDF (dompdf tidak mendukung variabel CSS) [D-193]; aturan token berlaku untuk layar aplikasi. --}}
    <style>
        @page { margin: 48px 48px 64px 48px; }
        body { font-family: 'DejaVu Sans', sans-serif; font-size: 11px; line-height: 1.5; color: #000000; }
        h1 { font-size: 18px; margin: 0 0 2px 0; }
        h2 { font-size: 13px; margin: 22px 0 8px 0; padding-bottom: 4px; border-bottom: 1px solid #000000; }
        h3 { font-size: 11px; margin: 0 0 2px 0; color: #444444; }
        .internal { margin: 0 0 14px 0; color: #444444; }
        table { width: 100%; border-collapse: collapse; }
        .identity td { padding: 2px 0; vertical-align: top; }
        .identity .label { width: 120px; color: #444444; }
        .field { margin: 0 0 10px 0; page-break-inside: avoid; }
        .field p { margin: 0; white-space: pre-wrap; }
        .odontogram th, .odontogram td { border: 1px solid #999999; padding: 4px 6px; text-align: left; vertical-align: top; }
        .odontogram th { background-color: #eeeeee; }
        .footer { position: fixed; bottom: -40px; left: 0; right: 0; font-size: 9px; color: #444444; border-top: 1px solid #999999; padding-top: 4px; }
    </style>
</head>
<body>
    <h1>{{ __('medical-records.summary_pdf_title') }}</h1>
    <p class="internal">{{ __('medical-records.summary_pdf_internal') }}</p>

    <table class="identity">
        <tr><td class="label">{{ __('medical-records.summary_pdf_patient') }}</td><td>{{ $summary['patient_name'] }}</td></tr>
        <tr><td class="label">{{ __('medical-records.summary_pdf_medical_record_number') }}</td><td>{{ $summary['medical_record_number'] }}</td></tr>
        <tr><td class="label">{{ __('medical-records.summary_pdf_doctor') }}</td><td>{{ $summary['doctor_name'] }}</td></tr>
        <tr><td class="label">{{ __('medical-records.summary_pdf_branch') }}</td><td>{{ $summary['branch_name'] }}</td></tr>
        <tr><td class="label">{{ __('medical-records.summary_pdf_visit_date') }}</td><td>{{ $summary['visit_date'] }}</td></tr>
    </table>

    <h2>{{ __('medical-records.summary_pdf_medical_record') }}</h2>
    @foreach ($summary['fields'] as $field)
        <div class="field">
            <h3>{{ $field['label'] }}</h3>
            <p>{{ filled($field['value']) ? $field['value'] : __('medical-records.summary_pdf_empty_value') }}</p>
        </div>
    @endforeach

    <h2>{{ __('medical-records.summary_pdf_odontogram') }}</h2>
    @if ($summary['odontogram'] === [])
        <p>{{ __('medical-records.summary_pdf_odontogram_empty') }}</p>
    @else
        <table class="odontogram">
            <thead>
                <tr>
                    <th>{{ __('medical-records.summary_pdf_tooth') }}</th>
                    <th>{{ __('medical-records.summary_pdf_surface') }}</th>
                    <th>{{ __('medical-records.summary_pdf_condition') }}</th>
                    <th>{{ __('medical-records.summary_pdf_note') }}</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($summary['odontogram'] as $entry)
                    <tr>
                        <td>{{ $entry['tooth_number'] }}</td>
                        <td>{{ $entry['surface_label'] }}</td>
                        <td>{{ $entry['condition_label'] }}</td>
                        <td>{{ filled($entry['note']) ? $entry['note'] : __('medical-records.summary_pdf_empty_value') }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    @endif

    <div class="footer">{{ __('medical-records.summary_pdf_printed', ['name' => $summary['printed_by'], 'datetime' => $summary['printed_at']]) }}</div>
</body>
</html>
