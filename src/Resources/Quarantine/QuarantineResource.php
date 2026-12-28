<?php

declare(strict_types=1);

namespace Itxshakil\FormShieldFilament\Resources\Quarantine;

use BackedEnum;
use Filament\Actions\Action as TableAction;
use Filament\Actions\BulkAction;
use Filament\Actions\BulkActionGroup;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Itxshakil\FormShield\Enums\Action;
use Itxshakil\FormShield\Verdict;
use Itxshakil\FormShieldFilament\Resources\Quarantine\Pages\ListQuarantine;
use Itxshakil\FormShieldFilament\Support\PrecisionCache;
use Itxshakil\FormShieldFilament\Support\SpamModel;
use Itxshakil\FormShieldFilament\Widgets\PrecisionWidget;
use Livewire\Component;
use LogicException;
use UnitEnum;

/**
 * The review queue for one model that implements `ReviewsSpam`.
 *
 * The class is registered once per model through Filament's resource
 * configurations, so every queue shares this table and its actions, and
 * reads its model from the configuration of the current request.
 *
 * It lists the rows that are spam right now. Releasing a row marks it as
 * ham, which runs its held actions and takes it out of the queue; marking it
 * as spam records the reviewer's label and keeps it, behind the reviewed
 * filter.
 *
 * Reviewing changes the row and can run its held actions, so every action
 * needs the `update` ability of the model's policy, not only `viewAny`.
 *
 * @extends resource<Model, QuarantineConfiguration>
 */
class QuarantineResource extends Resource
{
    protected static ?string $configurationClass = QuarantineConfiguration::class;

    protected static ?string $slug = 'quarantine';

    protected static bool $isGloballySearchable = false;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedShieldExclamation;

    protected static string|UnitEnum|null $navigationGroup = 'Quarantine';

    /** A queue for one model: `QuarantineResource::make('inquiries')->model(Inquiry::class)`. */
    public static function make(string $key = 'default'): QuarantineConfiguration
    {
        return QuarantineConfiguration::make(static::class, $key);
    }

    public static function getModel(): string
    {
        return static::queue()->getModel();
    }

    public static function getNavigationLabel(): string
    {
        return static::queue()->getLabel() ?? static::getTitleCasePluralModelLabel();
    }

    public static function getNavigationBadge(): ?string
    {
        $count = static::scoped(static::getEloquentQuery(), 'unreviewed')->count();

        return $count > 0 ? (string) $count : null;
    }

    public static function getNavigationBadgeColor(): string
    {
        return 'warning';
    }

    /**
     * Every row that is spam right now, reviewed or not. The table narrows it
     * to the unreviewed ones by default, through the reviewed filter.
     *
     * @return Builder<Model>
     */
    public static function getEloquentQuery(): Builder
    {
        return static::scoped(parent::getEloquentQuery(), 'spam');
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('created_at', 'desc')
            ->columns([
                TextColumn::make('created_at')
                    ->label('Received')
                    ->dateTime()
                    ->sortable(),
                TextColumn::make('spam_profile')
                    ->label('Policy')
                    ->badge()
                    ->color('gray'),
                TextColumn::make('spam_action')
                    ->label('Action')
                    ->badge()
                    ->color(static fn (?string $state): string => $state === Action::Ban->value ? 'danger' : 'warning'),
                TextColumn::make('spam_actor')
                    ->label('Actor')
                    ->placeholder('unknown'),
                TextColumn::make('spam_campaign')
                    ->label('Campaign')
                    ->fontFamily('mono')
                    ->placeholder('-'),
                TextColumn::make('spam_score')
                    ->label('Score')
                    ->numeric()
                    ->sortable(),
                TextColumn::make('reasons')
                    ->label('Reasons')
                    ->badge()
                    ->color('danger')
                    ->state(static fn (Model $record): array => static::reasons($record)),
            ])
            ->filters([
                SelectFilter::make('action')
                    ->label('Action')
                    ->attribute('spam_action')
                    ->options([
                        Action::Quarantine->value => 'Quarantine',
                        Action::Ban->value => 'Ban',
                    ]),
                SelectFilter::make('policy')
                    ->label('Policy')
                    ->attribute('spam_profile')
                    ->options(static fn (): array => static::distinct('spam_profile')),
                SelectFilter::make('actor')
                    ->label('Actor')
                    ->options([
                        'human' => 'Human',
                        'agent' => 'Agent',
                        'unknown' => 'Unknown',
                    ])
                    ->query(static fn (Builder $query, array $data): Builder => static::whereActor($query, $data['value'] ?? null)),
                SelectFilter::make('campaign')
                    ->label('Campaign')
                    ->attribute('spam_campaign')
                    ->searchable()
                    ->options(static fn (): array => static::distinct('spam_campaign')),
                TernaryFilter::make('reviewed')
                    ->label('Reviewed')
                    ->placeholder('All')
                    ->trueLabel('Reviewed')
                    ->falseLabel('Waiting for review')
                    ->default(false)
                    ->queries(
                        true: static fn (Builder $query): Builder => static::scoped($query, 'reviewed'),
                        false: static fn (Builder $query): Builder => static::scoped($query, 'unreviewed'),
                    ),
            ])
            ->recordActions([
                TableAction::make('release')
                    ->authorize(static fn (Model $record): bool => static::canEdit($record))
                    ->label('Release')
                    ->icon(Heroicon::OutlinedCheckCircle)
                    ->color('success')
                    ->requiresConfirmation()
                    ->modalDescription('Mark this submission as legitimate and run the actions held for it.')
                    ->action(static fn (Model $record, Component $livewire) => static::review([$record], false, $livewire)),
                TableAction::make('markSpam')
                    ->authorize(static fn (Model $record): bool => static::canEdit($record))
                    ->label('Mark spam')
                    ->icon(Heroicon::OutlinedNoSymbol)
                    ->color('danger')
                    ->requiresConfirmation()
                    ->modalDescription('Confirm this submission is spam. Any actions held for it are discarded.')
                    ->hidden(static fn (Model $record): bool => $record->getAttribute('reviewed_at') !== null)
                    ->action(static fn (Model $record, Component $livewire) => static::review([$record], true, $livewire)),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    BulkAction::make('releaseSelected')
                        ->authorizeIndividualRecords(static fn (Model $record): bool => static::canEdit($record))
                        ->label('Release selected')
                        ->icon(Heroicon::OutlinedCheckCircle)
                        ->color('success')
                        ->requiresConfirmation()
                        ->modalDescription('Mark the selected submissions as legitimate and run the actions held for them.')
                        ->deselectRecordsAfterCompletion()
                        ->action(static fn (Collection $records, Component $livewire) => static::review($records, false, $livewire)),
                    BulkAction::make('markSelectedAsSpam')
                        ->authorizeIndividualRecords(static fn (Model $record): bool => static::canEdit($record))
                        ->label('Mark selected as spam')
                        ->icon(Heroicon::OutlinedNoSymbol)
                        ->color('danger')
                        ->requiresConfirmation()
                        ->modalDescription('Confirm the selected submissions are spam. Any actions held for them are discarded.')
                        ->deselectRecordsAfterCompletion()
                        ->action(static fn (Collection $records, Component $livewire) => static::review($records, true, $livewire)),
                ]),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListQuarantine::route('/'),
        ];
    }

    /**
     * The enforced findings that flagged the row, as stored: the deciding
     * hard reason, then the soft signals. Report-mode findings are left out.
     *
     * @return list<string>
     */
    public static function reasons(Model $record): array
    {
        return Verdict::fromRecord($record)->reasons();
    }

    /**
     * Release (`markAsHam()`, which runs the held actions) or confirm
     * (`markAsSpam()`, which discards them), one row at a time so each goes
     * through the core's locked review. Then the precision measurement of the
     * model is stale: clear it, and tell the widget to re-read it.
     *
     * @param  iterable<Model>  $records
     */
    protected static function review(iterable $records, bool $isSpam, Component $livewire): void
    {
        $reviewer = auth()->user();
        $reviewer = $reviewer instanceof Authenticatable ? $reviewer : null;

        foreach ($records as $record) {
            SpamModel::review($record, $isSpam, $reviewer);
        }

        PrecisionCache::flush(static::getModel());
        $livewire->dispatch(PrecisionWidget::REVIEWED_EVENT);
    }

    /**
     * @param  Builder<Model>  $query
     * @return Builder<Model>
     */
    protected static function whereActor(Builder $query, mixed $type): Builder
    {
        return in_array($type, ['human', 'agent', 'unknown'], true)
            ? static::scoped($query, 'actorType', $type)
            : $query;
    }

    /**
     * Apply one of the core's scopes (`spam`, `reviewed`, `unreviewed`,
     * `actorType`) by name. The resource only knows `Builder<Model>`, on
     * which static analysis can't see a model's scopes, so they go through
     * `Builder::scopes()`. A scope adds its wheres to the builder it is
     * given, so the same builder is returned.
     *
     * @param  Builder<Model>  $query
     * @return Builder<Model>
     */
    protected static function scoped(Builder $query, string $scope, mixed ...$parameters): Builder
    {
        $query->scopes([$scope => $parameters]);

        return $query;
    }

    /** @return array<string, string> */
    protected static function distinct(string $column): array
    {
        $values = [];

        foreach (static::getEloquentQuery()->whereNotNull($column)->distinct()->orderBy($column)->pluck($column) as $value) {
            if (is_string($value) && $value !== '') {
                $values[$value] = $value;
            }
        }

        return $values;
    }

    protected static function queue(): QuarantineConfiguration
    {
        $configuration = static::getConfiguration();

        if (! $configuration instanceof QuarantineConfiguration) {
            throw new LogicException('The quarantine resource is registered per model by FormShieldPlugin; register it with QuarantineResource::make($key)->model($model).');
        }

        return $configuration;
    }
}
