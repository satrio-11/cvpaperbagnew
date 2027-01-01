<?php

namespace App\Http\Controllers;

use App\Models\InterdivisionNotification;
use Illuminate\Http\Request;

class NotificationController extends Controller
{
    public function open(Request $request, InterdivisionNotification $notification)
    {
        abort_unless((int) $notification->user_id === (int) $request->user()->id, 403);
        if ($notification->read_at === null) {
            $notification->update(['read_at' => now()]);
        }
        $target = str_starts_with($notification->url, '/') ? $notification->url : '/';

        return redirect($target);
    }

    public function read(Request $request, InterdivisionNotification $notification)
    {
        abort_unless((int) $notification->user_id === (int) $request->user()->id, 403);
        if ($notification->read_at === null) {
            $notification->update(['read_at' => now()]);
        }

        return back();
    }

    public function readAll(Request $request)
    {
        InterdivisionNotification::where('user_id', $request->user()->id)
            ->whereNull('read_at')
            ->update(['read_at' => now()]);

        return back();
    }
}
