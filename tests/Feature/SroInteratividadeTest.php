<?php

declare(strict_types=1);

use GuzzleHttp\Psr7\Response;
use MarceloFecchio\Correios\Enums\SituacaoRastreamento;
use MarceloFecchio\Correios\Excecoes\ErroApi;
use MarceloFecchio\Correios\Excecoes\ErroAutenticacao;
use MarceloFecchio\Correios\Excecoes\ErroValidacao;
use MarceloFecchio\Correios\Respostas\EventoSro;
use MarceloFecchio\Correios\Servicos\SroInteratividade;
use MarceloFecchio\Correios\Utilitarios\CodigoRastreamento;

describe('SRO Interatividade', function (): void {
    it('pede a suspensão da entrega com POST sem corpo e o token Bearer', function (): void {
        $cliente = clienteMock(new Response(201));
        $suspensao = correiosTeste($cliente)->sroInteratividade()->suspenderEntrega(tokenTeste(), 'ab 043 180 865 br');
        $requisicao = ultimaRequisicao($cliente);

        expect($requisicao->getMethod())->toBe('POST')
            ->and((string) $requisicao->getUri())->toBe('https://apihom.correios.com.br/srointeratividade/v1/suspensao/AB043180865BR')
            ->and($requisicao->getHeaderLine('Authorization'))->toBe('Bearer ' . tokenTeste()->valor)
            ->and((string) $requisicao->getBody())->toBe('')
            ->and($requisicao->hasHeader('Content-Type'))->toBeFalse()
            ->and($suspensao->codigoObjeto)->toBe('AB043180865BR')
            ->and($suspensao->statusHttp)->toBe(201)
            ->and($suspensao->mensagens)->toBe([])
            ->and($suspensao->respostaBruta())->toBe([]);
    });

    it('aceita o código como CodigoRastreamento e guarda o corpo, se a API devolver algum', function (): void {
        $corpo = ['msgs' => ['Solicitação registrada']];
        $suspensao = correiosTeste(clienteMock(respostaJson(201, $corpo)))->sroInteratividade()
            ->suspenderEntrega('token-texto', new CodigoRastreamento('AB043180865BR'));

        expect($suspensao->mensagens)->toBe(['Solicitação registrada'])
            ->and($suspensao->respostaBruta())->toBe($corpo);
    });

    it('valida o código do objeto antes de chamar a API', function (string $codigo): void {
        $cliente = clienteMock();

        expect(fn() => correiosTeste($cliente)->sroInteratividade()->suspenderEntrega(tokenTeste(), $codigo))->toThrow(ErroValidacao::class, 'codigoObjeto')
            ->and($cliente->getRequests())->toBe([]);
    })->with(['', 'AB12345BR', 'interno']);

    it('exige o token', function (): void {
        correiosTeste(clienteMock())->sroInteratividade()->suspenderEntrega(' ', 'AB043180865BR');
    })->throws(ErroValidacao::class, 'token');

    it('converte o 403 do gateway (GTW-012) em ErroAutenticacao com a dica da API 93', function (): void {
        $corpo = ['date' => '2026-12-16T14:09:35', 'method' => 'POST', 'msgs' => ['GTW-012: Acesso não autorizado. API restrita. Usuário: ' . CNPJ_TESTE . '. API: 93.'], 'path' => '/srointeratividade/v1/suspensao/AB043180865BR'];

        try {
            correiosTeste(clienteMock(respostaJson(403, $corpo)))->sroInteratividade()->suspenderEntrega(tokenTeste(), 'AB043180865BR');
            $this->fail('Deveria lançar ErroAutenticacao');
        } catch (ErroAutenticacao $e) {
            expect($e->statusHttp)->toBe(403)
                ->and($e->codigoErro)->toBe('GTW-012')
                ->and($e->getMessage())->toContain('"suspender entrega"')
                ->and($e->getMessage())->toContain('id 93 está na lista "apis"')
                ->and($e->getMessage())->not->toContain('Verifique se a API está liberada');
        }
    });

    it('converte o 400 (MessageResponse) em ErroApi', function (): void {
        $corpo = ['msgs' => ['Objeto não permite suspensão'], 'causa' => 'regra de negócio', 'method' => 'POST', 'path' => '/x'];

        try {
            correiosTeste(clienteMock(respostaJson(400, $corpo)))->sroInteratividade()->suspenderEntrega(tokenTeste(), 'AB043180865BR');
            $this->fail('Deveria lançar ErroApi');
        } catch (ErroApi $e) {
            expect($e->statusHttp)->toBe(400)
                ->and($e->mensagens)->toBe(['Objeto não permite suspensão'])
                ->and($e->causa)->toBe('regra de negócio');
        }
    });

    it('pede a suspensão interna com o corpo da especificação', function (): void {
        $cliente = clienteMock(new Response(201));
        $suspensao = correiosTeste($cliente)->sroInteratividade()->suspenderEntregaInterna(tokenTeste(), 'aa123456789br', ' 70707004 ', 'usuario.interno', 2, 'TICKET-1');
        $requisicao = ultimaRequisicao($cliente);

        expect($requisicao->getMethod())->toBe('POST')
            ->and($requisicao->getUri()->getPath())->toBe('/srointeratividade/v1/suspensao/interno')
            ->and($requisicao->getHeaderLine('Content-Type'))->toBe('application/json')
            ->and(corpoJson($requisicao))->toBe([
                'unidade' => '70707004',
                'idCorreios' => 'usuario.interno',
                'idatendimento' => 'TICKET-1',
                'evento' => ['tipo' => 2],
                'objeto' => 'AA123456789BR',
            ])
            ->and($suspensao->codigoObjeto)->toBe('AA123456789BR');
    });

    it('omite o idatendimento vazio e usa o tipo 1 por padrão', function (): void {
        $cliente = clienteMock(new Response(201));
        correiosTeste($cliente)->sroInteratividade()->suspenderEntregaInterna(tokenTeste(), 'AA123456789BR', '70707004', 'usuario.interno', idAtendimento: ' ');

        expect(corpoJson(ultimaRequisicao($cliente)))->toBe([
            'unidade' => '70707004',
            'idCorreios' => 'usuario.interno',
            'evento' => ['tipo' => 1],
            'objeto' => 'AA123456789BR',
        ]);
    });

    it('valida os dados da suspensão interna', function (string $unidade, string $idCorreios, int $tipo, string $campo): void {
        $cliente = clienteMock();

        expect(fn() => correiosTeste($cliente)->sroInteratividade()->suspenderEntregaInterna(tokenTeste(), 'AA123456789BR', $unidade, $idCorreios, $tipo))
            ->toThrow(ErroValidacao::class, $campo)
            ->and($cliente->getRequests())->toBe([]);
    })->with([
        ['7070700', 'usuario', 1, 'unidade'],
        ['7070700A', 'usuario', 1, 'unidade'],
        ['70707004', ' ', 1, 'idCorreios'],
        ['70707004', 'usuario', 0, 'tipo'],
    ]);

    it('lista os eventos do SRO', function (): void {
        $cliente = clienteMock(respostaFixture(200, 'sro_eventos.json'));
        $eventos = correiosTeste($cliente)->sroInteratividade()->eventos(tokenTeste());
        $requisicao = ultimaRequisicao($cliente);

        expect($requisicao->getMethod())->toBe('GET')
            ->and((string) $requisicao->getUri())->toBe('https://apihom.correios.com.br/srointeratividade/v1/eventos')
            ->and($eventos)->toHaveCount(4)
            ->and(array_map(fn(EventoSro $e): ?string => $e->chave(), $eventos))->toBe(['BDE-1', 'RO-1', 'BLQ-51', 'XYZ-9'])
            ->and(array_map(fn(EventoSro $e): ?bool => $e->permiteSuspensao, $eventos))->toBe([false, true, false, null])
            ->and($eventos[0]->descricao)->toBe('Objeto entregue ao destinatário')
            ->and($eventos[0]->situacao())->toBe(SituacaoRastreamento::Entregue)
            ->and($eventos[2]->codigo)->toBe('BLQ')
            ->and($eventos[2]->status)->toBe(51)
            ->and($eventos[2]->situacao(['BLQ-51' => SituacaoRastreamento::Cancelado]))->toBe(SituacaoRastreamento::Cancelado)
            ->and($eventos[3]->descricao)->toBeNull()
            ->and($eventos[3]->situacao())->toBe(SituacaoRastreamento::Desconhecida)
            ->and($eventos[1]->respostaBruta()['permiteBloqueio'])->toBe('S');
    });

    it('aceita a lista vazia e recusa resposta que não é lista', function (): void {
        expect(correiosTeste(clienteMock(respostaJson(200, [])))->sroInteratividade()->eventos(tokenTeste()))->toBe([])
            ->and(fn() => correiosTeste(clienteMock(respostaJson(200, ['codigo' => 'BDE'])))->sroInteratividade()->eventos(tokenTeste()))
            ->toThrow(ErroApi::class, 'lista de eventos')
            ->and(fn() => correiosTeste(clienteMock(respostaJson(200, ['msgs' => ['Falha interna']])))->sroInteratividade()->eventos(tokenTeste()))
            ->toThrow(ErroApi::class, 'Falha interna');
    });

    it('consulta um evento pelo código e status', function (int|string $status): void {
        $cliente = clienteMock(respostaJson(200, ['codigo' => 'BDE', 'status' => 1, 'descricao' => 'Objeto entregue ao destinatário', 'permiteBloqueio' => 'N']));
        $evento = correiosTeste($cliente)->sroInteratividade()->evento(tokenTeste(), ' bde ', $status);

        expect(ultimaRequisicao($cliente)->getUri()->getPath())->toBe('/srointeratividade/v1/eventos/BDE/1')
            ->and($evento->codigo)->toBe('BDE')
            ->and($evento->status)->toBe(1)
            ->and($evento->permiteSuspensao)->toBeFalse();
    })->with([1, '01', ' 1 ']);

    it('valida o código e o status do evento', function (string $codigo, int|string $status, string $campo): void {
        $cliente = clienteMock();

        expect(fn() => correiosTeste($cliente)->sroInteratividade()->evento(tokenTeste(), $codigo, $status))->toThrow(ErroValidacao::class, $campo)
            ->and($cliente->getRequests())->toBe([]);
    })->with([
        ['', 1, 'codigo'],
        ['B', 1, 'codigo'],
        ['BD/E', 1, 'codigo'],
        ['BDE', -1, 'status'],
        ['BDE', 'um', 'status'],
        ['BDE', '', 'status'],
    ]);

    it('recusa o evento sem código na resposta', function (): void {
        correiosTeste(clienteMock(respostaJson(200, [])))->sroInteratividade()->evento(tokenTeste(), 'BDE', 1);
    })->throws(ErroApi::class, '"codigo"');

    it('expõe o id da API para conferir no token', function (): void {
        expect(SroInteratividade::API)->toBe(93)
            ->and(tokenTeste()->permiteApi(SroInteratividade::API))->toBeFalse();
    });

    it('mascara o idCorreios no log', function (): void {
        $logger = new LoggerMemoria();
        correiosTeste(clienteMock(new Response(201)), logger: $logger)->sroInteratividade()
            ->suspenderEntregaInterna(tokenTeste(), 'AA123456789BR', '70707004', 'joao.silva');

        expect($logger->tudo())->not->toContain('joao.silva')
            ->and($logger->tudo())->toContain('********va')
            ->and($logger->tudo())->toContain('70707004');
    });
});
