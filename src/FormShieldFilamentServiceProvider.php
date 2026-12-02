<?php

declare(strict_types=1);

namespace Itxshakil\FormShieldFilament;

use Illuminate\Support\ServiceProvider;
use Itxshakil\FormShieldFilament\Widgets\PrecisionWidget;
use Livewire\Livewire;

class FormShieldFilamentServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        $this->loadViewsFrom(__DIR__.'/../resources/views', 'form-shield-filament');

        Livewire::component('form-shield-filament.precision-widget', PrecisionWidget::class);
    }
}
