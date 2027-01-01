<?php

namespace App\Services;

use App\Models\AuditEvent;
use App\Models\User;
use Closure;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

abstract class Operation
{
    public function __construct(protected User $actor) {}

    protected function run(string $permission, string $token, string $scope, Closure $action): int
    {
        Gate::forUser($this->actor)->authorize($permission);
        $this->ensure(Str::isUuid($token), 'Token tindakan tidak valid. Muat ulang halaman.');

        return DB::transaction(function () use ($token, $scope, $action) {
            // Write before reading: PHP 8.3 PDO uses deferred SQLite transactions.
            // Acquiring the writer here lets busy_timeout serialize writers and avoids
            // a read-to-write lock upgrade (SQLITE_BUSY_SNAPSHOT). PHP 8.4 also supports IMMEDIATE.
            $inserted = DB::table('token_operasi')->insertOrIgnore(['token' => $token, 'scope' => $scope, 'user_id' => $this->actor->id, 'created_at' => now(), 'updated_at' => now()]);
            if (! $inserted) {
                $existing = DB::table('token_operasi')->where('token', $token)->lockForUpdate()->first();
                $this->ensure((bool) $existing, 'Tindakan belum dapat dicatat. Muat ulang dan coba lagi.');
                $this->ensure($existing->scope === $scope && $existing->user_id === $this->actor->id, 'Token telah dipakai untuk tindakan lain.');

                return (int) $existing->result_id;
            }
            $id = $action();
            DB::table('token_operasi')->where('token', $token)->update(['result_id' => $id]);

            return (int) $id;
        }, 5);
    }

    protected function ensure(bool $condition, string $message): void
    {
        if (! $condition) {
            throw ValidationException::withMessages(['operation' => $message]);
        }
    }

    protected function audit(string $type, int $id, string $action, array $data = []): void
    {
        AuditEvent::create(['subject_type' => $type, 'subject_id' => $id, 'action' => $action, 'data' => $data, 'user_id' => $this->actor->id]);
    }

    public static function number(string $prefix): string
    {
        return $prefix.'-'.now()->format('ym').'-'.Str::upper(Str::random(5));
    }

    public static function sequentialNumber(string $prefix, string $table): string
    {
        $stem = $prefix.'-'.now()->format('ym').'-';
        $pattern = '/^'.preg_quote($stem, '/').'(\d{4,})$/';
        $max = DB::table($table)
            ->where('number', 'like', $stem.'%')
            ->pluck('number')
            ->reduce(function (int $carry, string $num) use ($pattern): int {
                return preg_match($pattern, $num, $m) ? max($carry, (int) $m[1]) : $carry;
            }, 0);

        $seq = $max + 1;
        do {
            $candidate = $stem.str_pad((string) $seq, 4, '0', STR_PAD_LEFT);
            $seq++;
        } while (DB::table($table)->where('number', $candidate)->exists());

        return $candidate;
    }
}
