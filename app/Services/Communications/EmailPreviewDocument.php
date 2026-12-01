<?php

namespace App\Services\Communications;

use DOMDocument;
use DOMElement;
use DOMXPath;

/** Restrict the browser preview, not the outgoing email content. */
class EmailPreviewDocument
{
    public function isolate(string $html): string
    {
        $document = new DOMDocument();
        $document->loadHTML($html, LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);
        $xpath = new DOMXPath($document);
        $allowed = ['html', 'head', 'body', 'title', 'div', 'span', 'p', 'br', 'hr', 'table', 'thead', 'tbody', 'tfoot', 'tr', 'td', 'th', 'h1', 'h2', 'h3', 'h4', 'h5', 'h6', 'ul', 'ol', 'li', 'a', 'img', 'b', 'strong', 'i', 'em', 'u', 's', 'blockquote', 'pre', 'code', 'center', 'small', 'font', 'sup', 'sub'];
        $attributes = ['style', 'class', 'id', 'lang', 'dir', 'role', 'width', 'height', 'align', 'valign', 'cellspacing', 'cellpadding', 'border', 'colspan', 'rowspan', 'bgcolor', 'color', 'size', 'face', 'alt', 'title'];
        foreach (iterator_to_array($xpath->query('//*')) as $element) {
            if (! $element instanceof DOMElement) {
                continue;
            }
            if (! in_array(strtolower($element->tagName), $allowed, true)) {
                $element->parentNode?->removeChild($element);
                continue;
            }
            foreach (iterator_to_array($element->attributes) as $attribute) {
                $name = strtolower($attribute->name);
                if ($name === 'src' && $element->tagName === 'img' && preg_match('~^data:image/(?:png|jpeg);base64,[a-zA-Z0-9+/=]+$~D', $attribute->value)) {
                    continue;
                }
                if (! in_array($name, $attributes, true)) {
                    $element->removeAttributeNode($attribute);
                }
            }
            if ($element->tagName === 'a' && ! $element->hasAttribute('style')) {
                $element->setAttribute('style', 'color:#0000ee;text-decoration:underline;');
            }
            if ($element->tagName === 'img' && ! $element->hasAttribute('src')) {
                $element->parentNode?->removeChild($element);
            }
        }
        $head = $document->getElementsByTagName('head')->item(0);
        if (! $head) {
            $head = $document->createElement('head');
            $document->documentElement->insertBefore($head, $document->documentElement->firstChild);
        }
        $meta = $document->createElement('meta');
        $meta->setAttribute('http-equiv', 'Content-Security-Policy');
        $meta->setAttribute('content', "default-src 'none'; img-src data:; style-src 'unsafe-inline'; base-uri 'none'; form-action 'none'");
        $head->insertBefore($meta, $head->firstChild);
        $charset = $document->createElement('meta');
        $charset->setAttribute('charset', 'utf-8');
        $head->insertBefore($charset, $head->firstChild);

        return $document->saveHTML();
    }
}
