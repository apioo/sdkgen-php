<?php

namespace Sdkgen\Client\Tests;

use GuzzleHttp\Client;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Middleware;
use GuzzleHttp\Psr7\Request;
use GuzzleHttp\Psr7\Response;
use PHPUnit\Framework\TestCase;
use Sdkgen\Client\Authenticator\OAuth2Authenticator;
use Sdkgen\Client\Credentials\Anonymous;
use Sdkgen\Client\Credentials\OAuth2;
use Sdkgen\Client\Exception\Authenticator\InvalidAccessTokenException;
use Sdkgen\Client\HttpClientFactory;
use Sdkgen\Client\Parser;
use Sdkgen\Client\TokenStore\MemoryTokenStore;

/**
 * The behaviour which is tested here is identical in all SDKgen client libraries
 *
 * @author Christoph Kappestein <christoph.kappestein@gmail.com>
 * @link   https://sdkgen.app
 */
class ParityTest extends TestCase
{
    public function testQuery(): void
    {
        $query = (new Parser('https://api.acme.com'))->query(['float' => 13.0, 'list' => ['a', 'b'], 'empty' => '', 'missing' => null]);

        $this->assertSame(['float' => '13', 'list' => 'a,b', 'empty' => ''], $query);
    }

    public function testRedirectUrlUsesConfiguredScopes(): void
    {
        $url = $this->newAuthenticator()->buildRedirectUrl('https://app.acme.com');

        parse_str((string) parse_url($url, PHP_URL_QUERY), $query);
        $this->assertEquals('1', $query['tenant']);
        $this->assertEquals('a b', $query['scope']);
        $this->assertEquals(1, substr_count($url, '?'));
    }

    public function testTokenWithoutLifetimeIsReused(): void
    {
        $authenticator = $this->newAuthenticator(new Response(200, [], '{"access_token": "first"}'));

        $this->assertBearer('first', $authenticator);
        $this->assertBearer('first', $authenticator);
    }

    public function testTokenWhichExpiresSoonIsReplaced(): void
    {
        $authenticator = $this->newAuthenticator(
            new Response(200, [], '{"access_token": "first", "expires_in": 60}'),
            new Response(200, [], '{"access_token": "second", "expires_in": 3600}'),
        );

        $this->assertBearer('first', $authenticator);
        $this->assertBearer('second', $authenticator);
    }

    public function testTokenError(): void
    {
        $this->expectException(InvalidAccessTokenException::class);

        $this->newAuthenticator(new Response(500, [], '<html>'))->fetchAccessTokenByClientCredentials();
    }

    public function testAcceptHeader(): void
    {
        $history = [];
        $stack = HandlerStack::create(new MockHandler([new Response(), new Response()]));
        $client = (new HttpClientFactory(\Sdkgen\Client\AuthenticatorFactory::factory(new Anonymous())))->factory();
        $handler = $client->getConfig('handler');
        $handler->setHandler(new MockHandler([new Response(), new Response()]));
        $handler->push(Middleware::history($history));

        $client->send(new Request('GET', 'https://api.acme.com', ['Accept' => 'text/plain']));
        $client->send(new Request('GET', 'https://api.acme.com'));

        $this->assertSame('text/plain', $history[0]['request']->getHeaderLine('Accept'));
        $this->assertSame('application/json', $history[1]['request']->getHeaderLine('Accept'));
    }

    private function newAuthenticator(Response ...$responses): OAuth2Authenticator
    {
        $credentials = new OAuth2('id', 'secret', 'https://api.acme.com/token', 'https://api.acme.com/auth?tenant=1', new MemoryTokenStore(), ['a', 'b']);
        $httpClient = new Client(['handler' => HandlerStack::create(new MockHandler($responses))]);

        return new class($credentials, $httpClient) extends OAuth2Authenticator {
            public function __construct(OAuth2 $credentials, private readonly Client $mock)
            {
                parent::__construct($credentials);
            }

            protected function newHttpClient(\Sdkgen\Client\CredentialsInterface $credentials): Client
            {
                return $this->mock;
            }
        };
    }

    private function assertBearer(string $token, OAuth2Authenticator $authenticator): void
    {
        $request = $authenticator(new Request('GET', 'https://api.acme.com'));

        $this->assertEquals('Bearer ' . $token, $request->getHeaderLine('Authorization'));
    }
}
