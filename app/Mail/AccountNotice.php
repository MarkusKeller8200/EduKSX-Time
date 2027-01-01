<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use InvalidArgumentException;

/**
 * Meldung an die Person, wenn sich etwas an ihrem Zugang ändert (KONZEPT-ANMELDUNG ZF4, PP10). Fester Text ohne Namen und ohne
 * handelnde Person; einen Link enthält nur `factor_link`, darum liegt die Mail verschlüsselt in der Warteschlange.
 */
final class AccountNotice extends Mailable implements ShouldBeEncrypted, ShouldQueue
{
    use Queueable;

    /** Ereignis → Betreff und Text */
    public const EVENTS = [
        'factor_added' => ['Neuer Passkey oder zweiter Faktor', 'Für Ihr Konto wurde ein Passkey oder ein zweiter Faktor eingerichtet.'],
        'factor_reset' => ['Zweiter Faktor zurückgesetzt', 'Der zweite Faktor Ihres Kontos wurde zurückgesetzt. Den Link zum Einrichten erhalten Sie persönlich.'],
        'password_changed' => ['Passwort geändert', 'Das Passwort Ihres Kontos wurde geändert.'],
        'password_link' => ['Link für ein neues Passwort', 'Die Administration hat einen Link erstellt, mit dem sich das Passwort Ihres Kontos neu setzen lässt. Sie erhalten ihn persönlich.'],
        'email_changed' => ['E-Mail geändert', 'Die Administration hat die E-Mail Ihres Kontos geändert. Meldungen gehen ab jetzt an die neue Adresse.'],
        'admin_granted' => ['Rolle «Administration» erhalten', 'Ihr Konto hat die Rolle «Administration» erhalten.'],
        'factor_link' => ['Zweiten Faktor einrichten', 'Mit dem folgenden Link und Ihrem Passwort richten Sie einen Passkey oder einen Code ein. Der Link gilt nur einmal.'],
    ];

    public function __construct(public readonly string $event, public readonly ?string $url = null)
    {
        if (! isset(self::EVENTS[$event]) || ($event === 'factor_link') !== ($url !== null)) {
            throw new InvalidArgumentException('Unbekannte Meldung zum Konto.');
        }
    }

    public function envelope(): Envelope
    {
        return new Envelope(subject: self::EVENTS[$this->event][0].' – '.config('app.name'));
    }

    public function content(): Content
    {
        return new Content(text: 'mail.account-notice', with: ['notice' => self::EVENTS[$this->event][1], 'link' => $this->url, 'app' => (string) config('app.name')]);
    }
}
