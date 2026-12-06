<?php

namespace App\Calling\Data;

final readonly class NumberSearchCriteria
{
    public function __construct(
        public string $country,
        public ?string $areaCode = null,
        public ?string $contains = null,
        public string $type = 'mobile',
        public int $limit = 20,
    ) {}
}
