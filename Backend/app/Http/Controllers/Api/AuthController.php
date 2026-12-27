<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Throwable;
use Tymon\JWTAuth\Exceptions\JWTException;
use Tymon\JWTAuth\Facades\JWTAuth;

class AuthController extends Controller
{
    public function register(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'name' => ['required', 'string', 'max:100'],
            'email' => ['required', 'email', 'max:255'],
            'password' => ['required', 'string', 'min:8', 'max:128', 'confirmed'],
        ]);

        if ($validator->fails()) {
            return response()->json([
                'status' => 'error',
                'message' => 'Validation failed.',
                'errors' => $validator->errors(),
            ], 422);
        }

        $email = $request->input('email');

        try {
            $result = DB::transaction(function () use ($request, $email) {
                if (User::where('email', $email)->lockForUpdate()->exists()) {
                    return null;
                }

                $user = User::create([
                    'name' => $request->input('name'),
                    'email' => $email,
                    'password' => Hash::make($request->input('password')),
                ]);

                $token = JWTAuth::fromUser($user);

                return [
                    'user' => $user,
                    'token' => $token,
                ];
            });

            if ($result === null) {
                Hash::make($request->input('password'));

                return response()->json([
                    'status' => 'success',
                    'message' => 'Registration request received. Please log in to continue.',
                ], 202);
            }

            return response()->json([
                'status' => 'success',
                'message' => 'Owner account registered successfully.',
                'user' => $this->userPayload($result['user']),
                'access_token' => $result['token'],
                'token_type' => 'bearer',
                'expires_in' => JWTAuth::factory()->getTTL() * 60,
            ], 201);

        } catch (QueryException $exception) {
            $sqlState = $exception->errorInfo[0] ?? null;
            $driverCode = $exception->errorInfo[1] ?? null;
            $isUniqueViolation = $sqlState === '23000'
                || $sqlState === '23505'
                || $driverCode === 1062
                || $driverCode === 19;

            if ($isUniqueViolation) {
                Hash::make($request->input('password'));

                return response()->json([
                    'status' => 'success',
                    'message' => 'Registration request received. Please log in to continue.',
                ], 202);
            }

            report($exception);

            return response()->json([
                'status' => 'error',
                'message' => 'Could not register account.',
            ], 500);
        } catch (JWTException $exception) {
            report($exception);

            return response()->json([
                'status' => 'error',
                'message' => 'Could not create authentication token.',
            ], 500);
        }
    }

    public function login(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'email' => ['required', 'email', 'max:255'],
            'password' => ['required', 'string', 'max:128'],
        ]);

        if ($validator->fails()) {
            return response()->json([
                'status' => 'error',
                'message' => 'Validation failed.',
                'errors' => $validator->errors(),
            ], 422);
        }

        try {
            $credentials = $request->only('email', 'password');

            if (! $token = JWTAuth::attempt($credentials)) {
                return response()->json([
                    'status' => 'error',
                    'message' => 'Invalid email or password.',
                ], 401);
            }

            $user = JWTAuth::user();

            if ($user->status !== User::STATUS_ACTIVE) {
                try {
                    JWTAuth::invalidate(JWTAuth::getToken());
                } catch (JWTException $e) {
                    // Token invalidation is best-effort for inactive accounts.
                }

                return response()->json([
                    'status' => 'error',
                    'message' => 'Account is inactive.',
                ], 403);
            }

            return response()->json([
                'status' => 'success',
                'message' => 'Login successful.',
                'user' => $this->userPayload($user),
                'access_token' => $token,
                'token_type' => 'bearer',
                'expires_in' => JWTAuth::factory()->getTTL() * 60,
            ]);

        } catch (JWTException $exception) {
            report($exception);

            return response()->json([
                'status' => 'error',
                'message' => 'Could not authenticate.',
            ], 500);
        }
    }

    public function profile(): JsonResponse
    {
        $user = JWTAuth::parseToken()->authenticate();

        return response()->json([
            'status' => 'success',
            'user' => $this->userPayload($user),
        ]);
    }

    public function updateProfile(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'name' => ['sometimes', 'required', 'string', 'max:100'],
            'profile_photo' => [
                'sometimes',
                'required',
                'image',
                'mimes:jpg,jpeg,png,webp',
                'max:2048',
            ],
        ]);

        if ($validator->fails()) {
            return response()->json([
                'status' => 'error',
                'message' => 'Validation failed.',
                'errors' => $validator->errors(),
            ], 422);
        }

        if (! $request->exists('name') && ! $request->hasFile('profile_photo')) {
            return response()->json([
                'status' => 'error',
                'message' => 'No profile changes were submitted.',
            ], 422);
        }

        $user = JWTAuth::parseToken()->authenticate();
        $oldPhotoPath = $user->profile_photo_path;
        $newPhotoPath = null;

        try {
            if ($request->hasFile('profile_photo')) {
                $newPhotoPath = $request->file('profile_photo')
                    ->store('profile-photos', 'public');

                if (! $newPhotoPath) {
                    return response()->json([
                        'status' => 'error',
                        'message' => 'Could not store profile photo.',
                    ], 500);
                }

                $user->profile_photo_path = $newPhotoPath;
            }

            if ($request->exists('name')) {
                $user->name = $request->input('name');
            }

            $user->save();
        } catch (Throwable $exception) {
            if ($newPhotoPath !== null) {
                Storage::disk('public')->delete($newPhotoPath);
            }

            throw $exception;
        }

        if ($newPhotoPath !== null && $oldPhotoPath !== null) {
            Storage::disk('public')->delete($oldPhotoPath);
        }

        return response()->json([
            'status' => 'success',
            'message' => 'Profile updated successfully.',
            'user' => $this->userPayload($user->fresh()),
        ]);
    }

    public function removeProfilePhoto(): JsonResponse
    {
        $user = JWTAuth::parseToken()->authenticate();
        $oldPhotoPath = $user->profile_photo_path;

        if ($oldPhotoPath === null) {
            return response()->json([
                'status' => 'success',
                'message' => 'Profile photo has already been removed.',
                'user' => $this->userPayload($user),
            ]);
        }

        $user->profile_photo_path = null;
        $user->save();

        Storage::disk('public')->delete($oldPhotoPath);

        return response()->json([
            'status' => 'success',
            'message' => 'Profile photo removed successfully.',
            'user' => $this->userPayload($user->fresh()),
        ]);
    }

    public function changePassword(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'current_password' => ['required', 'string', 'max:128'],
            'password' => ['required', 'string', 'min:8', 'max:128', 'confirmed'],
        ]);

        if ($validator->fails()) {
            return response()->json([
                'status' => 'error',
                'message' => 'Validation failed.',
                'errors' => $validator->errors(),
            ], 422);
        }

        $user = JWTAuth::parseToken()->authenticate();

        if (! Hash::check($request->input('current_password'), $user->password)) {
            return response()->json([
                'status' => 'error',
                'message' => 'The current password is incorrect.',
                'errors' => [
                    'current_password' => [
                        'The current password is incorrect.',
                    ],
                ],
            ], 422);
        }

        $user->password = Hash::make($request->input('password'));
        $user->save();

        try {
            JWTAuth::invalidate(JWTAuth::getToken());

            return response()->json([
                'status' => 'success',
                'message' => 'Password changed successfully. Please log in again.',
            ]);
        } catch (JWTException $exception) {
            report($exception);

            return response()->json([
                'status' => 'error',
                'message' => 'Password changed, but the session could not be invalidated. Please log in again.',
            ], 500);
        }
    }

    public function logout(): JsonResponse
    {
        try {
            JWTAuth::invalidate(JWTAuth::getToken());

            return response()->json([
                'status' => 'success',
                'message' => 'Logout successful.',
            ]);

        } catch (JWTException $exception) {
            report($exception);

            return response()->json([
                'status' => 'error',
                'message' => 'Could not invalidate token.',
            ], 500);
        }
    }

    /**
     * @return array{
     *     id:int,
     *     name:string,
     *     email:string,
     *     role:string,
     *     profile_photo_url:?string,
     *     created_at:?string
     * }
     */
    private function userPayload(User $user): array
    {
        return [
            'id' => $user->id,
            'name' => $user->name,
            'email' => $user->email,
            'role' => $user->role,
            'profile_photo_url' => $user->profile_photo_path
                ? asset('storage/'.$user->profile_photo_path)
                : null,
            'created_at' => $user->created_at?->toISOString(),
        ];
    }
}
