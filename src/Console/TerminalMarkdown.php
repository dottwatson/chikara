<?php

namespace Chikara\Console;

use DOMDocument;
use DOMElement;
use DOMNode;
use DOMText;
use Illuminate\Support\Str;

final class TerminalMarkdown
{
    /**
     * HTML che Termwind sa disegnare: un solo contenitore, titoli, codice e celle di tabella.
     */
    public function html(string $markdown): string
    {
        $html = (string) Str::markdown($markdown, [
            'html_input' => 'escape',
            'allow_unsafe_links' => false,
        ]);

        $document = new DOMDocument;
        $internal = libxml_use_internal_errors(true);
        $document->loadHTML(
            '<?xml encoding="UTF-8"><html><body><div>'.$html.'</div></body></html>',
            LIBXML_NOERROR | LIBXML_HTML_NODEFDTD | LIBXML_NOXMLDECL,
        );
        libxml_clear_errors();
        libxml_use_internal_errors($internal);

        $root = $document->getElementsByTagName('div')->item(0);

        if (! $root instanceof DOMElement) {
            return '<div>'.htmlspecialchars($html, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8').'</div>';
        }

        foreach (iterator_to_array($root->childNodes) as $child) {
            $this->adapt($child);
        }

        $this->escapeConsoleTags($root);

        return $document->saveHTML($root) ?: '<div></div>';
    }

    private function adapt(DOMNode $node): void
    {
        if (! $node instanceof DOMElement) {
            return;
        }

        foreach (iterator_to_array($node->childNodes) as $child) {
            $this->adapt($child);
        }

        $name = strtolower($node->nodeName);

        if ($name === 'pre') {
            $this->flattenCode($node);

            return;
        }

        if ($name === 'code') {
            $this->rename($node, 'span', 'text-yellow');

            return;
        }

        if (preg_match('/^h([1-6])$/', $name, $matches) === 1) {
            $class = match ($matches[1]) {
                '1' => 'mt-1 font-bold text-cyan',
                '2' => 'mt-1 font-bold text-green',
                '3' => 'font-bold text-yellow',
                default => 'font-bold',
            };
            $this->rename($node, 'div', $class);

            return;
        }

        if ($name === 'blockquote') {
            $node->setAttribute('class', trim($node->getAttribute('class').' my-1 text-gray'));
        }

        if ($name === 'td' || $name === 'th') {
            $this->wrapChildren($node);
        }
    }

    private function flattenCode(DOMElement $node): void
    {
        $text = rtrim($node->textContent ?? '', "\n");

        while ($node->firstChild instanceof DOMNode) {
            $node->removeChild($node->firstChild);
        }

        $document = $node->ownerDocument;

        if ($document instanceof DOMDocument) {
            $node->appendChild($document->createTextNode($text));
        }

        $node->setAttribute('class', 'px-1 bg-gray text-white');
    }

    private function rename(DOMElement $node, string $tag, string $class): void
    {
        $document = $node->ownerDocument;
        $parent = $node->parentNode;

        if (! $document instanceof DOMDocument || ! $parent instanceof DOMNode) {
            return;
        }

        $replacement = $document->createElement($tag);
        $replacement->setAttribute('class', $class);

        while ($node->firstChild instanceof DOMNode) {
            $replacement->appendChild($node->firstChild);
        }

        $parent->replaceChild($replacement, $node);
    }

    private function wrapChildren(DOMElement $node): void
    {
        if ($node->childNodes->length === 0) {
            return;
        }

        $document = $node->ownerDocument;

        if (! $document instanceof DOMDocument) {
            return;
        }

        $wrapper = $document->createElement('span');

        while ($node->firstChild instanceof DOMNode) {
            $wrapper->appendChild($node->firstChild);
        }

        $node->appendChild($wrapper);
    }

    private function escapeConsoleTags(DOMNode $node): void
    {
        if ($node instanceof DOMText) {
            $node->data = str_replace(['<', '>'], ['\\<', '\\>'], $node->data);

            return;
        }

        foreach (iterator_to_array($node->childNodes) as $child) {
            $this->escapeConsoleTags($child);
        }
    }
}
