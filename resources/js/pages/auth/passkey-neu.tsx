import PasskeyForm from '@/components/passkey-form';
import AuthLayout from '@/layouts/auth-layout';

type Props = { needsNewPassword: boolean; minimum: number };

/** Passkey anlegen, nachdem zwei Dinge belegt sind (KONZEPT-ANMELDUNG §3d); danach folgen Codes und Anmeldung. */
export default function NewPasskey({ needsNewPassword, minimum }: Props) {
    return (
        <AuthLayout title="Passkey einrichten">
            <p>
                Damit melden Sie sich künftig ohne Passwort an. Diese Seite gilt
                15 Minuten.
            </p>
            <PasskeyForm
                path="/anmelden/passkey-neu"
                newPasswordMin={needsNewPassword ? minimum : undefined}
            />
        </AuthLayout>
    );
}
