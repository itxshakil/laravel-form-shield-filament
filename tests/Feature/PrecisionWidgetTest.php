<?php

declare(strict_types=1);

namespace Itxshakil\FormShieldFilament\Tests\Feature;

use Itxshakil\FormShield\Actor;
use Itxshakil\FormShield\Enums\Action;
use Itxshakil\FormShield\Finding;
use Itxshakil\FormShield\Verdict;
use Itxshakil\FormShieldFilament\FormShieldPlugin;
use Itxshakil\FormShieldFilament\Tests\Fixtures\Inquiry;
use Itxshakil\FormShieldFilament\Tests\TestCase;
use Itxshakil\FormShieldFilament\Widgets\PrecisionWidget;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\Test;

final class PrecisionWidgetTest extends TestCase
{
    /** @return Testable<PrecisionWidget> */
    private function widget(): Testable
    {
        return Livewire::test(PrecisionWidget::class, ['model' => Inquiry::class, 'days' => 30]);
    }

    /** @param list<Finding> $findings */
    private function row(array $findings, string $profile = 'contact', Action $action = Action::Quarantine): Inquiry
    {
        return $this->inquiry(verdict: Verdict::make($action, Actor::unknown(), $findings, $profile));
    }

    #[Test]
    public function the_widget_shows_precision(): void
    {
        // no_js fired on four rows: three reviewed, two of them spam, so 67%.
        $this->row([new Finding('no_js', 2), new Finding('too_fast', 3)])->markAsSpam($this->admin);
        $this->row([new Finding('no_js', 2), new Finding('too_fast', 3)])->markAsSpam($this->admin);
        $this->row([new Finding('no_js', 2), new Finding('too_fast', 3)])->markAsHam($this->admin);
        $this->row([new Finding('no_js', 2), new Finding('too_fast', 3)]);
        // url_in_name fired once and nobody reviewed it: no precision yet.
        $this->row([new Finding('url_in_name', 3), new Finding('no_js', 2)], profile: 'signup');
        $this->inquiry(Action::Allow);

        $widget = $this->widget()
            ->assertOk()
            ->assertSee('Signal precision')
            ->assertSee('Submissions')
            ->assertSee('False positives')
            ->assertCanSeeTableRecords(['signal:no_js', 'signal:too_fast', 'signal:url_in_name'])
            ->assertTableColumnStateSet('signal', 'no_js', 'signal:no_js')
            ->assertTableColumnStateSet('fired', 5, 'signal:no_js')
            ->assertTableColumnStateSet('reviewed', 3, 'signal:no_js')
            ->assertTableColumnFormattedStateSet('precision', '67%', 'signal:no_js')
            ->assertTableColumnFormattedStateSet('precision', '-', 'signal:url_in_name')
            ->assertTableColumnStateSet('mode', 'enforce', 'signal:no_js');

        $widget->assertSeeInOrder(['Submissions', '6', 'Quarantined', '4', 'Reviewed', '3', 'False positives', '1']);
    }

    #[Test]
    public function the_widget_filters_by_policy(): void
    {
        $this->row([new Finding('no_js', 2), new Finding('too_fast', 3)], profile: 'contact');
        $this->row([new Finding('url_in_name', 3), new Finding('no_js', 2)], profile: 'signup');

        $this->widget()
            ->filterTable('policy', 'signup')
            ->assertCanSeeTableRecords(['signal:url_in_name', 'signal:no_js'])
            ->assertCanNotSeeTableRecords(['signal:too_fast'])
            ->assertTableColumnStateSet('fired', 1, 'signal:no_js');
    }

    #[Test]
    public function the_widget_lists_report_only_rows_separately(): void
    {
        config()->set('form-shield.signals.gibberish.mode', 'report');

        $this->row([new Finding('no_js', 2), new Finding('gibberish', 2), new Finding('too_fast', 3)])->markAsSpam($this->admin);
        $this->row([new Finding('no_js', 2), new Finding('too_fast', 3), new Finding(Finding::WOULD_BAN, 0, mode: Finding::REPORT)])->markAsHam($this->admin);

        $this->widget()
            ->assertCanSeeTableRecords(['signal:no_js', 'signal:gibberish', 'would:would_ban'])
            ->assertTableColumnStateSet('mode', 'enforce', 'signal:no_js')
            ->assertTableColumnStateSet('mode', 'report', 'signal:gibberish')
            ->assertTableColumnStateSet('mode', 'report', 'would:would_ban')
            ->assertTableColumnFormattedStateSet('precision', '0%', 'would:would_ban')
            ->assertSeeInOrder(['Enforced', 'no_js', 'too_fast', 'Report-only', 'gibberish', 'would_ban']);
    }

    #[Test]
    public function the_widget_is_empty_without_rows(): void
    {
        $this->widget()
            ->assertOk()
            ->assertSee('Nothing to measure yet')
            ->assertDontSee('Report-only');
    }

    #[Test]
    public function the_queue_page_carries_the_widget_when_enabled(): void
    {
        $this->get('/admin/quarantine/inquiries')->assertOk()->assertSee('wire:name="form-shield-filament.precision-widget"', escape: false);
    }

    #[Test]
    public function the_widget_is_off_unless_asked_for(): void
    {
        self::assertNull(FormShieldPlugin::make()->getPrecisionDays());
        self::assertSame(7, FormShieldPlugin::make()->precisionWidget(days: 7)->getPrecisionDays());
    }
}
