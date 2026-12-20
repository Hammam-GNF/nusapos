<?php

namespace App\Console\Commands;

use App\Models\Role;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rules\Password;
use Throwable;

class CreateOwnerUser extends Command
{
    protected $signature = 'app:create-owner';

    protected $description = 'Create the first NusaPOS owner account';

    public function handle(): int
    {
        $ownerRole = Role::where('slug', 'owner')->first();

        if (! $ownerRole) {
            $this->components->error(
                'Owner role was not found. Run php artisan db:seed first.'
            );

            return self::FAILURE;
        }

        if (User::where('role_id', $ownerRole->id)->exists()) {
            $this->components->error(
                'An Owner account already exists. Only the first Owner can be created using this command.'
            );

            return self::FAILURE;
        }

        $name = trim($this->ask('Owner name') ?? '');
        $email = strtolower(trim($this->ask('Owner email') ?? ''));
        $password = $this->secret('Owner password');
        $passwordConfirmation = $this->secret('Confirm owner password');

        $validator = Validator::make(
            [
                'name' => $name,
                'email' => $email,
                'password' => $password,
                'password_confirmation' => $passwordConfirmation,
            ],
            [
                'name' => ['required', 'string', 'max:255'],
                'email' => [
                    'required',
                    'string',
                    'email',
                    'max:255',
                    'unique:users,email',
                ],
                'password' => [
                    'required',
                    'string',
                    'confirmed',
                    Password::defaults(),
                ],
            ]
        );

        if ($validator->fails()) {
            foreach ($validator->errors()->all() as $error) {
                $this->components->error($error);
            }

            return self::FAILURE;
        }

        try {
            $owner = DB::transaction(function () use ($ownerRole, $name, $email, $password) {
                $lockedRole = Role::whereKey($ownerRole->id)
                    ->lockForUpdate()
                    ->firstOrFail();

                if (User::where('role_id', $lockedRole->id)->exists()) {
                    throw new \RuntimeException(
                        'An Owner account already exists.'
                    );
                }

                return User::create([
                    'name' => $name,
                    'email' => $email,
                    'password' => $password,
                    'role_id' => $lockedRole->id,
                ]);
            });

            $this->components->success(
                "Owner account '{$owner->name}' was created successfully."
            );

            $this->line("Email: {$owner->email}");
            $this->warn(
                'The email address is not verified yet. Complete the email verification process before accessing verified pages.'
            );

            return self::SUCCESS;
        } catch (Throwable $exception) {
            report($exception);

            $this->components->error(
                'Failed to create Owner account. '.$exception->getMessage()
            );

            return self::FAILURE;
        }
    }
}
