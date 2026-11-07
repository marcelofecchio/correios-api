<?php

declare(strict_types=1);

namespace MarceloFecchio\Correios\Mapeadores;

use MarceloFecchio\Correios\Respostas\ArEletronico;
use MarceloFecchio\Correios\Respostas\EventoArEletronico;
use MarceloFecchio\Correios\Respostas\FormularioAr;

/**
 * API AR Eletrônico (392). Os campos vêm como texto, com string vazia no lugar de nulo; o `Leitor` já trata vazio
 * como null.
 *
 * @internal
 */
final class ArEletronicoMapeador
{
    private function __construct() {}

    public static function arEletronico(Leitor $item): ArEletronico
    {
        $eventos = [];
        foreach ($item->lista('eventos') as $evento) {
            $eventos[] = new EventoArEletronico(
                tipoEvento: $evento->texto('tipoEvento'),
                statusEvento: $evento->texto('statusEvento'),
                descricao: $evento->texto('descricaoEvento'),
                dataHora: $evento->data('dataEvento'),
                unidade: $evento->texto('nomeUnidade'),
                municipio: $evento->texto('municipio'),
                uf: $evento->texto('uf'),
                nomeRecebedor: $evento->texto('nomeRecebedor'),
                documentoRecebedor: $evento->texto('documento'),
                dataRecebimento: $evento->data('dataRecebimento'),
                bruto: $evento->bruto(),
            );
        }

        return new ArEletronico(
            codigoObjeto: strtoupper((string) $item->texto('codigo')),
            eventos: $eventos,
            mensagem: $item->texto('mensagem'),
            tipo: $item->texto('tipo'),
            imagemBase64: self::base64($item->texto('imagemBase64')),
            bruto: $item->bruto(),
        );
    }

    public static function formulario(Leitor $item): FormularioAr
    {
        return new FormularioAr(
            codigoObjeto: strtoupper((string) $item->texto('objeto')),
            mensagem: $item->texto('mensagem'),
            pdfBase64: self::base64($item->texto('pdfBase64')),
            bruto: $item->bruto(),
        );
    }

    private static function base64(?string $valor): ?string
    {
        return $valor !== null ? (string) preg_replace('/\s+/', '', $valor) : null;
    }
}
