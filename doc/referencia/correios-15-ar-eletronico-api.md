# Correios — 392 - AR Eletrônico (seção "392 - AR Eletrônico")

> Documento de referência para desenvolvimento. Gerado a partir da especificação oficial (Swagger **2.0**) `https://apps.correios.com.br/areletronico-rs/swagger.json`, carregada pelo portal Correios Web Services (produção), em 07/11/2026. As seções 1 a 5 reproduzem a especificação; a seção 6 traz orientações de implementação derivadas dela.

## 0. Resumo rápido

- **Finalidade:** Componente responsável por disponibilizar informações de Aviso de Recebimento Eletrônico do SRO. Permite consultar os eventos do AR (Aviso de Recebimento) eletrônico de uma lista de objetos — todos, apenas o primeiro ou apenas o último — e obter o **formulário do AR em PDF** (Base64).
- **URL base (produção):** `https://apps.correios.com.br/areletronico-rs` (host `apps.correios.com.br`, basePath `/areletronico-rs`, esquema `https`). Diferente das demais APIs, **não** fica em `api.correios.com.br`.
- **Homologação:** a especificação não informa. ✔ Confirmado em 07/11/2026: `https://apphom.correios.com.br/areletronico-rs`.
- **Autenticação:** a especificação **não declara** esquema de segurança. ✔ Observado em 07/11/2026: a API responde `401` com `WWW-Authenticate: Basic realm="sistemas-ect-usuarios-idcorreios-domain"` e **recusa o Bearer** da API Token. Funciona com **HTTP Basic** usando o mesmo usuário e código de acesso que geram o token (`Authorization: Basic base64(usuario:codigoAcesso)`).

> ✔ **Observado em homologação (07/11/2026, componente 393, versão 1.11.5):**
> - `GET /v1/ars/versao` → `{"componente":393,"versao":"1.11.5","infraws":"1.8.48",...}`.
> - Os itens voltam **fora da ordem pedida**; associe pelo `codigo`/`objeto`. Códigos repetidos voltam repetidos.
> - Campos sem valor vêm como **string vazia** (`"imagemBase64": ""`, `"tipo": ""`), não nulos; `mensagem` às vezes não vem.
> - Objeto sem AR: `"mensagem": "Objeto não encontrado na base de dados dos Correios"` e `eventos` vazio — inclusive para código fora do formato (`XX123`), que **não** dá HTTP 400. Alguns objetos vêm sem eventos e sem mensagem.
> - Formulário indisponível: `"mensagem": "Objeto não encontrado na base de dados dos Correios"` ou `"Erro na consulta às informações do formulário e-AR."`, sem `pdfBase64`.
> - Lista vazia → `[]`; corpo sem `objetos` → **HTTP 500** (página HTML); credencial errada → **HTTP 401** (página HTML).
> - Sem limite aparente: 1000 objetos responderam com 1000 itens. O componente limita a 50 por chamada, porque a resposta pode trazer imagens e PDFs.
> - Nenhum objeto do contrato de teste tem AR Eletrônico: eventos reais, imagem, PDF e o formato das datas ainda não foram vistos.
- **Formato:** requisições e respostas em `application/json` (também aceita/produz `application/xml`). Envie `Content-Type: application/json` e `Accept: application/json`.
- **Entrada comum:** todos os endpoints POST recebem o mesmo corpo `Cliente`: `{ "objetos": ["AA123456789BR", ...] }`.

| # | Método | Caminho | Função | Resposta 200 |
|---|---|---|---|---|
| 1 | POST | `/v1/ars/eventos` | Retorna todos os eventos dos ARs do cliente. | array<`AREletronico`> |
| 2 | POST | `/v1/ars/primeiroevento` | Retorna os primeiros eventos dos ARs do cliente. | array<`AREletronico`> |
| 3 | POST | `/v1/ars/ultimoevento` | Retorna os últimos eventos dos ARs do cliente. | array<`AREletronico`> |
| 4 | POST | `/v1/ars/formularios` | Retorna os formulários de AR para os objetos. | array<`FormularioAR`> |
| 5 | GET | `/v1/ars/versao` | Retorna a versão/release atual do recurso REST. | `Info` |

### Fluxo típico

```
1. (sem token) Authorization: Basic usuario:codigoAcesso
2. POST /v1/ars/ultimoevento   { "objetos": [...] }  → situação atual do AR de cada objeto
   (ou /v1/ars/eventos para o histórico completo; /v1/ars/primeiroevento para o primeiro evento)
3. POST /v1/ars/formularios    { "objetos": [...] }  → PDF do formulário de AR (pdfBase64) por objeto
4. Decodificar pdfBase64 e salvar/exibir o PDF
```

## 1. Endpoints

### 1.1 `POST /v1/ars/eventos`

**Retorna todos os eventos dos ARs do cliente.**

- URL: `https://apps.correios.com.br/areletronico-rs/v1/ars/eventos`
- operationId: `listaAR`
- Consome: `application/json`, `application/xml`
- Produz: `application/json`, `application/xml`
- Header: `Authorization: Basic <usuario:codigoAcesso em Base64>` · `Content-Type: application/json` · `Accept: application/json`

**Corpo da requisição** (opcional) — `Cliente`

| Campo | Tipo | Obrig. | Descrição |
|---|---|:-:|---|
| `objetos` | array<string> | ✔ | lista de objetos — Ex.: `["PL939780077BR","PL939780077BR"]` |

```http
POST https://apps.correios.com.br/areletronico-rs/v1/ars/eventos
Authorization: Basic <usuario:codigoAcesso em Base64>
Content-Type: application/json
Accept: application/json

{
  "objetos": [
    "AA123456789BR",
    "BB987654321BR"
  ]
}
```

**Respostas**

| Código | Descrição | Schema |
|---|---|---|
| `200` | successful operation | array<`AREletronico`> |
| `201` | ARs do cliente. | `AREletronico` |

Campos da resposta 200 (cada item da lista):

| Campo | Tipo | Obrig. | Descrição |
|---|---|:-:|---|
| `codigo` | string | ✔ | Código do objeto — Ex.: `XX111111111XX` |
| `imagemBase64` | string | ✔ | Imagem |
| `mensagem` | string | ✔ | Mensagem |
| `eventos` | array<`Evento`> | ✔ | Eventos |
| `eventos[].tipoEvento` | string | ✔ | Tipo do evento — Ex.: `BDE` |
| `eventos[].statusEvento` | string | ✔ | Código do status do evento — Ex.: `1` |
| `eventos[].descricaoEvento` | string | ✔ | Descrição do evento — Ex.: `Roubo a carteiro` |
| `eventos[].nomeUnidade` | string | ✔ | Nome da unidade — Ex.: `CEE SAO GONCALO` |
| `eventos[].municipio` | string | ✔ | Município — Ex.: `SAO GONCALO` |
| `eventos[].uf` | string | ✔ | UF — Ex.: `RJ` |
| `eventos[].latitude` | string | ✔ | Latitude — Ex.: `-15.74370` |
| `eventos[].longitude` | string | ✔ | Longitude — Ex.: `-47.90177` |
| `eventos[].nomeRemetente` | string | ✔ | Nome do Remetente — Ex.: `Ze pereira` |
| `eventos[].cepRemetente` | string | ✔ | Cep do Remetente — Ex.: `72000000` |
| `eventos[].logradouroRemetente` | string | ✔ | Logradouro do Remetente — Ex.: `SBN QUADRA 1 BLOCO A GER DE NEG INTERNACDEENC` |
| `eventos[].complementoRemetente` | string | ✔ | Complemento do Remetente — Ex.: `SETOR BANCARIO` |
| `eventos[].numeroRemetente` | string | ✔ | Numero do Remetente — Ex.: `12` |
| `eventos[].bairroRemetente` | string | ✔ | Bairro do Remetente — Ex.: `ASA NORTE` |
| `eventos[].cidadeRemetente` | string | ✔ | Cidade do Remetente — Ex.: `Brasilia` |
| `eventos[].ufRemetente` | string | ✔ | UF do Remetente — Ex.: `DF` |
| `eventos[].paisRemetente` | string | ✔ | Pais do Remetente — Ex.: `Brasil` |
| `eventos[].nomeDestinatario` | string | ✔ | Nome do Destinatario — Ex.: `Jean` |
| `eventos[].cepDestinatario` | string | ✔ | Cep do Destinatario — Ex.: `20040010` |
| `eventos[].logradouroDestinatario` | string | ✔ | Logradouro do Destinatario — Ex.: `Avenida Presidente Vargas` |
| `eventos[].complementoDestinatario` | string | ✔ | Complemento do Destinatario — Ex.: `ED. SAO JOAO, APTO 900` |
| `eventos[].emailDestinatario` | string | ✔ | Email do Destinatario — Ex.: `PresidenteVargas@provedor.com` |
| `eventos[].numeroDestinatario` | string | ✔ | Numero do Destinatario — Ex.: `12` |
| `eventos[].bairroDestinatario` | string | ✔ | Bairro do Destinatario — Ex.: `ASA NORTE` |
| `eventos[].cidadeDestinatario` | string | ✔ | Cidade do Destinatario — Ex.: `Brasilia` |
| `eventos[].ufDestinatario` | string | ✔ | UF do Destinatario — Ex.: `DF` |
| `eventos[].paisDestinatario` | string | ✔ | Pais do Destinatario — Ex.: `China` |
| `eventos[].nomeRecebedor` | string | ✔ | Nome do Recebedor — Ex.: `joao` |
| `eventos[].documento` | string | ✔ | Documento do recebedor — Ex.: `454545454` |
| `eventos[].matricula` | string | ✔ | Matricula empregado — Ex.: `99999999` |
| `eventos[].usuario` | string | ✔ | Usuario — Ex.: `99999999` |
| `eventos[].codigoSRO` | string | ✔ | codigoSRO — Ex.: `99999999` |
| `eventos[].dataEvento` | string | ✔ | Data do evento — Ex.: `07/11/2017 16:34:27` |
| `eventos[].dataRecebimento` | string | ✔ | Data do recebimento — Ex.: `07/11/2017 16:34:27` |
| `tipo` | string | ✔ | Tipo |

Exemplo de resposta 200 (valores de exemplo da especificação):

```json
[
  {
    "codigo": "XX111111111XX",
    "imagemBase64": "string",
    "mensagem": "string",
    "eventos": [
      {
        "tipoEvento": "BDE",
        "statusEvento": "1",
        "descricaoEvento": "Roubo a carteiro",
        "nomeUnidade": "CEE SAO GONCALO",
        "municipio": "SAO GONCALO",
        "uf": "RJ",
        "latitude": "-15.74370",
        "longitude": "-47.90177",
        "nomeRemetente": "Ze pereira",
        "cepRemetente": "72000000",
        "logradouroRemetente": "SBN QUADRA 1 BLOCO A GER DE NEG INTERNACDEENC",
        "complementoRemetente": "SETOR BANCARIO",
        "numeroRemetente": "12",
        "bairroRemetente": "ASA NORTE",
        "cidadeRemetente": "Brasilia",
        "ufRemetente": "DF",
        "paisRemetente": "Brasil",
        "nomeDestinatario": "Jean",
        "cepDestinatario": "20040010",
        "logradouroDestinatario": "Avenida Presidente Vargas",
        "complementoDestinatario": "ED. SAO JOAO, APTO 900",
        "emailDestinatario": "PresidenteVargas@provedor.com",
        "numeroDestinatario": "12",
        "bairroDestinatario": "ASA NORTE",
        "cidadeDestinatario": "Brasilia",
        "ufDestinatario": "DF",
        "paisDestinatario": "China",
        "nomeRecebedor": "joao",
        "documento": "454545454",
        "matricula": "99999999",
        "usuario": "99999999",
        "codigoSRO": "99999999",
        "dataEvento": "07/11/2017 16:34:27",
        "dataRecebimento": "07/11/2017 16:34:27"
      }
    ],
    "tipo": "string"
  }
]
```

### 1.2 `POST /v1/ars/primeiroevento`

**Retorna os primeiros eventos dos ARs do cliente.**

- URL: `https://apps.correios.com.br/areletronico-rs/v1/ars/primeiroevento`
- operationId: `listaARPrimeiro`
- Consome: `application/json`, `application/xml`
- Produz: `application/json`, `application/xml`
- Header: `Authorization: Basic <usuario:codigoAcesso em Base64>` · `Content-Type: application/json` · `Accept: application/json`

**Corpo da requisição** (opcional) — `Cliente`

| Campo | Tipo | Obrig. | Descrição |
|---|---|:-:|---|
| `objetos` | array<string> | ✔ | lista de objetos — Ex.: `["PL939780077BR","PL939780077BR"]` |

```http
POST https://apps.correios.com.br/areletronico-rs/v1/ars/primeiroevento
Authorization: Basic <usuario:codigoAcesso em Base64>
Content-Type: application/json
Accept: application/json

{
  "objetos": [
    "AA123456789BR",
    "BB987654321BR"
  ]
}
```

**Respostas**

| Código | Descrição | Schema |
|---|---|---|
| `200` | successful operation | array<`AREletronico`> |
| `201` | ARs do cliente. | `AREletronico` |

Campos da resposta 200 (cada item da lista):

| Campo | Tipo | Obrig. | Descrição |
|---|---|:-:|---|
| `codigo` | string | ✔ | Código do objeto — Ex.: `XX111111111XX` |
| `imagemBase64` | string | ✔ | Imagem |
| `mensagem` | string | ✔ | Mensagem |
| `eventos` | array<`Evento`> | ✔ | Eventos |
| `eventos[].tipoEvento` | string | ✔ | Tipo do evento — Ex.: `BDE` |
| `eventos[].statusEvento` | string | ✔ | Código do status do evento — Ex.: `1` |
| `eventos[].descricaoEvento` | string | ✔ | Descrição do evento — Ex.: `Roubo a carteiro` |
| `eventos[].nomeUnidade` | string | ✔ | Nome da unidade — Ex.: `CEE SAO GONCALO` |
| `eventos[].municipio` | string | ✔ | Município — Ex.: `SAO GONCALO` |
| `eventos[].uf` | string | ✔ | UF — Ex.: `RJ` |
| `eventos[].latitude` | string | ✔ | Latitude — Ex.: `-15.74370` |
| `eventos[].longitude` | string | ✔ | Longitude — Ex.: `-47.90177` |
| `eventos[].nomeRemetente` | string | ✔ | Nome do Remetente — Ex.: `Ze pereira` |
| `eventos[].cepRemetente` | string | ✔ | Cep do Remetente — Ex.: `72000000` |
| `eventos[].logradouroRemetente` | string | ✔ | Logradouro do Remetente — Ex.: `SBN QUADRA 1 BLOCO A GER DE NEG INTERNACDEENC` |
| `eventos[].complementoRemetente` | string | ✔ | Complemento do Remetente — Ex.: `SETOR BANCARIO` |
| `eventos[].numeroRemetente` | string | ✔ | Numero do Remetente — Ex.: `12` |
| `eventos[].bairroRemetente` | string | ✔ | Bairro do Remetente — Ex.: `ASA NORTE` |
| `eventos[].cidadeRemetente` | string | ✔ | Cidade do Remetente — Ex.: `Brasilia` |
| `eventos[].ufRemetente` | string | ✔ | UF do Remetente — Ex.: `DF` |
| `eventos[].paisRemetente` | string | ✔ | Pais do Remetente — Ex.: `Brasil` |
| `eventos[].nomeDestinatario` | string | ✔ | Nome do Destinatario — Ex.: `Jean` |
| `eventos[].cepDestinatario` | string | ✔ | Cep do Destinatario — Ex.: `20040010` |
| `eventos[].logradouroDestinatario` | string | ✔ | Logradouro do Destinatario — Ex.: `Avenida Presidente Vargas` |
| `eventos[].complementoDestinatario` | string | ✔ | Complemento do Destinatario — Ex.: `ED. SAO JOAO, APTO 900` |
| `eventos[].emailDestinatario` | string | ✔ | Email do Destinatario — Ex.: `PresidenteVargas@provedor.com` |
| `eventos[].numeroDestinatario` | string | ✔ | Numero do Destinatario — Ex.: `12` |
| `eventos[].bairroDestinatario` | string | ✔ | Bairro do Destinatario — Ex.: `ASA NORTE` |
| `eventos[].cidadeDestinatario` | string | ✔ | Cidade do Destinatario — Ex.: `Brasilia` |
| `eventos[].ufDestinatario` | string | ✔ | UF do Destinatario — Ex.: `DF` |
| `eventos[].paisDestinatario` | string | ✔ | Pais do Destinatario — Ex.: `China` |
| `eventos[].nomeRecebedor` | string | ✔ | Nome do Recebedor — Ex.: `joao` |
| `eventos[].documento` | string | ✔ | Documento do recebedor — Ex.: `454545454` |
| `eventos[].matricula` | string | ✔ | Matricula empregado — Ex.: `99999999` |
| `eventos[].usuario` | string | ✔ | Usuario — Ex.: `99999999` |
| `eventos[].codigoSRO` | string | ✔ | codigoSRO — Ex.: `99999999` |
| `eventos[].dataEvento` | string | ✔ | Data do evento — Ex.: `07/11/2017 16:34:27` |
| `eventos[].dataRecebimento` | string | ✔ | Data do recebimento — Ex.: `07/11/2017 16:34:27` |
| `tipo` | string | ✔ | Tipo |

Exemplo de resposta 200 (valores de exemplo da especificação):

```json
[
  {
    "codigo": "XX111111111XX",
    "imagemBase64": "string",
    "mensagem": "string",
    "eventos": [
      {
        "tipoEvento": "BDE",
        "statusEvento": "1",
        "descricaoEvento": "Roubo a carteiro",
        "nomeUnidade": "CEE SAO GONCALO",
        "municipio": "SAO GONCALO",
        "uf": "RJ",
        "latitude": "-15.74370",
        "longitude": "-47.90177",
        "nomeRemetente": "Ze pereira",
        "cepRemetente": "72000000",
        "logradouroRemetente": "SBN QUADRA 1 BLOCO A GER DE NEG INTERNACDEENC",
        "complementoRemetente": "SETOR BANCARIO",
        "numeroRemetente": "12",
        "bairroRemetente": "ASA NORTE",
        "cidadeRemetente": "Brasilia",
        "ufRemetente": "DF",
        "paisRemetente": "Brasil",
        "nomeDestinatario": "Jean",
        "cepDestinatario": "20040010",
        "logradouroDestinatario": "Avenida Presidente Vargas",
        "complementoDestinatario": "ED. SAO JOAO, APTO 900",
        "emailDestinatario": "PresidenteVargas@provedor.com",
        "numeroDestinatario": "12",
        "bairroDestinatario": "ASA NORTE",
        "cidadeDestinatario": "Brasilia",
        "ufDestinatario": "DF",
        "paisDestinatario": "China",
        "nomeRecebedor": "joao",
        "documento": "454545454",
        "matricula": "99999999",
        "usuario": "99999999",
        "codigoSRO": "99999999",
        "dataEvento": "07/11/2017 16:34:27",
        "dataRecebimento": "07/11/2017 16:34:27"
      }
    ],
    "tipo": "string"
  }
]
```

### 1.3 `POST /v1/ars/ultimoevento`

**Retorna os últimos eventos dos ARs do cliente.**

- URL: `https://apps.correios.com.br/areletronico-rs/v1/ars/ultimoevento`
- operationId: `listaARUltimo`
- Consome: `application/json`, `application/xml`
- Produz: `application/json`, `application/xml`
- Header: `Authorization: Basic <usuario:codigoAcesso em Base64>` · `Content-Type: application/json` · `Accept: application/json`

**Corpo da requisição** (opcional) — `Cliente`

| Campo | Tipo | Obrig. | Descrição |
|---|---|:-:|---|
| `objetos` | array<string> | ✔ | lista de objetos — Ex.: `["PL939780077BR","PL939780077BR"]` |

```http
POST https://apps.correios.com.br/areletronico-rs/v1/ars/ultimoevento
Authorization: Basic <usuario:codigoAcesso em Base64>
Content-Type: application/json
Accept: application/json

{
  "objetos": [
    "AA123456789BR",
    "BB987654321BR"
  ]
}
```

**Respostas**

| Código | Descrição | Schema |
|---|---|---|
| `200` | successful operation | array<`AREletronico`> |
| `201` | ARs do cliente. | `AREletronico` |

Campos da resposta 200 (cada item da lista):

| Campo | Tipo | Obrig. | Descrição |
|---|---|:-:|---|
| `codigo` | string | ✔ | Código do objeto — Ex.: `XX111111111XX` |
| `imagemBase64` | string | ✔ | Imagem |
| `mensagem` | string | ✔ | Mensagem |
| `eventos` | array<`Evento`> | ✔ | Eventos |
| `eventos[].tipoEvento` | string | ✔ | Tipo do evento — Ex.: `BDE` |
| `eventos[].statusEvento` | string | ✔ | Código do status do evento — Ex.: `1` |
| `eventos[].descricaoEvento` | string | ✔ | Descrição do evento — Ex.: `Roubo a carteiro` |
| `eventos[].nomeUnidade` | string | ✔ | Nome da unidade — Ex.: `CEE SAO GONCALO` |
| `eventos[].municipio` | string | ✔ | Município — Ex.: `SAO GONCALO` |
| `eventos[].uf` | string | ✔ | UF — Ex.: `RJ` |
| `eventos[].latitude` | string | ✔ | Latitude — Ex.: `-15.74370` |
| `eventos[].longitude` | string | ✔ | Longitude — Ex.: `-47.90177` |
| `eventos[].nomeRemetente` | string | ✔ | Nome do Remetente — Ex.: `Ze pereira` |
| `eventos[].cepRemetente` | string | ✔ | Cep do Remetente — Ex.: `72000000` |
| `eventos[].logradouroRemetente` | string | ✔ | Logradouro do Remetente — Ex.: `SBN QUADRA 1 BLOCO A GER DE NEG INTERNACDEENC` |
| `eventos[].complementoRemetente` | string | ✔ | Complemento do Remetente — Ex.: `SETOR BANCARIO` |
| `eventos[].numeroRemetente` | string | ✔ | Numero do Remetente — Ex.: `12` |
| `eventos[].bairroRemetente` | string | ✔ | Bairro do Remetente — Ex.: `ASA NORTE` |
| `eventos[].cidadeRemetente` | string | ✔ | Cidade do Remetente — Ex.: `Brasilia` |
| `eventos[].ufRemetente` | string | ✔ | UF do Remetente — Ex.: `DF` |
| `eventos[].paisRemetente` | string | ✔ | Pais do Remetente — Ex.: `Brasil` |
| `eventos[].nomeDestinatario` | string | ✔ | Nome do Destinatario — Ex.: `Jean` |
| `eventos[].cepDestinatario` | string | ✔ | Cep do Destinatario — Ex.: `20040010` |
| `eventos[].logradouroDestinatario` | string | ✔ | Logradouro do Destinatario — Ex.: `Avenida Presidente Vargas` |
| `eventos[].complementoDestinatario` | string | ✔ | Complemento do Destinatario — Ex.: `ED. SAO JOAO, APTO 900` |
| `eventos[].emailDestinatario` | string | ✔ | Email do Destinatario — Ex.: `PresidenteVargas@provedor.com` |
| `eventos[].numeroDestinatario` | string | ✔ | Numero do Destinatario — Ex.: `12` |
| `eventos[].bairroDestinatario` | string | ✔ | Bairro do Destinatario — Ex.: `ASA NORTE` |
| `eventos[].cidadeDestinatario` | string | ✔ | Cidade do Destinatario — Ex.: `Brasilia` |
| `eventos[].ufDestinatario` | string | ✔ | UF do Destinatario — Ex.: `DF` |
| `eventos[].paisDestinatario` | string | ✔ | Pais do Destinatario — Ex.: `China` |
| `eventos[].nomeRecebedor` | string | ✔ | Nome do Recebedor — Ex.: `joao` |
| `eventos[].documento` | string | ✔ | Documento do recebedor — Ex.: `454545454` |
| `eventos[].matricula` | string | ✔ | Matricula empregado — Ex.: `99999999` |
| `eventos[].usuario` | string | ✔ | Usuario — Ex.: `99999999` |
| `eventos[].codigoSRO` | string | ✔ | codigoSRO — Ex.: `99999999` |
| `eventos[].dataEvento` | string | ✔ | Data do evento — Ex.: `07/11/2017 16:34:27` |
| `eventos[].dataRecebimento` | string | ✔ | Data do recebimento — Ex.: `07/11/2017 16:34:27` |
| `tipo` | string | ✔ | Tipo |

Exemplo de resposta 200 (valores de exemplo da especificação):

```json
[
  {
    "codigo": "XX111111111XX",
    "imagemBase64": "string",
    "mensagem": "string",
    "eventos": [
      {
        "tipoEvento": "BDE",
        "statusEvento": "1",
        "descricaoEvento": "Roubo a carteiro",
        "nomeUnidade": "CEE SAO GONCALO",
        "municipio": "SAO GONCALO",
        "uf": "RJ",
        "latitude": "-15.74370",
        "longitude": "-47.90177",
        "nomeRemetente": "Ze pereira",
        "cepRemetente": "72000000",
        "logradouroRemetente": "SBN QUADRA 1 BLOCO A GER DE NEG INTERNACDEENC",
        "complementoRemetente": "SETOR BANCARIO",
        "numeroRemetente": "12",
        "bairroRemetente": "ASA NORTE",
        "cidadeRemetente": "Brasilia",
        "ufRemetente": "DF",
        "paisRemetente": "Brasil",
        "nomeDestinatario": "Jean",
        "cepDestinatario": "20040010",
        "logradouroDestinatario": "Avenida Presidente Vargas",
        "complementoDestinatario": "ED. SAO JOAO, APTO 900",
        "emailDestinatario": "PresidenteVargas@provedor.com",
        "numeroDestinatario": "12",
        "bairroDestinatario": "ASA NORTE",
        "cidadeDestinatario": "Brasilia",
        "ufDestinatario": "DF",
        "paisDestinatario": "China",
        "nomeRecebedor": "joao",
        "documento": "454545454",
        "matricula": "99999999",
        "usuario": "99999999",
        "codigoSRO": "99999999",
        "dataEvento": "07/11/2017 16:34:27",
        "dataRecebimento": "07/11/2017 16:34:27"
      }
    ],
    "tipo": "string"
  }
]
```

### 1.4 `POST /v1/ars/formularios`

**Retorna os formulários de AR para os objetos.**

- URL: `https://apps.correios.com.br/areletronico-rs/v1/ars/formularios`
- operationId: `listarFormulariosAR`
- Consome: `application/json`, `application/xml`
- Produz: `application/json`, `application/xml`
- Header: `Authorization: Basic <usuario:codigoAcesso em Base64>` · `Content-Type: application/json` · `Accept: application/json`

**Corpo da requisição** (opcional) — `Cliente`

| Campo | Tipo | Obrig. | Descrição |
|---|---|:-:|---|
| `objetos` | array<string> | ✔ | lista de objetos — Ex.: `["PL939780077BR","PL939780077BR"]` |

```http
POST https://apps.correios.com.br/areletronico-rs/v1/ars/formularios
Authorization: Basic <usuario:codigoAcesso em Base64>
Content-Type: application/json
Accept: application/json

{
  "objetos": [
    "AA123456789BR",
    "BB987654321BR"
  ]
}
```

**Respostas**

| Código | Descrição | Schema |
|---|---|---|
| `200` | successful operation | array<`FormularioAR`> |
| `201` | Formulário de AR. | `FormularioAR` |

Campos da resposta 200 (cada item da lista):

| Campo | Tipo | Obrig. | Descrição |
|---|---|:-:|---|
| `objeto` | string |  | Código de rastreamento do objeto — Ex.: `PL939780077BR` |
| `mensagem` | string |  | Mensagem em caso de erro ao consultar o objeto — Ex.: `Imagem não localizada para o objeto` |
| `pdfBase64` | string |  | String contendo o array de bytes (no formato Base64) representando o arquivo PDF — Ex.: `JVBERi0xLjUKJeLjz9MKNCAwIG9iago8PC9Db2xvclNwYWNlL0RldmljZUdy` |

Exemplo de resposta 200 (valores de exemplo da especificação):

```json
[
  {
    "objeto": "PL939780077BR",
    "mensagem": "Imagem não localizada para o objeto",
    "pdfBase64": "JVBERi0xLjUKJeLjz9MKNCAwIG9iago8PC9Db2xvclNwYWNlL0RldmljZUdy"
  }
]
```

### 1.5 `GET /v1/ars/versao`

**Retorna a versão/release atual do recurso REST.**

- URL: `https://apps.correios.com.br/areletronico-rs/v1/ars/versao`
- operationId: `getVersao`
- Produz: `application/json`, `application/xml`
- Header: `Authorization: Basic <usuario:codigoAcesso em Base64>` · `Accept: application/json`

**Corpo da requisição:** nenhum.

```http
GET https://apps.correios.com.br/areletronico-rs/v1/ars/versao
Accept: application/json
```

**Respostas**

| Código | Descrição | Schema |
|---|---|---|
| `200` | successful operation | `Info` |

Campos da resposta 200:

| Campo | Tipo | Obrig. | Descrição |
|---|---|:-:|---|
| `componente` | integer (int32) |  | Código do componente |
| `versao` | string |  | versão do componente |
| `infraws` | string |  | Versão do infraws |
| `servidor` | string |  | Servidor |
| `servidorJvm` | string |  | JVM Servidor |

Exemplo de resposta 200 (valores de exemplo da especificação):

```json
{
  "componente": 0,
  "versao": "string",
  "infraws": "string",
  "servidor": "string",
  "servidorJvm": "string"
}
```

> **Códigos 200 × 201:** a especificação declara `200` (lista) e também `201` (objeto único) para os POST. Trate qualquer `2xx` como sucesso e aceite tanto lista quanto objeto único na resposta.

## 2. Definições (schemas)

### `Info`

| Campo | Tipo | Obrig. | Descrição |
|---|---|:-:|---|
| `componente` | integer (int32) |  | Código do componente |
| `versao` | string |  | versão do componente |
| `infraws` | string |  | Versão do infraws |
| `servidor` | string |  | Servidor |
| `servidorJvm` | string |  | JVM Servidor |

### `AREletronico` (XML: `<objeto>`)

| Campo | Tipo | Obrig. | Descrição |
|---|---|:-:|---|
| `codigo` | string | ✔ | Código do objeto — Ex.: `XX111111111XX` |
| `imagemBase64` | string | ✔ | Imagem |
| `mensagem` | string | ✔ | Mensagem |
| `eventos` | array<`Evento`> | ✔ | Eventos |
| `tipo` | string | ✔ | Tipo |

### `Evento`

| Campo | Tipo | Obrig. | Descrição |
|---|---|:-:|---|
| `tipoEvento` | string | ✔ | Tipo do evento — Ex.: `BDE` |
| `statusEvento` | string | ✔ | Código do status do evento — Ex.: `1` |
| `descricaoEvento` | string | ✔ | Descrição do evento — Ex.: `Roubo a carteiro` |
| `nomeUnidade` | string | ✔ | Nome da unidade — Ex.: `CEE SAO GONCALO` |
| `municipio` | string | ✔ | Município — Ex.: `SAO GONCALO` |
| `uf` | string | ✔ | UF — Ex.: `RJ` |
| `latitude` | string | ✔ | Latitude — Ex.: `-15.74370` |
| `longitude` | string | ✔ | Longitude — Ex.: `-47.90177` |
| `nomeRemetente` | string | ✔ | Nome do Remetente — Ex.: `Ze pereira` |
| `cepRemetente` | string | ✔ | Cep do Remetente — Ex.: `72000000` |
| `logradouroRemetente` | string | ✔ | Logradouro do Remetente — Ex.: `SBN QUADRA 1 BLOCO A GER DE NEG INTERNACDEENC` |
| `complementoRemetente` | string | ✔ | Complemento do Remetente — Ex.: `SETOR BANCARIO` |
| `numeroRemetente` | string | ✔ | Numero do Remetente — Ex.: `12` |
| `bairroRemetente` | string | ✔ | Bairro do Remetente — Ex.: `ASA NORTE` |
| `cidadeRemetente` | string | ✔ | Cidade do Remetente — Ex.: `Brasilia` |
| `ufRemetente` | string | ✔ | UF do Remetente — Ex.: `DF` |
| `paisRemetente` | string | ✔ | Pais do Remetente — Ex.: `Brasil` |
| `nomeDestinatario` | string | ✔ | Nome do Destinatario — Ex.: `Jean` |
| `cepDestinatario` | string | ✔ | Cep do Destinatario — Ex.: `20040010` |
| `logradouroDestinatario` | string | ✔ | Logradouro do Destinatario — Ex.: `Avenida Presidente Vargas` |
| `complementoDestinatario` | string | ✔ | Complemento do Destinatario — Ex.: `ED. SAO JOAO, APTO 900` |
| `emailDestinatario` | string | ✔ | Email do Destinatario — Ex.: `PresidenteVargas@provedor.com` |
| `numeroDestinatario` | string | ✔ | Numero do Destinatario — Ex.: `12` |
| `bairroDestinatario` | string | ✔ | Bairro do Destinatario — Ex.: `ASA NORTE` |
| `cidadeDestinatario` | string | ✔ | Cidade do Destinatario — Ex.: `Brasilia` |
| `ufDestinatario` | string | ✔ | UF do Destinatario — Ex.: `DF` |
| `paisDestinatario` | string | ✔ | Pais do Destinatario — Ex.: `China` |
| `nomeRecebedor` | string | ✔ | Nome do Recebedor — Ex.: `joao` |
| `documento` | string | ✔ | Documento do recebedor — Ex.: `454545454` |
| `matricula` | string | ✔ | Matricula empregado — Ex.: `99999999` |
| `usuario` | string | ✔ | Usuario — Ex.: `99999999` |
| `codigoSRO` | string | ✔ | codigoSRO — Ex.: `99999999` |
| `dataEvento` | string | ✔ | Data do evento — Ex.: `07/11/2017 16:34:27` |
| `dataRecebimento` | string | ✔ | Data do recebimento — Ex.: `07/11/2017 16:34:27` |

### `Cliente`

| Campo | Tipo | Obrig. | Descrição |
|---|---|:-:|---|
| `objetos` | array<string> | ✔ | lista de objetos — Ex.: `["PL939780077BR","PL939780077BR"]` |

### `FormularioAR`

| Campo | Tipo | Obrig. | Descrição |
|---|---|:-:|---|
| `objeto` | string |  | Código de rastreamento do objeto — Ex.: `PL939780077BR` |
| `mensagem` | string |  | Mensagem em caso de erro ao consultar o objeto — Ex.: `Imagem não localizada para o objeto` |
| `pdfBase64` | string |  | String contendo o array de bytes (no formato Base64) representando o arquivo PDF — Ex.: `JVBERi0xLjUKJeLjz9MKNCAwIG9iago8PC9Db2xvclNwYWNlL0RldmljZUdy` |

## 3. Códigos HTTP

| Código | Significado |
|---|---|
| `200` / `201` | Consulta realizada (declarados na especificação). |
| `400` | Requisição inválida (ex.: lista vazia, código de objeto fora do padrão) — esperado, não declarado na especificação. |
| `401` / `403` | Token ausente/inválido ou sem permissão para o serviço — esperado, não declarado. |
| `500` | Erro interno dos Correios. |

## 4. JSON Schema completo (referências expandidas)

### `Cliente`

```json
{
  "title": "Cliente",
  "type": "object",
  "required": [
    "objetos"
  ],
  "properties": {
    "objetos": {
      "type": "array",
      "example": "[\"PL939780077BR\",\"PL939780077BR\"]",
      "xml": {
        "wrapped": true
      },
      "description": "lista de objetos",
      "items": {
        "type": "string",
        "xml": {
          "name": "objeto"
        }
      }
    }
  }
}
```

### `AREletronico`

```json
{
  "title": "AREletronico",
  "type": "object",
  "required": [
    "codigo",
    "eventos",
    "imagemBase64",
    "mensagem",
    "tipo"
  ],
  "properties": {
    "codigo": {
      "type": "string",
      "example": "XX111111111XX",
      "description": "Código do objeto"
    },
    "imagemBase64": {
      "type": "string",
      "description": "Imagem"
    },
    "mensagem": {
      "type": "string",
      "description": "Mensagem"
    },
    "eventos": {
      "type": "array",
      "description": "Eventos",
      "items": {
        "title": "Evento",
        "type": "object",
        "required": [
          "bairroDestinatario",
          "bairroRemetente",
          "cepDestinatario",
          "cepRemetente",
          "cidadeDestinatario",
          "cidadeRemetente",
          "codigoSRO",
          "complementoDestinatario",
          "complementoRemetente",
          "dataEvento",
          "dataRecebimento",
          "descricaoEvento",
          "documento",
          "emailDestinatario",
          "latitude",
          "logradouroDestinatario",
          "logradouroRemetente",
          "longitude",
          "matricula",
          "municipio",
          "nomeDestinatario",
          "nomeRecebedor",
          "nomeRemetente",
          "nomeUnidade",
          "numeroDestinatario",
          "numeroRemetente",
          "paisDestinatario",
          "paisRemetente",
          "statusEvento",
          "tipoEvento",
          "uf",
          "ufDestinatario",
          "ufRemetente",
          "usuario"
        ],
        "properties": {
          "tipoEvento": {
            "type": "string",
            "example": "BDE",
            "description": "Tipo do evento"
          },
          "statusEvento": {
            "type": "string",
            "example": "1",
            "description": "Código do status do evento"
          },
          "descricaoEvento": {
            "type": "string",
            "example": "Roubo a carteiro",
            "description": "Descrição do evento"
          },
          "nomeUnidade": {
            "type": "string",
            "example": "CEE SAO GONCALO",
            "description": "Nome da unidade"
          },
          "municipio": {
            "type": "string",
            "example": "SAO GONCALO",
            "description": "Município"
          },
          "uf": {
            "type": "string",
            "example": "RJ",
            "description": "UF"
          },
          "latitude": {
            "type": "string",
            "example": "-15.74370",
            "description": "Latitude"
          },
          "longitude": {
            "type": "string",
            "example": "-47.90177",
            "description": "Longitude"
          },
          "nomeRemetente": {
            "type": "string",
            "example": "Ze pereira",
            "description": "Nome do Remetente"
          },
          "cepRemetente": {
            "type": "string",
            "example": "72000000",
            "description": "Cep do Remetente"
          },
          "logradouroRemetente": {
            "type": "string",
            "example": "SBN QUADRA 1 BLOCO A GER DE NEG INTERNACDEENC",
            "description": "Logradouro do Remetente"
          },
          "complementoRemetente": {
            "type": "string",
            "example": "SETOR BANCARIO",
            "description": "Complemento do Remetente"
          },
          "numeroRemetente": {
            "type": "string",
            "example": "12",
            "description": "Numero do Remetente"
          },
          "bairroRemetente": {
            "type": "string",
            "example": "ASA NORTE",
            "description": "Bairro do Remetente"
          },
          "cidadeRemetente": {
            "type": "string",
            "example": "Brasilia",
            "description": "Cidade do Remetente"
          },
          "ufRemetente": {
            "type": "string",
            "example": "DF",
            "description": "UF do Remetente"
          },
          "paisRemetente": {
            "type": "string",
            "example": "Brasil",
            "description": "Pais do Remetente"
          },
          "nomeDestinatario": {
            "type": "string",
            "example": "Jean",
            "description": "Nome do Destinatario"
          },
          "cepDestinatario": {
            "type": "string",
            "example": "20040010",
            "description": "Cep do Destinatario"
          },
          "logradouroDestinatario": {
            "type": "string",
            "example": "Avenida Presidente Vargas",
            "description": "Logradouro do Destinatario"
          },
          "complementoDestinatario": {
            "type": "string",
            "example": "ED. SAO JOAO, APTO 900",
            "description": "Complemento do Destinatario"
          },
          "emailDestinatario": {
            "type": "string",
            "example": "PresidenteVargas@provedor.com",
            "description": "Email do Destinatario"
          },
          "numeroDestinatario": {
            "type": "string",
            "example": "12",
            "description": "Numero do Destinatario"
          },
          "bairroDestinatario": {
            "type": "string",
            "example": "ASA NORTE",
            "description": "Bairro do Destinatario"
          },
          "cidadeDestinatario": {
            "type": "string",
            "example": "Brasilia",
            "description": "Cidade do Destinatario"
          },
          "ufDestinatario": {
            "type": "string",
            "example": "DF",
            "description": "UF do Destinatario"
          },
          "paisDestinatario": {
            "type": "string",
            "example": "China",
            "description": "Pais do Destinatario"
          },
          "nomeRecebedor": {
            "type": "string",
            "example": "joao",
            "description": "Nome do Recebedor"
          },
          "documento": {
            "type": "string",
            "example": "454545454",
            "description": "Documento do recebedor"
          },
          "matricula": {
            "type": "string",
            "example": "99999999",
            "description": "Matricula empregado"
          },
          "usuario": {
            "type": "string",
            "example": "99999999",
            "description": "Usuario"
          },
          "codigoSRO": {
            "type": "string",
            "example": "99999999",
            "description": "codigoSRO"
          },
          "dataEvento": {
            "type": "string",
            "example": "07/11/2017 16:34:27",
            "description": "Data do evento"
          },
          "dataRecebimento": {
            "type": "string",
            "example": "07/11/2017 16:34:27",
            "xml": {
              "name": "dataEvento"
            },
            "description": "Data do recebimento"
          }
        }
      }
    },
    "tipo": {
      "type": "string",
      "description": "Tipo"
    }
  },
  "xml": {
    "name": "objeto"
  }
}
```

### `FormularioAR`

```json
{
  "title": "FormularioAR",
  "type": "object",
  "properties": {
    "objeto": {
      "type": "string",
      "example": "PL939780077BR",
      "description": "Código de rastreamento do objeto"
    },
    "mensagem": {
      "type": "string",
      "example": "Imagem não localizada para o objeto",
      "description": "Mensagem em caso de erro ao consultar o objeto"
    },
    "pdfBase64": {
      "type": "string",
      "example": "JVBERi0xLjUKJeLjz9MKNCAwIG9iago8PC9Db2xvclNwYWNlL0RldmljZUdy",
      "description": "String contendo o array de bytes (no formato Base64) representando o arquivo PDF"
    }
  }
}
```

### `Info`

```json
{
  "title": "Info",
  "type": "object",
  "properties": {
    "componente": {
      "type": "integer",
      "format": "int32",
      "description": "Código do componente"
    },
    "versao": {
      "type": "string",
      "description": "versão do componente"
    },
    "infraws": {
      "type": "string",
      "description": "Versão do infraws"
    },
    "servidor": {
      "type": "string",
      "description": "Servidor"
    },
    "servidorJvm": {
      "type": "string",
      "description": "JVM Servidor"
    }
  }
}
```

## 5. Observações sobre a especificação

- É **Swagger 2.0** (não OpenAPI 3) e está hospedada fora do domínio `api.correios.com.br`.
- Não declara `securityDefinitions` nem respostas de erro.
- Em `Evento`, praticamente todos os campos aparecem como obrigatórios e todos são `string` (inclusive `latitude`, `longitude`, `statusEvento` e datas). Trate valores ausentes/vazios de forma defensiva.
- O formato das datas (`dataEvento`, `dataRecebimento`) não é especificado — confirme com uma resposta real.
- `AREletronico.imagemBase64` traz a imagem do AR (quando houver); `FormularioAR.pdfBase64` traz o formulário em PDF; ambos em Base64.

## 6. Orientações de implementação

1. **Autenticação:** ✔ HTTP Basic com usuário e código de acesso (os mesmos da API Token). O Bearer não é aceito. Em 401, confira as credenciais e se o serviço 392 está liberado no contrato.
2. **URL configurável:** guarde a URL base desta API separada das demais (`https://apps.correios.com.br/areletronico-rs`), pois o host é diferente.
3. **Escolha do endpoint:** status atual → `/v1/ars/ultimoevento`; histórico → `/v1/ars/eventos`; data de origem do AR → `/v1/ars/primeiroevento`; comprovante para arquivo/impressão → `/v1/ars/formularios`.
4. **Lista de objetos:** valide cada código (13 caracteres: 2 letras + 9 dígitos + 2 letras, maiúsculas) e remova duplicados antes de enviar. A especificação não informa limite de itens — envie em blocos (ex.: 50) até confirmar o limite real.
5. **Resultado por objeto:** a resposta vem item a item; use `codigo`/`objeto` para associar ao seu registro e verifique `mensagem` (ex.: "Imagem não localizada para o objeto") — um item com mensagem de erro não invalida os demais.
6. **Base64:** decodifique `pdfBase64` e salve como `.pdf` (ou ofereça download); `imagemBase64` pode ser salvo como imagem. Respostas com Base64 são grandes — evite logar o conteúdo completo e grave o arquivo em disco/armazenamento, não no banco como texto.
7. **Dados do recebedor:** `nomeRecebedor`, `documento` e `dataRecebimento` em `eventos` comprovam a entrega — guarde-os vinculados ao objeto. Atenção à LGPD: são dados pessoais.
8. **Frequência:** AR muda pouco depois da entrega — consulte até obter o recebimento e então pare; arquive o PDF uma única vez.
9. **`/v1/ars/versao`:** útil como verificação de saúde (health check) da API.
10. **Integração com SRO Rastro:** a API SRO Rastro também possui `GET /v1/ar-digital` (imagem do AR Digital); esta API (AR Eletrônico) é a específica do serviço 392 — use a que corresponde ao serviço contratado.
