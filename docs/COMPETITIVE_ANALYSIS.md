# KaririCode\DataFlow — Competitive Analysis & Roadmap
> Versão do documento: 1.0 — 2026-03-04
> Escopo: mercado PHP ETL + ecossistema KaririCode Framework

---

## 1. Mapa do Mercado

### 1.1 Concorrentes diretos (PHP)

| Biblioteca | Versão | Stars | PHP | Modelo | Manutenção |
|---|---|---|---|---|---|
| **flow-php/flow** | 0.32.0 | 791 | 8.3–8.5 | Monorepo, 30+ adapters | Ativo (2026-02-23) |
| **php-etl/pipeline** | — | ~200 | 7.4+ | Generator/iterator async | Moderado |
| **leomarquine/php-etl** | — | ~400 | 7.2+ | Simple fluent, Laravel-first | Baixo |
| **KaririCode\DataFlow** | 4.0.0 | — | **8.4+** | Immutable, ARFA 1.3 | **Ativo** |

### 1.2 Posicionamento atual

```
                    Simplicidade de API
                          ▲
              leomarquine │
                          │
    DataFlow V4 ──────────┼──────────────── flow-php
    (hoje)                │                 (rico em features)
                          │
                php-etl   │
                          ▼
                   Riqueza de features
```

**Meta:** DataFlow deve ocupar o quadrante superior-direito — API limpa **e** feature-complete.

---

## 2. Matriz de Features: DataFlow vs Flow PHP

### 2.1 Core Pipeline

| Feature | DataFlow V4 | Flow PHP | Nota |
|---|---|---|---|
| Generator streaming (O(1) memory) | ✅ | ✅ | Paridade |
| Immutable records (PHP 8.4 readonly) | ✅ | ❌ (mutable) | **Vantagem DataFlow** |
| Fluent builder | ✅ | ✅ | Paridade |
| Lazy evaluation | ❌ | ✅ | **GAP P0** |
| Multiple execution modes (Batch/Stream/MicroBatch) | ✅ | Partial | Vantagem DataFlow |
| Dead Letter Queue | ✅ | ❌ | **Vantagem DataFlow** |
| Checkpoint / resumable (at-least-once, desde 4.2.0) | ✅ | ❌ | **Vantagem DataFlow** |
| Retry com exponential backoff | ✅ | Partial | Vantagem DataFlow |
| Formal spec (ARFA 1.3) | ✅ | ❌ | **Vantagem única DataFlow** |

### 2.2 Stages / Transformações

| Feature | DataFlow V4 | Flow PHP | Prioridade |
|---|---|---|---|
| Filter | ✅ | ✅ | — |
| Map | ✅ | ✅ | — |
| Validate | ✅ | ✅ | — |
| Enrich | ✅ | ✅ | — |
| Deduplicate | ✅ | ✅ | — |
| Tap (side-effect) | ✅ | ✅ | — |
| **Select / Drop fields** | ❌ | ✅ | P0 |
| **Rename fields** | ❌ | ✅ | P0 |
| **FlatMap (1→N)** | ❌ | ✅ | P0 |
| **Sort** (buffered) | ❌ | ✅ | P1 |
| **Limit / Offset** | ❌ | ✅ | P1 |
| **GroupBy + Aggregations** | ❌ | ✅ | P1 |
| **Branching** (fork por condição) | ❌ | ✅ (`to_branch`) | P0 |
| **Window functions** | ❌ | ✅ | P2 |
| **Pivot** | ❌ | ✅ | P2 |
| **Join** (inner/left/right/cross) | ❌ | ✅ | P1 |

### 2.3 Sources

| Source | DataFlow V4 | Flow PHP | Prioridade |
|---|---|---|---|
| Array | ✅ | ✅ | — |
| Generator | ✅ | ✅ | — |
| CSV | ✅ | ✅ | — |
| JSON / JSONL | ✅ | ✅ | — |
| **XML** | ❌ | ✅ | P0 |
| **XLSX (Excel)** | ❌ | ✅ | P1 |
| **HTTP / REST API** | ❌ | ✅ | P1 |
| **PDO / Database** | ❌ | ✅ (Doctrine) | P1 |
| **Merge** (N sources → 1) | ❌ | ✅ | P0 |
| Parquet | ❌ | ✅ | P2 |
| Avro | ❌ | ✅ | P3 |
| Elasticsearch | ❌ | ✅ | P2 |
| Google Sheets | ❌ | ✅ | P3 |
| S3 / Azure Blob | ❌ | ✅ | P2 |

### 2.4 Sinks

| Sink | DataFlow V4 | Flow PHP | Prioridade |
|---|---|---|---|
| Array | ✅ | ✅ | — |
| Null | ✅ | ✅ | — |
| CSV | ✅ | ✅ | — |
| JSON / JSONL | ✅ | ✅ | — |
| **XML** | ❌ | ✅ | P0 |
| **Fork** (fan-out N sinks) | ❌ | ✅ | P0 |
| **Partitioned** (by field value) | ❌ | ✅ | P1 |
| **XLSX (Excel)** | ❌ | ✅ | P1 |
| **PDO / Database** | ❌ | ✅ | P1 |
| **Save modes** (append/overwrite/ignore) | ❌ | ✅ | P1 |

### 2.5 Schema & Type System

| Feature | DataFlow V4 | Flow PHP | Prioridade |
|---|---|---|---|
| **Schema definition** (typed columns) | ❌ | ✅ | **P0** |
| **Schema validation** on read | ❌ | ✅ | **P0** |
| **Schema inference** (auto-detect) | ❌ | ✅ | P1 |
| **Type coercion** (string→int, etc.) | ❌ | ✅ | P1 |
| Strict typing (PHP level) | ✅ | ✅ | — |

### 2.6 Observability & DX

| Feature | DataFlow V4 | Flow PHP | Prioridade |
|---|---|---|---|
| Pipeline metrics (PipelineResult) | ✅ | Partial | Vantagem DataFlow |
| Observability bridge (duck-typed) | ✅ | ✅ (OTLP) | Paridade |
| CircuitBreaker bridge | ✅ | ❌ | **Vantagem DataFlow** |
| **Progress reporter / ETA** | ❌ | ✅ | P1 |
| **ASCII table display** | ❌ | ✅ | P2 |
| **Pipeline registry** (named, auto-discover) | ❌ | ❌ | KaririCode-unique |
| EventDispatcher lifecycle events | ❌ | ❌ | KaririCode-unique |

---

## 3. Gaps Críticos (P0) — Necessários para paridade com o mercado

### G-01 · Schema Definition & Validation

**Por que crítico:** Flow PHP e qualquer ETL enterprise de qualidade exige schema. Sem schema, DataFlow não pode garantir type safety, gerar erros inteligíveis, ou integrar com downstream typed.

```php
// illustrative — needs the setup of your application
use KaririCode\DataFlow\Core\Schema\PipelineSchema;
use KaririCode\DataFlow\Core\Schema\SchemaType;
use KaririCode\DataFlow\Core\Sink\JsonSink;
use KaririCode\DataFlow\Core\Source\CsvSource;
use KaririCode\DataFlow\DataFlow;

// Como deve ficar:
$schema = PipelineSchema::define()
    ->column('id',         SchemaType::Integer,  required: true)
    ->column('email',      SchemaType::String,   required: true)
    ->column('score',      SchemaType::Float,    nullable: true)
    ->column('created_at', SchemaType::DateTime, nullable: false);

DataFlow::pipeline()
    ->from(new CsvSource('/data/users.csv'))
    ->withSchema($schema)              // valida e coerce tipos
    ->into(new JsonSink('/out/users.jsonl'))
    ->run();
```

**Integração KaririCode:** `kariricode/validator` (57 regras) pode ser o backend do schema validation. O `PipelineSchema` chama `kariricode/validator` internamente — DataFlow fica zero-dep em relação ao validator mas integra nativamente via bridge.

---

### G-02 · BranchSink (fork por condição)

**Por que crítico:** O pattern mais comum em ETL enterprise é separar registros válidos dos inválidos em tempo real, sem re-processar. Flow PHP chama de `to_branch()`.

```php
// illustrative — needs the setup of your application
use KaririCode\DataFlow\Core\Sink\BranchSink;
use KaririCode\DataFlow\Core\Sink\CsvSink;
use KaririCode\DataFlow\Core\Source\CsvSource;
use KaririCode\DataFlow\Core\Stage\ValidateStage;
use KaririCode\DataFlow\DataFlow;
use KaririCode\DataFlow\Enum\ErrorPolicy;

// Como deve ficar:
DataFlow::pipeline()
    ->from(new CsvSource('/data/orders.csv'))
    ->pipe(new ValidateStage(fn($p) => isset($p['total']), ErrorPolicy::DeadLetter))
    ->into(new BranchSink(
        valid:   new CsvSink('/out/orders-valid.csv'),
        invalid: new CsvSink('/out/orders-invalid.csv'),
        // condition: records tagged DeadLetter go to invalid
    ))
    ->run();
```

---

### G-03 · SelectStage / DropStage / RenameStage

**Por que crítico:** Manipulação de schema é o caso de uso mais básico de ETL — projecting fields. Sem isso, todo MapStage precisa reconstruir o payload completo.

```php
// illustrative — needs the setup of your application
use KaririCode\DataFlow\Core\Sink\JsonSink;
use KaririCode\DataFlow\Core\Source\CsvSource;
use KaririCode\DataFlow\Core\Stage\DropStage;
use KaririCode\DataFlow\Core\Stage\RenameStage;
use KaririCode\DataFlow\Core\Stage\SelectStage;
use KaririCode\DataFlow\DataFlow;

// Como deve ficar:
DataFlow::pipeline()
    ->from(new CsvSource('/data/users.csv'))
    ->pipe(SelectStage::fields('id', 'email', 'country'))
    ->pipe(RenameStage::map(['country' => 'country_code']))
    ->pipe(DropStage::fields('legacy_id', 'internal_notes'))
    ->into(new JsonSink('/out/users-clean.jsonl'))
    ->run();
```

---

### G-04 · FlatMapStage (1→N)

**Por que crítico:** Qualquer transformação que expande um registro para múltiplos (ex: uma fatura → N linhas de item) é impossível com MapStage puro.

```php
// illustrative — a fragment of a larger file
use KaririCode\DataFlow\Core\Stage\FlatMapStage;

// Como deve ficar:
->pipe(new FlatMapStage(fn(array $p): array => $p['items'])) // fatura → itens
```

---

### G-05 · MergeSource (N→1)

**Por que crítico:** ETL real frequentemente combina múltiplos arquivos/tabelas. Sem merge, é necessário criar pipelines separados e recombinar manualmente.

```php
// illustrative — a fragment of a larger file
use KaririCode\DataFlow\Core\Source\CsvSource;
use KaririCode\DataFlow\Core\Source\GeneratorSource;
use KaririCode\DataFlow\Core\Source\MergeSource;

// Como deve ficar:
->from(MergeSource::of(
    new CsvSource('/data/users-2024.csv'),
    new CsvSource('/data/users-2025.csv'),
    new GeneratorSource(fn() => yield from $apiRecords),
))
```

---

### G-06 · XmlSource / XmlSink

**Por que crítico:** XML é o formato dominante em integrações B2B, NF-e, SPED, SOAP. Qualquer ETL brasileiro que não suporte XML perde metade do mercado-alvo.

---

## 4. Gaps Importantes (P1)

| # | Feature | Justificativa |
|---|---|---|
| G-07 | **SortStage** (buffered, configurable) | ETL frequentemente requer ordenação pré-sink |
| G-08 | **LimitStage / OffsetStage** | Paginação e sampling de datasets |
| G-09 | **GroupByStage + Aggregations** | Sumarização: count, sum, avg, min, max, first, last |
| G-10 | **JoinOperation** (inner/left/right/cross) | Combinar dois sources por chave |
| G-11 | **HttpSource** | Ler de REST APIs com paginação automática |
| G-12 | **XlsxSource / XlsxSink** | Excel ainda é onipresente em empresas |
| G-13 | **PartitionedSink** | Escrever em diretórios particionados por campo |
| G-14 | **DatabaseSource / DatabaseSink** | PDO com query parametrizada + bulk insert |
| G-15 | **Schema inference** | Auto-detectar schema dos primeiros N registros |
| G-16 | **ProgressReporter** | Callback para progresso em tempo real + ETA |
| G-17 | **SaveMode enum** | Append / Overwrite / IgnoreIfExists / ErrorIfExists |

---

## 5. Gaps Premium (P2) — Diferenciais únicos

| # | Feature | Por que diferencial |
|---|---|---|
| G-18 | **WindowStage** (rank, row_number, lead/lag) | Análise estatística em-stream; único em PHP |
| G-19 | **PivotStage** | Long→wide; uso em dashboards e exports |
| G-20 | **AsyncPipeline** | Integration com `kariricode/async` para I/O paralelo |
| G-21 | **Pipeline Registry** | Named pipelines descobertos via `kariricode/class-discovery` |
| G-22 | **CachedSource** | Cache resultado de Source usando `kariricode/cache` (SIEVE) |
| G-23 | **ASCII TableDisplay** | DX para debug/desenvolvimento |
| G-24 | **SchemaEvolution** | Detecta breaking changes entre schema V1→V2 |
| G-25 | **S3Source / AzureBlobSource** | Processamento de arquivos remotos |

---

## 6. Integração do Ecossistema KaririCode

Esta seção é a **maior vantagem estratégica** do DataFlow — nenhum concorrente tem um ecossistema equivalente. Flow PHP depende de Doctrine, monolog, elasticsearch/elasticsearch, google/apiclient, packaged/thrift e outros ~15 deps externas pesadas. DataFlow pode ser igualmente rico **usando o próprio ecossistema KaririCode**.

### 6.1 Integrações Imediatas (já existem no ecossistema)

| Componente KaririCode | Integração em DataFlow | Bridge a criar |
|---|---|---|
| `kariricode/validator` | `ValidatorBridge` como Stage com 57 regras — substitui `ValidateStage` simples | `src/Integration/ValidatorBridge.php` |
| `kariricode/sanitizer` | `SanitizerBridge` como Stage com 33 regras | `src/Integration/SanitizerBridge.php` |
| `kariricode/transformer` | `TransformerBridge` como Stage com 32 regras (flatten, case, encoding, etc.) | `src/Integration/TransformerBridge.php` |
| `kariricode/mapper` | `MapperBridge` — hidrata/extrai objetos tipados de/para DataRecord | `src/Integration/MapperBridge.php` |
| `kariricode/serializer` | `SerializerBridge` — JsonSink/XmlSink usam Serializer como encoder | `src/Integration/SerializerBridge.php` |
| `kariricode/cache` (SIEVE) | `CachedSource` — cache de resultados intermediários de Source | `src/Core/Source/CachedSource.php` |
| `kariricode/event-dispatcher` | `EventDispatcherBridge` — eventos de ciclo de vida do pipeline | `src/Integration/EventDispatcherBridge.php` |
| `kariricode/logging` | `LoggingBridge` — structured log de cada stage execution | `src/Integration/LoggingBridge.php` |
| `kariricode/configurator` | `ConfigurablePipeline` — carrega PipelineDefinition de YAML/ENV | `src/Provider/ConfigurablePipeline.php` |
| `kariricode/class-discovery` | `PipelineRegistry` — descobre pipelines `#[DataPipeline]` no projeto | `src/Provider/PipelineRegistry.php` |
| `kariricode/rate-limiter` | `RateLimitedSource` — throttle de HTTP source / API reads | `src/Core/Source/RateLimitedSource.php` |
| `kariricode/observability` | já existe (`ObservabilityBridge`) | — |
| `kariricode/circuit-breaker` | já existe (`CircuitBreakerBridge`) | — |
| `kariricode/processor-pipeline` | já existe (`ProcessorPipelineBridge`) | — |

### 6.2 Arquitetura das Novas Bridges

```
DataRecord ──► ValidatorBridge ──► SanitizerBridge ──► TransformerBridge ──► MapperBridge
                    │                    │                    │
               57 rules             33 rules             32 rules
               (via kariricode/    (via kariricode/    (via kariricode/
                validator)          sanitizer)          transformer)
```

**Exemplo de uso com bridges completas:**

```php
// illustrative — $schema comes from your application or an earlier example
use KaririCode\DataFlow\Core\Sink\BranchSink;
use KaririCode\DataFlow\Core\Sink\CsvSink;
use KaririCode\DataFlow\Core\Source\CsvSource;
use KaririCode\DataFlow\Core\Stage\SelectStage;
use KaririCode\DataFlow\DataFlow;
use KaririCode\DataFlow\Enum\ErrorPolicy;
use KaririCode\DataFlow\Integration\EventDispatcherBridge;
use KaririCode\DataFlow\Integration\MapperBridge;
use KaririCode\DataFlow\Integration\SanitizerBridge;
use KaririCode\DataFlow\Integration\TransformerBridge;
use KaririCode\DataFlow\Integration\ValidatorBridge;

$result = DataFlow::pipeline()
    ->named('user-import-v2')
    ->from(new CsvSource('/data/users.csv'))
    ->withSchema($schema)                          // G-01: Schema validation
    ->pipe(new SanitizerBridge($sanitizer))        // trim, normalize email, format CPF
    ->pipe(new ValidatorBridge($validator))        // 57 rules, ErrorPolicy::DeadLetter
    ->pipe(new TransformerBridge($transformer))    // flatten, snake_case, date coerce
    ->pipe(new MapperBridge($mapper, UserDTO::class)) // DataRecord → UserDTO
    ->pipe(SelectStage::fields('id', 'email'))     // G-03: campo projection
    ->into(new BranchSink(                         // G-02: branching
        valid:   new DatabaseSink($pdo, 'users'),  // G-14: DB sink
        invalid: new CsvSink('/out/rejected.csv'),
    ))
    ->withProgressReporter($reporter)              // G-16: progress
    ->run();
```

### 6.3 ValidatorBridge — Especificação

```php
// illustrative — a fragment that needs the surrounding application
use KaririCode\DataFlow\Contract\Stage;
use KaririCode\DataFlow\Enum\ErrorPolicy;

/**
 * Wraps kariricode/validator as a DataFlow Stage.
 * Applies all 57 built-in rules via DTO attribute scanning or programmatic rule set.
 * On failure: routes to DLQ (ErrorPolicy::DeadLetter), skips, or fails pipeline.
 */
final class ValidatorBridge implements Stage
{
    public function __construct(
        private readonly object $validator,       // duck-typed: kariricode/validator
        private readonly ErrorPolicy $onFailure = ErrorPolicy::DeadLetter,
        private readonly ?string $dtoClass = null, // optional: DTO with #[Validate] attrs
    ) {}
}
```

### 6.4 CachedSource — SIEVE Integration

O `kariricode/cache` implementa SIEVE (algoritmo de cache O(1) com alta hit rate). Para DataFlow:

```php
// illustrative — needs the setup of your application
use KaririCode\DataFlow\Core\Source\CachedSource;
use KaririCode\DataFlow\Core\Source\HttpSource;

// Wrap qualquer Source com cache de resultados (sessão ou TTL)
$cachedSource = new CachedSource(
    source: new HttpSource('https://api.example.com/users'),
    cache:  $cachePool,          // kariricode/cache PSR-16
    ttl:    300,                 // 5 min — útil para pipeline com múltiplas runs
    key:    'users-source-v1',
);
```

### 6.5 EventDispatcher Lifecycle Events

```php
// illustrative — a fragment of a larger file
use KaririCode\DataFlow\Event\PipelineCompleted;
use KaririCode\DataFlow\Event\PipelineFailed;
use KaririCode\DataFlow\Event\PipelineStarted;
use KaririCode\DataFlow\Event\RecordDeadLettered;
use KaririCode\DataFlow\Event\StageExecuted;

// Eventos emitidos pelo pipeline quando EventDispatcherBridge está ativo:
PipelineStarted::class    // pipeline name, source, mode
StageExecuted::class      // stage name, record index, outcome, elapsed_μs
RecordDeadLettered::class // record, reason, stage name
PipelineCompleted::class  // PipelineResult (metrics)
PipelineFailed::class     // exception, last processed index
```

---

## 7. Vantagens Estratégicas vs Flow PHP

### O que DataFlow pode fazer que Flow PHP NÃO consegue

| Vantagem | Detalhes |
|---|---|
| **PHP 8.4 readonly** em todos os value objects | Flow PHP usa objetos mutáveis; DataFlow garante imutabilidade em compile-time |
| **Dead Letter Queue nativo** | Flow PHP não tem DLQ; registros falhos simplesmente lançam exception |
| **Checkpoint / resumable** | Flow PHP não persiste estado; pipeline interrompido reinicia do zero |
| **ARFA 1.3 formal spec** | Nenhum outro PHP ETL tem especificação arquitetural formal |
| **57 regras de validação** via ValidatorBridge | Flow PHP tem validação básica; KaririCode tem o sistema mais rico do ecossistema PHP |
| **Sanitização integrada** via SanitizerBridge | Único ETL PHP com sanitização como primeiro-cidadão |
| **CircuitBreaker nativo** | Protege sinks externos; único em PHP ETL |
| **Zero deps externas pesadas** | Flow PHP exige Doctrine, monolog, protobuf, thrift, etc. DataFlow usa apenas o ecossistema próprio |
| **EventDispatcher lifecycle** | Observabilidade de domínio (não apenas métricas técnicas) |
| **Pipeline Registry** via ClassDiscovery | Auto-descoberta de pipelines; nenhum concorrente tem |
| **ConfigurablePipeline** via Configurator | YAML/ENV-driven pipeline definitions; nenhum concorrente tem |

---

## 8. Roadmap Proposto

### V4.1 — Core Completeness (P0 gaps)
_Estimativa: 12–15 arquivos novos_

- [ ] `PipelineSchema` + `SchemaType` enum + `SchemaViolation` exception (G-01)
- [ ] `SelectStage`, `DropStage`, `RenameStage` (G-03)
- [ ] `FlatMapStage` (G-04)
- [ ] `MergeSource` (G-05)
- [ ] `BranchSink` (G-02)
- [ ] `XmlSource`, `XmlSink` (G-06)
- [ ] `SaveMode` enum + suporte em `CsvSink`, `JsonSink`, `XmlSink` (G-17)

### V4.2 — Analytics & Ecosystem Bridges (P1 gaps)
_Estimativa: 18–22 arquivos novos_

- [ ] `SortStage` com buffer configurável (G-07)
- [ ] `LimitStage`, `OffsetStage` (G-08)
- [ ] `GroupByStage` + `Aggregation` contract + 6 built-ins (G-09)
- [ ] `JoinOperation` (inner/left/right/cross) (G-10)
- [ ] `HttpSource` com paginação automática (G-11)
- [ ] `XlsxSource`, `XlsxSink` via PhpSpreadsheet (G-12)
- [ ] `PartitionedSink` (G-13)
- [ ] `DatabaseSource`, `DatabaseSink` via PDO (G-14)
- [ ] `ProgressReporter` contract + `CallbackProgressReporter` (G-16)
- [ ] `ValidatorBridge`, `SanitizerBridge`, `TransformerBridge`, `MapperBridge`
- [ ] `EventDispatcherBridge`
- [ ] `LoggingBridge`
- [ ] `CachedSource` via kariricode/cache

### V4.3 — Premium Differentiators (P2)
_Estimativa: 10–14 arquivos novos_

- [ ] `WindowStage` (rank, dense_rank, row_number, lead, lag) (G-18)
- [ ] `PivotStage` (G-19)
- [ ] `AsyncPipeline` via kariricode/async (G-20)
- [ ] `PipelineRegistry` via kariricode/class-discovery (G-21)
- [ ] `CachedSource` via kariricode/cache SIEVE (G-22)
- [ ] `SchemaInference` (auto-detect from first N records) (G-15)
- [ ] `ConfigurablePipeline` via kariricode/configurator
- [ ] `RateLimitedSource` via kariricode/rate-limiter
- [ ] Console display / ASCII table output

### V5.0 — Enterprise Scale
_Estimativa: 20+ arquivos novos_

- [ ] `S3Source`, `S3Sink` (via AWS SDK)
- [ ] `ElasticsearchSource`, `ElasticsearchSink`
- [ ] `SchemaEvolution` (breaking change detection)
- [ ] `DistributedCheckpoint` (Redis-backed)
- [ ] ARFA 1.3 Level 2 (Reactive): executor Fiber/event-loop — hoje o componente é L1 Structural (Spec V4.3.3)
- [ ] Parquet support (columnar format)

---

## 9. Resumo Executivo

### Estado na época da análise: DataFlow V4.0 (histórico)

**Pontos fortes únicos:**
- Única biblioteca PHP ETL com imutabilidade PHP 8.4 nativa em todos os value objects
- Dead Letter Queue + Checkpoint = pipelines resumíveis (entre as bibliotecas PHP analisadas; Spark e Kafka Connect oferecem equivalentes)
- CircuitBreaker bridge para proteção de sinks externos
- Spec formal ARFA 1.3 — única no segmento

**Lacunas críticas vs Flow PHP:**
- Sem schema/type system → não pode garantir integridade de tipos
- Sem BranchSink → pattern enterprise mais comum é impossível
- Sem XmlSource/XmlSink → bloqueia mercado B2B e fiscal brasileiro
- Sem MergeSource → combinar múltiplos arquivos requer workaround
- Sem Select/Drop/Rename → manipulação básica de campos é verbosa
- Sem FlatMapStage → expansão de registros requer hacks

**Integração KaririCode = maior vantagem competitiva:**
Flow PHP tem 791 stars e ~33k installs porque tem um ecossistema rico — mas construiu esse ecossistema com 15+ dependências externas pesadas (Doctrine, protobuf, thrift, monolog, elasticsearch).

DataFlow pode atingir riqueza equivalente **usando exclusivamente o ecossistema KaririCode**, chegando ao mercado com:
- Zero deps externas pesadas
- Integração nativa com 57 regras de validação
- Sanitização como primeiro-cidadão (único em ETL PHP)
- CircuitBreaker, Observability, Cache, EventDispatcher, Logging, ClassDiscovery, Configurator, RateLimiter

Isso não é feature parity com Flow PHP — **é uma proposta de valor diferente e superior**.

---

_KaririCode Framework — ARFA 1.3 / análise escrita sob a Spec V4.0; notas de revisão abaixo_

---

## Nota de revisão 4.2.0 (2026-09-29)

Esta análise foi escrita para a 4.1, que não executava nenhum pipeline
(`hrtime(as_num:)` falhava em todo `run()`). As vantagens listadas passaram
a ser verificáveis na 4.2.0; números de desempenho válidos são apenas os
medidos em SPEC-001 §18. `DatabaseSource/DatabaseSink` (G-14) continua em
aberto.

## Nota de revisão 5.0.0 (2026-10-01)

A comparação acima não foi refeita para a 5.0. O que mudou no DataFlow e
afeta a leitura dela: resiliência tipada nas portas do `kariricode/contract`
(rate limiter, circuit breaker, retry), trace id W3C por execução em
resultado, eventos, observers e logs, redação de mensagens nos logs por
padrão, allowlist de hosts no `HttpSource` e neutralização opcional de
fórmulas no `CsvSink`. Números de desempenho válidos são os da SPEC-001 §18.

