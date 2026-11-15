# Logística Reversa: coleta solicitada junto com a pré-postagem e desativação do SCOL

> Comunicado dos Correios aos clientes, de 29/10/2026, recebido em 05/11/2026 e registrado no repositório em
> 15/11/2026. O texto abaixo é uma transcrição estruturada do e-mail recebido. A análise do que muda no componente
> está no fim deste arquivo.
>
> **De:** Correios – Comunicados Clientes

---

## Resumo

Os Correios passam a permitir que o cliente **prepare o envio e solicite a coleta de uma só vez**, diretamente na
Plataforma de Pré-Postagem Nacional (PPN), seja pela versão Web ou por integração via API. Com os novos canais, o
**SCOL será desativado em fevereiro de 2027**.

## Coleta junto com a pré-postagem

Ao criar uma etiqueta na **Plataforma de Pré-Postagem Nacional (PPN)**, pela **versão Web** ou por **integração via
API**, basta indicar que há necessidade de coleta. Os Correios fazem automaticamente o agendamento da retirada no
**endereço cadastrado**.

## Outros tipos de coleta

| Necessidade | Canal indicado |
|---|---|
| Coletas avulsas ou em dias e horários específicos | Plataforma **Correios Empresas** (Web e aplicativo para Android e iOS) |
| Coletas por integração | **API Coleta Interativa Externo (575)** |
| Logística Reversa em Agência ou Domiciliária | **PPN**, pela versão Web ou por integração via API |

## O que muda para quem usa o SCOL

O **Sistema de Coleta (SCOL) será desativado em fevereiro de 2027**. Até lá, a transição será gradual:

| Situação da empresa | O que acontece |
|---|---|
| Usa o SCOL regularmente | Pode continuar usando durante a transição e migrar com apoio dos Correios, até a desativação |
| Não usa o SCOL há 90 dias | O acesso será encerrado; ao tentar entrar, a empresa receberá orientações sobre os novos canais |
| Está começando agora | Já será direcionada para as novas plataformas |

> **Recomendação dos Correios:** começar a mudança desde já, para conhecer os novos canais e planejar a transição
> sem deixar tudo para a última hora.

## Dúvidas

Falar com o **representante comercial dos Correios**.

---

## Análise

### O SCOL e o que o substitui

O SCOL (Sistema de Coleta) era um sistema à parte da pré-postagem: nele se agendavam as coletas, inclusive as da
logística reversa domiciliária. O comunicado distribui as funções dele entre **três canais**, e só um deles é a
pré-postagem:

| Função do SCOL | Para onde vai | Faz parte deste componente? |
|---|---|---|
| Coleta de um objeto que já tem pré-postagem (inclusive reversa domiciliária) | **PPN**: `POST /prepostagem/v1/prepostagens` com `solicitarColeta: "S"` | Endpoint sim; o campo **ainda não** |
| Logística reversa em agência | **PPN** (`logisticaReversa: "S"`) | Sim, desde a 0.1.0 |
| Coleta avulsa, programada ou em dia e horário específicos | Correios Empresas (Web/app) ou **API Coleta Interativa Externo (575)** | Não. É outra API, sem especificação no repositório |

Ou seja, a hipótese de que "a coleta migra para o endpoint de pré-postagem" vale para a **coleta ligada a um
objeto**. A coleta avulsa (sem pré-postagem, por exemplo várias caixas num horário marcado) vai para uma API
própria, a 575.

### O que a documentação do repositório já traz

- **Especificação da Pré-postagem 2.0.32** (`doc/referencia/correios-06-...` e `correios-07-...`): o campo
  `solicitarColeta` (`S`/`N`) já existe na requisição, tanto na via síncrona quanto na assíncrona. A resposta traz:
  - `solicitarColeta`: `S` = coleta solicitada e requisitada ao serviço de coleta; `E` = coleta solicitada, mas
    **houve erro ao chamar a API de coleta**; `N` = sem coleta (padrão);
  - `nuColeta`: número da coleta;
  - `retornoIntegracao`: mensagens da integração com a API de coleta.

  O valor `E` mostra que a PPN chama a API de coleta por dentro e **cria a pré-postagem mesmo se a coleta falhar**.
  A aplicação precisa conferir esse campo, e não só o status da pré-postagem.
- **API Prazo** (`correios-05-prazo-api.md`): `GET /prazo/v1/coleta/{cep}` devolve o prazo de coleta em dias
  úteis. Não está implementado no componente.
- **Rastreamento**: os eventos de coleta (`CO-1` objeto coletado, `CO-2` coleta solicitada, `CO-5`/`CO-6` tentativas
  sem sucesso, `CO-9`/`CO-10` canceladas, `CO-13` não coletado etc.) já estão no catálogo
  (`src/Rastreamento/CatalogoEventos.php`).
- **Manual de Integração V2.4** (`doc/oficial`): não fala de coleta nem do SCOL. A única ocorrência de "575" no
  manual é um código de erro da API de manifestação, sem relação com a API Coleta Interativa.

### Impacto no componente

| Situação | O que acontece |
|---|---|
| Aplicação que usa o componente | **Nada quebra.** O componente nunca usou o SCOL |
| Logística reversa em agência (`logisticaReversa: true`) | Continua igual; é o canal que o comunicado indica |
| Logística reversa domiciliária (com coleta na casa do cliente) | **Não é possível hoje pelo componente**: `NovaPrePostagem` não tem `solicitarColeta`, e o mapeador não envia o campo (a API assume `N`) |
| Resultado da pré-postagem | Não expõe `solicitarColeta`, `nuColeta` nem `retornoIntegracao` |
| Coleta avulsa (API 575) | Fora do escopo; não há especificação da API no repositório |

### Pontos a confirmar em homologação antes de implementar

1. Se a homologação aceita `solicitarColeta: "S"` e devolve `nuColeta`, ou responde `E`.
2. Qual é o "endereço cadastrado" da coleta: o endereço do remetente da pré-postagem (o que faz sentido na reversa
   domiciliária, em que o remetente é o cliente) ou o endereço do contrato/cartão.
3. Se a coleta exige algum serviço adicional ou uma condição do contrato (o cartão precisa ter coleta habilitada).
4. Se `logisticaReversa: "S"` + `solicitarColeta: "S"` é a combinação que substitui a reversa domiciliária do SCOL.
5. Se o cancelamento da pré-postagem (`correios-13-...`) também cancela a coleta.
6. Se a API 575 aparece na lista `api` do token do cartão (`correios-01-token-api.md`), caso se queira oferecer
   coleta avulsa no futuro.
