# Correios — SRO Interatividade: suspensão de entrega (`POST /v1/suspensao/{codigoObjeto}`)

> Documento de referência para desenvolvimento. Gerado a partir da especificação OpenAPI oficial (`https://api.correios.com.br/srointeratividade/v3/api-docs`), API **SRO - Interatividade** (93) versão **3.8.5** (produção), em 16/12/2026. Cobre os 4 endpoints da especificação. As seções 1 a 6 reproduzem a especificação; a seção 7 traz orientações de implementação derivadas dela.
>
> **Sequência de testes:** etapa 16 · Regras gerais (ambientes, autenticação, convenções): `correios-00-instrucoes-gerais.md` · Anterior: `correios-15-ar-eletronico-api.md`
>
> ✔ **Observado em homologação (16/12/2026):**
> - O token do cartão de teste **não traz a API 93** na lista `api`. Os três endpoints consultados (`GET /v1/eventos`, `GET /v1/eventos/BLQ/1` e `GET /v1/eventos/BDE/1`) responderam **HTTP 403** do gateway: `{"date":"...","method":"GET","msgs":["GTW-012: Acesso não autorizado. API restrita. Usuário: <CNPJ>. API: 93."],"path":"..."}`.
> - A especificação de homologação (`https://apihom.correios.com.br/srointeratividade/v3/api-docs`) também responde **403**; só a de produção está aberta.
> - Por isso nenhuma resposta de sucesso foi vista: o formato real de `EventoTO`, o corpo do `201` e as mensagens de recusa da suspensão continuam desconhecidos. A suspensão (`POST`) não foi tentada.
>
> **Implementado no componente** (`$correios->sroInteratividade()`): ver a seção 8.

## 0. Resumo rápido

- **Finalidade:** registrar a solicitação de **suspensão de entrega** de um objeto já postado e consultar os eventos do SRO.
- **Autenticação:** a especificação **não declara** esquema de segurança. Pelo padrão das demais APIs, `Authorization: Bearer <token>` — API Token (`/v1/autentica/cartaopostagem`). Ver `correios-01-token-api.md`.
- **Acesso:** restrito. Autorização externa por **cartão de postagem**; exige serviço cadastrado.
- **Formato:** JSON.

| Ambiente | URL base |
|---|---|
| Produção | `https://api.correios.com.br/srointeratividade` |
| Homologação | `https://apihom.correios.com.br/srointeratividade` (o gateway reconhece a API 93 e responde 403 `GTW-012` sem a liberação; conferido em 16/12/2026) |

| # | Método | Caminho | Função | operationId | Sucesso |
|---|---|---|---|---|---|
| 1 | POST | `/v1/suspensao/{codigoObjeto}` | Suspende a entrega (cliente externo). | `bloqueiaObjeto` | `201` |
| 2 | POST | `/v1/suspensao/interno` | Suspende a entrega (sistemas internos). | `suspendeObjeto` | `201` |
| 3 | GET | `/v1/eventos` | Lista os eventos do SRO. | `consultaEventos` | `200` array<`EventoTO`> |
| 4 | GET | `/v1/eventos/{codigo}/{status}` | Consulta um evento específico. | `consultaEvento` | `200` `EventoTO` |

### Qual usar

| Situação | Endpoint |
|---|---|
| Sou cliente com contrato e quero suspender a entrega de um objeto meu | 1 |
| Sou um sistema interno dos Correios | 2 |
| Preciso saber quais eventos permitem bloqueio | 3 ou 4 (campo `permiteBloqueio`) |

### Fluxo

```
1. Objeto já postado (codigoObjeto)
2. POST /v1/suspensao/{codigoObjeto}        → 201   ◄ este documento
3. GET  /srorastro/v1/objetos/{codigoObjeto} → acompanhar eventos BLQ (arquivo 10)
```

## 1. `POST /v1/suspensao/{codigoObjeto}`

**Suspensão de entrega de objeto pelo cliente externo.**

- URL (produção): `https://api.correios.com.br/srointeratividade/v1/suspensao/{codigoObjeto}`
- Header: `Authorization: Bearer <token>`
- Corpo da requisição: nenhum
- operationId: `bloqueiaObjeto`
- Grupo (tag): Suspensão de entrega de objeto – Externo

### 1.1 Parâmetros

| Nome | Em | Tipo | Obrig. | Descrição (especificação) |
|---|---|---|:-:|---|
| `codigoObjeto` | path | string (`minLength: 1`) | ✔ | Número do objeto com 13 caracteres para suspensão |

```http
POST https://api.correios.com.br/srointeratividade/v1/suspensao/AB123456789BR
Authorization: Bearer <token>
Accept: application/json
```

## 2. `POST /v1/suspensao/interno`

**Suspensão de entrega de objeto através de sistemas internos.**

- URL (produção): `https://api.correios.com.br/srointeratividade/v1/suspensao/interno`
- Header: `Authorization: Bearer <token>`
- Corpo da requisição: `RequestBodyBloqueiaInterno` (obrigatório)
- operationId: `suspendeObjeto`
- Grupo (tag): Suspensão de Entrega de objeto - Interno

### 2.1 Corpo — `RequestBodyBloqueiaInterno`

| Campo | Tipo | Obrig. | Regra | Descrição (especificação) |
|---|---|:-:|---|---|
| `unidade` | string | ✔ | `^\d{8}$` | Código SRO da unidade de interface que envia o evento. |
| `idCorreios` | string | ✔ | `minLength: 1` | idCorreios do usuário logado |
| `idatendimento` | string |  |  | Ticket do atendimento (SARA ou Correios Atende - somente postagem A Vista) |
| `evento` | `EventoBloqueioTO` | ✔ |  | Evento de Suspensão |
| `evento.tipo` | integer (int32) | ✔ | ex.: `1` | Tipo de Suspensão. |
| `objeto` | string | ✔ | `minLength: 1` | Código do objeto para Suspensão |

```json
{
  "unidade": "70707004",
  "idCorreios": "<idCorreios>",
  "idatendimento": "<ticket>",
  "evento": { "tipo": 1 },
  "objeto": "AA123456789BR"
}
```

## 3. `GET /v1/eventos`

**Método para consulta dos eventos do SRO.**

- URL (produção): `https://api.correios.com.br/srointeratividade/v1/eventos`
- Header: `Authorization: Bearer <token>`
- Parâmetros: nenhum
- operationId: `consultaEventos`

```http
GET https://api.correios.com.br/srointeratividade/v1/eventos
Authorization: Bearer <token>
Accept: application/json
```

## 4. `GET /v1/eventos/{codigo}/{status}`

**Método para consulta de um evento específico do SRO.**

- URL (produção): `https://api.correios.com.br/srointeratividade/v1/eventos/{codigo}/{status}`
- Header: `Authorization: Bearer <token>`
- operationId: `consultaEvento`

### 4.1 Parâmetros

| Nome | Em | Tipo | Obrig. | Descrição (especificação) |
|---|---|---|:-:|---|
| `codigo` | path | string (`minLength: 1`) | ✔ | Código do evento do SRO |
| `status` | path | integer (int32) | ✔ | Código do status do evento |

## 5. Respostas

| Código | Endpoints | Descrição | Schema |
|---|---|---|---|
| `200` | 3 | Lista com os eventos do SRO | array<`EventoTO`> |
| `200` | 4 | Objeto evento do SRO | `EventoTO` |
| `201` | 1 e 2 | Created | sem corpo especificado |
| `400` | todos | Caso ocorra alguma validação necessária por parte do requisitante. | `MessageResponse` |
| `500` | todos | Caso ocorra algum erro no servidor. | `MessageResponse` |
| `401` | todos | Token ausente, inválido ou expirado. | — |
| `403` | todos | Token sem permissão para o contrato/cartão. | — |

> Os códigos 401 e 403 não constam na especificação; são o comportamento geral das APIs. O 403 sem a API 93 no token foi observado em homologação (16/12/2026) com a mensagem `GTW-012: Acesso não autorizado. API restrita. Usuário: <CNPJ>. API: 93.`

### 5.1 `EventoTO`

Nenhum campo tem descrição ou obrigatoriedade na especificação.

| Campo | Tipo | Valores |
|---|---|---|
| `codigo` | string |  |
| `status` | integer (int32) |  |
| `descricao` | string |  |
| `permiteBloqueio` | string | `S`, `N` |

```json
{
  "codigo": "string",
  "status": 0,
  "descricao": "string",
  "permiteBloqueio": "S"
}
```

### 5.2 Resposta de erro (400/500) — `MessageResponse`

| Campo | Tipo | Descrição |
|---|---|---|
| `msgs` | array<string> | Mensagens |
| `date` | string (date-time) | Data e hora de ocorrência do evento. |
| `method` | string | Método HTTP que foi requisitado. |
| `path` | string | URL que foi requisitada. |
| `causa` | string | A causa da mensagem. |
| `stackTrace` | string | Detalhe da mensagem. |

## 6. JSON Schemas

```json
{
  "EventoBloqueioTO": {
    "title": "Evento Suspensão",
    "type": "object",
    "description": "Evento de suspensão de objeto.",
    "properties": { "tipo": { "type": "integer", "format": "int32", "example": 1 } },
    "required": ["tipo"]
  },
  "EventoTO": {
    "type": "object",
    "properties": {
      "codigo": { "type": "string" },
      "status": { "type": "integer", "format": "int32" },
      "descricao": { "type": "string" },
      "permiteBloqueio": { "type": "string", "enum": ["S", "N"] }
    }
  },
  "RequestBodyBloqueiaInterno": {
    "title": "Suspensão de Objeto Interno",
    "type": "object",
    "description": "Requisição para suspensão interna de objeto no SRO.",
    "properties": {
      "unidade": { "type": "string", "pattern": "^\\d{8}$", "minLength": 1, "example": "70707004" },
      "idCorreios": { "type": "string", "minLength": 1 },
      "idatendimento": { "type": "string" },
      "evento": { "$ref": "#/EventoBloqueioTO" },
      "objeto": { "type": "string", "minLength": 1, "example": "AA123456789BR" }
    },
    "required": ["evento", "idCorreios", "objeto", "unidade"]
  }
}
```

### Endpoints relacionados

| Método | Caminho | Resumo |
|---|---|---|
| GET | `/srorastro/v1/objetos/{codigoObjeto}` | Rastreamento do objeto — arquivo 10 |
| POST | `/token/v1/autentica/cartaopostagem` | Geração do token — arquivo 01 |

## 7. Orientações de implementação

1. **Token:** reutilize o Bearer até perto de `expiraEm`; em 401, renove uma vez e repita. Em 403, confira se a API 93 está na lista `api` do token.
2. **Endpoint:** use o 1. O endpoint 2 exige unidade SRO e idCorreios de sistema interno.
3. **Validação local:** a especificação exige só 1 caractere em `codigoObjeto`. Valide o formato `^[A-Z]{2}[0-9]{9}[A-Z]{2}$` antes de enviar.
4. **Sem cancelamento:** a especificação não tem endpoint para desfazer a suspensão. Peça confirmação ao usuário antes de enviar e **não teste em produção com objeto real**.
5. **Idempotência:** em falha de rede, consulte o rastreamento antes de repetir o `POST`.
6. **Acompanhamento:** `correios-eventos-rastreio.md` lista `BLQ-1`, `BLQ-5`, `BLQ-11`, `BLQ-21` e `BLQ-22` (solicitação de suspensão recebida), `BLQ-51` (entrega suspensa), `BLQ-54` (será reencaminhado) e `BLQ-61` (desbloqueado).
7. **`permiteBloqueio`:** pelo nome, indica se o evento admite suspensão. A especificação não descreve a regra.
8. **Lacunas:** não há lista de valores de `evento.tipo`, nem prazo, custo ou condições para a suspensão ser aceita.
9. **Grafia:** o campo é `idatendimento`, com "a" minúsculo.
10. **Acesso restrito (observado):** sem a API 93 no token, todos os endpoints respondem `403` `GTW-012`. Confira `token.api` antes de oferecer a suspensão ao usuário e peça a liberação aos Correios.

## 8. Uso no componente

`$correios->sroInteratividade()` (`Servicos\SroInteratividade`). Todos os métodos recebem o token como primeiro argumento.

| Endpoint | Método | Devolve |
|---|---|---|
| 1 | `suspenderEntrega($token, $codigoObjeto)` | `Respostas\SuspensaoEntrega` (`codigoObjeto`, `statusHttp`, `mensagens`, `respostaBruta()`) |
| 2 | `suspenderEntregaInterna($token, $codigoObjeto, $unidade, $idCorreios, $tipo = 1, $idAtendimento = null)` | `Respostas\SuspensaoEntrega` |
| 3 | `eventos($token)` | `list<Respostas\EventoSro>` |
| 4 | `evento($token, 'BDE', 1)` | `Respostas\EventoSro` |

- **Validação local:** o código do objeto é conferido no formato `AA123456789BR` (sem o dígito verificador) e normalizado (maiúsculas, sem espaços) antes do envio; a unidade, com 8 dígitos; o `idCorreios`, não vazio; `tipo`, positivo. `idatendimento` vazio não é enviado.
- **Sucesso:** `201` (e também `200`, por segurança). O corpo, se vier, fica em `respostaBruta()` e as mensagens em `mensagens`.
- **`EventoSro`:** `codigo` (em maiúsculas), `status` (inteiro), `descricao`, `permiteSuspensao` (`permiteBloqueio` `S`/`N` → `true`/`false`; `null` se ausente), `chave()` (`BLQ-51`) e `situacao()` pelo catálogo de eventos do componente. `evento()` aceita o status com zeros à esquerda (`'01'`), como vem da API Rastro.
- **Erros:** `403` vira `ErroAutenticacao` com a dica sobre a API 93 (`codigoErro` = `GTW-012`); `400`/`500` viram `ErroApi` com `msgs` e `causa`. Lista de eventos que não é lista, ou evento sem `codigo`, também dão `ErroApi`.
- **Log:** `idCorreios` é mascarado (ficam os 2 últimos caracteres).
- **Sem retentativa:** o componente não repete o `POST`. Em `ErroConexao`, consulte o rastreamento antes de pedir de novo.
- `SroInteratividade::API` (93) serve para `$token->permiteApi(SroInteratividade::API)`.
- Teste de integração 10d: consulta os eventos ou, sem a API 93 no token, confere o `403 GTW-012`. A suspensão não entra nos testes de integração.
