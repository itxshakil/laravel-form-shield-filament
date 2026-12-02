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

There is no create or edit page.
The queue is for deciding, not for changing what was submitted.

## Screenshots

## Testing

```bash
composer qa
```

This runs Pint, PHPStan at level max, and the PHPUnit suite.

## License

The MIT License (MIT).
See [LICENSE.md](LICENSE.md).
