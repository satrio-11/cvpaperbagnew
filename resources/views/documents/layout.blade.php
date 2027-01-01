<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>@yield('document-title', 'Dokumen') · {{ App\Support\Settings::get('company_name', 'CV Paperbag Abadi') }}</title>
    <style>
        *{box-sizing:border-box}
        body{background:#f5f4ef;color:#233a31;font:14px/1.6 "Segoe UI",Arial,sans-serif;margin:0}
        .sheet{max-width:840px;min-height:1000px;padding:48px 50px;margin:28px auto;background:#fff;border:1px solid #e3e8e2;box-shadow:0 6px 28px rgba(24,48,38,.06)}
        .meta{display:flex;justify-content:space-between;margin:0 0 22px;gap:28px}
        .meta strong{display:block;margin:3px 0;color:#233a31}
        .muted{color:#52635a}
        .label{font-size:11px;text-transform:uppercase;letter-spacing:.7px;color:#5f7067}
        table{width:100%;border-collapse:collapse;margin:18px 0}
        th{text-align:left;font-size:11px;text-transform:uppercase;letter-spacing:.45px;background:#eff3eb;color:#233a31;padding:10px 9px;border-bottom:1px solid #c9d5cd}
        td{padding:11px 9px;border-bottom:1px solid #e6ece7;font-size:13px;color:#233a31}
        td small{display:block;color:#52635a}
        .right{text-align:right}
        .totals{margin-left:auto;max-width:320px;margin-top:10px}
        .total-row{display:flex;justify-content:space-between;padding:7px 9px;border-bottom:1px solid #e6ece7;font-size:13px}
        .grand{font-size:16px;font-weight:700;color:#245443;padding-top:11px}
        .note{margin-top:20px;background:#f4f7f2;border-left:3px solid #245443;padding:12px 14px;color:#3f5248;font-size:12.5px}
        .signatures{display:flex;justify-content:space-around;gap:20px;margin-top:42px;text-align:center;color:#52635a;font-size:12px}
        .signatures strong{display:block;border-top:1px solid #9ab0a3;margin-top:8px;padding-top:6px;font-size:13px;font-weight:600;color:#233a31;min-width:155px}
        .sig-slot{display:block;height:54px;margin-top:8px;line-height:54px}
        .sig-slot img{max-height:50px;max-width:155px;vertical-align:bottom}
        .foot{border-top:1px solid #dce3dd;margin-top:34px;padding-top:12px;color:#66786e;font-size:11px;display:flex;justify-content:space-between;gap:12px}
        .print-controls{display:flex;justify-content:center;gap:12px;margin:20px}
        .print-controls button,.print-controls a{border:0;background:#245443;color:#fff;padding:10px 18px;border-radius:6px;font:14px "Segoe UI",sans-serif;text-decoration:none;cursor:pointer}
        .print-controls a{background:#fff;color:#245443;border:1px solid #d4ded7}
        .report-sheet{max-width:1200px}
        .report-sheet table{font-size:11px}
        .report-sheet td{font-size:11px}
        .summary{display:flex;gap:24px;flex-wrap:wrap}
        .summary>div{padding:10px 0}
        .summary strong{display:block;font-size:18px;color:#245443}
        .watermark{padding:8px 12px;background:#fbf3df;color:#805400;font-size:12px;margin:16px 0}
        @page{size:A4;margin:15mm}
        @media print{
            body{background:#fff}
            .sheet{box-shadow:none;border:0;padding:0;margin:0;max-width:none;min-height:auto}
            .print-controls{display:none}
            tr,.signatures,.total-row,.head{break-inside:avoid;page-break-inside:avoid}
            thead{display:table-header-group}
            .foot{margin-top:26px}
        }
        @media(max-width:600px){
            .sheet{padding:22px;margin:10px}
            .meta{flex-wrap:wrap}
            table{display:block;overflow-x:auto}
        }
        @include('documents.readable-style')
    </style>
</head>
<body>
    <div class="print-controls">
        <a href="{{ route('dashboard') }}">Kembali ke aplikasi</a>
        @unless(request()->isMethod('post'))
            <a href="{{ request()->fullUrlWithQuery(['pdf' => 1]) }}">Unduh PDF</a>
        @endunless
        <button type="button" onclick="window.print()">Cetak / Simpan sebagai PDF</button>
    </div>
    <article class="sheet @yield('sheet-class')">
        @include('documents.letterhead', [
            'docTitle' => trim($__env->yieldContent('document-title')),
            'docNumber' => trim($__env->yieldContent('document-number')),
        ])
        @yield('body')
        <footer class="foot">
            <span>Dicetak oleh {{ auth()->user()->name }} · {{ now()->format('d/m/Y H:i') }} WIB</span>
            <span>{{ App\Support\Settings::get('company_name', 'CV Paperbag Abadi') }} · ISCP</span>
        </footer>
    </article>
</body>
</html>
