<?php

declare(strict_types=1);

namespace Itxshakil\FormShieldFilament\Support;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;
use Itxshakil\FormShield\Reporting\Precision;
use Itxshakil\FormShield\Reporting\SignalPrecision;

/**
 * The precision widget's measurements, kept for five minutes per model,
 * policy and window, because measuring reads every row in the window.
 *
 * Each model has a generation number in its keys. A review from the queue
 * bumps it, so every cached measurement of that model goes stale at once,
 * whatever the policy or window, on any cache store (no tags needed).
 *
 * @phpstan-type Row array{signal: string, mode: string, weight: int|null, fired: int, reviewed: int, reviewed_as_ham: int, precision: float|null}
 * @phpstan-type Measurement array{totals: array{submissions: int, quarantined: int, reviewed: int, false_positives: int, missed: int}, signals: list<Row>, would_have: list<Row>, policies: list<string>}
 */
final class PrecisionCache
{
    public const TTL_SECONDS = 300;

    private const PREFIX = 'form-shield-filament:precision:';

    /**
     * @param  class-string<Model>  $model
     * @return Measurement
     */
    public static function measure(string $model, int $days, ?string $policy): array
    {
        $key = self::PREFIX.$model.':'.self::generation($model).':'.$days.':'.($policy ?? '*');

        /** @var Measurement */
        return Cache::remember($key, self::TTL_SECONDS, static function () use ($model, $days, $policy): array {
            $precision = Precision::measure($model, $days);

            return [
                'totals' => $precision->totals($policy),
                'signals' => array_map(self::row(...), $precision->signals($policy)),
                'would_have' => array_map(self::row(...), $precision->wouldHave($policy)),
                'policies' => $precision->policies(),
            ];
        });
    }

    /** @param class-string<Model> $model */
    public static function flush(string $model): void
    {
        Cache::forever(self::PREFIX.$model.':generation', self::generation($model) + 1);
    }

    /** @param class-string<Model> $model */
    private static function generation(string $model): int
    {
        $generation = Cache::get(self::PREFIX.$model.':generation', 0);

        return is_int($generation) ? $generation : 0;
    }

    /** @return Row */
    private static function row(SignalPrecision $row): array
    {
        return [
            'signal' => $row->signal,
            'mode' => $row->mode->value,
            'weight' => $row->weight,
            'fired' => $row->fired,
            'reviewed' => $row->reviewed,
            'reviewed_as_ham' => $row->reviewedAsHam(),
            'precision' => $row->precision(),
        ];
    }
}
