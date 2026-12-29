<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('qc_inspections', function (Blueprint $table) {
            $table->string('number')->nullable()->unique()->after('id');
            $table->unsignedInteger('remaining_after')->nullable()->after('failed');
            $table->unsignedInteger('rework_qty')->default(0)->after('notes');
            $table->unsignedInteger('scrap_proposed_qty')->default(0)->after('rework_qty');
            $table->text('scrap_reason')->nullable()->after('scrap_proposed_qty');
        });

        // Backfill unique document numbers for any existing historical QC inspections without touching legacy proofs.
        $seqByStem = [];
        $rows = DB::table('qc_inspections')->orderBy('id')->get(['id', 'failed', 'created_at']);
        foreach ($rows as $row) {
            $dt = $row->created_at ? Carbon::parse($row->created_at) : now();
            $stem = 'QC-'.$dt->format('ym').'-';
            $seqByStem[$stem] = ($seqByStem[$stem] ?? 0) + 1;
            $number = $stem.str_pad((string) $seqByStem[$stem], 4, '0', STR_PAD_LEFT);
            while (DB::table('qc_inspections')->where('number', $number)->exists()) {
                $seqByStem[$stem]++;
                $number = $stem.str_pad((string) $seqByStem[$stem], 4, '0', STR_PAD_LEFT);
            }
            DB::table('qc_inspections')->where('id', $row->id)->update([
                'number' => $number,
                'rework_qty' => (int) $row->failed,
            ]);
        }
    }

    public function down(): void
    {
        Schema::table('qc_inspections', function (Blueprint $table) {
            $table->dropUnique(['number']);
            $table->dropColumn(['number', 'remaining_after', 'rework_qty', 'scrap_proposed_qty', 'scrap_reason']);
        });
    }
};
