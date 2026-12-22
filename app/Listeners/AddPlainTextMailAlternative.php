<?php

declare(strict_types=1);

namespace App\Listeners;

use Illuminate\Mail\Events\MessageSending;

/**
 * Adds a plain-text alternative to HTML-only mails so clients and assistive technology
 * that do not render HTML still receive the content and its links.
 */
class AddPlainTextMailAlternative
{
    public function handle(MessageSending $event): void
    {
        $message = $event->message;

        if ($message->getTextBody() !== null) {
            return;
        }

        $html = $message->getHtmlBody();

        if (! is_string($html) || $html === '') {
            return;
        }

        $message->text($this->toText($html));
    }

    private function toText(string $html): string
    {
        $html = preg_replace(['/<head\b.*?<\/head>/is', '/<(style|script)\b.*?<\/\1>/is'], '', $html) ?? $html;
        $html = preg_replace_callback(
            '/<a\b[^>]*\bhref\s*=\s*(["\'])(.*?)\1[^>]*>(.*?)<\/a>/is',
            static function (array $match): string {
                $label = trim(strip_tags($match[3]));
                $url = html_entity_decode($match[2]);

                return $label === '' || $label === $url ? $url : $label.' ('.$url.')';
            },
            $html,
        ) ?? $html;
        $html = preg_replace(['/<br\s*\/?>/i', '/<\/(p|div|h[1-6]|tr|table|ul|ol)>/i', '/<li\b[^>]*>/i', '/<\/t[dh]>/i'], ["\n", "\n\n", "\n- ", "\t"], $html) ?? $html;
        $text = html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5);
        $text = preg_replace(["/[ \t]+\n/", "/\n{3,}/", '/[ ]{2,}/'], ["\n", "\n\n", ' '], $text) ?? $text;

        return trim($text)."\n";
    }
}
