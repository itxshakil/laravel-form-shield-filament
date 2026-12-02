<?php

declare(strict_types=1);

namespace Itxshakil\FormShieldFilament\Tests\Fixtures;

use Illuminate\Database\Eloquent\Model;

/** A model without the spam columns, which the plugin must refuse. */
final class Lead extends Model
{
    protected $table = 'leads';
}
