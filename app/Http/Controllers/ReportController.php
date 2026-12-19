<?php

namespace App\Http\Controllers;

use App\Services\Reports;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class ReportController extends Controller
{
    public function index(Request $r)
    {
        Gate::authorize('reports.view');
        $r->validate(['module' => 'nullable|in:sales,production,warehouse', 'from' => 'nullable|date', 'to' => 'nullable|date|after_or_equal:from']);
        $module = $r->input('module', match ($r->user()->role) {
            'production' => 'production','warehouse' => 'warehouse',default => 'sales'
        });
        $from = $r->input('from', today()->startOfMonth()->toDateString());
        $to = $r->input('to', today()->toDateString());
        $data = Reports::data($module, $from, $to);
        if ($r->input('export') === 'csv') {
            return response()->streamDownload(function () use ($data) {
                $f = fopen('php://output', 'w');
                fwrite($f, "\xEF\xBB\xBF");
                fputcsv($f, $data['columns']);
                foreach ($data['rows'] as $row) {
                    fputcsv($f, array_map(fn ($v) => is_string($v) && preg_match('/^[=+@\-]/', $v) ? "'".$v : $v, $row));
                }
                fclose($f);
            }, 'laporan-'.$module.'-'.$from.'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
        }

        return view($r->boolean('print') ? 'documents.report' : 'reports', compact('data', 'module', 'from', 'to'));
    }
}
