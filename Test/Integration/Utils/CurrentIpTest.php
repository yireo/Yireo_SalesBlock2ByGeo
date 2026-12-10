<?php declare(strict_types=1);

namespace Yireo\SalesBlock2ByGeo\Test\Integration\Utils;

use Magento\Framework\App\Config\MutableScopeConfigInterface;
use Magento\Framework\App\Request\Http as HttpRequest;
use Magento\Framework\App\RequestInterface;
use Magento\Store\Model\ScopeInterface;
use Magento\TestFramework\Helper\Bootstrap;
use PHPUnit\Framework\TestCase;
use Yireo\SalesBlock2ByGeo\Utils\CurrentIp;

/**
 * @magentoAppArea frontend
 * @magentoAppIsolation enabled
 */
class CurrentIpTest extends TestCase
{
    private const PROXY_IP = '10.0.0.1';
    private const CLIENT_IP = '81.2.69.160';

    /**
     * @return array<string, array{string, string}>
     */
    public static function getTrustedProxies(): array
    {
        return [
            'no trusted proxies' => ['', self::PROXY_IP],
            'other trusted proxy' => ['10.0.0.2', self::PROXY_IP],
            'trusted proxy' => [self::PROXY_IP, self::CLIENT_IP],
            'trusted proxy in a list' => ["10.0.0.2\n" . self::PROXY_IP, self::CLIENT_IP],
        ];
    }

    /**
     * @dataProvider getTrustedProxies
     */
    public function testForwardedForHeaderFromConfiguredProxy(string $trustedProxies, string $expected): void
    {
        $objectManager = Bootstrap::getObjectManager();
        $scopeConfig = $objectManager->get(MutableScopeConfigInterface::class);
        $scopeConfig->setValue('salesblock/settings/trusted_proxies', $trustedProxies);
        $scopeConfig->setValue('salesblock/settings/trusted_proxies', $trustedProxies, ScopeInterface::SCOPE_STORE);

        /** @var HttpRequest $request */
        $request = $objectManager->get(RequestInterface::class);
        $server = $request->getServer();
        $server->set('REMOTE_ADDR', self::PROXY_IP);
        $server->set('HTTP_X_FORWARDED_FOR', '8.8.8.8, ' . self::CLIENT_IP);
        $request->setServer($server);

        $this->assertSame($expected, $objectManager->create(CurrentIp::class)->getValue());
    }
}
