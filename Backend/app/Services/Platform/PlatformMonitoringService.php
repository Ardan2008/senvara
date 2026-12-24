<?php

namespace App\Services\Platform;

use App\Models\User;
use Illuminate\Support\Facades\DB;

class PlatformMonitoringService
{
    /**
     * @return array{
     *     total_business_accounts: int,
     *     active_business_accounts: int,
     *     inactive_business_accounts: int
     * }
     */
    public function businessAccountStatistics(): array
    {
        $statistics = DB::table('users')
            ->where('role', User::ROLE_BUSINESS_OWNER)
            ->selectRaw(
                'COUNT(*) AS total_business_accounts,
                COALESCE(SUM(CASE WHEN status = ? THEN 1 ELSE 0 END), 0) AS active_business_accounts,
                COALESCE(SUM(CASE WHEN status = ? THEN 1 ELSE 0 END), 0) AS inactive_business_accounts',
                [User::STATUS_ACTIVE, User::STATUS_INACTIVE],
            )
            ->first();

        return [
            'total_business_accounts' => (int) $statistics->total_business_accounts,
            'active_business_accounts' => (int) $statistics->active_business_accounts,
            'inactive_business_accounts' => (int) $statistics->inactive_business_accounts,
        ];
    }
}
