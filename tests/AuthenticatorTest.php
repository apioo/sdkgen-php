<?php

namespace Sdkgen\Client\Tests;

use GuzzleHttp\Client;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Psr7\Request;
use GuzzleHttp\Psr7\Response;
use PHPUnit\Framework\TestCase;
use Sdkgen\Client\Authenticator\ApiKeyAuthenticator;
use Sdkgen\Client\Authenticator\OAuth2Authenticator;
use Sdkgen\Client\Credentials\ApiKey;
use Sdkgen\Client\Credentials\OAuth2;
use Sdkgen\Client\CredentialsInterface;
use Sdkgen\Client\Parser;
use Sdkgen\Client\TokenStore\MemoryTokenStore;

/**
 * AuthenticatorTest
 *
 * @author Christoph Kappestein <christoph.kappestein@gmail.com>
 * @link   https://sdkgen.app
 */
class AuthenticatorTest extends TestCase
{
    public function testPathAndArrayValues(): void
    {
        $parser = new Parser('https://api.acme.com');

        $this->assertEquals('https://api.acme.com/foo/a%2Fb%20c%3Fd%23e', $parser->url('/foo/:bar', ['bar' => 'a/b c?d#e']));
        $this->assertEquals(['ids' => '1,2'], $parser->query(['ids' => [1, 2]]));
    }

    public function testApiKeyInQuery(): void
    {
        $authenticator = new ApiKeyAuthenticator(new ApiKey('secret', 'key', 'query'));
        $request = $authenticator(new Request('GET', 'https://api.acme.com/foo?page=1'));

        $this->assertEquals('https://api.acme.com/foo?page=1&key=secret', (string) $request->getUri());
        $this->assertFalse($request->hasHeader('key'));
    }

    public function testRedirectUrl(): void
    {
        $url = $this->newAuthenticator(new MockHandler())->buildRedirectUrl('https://app.acme.com');

        parse_str((string) parse_url($url, PHP_URL_QUERY), $query);
        $this->assertEquals('foo bar', $query['scope']);
    }

    public function testAccessTokenIsRefreshedOnceItExpires(): void
    {
        $handler = new MockHandler([
            new Response(200, [], '{"access_token": "first", "token_type": "bearer", "refresh_token": "refresh", "expires_in": 60}'),
            new Response(200, [], '{"access_token": "second", "token_type": "bearer", "expires_in": 3600}'),
        ]);
        $store = new MemoryTokenStore();
        $authenticator = $this->newAuthenticator($handler, $store);

        // the first token expires within the threshold so the next request refreshes it
        $this->assertEquals('Bearer first', $this->getAuthorization($authenticator));
        $this->assertEquals('Bearer second', $this->getAuthorization($authenticator));
        $this->assertEquals('Bearer second', $this->getAuthorization($authenticator));

        $this->assertEquals(0, $handler->count());
        $this->assertEquals('refresh', $store->get()?->getRefreshToken());
        $this->assertGreaterThan(time(), $store->get()?->getExpiresIn());
    }

    public function testAccessTokenWithoutExpiration(): void
    {
        $handler = new MockHandler([
            new Response(200, [], '{"access_token": "foo", "token_type": "bearer"}'),
        ]);
        $authenticator = $this->newAuthenticator($handler);

        $this->assertEquals('Bearer foo', $this->getAuthorization($authenticator));
        $this->assertEquals('Bearer foo', $this->getAuthorization($authenticator));
    }

    private function getAuthorization(OAuth2Authenticator $authenticator): string
    {
        return $authenticator(new Request('GET', 'https://api.acme.com'))->getHeaderLine('Authorization');
    }

    private function newAuthenticator(MockHandler $handler, ?MemoryTokenStore $store = null): OAuth2Authenticator
    {
        $credentials = new OAuth2('id', 'secret', 'https://api.acme.com/token', 'https://api.acme.com/auth', $store, ['foo', 'bar']);

        return new class($credentials, $handler) extends OAuth2Authenticator {
            public function __construct(OAuth2 $credentials, private MockHandler $handler)
            {
                parent::__construct($credentials);
            }

            protected function newHttpClient(CredentialsInterface $credentials): Client
            {
                return new Client(['handler' => HandlerStack::create($this->handler)]);
            }
        };
    }
}
