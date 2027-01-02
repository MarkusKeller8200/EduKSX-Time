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
        'email_changed' => ['E-Mail geändert', "Die Administration hat die E-Mail Ihres Kontos geändert. Links für Ihren Zugang gehen weiter an diese Adresse, bis die neue bestätigt ist. Anmelden können Sie sich so lange mit beiden.\n\nStimmt die neue Adresse, bestätigen Sie sie in der App unter «Konto» oder fragen Sie die Administration. Wissen Sie nichts davon, melden Sie sich bitte sofort bei der Schule."],
        'email_replaced' => ['E-Mail geändert', 'Die E-Mail Ihres Kontos wurde geändert. Meldungen gehen ab jetzt an die neue Adresse. Wissen Sie nichts davon, melden Sie sich bitte bei der Schule.'],
        'email_restored' => ['E-Mail bleibt unverändert', 'Die Administration hat die Änderung der E-Mail Ihres Kontos zurückgenommen. Links und Meldungen gehen nur noch an diese Adresse. Wissen Sie nichts davon, melden Sie sich bitte bei der Schule.'],
        'email_confirmed' => ['Neue E-Mail bestätigt', 'Die neue E-Mail Ihres Kontos ist bestätigt. Links und Meldungen gehen ab jetzt nur noch dorthin. Wissen Sie nichts davon, melden Sie sich bitte sofort bei der Schule.'],
        'admin_granted' => ['Rolle «Administration» erhalten', 'Ihr Konto hat die Rolle «Administration» erhalten.'],
        'passkey_required' => ['Bitte Passkey einrichten', "Ihre Schule verlangt neu einen Passkey für die Anmeldung. Er schützt Ihr Konto auch dann, wenn jemand Ihr Passwort kennt.\n\nBitte melden Sie sich innert 30 Tagen an und richten Sie ihn ein, mit erhöhten Rechten innert 7 Tagen. Danach öffnet das Passwort allein nichts mehr. Ohne Passkey wird das Konto 90 Tage nach der Frist gesperrt.\n\nSie bestätigen mit PIN, Finger oder Gesicht. Diese Daten bleiben auf Ihrem Gerät. Gleicht Ihr Gerät Passkeys ab, liegen sie auch bei dessen Anbieter. Ihr privates Handy ist nicht nötig: Fragen Sie die Administration nach einem Sicherheitsschlüssel. Dort erhalten Sie auch Hilfe, wenn ein Gerät verloren geht.\n\nDiese Mail enthält absichtlich keinen Link."],
        'passkey_optional' => ['Passkey nicht mehr Pflicht', 'Ihre Schule verlangt für die Anmeldung keinen Passkey mehr. Ein eingerichteter Passkey gilt weiter.'],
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
