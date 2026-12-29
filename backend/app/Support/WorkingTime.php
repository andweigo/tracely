<?php

namespace App\Support;

use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;

/**
 * Counts hours from Monday 12 AM to Friday midnight; Saturday and Sunday count as nothing.
 * shortcut: holidays still count as working days; add a holiday list when the office needs it.
 */
class WorkingTime
{
    public static function addHours(CarbonInterface $from, int $hours): Carbon
    {
        $at = self::skipWeekend($from);
        for (; $hours > 0; $hours--) {
            $at->addHour();
            if ($at->isWeekend()) {
                $at->addDays(2);
            }
        }

        return $at;
    }

    public static function hoursBetween(CarbonInterface $from, CarbonInterface $to): int
    {
        $from = self::skipWeekend($from);
        $to = self::skipWeekend($to);
        $weekends = (int) round($from->copy()->startOfWeek(CarbonInterface::MONDAY)->diffInDays($to->copy()->startOfWeek(CarbonInterface::MONDAY)) / 7);

        return (int) max(0, $from->diffInHours($to) - $weekends * 48);
    }

    private static function skipWeekend(CarbonInterface $moment): Carbon
    {
        $at = Carbon::instance($moment);

        return $at->isWeekend() ? $at->next(CarbonInterface::MONDAY) : $at;
    }
}
