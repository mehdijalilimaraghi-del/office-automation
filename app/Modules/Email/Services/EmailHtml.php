<?php

declare(strict_types=1);

namespace App\Modules\Email\Services;

use DOMDocument;
use DOMElement;

final class EmailHtml
{
    public function viewer(string $html, array $inline = []): array
    {
        $document = new DOMDocument('1.0', 'UTF-8');
        $previous = libxml_use_internal_errors(true);
        try {
            $document->loadHTML('<?xml encoding="UTF-8">'.$html, LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($previous);
        }
        $links = [];
        foreach (iterator_to_array($document->getElementsByTagName('*')) as $element) {
            if (! $element instanceof DOMElement) {
                continue;
            }
            if (in_array(strtolower($element->tagName), ['script', 'iframe', 'object', 'embed', 'base', 'meta', 'link', 'form', 'input', 'button', 'svg', 'math', 'video', 'audio', 'source'], true)) {
                $element->parentNode?->removeChild($element);

                continue;
            }
            foreach (iterator_to_array($element->attributes) as $attribute) {
                if (str_starts_with(strtolower($attribute->name), 'on') || in_array(strtolower($attribute->name), ['srcset', 'background', 'action', 'formaction', 'ping'], true)) {
                    $element->removeAttribute($attribute->name);
                }
            }
            if (strtolower($element->tagName) === 'a') {
                $href = $element->getAttribute('href');
                if (preg_match('~\A(?:https?://|mailto:)[^\x00-\x20]+\z~iu', $href)) {
                    $links[] = ['text' => mb_substr($element->textContent ?: $href, 0, 150), 'url' => $href];
                }
                $element->removeAttribute('href');
                $element->removeAttribute('target');
            }
            if (strtolower($element->tagName) === 'img') {
                $src = $element->getAttribute('src');
                if (str_starts_with(strtolower($src), 'cid:')) {
                    $src = $inline[trim(substr($src, 4), '<>')] ?? '';
                }
                if (! preg_match('~\Adata:image/(?:png|jpeg|gif|webp);base64,[A-Za-z0-9+/=\r\n]+\z~', $src)) {
                    $element->parentNode?->removeChild($element);
                } else {
                    $element->setAttribute('src', $src);
                }
            }
        }
        $body = $document->getElementsByTagName('body')->item(0);
        $content = '';
        if ($body) {
            foreach ($body->childNodes as $child) {
                $content .= $document->saveHTML($child);
            }
        }
        $csp = "default-src 'none'; img-src data:; style-src 'unsafe-inline'; base-uri 'none'; form-action 'none'; frame-src 'none'";

        return ['html' => '<!doctype html><html lang="fa"><head><meta charset="utf-8"><meta http-equiv="Content-Security-Policy" content="'.htmlspecialchars($csp, ENT_QUOTES).'"><style>body{font-family:Tahoma,sans-serif;line-height:1.9;overflow-wrap:anywhere;padding:16px;margin:0}img{max-width:100%;height:auto}table{max-width:100%}pre{white-space:pre-wrap}</style></head><body dir="auto">'.$content.'</body></html>', 'links' => array_slice($links, 0, 50)];
    }
}
