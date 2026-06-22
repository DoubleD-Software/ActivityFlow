<?php

use App\Models\User;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Schedule::command('backup:run')->hourly();

Artisan::command('admin:password {password?} {--username=admin}', function (?string $password = null) {
    $username = (string) $this->option('username');
    $password ??= $this->secret('Password');

    if (blank($username)) {
        $this->fail('Username cannot be empty.');
    }

    if (blank($password)) {
        $this->fail('Password cannot be empty.');
    }

    $user = User::query()->firstOrNew(['username' => $username]);
    $created = !$user->exists;
    $user->password = $password;
    $user->save();

    $this->info($created
        ? "Admin user [$username] created."
        : "Admin user [$username] password updated.");
})->purpose('Create or update the admin user password.');

Artisan::command('admin:delete {username=admin}', function (string $username) {
    if (blank($username)) {
        $this->fail('Username cannot be empty.');
    }

    $user = User::query()->where('username', $username)->first();
    if (!$user) {
        $this->fail("Admin user [$username] does not exist.");
    }

    if (User::query()->count() <= 1) {
        $this->fail('Cannot delete the last admin user.');
    }

    $user->delete();

    $this->info("Admin user [$username] deleted.");
})->purpose('Delete an admin user unless it is the last account.');

Artisan::command('admin:list', function () {
    $users = User::query()
        ->orderBy('username')
        ->get(['id', 'username', 'created_at'])
        ->map(fn (User $user) => [
            'id' => $user->id,
            'username' => $user->username,
            'created_at' => $user->created_at?->format('Y-m-d H:i:s') ?? '',
        ])
        ->all();

    if (empty($users)) {
        $this->warn('No admin users found.');

        return;
    }

    $this->table(['ID', 'Username', 'Created at'], $users);
})->purpose('List all admin users.');
