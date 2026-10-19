<?php declare(strict_types=1);

namespace GuestPrivateTest;

use Omeka\Test\AbstractHttpControllerTestCase;

/**
 * Setting "guestprivate_restrict_api": anonymous requests to the public api
 * and/or the local api get an error 401.
 *
 * @group restrictapi
 */
class RestrictApiTest extends AbstractHttpControllerTestCase
{
    protected ?string $previousSetting = null;

    public function setUp(): void
    {
        parent::setUp();
        $this->previousSetting = $this->getApplicationServiceLocator()
            ->get('Omeka\Settings')->get('guestprivate_restrict_api');
    }

    public function tearDown(): void
    {
        $this->getApplicationServiceLocator()->get('Omeka\Settings')
            ->set('guestprivate_restrict_api', $this->previousSetting);
        parent::tearDown();
    }

    public function restrictionProvider(): array
    {
        return [
            'none, api' => ['', '/api/items', 200],
            'none, api-local' => ['', '/api-local/items', 200],
            'api, api' => ['api', '/api/items', 401],
            'api, api-local' => ['api', '/api-local/items', 200],
            'api_local, api' => ['api_local', '/api/items', 200],
            'api_local, api-local' => ['api_local', '/api-local/items', 401],
            'all, api' => ['all', '/api/items', 401],
            'all, api-local' => ['all', '/api-local/items', 401],
        ];
    }

    /**
     * @dataProvider restrictionProvider
     */
    public function testAnonymousRequest(string $restriction, string $url, int $expectedStatus): void
    {
        $this->setRestriction($restriction);
        $this->dispatch($url);
        $this->assertResponseStatusCode($expectedStatus);
        if ($expectedStatus === 401) {
            $content = json_decode($this->getResponse()->getContent(), true);
            $this->assertSame(401, $content['statusCode'] ?? null);
        }
    }

    public function testLoggedUserIsNotRestricted(): void
    {
        $this->setRestriction('all');
        $this->loginAdmin();
        $this->dispatch('/api-local/items');
        $this->assertResponseStatusCode(200);
    }

    protected function setRestriction(string $restriction): void
    {
        $this->getApplicationServiceLocator()->get('Omeka\Settings')
            ->set('guestprivate_restrict_api', $restriction);
    }

    protected function loginAdmin(): void
    {
        $auth = $this->getApplicationServiceLocator()->get('Omeka\AuthenticationService');
        $adapter = $auth->getAdapter();
        $adapter->setIdentity('admin@example.com');
        $adapter->setCredential('root');
        $auth->authenticate();
    }
}
