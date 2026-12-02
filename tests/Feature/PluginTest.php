<?php

declare(strict_types=1);

namespace Itxshakil\FormShieldFilament\Tests\Feature;

use Filament\Facades\Filament;
use InvalidArgumentException;
use Itxshakil\FormShield\Models\ShieldSubmission;
use Itxshakil\FormShieldFilament\FormShieldPlugin;
use Itxshakil\FormShieldFilament\Resources\Quarantine\QuarantineConfiguration;
use Itxshakil\FormShieldFilament\Resources\Quarantine\QuarantineResource;
use Itxshakil\FormShieldFilament\Tests\Fixtures\Inquiry;
use Itxshakil\FormShieldFilament\Tests\Fixtures\Lead;
use Itxshakil\FormShieldFilament\Tests\Fixtures\LegacyInquiry;
use Itxshakil\FormShieldFilament\Tests\TestCase;
use PHPUnit\Framework\Attributes\Test;

final class PluginTest extends TestCase
{
    #[Test]
    public function it_registers_one_queue_per_model(): void
    {
        $configurations = Filament::getDefaultPanel()->getResourceConfigurations();

        $models = [];

        foreach ($configurations as $configuration) {
            self::assertInstanceOf(QuarantineConfiguration::class, $configuration);
            self::assertSame(QuarantineResource::class, $configuration->getResource());
            $models[$configuration->getKey()] = $configuration->getModel();
        }

        self::assertSame(['inquiries' => Inquiry::class, 'legacy' => LegacyInquiry::class, 'submissions' => ShieldSubmission::class], $models);
    }

    #[Test]
    public function each_queue_page_renders(): void
    {
        $this->inquiry();

        $this->get('/admin/quarantine/inquiries')->assertOk()->assertSee('Inquiries');
        $this->get('/admin/quarantine/submissions')->assertOk()->assertSee('Submissions');
    }

    #[Test]
    public function the_navigation_lists_each_queue(): void
    {
        $this->get('/admin/quarantine/inquiries')
            ->assertOk()
            ->assertSee('/admin/quarantine/submissions');
    }

    #[Test]
    public function the_plugin_is_registered_under_its_id(): void
    {
        self::assertInstanceOf(FormShieldPlugin::class, FormShieldPlugin::get());
        self::assertSame('form-shield', FormShieldPlugin::make()->getId());
    }

    #[Test]
    public function models_can_be_given_their_own_keys(): void
    {
        $plugin = FormShieldPlugin::make()->models(['contact' => Inquiry::class]);

        self::assertSame(['contact' => Inquiry::class], $plugin->getModels());
    }

    #[Test]
    public function it_accepts_a_model_that_only_uses_the_trait(): void
    {
        $plugin = FormShieldPlugin::make()->models([LegacyInquiry::class]);

        self::assertSame(['legacy-inquiries' => LegacyInquiry::class], $plugin->getModels());
    }

    #[Test]
    public function it_refuses_a_model_without_spam_columns(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage(Lead::class);

        FormShieldPlugin::make()->models([Lead::class]);
    }

    #[Test]
    public function it_refuses_two_models_with_the_same_key(): void
    {
        $this->expectException(InvalidArgumentException::class);

        FormShieldPlugin::make()->models([Inquiry::class])->models(['inquiries' => ShieldSubmission::class]);
    }
}
