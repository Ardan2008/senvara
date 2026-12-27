<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

class PlatformAdminController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'search' => ['sometimes', 'nullable', 'string', 'max:100'],
            'status' => ['sometimes', 'nullable', 'in:active,inactive'],
            'page' => ['sometimes', 'integer', 'min:1'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:100'],
        ]);

        if ($validator->fails()) {
            return response()->json([
                'status' => 'error',
                'message' => 'The given data was invalid.',
                'errors' => $validator->errors(),
            ], 422);
        }

        $filters = $validator->validated();
        $page = (int) ($filters['page'] ?? 1);
        $perPage = (int) ($filters['per_page'] ?? 15);
        $search = isset($filters['search']) ? trim((string) $filters['search']) : '';
        $status = $filters['status'] ?? null;

        $summaryRow = DB::table('users')
            ->where('role', User::ROLE_PLATFORM_ADMIN)
            ->selectRaw(
                'COUNT(*) AS total_admins,
                COALESCE(SUM(CASE WHEN status = ? THEN 1 ELSE 0 END), 0) AS active_admins,
                COALESCE(SUM(CASE WHEN status = ? THEN 1 ELSE 0 END), 0) AS inactive_admins',
                [User::STATUS_ACTIVE, User::STATUS_INACTIVE]
            )
            ->first();

        $paginator = User::query()
            ->where('role', User::ROLE_PLATFORM_ADMIN)
            ->when(
                $search !== '',
                function ($query) use ($search): void {
                    $escaped = addcslashes(mb_strtolower($search), '\\%_');
                    $pattern = "%{$escaped}%";

                    $query->where(function ($subQuery) use ($pattern): void {
                        $subQuery->whereRaw('LOWER(name) LIKE ? ESCAPE ?', [$pattern, '\\'])
                            ->orWhereRaw('LOWER(email) LIKE ? ESCAPE ?', [$pattern, '\\']);
                    });
                }
            )
            ->when(
                $status !== null && $status !== '',
                fn ($query) => $query->where('status', $status)
            )
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->paginate($perPage, ['id', 'name', 'email', 'role', 'status', 'created_at'], 'page', $page);

        return response()->json([
            'status' => 'success',
            'data' => [
                'items' => $paginator->getCollection()
                    ->map(fn (User $admin): array => $this->formatAdmin($admin))
                    ->values()
                    ->all(),
                'summary' => [
                    'total_admins' => (int) ($summaryRow->total_admins ?? 0),
                    'active_admins' => (int) ($summaryRow->active_admins ?? 0),
                    'inactive_admins' => (int) ($summaryRow->inactive_admins ?? 0),
                ],
                'pagination' => [
                    'current_page' => $paginator->currentPage(),
                    'per_page' => $paginator->perPage(),
                    'last_page' => $paginator->lastPage(),
                    'total' => $paginator->total(),
                ],
            ],
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $input = $request->all();

        if (isset($input['email']) && is_string($input['email'])) {
            $input['email'] = mb_strtolower(trim($input['email']));
        }

        if (isset($input['name']) && is_string($input['name'])) {
            $input['name'] = trim($input['name']);
        }

        if (
            array_key_exists('notes', $input)
            && is_string($input['notes'])
            && trim($input['notes']) === ''
        ) {
            $input['notes'] = null;
        }

        $validator = Validator::make($input, [
            'name' => ['required', 'string', 'max:100'],
            'email' => [
                'required',
                'email',
                'max:255',
                Rule::unique('users', 'email'),
            ],
            'password' => [
                'required',
                'string',
                'min:8',
                'max:72',
                'confirmed',
            ],
            'notes' => ['sometimes', 'nullable', 'string', 'max:500'],
        ]);

        if ($validator->fails()) {
            return response()->json([
                'status' => 'error',
                'message' => 'The given data was invalid.',
                'errors' => $validator->errors(),
            ], 422);
        }

        $validated = $validator->validated();

        $admin = new User;

        $admin->forceFill([
            'name' => $validated['name'],
            'email' => $validated['email'],
            'role' => User::ROLE_PLATFORM_ADMIN,
            'status' => User::STATUS_ACTIVE,
            'notes' => $validated['notes'] ?? null,
            'password' => Hash::make($validated['password']),
        ]);

        $admin->save();

        return response()->json([
            'status' => 'success',
            'data' => $this->formatAdmin($admin),
        ], 201);
    }

    public function show(int $id): JsonResponse
    {
        $admin = $this->findAdminOrFail($id);

        return response()->json([
            'status' => 'success',
            'data' => $this->formatAdmin($admin),
        ]);
    }

    public function update(Request $request, int $id): JsonResponse
    {
        $admin = $this->findAdminOrFail($id);

        $input = $request->all();
        if (isset($input['email']) && is_string($input['email'])) {
            $input['email'] = mb_strtolower(trim($input['email']));
        }
        if (isset($input['name']) && is_string($input['name'])) {
            $input['name'] = trim($input['name']);
        }

        $validator = Validator::make($input, [
            'name' => ['required', 'string', 'max:100'],
            'email' => [
                'required',
                'email',
                'max:255',
                Rule::unique('users', 'email')->ignore($admin->id),
            ],
        ]);

        if ($validator->fails()) {
            return response()->json([
                'status' => 'error',
                'message' => 'The given data was invalid.',
                'errors' => $validator->errors(),
            ], 422);
        }

        $validated = $validator->validated();

        $admin->forceFill([
            'name' => $validated['name'],
            'email' => $validated['email'],
            'role' => User::ROLE_PLATFORM_ADMIN,
        ])->save();

        return response()->json([
            'status' => 'success',
            'data' => $this->formatAdmin($admin->fresh()),
        ]);
    }

    public function updateStatus(Request $request, int $id): JsonResponse
    {
        $admin = $this->findAdminOrFail($id);

        $validator = Validator::make($request->all(), [
            'status' => ['required', 'string', Rule::in([User::STATUS_ACTIVE, User::STATUS_INACTIVE])],
        ]);

        if ($validator->fails()) {
            return response()->json([
                'status' => 'error',
                'message' => 'The given data was invalid.',
                'errors' => $validator->errors(),
            ], 422);
        }

        $admin->forceFill([
            'status' => $validator->validated()['status'],
        ])->save();

        return response()->json([
            'status' => 'success',
            'data' => $this->formatAdmin($admin->fresh()),
        ]);
    }

    public function destroy(int $id): JsonResponse
    {
        $admin = $this->findAdminOrFail($id);
        $admin->delete();

        return response()->json([
            'status' => 'success',
            'message' => 'Administrator account deleted successfully.',
        ]);
    }

    private function findAdminOrFail(int $id): User
    {
        return User::query()
            ->where('role', User::ROLE_PLATFORM_ADMIN)
            ->findOrFail($id);
    }

    /**
     * @return array{id:int,name:string,email:string,role:string,status:string,created_at:string}
     */
    private function formatAdmin(User $admin): array
    {
        $timezone = (string) config('app.timezone', 'UTC');

        return [
            'id' => (int) $admin->id,
            'name' => (string) $admin->name,
            'email' => (string) $admin->email,
            'role' => (string) $admin->role,
            'status' => (string) $admin->status,
            'created_at' => Carbon::parse($admin->created_at)
                ->timezone($timezone)
                ->toIso8601String(),
        ];
    }
}
