<?php

declare(strict_types=1);

namespace Itxshakil\FormShieldFilament\Tests;

use BladeUI\Heroicons\BladeHeroiconsServiceProvider;
use BladeUI\Icons\BladeIconsServiceProvider;
use Filament\Actions\ActionsServiceProvider;
use Filament\Facades\Filament;
use Filament\FilamentServiceProvider;
use Filament\Forms\FormsServiceProvider;
use Filament\Infolists\InfolistsServiceProvider;
use Filament\Notifications\NotificationsServiceProvider;
use Filament\QueryBuilder\QueryBuilderServiceProvider;
use Filament\Schemas\SchemasServiceProvider;
use Filament\Support\SupportServiceProvider;
use Filament\Tables\TablesServiceProvider;
use Filament\Widgets\WidgetsServiceProvider;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Schema;
use Itxshakil\FormShield\Actor;
use Itxshakil\FormShield\Enums\Action;
use Itxshakil\FormShield\Finding;
use Itxshakil\FormShield\FormShieldServiceProvider;
use Itxshakil\FormShield\Verdict;
use Itxshakil\FormShieldFilament\FormShieldFilamentServiceProvider;
use Itxshakil\FormShieldFilament\Tests\Fixtures\AdminPanelProvider;
use Itxshakil\FormShieldFilament\Tests\Fixtures\Inquiry;
use Itxshakil\FormShieldFilament\Tests\Fixtures\User;
use Livewire\LivewireServiceProvider;
use LogicException;
use Orchestra\Testbench\TestCase as Orchestra;

abstract class TestCase extends Orchestra
{
    protected User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow('2026-12-01 12:00:00');

        $this->createTables();

        $this->admin = User::query()->create(['name' => 'Admin', 'email' => 'admin@example.com', 'password' => 'secret']);
        $this->actingAs($this->admin);

        Filament::setCurrentPanel('admin');
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    /**
     * @param  \Illuminate\Foundation\Application  $app
     * @return list<class-string>
     */
    protected function getPackageProviders($app)
    {
        return [
            ActionsServiceProvider::class,
            BladeHeroiconsServiceProvider::class,
            BladeIconsServiceProvider::class,
            FilamentServiceProvider::class,
            FormsServiceProvider::class,
            InfolistsServiceProvider::class,
            LivewireServiceProvider::class,
            NotificationsServiceProvider::class,
            QueryBuilderServiceProvider::class,
            SchemasServiceProvider::class,
            SupportServiceProvider::class,
            TablesServiceProvider::class,
            WidgetsServiceProvider::class,
            FormShieldServiceProvider::class,
            FormShieldFilamentServiceProvider::class,
            AdminPanelProvider::class,
        ];
    }

    /**
     * @param  \Illuminate\Foundation\Application  $app
     * @return void
     */
    protected function defineEnvironment($app)
    {
        $app['config']->set('app.key', 'base64:'.base64_encode(str_repeat('k', 32)));
        $app['config']->set('database.default', 'testing');
        $app['config']->set('cache.default', 'array');
        $app['config']->set('form-shield.hash_key', 'test-hash-key');
        $app['config']->set('auth.providers.users.model', User::class);
    }

    private function createTables(): void
    {
        Schema::create('users', static function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->string('email')->unique();
            $table->string('password');
            $table->rememberToken();
            $table->timestamps();
        });

        Schema::create('inquiries', static function (Blueprint $table): void {
            $table->id();
            $table->string('name')->nullable();
            $table->string('email')->nullable();
            $table->text('message')->nullable();
            $table->spamColumns();
            $table->timestamps();
        });

        $migration = require __DIR__.'/../vendor/itxshakil/laravel-form-shield/database/migrations/create_form_shield_submissions_table.php.stub';

        if (! $migration instanceof Migration || ! method_exists($migration, 'up')) {
            throw new LogicException('The core package no longer ships the submission log migration stub.');
        }

        $migration->up();
    }

    /**
     * A stored inquiry with the verdict a real inspection would have written.
     *
     * @param  list<Finding>|null  $findings
     */
    protected function inquiry(
        Action $action = Action::Quarantine,
        ?Actor $actor = null,
        ?array $findings = null,
        string $profile = 'contact',
        ?string $campaign = null,
        ?Verdict $verdict = null,
    ): Inquiry {
        $verdict ??= $this->verdict($action, $actor, $findings, $profile, $campaign);

        return Inquiry::createWithVerdict(['name' => 'Jane', 'email' => 'jane@example.com', 'message' => 'Hello'], $verdict);
    }

    /** @param list<Finding>|null $findings */
    protected function verdict(
        Action $action = Action::Quarantine,
        ?Actor $actor = null,
        ?array $findings = null,
        string $profile = 'contact',
        ?string $campaign = null,
    ): Verdict {
        $findings ??= $action === Action::Allow ? [] : [new Finding('no_js', 2), new Finding('too_fast', 3)];

        return Verdict::make($action, $actor ?? Actor::unknown(), $findings, $profile, campaign: $campaign);
    }
}
