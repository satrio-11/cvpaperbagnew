/* Shared document letterhead & typography — inline so PDF (Dompdf) renders identically without HTTP. */
body{background:#f5f4ef;color:#233a31;font-size:14px;line-height:1.6}
.letterhead{border-bottom:2px solid #245443;padding-bottom:14px;margin-bottom:22px}
.letterhead-table{width:100%;border-collapse:collapse;margin:0}
.letterhead-table td{border:0;padding:0;vertical-align:middle;background:transparent}
.letterhead-logo-cell{width:68px;padding-right:12px!important}
.document-logo{display:block;height:54px;width:auto;max-width:62px;object-fit:contain}
.letterhead-company-cell{padding-right:16px!important}
.letterhead-doc-cell{text-align:right;vertical-align:middle;width:36%}
.company{font-size:19px;font-weight:700;letter-spacing:-.2px;color:#245443;line-height:1.2}
.address{color:#52635a;font-size:12px;line-height:1.45;margin-top:3px;max-width:360px}
.doc-type{font-size:18px;font-weight:700;color:#233a31;line-height:1.2;text-transform:uppercase;letter-spacing:.3px}
.doc-number{display:block;font-size:12.5px;color:#52635a;font-weight:600;margin-top:4px;overflow-wrap:anywhere;word-wrap:break-word}
.grand{color:#245443}
.company small,.muted,.label,.signatures,.foot,td small{color:#52635a}
.label,.foot{font-size:11px}
.signatures{font-size:12.5px}
th{background:#eff3eb;color:#233a31;font-size:11.5px;border-bottom:1px solid #c9d5cd}
td,.report-sheet td{font-size:13px;color:#233a31}
.note{background:#f4f7f2;color:#3f5248;border-color:#245443;font-size:12.5px}
.signatures strong{font-size:13px;color:#233a31}
.watermark{font-size:12px;color:#805400}
.print-controls{flex-wrap:wrap}
.print-controls button,.print-controls a{font-size:14px;min-height:42px;background:#245443;display:inline-flex;align-items:center}
.print-controls a{color:#245443;background:#fff;border:1px solid #cdd8d1}
.print-controls button:focus-visible,.print-controls a:focus-visible{outline:3px solid #b28b35;outline-offset:3px}
.delivery-signatures{display:table;table-layout:fixed;width:100%;margin-top:24px;break-inside:avoid;page-break-inside:avoid}
.delivery-signatures th,.delivery-signatures td{border:1px solid #dce3dd;vertical-align:top;overflow-wrap:anywhere;word-wrap:break-word;padding:10px}
.delivery-signatures th{background:#eff3eb;color:#233a31;font-size:11px;text-align:center}
.delivery-signatures td{background:#fff;font-size:12px;text-align:left}
.delivery-signatures th[scope="col"]{width:34%}
.signature-space{display:block;height:54px;margin:4px 0 8px;border-bottom:1px solid #72857a;text-align:center;line-height:54px}
.signature-space img{max-height:48px;max-width:155px;vertical-align:bottom}
h3{font-size:13.5px;color:#245443;margin:18px 0 6px}
@media print{
    body,.report-sheet{font-size:12px}
    td,.report-sheet td{font-size:11.5px}
    th{font-size:10.5px}
    .company{font-size:17px}
    .doc-type{font-size:16px}
    .letterhead,.head,tr,.signatures,.delivery-signatures{break-inside:avoid;page-break-inside:avoid}
    thead{display:table-header-group}
}
@media screen and (max-width:600px){
    .letterhead-table,.letterhead-table tbody,.letterhead-table tr,.letterhead-table td{display:block;width:auto!important;text-align:left!important}
    .letterhead-logo-cell{padding:0 0 8px!important}
    .letterhead-doc-cell{margin-top:10px}
    .delivery-signatures th,.delivery-signatures td{padding:8px 5px;font-size:11px}
}
