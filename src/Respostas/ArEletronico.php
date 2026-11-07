<?php

declare(strict_types=1);

namespace MarceloFecchio\Correios\Respostas;

use MarceloFecchio\Correios\Excecoes\ErroApi;
use MarceloFecchio\Correios\Utilitarios\Arquivo;
use MarceloFecchio\Correios\Utilitarios\TipoArquivo;

/**
 * AR Eletrônico de um objeto (`AREletronico` da API 392): eventos do AR e, quando houver, a imagem.
 *
 * Objeto sem AR vem sem eventos e, às vezes, com `mensagem` (ex.: "Objeto não encontrado na base de dados dos
 * Correios", observado em homologação em 07/11/2026). `respostaBruta()` não guarda o Base64 da imagem.
 */
final readonly class ArEletronico extends Resposta
{
    /**
     * @param list<EventoArEletronico> $eventos na ordem devolvida pela API
     * @param array<mixed>             $bruto
     */
    public function __construct(
        public string $codigoObjeto,
        public array $eventos = [],
        public ?string $mensagem = null,
        public ?string $tipo = null,
        private ?string $imagemBase64 = null,
        array $bruto = [],
    ) {
        if (is_string($bruto['imagemBase64'] ?? null) && $bruto['imagemBase64'] !== '') {
            $bruto['imagemBase64'] = sprintf('[%d caracteres em Base64]', strlen($bruto['imagemBase64']));
        }
        parent::__construct($bruto);
    }

    public function encontrado(): bool
    {
        return $this->eventos !== [];
    }

    /** Evento mais recente pela data (a API não garante a ordem). */
    public function ultimoEvento(): ?EventoArEletronico
    {
        $eventos = $this->eventos;
        usort($eventos, static fn(EventoArEletronico $a, EventoArEletronico $b): int => $b->dataHora <=> $a->dataHora);

        return $eventos[0] ?? null;
    }

    /** Evento mais recente com os dados de quem recebeu (nome, documento ou data do recebimento). */
    public function recebimento(): ?EventoArEletronico
    {
        $eventos = array_values(array_filter($this->eventos, static fn(EventoArEletronico $evento): bool => $evento->temRecebimento()));
        usort($eventos, static fn(EventoArEletronico $a, EventoArEletronico $b): int => ($b->dataRecebimento ?? $b->dataHora) <=> ($a->dataRecebimento ?? $a->dataHora));

        return $eventos[0] ?? null;
    }

    public function temImagem(): bool
    {
        return $this->imagemBase64 !== null && $this->imagemBase64 !== '';
    }

    /** Imagem do AR decodificada. Lança `ErroApi` se não houver imagem ou se o Base64 for inválido. */
    public function imagemBinario(): string
    {
        if (!$this->temImagem()) {
            throw new ErroApi(sprintf('O AR Eletrônico do objeto %s não tem imagem%s', $this->codigoObjeto, $this->mensagem !== null ? ': ' . $this->mensagem : '.'), 200, $this->mensagem !== null ? [$this->mensagem] : [], null, null, $this->bruto);
        }
        $binario = base64_decode((string) $this->imagemBase64, true);
        if ($binario === false || $binario === '') {
            throw new ErroApi(sprintf('A imagem do AR Eletrônico do objeto %s não é um Base64 válido.', $this->codigoObjeto), 200, [], null, null, $this->bruto);
        }

        return $binario;
    }

    public function imagemBase64(): string
    {
        return base64_encode($this->imagemBinario());
    }

    /** Tipo da imagem pelos primeiros bytes (a API não informa). */
    public function tipoMimeImagem(): string
    {
        return TipoArquivo::mime($this->imagemBinario());
    }

    /** Grava a imagem. Use `TipoArquivo::extensao($ar->tipoMimeImagem())` para o nome do arquivo. */
    public function salvarImagem(string $caminho): void
    {
        Arquivo::gravar($caminho, $this->imagemBinario(), 'a imagem do AR Eletrônico');
    }
}
