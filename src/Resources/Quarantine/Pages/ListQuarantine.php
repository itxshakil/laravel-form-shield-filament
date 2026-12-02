<?php

declare(strict_types=1);

namespace Itxshakil\FormShieldFilament\Resources\Quarantine\Pages;

use Filament\Resources\Pages\ListRecords;
use Itxshakil\FormShieldFilament\FormShieldPlugin;
use Itxshakil\FormShieldFilament\Resources\Quarantine\QuarantineResource;
use Itxshakil\FormShieldFilament\Widgets\PrecisionWidget;

class ListQuarantine extends ListRecords
{
    protected static string $resource = QuarantineResource::class;

    protected function getHeaderWidgets(): array
    {
        $days = FormShieldPlugin::get()->getPrecisionDays();

        if ($days === null) {
            return [];
        }

        return [
            PrecisionWidget::make(['model' => static::getResource()::getModel(), 'days' => $days]),
        ];
    }
}
