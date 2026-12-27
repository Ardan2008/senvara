<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;
use RuntimeException;

class PlatformOwnerSeeder extends Seeder
{
    private const EMAIL = 'owner@senvara.com';

    private const NAME = 'SENVARA Platform Owner';

    private const PASSWORD_ENV = 'SENVARA_PLATFORM_OWNER_PASSWORD';

    public function run(): void
    {
        $password = env(self::PASSWORD_ENV);

        if (! is_string($password) || trim($password) === '') {
            throw new RuntimeException(self::PASSWORD_ENV.' must be set before provisioning the Platform Owner account.');
        }

        if (strlen($password) < 8 || strlen($password) > 128) {
            throw new RuntimeException(self::PASSWORD_ENV.' must meet the password policy (8-128 characters).');
        }

        $user = User::query()->where('email', self::EMAIL)->first();

        if ($user) {
            $updates = [];

            if ($user->name !== self::NAME) {
                $updates['name'] = self::NAME;
            }

            if ($user->role !== User::ROLE_PLATFORM_OWNER) {
                $updates['role'] = User::ROLE_PLATFORM_OWNER;
            }

            if ($user->status !== User::STATUS_ACTIVE) {
                $updates['status'] = User::STATUS_ACTIVE;
            }

            if ($updates !== []) {
                $user->forceFill($updates)->save();
            }

            // Intentionally do not overwrite an existing password.
            return;
        }

        $user = new User;
        $user->forceFill([
            'name' => self::NAME,
            'email' => self::EMAIL,
            'role' => User::ROLE_PLATFORM_OWNER,
            'status' => User::STATUS_ACTIVE,
            'password' => Hash::make($password),
        ]);
        $user->save();
    }
}
