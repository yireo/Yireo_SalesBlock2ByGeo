<?php declare(strict_types=1);

namespace Yireo\SalesBlock2ByGeo\Test\Unit\Matcher;

use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Yireo\SalesBlock2\Api\Data\RuleInterface;
use Yireo\SalesBlock2\Exception\NoMatchException;
use Yireo\SalesBlock2\Helper\Data;
use Yireo\SalesBlock2\Logger\Debugger;
use Yireo\SalesBlock2ByGeo\Matcher\Matcher;
use Yireo\SalesBlock2ByGeo\Utils\CurrentIp;
use Yireo\SalesBlock2ByGeo\Utils\GeoLookup;
use Yireo\SalesBlock2ByGeo\Utils\GeoMatcher;

class MatcherTest extends TestCase
{
    private const IP = '81.2.69.160';

    /**
     * @var Debugger&MockObject
     */
    private Debugger $debugger;

    /**
     * @var string[]
     */
    private array $checkedPatterns = [];

    protected function setUp(): void
    {
        $this->debugger = $this->createMock(Debugger::class);
        $this->checkedPatterns = [];
    }

    public function testMetadata(): void
    {
        $matcher = $this->getMatcher([]);
        $this->assertSame('geo', $matcher->getCode());
        $this->assertNotEmpty($matcher->getName());
        $this->assertNotEmpty($matcher->getDescription());
    }

    public function testMatchReturnsGenericMessageWithVariables(): void
    {
        $this->debugger->expects($this->once())->method('debug')
            ->with($this->stringContains('IP ' . self::IP . ' (country "GB") matched geo pattern GB'));

        $match = $this->getMatcher(['US', 'GB', 'NL'])->match('US, GB, NL');
        $this->assertSame(['US', 'GB'], $this->checkedPatterns);

        $match->setRule($this->getRule(''));
        $this->assertSame('Sales are not available in your region', $match->getMessage());
        $this->assertStringNotContainsString('GB', $match->getMessage());

        $match->setRule($this->getRule('Blocked: %ip% in %country%'));
        $this->assertSame('Blocked: ' . self::IP . ' in GB', $match->getMessage());
    }

    public function testNoMatchThrowsException(): void
    {
        $this->debugger->expects($this->never())->method('debug');

        try {
            $this->getMatcher(['US', 'NL'])->match('US, NL');
            $this->fail('Expected a NoMatchException');
        } catch (NoMatchException) {
            $this->assertSame(['US', 'NL'], $this->checkedPatterns);
        }
    }

    public function testEmptyPatternListThrowsException(): void
    {
        $this->expectException(NoMatchException::class);
        $this->getMatcher([])->match('');
    }

    /**
     * @param string[] $patterns
     */
    private function getMatcher(array $patterns): Matcher
    {
        $currentIp = $this->createMock(CurrentIp::class);
        $currentIp->method('getValue')->willReturn(self::IP);

        $geoMatcher = $this->createMock(GeoMatcher::class);
        $geoMatcher->method('match')->willReturnCallback(function (string $ip, string $pattern) {
            $this->checkedPatterns[] = $pattern;
            return $ip === self::IP && $pattern === 'GB';
        });

        $geoLookup = $this->createMock(GeoLookup::class);
        $geoLookup->method('lookup')->willReturn(['country' => 'GB', 'continent' => 'EU']);

        $helper = $this->createMock(Data::class);
        $helper->method('stringToArray')->willReturn($patterns);

        return new Matcher($currentIp, $geoMatcher, $geoLookup, $helper, $this->debugger);
    }

    private function getRule(string $frontendLabel): RuleInterface
    {
        $rule = $this->createMock(RuleInterface::class);
        $rule->method('getFrontendLabel')->willReturn($frontendLabel);

        return $rule;
    }
}
