<?php

namespace App\Exceptions;

use Exception;

class ApiProblemException extends Exception
{
    /**
     * @param  array<string, mixed>  $extensions
     */
    public function __construct(
        string $detail,
        private readonly int $status = 400,
        private readonly string $title = 'Bad Request',
        private readonly string $type = 'https://ticketbooking.local/problems/business-rule-violation',
        private readonly ?string $errorCode = null,
        private readonly array $extensions = [],
    ) {
        parent::__construct($detail, $status);
    }

    public function getStatus(): int
    {
        return $this->status;
    }

    public function getTitle(): string
    {
        return $this->title;
    }

    public function getType(): string
    {
        return $this->type;
    }

    public function getErrorCode(): ?string
    {
        return $this->errorCode;
    }

    /**
     * @return array<string, mixed>
     */
    public function getExtensions(): array
    {
        return $this->extensions;
    }
}
