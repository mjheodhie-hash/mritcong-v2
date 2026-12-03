import { Form, Head } from '@inertiajs/react';
import { ArrowRight, Mail, X } from 'lucide-react';
import { useRef, useState } from 'react';
import InputError from '@/components/input-error';
import PolicyDocument from '@/components/policy-document';
import PasswordInput from '@/components/password-input';
import TextLink from '@/components/text-link';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { store } from '@/routes/login';
import { request } from '@/routes/password';

type Props = {
    status?: string;
    canResetPassword: boolean;
    privacyPolicy: { id: number; version: number; title: string; content: string; hash: string } | null;
};

export default function Login({ status, canResetPassword, privacyPolicy }: Props) {
    const dialog = useRef<HTMLDialogElement>(null);
    const [acceptedVersion, setAcceptedVersion] = useState<string | null>(null);
    const versionKey = privacyPolicy ? `${privacyPolicy.id}:${privacyPolicy.hash}` : null;
    const acknowledged = versionKey !== null && acceptedVersion === versionKey;
    return (
        <>
            <Head title="Log in" />


            <Form
                {...store.form()}
                resetOnSuccess={['password']}
                className="flex flex-col gap-6"
            >
                {({ processing, errors }) => (
                    <>
                        <div className="grid gap-6">
                            <div className="grid gap-2">
                                <Label htmlFor="email">Email address</Label>
                                <div className="mrit-auth-input-icon">
                                    <Mail size={18} aria-hidden="true" />
                                <Input
                                    id="email"
                                    type="email"
                                    name="email"
                                    required
                                    autoFocus
                                    autoComplete="email"
                                    placeholder="Enter your assigned email"
                                />
                                </div>
                                <InputError message={errors.email} />
                            </div>

                            <div className="grid gap-2">
                                <div className="flex items-center">
                                    <Label htmlFor="password">Password</Label>
                                    {canResetPassword && (
                                        <TextLink
                                            href={request()}
                                            className="ml-auto text-sm"
                                        >
                                            Forgot your password?
                                        </TextLink>
                                    )}
                                </div>
                                <PasswordInput
                                    id="password"
                                    name="password"
                                    required
                                    autoComplete="current-password"
                                    placeholder="Enter your password"
                                />
                                <InputError message={errors.password} />
                            </div>

                            {privacyPolicy ? (
                                <div className="grid gap-2">
                                    <input type="hidden" name="policy_id" value={privacyPolicy.id} />
                                    <input type="hidden" name="policy_hash" value={privacyPolicy.hash} />
                                    <div className="mrit-login-agreement">
                                        <input
                                            id="acknowledge"
                                            name="acknowledge"
                                            type="checkbox"
                                            value="1"
                                            required
                                            checked={acknowledged}
                                            onChange={event => setAcceptedVersion(event.target.checked ? versionKey : null)}
                                            aria-labelledby="privacy-agreement-label privacy-agreement-link"
                                        />
                                        <div>
                                            <label id="privacy-agreement-label" htmlFor="acknowledge">I have read and acknowledge the</label>{' '}
                                            <button id="privacy-agreement-link" type="button" onClick={() => dialog.current?.showModal()} className="mrit-login-policy-link">Personnel Privacy Notice.</button>
                                        </div>
                                    </div>
                                    <InputError message={errors.acknowledge || errors.policy_id || errors.policy_hash} />
                                </div>
                            ) : (
                                <p className="mrit-login-policy-unavailable" role="alert">The approved personnel privacy notice is unavailable. Please contact the system administrator to sign in.</p>
                            )}

                            <Button
                                type="submit"
                                className="mt-4 w-full"
                                disabled={processing || !acknowledged}
                                data-test="login-button"
                            >
                                {processing && <Spinner />}
                                Sign in to workspace <ArrowRight size={17} aria-hidden="true" />
                            </Button>
                        </div>

                    </>
                )}
            </Form>

            {privacyPolicy && (
                <dialog ref={dialog} className="mrit-login-policy-dialog" aria-labelledby="privacy-dialog-title">
                    <header>
                        <div>
                            <h2 id="privacy-dialog-title">{privacyPolicy.title}</h2>
                            <p>Version {privacyPolicy.version}</p>
                        </div>
                        <button type="button" className="mrit-login-policy-close" aria-label="Close privacy notice" onClick={() => dialog.current?.close()}><X size={20} /></button>
                    </header>
                    <div className="mrit-login-policy-content" tabIndex={0} role="region" aria-label="Privacy notice content"><PolicyDocument content={privacyPolicy.content}/></div>
                    <footer><Button type="button" onClick={() => dialog.current?.close()}>Close notice</Button></footer>
                </dialog>
            )}

            {status && (
                <div className="mb-4 text-center text-sm font-medium text-green-600">
                    {status}
                </div>
            )}
        </>
    );
}

Login.layout = {
    title: 'Welcome back',
    description: 'Sign in with your assigned personnel credentials.',
};
