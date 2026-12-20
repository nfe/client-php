<?php

declare(strict_types=1);

use Nfe\Client;
use Nfe\Config;
use Nfe\Environment;
use Nfe\Exception\InvalidRequestException;
use Nfe\Http\Request;
use Nfe\Http\RequestOptions;
use Nfe\Http\Response;
use Nfe\Http\RetryPolicy;
use Nfe\Resource\ServiceInvoicesResource;
use Nfe\Tests\Support\MockTransport;

it('builds a client from just an apiKey', function (): void {
    $client = new Client(apiKey: 'k');
    expect($client->config->apiKey)->toBe('k');
    expect($client->config->environment)->toBe(Environment::Production);
});

it('throws when neither apiKey nor config are provided', function (): void {
    expect(fn() => new Client())->toThrow(InvalidRequestException::class);
});

it('accepts a full Config object', function (): void {
    $config = new Config(apiKey: 'k', timeout: 120);
    $client = new Client(config: $config);
    expect($client->config)->toBe($config);
    expect($client->config->timeout)->toBe(120);
});

it('exposes all 17 resource properties typed correctly', function (): void {
    $client = new Client(apiKey: 'k');

    expect($client->serviceInvoices)->toBeInstanceOf(ServiceInvoicesResource::class);
    expect($client->productInvoices)->toBeInstanceOf(Nfe\Resource\ProductInvoicesResource::class);
    expect($client->consumerInvoices)->toBeInstanceOf(Nfe\Resource\ConsumerInvoicesResource::class);
    expect($client->transportationInvoices)->toBeInstanceOf(Nfe\Resource\TransportationInvoicesResource::class);
    expect($client->inboundProductInvoices)->toBeInstanceOf(Nfe\Resource\InboundProductInvoicesResource::class);
    expect($client->productInvoiceQuery)->toBeInstanceOf(Nfe\Resource\ProductInvoiceQueryResource::class);
    expect($client->consumerInvoiceQuery)->toBeInstanceOf(Nfe\Resource\ConsumerInvoiceQueryResource::class);
    expect($client->companies)->toBeInstanceOf(Nfe\Resource\CompaniesResource::class);
    expect($client->legalPeople)->toBeInstanceOf(Nfe\Resource\LegalPeopleResource::class);
    expect($client->naturalPeople)->toBeInstanceOf(Nfe\Resource\NaturalPeopleResource::class);
    expect($client->webhooks)->toBeInstanceOf(Nfe\Resource\WebhooksResource::class);
    expect($client->addresses)->toBeInstanceOf(Nfe\Resource\AddressesResource::class);
    expect($client->legalEntityLookup)->toBeInstanceOf(Nfe\Resource\LegalEntityLookupResource::class);
    expect($client->naturalPersonLookup)->toBeInstanceOf(Nfe\Resource\NaturalPersonLookupResource::class);
    expect($client->taxCalculation)->toBeInstanceOf(Nfe\Resource\TaxCalculationResource::class);
    expect($client->taxCodes)->toBeInstanceOf(Nfe\Resource\TaxCodesResource::class);
    expect($client->stateTaxes)->toBeInstanceOf(Nfe\Resource\StateTaxesResource::class);
});

it('injects Authorization and User-Agent into outgoing requests', function (): void {
    $mock = new MockTransport();
    $mock->push(new Response(200, [], '{}'));

    $config = new Config(
        apiKey: 'my-key',
        retry: RetryPolicy::none(),
        transport: $mock,
    );
    $client = new Client(config: $config);

    $client->send(new Request('GET', 'https://api.nfe.io', '/v1/x'));

    $sent = $mock->lastRequest();
    expect($sent?->headers['Authorization'])->toBe('my-key');
    expect($sent?->headers['User-Agent'])->toStartWith('Nfe-PHP/');
});

it('sends the API key raw in Authorization, with no Basic or Bearer prefix', function (string $key): void {
    $mock = (new MockTransport())->push(new Response(200, [], '{}'));

    $client = new Client(config: new Config(
        apiKey: $key,
        retry: RetryPolicy::none(),
        transport: $mock,
    ));

    $client->send(new Request('GET', 'https://api.nfe.io', '/v1/x'));

    $header = $mock->lastRequest()?->headers['Authorization'];
    expect($header)->toBe($key);
    expect($header)->not->toStartWith('Basic ');
    expect($header)->not->toStartWith('Bearer ');
})->with([
    'v1 API key'                  => ['a1b2c3d4e5f6a7b8c9d0e1f2a3b4c5d6'],
    'v2 key, one subscription'    => ['brs_' . str_repeat('x', 36)],
    'v2 key, whole account'       => ['brg_' . str_repeat('y', 36)],
]);

it('sends the per-request apiKey raw too', function (): void {
    $mock = (new MockTransport())->push(new Response(200, [], '{"id":"x"}'));

    $client = new Client(config: new Config(
        apiKey: 'main-key',
        retry: RetryPolicy::none(),
        transport: $mock,
    ));

    $client->serviceInvoices->retrieve('co-1', 'inv-1', new RequestOptions(apiKey: 'brs_tenant-key'));

    expect($mock->lastRequest()?->headers['Authorization'])->toBe('brs_tenant-key');
});

it('appends the userAgentSuffix to the User-Agent header', function (): void {
    $mock = (new MockTransport())->push(new Response(200, [], '{}'));

    $config = new Config(
        apiKey: 'k',
        retry: RetryPolicy::none(),
        transport: $mock,
        userAgentSuffix: 'WHMCS/8.10',
    );
    $client = new Client(config: $config);

    $client->send(new Request('GET', 'https://api.nfe.io', '/v1/x'));

    expect($mock->lastRequest()?->headers['User-Agent'])->toEndWith('WHMCS/8.10');
});

it('routes data-services resource calls with dataApiKey when set', function (): void {
    $mock = (new MockTransport())
        ->push(new Response(200, [], '{"addresses":[]}'))
        ->push(new Response(200, [], '{"legalEntity":{"name":"x"}}'))
        ->push(new Response(
            200,
            [],
            '{"name":"x","federalTaxNumber":"12345678901","status":"Regular"}',
        ));

    $client = new Client(config: new Config(
        apiKey: 'main-key',
        dataApiKey: 'data-key',
        retry: RetryPolicy::none(),
        transport: $mock,
    ));

    $client->addresses->lookupByPostalCode('01310-100');
    $client->legalEntityLookup->getBasicInfo('12.345.678/0001-90');
    $client->naturalPersonLookup->getStatus('12345678901', '1990-01-15');

    $sent = $mock->sent();
    expect($sent[0]->headers['Authorization'])->toBe('data-key');
    expect($sent[1]->headers['Authorization'])->toBe('data-key');
    expect($sent[2]->headers['Authorization'])->toBe('data-key');
});

it('routes emission resource calls with the main apiKey even when dataApiKey is set', function (): void {
    $mock = (new MockTransport())->push(new Response(200, [], '{"id":"x"}'));

    $client = new Client(config: new Config(
        apiKey: 'main-key',
        dataApiKey: 'data-key',
        retry: RetryPolicy::none(),
        transport: $mock,
    ));

    $client->serviceInvoices->retrieve('co-1', 'inv-1');

    expect($mock->lastRequest()?->headers['Authorization'])->toBe('main-key');
});

it('falls back to main apiKey for data-services calls when dataApiKey is null', function (): void {
    $mock = (new MockTransport())->push(new Response(200, [], '{"addresses":[]}'));

    $client = new Client(config: new Config(
        apiKey: 'main-key',
        retry: RetryPolicy::none(),
        transport: $mock,
    ));

    $client->addresses->lookupByPostalCode('01310-100');

    expect($mock->lastRequest()?->headers['Authorization'])->toBe('main-key');
});

it('does not overwrite Authorization or User-Agent when caller already set them', function (): void {
    $mock = (new MockTransport())->push(new Response(200, [], '{}'));

    $config = new Config(
        apiKey: 'k',
        retry: RetryPolicy::none(),
        transport: $mock,
    );
    $client = new Client(config: $config);

    $client->send(new Request(
        method: 'GET',
        baseUrl: 'https://api.nfe.io',
        path: '/v1/x',
        headers: ['Authorization' => 'Bearer override', 'User-Agent' => 'custom'],
    ));

    expect($mock->lastRequest()?->headers['Authorization'])->toBe('Bearer override');
    expect($mock->lastRequest()?->headers['User-Agent'])->toBe('custom');
});
