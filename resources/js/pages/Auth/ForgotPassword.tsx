import { ArrowRight } from '@phosphor-icons/react';
import { useForm } from '@inertiajs/react';
import Button from '@/components/ui/Button';
import { Input } from '@/components/ui/FormField';
import AuthLayout from '@/layouts/AuthLayout';

export default function ForgotPassword() {
    const { data, setData, post, processing, errors } = useForm({
        email: '',
    });

    const submit = (event: React.FormEvent) => {
        event.preventDefault();
        post('/forgot-password');
    };

    return (
        <AuthLayout
            title="Forgot your password?"
            subtitle="Enter the email on your account and we will send a reset link."
        >
            <form onSubmit={submit} className="space-y-5" noValidate>
                <Input
                    label="Email"
                    name="email"
                    type="email"
                    autoComplete="email"
                    placeholder="you@example.com"
                    value={data.email}
                    onChange={(event) => setData('email', event.target.value)}
                    error={errors.email}
                    required
                />

                <Button type="submit" loading={processing} block className="min-h-12 text-[15px]">
                    Send reset link
                    <ArrowRight size={16} aria-hidden="true" />
                </Button>
            </form>
        </AuthLayout>
    );
}
