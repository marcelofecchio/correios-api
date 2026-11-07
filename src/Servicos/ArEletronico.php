<?php

declare(strict_types=1);

namespace MarceloFecchio\Correios\Servicos;

use MarceloFecchio\Correios\Dto\Identificadores;
use MarceloFecchio\Correios\Enums\ResultadoRastreamento;
use MarceloFecchio\Correios\Excecoes\ErroApi;
use MarceloFecchio\Correios\Excecoes\ErroValidacao;
use MarceloFecchio\Correios\Http\Requisicao;
use MarceloFecchio\Correios\Http\RespostaHttp;
use MarceloFecchio\Correios\Mapeadores\ArEletronicoMapeador;
use MarceloFecchio\Correios\Mapeadores\Leitor;
use MarceloFecchio\Correios\Respostas\ArEletronico as RespostaArEletronico;
use MarceloFecchio\Correios\Respostas\FormularioAr;
use MarceloFecchio\Correios\Utilitarios\CodigoRastreamento;

/**
 * API AR Eletrônico (392): eventos do AR e formulário em PDF, para objetos postados com AR Eletrônico.
 *
 * Diferente das demais APIs, **não usa o token**: fica fora do gateway (`apps.correios.com.br/areletronico-rs`, ou
 * `apphom` em homologação) e autentica com HTTP Basic, o mesmo usuário e código de acesso da configuração usados para
 * gerar o token (confirmado em homologação em 07/11/2026; o Bearer responde 401).
 *
 * A API devolve os itens fora da ordem pedida; os métodos devolvem na ordem dos códigos informados, sem repetidos.
 */
final class ArEletronico extends Servico
{
    /** Limite do componente por chamada: a especificação não traz limite e a resposta pode trazer imagens e PDFs. */
    public const int LIMITE_OBJETOS = 50;

    private const array CAMINHOS = [
        ResultadoRastreamento::Todos->value => '/v1/ars/eventos',
        ResultadoRastreamento::Primeiro->value => '/v1/ars/primeiroevento',
        ResultadoRastreamento::Ultimo->value => '/v1/ars/ultimoevento',
    ];

    /** AR Eletrônico de um objeto. Padrão: todos os eventos. */
    public function consultar(
        CodigoRastreamento|string $codigoObjeto,
        ResultadoRastreamento $resultado = ResultadoRastreamento::Todos,
    ): RespostaArEletronico {
        return $this->consultarVarios([$this->codigo($codigoObjeto)], $resultado)[0];
    }

    /**
     * AR Eletrônico de até 50 objetos. Padrão: só o último evento (`/v1/ars/ultimoevento`).
     *
     * @param list<CodigoRastreamento|string> $codigosObjetos
     *
     * @return list<RespostaArEletronico>
     */
    public function consultarVarios(array $codigosObjetos, ResultadoRastreamento $resultado = ResultadoRastreamento::Ultimo): array
    {
        $codigos = $this->codigos($codigosObjetos);
        $itens = $this->listar(self::CAMINHOS[$resultado->value], 'consultar AR Eletrônico', $codigos);

        $porCodigo = [];
        foreach ($itens as $item) {
            $ar = ArEletronicoMapeador::arEletronico($item);
            $porCodigo[$ar->codigoObjeto] ??= $ar;
        }

        return array_map(
            static fn(string $codigo): RespostaArEletronico => $porCodigo[$codigo] ?? new RespostaArEletronico($codigo, mensagem: 'Objeto não retornado pela API.'),
            $codigos,
        );
    }

    /** Formulário do AR em PDF de um objeto (`/v1/ars/formularios`). */
    public function formulario(CodigoRastreamento|string $codigoObjeto): FormularioAr
    {
        return $this->formularios([$this->codigo($codigoObjeto)])[0];
    }

    /**
     * Formulários do AR em PDF de até 50 objetos. Objeto sem formulário vem com `disponivel()` false.
     *
     * @param list<CodigoRastreamento|string> $codigosObjetos
     *
     * @return list<FormularioAr>
     */
    public function formularios(array $codigosObjetos): array
    {
        $codigos = $this->codigos($codigosObjetos);
        $itens = $this->listar('/v1/ars/formularios', 'obter formulário de AR', $codigos);

        $porCodigo = [];
        foreach ($itens as $item) {
            $formulario = ArEletronicoMapeador::formulario($item);
            $porCodigo[$formulario->codigoObjeto] ??= $formulario;
        }

        return array_map(
            static fn(string $codigo): FormularioAr => $porCodigo[$codigo] ?? new FormularioAr($codigo, 'Objeto não retornado pela API.'),
            $codigos,
        );
    }

    /**
     * `GET /v1/ars/versao`: versão do serviço (`componente`, `versao`, `infraws`, `servidor`, `servidorJvm`). Útil
     * para conferir as credenciais e a disponibilidade.
     *
     * @return array<mixed>
     */
    public function versao(): array
    {
        return $this->executar('GET', '/v1/ars/versao', 'consultar versão do AR Eletrônico')->jsonArray();
    }

    /**
     * @param list<string> $codigos
     *
     * @return list<Leitor>
     */
    private function listar(string $caminho, string $operacao, array $codigos): array
    {
        $resposta = $this->executar('POST', $caminho, $operacao, ['objetos' => $codigos]);
        $json = $resposta->json();
        if (!is_array($json)) {
            throw new ErroApi(sprintf('A resposta de "%s" não veio em JSON.', $operacao), $resposta->status, [], null, null, $resposta->corpo);
        }

        // A especificação declara também 201 com um objeto único
        return Leitor::de($json)->itensRaiz();
    }

    /** @param array<mixed>|null $json */
    private function executar(string $metodo, string $caminho, string $operacao, ?array $json = null): RespostaHttp
    {
        $dica = 'A API AR Eletrônico usa o usuário e o código de acesso da configuração (HTTP Basic), não o token. Confira as credenciais e se o serviço 392 está liberado no contrato.';

        return $this->http->executar(new Requisicao(
            metodo: $metodo,
            caminho: $caminho,
            operacao: $operacao,
            autorizacao: 'Basic ' . base64_encode($this->configuracao->usuario . ':' . $this->configuracao->codigoAcesso),
            json: $json,
            sucesso: [200, 201],
            dicas: [401 => $dica, 403 => $dica],
            urlBase: $this->configuracao->urlArEletronico(),
        ));
    }

    private function codigo(CodigoRastreamento|string $codigoObjeto): string
    {
        return Identificadores::codigos([$codigoObjeto])[0] ?? throw ErroValidacao::campo('codigoObjeto', 'informe o código do objeto.');
    }

    /**
     * @param array<mixed> $codigosObjetos
     *
     * @return list<string>
     */
    private function codigos(array $codigosObjetos): array
    {
        $codigos = Identificadores::codigos($codigosObjetos);
        if ($codigos === [] || count($codigos) > self::LIMITE_OBJETOS) {
            throw ErroValidacao::campo('codigosObjetos', sprintf('informe de 1 a %d códigos de objeto.', self::LIMITE_OBJETOS));
        }

        return $codigos;
    }
}
