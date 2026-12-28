/* Inline so the same typography is available to PDF rendering without HTTP. */
body{background:#f5f4ef;color:#233a31;font-size:15px;line-height:1.65}
.head{border-color:#245443}.company,.grand{color:#245443}
.company small,.address,.muted,.label,.doc-number,.signatures,.foot,td small{color:#52635a}
.company small,.label,.foot{font-size:12px}.address,.doc-number,.signatures{font-size:14px}
th{background:#eff3eb;color:#233a31;font-size:13px}td,.report-sheet td{font-size:14px}
.note{background:#f0f3eb;color:#52635a;border-color:#245443;font-size:14px}
.signatures strong{font-size:14px}.watermark{font-size:13px;color:#805400}
.print-controls{flex-wrap:wrap}.print-controls button,.print-controls a{font-size:18px;min-height:50px;background:#245443}
.print-controls a{color:#245443;background:#fffefb;border:1px solid #dce1d9}
.print-controls button:focus-visible,.print-controls a:focus-visible{outline:3px solid #b28b35;outline-offset:3px}
@media print{body,.report-sheet{font-size:13px}td,.report-sheet td{font-size:12px}th{font-size:11px}.head,table,.total-row{break-inside:auto}.head,tr,.signatures{break-inside:avoid}thead{display:table-header-group}}
.delivery-signatures{display:table;table-layout:fixed;break-inside:avoid;page-break-inside:avoid}
.delivery-signatures th,.delivery-signatures td{border:1px solid #dce1d9;vertical-align:top;overflow-wrap:anywhere;word-wrap:break-word}
.delivery-signatures th[scope="col"]{width:34%}
.signature-space{display:block;height:54px;margin:4px 0 8px;border-bottom:1px solid #52635a}

.document-logo{width:28px;height:28px;vertical-align:middle}.doc-number{overflow-wrap:anywhere;word-wrap:break-word}
@media screen and (max-width:480px){.delivery-signatures th,.delivery-signatures td{padding:8px 5px;font-size:11px}}
