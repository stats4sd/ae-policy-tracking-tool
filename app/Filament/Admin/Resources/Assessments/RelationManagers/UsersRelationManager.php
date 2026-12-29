<?php

namespace App\Filament\Admin\Resources\Assessments\RelationManagers;

use App\Models\Assessment;
use App\Models\User;
use Awcodes\Shout\Components\Shout;
use Filament\Actions\Action;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class UsersRelationManager extends RelationManager
{
    protected static string $relationship = 'users';

    public function table(Table $table): Table
    {
        return $table
            ->recordTitleAttribute('name')
            ->columns([
                TextColumn::make('name'),
                TextColumn::make('email'),
                IconColumn::make('pivot.is_admin')
                    ->label('Assessment admin')
                    ->boolean(),
            ])
            ->filters([
                //
            ])
            ->headerActions([
                Action::make('invite users')
                    ->schema([
                        Shout::make('info')
                            ->type('info')
                            ->content('Add the email address(es) of the user(s) you would like to invite with a role. An invitation will be sent to each address.')
                            ->columnSpanFull(),
                        Repeater::make('users')
                            ->label('Email Addresses to Invite')
                            ->simple(
                                TextInput::make('email')
                                    ->email()
                                    ->required(),
                            )
                            ->reorderable(false)
                            ->addActionLabel('Add Another Email Address'),
                    ])
                    ->action(fn (array $data, self $livewire) => $this->handleInvitation($data)),
            ])
            ->recordActions([
                // Assessment admins can edit the assessment's priority actions and, once imports have screens, run
                // them. Only platform admins (who use this panel) set the flag.
                Action::make('toggleAssessmentAdmin')
                    ->label(fn (User $record): string => data_get($record, 'pivot.is_admin') ? 'Remove as assessment admin' : 'Make assessment admin')
                    ->icon(fn (User $record): string => data_get($record, 'pivot.is_admin') ? 'heroicon-o-shield-exclamation' : 'heroicon-o-shield-check')
                    ->requiresConfirmation()
                    ->modalDescription(fn (User $record): string => data_get($record, 'pivot.is_admin')
                        ? 'This member will no longer be able to edit the assessment\'s priority actions or confirm its imports.'
                        : 'Assessment admins can edit the assessment\'s priority actions and confirm its imports.')
                    ->action(function (User $record): void {
                        /** @var Assessment $assessment */
                        $assessment = $this->getOwnerRecord();
                        $makeAdmin = ! data_get($record, 'pivot.is_admin');
                        $assessment->members()->updateExistingPivot($record->id, ['is_admin' => $makeAdmin]);

                        Notification::make()->success()
                            ->title($makeAdmin ? "{$record->name} is now an assessment admin." : "{$record->name} is no longer an assessment admin.")
                            ->send();
                    }),
                EditAction::make(),
                DeleteAction::make(),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make(),
                ]),
            ]);
    }

    public function handleInvitation(array $data): void
    {

        /** @var Assessment $assessment */
        $assessment = $this->getOwnerRecord();

        $assessment->sendInvites($data['users']);
    }
}
