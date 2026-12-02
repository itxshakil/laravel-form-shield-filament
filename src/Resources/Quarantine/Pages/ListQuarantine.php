<?php

declare(strict_types=1);

namespace Itxshakil\FormShieldFilament\Resources\Quarantine\Pages;

use Filament\Resources\Pages\ListRecords;
use Itxshakil\FormShieldFilament\Resources\Quarantine\QuarantineResource;

class ListQuarantine extends ListRecords
{
    protected static string $resource = QuarantineResource::class;
}
