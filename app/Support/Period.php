<?php

namespace App\Support;

use Illuminate\Http\Request;

/**
 * Month / year filter used by the claim lists.
 * Opening a list for the first time shows the CURRENT month (Malaysia time).
 * After the user touches the filter (hidden field "filtered"), an empty month / year means "all".
 */
class Period
{
    /** @return array{0: ?int, 1: ?int} [month, year] */
    public static function resolve(Request $request): array
    {
        if ($request->has('filtered')) {
            $month = (int) $request->query('month');
            $year = (int) $request->query('year');

            return [
                $month >= 1 && $month <= 12 ? $month : null,
                $year >= 2000 && $year <= 2100 ? $year : null,
            ];
        }

        $now = now(config('claim_rates.timezone', 'Asia/Kuala_Lumpur'));

        return [(int) $now->month, (int) $now->year];
    }

    /** Year options for the filter: years that have claims, plus the current year. */
    public static function years($years)
    {
        $current = (int) now(config('claim_rates.timezone', 'Asia/Kuala_Lumpur'))->year;

        return collect($years)->push($current)->map(fn ($y) => (int) $y)->unique()->sortDesc()->values();
    }
}
