<?php

declare(strict_types=1);

namespace App\DevTools\PHPStan\Rules\Complexity\Fixtures\ExcessiveMethodLengthRule;

final class LongConstructorWithBody
{
    public int $total;

    public function __construct(
        public int $a1,
        public int $a2,
        public int $a3,
        public int $a4,
        public int $a5,
        public int $a6,
        public int $a7,
        public int $a8,
        public int $a9,
        public int $a10,
        public int $a11,
        public int $a12,
        public int $a13,
        public int $a14,
        public int $a15,
        public int $a16,
        public int $a17,
        public int $a18,
        public int $a19,
        public int $a20,
        public int $a21,
        public int $a22,
        public int $a23,
        public int $a24,
        public int $a25,
        public int $a26,
        public int $a27,
        public int $a28,
        public int $a29,
        public int $a30,
        public int $a31,
        public int $a32,
        public int $a33,
        public int $a34,
        public int $a35,
        public int $a36,
        public int $a37,
        public int $a38,
        public int $a39,
        public int $a40,
    ) {
        $this->total = $a1 + $a40;
    }
}
