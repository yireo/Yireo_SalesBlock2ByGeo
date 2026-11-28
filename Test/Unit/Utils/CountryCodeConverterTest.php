<?php declare(strict_types=1);

namespace Yireo\SalesBlock2ByGeo\Test\Unit\Utils;

use Magento\Directory\Model\Country;
use Magento\Directory\Model\CountryFactory;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Yireo\SalesBlock2ByGeo\Utils\CountryCodeConverter;

class CountryCodeConverterTest extends TestCase
{
    /**
     * @var string[]
     */
    private array $loadedCodes = [];

    protected function setUp(): void
    {
        $this->loadedCodes = [];
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function getCodes(): array
    {
        return [
            'known code' => ['NLD', 'NL'],
            'lowercase code' => ['deu', 'DE'],
            'unknown code' => ['XYZ', ''],
        ];
    }

    #[DataProvider('getCodes')]
    public function testToIso2(string $iso3Code, string $expected): void
    {
        $this->assertSame($expected, $this->getConverter()->toIso2($iso3Code));
    }

    /**
     * @return array<string, array{string}>
     */
    public static function getInvalidCodes(): array
    {
        return [
            'empty' => [''],
            'two letters' => ['NL'],
            'four letters' => ['NLDE'],
            'digits' => ['N1D'],
            'whitespace' => [' NLD'],
        ];
    }

    #[DataProvider('getInvalidCodes')]
    public function testInvalidCodeIsNotLoaded(string $iso3Code): void
    {
        $this->assertSame('', $this->getConverter()->toIso2($iso3Code));
        $this->assertCount(0, $this->loadedCodes);
    }

    public function testCodesAreCachedUntilReset(): void
    {
        $converter = $this->getConverter();
        $this->assertSame('NL', $converter->toIso2('NLD'));
        $this->assertSame('NL', $converter->toIso2('nld'));
        $this->assertSame('', $converter->toIso2('XYZ'));
        $converter->toIso2('xyz');
        $this->assertSame(['NLD', 'XYZ'], $this->loadedCodes);

        $converter->_resetState();
        $converter->toIso2('NLD');
        $this->assertSame(['NLD', 'XYZ', 'NLD'], $this->loadedCodes);
    }

    public function testLoadingFailureIsUnknown(): void
    {
        $country = $this->createMock(Country::class);
        $country->method('loadByCode')->willThrowException(new RuntimeException('Database is down'));

        $countryFactory = $this->createMock(CountryFactory::class);
        $countryFactory->method('create')->willReturn($country);

        $this->assertSame('', (new CountryCodeConverter($countryFactory))->toIso2('NLD'));
    }

    private function getConverter(): CountryCodeConverter
    {
        $countryFactory = $this->createMock(CountryFactory::class);
        $countryFactory->method('create')->willReturnCallback(function () {
            $iso2Code = '';
            $country = $this->createMock(Country::class);
            $country->method('loadByCode')->willReturnCallback(
                function (string $code) use ($country, &$iso2Code) {
                    $this->loadedCodes[] = $code;
                    $iso2Code = ['NLD' => 'nl', 'DEU' => 'DE'][$code] ?? null;
                    return $country;
                }
            );
            $country->method('getData')->willReturnCallback(
                function (string $key) use (&$iso2Code) {
                    return $key === 'iso2_code' ? $iso2Code : null;
                }
            );

            return $country;
        });

        return new CountryCodeConverter($countryFactory);
    }
}
