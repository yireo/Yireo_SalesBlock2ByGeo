<?php declare(strict_types=1);

namespace Yireo\SalesBlock2ByGeo\Test\Integration\Adminhtml;

use Magento\Config\Model\ResourceModel\Config\Data\CollectionFactory;
use Magento\Framework\App\Config\MutableScopeConfigInterface;
use Magento\Framework\App\Filesystem\DirectoryList;
use Magento\Framework\App\Request\Http as HttpRequest;
use Magento\Framework\App\Response\Http as HttpResponse;
use Magento\Framework\Data\Form\FormKey;
use Magento\Framework\Filesystem;
use Magento\Framework\Filesystem\Directory\WriteInterface;
use Magento\Framework\Message\MessageInterface;
use Magento\Store\Model\ScopeInterface;
use Magento\TestFramework\TestCase\AbstractBackendController;
use Yireo\SalesBlock2ByGeo\Test\Stub\CountryDatabase;

/**
 * @magentoAppArea adminhtml
 * @magentoAppIsolation enabled
 * @magentoDbIsolation enabled
 */
class ConfigTest extends AbstractBackendController
{
    private const CONFIG_PATH = 'salesblock/settings/geoip_country_database';
    private const DATABASE = 'salesblock2bygeo-test/country.mmdb';

    protected function setUp(): void
    {
        parent::setUp();
        $this->resource = 'Yireo_SalesBlock2::config';
        $this->uri = 'backend/admin/system_config/edit/section/salesblock';
        $this->expectedNoAccessResponseCode = 302;
    }

    protected function tearDown(): void
    {
        $this->getVarDirectory()->delete(dirname(self::DATABASE));
        parent::tearDown();
    }

    public function testConfigPageShowsGeoIpFields(): void
    {
        $this->dispatch('backend/admin/system_config/edit/section/salesblock/');
        $body = $this->getResponseBody();

        $this->assertStringContainsString('salesblock_settings_geoip_country_database', $body);
        $this->assertStringContainsString('salesblock_settings_trusted_proxies', $body);
        $this->assertMatchesRegularExpression('/GeoIP v2 database:\s*No/', $body);
        $this->assertStringContainsString('<code>geoip_country_code_by_name</code>', $body);
        $this->assertStringContainsString('<code>geoip_continent_code_by_name</code>', $body);
    }

    public function testConfigPageShowsAvailableDatabase(): void
    {
        $this->getVarDirectory()->writeFile(self::DATABASE, CountryDatabase::create());
        $scopeConfig = $this->_objectManager->get(MutableScopeConfigInterface::class);
        $scopeConfig->setValue(self::CONFIG_PATH, self::DATABASE);
        $scopeConfig->setValue(self::CONFIG_PATH, self::DATABASE, ScopeInterface::SCOPE_STORE);

        $this->dispatch('backend/admin/system_config/edit/section/salesblock/');

        $this->assertMatchesRegularExpression('/GeoIP v2 database:\s*Yes/', $this->getResponseBody());
    }

    /**
     * @return array<string, array{string}>
     */
    public static function getInvalidDatabases(): array
    {
        return [
            'traversal' => ['../app/etc/env.mmdb'],
            'outside var' => ['/etc/passwd.mmdb'],
            'wrong extension' => ['salesblock2bygeo-test/country.txt'],
            'missing file' => ['salesblock2bygeo-test/missing.mmdb'],
        ];
    }

    /**
     * @dataProvider getInvalidDatabases
     */
    public function testSaveRejectsInvalidDatabase(string $database): void
    {
        $this->getVarDirectory()->writeFile('salesblock2bygeo-test/country.txt', CountryDatabase::create());

        $this->saveConfig($database);

        $errors = $this->getSessionMessages(MessageInterface::TYPE_ERROR);
        $this->assertCount(1, $errors);
        $this->assertStringStartsWith('Invalid GeoIP database: ', (string)reset($errors));
        $this->assertNull($this->getSavedValue());
    }

    public function testSaveAcceptsDatabaseInVarFolder(): void
    {
        $this->getVarDirectory()->writeFile(self::DATABASE, CountryDatabase::create());

        $this->saveConfig(' ' . self::DATABASE . "\n");

        $this->assertSessionMessages($this->isEmpty(), MessageInterface::TYPE_ERROR);
        $this->assertSame(self::DATABASE, $this->getSavedValue());
    }

    public function testSaveAcceptsEmptyDatabase(): void
    {
        $this->saveConfig('');

        $this->assertSessionMessages($this->isEmpty(), MessageInterface::TYPE_ERROR);
        $this->assertSame('', (string)$this->getSavedValue());
    }

    private function saveConfig(string $database): void
    {
        $request = $this->getRequest();
        $this->assertInstanceOf(HttpRequest::class, $request);
        $request->setMethod(HttpRequest::METHOD_POST);
        $request->setPostValue([
            'form_key' => $this->_objectManager->get(FormKey::class)->getFormKey(),
            'groups' => [
                'settings' => [
                    'fields' => [
                        'geoip_country_database' => ['value' => $database],
                    ],
                ],
            ],
        ]);
        $this->dispatch('backend/admin/system_config/save/section/salesblock/');
    }

    private function getResponseBody(): string
    {
        $response = $this->getResponse();
        $this->assertInstanceOf(HttpResponse::class, $response);

        return (string)$response->getBody();
    }

    private function getSavedValue(): ?string
    {
        $collection = $this->_objectManager->create(CollectionFactory::class)->create();
        $collection->addFieldToFilter('path', self::CONFIG_PATH);
        $collection->addFieldToFilter('scope', 'default');
        $item = $collection->getFirstItem();

        return $item->getId() ? (string)$item->getData('value') : null;
    }

    private function getVarDirectory(): WriteInterface
    {
        return $this->_objectManager->get(Filesystem::class)->getDirectoryWrite(DirectoryList::VAR_DIR);
    }
}
