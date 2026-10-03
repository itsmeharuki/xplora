import { ArrowRight } from '@phosphor-icons/react';
import { useForm } from '@inertiajs/react';
import Button from '@/components/ui/Button';
import { Input } from '@/components/ui/FormField';
import AuthLayout from '@/layouts/AuthLayout';

export default function ResetPassword({ token, email }: { token: string; email: string }) {
    const { data, setData, post, processing, errors } = useForm({
        token,
        email,
        password: '',
        password_confirmation: '',
    });

    const submit = (event: React.FormEvent) => {
        event.preventDefault();
        post('/reset-password');
    };

    return (
        <AuthLayout
            title="Choose a new password"
            subtitle="Make it at least 8 characters, then sign in again."
        >
            <form onSubmit={submit} className="space-y-5" noValidate>
                <input type="hidden" name="token" value={data.token} readOnly />
                <Input
                    label="Email"
                    name="email"
                    type="email"
                    autoComplete="email"
                    value={data.email}
                    onChange={(event) => setData('email', event.target.value)}
                    error={errors.email}
                    required
                />
                <Input
                    label="New password"
                    name="password"
                    type="password"
                    autoComplete="new-password"
                    value={data.password}
                    onChange={(event) => setData('password', event.target.value)}
                    error={errors.password}
                    required
                />
                <Input
                    label="Confirm password"
                    name="password_confirmation"
                    type="password"
                    autoComplete="new-password"
                    value={data.password_confirmation}
                    onChange={(event) => setData('password_confirmation', event.target.value)}
                    error={errors.password_confirmation}
                    required
                />

                <Button type="submit" loading={processing} block className="min-h-12 text-[15px]">
                    Reset password
                    <ArrowRight size={16} aria-hidden="true" />
                </Button>
            </form>
        </AuthLayout>
    );
}
