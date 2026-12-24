<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;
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
                // Cek di dalam transaksi untuk menghindari race condition.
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
                // Dummy hash untuk mengurangi perbedaan timing (SA-01).
                Hash::make($request->input('password'));

                return response()->json([
                    'status' => 'success',
                    'message' => 'Registration request received. Please log in to continue.',
                ], 202);
            }

            return response()->json([
                'status' => 'success',
                'message' => 'Owner account registered successfully.',
                'user' => [
                    'id' => $result['user']->id,
                    'name' => $result['user']->name,
                    'email' => $result['user']->email,
                ],
                'access_token' => $result['token'],
                'token_type' => 'bearer',
                'expires_in' => JWTAuth::factory()->getTTL() * 60,
            ], 201);

        } catch (QueryException $exception) {
            // Jaga-jaga race condition melewati cek aplikasi (unique constraint DB).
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

            return response()->json([
                'status' => 'success',
                'message' => 'Login successful.',
                'user' => [
                    'id' => $user->id,
                    'name' => $user->name,
                    'email' => $user->email,
                ],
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
            'user' => [
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
            ],
        ]);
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
}
