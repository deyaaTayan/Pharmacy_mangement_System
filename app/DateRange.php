<?php

namespace App;

use Carbon\Carbon;

trait DateRange
{
    public function getDateRange($filter, ?string $from = null, ?string $to = null)
    {
        $now = now();
        $startOfWeek = $now->copy()->startOfWeek(Carbon::SATURDAY);
        $endOfWeek = $startOfWeek->copy()->addDays(6)->endOfDay();

        if ($from || $to) {
            $start = $from ? Carbon::parse($from)->toDateString() : 'first record';
            $end = $to ? Carbon::parse($to)->toDateString() : 'last record';
            // $start = $from ? $from->to : null;
            // $end = $to ? $to : null;

            // return [$start, $end];
            return "from $start to $end";
        }

        return match ($filter) {
            'this_year' => 'from ' . $now->startOfYear()->toDateString() . ' to ' . $now->endOfYear()->toDateString(),
            'this_month' => 'from ' . $now->startOfMonth()->toDateString() . ' to ' . $now->endOfMonth()->toDateString(),
            'this_week' => 'from ' . $startOfWeek->toDateString() . ' to ' . $endOfWeek->toDateString(),
            'this_day' => 'from ' . $now->startOfDay() . ' to ' . $now->endOfDay(),
            default => 'all durations'
        };
    }
}
