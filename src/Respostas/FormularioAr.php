<?php

declare(strict_types=1);

namespace MarceloFecchio\Correios\Respostas;

use MarceloFecchio\Correios\Excecoes\ErroApi;
use MarceloFecchio\Correios\Utilitarios\Arquivo;

/**
 * Formulário do AR em PDF (`FormularioAR` da API 392). Sem formulário, `disponivel()` é false e `mensagem` explica
 * (ex.: "Imagem não localizada para o objeto", "Erro na consulta às informações do formulário e-AR.").
 *
 * `respostaBruta()` não guarda o Base64 do PDF, só o tamanho.
 */
final readonly class FormularioAr extends Resposta
{
    /** @param array<mixed> $bruto */
    public function __construct(
        public string $codigoObjeto,
        public ?string $mensagem = null,
        private ?string $pdfBase64 = null,
        array $bruto = [],
    ) {
        if (is_string($bruto['pdfBase64'] ?? null) && $bruto['pdfBase64'] !== '') {
            $bruto['pdfBase64'] = sprintf('[%d caracteres em Base64]', strlen($bruto['pdfBase64']));
        }
        parent::__construct($bruto);
    }

    public function disponivel(): bool
    {
        return $this->pdfBase64 !== null && $this->pdfBase64 !== '';
    }

    public function conteudoBase64(): string
    {
        return base64_encode($this->conteudoBinario());
    }

    /** PDF decodificado. Lança `ErroApi` se não houver formulário ou se o conteúdo não for PDF. */
    public function conteudoBinario(): string
    {
        if (!$this->disponivel()) {
            throw new ErroApi(sprintf('O objeto %s não tem formulário de AR%s', $this->codigoObjeto, $this->mensagem !== null ? ': ' . $this->mensagem : '.'), 200, $this->mensagem !== null ? [$this->mensagem] : [], null, null, $this->bruto);
        }
        $binario = base64_decode((string) $this->pdfBase64, true);
        if ($binario === false || !str_starts_with($binario, '%PDF')) {
            throw new ErroApi(sprintf('O formulário de AR do objeto %s não é um PDF válido (o Base64 decodificado não começa com %%PDF).', $this->codigoObjeto), 200, [], null, null, $this->bruto);
        }

        return $binario;
    }

    public function tamanhoBytes(): int
    {
        return strlen($this->conteudoBinario());
    }

    /** Grava o PDF. Lança `ErroApi` sem formulário e `ErroConfiguracao` se não conseguir gravar. */
    public function salvar(string $caminho): void
    {
        Arquivo::gravar($caminho, $this->conteudoBinario(), 'o formulário de AR');
    }
}
