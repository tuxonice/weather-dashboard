<?php

declare(strict_types=1);

namespace App\Tests\Service;

use App\Service\OutlookRepository;
use PHPUnit\Framework\TestCase;
use Tlab\IpmaApi\ApiConnectorInterface;
use Tlab\IpmaApi\Enums\ForecastDayEnum;

final class OutlookRepositoryTest extends TestCase
{
    private const ROW = [
        'globalIdLocal'              => 1110600,
        'idWeatherType'              => 3,
        'classWindSpeed'             => 2,
        'classPrecInt'               => 1,
        'probabilityOfPrecipitation' => '35.0',
        'tMin'                       => '11.2',
        'tMax'                       => 18,
        'predWindDir'                => 'NW',
        'latitude'                   => '38.7660',
        'longitude'                  => '-9.1286',
    ];

    public function testFetchesTheEndpointOfTheRequestedDay(): void
    {
        $connector = $this->createMock(ApiConnectorInterface::class);
        $connector->expects(self::once())
            ->method('fetchData')
            ->with(self::stringEndsWith('/hp-daily-forecast-day1.json'))
            ->willReturn([]);

        (new OutlookRepository($connector))->forDay(ForecastDayEnum::TOMORROW);
    }

    public function testMapsAndCastsRowFields(): void
    {
        $record = $this->forDay(['data' => [self::ROW]])['records'][0];

        self::assertSame(1110600, $record->globalIdLocal);
        self::assertSame(3, $record->idWeatherType);
        self::assertSame(2, $record->windSpeedClass);
        self::assertSame(1, $record->rainfallIntensity);
        self::assertSame(35.0, $record->rainfallProb);
        self::assertSame(11.2, $record->minTemp);
        self::assertSame(18.0, $record->maxTemp);
        self::assertSame('NW', $record->winDir);
        self::assertSame(38.766, $record->latitude);
        self::assertSame(-9.1286, $record->longitude);
    }

    public function testMissingFieldsUseFallbacks(): void
    {
        $record = $this->forDay(['data' => [[]]])['records'][0];

        self::assertSame(0, $record->globalIdLocal);
        self::assertSame(0, $record->idWeatherType);
        self::assertSame(0, $record->windSpeedClass);
        self::assertNull($record->rainfallIntensity);
        self::assertSame(0.0, $record->rainfallProb);
        self::assertSame(0.0, $record->minTemp);
        self::assertSame(0.0, $record->maxTemp);
        self::assertSame('', $record->winDir);
        self::assertSame(0.0, $record->latitude);
        self::assertSame(0.0, $record->longitude);
    }

    public function testNonScalarFieldsUseFallbacks(): void
    {
        $row = array_fill_keys(array_keys(self::ROW), ['unexpected']);
        $record = $this->forDay(['data' => [$row]])['records'][0];

        self::assertSame(0, $record->globalIdLocal);
        self::assertSame(0, $record->rainfallIntensity);
        self::assertSame(0.0, $record->maxTemp);
        self::assertSame('', $record->winDir);
    }

    public function testParsesUpdateDateAsUtc(): void
    {
        $updateAt = $this->forDay(['dataUpdate' => '2026-04-23T09:31:04'])['update_at'];

        self::assertSame('2026-04-23T09:31:04+00:00', $updateAt?->format(DATE_ATOM));
    }

    public function testMissingOrInvalidUpdateDateIsNull(): void
    {
        self::assertNull($this->forDay([])['update_at']);
        self::assertNull($this->forDay(['dataUpdate' => ''])['update_at']);
        self::assertNull($this->forDay(['dataUpdate' => 'not a date'])['update_at']);
    }

    public function testEmptyPayloadHasNoRecords(): void
    {
        self::assertSame([], $this->forDay([])['records']);
    }

    /**
     * @param array<string, mixed> $payload
     * @return array{records: list<\Tlab\IpmaApi\Dto\Forecast\DailyForecastByDayRecord>, update_at: ?\DateTimeImmutable}
     */
    private function forDay(array $payload): array
    {
        $connector = $this->createStub(ApiConnectorInterface::class);
        $connector->method('fetchData')->willReturn($payload);

        return (new OutlookRepository($connector))->forDay(ForecastDayEnum::TODAY);
    }
}
