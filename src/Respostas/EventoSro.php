<?php

declare(strict_types=1);

namespace MarceloFecchio\Correios\Respostas;

use MarceloFecchio\Correios\Enums\SituacaoRastreamento;
use MarceloFecchio\Correios\Rastreamento\CatalogoEventos;

/**
 * Evento do SRO devolvido pela API SRO Interatividade (93), `EventoTO`: código (`BDE`, `BLQ`...), status (o "tipo" da
 * API Rastro) e se o evento admite a suspensão de entrega.
 *
 * A especificação não descreve `permiteBloqueio`; pelo nome, `S` indica que um objeto cujo último evento é este pode
 * ter a entrega suspensa.
 */
final readonly class EventoSro extends Resposta
{
    /**
     * @param ?bool        $permiteSuspensao `permiteBloqueio` (`S`/`N`); null se ausente ou fora do padrão
     * @param array<mixed> $bruto
     */
    public function __construct(
        public ?string $codigo,
        public ?int $status,
        public ?string $descricao,
        public ?bool $permiteSuspensao,
        array $bruto = [],
    ) {
        parent::__construct($bruto);
    }

    /** Chave no padrão do catálogo do componente (`BLQ-51`), ou null sem código. */
    public function chave(): ?string
    {
        return $this->codigo !== null ? CatalogoEventos::chave($this->codigo, $this->status !== null ? (string) $this->status : null) : null;
    }

    /**
     * Situação pelo catálogo oficial de eventos (ver `SituacaoRastreamento::doEvento()`).
     *
     * @param array<string, SituacaoRastreamento> $mapa eventos da aplicação, com prioridade sobre o catálogo
     */
    public function situacao(array $mapa = []): SituacaoRastreamento
    {
        return SituacaoRastreamento::doEvento($this->codigo, $this->status !== null ? (string) $this->status : null, $mapa);
    }
}
