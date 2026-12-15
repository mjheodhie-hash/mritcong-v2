import { Form, Head, Link } from '@inertiajs/react';
import { useEffect, useState } from 'react';
import InputError from '@/components/input-error';
import PasswordInput from '@/components/password-input';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { update } from '@/routes/password';

type Props = {
    token: string;
    email: string;
    passwordRules: string;
};

export default function ResetPassword({ passwordRules }: Props) {
    const [credential, setCredential] = useState({token:'',email:''});
    const [loaded, setLoaded] = useState(false);
    useEffect(() => {
        const fragment = new URLSearchParams(window.location.hash.slice(1));
        const token = fragment.get('token') ?? '';
        const email = fragment.get('email') ?? '';
        if (/^[a-f0-9]{64}$/.test(token) && email && email.length <= 254) setCredential({token,email});
        if (window.location.hash) window.history.replaceState(window.history.state, '', window.location.pathname + window.location.search);
        setLoaded(true);
    }, []);
    const { token,email } = credential;
    const [password, setPassword] = useState('');
    const [confirmation, setConfirmation] = useState('');
    const mismatch = confirmation.length > 0 && confirmation !== password;
    const requirements = [
        ['8–128 characters', Array.from(password).length >= 8 && Array.from(password).length <= 128],
        ['Uppercase and lowercase letters', /\p{Lu}/u.test(password) && /\p{Ll}/u.test(password)],
        ['A number', /\p{N}/u.test(password)],
        ['A special character', /[\p{P}\p{S}\p{Z}]/u.test(password)],
        ['Matching passwords', password.length > 0 && password === confirmation],
    ] as const;
    if (!loaded) return <p>Opening your private reset link…</p>;
    if (!token) return <><Head title="Reset password"/><p>Open the original password reset link from your email, or request a new link.</p><Link href="/forgot-password" className="underline">Request a new link</Link></>;
    return (
        <>
            <Head title="Reset password" />

            <Form
                {...update.form()}
                transform={(data) => ({ ...data, token, email })}
                resetOnSuccess={['password', 'password_confirmation']}
                onSuccess={() => { setPassword(''); setConfirmation(''); }}
            >
                {({ processing, errors }) => (
                    <div className="grid gap-6">
                        <div className="grid gap-2">
                            <Label htmlFor="email">Email</Label>
                            <Input
                                id="email"
                                type="email"
                                name="email"
                                autoComplete="email"
                                placeholder="e.g. personnel@example.com"
                                value={email}
                                className="mt-1 block w-full"
                                readOnly
                            />
                            <InputError
                                message={errors.email}
                                className="mt-2"
                            />
                        </div>

                        <div className="grid gap-2">
                            <Label htmlFor="password">Password</Label>
                            <PasswordInput
                                id="password"
                                name="password"
                                required
                                value={password}
                                onChange={(event) => setPassword(event.target.value)}
                                aria-describedby="reset-password-requirements"
                                autoComplete="new-password"
                                className="mt-1 block w-full"
                                autoFocus
                                placeholder="Password"
                                passwordrules={passwordRules}
                            />
                            <InputError message={errors.password ?? errors.token} />
                        </div>

                        <div className="grid gap-2">
                            <Label htmlFor="password_confirmation">
                                Confirm password
                            </Label>
                            <PasswordInput
                                id="password_confirmation"
                                aria-invalid={mismatch || !!errors.password_confirmation}
                                aria-describedby={mismatch || errors.password_confirmation ? "reset-password-match" : undefined}
                                name="password_confirmation"
                                required
                                value={confirmation}
                                onChange={(event) => setConfirmation(event.target.value)}
                                autoComplete="new-password"
                                className="mt-1 block w-full"
                                placeholder="Confirm password"
                                passwordrules={passwordRules}
                            />
                            <InputError
                                id="reset-password-match"
                                message={mismatch ? "Passwords do not match. Enter the same password again." : errors.password_confirmation}
                                className="mt-2"
                            />
                        </div>

                        <div id="reset-password-requirements" className="mrit-auth-requirements">
                            <p>Password requirements (12+ characters recommended)</p>
                            <ul aria-live="polite">
                                {requirements.map(([label, met]) => <li key={label} data-met={met}>{met ? '✓' : '○'} {label}</li>)}
                            </ul>
                        </div>

                        <Button
                            type="submit"
                            className="mt-4 w-full"
                            disabled={processing || mismatch}
                            data-test="reset-password-button"
                        >
                            {processing && <Spinner />}
                            Reset password
                        </Button>
                    </div>
                )}
            </Form>
        </>
    );
}

ResetPassword.layout = {
    title: 'Reset password',
    description: 'Please enter your new password below',
};
