<?php

declare(strict_types=1);

namespace MarceloFecchio\Correios\Mapeadores;

use MarceloFecchio\Correios\Respostas\EventoSro;

/**
 * API SRO Interatividade (93).
 *
 * @internal
 */
final class SroInteratividadeMapeador
{
    private function __construct() {}

    public static function evento(Leitor $item): EventoSro
    {
        $codigo = $item->texto('codigo');

        return new EventoSro(
            codigo: $codigo !== null ? strtoupper(trim($codigo)) : null,
            status: $item->inteiro('status'),
            descricao: $item->texto('descricao'),
            permiteSuspensao: $item->booleano('permiteBloqueio'),
            bruto: $item->bruto(),
        );
    }
}
