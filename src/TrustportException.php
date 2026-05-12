<?php declare(strict_types=1);

namespace Trustport;

class TrustportException extends \RuntimeException
{
    public int $httpStatus;
    public string $errorCode;
    /** @var array<string,mixed>|null */
    public ?array $body;

    /**
     * @param array<string,mixed>|null $body
     */
    public function __construct(string $message, int $httpStatus, string $errorCode, ?array $body = null)
    {
        parent::__construct($message);
        $this->httpStatus = $httpStatus;
        $this->errorCode  = $errorCode;
        $this->body       = $body;
    }
}
