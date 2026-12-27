<?php

namespace App\Services\Platform;

use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

class PlatformBusinessAccountQueryService
{
    /**
     * @param  array<string, mixed>  $filters
     * @return array{
     *     items: list<array{id:int,display_name:string,registered_at:string,status:string}>,
     *     pagination: array{current_page:int,per_page:int,last_page:int,total:int}
     * }
     */
    public function paginate(array $filters = []): array
    {
        $validated = Validator::make($filters, [
            'search' => ['sometimes', 'string', 'max:100'],
            'status' => ['sometimes', 'in:active,inactive'],
            'page' => ['sometimes', 'integer', 'min:1'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:100'],
        ])->validate();

        $page = (int) ($validated['page'] ?? 1);
        $perPage = (int) ($validated['per_page'] ?? 15);

        $paginator = DB::table('users')
            ->where('role', User::ROLE_BUSINESS_OWNER)
            ->when(
                isset($validated['search']) && $validated['search'] !== '',
                function ($query) use ($validated): void {
                    $search = mb_strtolower($validated['search']);

                    $query->whereRaw('LOWER(name) LIKE ?', ["%{$search}%"]);
                },
            )
            ->when(
                isset($validated['status']),
                fn ($query) => $query->where('status', $validated['status']),
            )
            ->select(['id', 'name', 'created_at', 'status'])
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->paginate($perPage, ['*'], 'page', $page);

        $timezone = (string) config('app.timezone', 'UTC');

        return [
            'items' => $paginator->getCollection()
                ->map(fn (object $account): array => [
                    'id' => (int) $account->id,
                    'display_name' => (string) $account->name,
                    'registered_at' => Carbon::parse($account->created_at, $timezone)
                        ->timezone($timezone)
                        ->toIso8601String(),
                    'status' => (string) $account->status,
                ])
                ->values()
                ->all(),
            'pagination' => [
                'current_page' => $paginator->currentPage(),
                'per_page' => $paginator->perPage(),
                'last_page' => $paginator->lastPage(),
                'total' => $paginator->total(),
            ],
        ];
    }

    /**
     * @return array{
     *     id:int,
     *     display_name:string,
     *     email:string,
     *     registered_at:string,
     *     status:string,
     *     total_products:int,
     *     total_sales:int
     * }|null
     */
    public function findDetails(int $id): ?array
    {
        $account = User::query()
            ->where('role', User::ROLE_BUSINESS_OWNER)
            ->withCount(['products', 'sales'])
            ->find($id);

        if (! $account) {
            return null;
        }

        return [
            'id' => (int) $account->id,
            'display_name' => (string) $account->name,
            'email' => (string) $account->email,
            'registered_at' => $account->created_at->toIso8601String(),
            'status' => (string) $account->status,
            'total_products' => (int) $account->products_count,
            'total_sales' => (int) $account->sales_count,
        ];
    }

    public function updateStatus(int $id, string $status): ?array
    {
        Validator::make(
            ['status' => $status],
            [
                'status' => [
                    'required',
                    'string',
                    'in:'.User::STATUS_ACTIVE.','.User::STATUS_INACTIVE,
                ],
            ],
        )->validate();

        $account = User::query()
            ->where('role', User::ROLE_BUSINESS_OWNER)
            ->find($id);

        if (! $account) {
            return null;
        }

        $account->status = $status;
        $account->save();

        return $this->findDetails($id);
    }
}
