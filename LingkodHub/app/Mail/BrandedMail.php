<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/**
 * Every LingkodHub email uses this one look (resources/views/emails/branded*.blade.php): the logo, a heading, a few
 * paragraphs, an optional button and small print. Notification emails also get a line saying how to turn them off.
 * All text is plain text (escaped in the view).
 */
class BrandedMail extends Mailable
{
    use Queueable, SerializesModels;

    /**
     * @param  list<string>  $lines  paragraphs under the heading
     * @param  array{label: string, url: string}|null  $action  the button
     * @param  list<string>  $notes  small print under the button
     * @param  string|null  $settingsUrl  for notification emails: where the reader can turn them off
     */
    public function __construct(
        public string $subjectLine,
        public string $heading,
        public array $lines = [],
        public ?string $greeting = null,
        public ?array $action = null,
        public array $notes = [],
        public ?string $settingsUrl = null,
    ) {}

    /** A full link to a page of the website (FRONTEND_URL + $path). */
    public static function link(string $path): string
    {
        return rtrim((string) config('app.frontend_url'), '/').'/'.ltrim($path, '/');
    }

    public function envelope(): Envelope
    {
        return new Envelope(subject: $this->subjectLine);
    }

    public function content(): Content
    {
        return new Content(view: 'emails.branded', text: 'emails.branded-text');
    }
}
