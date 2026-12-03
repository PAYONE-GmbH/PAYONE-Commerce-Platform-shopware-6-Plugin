<?php

declare(strict_types=1);

namespace PayoneCommercePlatform\Shopware6\Tests\Unit;

use GuzzleHttp\Client;
use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Psr7\Request;
use GuzzleHttp\Psr7\Response;
use Monolog\Handler\TestHandler;
use Monolog\Logger;
use PayoneCommercePlatform\Shopware6\Core\Payone\Adapter\Sdk\SdkApiClientFactory;
use PayoneCommercePlatform\Shopware6\Core\Payone\Dto\Common\ApiCredentialsDto;
use PayoneCommercePlatform\Shopware6\Core\Payone\Enum\Environment;
use PayoneCommercePlatform\Shopware6\Integration\Logging\ApiAudit;
use PayoneCommercePlatform\Shopware6\Integration\Logging\HttpExchangeRecorder;
use PayoneCommercePlatform\Shopware6\Integration\Security\SensitiveDataSanitizer;
use PHPUnit\Framework\TestCase;

final class ApiAuditTest extends TestCase
{
    private TestHandler $logs;

    private HttpExchangeRecorder $recorder;

    private ApiAudit $audit;

    protected function setUp(): void
    {
        $this->logs     = new TestHandler();
        $this->recorder = new HttpExchangeRecorder();
        $this->audit    = new ApiAudit(new Logger('pcp', [ $this->logs ]), new SensitiveDataSanitizer(), $this->recorder);
    }

    public function testSuccessfulCallLogsTheRawResponse(): void
    {
        $client = $this->client(
            new Response(
                201,
                [ 'Content-Type' => 'application/json' ],
                '{"checkoutId":"c-1","status":"OPEN","creationDateTime":"2026-10-14T09:00:00Z","iban":"DE89370400440532013000"}',
            ),
        );

        $body = $this->audit->call(
            'checkout.get',
            new \stdClass(),
            static fn (): string => (string) $client->send(
                new Request('POST', 'https://api.example/v1/m-1/checkouts', [], '{"amount":1000}'),
            )->getBody(),
        );

        // The SDK reads the body after the middleware, so it must still be complete.
        self::assertStringContainsString('"checkoutId":"c-1"', $body);
        $http = $this->context(0)['http'];
        self::assertCount(1, $http);
        self::assertSame('POST', $http[0]['method']);
        self::assertSame('https://api.example/v1/m-1/checkouts', $http[0]['uri']);
        self::assertSame(201, $http[0]['status_code']);
        self::assertSame([ 'amount' => 1000 ], $http[0]['request']);
        self::assertSame('c-1', $http[0]['response']['checkoutId']);
        self::assertSame('2026-10-14T09:00:00Z', $http[0]['response']['creationDateTime']);
        self::assertSame('[redacted]', $http[0]['response']['iban']);
    }

    public function testFailedCallLogsTheErrorResponseBody(): void
    {
        $client = $this->client(
            new Response(
                400,
                [ 'Content-Type' => 'application/json' ],
                '{"errorId":"e-1","errors":[{"errorCode":"0042","message":"Invalid amount"}]}',
            ),
        );

        try {
            $this->audit->call(
                'aftersales.refund',
                new \stdClass(),
                static function () use ($client): never {
                    $client->send(new Request('POST', 'https://api.example/v1/refund'), [ 'http_errors' => false ]);

                    throw new \RuntimeException('PAYONE rejected the refund.');
                },
            );
            self::fail('The audit must rethrow the failure.');
        } catch (\RuntimeException) {
        }

        $context = $this->context(0);
        self::assertSame('PAYONE API request failed.', $this->logs->getRecords()[0]->message);
        self::assertSame(400, $context['http'][0]['status_code']);
        self::assertSame('e-1', $context['http'][0]['response']['errorId']);
        self::assertSame('0042', $context['http'][0]['response']['errors'][0]['errorCode']);
    }

    public function testTransportErrorsAreRecorded(): void
    {
        $request = new Request('GET', 'https://api.example/v1/checkouts/c-1');
        $client  = $this->client(new ConnectException('Connection timed out', $request));

        try {
            $this->audit->call('checkout.get', new \stdClass(), static fn () => $client->send($request));
            self::fail('The audit must rethrow the failure.');
        } catch (ConnectException) {
        }

        $exchange = $this->context(0)['http'][0];
        self::assertNull($exchange['status_code']);
        self::assertSame('Connection timed out', $exchange['error']);
    }

    public function testNonJsonBodiesAreNotLoggedVerbatim(): void
    {
        $client = $this->client(new Response(502, [], '<html>Max Mustermann</html>'));

        $this->audit->call(
            'checkout.get',
            new \stdClass(),
            static fn () => $client->send(new Request('GET', 'https://api.example/v1/c'), [ 'http_errors' => false ]),
        );

        $response = $this->context(0)['http'][0]['response'];
        self::assertIsString($response);
        self::assertStringNotContainsString('Mustermann', $response);
    }

    public function testCallsWithoutHttpTrafficStillLogTheDtos(): void
    {
        $this->audit->call('checkout.get', (object) [ 'checkoutId' => 'c-1' ], static fn () => (object) [ 'status' => 'OPEN' ]);

        $context = $this->context(0);
        self::assertArrayNotHasKey('http', $context);
        self::assertSame([ 'checkoutId' => 'c-1' ], $context['request']);
        self::assertSame([ 'status' => 'OPEN' ], $context['response']);
    }

    public function testRequestsOutsideAnAuditAreNotCollected(): void
    {
        $client = $this->client(new Response(200, [], '{}'), new Response(200, [], '{"second":true}'));
        $client->send(new Request('GET', 'https://api.example/v1/first'));

        $this->audit->call('checkout.get', new \stdClass(), static fn () => $client->send(new Request('GET', 'https://api.example/v1/second')));

        $http = $this->context(0)['http'];
        self::assertCount(1, $http);
        self::assertSame('https://api.example/v1/second', $http[0]['uri']);
    }

    public function testSdkClientsRecordTheirHttpTraffic(): void
    {
        $factory = new SdkApiClientFactory($this->recorder);
        $client  = $factory->checkout(new ApiCredentialsDto('key', 'secret', Environment::Test));
        $handler = $client->getConfig()->getHttpClient()?->getConfig('handler');

        self::assertInstanceOf(HandlerStack::class, $handler);
        self::assertStringContainsString(HttpExchangeRecorder::MIDDLEWARE, (string) $handler);
    }

    public function testDatesAreLoggedAsIsoStrings(): void
    {
        $value = (new SensitiveDataSanitizer())->sanitize(
            [ 'expiresAt' => new \DateTimeImmutable('2026-10-14T09:00:00+00:00') ],
        );

        self::assertSame([ 'expiresAt' => '2026-10-14T09:00:00+00:00' ], $value);
    }

    public function testDeeplyNestedResponsesSurviveTheDatabaseSanitizing(): void
    {
        $deep   = [ 'a' => [ 'b' => [ 'c' => [ 'd' => [ 'e' => [ 'f' => [ 'g' => [ 'h' => 'value' ] ] ] ] ] ] ] ];
        $client = $this->client(new Response(200, [], json_encode($deep, JSON_THROW_ON_ERROR)));

        $this->audit->call('checkout.get', new \stdClass(), static fn () => $client->send(new Request('GET', 'https://api.example/v1/c')));

        // DatabaseHandler sanitizes the whole context once more.
        $context = (new SensitiveDataSanitizer())->sanitizeArray($this->context(0));
        self::assertSame('value', $context['http'][0]['response']['a']['b']['c']['d']['e']['f']['g']['h']);
    }

    private function client(Response|\Throwable ...$queue): Client
    {
        $stack = HandlerStack::create(new MockHandler($queue));
        $stack->push($this->recorder->middleware(), HttpExchangeRecorder::MIDDLEWARE);

        return new Client([ 'handler' => $stack ]);
    }

    /** @return array<string, mixed> */
    private function context(int $index): array
    {
        return $this->logs->getRecords()[$index]->context;
    }
}
