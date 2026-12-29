<?php

use Database\Seeders\RolesTableSeeder;
use Spatie\Permission\Models\Role;

it('creates the admin role', function () {
    $this->seed(RolesTableSeeder::class);

    expect(Role::where('name', 'admin')->where('guard_name', 'web')->count())->toBe(1);
});

it('leaves an existing admin role in place when it runs again', function () {
    $this->seed(RolesTableSeeder::class);
    $role = Role::findByName('admin');

    $this->seed(RolesTableSeeder::class);

    expect(Role::where('name', 'admin')->pluck('id')->all())->toBe([$role->id]);
});
