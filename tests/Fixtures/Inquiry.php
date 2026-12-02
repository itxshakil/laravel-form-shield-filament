<?php

declare(strict_types=1);

namespace Itxshakil\FormShieldFilament\Tests\Fixtures;

use Illuminate\Database\Eloquent\Model;
use Itxshakil\FormShield\Concerns\HasSpamVerdict;

final class Inquiry extends Model
{
    use HasSpamVerdict;

    protected $table = 'inquiries';

    /** @var list<string> */
    protected $fillable = ['name', 'email', 'message'];
}
