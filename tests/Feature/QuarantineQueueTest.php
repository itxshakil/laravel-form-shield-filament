<?php

declare(strict_types=1);

namespace Itxshakil\FormShieldFilament\Tests\Feature;

use Closure;
use Filament\Actions\Action as FilamentAction;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Itxshakil\FormShield\Actor;
use Itxshakil\FormShield\Enums\Action;
use Itxshakil\FormShield\Enums\SpamSource;
use Itxshakil\FormShield\Events\SubmissionReleased;
use Itxshakil\FormShield\Finding;
use Itxshakil\FormShieldFilament\Resources\Quarantine\Pages\ListQuarantine;
use Itxshakil\FormShieldFilament\Tests\Fixtures\Inquiry;
use Itxshakil\FormShieldFilament\Tests\Fixtures\InquiryPolicy;
use Itxshakil\FormShieldFilament\Tests\Fixtures\LegacyInquiry;
use Itxshakil\FormShieldFilament\Tests\TestCase;
use Itxshakil\FormShieldFilament\Widgets\PrecisionWidget;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\Test;

final class QuarantineQueueTest extends TestCase
{
    /** @var list<string> */
    private static array $ran = [];

    protected function setUp(): void
    {
        parent::setUp();

        self::$ran = [];
        Filament::setCurrentResourceConfigurationKey('inquiries');
    }

    /** @return Testable<ListQuarantine> */
    private function queue(): Testable
    {
        return Livewire::test(ListQuarantine::class);
    }

    #[Test]
    public function the_queue_lists_unreviewed_spam(): void
    {
        $quarantined = $this->inquiry();
        $banned = $this->inquiry(Action::Ban);
        $clean = $this->inquiry(Action::Allow);
        $reviewed = $this->inquiry()->markAsSpam($this->admin);

        $this->queue()
            ->assertOk()
            ->assertCanSeeTableRecords([$quarantined, $banned])
            ->assertCanNotSeeTableRecords([$clean, $reviewed])
            ->assertCountTableRecords(2);
    }

    #[Test]
    public function the_queue_shows_reviewed_spam_on_request(): void
    {
        $unreviewed = $this->inquiry();
        $reviewed = $this->inquiry()->markAsSpam($this->admin);

        $this->queue()
            ->filterTable('reviewed', true)
            ->assertCanSeeTableRecords([$reviewed])
            ->assertCanNotSeeTableRecords([$unreviewed]);
    }

    #[Test]
    public function reason_badges_come_from_the_stored_findings(): void
    {
        $record = $this->inquiry();

        $this->queue()
            ->assertTableColumnStateSet('reasons', ['no_js', 'too_fast'], $record);
    }

    #[Test]
    public function release_runs_held_actions_for_one_row(): void
    {
        $record = $this->inquiry(verdict: $this->verdict()->unlessSpam(static function (): void {
            self::$ran[] = 'one';
        }));

        $this->queue()->callAction(TestAction::make('release')->table($record));

        $record->refresh();
        self::assertSame(['one'], self::$ran);
        self::assertFalse($record->is_spam);
        self::assertSame(SpamSource::Reviewer, $record->spam_source);
        self::assertSame('1', $record->reviewed_by);
        self::assertNull($record->spam_held);
    }

    #[Test]
    public function release_works_for_a_model_that_only_uses_the_trait(): void
    {
        Filament::setCurrentResourceConfigurationKey('legacy');

        $record = LegacyInquiry::createWithVerdict([], $this->verdict()->unlessSpam(static function (): void {
            self::$ran[] = 'legacy';
        }));

        $this->queue()
            ->assertCanSeeTableRecords([$record])
            ->callAction(TestAction::make('release')->table($record))
            ->assertDispatched(PrecisionWidget::REVIEWED_EVENT);

        self::assertSame(['legacy'], self::$ran);
        self::assertFalse($record->refresh()->is_spam);
    }

    #[Test]
    public function reasons_leave_out_report_mode_findings(): void
    {
        $record = $this->inquiry(findings: [
            new Finding('no_js', 2),
            new Finding('gibberish', 2, mode: Finding::REPORT),
            new Finding('too_fast', 3),
        ]);

        self::assertArrayHasKey('would_gibberish', $record->spam_signals ?? []);

        $this->queue()
            ->assertTableColumnStateSet('reasons', ['no_js', 'too_fast'], $record);
    }

    #[Test]
    public function bulk_release_runs_held_actions(): void
    {
        Event::fake([SubmissionReleased::class]);

        $first = $this->inquiry(verdict: $this->verdict()->unlessSpam(static function (): void {
            self::$ran[] = 'first';
        }));
        $second = $this->inquiry(verdict: $this->verdict()->unlessSpam(static function (): void {
            self::$ran[] = 'second';
        }));
        $untouched = $this->inquiry(verdict: $this->verdict()->unlessSpam(static function (): void {
            self::$ran[] = 'untouched';
        }));

        $this->queue()
            ->selectTableRecords([$first, $second])
            ->callAction(TestAction::make('releaseSelected')->table()->bulk())
            ->assertCanNotSeeTableRecords([$first, $second])
            ->assertCanSeeTableRecords([$untouched])
            ->assertDispatched(PrecisionWidget::REVIEWED_EVENT);

        self::assertEqualsCanonicalizing(['first', 'second'], self::$ran);
        self::assertNull($first->refresh()->spam_held);
        self::assertNull($second->refresh()->spam_held);
        self::assertFalse($first->is_spam);
        self::assertNotNull($untouched->refresh()->spam_held);
        Event::assertDispatchedTimes(SubmissionReleased::class, 2);
    }

    #[Test]
    public function mark_spam_sets_the_label(): void
    {
        $record = $this->inquiry(verdict: $this->verdict()->unlessSpam(static function (): void {
            self::$ran[] = 'discarded';
        }));

        $this->queue()
            ->callAction(TestAction::make('markSpam')->table($record))
            ->assertCanNotSeeTableRecords([$record])
            ->assertDispatched(PrecisionWidget::REVIEWED_EVENT);

        $record->refresh();
        self::assertTrue($record->is_spam);
        self::assertSame(SpamSource::Reviewer, $record->spam_source);
        self::assertNotNull($record->reviewed_at);
        self::assertSame('1', $record->reviewed_by);
        self::assertNull($record->spam_held);
        self::assertSame([], self::$ran);
    }

    #[Test]
    public function bulk_mark_spam_labels_every_selected_row(): void
    {
        $first = $this->inquiry();
        $second = $this->inquiry();

        $this->queue()
            ->selectTableRecords([$first, $second])
            ->callAction(TestAction::make('markSelectedAsSpam')->table()->bulk());

        self::assertTrue($first->refresh()->isReviewed());
        self::assertTrue($first->is_spam);
        self::assertTrue($second->refresh()->isReviewed());
    }

    #[Test]
    public function every_review_action_asks_for_confirmation(): void
    {
        $record = $this->inquiry();
        $confirms = static fn (FilamentAction $action): bool => $action->isConfirmationRequired();

        $this->queue()
            ->assertActionExists(TestAction::make('release')->table($record), $confirms)
            ->assertActionExists(TestAction::make('markSpam')->table($record), $confirms)
            ->assertActionExists(TestAction::make('releaseSelected')->table()->bulk(), $confirms)
            ->assertActionExists(TestAction::make('markSelectedAsSpam')->table()->bulk(), $confirms);
    }

    #[Test]
    public function filters_by_campaign(): void
    {
        $wave = $this->inquiry(campaign: 'c1a2b3');
        $other = $this->inquiry(campaign: 'ffee00');
        $none = $this->inquiry();

        $this->queue()
            ->filterTable('campaign', 'c1a2b3')
            ->assertCanSeeTableRecords([$wave])
            ->assertCanNotSeeTableRecords([$other, $none]);
    }

    #[Test]
    public function filters_by_actor_type(): void
    {
        $human = $this->inquiry(actor: Actor::human());
        $agent = $this->inquiry(actor: Actor::agent('gptbot'));
        $unknown = $this->inquiry(actor: Actor::unknown());

        $this->queue()
            ->filterTable('actor', 'agent')
            ->assertCanSeeTableRecords([$agent])
            ->assertCanNotSeeTableRecords([$human, $unknown])
            ->filterTable('actor', 'human')
            ->assertCanSeeTableRecords([$human])
            ->assertCanNotSeeTableRecords([$agent, $unknown])
            ->filterTable('actor', 'unknown')
            ->assertCanSeeTableRecords([$unknown])
            ->assertCanNotSeeTableRecords([$human, $agent]);
    }

    #[Test]
    public function filters_by_action_and_policy(): void
    {
        $quarantined = $this->inquiry(profile: 'contact');
        $banned = $this->inquiry(Action::Ban, profile: 'signup');

        $this->queue()
            ->filterTable('action', 'ban')
            ->assertCanSeeTableRecords([$banned])
            ->assertCanNotSeeTableRecords([$quarantined])
            ->resetTableFilters()
            ->filterTable('policy', 'contact')
            ->assertCanSeeTableRecords([$quarantined])
            ->assertCanNotSeeTableRecords([$banned]);
    }

    #[Test]
    public function a_user_who_may_only_view_cannot_review_a_row(): void
    {
        $record = $this->heldInquiry();
        $this->allowReviewing(static fn (): bool => false);

        $this->queue()
            ->assertCanSeeTableRecords([$record])
            ->assertActionHidden(TestAction::make('release')->table($record))
            ->assertActionHidden(TestAction::make('markSpam')->table($record));

        $this->assertNotReviewed($record);
    }

    #[Test]
    public function a_bulk_action_skips_the_rows_the_user_may_not_update(): void
    {
        $allowed = $this->heldInquiry();
        $denied = $this->heldInquiry();
        $this->allowReviewing(static fn (Inquiry $inquiry): bool => $inquiry->is($allowed));

        $this->queue()
            ->selectTableRecords([$allowed, $denied])
            ->callAction(TestAction::make('releaseSelected')->table()->bulk());

        self::assertFalse($allowed->refresh()->is_spam);
        self::assertSame(['held'], self::$ran);
        $this->assertNotReviewed($denied);
    }

    #[Test]
    public function marking_as_spam_in_bulk_skips_the_rows_the_user_may_not_update(): void
    {
        $denied = $this->heldInquiry();
        $this->allowReviewing(static fn (): bool => false);

        $this->queue()
            ->selectTableRecords([$denied])
            ->callAction(TestAction::make('markSelectedAsSpam')->table()->bulk());

        $this->assertNotReviewed($denied);
    }

    /** @param Closure(Inquiry): bool $mayUpdate */
    private function allowReviewing(Closure $mayUpdate): void
    {
        InquiryPolicy::$mayUpdate = $mayUpdate;
        Gate::policy(Inquiry::class, InquiryPolicy::class);
    }

    private function heldInquiry(): Inquiry
    {
        return $this->inquiry(verdict: $this->verdict()->unlessSpam(static function (): void {
            self::$ran[] = 'held';
        }));
    }

    private function assertNotReviewed(Inquiry $record): void
    {
        $record->refresh();

        self::assertTrue($record->is_spam);
        self::assertNull($record->reviewed_at);
        self::assertNotNull($record->spam_held);
    }
}
