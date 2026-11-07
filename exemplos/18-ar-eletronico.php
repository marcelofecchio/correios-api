<?php

declare(strict_types=1);

/*
 * AR Eletrônico (API 392): eventos do aviso de recebimento, dados de quem recebeu e formulário do AR em PDF, para
 * objetos postados com AR Eletrônico (EAR, CategoriaServicoAdicional::AvisoRecebimentoEletronico).
 *
 * Não usa o token: autentica com o usuário e o código de acesso da configuração (HTTP Basic). Até 50 objetos por
 * chamada. Objeto sem AR não lança erro: vem sem eventos e, às vezes, com mensagem.
 */

use MarceloFecchio\Correios\Enums\ResultadoRastreamento;

require __DIR__ . '/_inicio.php';

$codigo = $argv[1] ?? 'DG049186226BR';
$arEletronico = correios()->arEletronico();

mostrar('Versão do serviço', $arEletronico->versao()['versao'] ?? '?');

// Um objeto, todos os eventos do AR
$ar = $arEletronico->consultar($codigo);
if (!$ar->encontrado()) {
    mostrar('AR não encontrado', $ar->mensagem ?? 'sem eventos');
}
foreach ($ar->eventos as $evento) {
    echo $evento->dataHora?->format('d/m/Y H:i'), ' - ', $evento->descricao, ' (', $evento->situacao()->name, ')', PHP_EOL;
}
if (($recebimento = $ar->recebimento()) !== null) {
    // Dados pessoais (LGPD): guarde só o necessário para comprovar a entrega
    mostrar('Recebido por', sprintf('%s em %s', $recebimento->nomeRecebedor ?? '?', $recebimento->dataRecebimento?->format('d/m/Y H:i') ?? '?'));
}

// Vários objetos, só o último evento
foreach ($arEletronico->consultarVarios([$codigo, 'AB043180865BR'], ResultadoRastreamento::Ultimo) as $item) {
    echo $item->codigoObjeto, ': ', $item->ultimoEvento()?->descricao ?? $item->mensagem ?? 'sem eventos', PHP_EOL;
}

// Formulário do AR em PDF
$formulario = $arEletronico->formulario($codigo);
if ($formulario->disponivel()) {
    $arquivo = sys_get_temp_dir() . '/ar-' . $formulario->codigoObjeto . '.pdf';
    $formulario->salvar($arquivo);
    mostrar('Formulário gravado', $arquivo);
} else {
    mostrar('Sem formulário', $formulario->mensagem ?? '');
}
