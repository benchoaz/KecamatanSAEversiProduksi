<?php

namespace App\Services;

use Symfony\Component\HtmlSanitizer\HtmlSanitizer;
use Symfony\Component\HtmlSanitizer\HtmlSanitizerConfig;

class HtmlSanitizerService
{
    private HtmlSanitizer $sanitizer;

    public function __construct()
    {
        $config = (new HtmlSanitizerConfig)
            ->allowElement('p')
            ->allowElement('br')
            ->allowElement('strong')
            ->allowElement('b')
            ->allowElement('em')
            ->allowElement('i')
            ->allowElement('ul')
            ->allowElement('ol')
            ->allowElement('li')
            ->allowElement('h2')
            ->allowElement('h3')
            ->allowElement('h4')
            ->allowElement('blockquote')
            ->dropElement('script')
            ->dropElement('style')
            ->dropElement('iframe')
            ->dropElement('object')
            ->dropElement('embed')
            ->dropElement('svg')
            ->dropElement('math')
            ->dropElement('form');

        $this->sanitizer = new HtmlSanitizer($config);
    }

    /**
     * Sanitize article HTML content using a strict element allowlist.
     * Plain text without HTML tags is escaped and converted with nl2br().
     */
    public function sanitizeArticle(?string $content): string
    {
        $raw = (string) ($content ?? '');
        if ($raw === '') {
            return '';
        }

        $hasHtmlTags = (bool) preg_match('/<\s*(p|br|ul|ol|li|h[2-4]|strong|b|em|i|blockquote)\b/i', $raw);
        if (! $hasHtmlTags) {
            return nl2br(e($raw));
        }

        return $this->sanitizer->sanitize($raw);
    }
}
