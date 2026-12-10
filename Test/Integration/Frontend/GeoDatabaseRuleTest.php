<?php declare(strict_types=1);

namespace Yireo\SalesBlock2ByGeo\Test\Integration\Frontend;

use Magento\Framework\App\Config\MutableScopeConfigInterface;
use Magento\Framework\App\Filesystem\DirectoryList;
use Magento\Framework\Exception\NotFoundException;
use Magento\Framework\Filesystem;
use Magento\TestFramework\Helper\Bootstrap;
use Magento\Store\Model\ScopeInterface;
use Magento\TestFramework\ObjectManager;
use PHPUnit\Framework\TestCase;
use Yireo\SalesBlock2\Api\RuleRepositoryInterface;
use Yireo\SalesBlock2\Helper\Rule;
use Yireo\SalesBlock2\RuleMatch\RuleMatch;
use Yireo\SalesBlock2\Test\Integration\RuleProvider;
use Yireo\SalesBlock2ByGeo\Test\Stub\CountryDatabase;
use Yireo\SalesBlock2ByGeo\Utils\CurrentIp;
use Yireo\SalesBlock2ByGeo\Utils\GeoLookup;

/**
 * Match rules with a real GeoIP v2 database and real directory data
 *
 * @magentoAppArea frontend
 * @magentoAppIsolation enabled
 * @magentoDbIsolation enabled
 */
class GeoDatabaseRuleTest extends TestCase
{
    private const DATABASE = 'salesblock2bygeo-test/country.mmdb';

    private ObjectManager $objectManager;

    protected function setUp(): void
    {
        $objectManager = Bootstrap::getObjectManager();
        $this->assertInstanceOf(ObjectManager::class, $objectManager);
        $this->objectManager = $objectManager;

        $this->getVarDirectory()->writeFile(self::DATABASE, CountryDatabase::create('gb', 'eu'));

        $scopeConfig = $this->objectManager->get(MutableScopeConfigInterface::class);
        $scopeConfig->setValue('salesblock/settings/enabled', 1);
        $scopeConfig->setValue('salesblock/settings/enabled', 1, ScopeInterface::SCOPE_STORE);
        $scopeConfig->setValue('salesblock/settings/geoip_country_database', self::DATABASE);
        $scopeConfig->setValue(
            'salesblock/settings/geoip_country_database',
            self::DATABASE,
            ScopeInterface::SCOPE_STORE
        );
    }

    protected function tearDown(): void
    {
        $this->objectManager->get(GeoLookup::class)->_resetState();
        $this->getVarDirectory()->delete(dirname(self::DATABASE));
    }

    /**
     * @return array<string, array{string, string, bool}>
     */
    public static function getRuleData(): array
    {
        return [
            'country' => [CountryDatabase::KNOWN_IP, 'GB', true],
            'iso3 country' => [CountryDatabase::KNOWN_IP, 'GBR', true],
            'continent' => [CountryDatabase::KNOWN_IP, 'continent:EU', true],
            'list with country' => [CountryDatabase::KNOWN_IP, "US\nGBR", true],
            'other country' => [CountryDatabase::KNOWN_IP, 'NL', false],
            'other iso3 country' => [CountryDatabase::KNOWN_IP, 'NLD', false],
            'other continent' => [CountryDatabase::KNOWN_IP, 'continent:NA', false],
            'address missing in database' => [CountryDatabase::UNKNOWN_IP, 'GB', false],
            'address missing in database continent' => [CountryDatabase::UNKNOWN_IP, 'continent:EU', false],
        ];
    }

    /**
     * @dataProvider getRuleData
     */
    public function testFindMatch(string $ip, string $pattern, bool $expectMatch): void
    {
        $this->assertTrue($this->objectManager->get(GeoLookup::class)->isDatabaseAvailable());
        $this->objectManager->get(CurrentIp::class)->setIp($ip);
        $rule = $this->objectManager->get(RuleProvider::class)->createRule('geo', $pattern, true);
        $rule->setFrontendLabel('Blocked %ip% from %country%');
        $this->objectManager->get(RuleRepositoryInterface::class)->save($rule);

        try {
            $match = $this->objectManager->get(Rule::class)->findMatch();
        } catch (NotFoundException) {
            $match = null;
        }

        if (!$expectMatch) {
            $this->assertNull($match);
            return;
        }

        $this->assertInstanceOf(RuleMatch::class, $match);
        $this->assertSame('Blocked ' . $ip . ' from GB', $match->getMessage());
    }

    public function testDisabledSalesBlockDoesNotMatch(): void
    {
        $scopeConfig = $this->objectManager->get(MutableScopeConfigInterface::class);
        $scopeConfig->setValue('salesblock/settings/enabled', 0);
        $scopeConfig->setValue('salesblock/settings/enabled', 0, ScopeInterface::SCOPE_STORE);
        $this->objectManager->get(CurrentIp::class)->setIp(CountryDatabase::KNOWN_IP);
        $this->objectManager->get(RuleProvider::class)->createRule('geo', 'GB', true);

        $this->expectException(NotFoundException::class);
        $this->objectManager->get(Rule::class)->findMatch();
    }

    public function testDisabledRuleDoesNotMatch(): void
    {
        $this->objectManager->get(CurrentIp::class)->setIp(CountryDatabase::KNOWN_IP);
        $this->objectManager->get(RuleProvider::class)->createRule('geo', 'GB', false);

        $this->expectException(NotFoundException::class);
        $this->objectManager->get(Rule::class)->findMatch();
    }

    private function getVarDirectory(): Filesystem\Directory\WriteInterface
    {
        return $this->objectManager->get(Filesystem::class)->getDirectoryWrite(DirectoryList::VAR_DIR);
    }
}
