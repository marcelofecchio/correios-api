<?php

declare(strict_types=1);

namespace MarceloFecchio\Correios\Http;

/**
 * Remove dados sensíveis antes de registrar requisições e respostas no log.
 *
 * - token e credenciais: substituídos por `***`;
 * - CPF/CNPJ, documentos e `idCorreios`: só os 2 últimos caracteres ficam visíveis;
 * - dados pessoais: dentro de `remetente`, `destinatario`, `recebedor` e `entregadorExterno` só ficam CEP, cidade,
 *   UF, país e região (nome, endereço, telefones e e-mail viram `***`); e-mail, telefones, coordenadas, comentários e
 *   observações do destinatário viram `***` em qualquer lugar;
 * - campos achatados de pessoa (`nomeRecebedor`, `logradouroDestinatario`, `emailDestinatario`...): mesmo critério,
 *   só ficam CEP, cidade, UF e país;
 * - conteúdo Base64 de rótulos, DACE (`dados`), AR Digital e AR Eletrônico (`imagemBase64`, `pdfBase64`): omitido,
 *   fica só o tamanho.
 *
 * @internal
 */
final class MascaradorLog
{
    private const array CHAVES_SEGREDO = ['token', 'codigoacesso', 'codigo_acesso', 'senha', 'password', 'authorization'];
    private const array CHAVES_DOCUMENTO = ['cpfcnpj', 'cpf', 'cnpj', 'documento', 'numeroexternocliente', 'usuario', 'idcorreios'];
    private const array CHAVES_CONTEUDO = ['dados', 'imagembase64', 'pdfbase64'];
    private const array CHAVES_PESSOA = ['remetente', 'destinatario', 'recebedor', 'entregadorexterno'];
    private const array CHAVES_PESSOAIS = ['email', 'telefone', 'celular', 'dddtelefone', 'dddcelular', 'telefones', 'latitude', 'longitude', 'comentario', 'obs', 'entregador', 'carteiro', 'matricula'];
    private const array CHAVES_LOCALIDADE = ['cep', 'cidade', 'uf', 'pais', 'regiao'];

    private function __construct() {}

    public static function corpo(string $corpo): string
    {
        $json = json_decode($corpo, true);
        if (!is_array($json)) {
            return self::texto(mb_substr($corpo, 0, 2000));
        }

        return (string) json_encode(self::array($json), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }

    /**
     * @param array<mixed> $dados
     *
     * @return array<mixed>
     */
    public static function array(array $dados, bool $pessoa = false): array
    {
        $resultado = [];
        foreach ($dados as $chave => $valor) {
            $nome = strtolower((string) $chave);
            $resultado[$chave] = match (true) {
                in_array($nome, self::CHAVES_SEGREDO, true) => '***',
                in_array($nome, self::CHAVES_PESSOAIS, true) && $valor !== null => '***',
                in_array($nome, self::CHAVES_PESSOA, true) && is_array($valor) => self::array($valor, true),
                self::campoDePessoa($nome) && is_scalar($valor) => '***',
                in_array($nome, self::CHAVES_CONTEUDO, true) && is_string($valor) => sprintf('[omitido: %d caracteres]', strlen($valor)),
                in_array($nome, self::CHAVES_DOCUMENTO, true) && is_scalar($valor) => self::documento((string) $valor),
                is_array($valor) => self::array($valor, $pessoa),
                $pessoa && is_string($chave) && !in_array($nome, self::CHAVES_LOCALIDADE, true) && is_scalar($valor) => '***',
                is_string($valor) => self::texto($valor),
                default => $valor,
            };
        }

        return $resultado;
    }

    /** Campo achatado de pessoa (`nomeRecebedor`, `bairroRemetente`...), exceto CEP, cidade, UF e país. */
    private static function campoDePessoa(string $nome): bool
    {
        return preg_match('/^(?!cep|cidade|uf|pais|regiao)[a-z]+(remetente|destinatario|recebedor)$/', $nome) === 1;
    }

    /** Mascara sequências de 11 ou 14 dígitos (CPF/CNPJ) em textos e URLs. */
    public static function texto(string $texto): string
    {
        return preg_replace_callback(
            '/(?<!\d)(\d{11}|\d{14})(?!\d)/',
            static fn(array $m): string => self::documento($m[1]),
            $texto,
        ) ?? $texto;
    }

    private static function documento(string $valor): string
    {
        $tamanho = strlen($valor);

        return $tamanho <= 2 ? '**' : str_repeat('*', $tamanho - 2) . substr($valor, -2);
    }
}
