<?php

namespace App\Services\Djen;

use DOMDocument;
use DOMElement;
use DOMNode;
use DOMText;

class LimpadorTextoDjen
{
    private const IGNORADOS = ['head', 'style', 'script', 'noscript', 'template', 'title'];

    private const PARAGRAFOS = ['p', 'h1', 'h2', 'h3', 'h4', 'h5', 'h6'];

    private const BLOCOS = [
        'address', 'article', 'aside', 'blockquote', 'body', 'caption', 'center', 'dd', 'div', 'dl', 'dt',
        'fieldset', 'figcaption', 'figure', 'footer', 'form', 'header', 'hr', 'li', 'main', 'nav', 'ol',
        'pre', 'section', 'table', 'tbody', 'tfoot', 'thead', 'tr', 'ul',
    ];

    private string $saida = '';

    public function limpar(?string $texto): ?string
    {
        if ($texto === null || ! preg_match('/<\s*\/?\s*[a-z!][^>]*>/i', $texto)) {
            return $texto;
        }

        $documento = new DOMDocument;
        $errosAnteriores = libxml_use_internal_errors(true);
        $documento->loadHTML(
            mb_encode_numericentity($texto, [0x80, 0x10FFFF, 0, 0x1FFFFF], 'UTF-8'),
            LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING,
        );
        libxml_clear_errors();
        libxml_use_internal_errors($errosAnteriores);

        $this->saida = '';
        $this->percorrer($documento);

        return $this->normalizar($this->saida);
    }

    private function percorrer(DOMNode $no): void
    {
        if ($no instanceof DOMText) {
            $this->saida .= preg_replace('/[ \t\r\n\f\x{00A0}]+/u', ' ', $no->nodeValue);

            return;
        }

        if (! $no instanceof DOMElement && ! $no instanceof DOMDocument) {
            return;
        }

        $nome = $no instanceof DOMElement ? strtolower($no->nodeName) : '';

        if (in_array($nome, self::IGNORADOS, true)) {
            return;
        }

        if ($nome === 'br') {
            $this->saida .= "\n";

            return;
        }

        if ($nome === 'tr') {
            $this->quebrarLinha();
            $this->saida .= $this->linhaDaTabela($no);
            $this->quebrarLinha();

            return;
        }

        $paragrafo = in_array($nome, self::PARAGRAFOS, true);
        $bloco = $paragrafo || in_array($nome, self::BLOCOS, true);

        if ($bloco) {
            $this->quebrarLinha();
        }

        foreach ($no->childNodes as $filho) {
            $this->percorrer($filho);
        }

        if ($paragrafo) {
            $this->separarParagrafo();
        } elseif ($bloco) {
            $this->quebrarLinha();
        }
    }

    private function linhaDaTabela(DOMElement $linha): string
    {
        $anterior = $this->saida;
        $celulas = [];

        foreach ($linha->childNodes as $filho) {
            if (! $filho instanceof DOMElement || ! in_array(strtolower($filho->nodeName), ['td', 'th'], true)) {
                continue;
            }

            $this->saida = '';
            $this->percorrer($filho);
            $celula = trim(preg_replace('/\s+/u', ' ', $this->saida));

            if ($celula !== '') {
                $celulas[] = $celula;
            }
        }

        $this->saida = $anterior;

        return implode(' | ', $celulas);
    }

    private function quebrarLinha(): void
    {
        $atual = rtrim($this->saida, " \t");

        if (trim($atual) !== '' && ! str_ends_with($atual, "\n")) {
            $this->saida .= "\n";
        }
    }

    private function separarParagrafo(): void
    {
        $this->quebrarLinha();
        $atual = rtrim($this->saida, " \t");

        if (trim($atual) !== '' && ! preg_match('/\n[ \t]*\n$/', substr($atual, -64))) {
            $this->saida .= "\n";
        }
    }

    private function normalizar(string $texto): string
    {
        $linhas = array_map(
            fn (string $linha) => trim(preg_replace('/[ \t]+/', ' ', $linha)),
            explode("\n", $texto),
        );

        return trim(preg_replace("/\n{3,}/", "\n\n", implode("\n", $linhas)));
    }
}
