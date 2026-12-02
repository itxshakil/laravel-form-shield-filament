<?php

declare(strict_types=1);

namespace Itxshakil\FormShieldFilament\Support;

use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Eloquent\Model;
use InvalidArgumentException;
use Itxshakil\FormShield\Concerns\HasSpamVerdict;
use Itxshakil\FormShield\Contracts\ReviewsSpam;
use LogicException;

/**
 * Which models the plugin can review: those that implement `ReviewsSpam`,
 * and, for apps that have not declared the interface yet, those that only
 * use the `HasSpamVerdict` trait (which implements every method of it).
 */
final class SpamModel
{
    /** @param class-string $model */
    public static function accepts(string $model): bool
    {
        return is_subclass_of($model, Model::class)
            && (is_subclass_of($model, ReviewsSpam::class) || in_array(HasSpamVerdict::class, class_uses_recursive($model), true));
    }

    /**
     * @param  class-string  $model
     *
     * @throws InvalidArgumentException When the plugin can't review the model.
     */
    public static function assert(string $model, string $what): void
    {
        if (! self::accepts($model)) {
            throw new InvalidArgumentException("[{$model}] can't {$what}: it must be an Eloquent model that implements ".ReviewsSpam::class.' (or uses '.HasSpamVerdict::class.').');
        }
    }

    /** Label a row spam or ham as the given reviewer, through the core's locked review. */
    public static function review(Model $record, bool $isSpam, ?Authenticatable $reviewer): void
    {
        if ($record instanceof ReviewsSpam) {
            $isSpam ? $record->markAsSpam($reviewer) : $record->markAsHam($reviewer);

            return;
        }

        // A trait-only model: the same methods, without the interface to type them.
        if (! method_exists($record, 'markAsSpam') || ! method_exists($record, 'markAsHam')) {
            throw new LogicException($record::class.' does not implement '.ReviewsSpam::class.'.');
        }

        $isSpam ? $record->markAsSpam($reviewer) : $record->markAsHam($reviewer);
    }
}
