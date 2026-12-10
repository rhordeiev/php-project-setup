<?php

declare(strict_types=1);

namespace Rhordeiev\PhpProjectSetup;

final readonly class InitResult
{
    public function __construct(
        public string $pint,
        public string $phpstan,
        public bool $scriptsUpdated,
        public bool $baselined,
        public bool $needsLarastan,
    ) {}
}
