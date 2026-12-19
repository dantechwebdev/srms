<?php

namespace App\DTO;

final readonly class LoginDTO
{
    public function __construct(
        public string $identifier,
        public string $password,
        public bool $remember,
        public ?string $ip,
        public ?string $userAgent,
    ) {}

    public static function fromRequest(array $data, ?string $ip = null, ?string $userAgent = null): self
    {
        return new self(
            identifier: trim($data['identifier'] ?? $data['email']),
            password: $data['password'],
            remember: $data['remember'] ?? false,
            ip: $ip,
            userAgent: $userAgent,
        );
    }
}
