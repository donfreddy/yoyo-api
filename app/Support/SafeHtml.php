<?php

namespace App\Support;

use DOMDocument;
use DOMElement;
use DOMNode;

/**
 * Reduces rich text to the formatting the admin editor produces. Other tags are unwrapped (their text stays),
 * active content is dropped, and the only attribute kept is a link's http(s)/mailto/tel target.
 */
final class SafeHtml
{
    private const TAGS = ['p', 'div', 'br', 'strong', 'b', 'em', 'i', 'u', 'del', 's', 'a', 'h1', 'h2', 'h3', 'blockquote', 'pre', 'code', 'ul', 'ol', 'li'];

    private const DROPPED = ['script', 'style', 'iframe', 'object', 'embed', 'template', 'svg', 'math', 'form', 'input', 'button', 'textarea', 'select', 'noscript', 'head', 'title', 'meta', 'link'];

    private const LINK_SCHEMES = ['http', 'https', 'mailto', 'tel'];

    /** Empty string when nothing readable is left (e.g. an editor holding only line breaks). */
    public static function clean(?string $html): string
    {
        if (trim((string) $html) === '') {
            return '';
        }

        $document = new DOMDocument;
        $previous = libxml_use_internal_errors(true);
        $document->loadHTML('<?xml encoding="UTF-8"><div>'.$html.'</div>', LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD | LIBXML_NONET);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);

        $root = $document->documentElement;
        self::cleanChildren($root);

        $clean = '';
        foreach ($root->childNodes as $node) {
            $clean .= $document->saveHTML($node);
        }

        return trim(strip_tags($clean)) === '' ? '' : trim($clean);
    }

    /**
     * Cleans the children of $parent recursively: comments and active content go, unlisted tags are unwrapped,
     * and every attribute goes except a safe link target, which also gets rel="noopener noreferrer nofollow".
     */
    private static function cleanChildren(DOMNode $parent): void
    {
        foreach (iterator_to_array($parent->childNodes) as $node) {
            if ($node->nodeType === XML_TEXT_NODE) {
                continue;
            }
            $tag = $node instanceof DOMElement ? strtolower($node->nodeName) : null;
            if ($tag === null || in_array($tag, self::DROPPED, true)) {
                $parent->removeChild($node); // comments, processing instructions and active content

                continue;
            }

            self::cleanChildren($node);

            if (! in_array($tag, self::TAGS, true)) {
                while ($node->firstChild) {
                    $parent->insertBefore($node->firstChild, $node);
                }
                $parent->removeChild($node);

                continue;
            }

            foreach (iterator_to_array($node->attributes) as $attribute) {
                if (! ($tag === 'a' && $attribute->nodeName === 'href' && self::isSafeLink($attribute->nodeValue))) {
                    $node->removeAttribute($attribute->nodeName);
                }
            }
            if ($tag === 'a' && $node->hasAttribute('href')) {
                $node->setAttribute('rel', 'noopener noreferrer nofollow');
            }
        }
    }

    /** Whether the URL uses http, https, mailto or tel; relative and javascript: links are refused. */
    private static function isSafeLink(string $url): bool
    {
        return in_array(strtolower((string) parse_url(trim($url), PHP_URL_SCHEME)), self::LINK_SCHEMES, true);
    }
}
