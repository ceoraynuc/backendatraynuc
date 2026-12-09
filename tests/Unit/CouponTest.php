<?php

namespace Tests\Unit;

use App\Models\Coupon;
use PHPUnit\Framework\TestCase;

class CouponTest extends TestCase
{
    public function test_percent_and_fixed_discounts(): void
    {
        $this->assertSame(300, (new Coupon(['type' => 'percent', 'value' => 25]))->apply(399));
        $this->assertSame(299, (new Coupon(['type' => 'fixed', 'value' => 100]))->apply(399));
        $this->assertSame(0, (new Coupon(['type' => 'fixed', 'value' => 1000]))->apply(399));
        $this->assertSame(0, (new Coupon(['type' => 'percent', 'value' => 150]))->apply(399));
    }
}
