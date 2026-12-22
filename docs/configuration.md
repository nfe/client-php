---
title: Configuração do cliente do SDK PHP da NFE.io
sidebar_label: Configuração
sidebar_position: 2
slug: configuracao
description: Todas as opções do Nfe\Client e do Nfe\Config — chaves de API, modelo de duas chaves, timeout, retry, logger PSR-3, transporte PSR-18 e overrides por requisição.
---

# Configuração

Esta página descreve como configurar o `Nfe\Client`: os argumentos de
conveniência do construtor, as opções avançadas que vivem em `Nfe\Config`, o
modelo de duas chaves, a política de retry e os overrides por requisição com
`Nfe\Http\RequestOptions`.

## Argumentos de `new Nfe\Client(...)`

O construtor aceita **argumentos nomeados**:

```php
use Nfe\Client;
use Nfe\Environment;

$nfe = new Client(
    apiKey: $_ENV['NFE_API_KEY'],
    dataApiKey: $_ENV['NFE_DATA_API_KEY'] ?? null,
    environment: Environment::Production,
    timeout: 60,
    userAgentSuffix: 'meu-integrador/1.0',
);
```

| Argumento | Tipo | Padrão | Descrição |
| --- | --- | --- | --- |
| `apiKey` | `?string` | `null` | Chave principal: chave v1 ou chave v2 (`brs_…`). Obrigatória quando `config` não é informado. |
| `dataApiKey` | `?string` | `null` | Chave dos serviços de dados (CEP/CNPJ/CPF/consultas). Fallback para `apiKey`. |
| `config` | `?Nfe\Config` | `null` | Quando informado, **os demais argumentos de conveniência são ignorados**. |
| `environment` | `Nfe\Environment` | `Environment::Production` | Metadado declarativo — **nunca** altera endpoint ou chave. `Sandbox` está **deprecated** (emite `E_USER_DEPRECATED`); veja [Ambientes na NFE.io](#ambientes-na-nfeio). |
| `timeout` | `int` | `60` | Timeout por requisição, em segundos (deve ser positivo). |
| `transport` | `?Nfe\Http\Transport` | `null` | Transporte HTTP customizado (adaptador PSR-18, mock). `null` = cURL padrão. |
| `userAgentSuffix` | `?string` | `null` | Sufixo anexado ao `User-Agent` do SDK. |

:::note Validação na construção
As opções são validadas na criação. `apiKey` vazia, `dataApiKey` vazia (quando
não nula) ou `timeout` não positivo lançam `Nfe\Exception\InvalidRequestException`
antes de qualquer requisição HTTP. Veja [Tratamento de erros](./errors.md).
:::

:::note Sem fallback por variáveis de ambiente
O SDK **não** lê `NFE_API_KEY`/`NFE_DATA_API_KEY` automaticamente — resolva as
variáveis você mesmo (`$_ENV`, `getenv()`, secrets do framework) e passe-as ao
construtor.
:::

:::note Chave de API v2 (`brs_` e `brg_`)
Desde a 3.6.0, o SDK envia a chave crua no cabeçalho `Authorization`, sem
prefixo. Esse formato serve para a chave v1 e para a chave v2. Até a 3.5.1, o SDK
enviava `Basic <chave>`. A API recusava a chave v2 nesse formato (HTTP 401) e
passou a aceitá-lo em 22/12/2026. Prefira a 3.6.0 ou posterior: a chave sem
prefixo é o formato documentado.

Crie a chave v2 para **uma assinatura só** (prefixo `brs_`). A chave `brg_`
(conta inteira ou mais de uma assinatura) não alcança as rotas do SDK: a API
responde 403 `token.resource_out_of_scope` nas rotas de notas e 404
`token.subscription_unresolved` nos webhooks da conta.

Os métodos de `companies` que leem empresas exigem a permissão **Consultar
emitente** (`taxpayer:read`), oferecida no app.nfe.io desde 21/12/2026. Com uma
chave criada sem ela, eles lançam `AuthorizationException` (HTTP 403). Não dá
para mudar as permissões de uma chave pronta: crie outra.

A leitura do certificado digital não está disponível para chave de
API, por decisão da plataforma: com chave v2, os métodos de certificado de
`companies` também lançam `AuthorizationException`. Veja a seção "Chave de API
v2" do README.
:::

## Opções avançadas — somente em `Nfe\Config`

Retry e logger **não** são aceitos diretamente por `new Client(...)`. Eles vivem
em `Nfe\Config`, que é injetado via `config:` (e então substitui todos os
argumentos de conveniência):

```php
use Nfe\Client;
use Nfe\Config;
use Nfe\Http\RetryPolicy;

$nfe = new Client(config: new Config(
    apiKey: $_ENV['NFE_API_KEY'],
    dataApiKey: $_ENV['NFE_DATA_API_KEY'] ?? null,
    timeout: 60,
    retry: new RetryPolicy(maxRetries: 5, baseDelay: 0.5, maxDelay: 20.0, jitter: 0.3),
    logger: $meuLoggerPsr3,           // Psr\Log\LoggerInterface (opcional)
    userAgentSuffix: 'meu-integrador/1.0',
));
```

| Opção | Tipo | Padrão | Descrição |
| --- | --- | --- | --- |
| `retry` | `Nfe\Http\RetryPolicy` | `new RetryPolicy()` | Política de retentativas (veja abaixo). |
| `logger` | `?Psr\Log\LoggerInterface` | `null` | Logger PSR-3 opcional. O pacote `psr/log` **não** é exigido em runtime. |
| `transport` | `?Nfe\Http\Transport` | `null` | Transporte HTTP customizado. |

## Retry (`Nfe\Http\RetryPolicy`)

O transporte retenta automaticamente falhas transitórias com backoff exponencial
e jitter. O padrão é `maxRetries: 3`, `baseDelay: 1.0`s, `maxDelay: 30.0`s,
`jitter: 0.3` (±30%). Erros 4xx de negócio (exceto 429) **não** são retentados.

```php
use Nfe\Http\RetryPolicy;

// Desabilitar completamente:
$config = new Nfe\Config(apiKey: $key, retry: RetryPolicy::none());
```

### O retry é ciente do método HTTP

Reexecutar um **POST** pode duplicar um efeito (emitir a mesma NFS-e duas vezes),
então a decisão de retentar depende do método e da fase da falha, não só do
status:

| Método | 429 | 5xx | Falha de conexão (não chegou ao servidor) | Falha ambígua (pode ter chegado) |
| --- | --- | --- | --- | --- |
| `GET`/`PUT`/`DELETE`/`HEAD`/`OPTIONS` | retenta | retenta | retenta | retenta |
| `POST` | retenta | **não** | retenta | **não** |
| `POST` com header `Idempotency-Key` | retenta | retenta | retenta | retenta |

A fase da falha vem classificada em `Nfe\Http\FailurePhase` (`ConnectionNotEstablished`
vs `RequestMaybeSent`), exposta em `ApiConnectionException::$failurePhase`. A
classificação é conservadora: na dúvida, assume-se que a requisição pode ter sido
enviada (não retenta POST).

:::warning Mudança de comportamento na v3.2.0
Até a v3.1.x, um `POST` era retentado em 5xx como qualquer outra requisição.
A partir da v3.2.0 isso **não** acontece mais — é uma correção de segurança
(evita nota fiscal duplicada). Para emissão retry-safe, veja o padrão com
`externalId` em [Notas de serviço](./recursos/service-invoices.md#emissão-idempotente-retry-seguro).
:::

## Modelo de duas chaves

A plataforma separa a cobrança entre a API principal (emissão — cobrada por
documento) e os serviços de **dados** (consultas — cobrados por consulta, muitas
vezes em outro plano). As famílias de dados — `addresses` (CEP), `legal-entity`
(CNPJ), `natural-person` (CPF) e `nfe-query` (consultas de NF-e/NFC-e) — usam a
`dataApiKey` quando presente, com **fallback** para a `apiKey`. Todas as demais
famílias usam a `apiKey`.

```php
$nfe = new Nfe\Client(
    apiKey: 'chave-de-emissao',
    dataApiKey: 'chave-de-consulta',
);

// - $nfe->addresses           → usa dataApiKey (família de dados)
// - $nfe->legalEntityLookup   → usa dataApiKey
// - $nfe->serviceInvoices     → usa apiKey (emissão)
// - $nfe->companies           → usa apiKey
```

:::warning `api.nfse.io` usa a chave principal
`taxCalculation`, `taxCodes`, `transportationInvoices` e
`inboundProductInvoices` (host `api.nfse.io`) **não** são famílias de dados:
sempre usam a `apiKey`. Um 403 nas famílias de dados com uma chave principal
válida normalmente significa que o plano da chave não inclui o produto de
dados — informe uma `dataApiKey` provisionada. Veja
[Roteamento multi-host](./multi-host-routing.md).
:::

## Overrides por requisição (`Nfe\Http\RequestOptions`)

Todo método de recurso aceita um `RequestOptions` opcional como último argumento
para sobrescrever chave, host, timeout ou **política de retry** de uma única
chamada — útil em integrações multi-tenant e para desligar o retry numa emissão
específica sem manter dois clients:

```php
use Nfe\Http\RequestOptions;
use Nfe\Http\RetryPolicy;

$invoice = $nfe->serviceInvoices->retrieve(
    $companyId,
    $invoiceId,
    new RequestOptions(apiKey: $chaveDoTenant, timeout: 120),
);

// Desligar retry só nesta emissão (o resto do client mantém o padrão):
$nota = $nfe->serviceInvoices->create(
    $companyId,
    $data,
    new RequestOptions(retry: RetryPolicy::none()),
);
```

| Campo | Efeito |
| --- | --- |
| `apiKey` | Substitui a chave resolvida para esta chamada. |
| `baseUrl` | Aponta a chamada para outro host (mock, proxy, ambiente próprio). |
| `timeout` | Timeout específico desta chamada, em segundos. |
| `retry` | Política de retry só desta chamada (sobrepõe a do client, nos dois sentidos). |

:::note Sem `idempotencyKey`
A API da NFE.io não honra o header `Idempotency-Key` atualmente (reconfirmado
por sonda ao vivo em 2026-07-05), então o `RequestOptions` não expõe esse campo.
Enquanto isso, a emissão retry-safe se faz com `externalId` — veja
[Notas de serviço](./recursos/service-invoices.md#emissão-idempotente-retry-seguro).
Quando a API honrar o header, ele entrará em uma release menor aditiva.
:::

## Ambientes na NFE.io

:::danger `Environment::Sandbox` não isola nada — deprecated
**Não existe host sandbox na plataforma NFE.io.** Selecionar
`Environment::Sandbox` nunca redirecionou tráfego: toda requisição vai para os
hosts de produção, e com uma chave de produção você **emite documento fiscal
real**. Desde a v3.4.0 o case está `@deprecated` e emite `E_USER_DEPRECATED`
na construção do `Config`; será removido na próxima major.
:::

O isolamento entre produção e teste na NFE.io acontece em duas camadas — nenhuma
delas é o SDK:

1. **Escopo da chave**: use a chave de API de uma conta/ambiente de
   desenvolvimento para testar.
2. **Ambiente da empresa**: cada empresa cadastrada tem
   `environment = Development | Production` (definido em
   [app.nfe.io](https://app.nfe.io)); documentos emitidos por uma empresa
   `Development` vão para homologação da SEFAZ/prefeitura.

O enum `Nfe\Environment` permanece como metadado declarativo por
compatibilidade — ele **não altera** endpoints, chaves ou comportamento.

:::note Ambiente SEFAZ é outra coisa
Os recursos de produto e consumidor (NF-e/NFC-e) aceitam um parâmetro
**separado** `environment` do tipo `string` (`"Production"` / `"Test"`) nas
operações de listagem — esse é o ambiente da SEFAZ e é tratado nos guias
daqueles recursos, não aqui.
:::

## Transporte PSR-18 (Guzzle, Symfony HttpClient…)

Por padrão o SDK fala HTTP com cURL (`Nfe\Http\CurlTransport`). Para rotear pelo
cliente HTTP do seu framework, use `Nfe\Http\Psr18Transport` com qualquer
cliente PSR-18 + fábricas PSR-17 (exige `psr/http-client` e `psr/http-factory`
instalados no seu projeto):

```php
use Nfe\Client;
use Nfe\Config;
use Nfe\Http\Psr18Transport;

$transport = new Psr18Transport($psr18Client, $requestFactory, $streamFactory);
$nfe = new Client(config: new Config(apiKey: $key, transport: $transport));
```

## Próximos passos

- [Emissão assíncrona e polling](./async-and-polling.md) — o contrato HTTP 202.
- [Tratamento de erros](./errors.md) — `catch` por tipo.
- [Roteamento multi-host](./multi-host-routing.md) — hosts e chaves por família.
