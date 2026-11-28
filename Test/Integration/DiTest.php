<?php declare(strict_types=1);

namespace Yireo\SalesBlock2ByGeo\Test\Integration;

use Magento\Framework\Module\ModuleListInterface;
use Magento\Framework\ObjectManager\ResetAfterRequestInterface;
use Magento\TestFramework\Helper\Bootstrap;
use PHPUnit\Framework\TestCase;
use Yireo\SalesBlock2\Matcher\MatcherList;
use Yireo\SalesBlock2ByGeo\Matcher\Matcher;
use Yireo\SalesBlock2ByGeo\Utils\CountryCodeConverter;
use Yireo\SalesBlock2ByGeo\Utils\CurrentIp;
use Yireo\SalesBlock2ByGeo\Utils\GeoLookup;

class DiTest extends TestCase
{
    public function testModuleIsEnabled(): void
    {
        $moduleList = Bootstrap::getObjectManager()->get(ModuleListInterface::class);
        $this->assertTrue($moduleList->has('Yireo_SalesBlock2ByGeo'));
    }

    public function testGeoMatcherIsRegistered(): void
    {
        $matcherList = Bootstrap::getObjectManager()->create(MatcherList::class);
        $this->assertInstanceOf(Matcher::class, $matcherList->getMatcherByCode('geo'));
    }

    /**
     * Stateful classes must be reset between requests in application servers
     */
    public function testStatefulClassesAreResettable(): void
    {
        $objectManager = Bootstrap::getObjectManager();
        foreach ([CurrentIp::class, GeoLookup::class, CountryCodeConverter::class] as $className) {
            $this->assertInstanceOf(ResetAfterRequestInterface::class, $objectManager->create($className));
        }
    }
}
