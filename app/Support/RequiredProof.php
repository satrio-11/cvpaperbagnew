<?php

namespace App\Support;

use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/** Serah terima antar divisi harus menyertakan berkas bukti atau contoh bukti (mode demo). */
final class RequiredProof
{
    public static function check(Request $request, string $field, string $message): void
    {
        if (! $request->hasFile($field) && ! $request->boolean('use_sample_proof')) {
            throw ValidationException::withMessages([$field => $message]);
        }
    }
}
