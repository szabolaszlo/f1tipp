<?php

namespace App\Tests\Unit\SeasonSummary;

use App\SeasonSummary\SummarySchema;
use PHPUnit\Framework\TestCase;

class SummarySchemaTest extends TestCase
{
    public function testValidFullSummaryPasses(): void
    {
        SummarySchema::assertValid(self::full());

        $this->addToAssertionCount(1);
    }

    public function testMinimalSummaryPasses(): void
    {
        SummarySchema::assertValid(self::minimal());

        $this->addToAssertionCount(1);
    }

    public function testUnknownSchemaVersionFails(): void
    {
        $data = self::full();
        $data['schemaVersion'] = 2;

        $this->expectException(\InvalidArgumentException::class);
        SummarySchema::assertValid($data);
    }

    public function testMissingSchemaVersionFails(): void
    {
        $data = self::full();
        unset($data['schemaVersion']);

        $this->expectException(\InvalidArgumentException::class);
        SummarySchema::assertValid($data);
    }

    public function testMissingMainFails(): void
    {
        $data = self::full();
        $data['standings'] = [$data['standings'][1]];

        $this->expectException(\InvalidArgumentException::class);
        SummarySchema::assertValid($data);
    }

    public function testMissingStandingsFails(): void
    {
        $data = self::full();
        unset($data['standings']);

        $this->expectException(\InvalidArgumentException::class);
        SummarySchema::assertValid($data);
    }

    public function testStandingRowWithoutPointsFails(): void
    {
        $data = self::full();
        unset($data['standings'][0]['rows'][1]['points']);

        $this->expectException(\InvalidArgumentException::class);
        SummarySchema::assertValid($data);
    }

    public function testTrophiesWithoutRowsFails(): void
    {
        $data = self::full();
        $data['trophies'] = ['values' => ['gold' => 25, 'silver' => 18, 'bronze' => 15]];

        $this->expectException(\InvalidArgumentException::class);
        SummarySchema::assertValid($data);
    }

    public function testEmptyBestOfNamesFails(): void
    {
        $data = self::full();
        $data['bestOf'][0]['rows'][0]['names'] = [];

        $this->expectException(\InvalidArgumentException::class);
        SummarySchema::assertValid($data);
    }

    public function testBestOfRowWithoutPointsFails(): void
    {
        $data = self::full();
        unset($data['bestOf'][1]['rows'][0]['points']);

        $this->expectException(\InvalidArgumentException::class);
        SummarySchema::assertValid($data);
    }

    public function testSameContentIgnoresYear(): void
    {
        $other = self::full();
        $other['year'] = 2020;

        $this->assertTrue(SummarySchema::sameContent(self::full(), $other));
    }

    public function testSameContentDetectsPointChange(): void
    {
        $a = self::minimal();
        $b = self::minimal();
        $a['standings'][0]['rows'][0]['points'] = 204;
        $b['standings'][0]['rows'][0]['points'] = 205;

        $this->assertFalse(SummarySchema::sameContent($a, $b));
    }

    public function testSameContentDetectsBestOfChange(): void
    {
        $other = self::full();
        $other['bestOf'][2]['rows'][0]['names'] = ['Blasio'];

        $this->assertFalse(SummarySchema::sameContent(self::full(), $other));
    }

    /**
     * A spec 2019-es példája.
     */
    private static function full(): array
    {
        return [
            'schemaVersion' => 1,
            'year' => 2019,
            'standings' => [
                [
                    'key' => 'main',
                    'rows' => [
                        ['place' => 1, 'name' => 'Karlitosz', 'points' => 638, 'trophies' => ['gold' => 4, 'silver' => 5, 'bronze' => 3]],
                        ['place' => 2, 'name' => 'Blasio', 'points' => 628, 'trophies' => ['gold' => 1, 'silver' => 8, 'bronze' => 4]],
                    ],
                ],
                ['key' => 'alternative', 'rows' => [['place' => 1, 'name' => 'Karlitosz', 'points' => 378, 'trophies' => null]]],
            ],
            'trophies' => [
                'values' => ['gold' => 25, 'silver' => 18, 'bronze' => 15],
                'rows' => [['name' => 'Karlitosz', 'gold' => 4, 'silver' => 5, 'bronze' => 3, 'points' => 235]],
            ],
            'bestOf' => [
                ['key' => 'qualify', 'rows' => [['names' => ['Blasio'], 'points' => 40]]],
                ['key' => 'race', 'rows' => [['names' => ['Blasio', 'Hispan', 'Karlitosz'], 'points' => 22]]],
                ['key' => 'weekend', 'rows' => [['names' => ['Annci'], 'points' => 15]]],
            ],
        ];
    }

    private static function minimal(): array
    {
        return [
            'schemaVersion' => 1,
            'year' => 2014,
            'standings' => [['key' => 'main', 'rows' => [['place' => 1, 'name' => 'Karlitosz', 'points' => 204]]]],
            'trophies' => null,
            'bestOf' => [],
        ];
    }
}
