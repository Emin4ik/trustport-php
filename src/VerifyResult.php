<?php declare(strict_types=1);

namespace Trustport;

final class VerifyResult
{
    public bool $ok;
    public ?string $subject;
    public ?string $userId;
    public ?\DateTimeImmutable $verifiedAt;
    /** One of: pending | expired | rejected | claimed (only set when !ok). */
    public ?string $status;

    private function __construct() {}

    public static function approved(string $subject, string $userId, \DateTimeImmutable $verifiedAt): self
    {
        $r = new self();
        $r->ok         = true;
        $r->subject    = $subject;
        $r->userId     = $userId;
        $r->verifiedAt = $verifiedAt;
        $r->status     = null;
        return $r;
    }

    public static function pending(string $status): self
    {
        $r = new self();
        $r->ok         = false;
        $r->subject    = null;
        $r->userId     = null;
        $r->verifiedAt = null;
        $r->status     = $status;
        return $r;
    }
}
