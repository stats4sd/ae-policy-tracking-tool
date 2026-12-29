<?php

use App\Models\User;
use Illuminate\Support\Facades\Gate;
use Spatie\Permission\Models\Role;

it('lets admins view Telescope', function () {
    $admin = User::factory()->create();
    $admin->assignRole(Role::findOrCreate('admin'));

    expect(Gate::forUser($admin)->allows('viewTelescope'))->toBeTrue();
});

it('does not let other users view Telescope', function () {
    expect(Gate::forUser(User::factory()->create())->allows('viewTelescope'))->toBeFalse();
});
