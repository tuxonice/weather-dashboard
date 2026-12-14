<?php

declare(strict_types=1);

namespace App\Tests\Service;

use App\Service\Observation\Biology\BivalveRepository;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Tlab\IpmaApi\Dto\Biology\MolluscFeature;

final class BivalveRepositoryTest extends TestCase
{
    private const MUSSEL = ['specie_c' => 'Mexilhão', 'specie_s' => 'Mytilus spp.', 'classification' => 'A'];
    private const CLAM = ['specie_c' => 'Amêijoa-boa', 'specie_s' => 'Ruditapes decussatus', 'classification' => 'B'];

    public function testSplitsSpeciesIntoOpenAndClosedLists(): void
    {
        $result = $this->interdictions(['interdictions' => ['open' => [self::MUSSEL], 'close' => [self::CLAM]]]);

        self::assertSame(['open' => [self::MUSSEL], 'close' => [self::CLAM]], $result);
    }

    public function testReindexesKeyedSpeciesLists(): void
    {
        $result = $this->interdictions(['interdictions' => ['open' => [4 => self::MUSSEL, 9 => self::CLAM]]]);

        self::assertSame([self::MUSSEL, self::CLAM], $result['open']);
    }

    /**
     * @return iterable<string, array{mixed}>
     */
    public static function propertiesWithoutSpecies(): iterable
    {
        yield 'no properties' => [null];
        yield 'properties not an array' => ['text'];
        yield 'no interdictions' => [[]];
        yield 'interdictions not an array' => [['interdictions' => 'text']];
        yield 'lists not arrays' => [['interdictions' => ['open' => 'text', 'close' => 3]]];
    }

    #[DataProvider('propertiesWithoutSpecies')]
    public function testMissingOrMalformedStructureGivesEmptyLists(mixed $properties): void
    {
        self::assertSame(['open' => [], 'close' => []], $this->interdictions($properties));
    }

    public function testSkipsEntriesThatAreNotArrays(): void
    {
        $result = $this->interdictions(['interdictions' => ['open' => ['text', null, self::MUSSEL]]]);

        self::assertSame([self::MUSSEL], $result['open']);
    }

    public function testCastsScalarFieldsAndDropsTheRest(): void
    {
        $entry = ['specie_c' => 7, 'specie_s' => ['unexpected'], 'classification' => null];
        $result = $this->interdictions(['interdictions' => ['close' => [$entry]]]);

        self::assertSame([['specie_c' => '7']], $result['close']);
    }

    /**
     * @return array{open: list<array<string,string>>, close: list<array<string,string>>}
     */
    private function interdictions(mixed $properties): array
    {
        $feature = new MolluscFeature(
            type: 'Feature',
            id: '1',
            name: 'Zone',
            code: 'L1',
            zoneType: 'Litoral',
            regionName: 'Norte',
            status: 'A',
            latitude: 41.0,
            longitude: -8.8,
            raw: ['properties' => $properties],
        );

        return BivalveRepository::interdictions($feature);
    }
}
