<?php

namespace Tests\Unit;

use App\Support\Sky;
use Carbon\Carbon;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class SkyTest extends TestCase
{
    #[DataProvider('boundaries')]
    public function test_period_changes_exactly_on_the_hour_in_wib(string $time, string $period): void
    {
        $this->assertSame($period, Sky::period(Carbon::parse('2037-08-10 '.$time, 'Asia/Jakarta')));
    }

    public static function boundaries(): array
    {
        return [
            ['00:00', 'malam'], ['04:59', 'malam'], ['05:00', 'pagi'], ['09:59', 'pagi'], ['10:00', 'siang'],
            ['14:59', 'siang'], ['15:00', 'sore'], ['17:59', 'sore'], ['18:00', 'malam'], ['23:59', 'malam'],
        ];
    }

    public function test_other_timezones_are_converted_to_wib(): void
    {
        $this->assertSame('pagi', Sky::period(Carbon::parse('2037-08-09 23:00', 'UTC')));
    }
}
