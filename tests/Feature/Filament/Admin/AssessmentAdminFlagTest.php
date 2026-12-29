<?php

use App\Filament\Admin\Resources\Assessments\Pages\ViewAssessment;
use App\Filament\Admin\Resources\Assessments\RelationManagers\UsersRelationManager;
use App\Models\Assessment;
use App\Models\User;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;

beforeEach(function () {
    $this->platformAdmin = User::factory()->create();
    $this->platformAdmin->assignRole('admin');
    $this->actingAs($this->platformAdmin);
    Filament::setCurrentPanel(Filament::getPanel('admin'));

    $this->assessment = Assessment::factory()->create();
    $this->member = User::factory()->create();
    $this->assessment->members()->attach($this->member->id, ['is_admin' => false]);
});

function usersManager(Assessment $assessment)
{
    return livewire(UsersRelationManager::class, ['ownerRecord' => $assessment, 'pageClass' => ViewAssessment::class]);
}

it('shows whether each member is an assessment admin', function () {
    $admin = User::factory()->create();
    $this->assessment->members()->attach($admin->id, ['is_admin' => true]);

    usersManager($this->assessment)
        ->assertCanSeeTableRecords([$this->member, $admin])
        ->assertTableColumnStateSet('pivot.is_admin', false, $this->member)
        ->assertTableColumnStateSet('pivot.is_admin', true, $admin);
});

it('makes a member an assessment admin, and takes it away again', function () {
    expect($this->member->isAssessmentAdmin($this->assessment))->toBeFalse();

    usersManager($this->assessment)->callAction(TestAction::make('toggleAssessmentAdmin')->table($this->member))->assertNotified();

    expect($this->member->fresh()->isAssessmentAdmin($this->assessment))->toBeTrue()
        ->and($this->assessment->admins()->pluck('users.id')->all())->toBe([$this->member->id]);

    usersManager($this->assessment)->callAction(TestAction::make('toggleAssessmentAdmin')->table($this->member))->assertNotified();

    expect($this->member->fresh()->isAssessmentAdmin($this->assessment))->toBeFalse();
});

it('only changes the assessment it is opened on', function () {
    $other = Assessment::factory()->create();
    $other->members()->attach($this->member->id, ['is_admin' => false]);

    usersManager($this->assessment)->callAction(TestAction::make('toggleAssessmentAdmin')->table($this->member));

    expect($this->member->isAssessmentAdmin($this->assessment))->toBeTrue()
        ->and($this->member->fresh()->isAssessmentAdmin($other))->toBeFalse();
});

it('labels the action by what it will do', function () {
    usersManager($this->assessment)
        ->assertActionExists(TestAction::make('toggleAssessmentAdmin')->table($this->member), fn ($action) => $action->getLabel() === 'Make assessment admin');

    $this->assessment->members()->updateExistingPivot($this->member->id, ['is_admin' => true]);

    usersManager($this->assessment)
        ->assertActionExists(TestAction::make('toggleAssessmentAdmin')->table($this->member), fn ($action) => $action->getLabel() === 'Remove as assessment admin');
});
