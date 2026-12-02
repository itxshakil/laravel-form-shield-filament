<?php

declare(strict_types=1);

namespace Itxshakil\FormShieldFilament\Resources\Quarantine;

use Filament\Resources\ResourceConfiguration;
use Illuminate\Database\Eloquent\Model;
use LogicException;

/**
 * One quarantine queue: the model whose rows it lists, under the
 * configuration key that names its URL (`quarantine/{key}`).
 */
class QuarantineConfiguration extends ResourceConfiguration
{
    /** @var class-string<Model>|null */
    protected ?string $model = null;

    protected ?string $label = null;

    /** @param class-string<Model> $model */
    public function model(string $model): static
    {
        $this->model = $model;

        return $this;
    }

    /** @return class-string<Model> */
    public function getModel(): string
    {
        return $this->model ?? throw new LogicException("The quarantine queue [{$this->getKey()}] has no model.");
    }

    /** The queue's name in the navigation, instead of the model's plural label. */
    public function label(?string $label): static
    {
        $this->label = $label;

        return $this;
    }

    public function getLabel(): ?string
    {
        return $this->label;
    }
}
