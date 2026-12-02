<?php

declare(strict_types=1);

namespace Itxshakil\FormShieldFilament\Tests\Fixtures;

use Illuminate\Database\Eloquent\Model;
use Itxshakil\FormShield\Concerns\HasSpamVerdict;

/** A model that uses the trait but has not declared ReviewsSpam yet. */
final class LegacyInquiry extends Model
{
    use HasSpamVerdict;

    protected $table = 'inquiries';
}
