# Changelog

Todas as mudanças relevantes deste projeto serão documentadas neste arquivo.

O formato é baseado em [Keep a Changelog](https://keepachangelog.com/pt-BR/1.1.0/),
e este projeto segue [Versionamento Semântico](https://semver.org/lang/pt-BR/spec/v2.0.0.html).

## [Unreleased]

### Documentação

- **Leitura de empresas com chave v2**: o README, o `docs/configuration.md` e a
  skill `nfeio-php-sdk` diziam que a chave v2 ainda não recebia `taxpayer:read`.
  A permissão aparece no app.nfe.io desde 21/12/2026, com o nome "Consultar
  emitente". Quem criou a chave sem ela precisa criar outra.
- **Prefixo `Basic`**: desde 22/12/2026, a API também aceita a chave v2 no formato
  que o SDK enviava até a 3.5.1. A chave sem prefixo continua sendo o formato
  documentado.

## [3.6.1] — 2026-12-21

### Corrigido

- **Varredura de certificados não engole mais falha de credencial ou de
  permissão**: `getCompaniesWithCertificates()` e
  `getCompaniesWithExpiringCertificates()` pulavam qualquer empresa cujo
  certificado não pudesse ser lido (`catch (Throwable)`). Com uma chave sem
  permissão para ler certificados, o resultado era uma lista vazia, sem erro: um
  monitor de vencimento concluía "nenhum certificado vencendo" sem ter lido
  nenhum. Agora os dois métodos relançam `AuthenticationException` (401) e
  `AuthorizationException` (403). Os demais erros de uma empresa, como 404,
  continuam fazendo o método pular essa empresa.

### Documentação

- **Certificado digital com chave v2**: a documentação da 3.6.0 tratava a
  leitura do certificado como uma permissão que a chave v2 ainda iria receber.
  Na verdade, a leitura do certificado não está disponível para chave de API,
  por decisão da plataforma. Com chave v2, `getCertificateStatus()`,
  `checkCertificateExpiration()`, `getCompaniesWithCertificates()` e
  `getCompaniesWithExpiringCertificates()` lançam `AuthorizationException`. O
  README, o `docs/configuration.md` e a skill `nfeio-php-sdk` foram corrigidos.
  A leitura de empresas continua dependendo da permissão `taxpayer:read`.

## [3.6.0] — 2026-12-21

### Adicionado

- **Suporte à chave de API v2** (`brs_` e `brg_`) (#45): conta nova da NFE.io
  recebe só a chave v2. O SDK agora envia a chave crua no cabeçalho
  `Authorization`, sem prefixo: `Authorization: <chave>`. Esse é o formato da
  documentação pública, e a API aceita nele a chave v1 e a chave v2. Quem usa a
  chave v1 não precisa mudar nada.

### Alterado

- **Cabeçalho de autenticação sem o prefixo `Basic`** (#45): até a 3.5.1, o SDK
  enviava `Authorization: Basic <chave>`. A API recusa a chave v2 nesse formato,
  com HTTP 401 em todas as rotas autenticadas. Quem já envia o próprio
  `Authorization`, pelos headers da requisição, não é afetado: o SDK não
  sobrescreve esse cabeçalho.

### Corrigido

- **`serviceInvoices->getStatus()` chamava uma rota que não existe**: o método
  pedia `/v1/companies/{id}/serviceinvoices/{id}/status`, que não está nas specs
  de NFS-e v1, v3 e RTC, e a API respondia 400. Todo laço de polling que seguia a
  documentação falhava. Agora o método lê a nota pela mesma rota do
  `retrieve()` e devolve só os campos de status que vierem na resposta: `id`,
  `status`, `flowStatus` e `flowMessage`. O retorno continua sendo `array`.

### Documentação

- README, `docs/configuration.md` e a skill `nfeio-php-sdk` explicam a chave v2:
  criar a chave para uma assinatura só (`brs_`), porque a `brg_` recebe 403
  `token.resource_out_of_scope` nas rotas de notas e 404
  `token.subscription_unresolved` nos webhooks da conta. Também explicam que,
  enquanto a chave v2 não receber `taxpayer:read` e `taxpayer.certificate:read`
  (situação verificada em dezembro de 2026), os métodos de `companies` que leem
  empresas e certificados lançam `AuthorizationException`.

## [3.5.1] — 2026-10-28

### Corrigido

- **Enum de CT-e com case duplicado** (#39):
  `Nfe\Generated\ConsultaCteV2\DFe_NetCore_Domain_Enums_EntityStatus` declarava
  `Value_1` duas vezes (para `1` e `-1`) e dava erro fatal ao carregar a classe,
  em `php -l` e com `--classmap-authoritative`. O gerador descartava o sinal ao
  nomear o case. Agora valores negativos recebem o prefixo `Value_Minus`
  (`-1` vira `Value_Minus1`), seguindo o padrão `Value_<n>` dos positivos. O
  enum nunca carregou, então nenhum código podia depender do nome antigo. O
  gerador também passa a falhar, citando spec, schema e valores, quando dois
  valores geram o mesmo nome de case ou o mesmo valor de backing.
- **Deprecations em 3 DTOs de `ConsultaNfeDistribuicaoV1`** (#36):
  `Sucessonarequisio`, `Sucessonarequisio2` e `Sucessonarequisio6` declaravam
  parâmetro opcional (`?string $x = null`) antes de obrigatório, e o PHP 8.1+
  emitia `Deprecated` ao compilar. O gerador não emite mais esse default, que já
  era inalcançável (omitir o argumento, inclusive por nome, já lançava
  `ArgumentCountError`). A ordem dos parâmetros e o tipo `?string` não mudam.
- **Gerador aceita string entre aspas com continuação na coluna 0**: as specs
  atuais de NF-e v2, v3 e RTC de produto (aviso "Indisponível no momento" dos
  eventos de autoridade) têm descriptions entre aspas com linhas de continuação
  na coluna 0. PyYAML e js-yaml aceitam esse formato, mas o `symfony/yaml` recusa
  com `Malformed inline YAML string`, e o `composer generate` não rodava. Quando
  o `symfony/yaml` recusa uma spec, o gerador agora reindenta essas linhas e
  tenta de novo. O valor lido não muda: nas 3 specs, o documento é idêntico ao
  do PyYAML. Spec que já era lida não passa por esse caminho, e o resumo do
  `composer generate` informa quantas linhas foram reindentadas.
- **Teste de `FailurePhase` independente de DNS**:
  `CurlTransportFailurePhaseTest` supunha que o TLD `.invalid` nunca resolve e
  falhava em rede com DNS curinga. Agora ele força conexão recusada numa porta
  livre de `127.0.0.1`.

### Removido

- Arquivo `VERSION` da raiz. Era resto da linha v2, dizia `3.4.1` e nada no
  repositório o lia; a versão do SDK vem só de `Nfe\Version::CURRENT`.

### Adicionado

- **Gate de `php -l` no CI** (`scripts/lint.sh`, `composer lint`): compila cada
  arquivo de `src/` com `E_ALL` e falha em qualquer erro ou deprecation. Roda
  como job próprio do CI (PHP 8.2) e no verify da release. O lint do gerador
  (`token_get_all`) só verifica sintaxe e deixou passar o #39 e o #36.

## [3.5.0] — 2026-08-01

### Adicionado

- **`ServiceInvoicesResource::downloadCancellationXml()`**
  (`add-service-invoice-cancellation-xml`): baixa o XML do evento de
  cancelamento da NFS-e (`GET …/serviceinvoices/{id}/cancellation-xml`) —
  único gap funcional exigido por **duas specs** (`nf-servico-v1` e
  `service-invoice-rtc-v1`). Disponível para notas do ambiente **Nacional**
  (evento `e110001`, Reforma Tributária); mesmo padrão dos downloads
  existentes (bytes crus, redirect ao CDN sem vazar `Authorization`).
  O `404` é **resposta esperada** quando não há XML de cancelamento
  (provedor legado, ambiente não Nacional ou nota não cancelada — sondado
  ao vivo em 2026-07-30) e chega como `NotFoundException`; quando existem o
  XML de envio e o autorizado, a API retorna o autorizado. Paridade-plus:
  o SDK Node não expõe este download.

## [3.4.1] — 2026-07-31

### Corrigido

- **PHP inválido removido do pacote** (`harden-openapi-generator`): 79 arquivos de
  `src/Generated/` em 4 namespaces (`ContribuintesV2`, `ConsultaNfConsumidorV3`,
  `ConsumerInvoiceV3`, `ConsultaCteV2`) carregavam type-hints com ponto
  (ex.: `?DFeTech.TaxPayers.Resources.MunicipalTaxResourceItem`) — erro de parse
  fatal se qualquer autoload classmap-authoritative, `opcache.preload` ou análise
  estática do consumidor tocasse as classes. Causa: `TypeMapper::resolveRef()`
  devolvia o nome cru do schema; agora todo hint derivado de `$ref` (direto, em
  union e em items de array) passa pela mesma sanitização de identificador do nome
  da classe (`NameMapper::phpIdentifier()`), então classe e referência nunca
  divergem. Nada em runtime usa `Nfe\Generated\*` — por isso patch.

### Adicionado

- **Lint sintático do código gerado**: `scripts/generate.php` valida cada arquivo
  emitido (`token_get_all` com `TOKEN_PARSE`) e falha listando os ofensores —
  tanto no generate quanto no `--check` do CI. A classe inteira do bug ("PHP
  inválido embarcado no dist") agora é falha de build.
- **Fim do skip silencioso**: o generate imprime um sumário por spec com a
  contagem de arquivos emitidos — specs Swagger 2.0 (fora do alcance do gerador,
  que só lê `components.schemas`) são informativas; uma spec OpenAPI 3.x que
  regredir a 0 schemas ganha aviso destacado.

### Removido

- `openapi/consumer-invoice-v3.yaml` — duplicata byte-idêntica de
  `consulta-nf-consumidor-v3.yaml` (só 1 linha `x-displayName` diferia); com ela
  saem os 49 arquivos duplicados de `src/Generated/ConsumerInvoiceV3/` (metade
  era PHP inválido). Nenhum código referenciava o namespace.

## [3.4.0] — 2026-07-30

### Depreciado

- **`Environment::Sandbox`** (`fix-sandbox-environment-contract`): o case prometia
  roteamento/isolamento que **nunca existiu** — não há host sandbox na plataforma
  (o Node valida só `production|development`; a spec `client-core` já dizia que o
  servidor distingue por credencial). `Config::baseUrlForApi()` nunca consultou o
  environment: **todo tráfego sempre foi para produção**, e um integrador que
  selecionava `Sandbox` com chave de produção emitia documento fiscal real
  achando-se isolado. Agora selecionar `Sandbox` emite `E_USER_DEPRECATED` na
  construção do `Config`, explicando o isolamento real (chave de conta de
  desenvolvimento + empresa com `environment = Development`). Docblocks de
  `Environment`/`Config`, docs (`configuration.md` ganhou a seção "Ambientes na
  NFE.io", `getting-started.md`, README) e skill corrigidos. Nenhum comportamento
  de rede muda (pinado por teste: URLs idênticas com `Production` e `Sandbox`).
  Remoção do case na próxima major.

### Corrigido

- **Domínio de documentos de entrada inteiro** (`fix-inbound-routes`): os 20 métodos
  de `InboundProductInvoicesResource` (13) e `TransportationInvoicesResource` (7)
  usavam rotas (`/productinvoices/received/…`, `/productinvoices/inbound`, `/cte/…`)
  que **nunca existiram na API** — desde a v3.0, todo o domínio retornava 404 de rota
  (ou colidia com `/productinvoices/{id}`). Sondado ao vivo em 2026-07-29/30. Todas as
  rotas migraram para o contrato real `/inbound/…` de
  `openapi/consulta-dfe-distribuicao-v2.yaml`, **mantendo nomes e assinaturas dos 20
  métodos** (pinado por teste de reflexão):
  - Configuração: `POST|GET|DELETE /v2/companies/{id}/inbound/productinvoices`
    (NF-e) e `…/inbound/transportationinvoices` (CT-e) — habilitar agora é `POST`
    (era `PUT`).
  - Consultas por chave: rotas genéricas `…/inbound/{accessKey}[/xml|/pdf|/events/…]`
    e específicas `…/inbound/productinvoices/{accessKey}[/json|/events/…]`.
  - `manifest()`: `POST …/inbound/{accessKey}/manifest?tpEvent={código}` — a API só
    aceita o código numérico SEFAZ (sondado); o SDK aceita o código direto ou os
    literais legados (`Confirmation`→210200, `Acknowledgement`→210210,
    `Unknown`→210220, `Refused`→210240).
  - `reprocessWebhook()`: `POST …/inbound/productinvoices/{key_or_nsu}/processwebhook`
    — aceita chave de 44 dígitos **ou** NSU (1–15 dígitos).

### Adicionado

- `IdValidator::accessKeyOrNsu()` — normaliza chave de acesso (44 dígitos) ou NSU
  (1–15 dígitos) para o reprocessamento de webhook.
- Teste de alinhamento `InboundSpecAlignmentTest`: amarra as 20 rotas à spec DF-e v2
  (verbo+path), pina a ausência dos esquemas de rota mortos e o tipo `integer` de
  `tpEvent`; unit tests com verbo+path pinados por método. Rotas validadas ao vivo
  com o SDK corrigido em 2026-07-30 (erros de domínio — settings/chave falsa/NSU —
  nunca 404 de rota).

## [3.3.1] — 2026-07-30

### Corrigido

- **Inutilização de NF-e** (`fix-product-invoice-disablement-epec`): `disable()` e
  `disableRange()` de `ProductInvoicesResource` emitiam `PUT …/disable` — rota que
  **não existe** na API (405/404, sondado ao vivo em 2026-07-29). Agora emitem
  `POST …/{invoiceId}/disablement` e `POST …/productinvoices/disablement`, conforme
  `openapi/nf-produto-v2.yaml`. Assinaturas públicas inalteradas.
  - Em `disable()`, o `reason` de `$data` é promovido a query param (contrato do
    endpoint individual); a API exige 15–255 caracteres (erro `40001`).
  - Em `disableRange()`, o body segue o `DisablementResource` da spec; `reason` é
    obrigatório (`400 "The Reason field is required"`).
- **Download de EPEC**: `downloadEpecXml()` usava `GET …/xml/epec` (404 de rota
  inexistente); agora usa a rota real `GET …/xml-epec`. `downloadRejectionXml()`
  não muda (`/xml/rejection` e `/xml-rejection` são aliases vivos, sondado).
- Testes: verbo+path dos três métodos pinados em unit tests; novo teste de
  alinhamento `ProductInvoiceSpecAlignmentTest` amarra as rotas à spec (e pina a
  ausência das rotas mortas). Rotas novas validadas ao vivo com o SDK corrigido
  em 2026-07-30 (400 de validação / `40401 invoice not found` — nada inutilizado).

## [3.3.0] — 2026-07-09

### Adicionado

- Campos tipados de alto valor no DTO `ServiceInvoice` (NFS-e): `number` (número
  fiscal), `checkCode` (código de verificação), `description`, `cityServiceCode`,
  `baseTaxAmount`, `issRate`, `issTaxAmount`, `amountNet` — anexados ao fim do
  construtor (aditivo) (`expand-service-invoice-dto`).
- DTO aninhado `Nfe\Resource\Dto\ServiceInvoices\Borrower`, exposto em
  `ServiceInvoice::$borrower`. `federalTaxNumber` é `int|string|null` (tolerante a
  CPF/CNPJ; desvio deliberado vs. o `integer` do spec, pinado por teste de
  alinhamento). O `provider` (objeto pesado) permanece acessível via `raw`.
- `AbstractResource::hydrate()` passa a **popular o campo `raw`** de qualquer DTO
  que o declare, com o payload decodificado completo — o escape-hatch de
  forward-compat agora é consistente em todo o SDK (antes, só `WebhooksResource` e
  os lookups o preenchiam à mão). Efeito: todo campo que a API retorna fica
  acessível via `$dto->raw['campo']`, mesmo sem tipo. Também passa a hidratar DTOs
  aninhados (`Nfe\...`) recursivamente.
- Teste de alinhamento YAML↔DTO para a resposta de NFS-e
  (`ServiceInvoiceSpecAlignmentTest`), ancorado pelo **path**
  `/serviceinvoices/{id}` (o `operationId` `ServiceInvoices_idGet` colide com a
  rota `/external/{id}`).

### Depreciado

- `ServiceInvoice::$totalAmount` — a API **nunca** o retorna (sempre `null`;
  confirmado ao vivo). Use `servicesAmount`/`amountNet`, ou `raw` para outros
  valores. Comportamento inalterado; remoção na próxima major.

## [3.2.0] — 2026-07-06

### ⚠️ Mudança de comportamento — retry de `POST`

- O transporte **não retenta mais requisições `POST` em respostas HTTP 5xx** nem
  em falhas de rede ambíguas (timeout após o envio). Reexecutar um `POST` pode
  duplicar o efeito — na emissão de NFS-e, isso significa **nota fiscal
  duplicada**. Sonda ao vivo (2026-07-06) reproduziu o risco: um `create()`
  retornou `HTTP 500` e ainda assim emitiu a nota. `POST` só é retentado agora
  em `429`, em falha comprovada de conexão (a requisição nunca chegou ao
  servidor) ou quando carrega um header `Idempotency-Key`. Métodos idempotentes
  (`GET`/`PUT`/`DELETE`/`HEAD`/`OPTIONS`) seguem retentando como antes.
- **Rotas de escape**: para emissão retry-safe, envie um `externalId` e reconcilie
  com `findByExternalId()` após uma falha ambígua (veja *Adicionado*); para
  restaurar o retry por chamada, passe `RequestOptions(retry: ...)`.

### Adicionado

- Retry ciente de método/idempotência em `Nfe\Http\RetryingTransport` (tabela de
  decisão por método × status × fase da falha × header `Idempotency-Key`)
  (`add-safe-retry-idempotency`).
- `Nfe\Http\FailurePhase` (`ConnectionNotEstablished` / `RequestMaybeSent`) e os
  campos `failurePhase`/`curlErrno` em `Nfe\Exception\ApiConnectionException`:
  `CurlTransport` classifica por allowlist de errnos (5/6/7/35 → conexão não
  estabelecida) e `Psr18Transport` por `NetworkExceptionInterface`.
- Override de retry por requisição: `Nfe\Http\RequestOptions` ganha o campo
  `retry` (`?RetryPolicy`), permitindo ligar/desligar o retry de uma única
  chamada sem manter dois clients. O decorator de retry passa a envolver sempre
  o transporte base.
- `ServiceInvoicesResource::findByExternalId($companyId, $externalId)` — recupera
  a NFS-e pela chave do integrador via rota dedicada
  `GET /v1/companies/{id}/serviceinvoices/external/{externalId}` (hit = envelope
  de coleção; miss = `null`; confirmado ao vivo em 2026-07-06).
- `ServiceInvoicesResource::isDuplicateExternalId(ApiErrorException $e): bool` —
  reconhece a rejeição `400 "service invoice with external id (…) already exists"`.
- Campo `externalId` no DTO `Nfe\Resource\Dto\ServiceInvoices\ServiceInvoice`.

## [3.1.0] — 2026-07-03

### Adicionado

- Métodos account-scoped em `WebhooksResource`, alinhados ao contrato real da
  API (`/v2/webhooks`, confirmado por sondas ao vivo em 3 contas,
  2026-07-02/03): `listAccountWebhooks()`, `createAccountWebhook()`,
  `retrieveAccountWebhook()`, `updateAccountWebhook()`,
  `deleteAccountWebhook()`, `deleteAllAccountWebhooks()` (destrutivo — remove
  TODOS os webhooks da conta), `pingAccountWebhook()` e `fetchEventTypes()`
  (lista viva de event types). Create/update enviam o envelope obrigatório
  `{"webHook": {...}}` e as respostas envelopadas são desembrulhadas
  (`fix-account-webhooks-contract`).
- Novo DTO `Nfe\Resource\Dto\Webhooks\AccountWebhook` com o shape real do
  recurso: `id`, `uri`, `contentType`, `secret` (32–64 chars; ecoado no
  create, omitido nas leituras), `filters`, `insecureSsl`, `headers`,
  `properties`, `status`, `createdOn`, `modifiedOn`, `raw`. Nota de contrato:
  o spec OpenAPI declara `contentType`/`status` como enum int, mas a API
  serializa strings (`"json"`, `"Active"`) — o DTO segue o fio, e um teste de
  alinhamento YAML↔DTO pina o desvio.

### Depreciado

- Os métodos company-scoped de `WebhooksResource` (`list`, `create`,
  `retrieve`, `update`, `delete`, `test`): a rota
  `/v1/companies/{id}/webhooks` retorna **404 incondicional** na API atual
  (o contrato havia sido herdado de alucinação do SDK Node). Comportamento
  inalterado; use os equivalentes `*AccountWebhook*`. Remoção na próxima
  major.
- `WebhooksResource::getAvailableEvents()`: os literais `invoice.*` não
  existem na API — os ids reais seguem `service_invoice.*` /
  `product_invoice.*` / `consumer_invoice.*`. Use `fetchEventTypes()`.
- DTO `Nfe\Resource\Dto\Webhooks\Webhook` (`url`/`events`): shape rejeitado
  pela API (`400 "The Uri field is required"`). Use `AccountWebhook`.

### Documentação

- Gotchas do contrato real documentados no phpdoc, README e
  `docs/(recursos/)webhooks.md`: a NFE.io **pinga a `uri` na criação** e
  exige resposta 2xx; `PUT` de update é **substituição integral** (update sem
  `status` desativa o webhook — monte o corpo a partir do retrieve).

## [3.0.0] — 2026-07-01

### Removido

- **BREAKING:** `AddressesResource::search()` e `AddressesResource::lookupByTerm()`
  foram removidos. O host `address.api.nfe.io/v2` suporta **apenas** consulta por
  CEP; os endpoints `GET /addresses` (busca) e `GET /addresses/{termo}` não
  existem (retornam 404), então os métodos nunca funcionaram. Paridade com o
  SDK Node (`fix-address-lookup-api-mismatch`). Use `lookupByPostalCode()`.

### Corrigido

- `AddressesResource::lookupByPostalCode()` agora desembrulha o envelope real
  `{ "address": { … } }` retornado pela API. Antes, `extractAddresses()`
  procurava a chave `addresses` (plural) — que a API nunca retorna — e caía num
  fallback que expunha o envelope inteiro, deixando `->addresses[0]['street']`
  como `null` (quebra silenciosa). Agora os campos do endereço ficam legíveis
  diretamente em `->addresses[0]`.
- `openapi/consulta-endereco-v3.yaml` enxugado para conter só a operação de CEP,
  alinhando o spec à API real (as operações de busca/termo eram fantasmas).

## [3.0.0-rc.2] — 2026-07-01

### Corrigido

- `composer.json` `name` voltou a ser `nfe/nfe` (a `v3.0.0-rc.1` shipou
  com `nfe/client-php` por engano). A v3 mantém o **mesmo slug Packagist**
  da v2 — Composer resolve `^2.0` e `^3.0` para a major correta. Não há
  pacote `nfe/client-php` no Packagist; a `v3.0.0-rc.1` foi indexada
  corretamente sob `nfe/nfe`. README e MIGRATION alinhados.

## [3.0.0-rc.1] — 2026-06-30

### Corrigido

- `TaxCodesResource` apontava para `/tax-rules/...` (plural); a API expõe
  esses endpoints em `/tax-codes/...` (singular, paridade com o SDK Node).
  Todos os quatro métodos (`listOperationCodes`, `listAcquisitionPurposes`,
  `listIssuerTaxProfiles`, `listRecipientTaxProfiles`) retornavam 404.
  Descoberto via smoke real e corrigido em 2026-06-27.
- `AbstractResource::download()` agora segue HTTP 302/303/307 com header
  `Location` em uma segunda requisição cURL plain, **sem** enviar
  `Authorization` ao CDN. A API NFE.io responde 302 + Location para o S3
  pré-assinado em todos os downloads de PDF/XML; antes, o SDK tratava o
  3xx como falha e lançava `InvalidRequestException`.
- `AbstractResource::send()` agora só auto-throwa em `>= 400`. 3xx flui
  para o caller, permitindo que `download()` siga o redirect manualmente.
  2xx (incluindo 202) continua fluindo como antes.
- `CompaniesResource::listAll()` agora começa em `pageIndex = 1`. A API da
  NFE.io usa paginação **1-based** (`pageIndex >= 1`); o valor antigo `0`
  causava HTTP 400 (`"pageIndex must be greater or equal to 1"`) na primeira
  chamada. Descoberto via smoke test contra sandbox real.
- `CompaniesResource::listAll()` usa `pageSize = 50` (era 100). A API rejeita
  `pageCount > 50` com HTTP 400 (`"pageCount must be between 1 and 50"`).
- Exemplos do README e `samples/service-invoice-list.php` atualizados para
  refletir a paginação 1-based. Docblocks de `list()` em `CompaniesResource`
  e `ServiceInvoicesResource` agora documentam explicitamente o valor mínimo.

### Adicionado

#### Fundação e tooling

- Baseline em PHP 8.2+. Encerra suporte às versões 5.4 até 8.1.
- Autoload PSR-4 com namespace raiz `Nfe\` em `src/`.
- Mesmo pacote Composer da v2 (`nfe/nfe`), agora servindo a major 3.
  A v2 permanece disponível via constraint `^2.0`; a v3 via `^3.0`.
- `declare(strict_types=1)` em todos os arquivos-fonte.
- Pest 3, PHPStan nível 8 e PHP-CS-Fixer (PER-CS 2.0 + PHP 8.2 migration)
  configurados em `require-dev` e impostos pelo CI.
- Matriz de CI do GitHub Actions em PHP 8.2 / 8.3 / 8.4.

#### Cliente, transporte e configuração

- `Nfe\Client` no estilo Stripe: ponto de entrada único com propriedades
  tipadas para cada recurso. Sem estado global, sem chamadas estáticas.
- `Nfe\Config` imutável (`final readonly`) e `Nfe\Environment` (Production
  / Sandbox).
- `Config::baseUrlForApi($familia)` roteia recursos para seis hosts
  distintos (api.nfe.io, address.api.nfe.io/v2, nfe.api.nfe.io,
  legalentity.api.nfe.io, naturalperson.api.nfe.io, api.nfse.io) —
  paritário com o mapeamento canônico do SDK Node.
- `dataApiKey` opcional em `Config` e `Client` para a API de serviços de
  dados (consultas de CEP/CNPJ/CPF, query de NF-e/NFC-e). Quando definida,
  o SDK roteia as famílias de recurso correspondentes para a chave de
  dados; quando `null`, faz fallback para `apiKey` — espelha a cadeia
  `resolveDataApiKey()` do SDK Node.
- Pilha HTTP zero-dependência: `Nfe\Http\CurlTransport` (transporte cURL
  nativo) + `Nfe\Http\RetryingTransport` (retry com backoff exponencial
  e jitter simétrico, defaults alinhados ao Stripe-PHP).
- `Nfe\Http\RequestOptions` permite override por-chamada de `apiKey`,
  `baseUrl` e `timeout` (útil em integrações multi-tenant).
- Slot opcional para `Psr\Log\LoggerInterface` (PSR-3) e adaptador
  opcional para `Psr\Http\Client\ClientInterface` (PSR-18) — nenhum dos
  dois é dependência em runtime.

#### Recursos (17 propriedades, paridade 1:1 com o SDK Node + 1 paridade-plus)

- **Emissão de notas (5):** `serviceInvoices` (NFS-e), `productInvoices`
  (NF-e), `consumerInvoices` (NFC-e — paridade-plus, além do Node SDK),
  `transportationInvoices` (CT-e), `inboundProductInvoices` (NF-e de
  entrada).
- **Consulta de notas (2):** `productInvoiceQuery`, `consumerInvoiceQuery`.
- **Entidades (4):** `companies`, `legalPeople`, `naturalPeople`,
  `webhooks`.
- **Consultas de dados (3):** `addresses` (CEP), `legalEntityLookup`
  (CNPJ), `naturalPersonLookup` (CPF).
- **Tributação (3):** `taxCalculation`, `taxCodes`, `stateTaxes`.

#### Tipos de resposta discriminados (HTTP 202 vs 201)

- Interfaces `Nfe\Response\Pending` e `Nfe\Response\Issued<T>` modelam a
  resposta assíncrona da NFE.io. Cada família de emissão (Service,
  Product, Consumer) tem suas implementações concretas
  (`ServiceInvoicePending`/`ServiceInvoiceIssued`, etc.) com `resource(): T`
  tipado.
- `Nfe\Util\FlowStatus::TERMINAL` lista os quatro estados terminais
  (`Issued`, `IssueFailed`, `Cancelled`, `CancelFailed`) — espelha
  `TERMINAL_FLOW_STATES` do SDK Node.
- `Nfe\Util\ListResponse<T>` + `ListPage` — wrapper de listagem (page-style
  ou cursor-style).

#### Hierarquia de exceções tipadas

- `Nfe\Exception\ApiErrorException` como base, com subclasses:
  `InvalidRequestException` (400), `AuthenticationException` (401),
  `AuthorizationException` (403), `NotFoundException` (404),
  `RateLimitException` (429), `ServerException` (5xx).
- `Nfe\Exception\ApiConnectionException` para falhas de rede/DNS/TLS.
- `Nfe\Exception\SignatureVerificationException` para assinaturas de
  webhook inválidas.
- Toda resposta não-2xx é mapeada automaticamente para a subclasse tipada
  correspondente na camada de recurso. Antes, respostas 5xx podiam
  emergir como DTOs com tudo `null`; agora geram exceção.

#### Webhooks

- `Nfe\Webhook::constructEvent(payload, sigHeader, secret): WebhookEvent`
  — preferido; valida HMAC-SHA1 sobre `X-Hub-Signature` com comparação
  timing-safe (`hash_equals`) e retorna o evento parseado.
- `Nfe\Webhook::verifySignature()` — variante low-level, paridade com
  `validateSignature` do SDK Node.
- `Nfe\WebhookEvent` DTO readonly (`type`, `data`, `id`, `createdAt`).
- Esquema confirmado com a API NFE.io em 2026-05-13.

#### Pipeline de codegen OpenAPI

- Specs OpenAPI versionadas em `openapi/` (12 specs gerando 624 DTOs;
  5 specs Swagger 2.0 e 1 sem schemas ficam fora do codegen e usam DTOs
  hand-written em `src/Resource/Dto/`).
- Geração via `scripts/Generator` (`symfony/yaml` + `nikic/php-parser`,
  ambos `require-dev`). DTOs gerados em `src/Generated/` — **nunca
  edite à mão**.
- Comandos `composer generate` (regenera) e `composer generate:check`
  (verifica drift no CI).

#### Helpers utilitários

- `Nfe\Util\IdValidator` — validação fail-fast para `companyId`,
  `invoiceId`, `accessKey` (44 dígitos), `stateTaxId`, `eventKey`, `cnpj`,
  `cpf`, `cep`, `state` (UF 2 letras).
- `Nfe\Util\DateNormalizer` — converte `string|DateTimeImmutable` em
  `YYYY-MM-DD` para endpoints que aceitam ambos os formatos.
- `Nfe\Util\UserAgent` — header padronizado `Nfe-PHP/<versão>` com sufixo
  opcional configurável (ex.: `WHMCS/8.10`).

### Alterado

- O desenvolvimento agora ocorre na branch `v3`. A `master` está congelada
  na v2.5.

### Removido

- `lib/NFe/*` (código legado autoloaded por classmap).
- Integração com runner `test/simpletest/*`. Pest substitui o SimpleTest.
- `composer.phar` versionado no repositório.
- `.travis.yml` (substituído por `.github/workflows/ci.yml`).

## [2.5] e anteriores

Veja o histórico git na branch `master`. A linha v2 não recebe mais manutenção.
