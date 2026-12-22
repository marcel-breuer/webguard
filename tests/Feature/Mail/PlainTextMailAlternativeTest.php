<?php

declare(strict_types=1);

namespace Tests\Feature\Mail;

use Illuminate\Mail\Events\MessageSending;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Mail;
use Symfony\Component\Mime\Email;
use Tests\TestCase;

class PlainTextMailAlternativeTest extends TestCase
{
    public function test_html_only_mails_get_a_plain_text_part_with_links(): void
    {
        $captured = null;
        Event::listen(MessageSending::class, static function (MessageSending $event) use (&$captured): void {
            $captured = $event->message;
        });

        Mail::mailer('array')->html(
            '<html><head><style>p{font-size:15px}</style></head><body><h2>Invitation</h2><p>Join &amp; <a href="https://example.test/accept/token-123">accept</a></p><ul><li>One</li></ul></body></html>',
            static fn ($message) => $message->to('invitee@example.test')->subject('Invitation'),
        );

        $this->assertInstanceOf(Email::class, $captured);
        $this->assertNotNull($captured->getHtmlBody());
        $text = $captured->getTextBody();
        $this->assertIsString($text);
        $this->assertStringNotContainsString('<', $text);
        $this->assertStringNotContainsString('font-size', $text);
        $this->assertStringContainsString('accept (https://example.test/accept/token-123)', $text);
        $this->assertStringContainsString('Join &', $text);
        $this->assertStringContainsString('- One', $text);
    }
}
