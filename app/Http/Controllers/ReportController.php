<?php

namespace App\Http\Controllers;

use App\Services\Reports;
use App\Support\Access;
use App\Support\XlsxExporter;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class ReportController extends Controller
{
    public function index(Request $r)
    {
        Gate::authorize('reports.view');
        $d = $r->validate(['module' => ['nullable', Rule::in(array_keys(Access::REPORTS))],
            'from' => 'nullable|date_format:Y-m-d', 'to' => 'nullable|date_format:Y-m-d|after_or_equal:from',
            'type' => 'nullable|in:ready,custom']);
        $modules = Access::reportModules($r->user()->role);
        $module = $r->input('module') ?? $modules[0];
        $from = $d['from'] ?? today()->startOfMonth()->toDateString();
        $to = $d['to'] ?? today()->toDateString();
        if ($to < $from) {
            throw \Illuminate\Validation\ValidationException::withMessages(['to' => 'Tanggal selesai harus sama dengan atau setelah tanggal mulai.']);
        }
        $type = $d['type'] ?? null;
        $data = Reports::data($module, $from, $to, $type);
        if ($r->input('export') === 'xlsx') {
            $binary = XlsxExporter::generate('Laporan '.Access::REPORTS[$module], $data['columns'], $data['rows']->all(), $data['summary']);

            return response($binary, 200, [
                'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
                'Content-Disposition' => 'attachment; filename="laporan-'.$module.'-'.$from.'.xlsx"',
                'Cache-Control' => 'private, no-store',
            ]);
        }
        if ($r->input('export') === 'csv') {
            return response()->streamDownload(function () use ($data) {
                $f = fopen('php://output', 'w');
                fwrite($f, "\xEF\xBB\xBF");
                fputcsv($f, $data['columns'], escape: '');
                foreach ($data['rows'] as $row) {
                    fputcsv($f, array_map(fn ($v) => is_string($v) && preg_match('/^[=+@\-]/', $v) ? "'".$v : $v, $row), escape: '');
                }
                fclose($f);
            }, 'laporan-'.$module.'-'.$from.'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
        }

        return view($r->boolean('print') ? 'documents.report' : 'reports', compact('data', 'module', 'modules', 'from', 'to', 'type'));
    }
}
