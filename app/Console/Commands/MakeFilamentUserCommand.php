<?php

namespace App\Console\Commands;

use App\Models\User;
use Filament\Commands\MakeUserCommand;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Input\InputOption;

use function Laravel\Prompts\password;
use function Laravel\Prompts\text;

/**
 * Replaces Filament's make:filament-user, which asks for an email address.
 * Users here sign in with a username, so that is what this asks for.
 */
#[AsCommand(name: 'make:filament-user', aliases: [
    'filament:make-user',
    'filament:user',
])]
class MakeFilamentUserCommand extends MakeUserCommand
{
    protected $description = 'Create a new Filament user (signs in with a username)';

    /**
     * @return array<InputOption>
     */
    protected function getOptions(): array
    {
        return [
            new InputOption('name', null, InputOption::VALUE_REQUIRED, 'The name of the user'),
            new InputOption('username', null, InputOption::VALUE_REQUIRED, 'A unique username (a-z, 0-9, dot, underscore)'),
            new InputOption('password', null, InputOption::VALUE_REQUIRED, 'The password for the user'),
            new InputOption('panel', null, InputOption::VALUE_REQUIRED, 'The panel to create the user in'),
        ];
    }

    /**
     * @return array{'name': string, 'username': string, 'password': string}
     */
    protected function getUserData(): array
    {
        $username = $this->options['username'] ?? text(
            label: 'Username',
            required: true,
            validate: fn (string $value): ?string => $this->validateUsername($value),
        );

        // The option skips the prompt's validation, so check it here too.
        if (filled($this->options['username'] ?? null) && ($error = $this->validateUsername($username))) {
            $this->fail($error);
        }

        return [
            'name' => $this->options['name'] ?? text(label: 'Name', required: true),
            'username' => Str::lower(trim($username)),
            'password' => Hash::make($this->options['password'] ?? password(label: 'Password', required: true)),
        ];
    }

    protected function validateUsername(string $value): ?string
    {
        $value = Str::lower(trim($value));

        return match (true) {
            ! preg_match(User::USERNAME_REGEX, $value) => 'Username must be 3-50 characters: a-z, 0-9, dot or underscore.',
            User::withTrashed()->where('username', $value)->exists() => 'A user with this username already exists.',
            default => null,
        };
    }
}
