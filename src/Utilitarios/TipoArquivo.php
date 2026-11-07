<?php

declare(strict_types=1);

namespace MarceloFecchio\Correios\Utilitarios;

/** Tipo MIME e extensão de imagens e PDFs devolvidos em Base64 (AR Digital, AR Eletrônico). */
final class TipoArquivo
{
    private const array EXTENSOES = [
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
        'image/gif' => 'gif',
        'image/tiff' => 'tif',
        'application/pdf' => 'pdf',
    ];

    private function __construct() {}

    /** Tipo informado pela API (normalizado) ou, se vazio ou inválido, identificado pelos primeiros bytes. */
    public static function mime(string $binario, ?string $informado = null): string
    {
        $informado = strtolower(trim(explode(';', (string) $informado)[0]));
        if (preg_match('#^[a-z]+/[a-z0-9.+-]+$#', $informado) === 1) {
            return $informado === 'image/jpg' ? 'image/jpeg' : $informado;
        }

        $inicio = substr($binario, 0, 8);

        return match (true) {
            str_starts_with($inicio, "\xFF\xD8\xFF") => 'image/jpeg',
            str_starts_with($inicio, "\x89PNG") => 'image/png',
            str_starts_with($inicio, 'GIF8') => 'image/gif',
            str_starts_with($inicio, "II*\x00"), str_starts_with($inicio, "MM\x00*") => 'image/tiff',
            str_starts_with($inicio, '%PDF') => 'application/pdf',
            default => 'application/octet-stream',
        };
    }

    /** Extensão sugerida (`jpg`, `png`, `gif`, `tif`, `pdf` ou `bin`). */
    public static function extensao(string $mime): string
    {
        return self::EXTENSOES[$mime] ?? 'bin';
    }
}
