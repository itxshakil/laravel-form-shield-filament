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
use InvalidArgumentException;
use Itxshakil\FormShield\Concerns\HasSpamVerdict;
use Itxshakil\FormShield\Enums\SignalMode;
use Itxshakil\FormShield\Reporting\Precision;
use Itxshakil\FormShield\Reporting\SignalPrecision;
use Livewire\Attributes\Locked;

/**
 * How precise each signal has been on one model, measured against the rows a
 * person reviewed: the window's totals, then one row per signal.
 *
 * Enforced signals come first. Signals in report mode, and the `would_*`
 * findings of report-only rules, follow under "Report-only": they never
 * decided anything, so their precision says whether they are safe to enforce.
 *
 *     PrecisionWidget::make(['model' => Inquiry::class, 'days' => 30])
 */
class PrecisionWidget extends TableWidget
{
    public const ENFORCED = 'Enforced';

    public const REPORT_ONLY = 'Report-only';

    /** @var class-string<Model> */
    #[Locked]
    public string $model;

    #[Locked]
    public int $days = 30;

    protected string $view = 'form-shield-filament::precision-widget';

    protected int|string|array $columnSpan = 'full';

    private ?Precision $measured = null;

    public function mount(): void
    {
        if (! is_subclass_of($this->model, Model::class) || ! in_array(HasSpamVerdict::class, class_uses_recursive($this->model), true)) {
            throw new InvalidArgumentException("[{$this->model}] can't be measured: it must be an Eloquent model that uses ".HasSpamVerdict::class.'.');
        }
    }

    public function content(Schema $schema): Schema
    {
        $totals = $this->precision()->totals($this->policy());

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
                    ->options(fn (): array => array_combine($this->precision()->policies(), $this->precision()->policies())),
            ], layout: FiltersLayout::AboveContent)
            ->emptyStateHeading('Nothing to measure yet')
            ->emptyStateDescription("No submissions were stored in the last {$this->days} days.");
    }

    /**
     * Enforced signals, then report-mode signals and `would_*` findings, keyed
     * by where they came from so a name returned by both lists stays two rows.
     *
     * @return array<string, array<string, mixed>>
     */
    protected function rows(): array
    {
        $policy = $this->policy();
        $enforced = [];
        $reportOnly = [];

        foreach ($this->precision()->signals($policy) as $row) {
            if ($row->mode === SignalMode::Enforce) {
                $enforced['signal:'.$row->signal] = $this->row($row, self::ENFORCED);
            } else {
                $reportOnly['signal:'.$row->signal] = $this->row($row, self::REPORT_ONLY);
            }
        }

        foreach ($this->precision()->wouldHave($policy) as $row) {
            $reportOnly['would:'.$row->signal] = $this->row($row, self::REPORT_ONLY);
        }

        return [...$enforced, ...$reportOnly];
    }

    /** @return array<string, mixed> */
    protected function row(SignalPrecision $row, string $section): array
    {
        return [
            'section' => $section,
            'signal' => $row->signal,
            'mode' => $row->mode->value,
            'weight' => $row->weight,
            'fired' => $row->fired,
            'reviewed' => $row->reviewed,
            'reviewed_as_ham' => $row->reviewedAsHam(),
            'precision' => $row->precision(),
        ];
    }

    protected function policy(): ?string
    {
        $filter = $this->tableFilters['policy'] ?? null;
        $policy = is_array($filter) ? ($filter['value'] ?? null) : null;

        return is_string($policy) && $policy !== '' ? $policy : null;
    }

    protected function precision(): Precision
    {
        return $this->measured ??= Precision::measure($this->model, $this->days);
    }
}
