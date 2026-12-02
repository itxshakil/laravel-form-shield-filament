<?php

declare(strict_types=1);

namespace Itxshakil\FormShieldFilament;

use Filament\Contracts\Plugin;
use Filament\Panel;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;
use InvalidArgumentException;
use Itxshakil\FormShield\Concerns\HasSpamVerdict;
use Itxshakil\FormShield\Models\ShieldSubmission;
use Itxshakil\FormShieldFilament\Resources\Quarantine\QuarantineResource;
use LogicException;

/**
 * Adds a quarantine queue to a panel for each model that stores verdicts:
 *
 *     $panel->plugin(FormShieldPlugin::make()->models([Inquiry::class]));
 *
 * Each queue is served at `quarantine/{key}`, where the key is the kebab
 * plural of the model's class name (`inquiries`) unless you pass one:
 * `->models(['contact' => Inquiry::class])`.
 */
class FormShieldPlugin implements Plugin
{
    public const ID = 'form-shield';

    /** @var array<string, class-string<Model>> */
    protected array $models = [];

    /** @var array<string, string> */
    protected array $labels = [];

    protected ?int $precisionDays = null;

    public static function make(): static
    {
        $plugin = app(static::class);

        if (! $plugin instanceof static) {
            throw new LogicException('The container resolved '.static::class.' to something else.');
        }

        return $plugin;
    }

    public static function get(): static
    {
        $plugin = filament(self::ID);

        if (! $plugin instanceof static) {
            throw new LogicException('The current panel does not use '.static::class.'.');
        }

        return $plugin;
    }

    public function getId(): string
    {
        return self::ID;
    }

    /**
     * The models to review. Each one must use `HasSpamVerdict`.
     *
     * @param  array<int|string, class-string<Model>>  $models  A list, or queue keys => models.
     */
    public function models(array $models): static
    {
        foreach ($models as $key => $model) {
            $this->add(is_string($key) ? $key : self::keyFor($model), $model);
        }

        return $this;
    }

    /** Add a queue for the built-in log (`form_shield_submissions`). */
    public function withSubmissionLog(string $key = 'submissions'): static
    {
        $this->add($key, ShieldSubmission::class);
        $this->labels[$key] = 'Submissions';

        return $this;
    }

    /**
     * Show signal precision above each quarantine queue, measured over the
     * last `$days` days of that queue's model.
     */
    public function precisionWidget(int $days = 30): static
    {
        if ($days < 1) {
            throw new InvalidArgumentException('The precision window must be at least one day.');
        }

        $this->precisionDays = $days;

        return $this;
    }

    /** The precision window in days, or null when the widget is off. */
    public function getPrecisionDays(): ?int
    {
        return $this->precisionDays;
    }

    /** @return array<string, class-string<Model>> */
    public function getModels(): array
    {
        return $this->models;
    }

    public function register(Panel $panel): void
    {
        $queues = [];

        foreach ($this->models as $key => $model) {
            $queues[] = QuarantineResource::make($key)->model($model)->label($this->labels[$key] ?? null);
        }

        $panel->resources($queues);
    }

    public function boot(Panel $panel): void {}

    /** @param class-string<Model> $model */
    protected function add(string $key, string $model): void
    {
        if (! is_subclass_of($model, Model::class) || ! in_array(HasSpamVerdict::class, class_uses_recursive($model), true)) {
            throw new InvalidArgumentException("[{$model}] can't have a quarantine queue: it must be an Eloquent model that uses ".HasSpamVerdict::class.'.');
        }

        if (isset($this->models[$key])) {
            throw new InvalidArgumentException("Two quarantine queues share the key [{$key}]: pass the models as key => model to tell them apart.");
        }

        $this->models[$key] = $model;
    }

    /** @param class-string<Model> $model */
    protected static function keyFor(string $model): string
    {
        return Str::kebab(Str::pluralStudly(class_basename($model)));
    }
}
