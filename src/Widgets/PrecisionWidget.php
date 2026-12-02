<?php

declare(strict_types=1);

namespace Itxshakil\FormShieldFilament\Widgets;

use Filament\Schemas\Components\EmbeddedTable;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Enums\FiltersLayout;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Grouping\Group;
use Filament\Tables\Table;
use Filament\Widgets\StatsOverviewWidget\Stat;
use Filament\Widgets\TableWidget;
use Illuminate\Database\Eloquent\Model;
use Itxshakil\FormShield\Enums\SignalMode;
use Itxshakil\FormShieldFilament\Support\PrecisionCache;
use Itxshakil\FormShieldFilament\Support\SpamModel;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;

/**
 * How precise each signal has been on one model, measured against the rows a
 * person reviewed: the window's totals, then one row per signal.
 *
 * Enforced signals come first. Signals in report mode, and the `would_*`
 * findings of report-only rules, follow under "Report-only": they never
 * decided anything, so their precision says whether they are safe to enforce.
 *
 *     PrecisionWidget::make(['model' => Inquiry::class, 'days' => 30])
 *
 * The measurement is cached for five minutes per model, policy and window,
 * and cleared when the queue reviews a row.
 *
 * @phpstan-import-type Measurement from PrecisionCache
 */
class PrecisionWidget extends TableWidget
{
    public const ENFORCED = 'Enforced';

    public const REPORT_ONLY = 'Report-only';

    /** Dispatched by the quarantine queue after a review, so the widget re-reads its (cleared) measurement. */
    public const REVIEWED_EVENT = 'form-shield-reviewed';

    /** @var class-string<Model> */
    #[Locked]
    public string $model;

    #[Locked]
    public int $days = 30;

    protected string $view = 'form-shield-filament::precision-widget';

    protected int|string|array $columnSpan = 'full';

    /** @var array<string, mixed>|null */
    private ?array $measured = null;

    public function mount(): void
    {
        SpamModel::assert($this->model, 'be measured');
    }

    public function content(Schema $schema): Schema
    {
        $totals = $this->measurement()['totals'];

        return $schema->components([
            Section::make('Signal precision')
                ->description("The last {$this->days} days, measured against the rows a person reviewed.")
                ->schema([
                    Stat::make('Submissions', $totals['submissions']),
                    Stat::make('Quarantined', $totals['quarantined']),
                    Stat::make('Reviewed', $totals['reviewed']),
                    Stat::make('False positives', $totals['false_positives'])
                        ->description('Flagged, then released'),
                    Stat::make('Missed spam', $totals['missed'])
                        ->description('Passed, then marked spam'),
                ])
                ->columns(['default' => 2, 'md' => 5])
                ->contained(false),
            EmbeddedTable::make(),
        ]);
    }

    public function table(Table $table): Table
    {
        return $table
            ->heading('Signals')
            ->records(fn (): array => $this->rows())
            ->paginated(false)
            ->defaultGroup(
                Group::make('section')
                    ->label('Signals')
                    ->titlePrefixedWithLabel(false)
                    ->collapsible(false),
            )
            ->groupingSettingsHidden()
            ->columns([
                TextColumn::make('signal')
                    ->label('Signal')
                    ->fontFamily('mono'),
                TextColumn::make('mode')
                    ->label('Mode')
                    ->badge()
                    ->color(static fn (string $state): string => $state === SignalMode::Enforce->value ? 'success' : 'gray'),
                TextColumn::make('weight')
                    ->label('Weight')
                    ->placeholder('-'),
                TextColumn::make('fired')
                    ->label('Fired')
                    ->numeric(),
                TextColumn::make('reviewed')
                    ->label('Reviewed')
                    ->numeric(),
                TextColumn::make('reviewed_as_ham')
                    ->label('Reviewed as ham')
                    ->numeric(),
                TextColumn::make('precision')
                    ->label('Precision')
                    ->formatStateUsing(static fn (mixed $state): string => is_numeric($state) ? round((float) $state * 100).'%' : '-')
                    ->default('-'),
            ])
            ->filters([
                SelectFilter::make('policy')
                    ->label('Policy')
                    ->placeholder('All policies')
                    ->options(fn (): array => array_combine($this->measurement()['policies'], $this->measurement()['policies'])),
            ], layout: FiltersLayout::AboveContent)
            ->emptyStateHeading('Nothing to measure yet')
            ->emptyStateDescription("No submissions were stored in the last {$this->days} days.");
    }

    /** Re-render after the queue reviews a row; the review already cleared the cached measurement. */
    #[On(self::REVIEWED_EVENT)]
    public function refreshPrecision(): void
    {
        $this->measured = null;
        $this->flushCachedTableRecords();
    }

    /**
     * Enforced signals, then report-mode signals and `would_*` findings, keyed
     * by where they came from so a name returned by both lists stays two rows.
     * Whatever `signals()` and `wouldHave()` return is shown: the mode, not
     * the name, decides the group.
     *
     * @return array<string, array<string, mixed>>
     */
    protected function rows(): array
    {
        $measurement = $this->measurement();
        $enforced = [];
        $reportOnly = [];

        foreach ($measurement['signals'] as $row) {
            if ($row['mode'] === SignalMode::Enforce->value) {
                $enforced['signal:'.$row['signal']] = ['section' => self::ENFORCED, ...$row];
            } else {
                $reportOnly['signal:'.$row['signal']] = ['section' => self::REPORT_ONLY, ...$row];
            }
        }

        foreach ($measurement['would_have'] as $row) {
            $reportOnly['would:'.$row['signal']] = ['section' => self::REPORT_ONLY, ...$row];
        }

        return [...$enforced, ...$reportOnly];
    }

    protected function policy(): ?string
    {
        $filter = $this->tableFilters['policy'] ?? null;
        $policy = is_array($filter) ? ($filter['value'] ?? null) : null;

        return is_string($policy) && $policy !== '' ? $policy : null;
    }

    /** @return Measurement */
    protected function measurement(): array
    {
        /** @var Measurement */
        return $this->measured ??= PrecisionCache::measure($this->model, $this->days, $this->policy());
    }
}
