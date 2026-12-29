<?php

use App\Filament\Admin\Pages\AdminDashboard;
use App\Filament\App\Pages\Summary;
use App\Filament\App\Pages\TeamHome;
use App\Models\Assessment;
use App\Models\User;
use Filament\Facades\Filament;

describe('assessment dashboards', function () {
    beforeEach(function () {
        $this->user = User::factory()->create();
        $this->assessment = Assessment::factory()->create();
        $this->assessment->members()->attach($this->user->id);

        $this->actingAs($this->user);
        Filament::setCurrentPanel(Filament::getPanel('app'));
        Filament::setTenant($this->assessment);
    });

    it('renders the team home page', function () {
        livewire(TeamHome::class)->assertSuccessful();
    });

    it('renders the summary page', function () {
        livewire(Summary::class)->assertSuccessful();
    });
});

describe('admin dashboard', function () {
    it('renders the admin overview', function () {
        $admin = User::factory()->create();
        $admin->assignRole('admin');

        $this->actingAs($admin);
        Filament::setCurrentPanel(Filament::getPanel('admin'));

        livewire(AdminDashboard::class)->assertSuccessful();
    });
});
