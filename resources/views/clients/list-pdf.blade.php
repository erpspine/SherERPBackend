<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Client Report</title>
    <style>
        @page { margin: 10mm; }
        * { box-sizing: border-box; }
        body { margin: 0; font-family: DejaVu Sans, sans-serif; color: #1f2a2a; font-size: 10px; background: #ececec; }
        .sheet { width: 100%; min-height: 740px; background: #fff; border: 1px solid #d6d6d6; }
        .top-band { height: 10px; background: #c9a236; border-bottom: 2px solid #e5252a; }
        .content { padding: 16px 18px; }
        .header, .summary, .report { width: 100%; border-collapse: collapse; }
        .header { margin-bottom: 14px; } .header td { vertical-align: top; }
        .logo { width: 110px; max-height: 110px; object-fit: contain; }
        .brand-title { font-size: 22px; font-weight: 800; color: #32595a; letter-spacing: .6px; }
        .brand-tagline { margin-top: 5px; font-size: 10.5px; color: #e5252a; font-style: italic; font-weight: 700; }
        .doc-heading { margin-top: 10px; display: inline-block; font-size: 11px; font-weight: 700; color: #fff; background: #32595a; padding: 6px 12px; border-left: 4px solid #c9a236; }
        .contact-line { margin-top: 7px; font-size: 9.5px; color: #5d6b6b; }
        .summary { margin-bottom: 10px; } .summary td { border: 1px solid #d6d6d6; padding: 8px 10px; background: #f8f8f8; font-size: 10px; }
        .label { font-weight: 700; color: #32595a; }
        .section-title { margin: 12px 0 8px; padding: 6px 9px; background: #f8f8f8; border: 1px solid #d6d6d6; border-left: 4px solid #c9a236; font-weight: 700; color: #32595a; }
        .report th, .report td { border: 1px solid #c0c0c0; padding: 6px; vertical-align: top; word-break: break-word; }
        .report th { background: #f4efe3; color: #32595a; font-weight: 700; text-align: left; }
    </style>
</head>
<body>
<div class="sheet">
    <div class="top-band"></div>
    <div class="content">
        <table class="header"><tr>
            <td style="width:70%;">
                <div class="brand-title">{{ strtoupper($company['name'] ?? config('app.name')) }}</div>
                <div class="brand-tagline">Conquer the wild</div>
                <div class="doc-heading">CLIENT REPORT</div>
                <div class="contact-line">{{ $company['address'] ?? '' }}{{ !empty($company['phone']) ? ' | ' . $company['phone'] : '' }}{{ !empty($company['email']) ? ' | ' . $company['email'] : '' }}{{ !empty($company['tax_registration_number']) ? ' | TIN: ' . $company['tax_registration_number'] : '' }}</div>
            </td>
            <td style="width:30%;text-align:right;">@if (!empty($logoDataUri))<img src="{{ $logoDataUri }}" class="logo" alt="Logo">@endif</td>
        </tr></table>
        <table class="summary"><tr>
            <td><span class="label">Generated At:</span> {{ $generatedAt }}</td>
            <td><span class="label">Search:</span> {{ $searchTerm !== '' ? $searchTerm : 'All' }}</td>
            <td><span class="label">Records:</span> {{ count($rows) }}</td>
        </tr></table>
        <div class="section-title">Client Summary</div>
        <table class="report">
            <thead><tr><th style="width:16%;">Name</th><th style="width:18%;">Company</th><th style="width:14%;">Phone</th><th style="width:19%;">Email</th><th style="width:18%;">Address</th><th style="width:8%;">Quotes</th><th style="width:7%;">Since</th></tr></thead>
            <tbody>
            @forelse ($rows as $row)
                <tr><td>{{ $row['name'] ?: '-' }}</td><td>{{ $row['company'] ?: '-' }}</td><td>{{ $row['phone'] ?: '-' }}</td><td>{{ $row['email'] ?: '-' }}</td><td>{{ $row['address'] ?: '-' }}</td><td>{{ $row['totalQuotations'] ?? 0 }}</td><td>{{ !empty($row['createdAt']) ? \Illuminate\Support\Carbon::parse($row['createdAt'])->format('d/m/Y') : '-' }}</td></tr>
            @empty
                <tr><td colspan="7">No clients found.</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
</div>
</body>
</html>
