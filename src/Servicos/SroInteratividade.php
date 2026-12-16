<?php

declare(strict_types=1);

namespace MarceloFecchio\Correios\Servicos;

use MarceloFecchio\Correios\Dto\Identificadores;
use MarceloFecchio\Correios\Excecoes\ErroValidacao;
use MarceloFecchio\Correios\Http\RespostaHttp;
use MarceloFecchio\Correios\Http\TratadorErros;
use MarceloFecchio\Correios\Mapeadores\Leitor;
use MarceloFecchio\Correios\Mapeadores\SroInteratividadeMapeador;
use MarceloFecchio\Correios\Respostas\EventoSro;
use MarceloFecchio\Correios\Respostas\SuspensaoEntrega;
use MarceloFecchio\Correios\Token;
use MarceloFecchio\Correios\Utilitarios\CodigoRastreamento;

/**
 * API SRO Interatividade (93): suspensão de entrega de um objeto já postado e consulta dos eventos do SRO que a
 * admitem (`permiteBloqueio`).
 *
 * **Não há como desfazer a suspensão pela API.** Confirme com o usuário antes de chamar `suspenderEntrega()` e não
 * teste em produção com objeto real. A API é restrita: o id 93 precisa estar na lista `apis` do token
 * (`$token->permiteApi(SroInteratividade::API)`); sem ele o gateway responde 403 `GTW-012`.
 */
final class SroInteratividade extends Servico
{
    /** Id da API no token (`apis`). */
    public const int API = 93;

    private const string DICA_403 = 'A SRO Interatividade (API 93) é restrita: confira se o id 93 está na lista "apis" do token e peça a liberação aos Correios.';

    /**
     * `POST /srointeratividade/v1/suspensao/{codigoObjeto}`: pede a suspensão da entrega de um objeto do contrato
     * (cliente externo). HTTP 201 sem corpo.
     *
     * Em falha de rede (`ErroConexao`), consulte o rastreamento antes de repetir: o pedido pode ter sido registrado.
     */
    public function suspenderEntrega(Token|string $token, CodigoRastreamento|string $codigoObjeto): SuspensaoEntrega
    {
        $codigo = $this->codigo($codigoObjeto);
        $resposta = $this->chamar('POST', '/srointeratividade/v1/suspensao/' . $codigo, 'suspender entrega', $token, sucesso: [200, 201], dicas: [403 => self::DICA_403]);

        return self::suspensao($codigo, $resposta);
    }

    /**
     * `POST /srointeratividade/v1/suspensao/interno`: suspensão feita por **sistemas internos dos Correios**, com a
     * unidade SRO e o idCorreios do usuário logado. Clientes com contrato usam `suspenderEntrega()`.
     *
     * @param string  $unidade       código SRO da unidade de interface (8 dígitos)
     * @param string  $idCorreios    idCorreios do usuário logado
     * @param int     $tipo          tipo de suspensão (`evento.tipo`; a especificação não lista os valores, o exemplo é 1)
     * @param ?string $idAtendimento ticket do atendimento (SARA ou Correios Atende; só postagem à vista)
     */
    public function suspenderEntregaInterna(
        Token|string $token,
        CodigoRastreamento|string $codigoObjeto,
        string $unidade,
        string $idCorreios,
        int $tipo = 1,
        ?string $idAtendimento = null,
    ): SuspensaoEntrega {
        $codigo = $this->codigo($codigoObjeto);
        $unidade = trim($unidade);
        if (preg_match('/^\d{8}$/', $unidade) !== 1) {
            throw ErroValidacao::campo('unidade', 'informe o código SRO da unidade com 8 dígitos.');
        }
        $idCorreios = trim($idCorreios);
        if ($idCorreios === '') {
            throw ErroValidacao::campo('idCorreios', 'informe o idCorreios do usuário logado.');
        }
        if ($tipo < 1) {
            throw ErroValidacao::campo('tipo', 'o tipo de suspensão deve ser um número positivo.');
        }
        $idAtendimento = trim((string) $idAtendimento);

        $corpo = ['unidade' => $unidade, 'idCorreios' => $idCorreios];
        if ($idAtendimento !== '') {
            $corpo['idatendimento'] = $idAtendimento;   // grafia da especificação, com "a" minúsculo
        }
        $corpo['evento'] = ['tipo' => $tipo];
        $corpo['objeto'] = $codigo;

        $resposta = $this->chamar('POST', '/srointeratividade/v1/suspensao/interno', 'suspender entrega (interno)', $token, json: $corpo, sucesso: [200, 201], dicas: [403 => self::DICA_403]);

        return self::suspensao($codigo, $resposta);
    }

    /**
     * `GET /srointeratividade/v1/eventos`: eventos do SRO, com `permiteSuspensao` (`permiteBloqueio`).
     *
     * @return list<EventoSro>
     */
    public function eventos(Token|string $token): array
    {
        $resposta = $this->chamar('GET', '/srointeratividade/v1/eventos', 'consultar eventos do SRO', $token, dicas: [403 => self::DICA_403]);
        $json = $resposta->json();
        if (!is_array($json) || !array_is_list($json)) {
            throw $this->respostaSemCampo($resposta, 'lista de eventos', 'consultar eventos do SRO');
        }

        return array_map(SroInteratividadeMapeador::evento(...), Leitor::de($json)->itensRaiz());
    }

    /**
     * `GET /srointeratividade/v1/eventos/{codigo}/{status}`: um evento do SRO (ex.: `evento($token, 'BDE', 1)`).
     * Aceita o status com zeros à esquerda (`'01'`), como vem da API Rastro.
     */
    public function evento(Token|string $token, string $codigo, int|string $status): EventoSro
    {
        $codigo = strtoupper(trim($codigo));
        if (preg_match('/^[A-Z]{2,5}$/', $codigo) !== 1) {
            throw ErroValidacao::campo('codigo', sprintf('código de evento "%s" inválido: use as letras do SRO (ex.: BDE, BLQ).', $codigo));
        }
        $status = is_string($status) ? trim($status) : $status;
        if ((is_string($status) && preg_match('/^\d{1,4}$/', $status) !== 1) || (int) $status < 0) {
            throw ErroValidacao::campo('status', 'o status do evento deve ser um número inteiro não negativo.');
        }
        $status = (int) $status;

        $resposta = $this->chamar('GET', sprintf('/srointeratividade/v1/eventos/%s/%d', $codigo, $status), 'consultar evento do SRO', $token, dicas: [403 => self::DICA_403]);
        $leitor = $this->leitor($resposta);
        if ($leitor->texto('codigo') === null) {
            throw $this->respostaSemCampo($resposta, 'codigo', 'consultar evento do SRO');
        }

        return SroInteratividadeMapeador::evento($leitor);
    }

    private function codigo(CodigoRastreamento|string $codigoObjeto): string
    {
        return Identificadores::codigos([$codigoObjeto])[0] ?? throw ErroValidacao::campo('codigoObjeto', 'informe o código do objeto.');
    }

    private static function suspensao(string $codigo, RespostaHttp $resposta): SuspensaoEntrega
    {
        $json = $resposta->json();

        return new SuspensaoEntrega(
            codigoObjeto: $codigo,
            statusHttp: $resposta->status,
            mensagens: is_array($json) ? TratadorErros::mensagens($json) : [],
            bruto: is_array($json) ? $json : [],
        );
    }
}
