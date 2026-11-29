<?php

namespace App\Services\MemberApp;

use App\Models\FinancialYearMaster;
use App\Models\SocietyYearMapping;

/** Small helpers the member-app API shares (no session: the API has none). */
class MemberContext
{
    /** The society's current financial year, chosen exactly as FinancialYearService does at web login. */
    public static function currentFinancialYearId(int $societyId): ?int
    {
        $assigned = SocietyYearMapping::where('society_id', $societyId)->where('is_active', 1)->pluck('year_id')->all();
        if (!$assigned) {
            return null;
        }
        $today = date('Y-m-d');
        $fy = FinancialYearMaster::whereIn('id', $assigned)->where('is_active', 1)
            ->where('year_start_date', '<=', $today)->where('year_end_date', '>=', $today)->first()
            ?? FinancialYearMaster::whereIn('id', $assigned)->where('is_active', 1)->orderByDesc('year_start_date')->first();

        return $fy ? (int) $fy->id : null;
    }

    public static function money($v): float
    {
        return round((float) $v, 2);
    }
}
