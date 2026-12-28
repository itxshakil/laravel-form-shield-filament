<?php

declare(strict_types=1);

namespace Itxshakil\FormShieldFilament\Tests\Fixtures;

use Closure;

final class InquiryPolicy
{
    /** @var Closure(Inquiry): bool */
    public static Closure $mayUpdate;

    public function viewAny(): bool
    {
        return true;
    }

    public function update(User $user, Inquiry $inquiry): bool
    {
        return (self::$mayUpdate)($inquiry);
    }
}
