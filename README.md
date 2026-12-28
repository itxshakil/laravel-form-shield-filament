# Form Shield for Filament

A Filament panel plugin for [Form Shield](https://github.com/itxshakil/laravel-form-shield).
It adds a quarantine queue for each model that stores spam verdicts, so a reviewer can release a legitimate submission or confirm spam in one click.

## Requirements

- PHP 8.3 or newer
- Filament 5 (with Livewire 4)
- `itxshakil/laravel-form-shield` 2.0 or newer, with the 2.0 spam columns on each model you review

## Install

```bash
composer require itxshakil/laravel-form-shield-filament
```

Register the plugin in your panel provider, and list the models whose submissions you want to review:

```php
use App\Models\Inquiry;
use Itxshakil\FormShieldFilament\FormShieldPlugin;

public function panel(Panel $panel): Panel
{
    return $panel
        // ...
        ->plugin(FormShieldPlugin::make()->models([Inquiry::class]));
}
```

Each model must use the `HasSpamVerdict` trait and have the spam columns.
Declare the `ReviewsSpam` interface beside the trait, so the plugin can type against it:

```php
use Itxshakil\FormShield\Concerns\HasSpamVerdict;
use Itxshakil\FormShield\Contracts\ReviewsSpam;

class Inquiry extends Model implements ReviewsSpam
{
    use HasSpamVerdict;
}
```

A model that only uses the trait is still accepted, since the trait implements every method of the interface.
See [storing and reviewing](https://github.com/itxshakil/laravel-form-shield/blob/main/docs/storing-and-reviewing.md) in the core docs to add them.

To review the built-in submission log (`form_shield_submissions`) as well, add `withSubmissionLog()`:

```php
FormShieldPlugin::make()
    ->models([Inquiry::class])
    ->withSubmissionLog();
```

## The quarantine queue

Each model gets its own page under the Quarantine navigation group, at `/{panel}/quarantine/{key}`.
The key is the kebab-case plural of the class name, so `Inquiry` is served at `quarantine/inquiries`.
To choose the key yourself, or to review two models with the same class name, pass the models as key => model:

```php
FormShieldPlugin::make()->models(['contact' => Inquiry::class]);
```

The queue lists the rows that are spam right now and that nobody has reviewed yet.
The navigation badge counts them.

| Column | Source |
|---|---|
| Received | `created_at` |
| Policy | `spam_profile` |
| Action | `spam_action` |
| Actor | `spam_actor` |
| Campaign | `spam_campaign` |
| Score | `spam_score` |
| Reasons | the stored findings, read with `Verdict::fromRecord()` |

Filters narrow the queue by action, policy, actor type (human, agent or unknown), campaign, and whether a row was reviewed.
The reviewed filter starts on "Waiting for review", and switching it shows the rows a reviewer already confirmed as spam.

### Actions

- **Release** calls `markAsHam()` with the signed-in user.
  The row leaves the queue, and the actions held for it with `unlessSpam()` run once.
- **Mark spam** calls `markAsSpam()` with the signed-in user.
  The label is recorded and the held actions are discarded.

Both are available per row and as bulk actions, and every one asks for confirmation first.
Bulk actions review the selected rows one at a time, so each goes through the core's locked review and its held actions run exactly once.

### Who can review

If the model has a policy, `viewAny` opens the queue and `update` is needed to release a row or mark it as spam.
Someone who may only view sees no row actions, and a bulk action skips the rows they may not update.
A model without a policy can be reviewed by everyone who can open the panel, as anywhere in Filament.

There is no create or edit page.
The queue is for deciding, not for changing what was submitted.

## Signal precision

Add `precisionWidget()` to show, above each queue, how precise every signal has been on that queue's model:

```php
FormShieldPlugin::make()
    ->models([Inquiry::class])
    ->precisionWidget(days: 30);
```

Precision is measured against the rows a person reviewed, with `Itxshakil\FormShield\Reporting\Precision`.
Rows the detector flagged and nobody checked are left out, because scoring against them only confirms what the detector already believes.

The widget has two parts.

- A stats header with the window's totals: submissions, quarantined, reviewed, false positives and missed spam.
- A table with one row per signal: mode (enforce or report), weight, how often it fired, how many of those rows were reviewed, how many were reviewed as ham, and the precision.
  The precision shows "-" until at least one row the signal fired on has been reviewed.

Enforced signals come first.
Signals in report mode and the `would_*` findings of report-only rules follow in their own "Report-only" group, since they never decided anything.
A policy select narrows both parts to one policy.
The rows are shown as `signals()` and `wouldHave()` return them, and the mode decides the group, so a report-mode signal stored as `would_<signal>` is listed under its own name as report-only.

Measuring reads every row in the window, so the result is cached for five minutes per model, policy and window.
Releasing or marking a row from the queue clears the cache for that model, and the widget re-reads it right away.
A review made outside the panel shows up within five minutes.

The widget sits on the queue page rather than the dashboard.
It is measured for one model, and the queue page is where that model is already known.
It is also where the labels that feed it are made, so a reviewer sees the effect of their decisions next to the rows they decide on.

To place it somewhere else, such as a dashboard, use the widget directly:

```php
use Itxshakil\FormShieldFilament\Widgets\PrecisionWidget;

PrecisionWidget::make(['model' => Inquiry::class, 'days' => 30]);
```

## Screenshots

## Testing

```bash
composer qa
```

This runs Pint, PHPStan at level max, and the PHPUnit suite.

## License

The MIT License (MIT).
See [LICENSE.md](LICENSE.md).
