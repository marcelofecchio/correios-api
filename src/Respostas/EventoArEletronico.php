<?php

declare(strict_types=1);

namespace MarceloFecchio\Correios\Respostas;

use DateTimeImmutable;
use MarceloFecchio\Correios\Enums\SituacaoRastreamento;

/**
 * Evento do AR Eletrônico (`Evento` da API 392). `tipoEvento` + `statusEvento` seguem o SRO (ex.: `BDE` + `1` =
 * entregue), por isso `situacao()` usa o mesmo catálogo do rastreamento.
 *
 * Os dados do recebedor (`nomeRecebedor`, `documentoRecebedor`, `dataRecebimento`) comprovam a entrega e são dados
 * pessoais (LGPD). Endereços de remetente e destinatário ficam só em `respostaBruta()`.
 */
final readonly class EventoArEletronico extends Resposta
{
    /** @param array<mixed> $bruto */
    public function __construct(
        public ?string $tipoEvento,
        public ?string $statusEvento,
        public ?string $descricao,
        public ?DateTimeImmutable $dataHora,
        public ?string $unidade = null,
        public ?string $municipio = null,
        public ?string $uf = null,
        public ?string $nomeRecebedor = null,
        public ?string $documentoRecebedor = null,
        public ?DateTimeImmutable $dataRecebimento = null,
        array $bruto = [],
    ) {
        parent::__construct($bruto);
    }

    /**
     * Situação pelo catálogo oficial de eventos (ver `SituacaoRastreamento::doEvento()`).
     *
     * @param array<string, SituacaoRastreamento> $mapa eventos da aplicação, com prioridade sobre o catálogo
     */
    public function situacao(array $mapa = []): SituacaoRastreamento
    {
        return SituacaoRastreamento::doEvento($this->tipoEvento, $this->statusEvento, $mapa);
    }

    /** O evento traz quem recebeu ou quando recebeu. */
    public function temRecebimento(): bool
    {
        return $this->nomeRecebedor !== null || $this->dataRecebimento !== null;
    }
}
