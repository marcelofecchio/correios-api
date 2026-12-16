<?php

declare(strict_types=1);

namespace MarceloFecchio\Correios\Respostas;

/**
 * Pedido de suspensão de entrega aceito pela API SRO Interatividade (93): HTTP 201.
 *
 * A especificação não declara corpo na resposta. Se a API devolver algum, ele fica em `respostaBruta()` (JSON) e as
 * mensagens em `mensagens`. O aceite registra a **solicitação**: acompanhe pelo rastreamento os eventos `BLQ`
 * (`BLQ-1`... solicitação recebida, `BLQ-51` entrega suspensa).
 */
final readonly class SuspensaoEntrega extends Resposta
{
    /**
     * @param list<string> $mensagens
     * @param array<mixed> $bruto
     */
    public function __construct(
        public string $codigoObjeto,
        public int $statusHttp = 201,
        public array $mensagens = [],
        array $bruto = [],
    ) {
        parent::__construct($bruto);
    }
}
