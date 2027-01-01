<?php

namespace App\Support;

use Carbon\CarbonInterface;

class DeadlineAlert
{
    public static function forDate(?CarbonInterface $dueDate, bool $completed, string $prefix = 'Tenggat'): ?array
    {
        if ($completed || $dueDate === null) {
            return null;
        }
        $today = today();
        $target = $dueDate->copy()->startOfDay();
        if ($target->lt($today)) {
            $daysLate = (int) $target->diffInDays($today);

            return [
                'status' => 'overdue',
                'tone' => 'red',
                'days' => -$daysLate,
                'text' => 'Terlambat '.$daysLate.' hr',
            ];
        }
        $daysLeft = (int) $today->diffInDays($target);
        if ($daysLeft <= 2) {
            $suffix = $daysLeft === 0 ? 'hari ini' : ($daysLeft === 1 ? 'besok' : $daysLeft.' hr lagi');

            return [
                'status' => 'soon',
                'tone' => 'yellow',
                'days' => $daysLeft,
                'text' => $prefix.' '.$suffix,
            ];
        }

        return null;
    }
}
