<?php

namespace Modules\Blog\Services;

use DOMDocument;
use DOMElement;
use DOMNode;

class BlogMarkup
{
    private const TAGS = ['p', 'br', 'strong', 'b', 'em', 'i', 'u', 's', 'span', 'mark', 'h2', 'h3', 'h4',
        'ul', 'ol', 'li', 'blockquote', 'pre', 'code', 'hr', 'a', 'table', 'thead', 'tbody', 'tr', 'th', 'td'];

    public static function clean(string $value): array
    {
        $document = new DOMDocument;
        $document->loadHTML('<!doctype html><meta charset="UTF-8"><body>'.$value, LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);
        $body = $document->getElementsByTagName('body')->item(0);
        $html = $body ? self::children($body) : '';
        $plain = trim(html_entity_decode(strip_tags(preg_replace('~</(?:p|li|h[2-4]|blockquote|pre|tr)>|<br>~', '$0 ', $html)), ENT_QUOTES | ENT_HTML5, 'UTF-8'));

        return [$html, $plain];
    }

    private static function children(DOMNode $node): string
    {
        $html = '';
        foreach ($node->childNodes as $child) {
            if ($child->nodeType === XML_TEXT_NODE) {
                $html .= e($child->nodeValue);
            } elseif ($child instanceof DOMElement) {
                $html .= self::element($child);
            }
        }

        return $html;
    }

    private static function element(DOMElement $node): string
    {
        $tag = $node->tagName;
        if (in_array($tag, ['script', 'style', 'iframe', 'object', 'template', 'svg', 'math'], true)) {
            return '';
        }
        $contents = self::children($node);
        if (! in_array($tag, self::TAGS, true)) {
            return $contents;
        }
        if (in_array($tag, ['br', 'hr'], true)) {
            return '<'.$tag.'>';
        }
        $style = [];
        foreach (explode(';', $node->getAttribute('style')) as $declaration) {
            $parts = explode(':', $declaration, 2);
            if (count($parts) !== 2) {
                continue;
            }
            [$key, $value] = array_map('trim', $parts);
            if (($key === 'text-align' && in_array($value, ['right', 'left', 'center', 'justify'], true))
                || ($key === 'font-size' && preg_match('/^(1[2-9]|[2-4][0-9])px$/D', $value))
                || (in_array($key, ['color', 'background-color'], true)
                    && preg_match('/^(?:#[a-f0-9]{6}|rgb\(\d{1,3},\s*\d{1,3},\s*\d{1,3}\))$/iD', $value))) {
                $style[$key] = $key.':'.$value;
            }
        }
        $attributes = $style ? ' style="'.implode(';', $style).'"' : '';
        $href = $node->getAttribute('href');
        if ($tag === 'a' && preg_match('~^https?://[^\s\x00-\x1f]+$~iD', $href)) {
            $attributes .= ' href="'.e($href).'" rel="nofollow noopener noreferrer"';
        }

        return '<'.$tag.$attributes.'>'.$contents.'</'.$tag.'>';
    }
}
