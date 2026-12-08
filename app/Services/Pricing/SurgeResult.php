<?php

namespace App\Services\Pricing;

final readonly class SurgeResult
{
    /** The multiplier (1.0 means no surge) and the id and name of the rule that set it, if any. */
    public function __construct(
        public float $multiplier,
        public ?int $ruleId = null,
        public ?string $ruleName = null,
    ) {}

    /** No surge: a multiplier of 1.0 and no rule. */
    public static function none(): self
    {
        return new self(1.0);
    }

    /** Whether the fare is raised at all (multiplier above 1.0). */
    public function isActive(): bool
    {
        return $this->multiplier > 1.0;
    }
}
