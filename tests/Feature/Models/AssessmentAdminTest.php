<?php

use App\Models\Assessment;
use App\Models\User;

beforeEach(function () {
    $this->assessment = Assessment::factory()->create();
});

it('treats a member flagged as admin as an assessment admin', function () {
    $user = User::factory()->create();
    $this->assessment->members()->attach($user->id, ['is_admin' => true]);

    expect($user->isAssessmentAdmin($this->assessment))->toBeTrue()
        ->and($this->assessment->admins()->pluck('users.id')->all())->toBe([$user->id]);
});

it('does not treat an ordinary member as an assessment admin', function () {
    $user = User::factory()->create();
    $this->assessment->members()->attach($user->id, ['is_admin' => false]);

    expect($user->isAssessmentAdmin($this->assessment))->toBeFalse();
});

it('does not treat an admin of another assessment as an admin here', function () {
    $user = User::factory()->create();
    $other = Assessment::factory()->create();
    $other->members()->attach($user->id, ['is_admin' => true]);

    expect($user->isAssessmentAdmin($this->assessment))->toBeFalse();
});

it('treats a platform admin as an admin of every assessment', function () {
    $user = User::factory()->create();
    $user->assignRole('admin');

    expect($user->isAssessmentAdmin($this->assessment))->toBeTrue();
});
