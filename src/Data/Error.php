<?php

namespace MartinPham\OpenApiGenerator\Data;

use Spatie\LaravelData\Data;

class Error extends Data
{
    public function __construct(
        public string $message,
    ) {}
}
