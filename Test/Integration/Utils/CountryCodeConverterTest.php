<?php declare(strict_types=1);

namespace Yireo\SalesBlock2ByGeo\Test\Integration\Utils;

use Magento\TestFramework\Helper\Bootstrap;
use PHPUnit\Framework\TestCase;
use Yireo\SalesBlock2ByGeo\Utils\CountryCodeConverter;

class CountryCodeConverterTest extends TestCase
{
    /**
     * @return array<string, array{string, string}>
     */
    public static function getCodes(): array
    {
        return [
            'Netherlands' => ['NLD', 'NL'],
            'Germany lowercase' => ['deu', 'DE'],
            'United States' => ['USA', 'US'],
            'United Kingdom' => ['GBR', 'GB'],
            'unknown' => ['XYZ', ''],
            'two letter code is not converted' => ['NL', ''],
        ];
    }

    /**
     * @dataProvider getCodes
     */
    public function testToIso2WithDirectoryData(string $iso3Code, string $expected): void
    {
        $converter = Bootstrap::getObjectManager()->create(CountryCodeConverter::class);
        $this->assertSame($expected, $converter->toIso2($iso3Code));
    }
}
