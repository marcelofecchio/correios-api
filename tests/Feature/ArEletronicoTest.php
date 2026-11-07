<?php

declare(strict_types=1);

use GuzzleHttp\Psr7\Response;
use MarceloFecchio\Correios\Enums\Ambiente;
use MarceloFecchio\Correios\Enums\ResultadoRastreamento;
use MarceloFecchio\Correios\Enums\SituacaoRastreamento;
use MarceloFecchio\Correios\Excecoes\ErroApi;
use MarceloFecchio\Correios\Excecoes\ErroAutenticacao;
use MarceloFecchio\Correios\Excecoes\ErroValidacao;
use MarceloFecchio\Correios\Respostas\ArEletronico;
use MarceloFecchio\Correios\Respostas\FormularioAr;
use MarceloFecchio\Correios\Utilitarios\TipoArquivo;

describe('AR Eletrônico', function (): void {
    it('consulta com HTTP Basic no host do AR Eletrônico e devolve na ordem pedida, sem repetidos', function (): void {
        $cliente = clienteMock(respostaFixture(200, 'ar_eletronico_eventos.json'));
        $lista = correiosTeste($cliente)->arEletronico()->consultarVarios(['ak 039 775 832 br', 'AB043180865BR', 'DG049186226BR', 'AB043180865BR']);
        $requisicao = ultimaRequisicao($cliente);

        expect($requisicao->getMethod())->toBe('POST')
            ->and((string) $requisicao->getUri())->toBe('https://apphom.correios.com.br/areletronico-rs/v1/ars/ultimoevento')
            ->and($requisicao->getHeaderLine('Authorization'))->toBe('Basic ' . base64_encode(CNPJ_TESTE . ':codigo-de-acesso-ficticio'))
            ->and($requisicao->getHeaderLine('Content-Type'))->toBe('application/json')
            ->and(corpoJson($requisicao))->toBe(['objetos' => ['AK039775832BR', 'AB043180865BR', 'DG049186226BR']])
            ->and(array_map(fn(ArEletronico $ar): string => $ar->codigoObjeto, $lista))->toBe(['AK039775832BR', 'AB043180865BR', 'DG049186226BR'])
            ->and(array_map(fn(ArEletronico $ar): bool => $ar->encontrado(), $lista))->toBe([false, true, false])
            ->and($lista[0]->mensagem)->toBeNull()
            ->and($lista[2]->mensagem)->toBe('Objeto não encontrado na base de dados dos Correios')
            ->and($lista[2]->tipo)->toBeNull();
    });

    it('usa o endpoint de cada resultado', function (ResultadoRastreamento $resultado, string $caminho): void {
        $cliente = clienteMock(respostaJson(200, []));
        correiosTeste($cliente)->arEletronico()->consultarVarios(['AB043180865BR'], $resultado);

        expect(ultimaRequisicao($cliente)->getUri()->getPath())->toBe('/areletronico-rs' . $caminho);
    })->with([
        [ResultadoRastreamento::Todos, '/v1/ars/eventos'],
        [ResultadoRastreamento::Primeiro, '/v1/ars/primeiroevento'],
        [ResultadoRastreamento::Ultimo, '/v1/ars/ultimoevento'],
    ]);

    it('lê os eventos, o recebimento e a imagem', function (): void {
        $cliente = clienteMock(respostaFixture(200, 'ar_eletronico_eventos.json'));
        $ar = correiosTeste($cliente)->arEletronico()->consultar('AB043180865BR');
        $entrega = $ar->eventos[1];
        $arquivo = sys_get_temp_dir() . '/ar-eletronico-teste-' . uniqid() . '.' . TipoArquivo::extensao($ar->tipoMimeImagem());
        $ar->salvarImagem($arquivo);

        expect(ultimaRequisicao($cliente)->getUri()->getPath())->toBe('/areletronico-rs/v1/ars/eventos')
            ->and($ar->tipo)->toBe('AR ELETRONICO')
            ->and($ar->eventos)->toHaveCount(2)
            ->and($entrega->tipoEvento)->toBe('BDE')
            ->and($entrega->statusEvento)->toBe('1')
            ->and($entrega->descricao)->toBe('Objeto entregue ao destinatário')
            ->and($entrega->dataHora?->format('Y-m-d H:i:s'))->toBe('2026-11-05 14:32:10')
            ->and($entrega->unidade)->toBe('CDD CENTRO')
            ->and($entrega->municipio)->toBe('SAO PAULO')
            ->and($entrega->uf)->toBe('SP')
            ->and($entrega->situacao())->toBe(SituacaoRastreamento::Entregue)
            ->and($ar->eventos[0]->situacao())->toBe(SituacaoRastreamento::SaiuParaEntrega)
            ->and($ar->eventos[0]->temRecebimento())->toBeFalse()
            ->and($ar->ultimoEvento())->toBe($entrega)
            ->and($ar->recebimento()?->nomeRecebedor)->toBe('Joao Recebedor da Silva')
            ->and($ar->recebimento()?->documentoRecebedor)->toBe('123456789')
            ->and($ar->recebimento()?->dataRecebimento?->format('d/m/Y H:i'))->toBe('05/11/2026 14:30')
            ->and($ar->temImagem())->toBeTrue()
            ->and($ar->tipoMimeImagem())->toBe('image/png')
            ->and(str_starts_with($ar->imagemBinario(), "\x89PNG"))->toBeTrue()
            ->and(base64_decode($ar->imagemBase64(), true))->toBe($ar->imagemBinario())
            ->and(file_get_contents($arquivo))->toBe($ar->imagemBinario())
            ->and($ar->respostaBruta()['imagemBase64'])->toMatch('/^\[\d+ caracteres em Base64\]$/')
            ->and($entrega->respostaBruta()['cepDestinatario'])->toBe('01001000');
        unlink($arquivo);
    });

    it('trata objeto sem AR, ausente da resposta e imagem inválida', function (): void {
        $cliente = clienteMock(respostaFixture(200, 'ar_eletronico_eventos.json'), respostaJson(200, []));
        $arEletronico = correiosTeste($cliente)->arEletronico();
        $semAr = $arEletronico->consultar('DG049186226BR');
        $ausente = $arEletronico->consultar('AB043180865BR');

        expect($semAr->encontrado())->toBeFalse()
            ->and($semAr->ultimoEvento())->toBeNull()
            ->and($semAr->recebimento())->toBeNull()
            ->and($semAr->temImagem())->toBeFalse()
            ->and(fn() => $semAr->imagemBinario())->toThrow(ErroApi::class, 'Objeto não encontrado')
            ->and($ausente->mensagem)->toBe('Objeto não retornado pela API.')
            ->and(fn() => $ausente->salvarImagem(sys_get_temp_dir() . '/nao-grava.png'))->toThrow(ErroApi::class, 'não tem imagem: Objeto não retornado')
            ->and(fn() => new ArEletronico('AB043180865BR', imagemBase64: '%%%')->imagemBinario())->toThrow(ErroApi::class, 'Base64');
    });

    it('aceita a resposta 201 com um objeto único', function (): void {
        $item = ['codigo' => 'AB043180865BR', 'imagemBase64' => '', 'eventos' => [], 'tipo' => ''];
        $ar = correiosTeste(clienteMock(respostaJson(201, $item)))->arEletronico()->consultar('AB043180865BR');

        expect($ar->codigoObjeto)->toBe('AB043180865BR')->and($ar->mensagem)->toBeNull();
    });

    it('baixa o formulário do AR em PDF, na ordem pedida', function (): void {
        $cliente = clienteMock(respostaFixture(200, 'ar_eletronico_formularios.json'));
        $lista = correiosTeste($cliente)->arEletronico()->formularios(['AB043180865BR', 'DG049186226BR', 'AK039775832BR', 'AB000000001BR']);
        $pdf = $lista[0];
        $arquivo = sys_get_temp_dir() . '/formulario-ar-teste-' . uniqid() . '.pdf';
        $pdf->salvar($arquivo);

        expect((string) ultimaRequisicao($cliente)->getUri())->toBe('https://apphom.correios.com.br/areletronico-rs/v1/ars/formularios')
            ->and(array_map(fn(FormularioAr $f): bool => $f->disponivel(), $lista))->toBe([true, false, false, false])
            ->and(str_starts_with($pdf->conteudoBinario(), '%PDF'))->toBeTrue()
            ->and($pdf->tamanhoBytes())->toBe(strlen($pdf->conteudoBinario()))
            ->and(base64_decode($pdf->conteudoBase64(), true))->toBe($pdf->conteudoBinario())
            ->and(file_get_contents($arquivo))->toBe($pdf->conteudoBinario())
            ->and($pdf->respostaBruta()['pdfBase64'])->toMatch('/^\[\d+ caracteres em Base64\]$/')
            ->and($lista[1]->mensagem)->toBe('Objeto não encontrado na base de dados dos Correios')
            ->and($lista[2]->mensagem)->toBe('Erro na consulta às informações do formulário e-AR.')
            ->and($lista[3]->mensagem)->toBe('Objeto não retornado pela API.')
            ->and(fn() => $lista[2]->conteudoBinario())->toThrow(ErroApi::class, 'formulário e-AR')
            ->and(fn() => new FormularioAr('AB043180865BR', pdfBase64: base64_encode('nao e pdf'))->conteudoBinario())->toThrow(ErroApi::class, '%PDF');
        unlink($arquivo);
    });

    it('consulta o formulário de um objeto', function (): void {
        $formulario = correiosTeste(clienteMock(respostaFixture(200, 'ar_eletronico_formularios.json')))->arEletronico()->formulario('ab043180865br');

        expect($formulario->codigoObjeto)->toBe('AB043180865BR')->and($formulario->disponivel())->toBeTrue();
    });

    it('consulta a versão do serviço com GET', function (): void {
        $versao = ['componente' => 393, 'versao' => '1.11.5', 'infraws' => '1.8.48', 'servidor' => 'areletronico-rs', 'servidorJvm' => 'areletronico-rs'];
        $cliente = clienteMock(respostaJson(200, $versao));

        expect(correiosTeste($cliente)->arEletronico()->versao())->toBe($versao)
            ->and(ultimaRequisicao($cliente)->getMethod())->toBe('GET')
            ->and((string) ultimaRequisicao($cliente)->getUri())->toBe('https://apphom.correios.com.br/areletronico-rs/v1/ars/versao');
    });

    it('valida a quantidade e o formato dos códigos antes de chamar a API', function (array $codigos, string $mensagem): void {
        $cliente = clienteMock();
        expect(fn() => correiosTeste($cliente)->arEletronico()->consultarVarios($codigos))->toThrow(ErroValidacao::class, $mensagem)
            ->and(fn() => correiosTeste($cliente)->arEletronico()->formularios($codigos))->toThrow(ErroValidacao::class, $mensagem)
            ->and($cliente->getRequests())->toBe([]);
    })->with([
        'vazia' => [['', ' '], '1 a 50'],
        'cinquenta e um' => [array_map(fn(int $i): string => sprintf('AB%09dBR', $i), range(1, 51)), '1 a 50'],
        'formato' => [['XX123'], 'fora do formato'],
    ]);

    it('recusa código vazio na consulta de um objeto', function (): void {
        correiosTeste(clienteMock())->arEletronico()->consultar(' ');
    })->throws(ErroValidacao::class, 'codigoObjeto');

    it('converte o 401 em HTML em ErroAutenticacao com a dica do Basic', function (): void {
        $html = '<html><head><title>Error</title></head><body>Unauthorized</body></html>';
        try {
            correiosTeste(clienteMock(new Response(401, ['Content-Type' => 'text/html'], $html)))->arEletronico()->consultar('AB043180865BR');
            $this->fail('Deveria lançar ErroAutenticacao');
        } catch (ErroAutenticacao $e) {
            expect($e->statusHttp)->toBe(401)
                ->and($e->getMessage())->toContain('HTTP Basic')
                ->and($e->getMessage())->not->toContain('gere um novo token')
                ->and($e->respostaBruta)->toBe($html);
        }
    });

    it('lança ErroApi se a resposta não vier em JSON', function (): void {
        correiosTeste(clienteMock(new Response(200, ['Content-Type' => 'text/plain'], 'ok')))->arEletronico()->consultar('AB043180865BR');
    })->throws(ErroApi::class, 'não veio em JSON');

    it('usa o host do ambiente ou a urlBase', function (): void {
        $cliente = clienteMock(respostaJson(200, []));
        correiosTeste($cliente, configuracaoTeste(['urlBase' => 'http://localhost:9999/']))->arEletronico()->formularios(['AB043180865BR']);

        expect((string) ultimaRequisicao($cliente)->getUri())->toBe('http://localhost:9999/areletronico-rs/v1/ars/formularios')
            ->and(Ambiente::Producao->urlArEletronico())->toBe('https://apps.correios.com.br/areletronico-rs')
            ->and(configuracaoTeste(['ambiente' => Ambiente::Producao])->urlArEletronico())->toBe('https://apps.correios.com.br/areletronico-rs');
    });

    it('mascara no log os dados pessoais achatados e omite o Base64', function (): void {
        $logger = new LoggerMemoria();
        $cliente = clienteMock(respostaFixture(200, 'ar_eletronico_eventos.json'), respostaFixture(200, 'ar_eletronico_formularios.json'));
        $correios = correiosTeste($cliente, logger: $logger);
        $correios->arEletronico()->consultar('AB043180865BR');
        $correios->arEletronico()->formulario('AB043180865BR');
        $log = $logger->tudo();

        foreach (['Joao Recebedor', '123456789', 'Maria Aparecida', 'Loja Teste', 'Praca da Se', 'Paulista', 'maria.souza', '80123456', '-23.55', 'JVBERi0', 'iVBORw0'] as $dado) {
            expect($log)->not->toContain($dado);
        }
        expect($log)->toContain('01001000')
            ->and($log)->toContain('Sao Paulo')
            ->and($log)->toContain('Objeto entregue ao destinatário')
            ->and($log)->toContain('omitido')
            ->and($log)->not->toContain('codigo-de-acesso-ficticio');
    });
});
