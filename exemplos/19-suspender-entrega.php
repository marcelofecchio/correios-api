<?php

declare(strict_types=1);

/*
 * SRO Interatividade (API 93): suspensão da entrega de um objeto já postado e eventos do SRO que a admitem.
 *
 * ATENÇÃO: a API não tem como desfazer a suspensão. Este exemplo só pede a suspensão com o argumento --suspender,
 * e nunca deve ser usado em produção com um objeto real sem a confirmação de quem enviou.
 *
 * A API é restrita: o id 93 precisa estar na lista "apis" do token. Sem ele, o gateway responde 403 GTW-012.
 *
 *   php exemplos/19-suspender-entrega.php AB123456789BR              # só consulta
 *   php exemplos/19-suspender-entrega.php AB123456789BR --suspender  # pede a suspensão
 */

use MarceloFecchio\Correios\Enums\ResultadoRastreamento;
use MarceloFecchio\Correios\Excecoes\ErroConexao;
use MarceloFecchio\Correios\Servicos\SroInteratividade;

require __DIR__ . '/_inicio.php';

$codigo = $argv[1] ?? 'DG049186226BR';
$suspender = in_array('--suspender', $argv, true);
$token = token();

if (!$token->permiteApi(SroInteratividade::API)) {
    mostrar('API 93 fora da lista "apis" do token', $token->apis);
    exit(1);
}

$sro = correios()->sroInteratividade();

// Eventos que admitem suspensão (permiteBloqueio = S)
$permitem = array_filter($sro->eventos($token), static fn($evento): bool => $evento->permiteSuspensao === true);
mostrar('Eventos que admitem suspensão', array_map(static fn($e): string => $e->chave() . ' ' . $e->descricao, array_values($permitem)));

// O último evento do objeto admite suspensão?
$ultimo = correios()->rastro()->rastrear($token, $codigo, ResultadoRastreamento::Ultimo)->ultimoEvento();
if ($ultimo === null) {
    mostrar('Objeto sem eventos', $codigo);
    exit(1);
}
$evento = $sro->evento($token, (string) $ultimo->codigo, (string) $ultimo->tipo);
mostrar('Último evento', sprintf('%s %s (permite suspensão: %s)', $evento->chave(), $evento->descricao, var_export($evento->permiteSuspensao, true)));

if (!$suspender) {
    echo 'Para pedir a suspensão, rode de novo com --suspender.', PHP_EOL;
    exit(0);
}

try {
    $suspensao = $sro->suspenderEntrega($token, $codigo);
    mostrar('Suspensão solicitada', sprintf('%s (HTTP %d)', $suspensao->codigoObjeto, $suspensao->statusHttp));
    // Acompanhe pelo rastreamento: BLQ-1... (solicitação recebida), BLQ-51 (entrega suspensa)
} catch (ErroConexao $e) {
    // O pedido pode ter sido registrado: consulte o rastreamento antes de repetir
    mostrar('Falha de rede', $e->getMessage());
}
