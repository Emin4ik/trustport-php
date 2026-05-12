<?php declare(strict_types=1);

namespace Trustport;

final class VerifySession
{
    public string $sid;
    public string $claimToken;
    public string $verifyUrl;
    public string $qrUrl;
    public \DateTimeImmutable $expiresAt;

    public function __construct(
        string $sid,
        string $claimToken,
        string $verifyUrl,
        string $qrUrl,
        \DateTimeImmutable $expiresAt
    ) {
        $this->sid        = $sid;
        $this->claimToken = $claimToken;
        $this->verifyUrl  = $verifyUrl;
        $this->qrUrl      = $qrUrl;
        $this->expiresAt  = $expiresAt;
    }
}
