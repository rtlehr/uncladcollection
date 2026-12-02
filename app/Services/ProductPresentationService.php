<?php

namespace App\Services;

class ProductPresentationService
{
    public function sanitize(?string $html): ?string
    {
        if ($html === null || trim($html) === '') return null;
        $config = \HTMLPurifier_Config::createDefault();
        $config->set('Cache.DefinitionImpl', null);
        $config->set('HTML.Allowed', 'p[style],br,strong,b,em,i,s,strike,u,blockquote,ul,ol[start],li,h1[style],h2[style],h3[style],hr,a[href|title]');
        $config->set('CSS.AllowedProperties', ['text-align']);
        $config->set('URI.AllowedSchemes', ['https' => true, 'http' => true, 'mailto' => true]);
        $result = (new \HTMLPurifier($config))->purify($html);
        return trim(html_entity_decode(strip_tags($result), ENT_QUOTES | ENT_HTML5, 'UTF-8')) === '' ? null : $result;
    }
}
