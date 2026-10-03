import { ArrowRight } from '@phosphor-icons/react';
import { Link, useForm } from '@inertiajs/react';
import Button from '@/components/ui/Button';
import { Input } from '@/components/ui/FormField';
import AuthLayout from '@/layouts/AuthLayout';

export default function Login() {
    const { data, setData, post, processing, errors } = useForm({
        username: '',
        password: '',
        remember: false,
    });

    const submit = (event: React.FormEvent) => {
        event.preventDefault();
        post('/login');
    };

    return (
        <AuthLayout
            title="Sign in to Xplora"
            subtitle="Pick up right where you left off."
        >
            <form onSubmit={submit} className="space-y-5" noValidate>
                <Input
                    label="Username"
                    name="username"
                    autoComplete="username"
                    value={data.username}
                    onChange={(event) => setData('username', event.target.value)}
                    error={errors.username}
                    required
                />
                <Input
                    label="Password"
                    name="password"
                    type="password"
                    autoComplete="current-password"
                    value={data.password}
                    onChange={(event) => setData('password', event.target.value)}
                    error={errors.password}
                    required
                />

                <div className="flex items-center justify-between">
                    <label className="flex items-center gap-2 text-sm text-muted">
                        <input
                            type="checkbox"
                            checked={data.remember}
                            onChange={(event) => setData('remember', event.target.checked)}
                            className="h-4 w-4 rounded border-line text-primary focus:ring-primary"
                        />
                        Keep me signed in
                    </label>
                    <Link
                        href="/forgot-password"
                        className="text-sm font-semibold text-primary-dark hover:underline"
                    >
                        Forgot password?
                    </Link>
                </div>

                <Button type="submit" loading={processing} block className="min-h-12 text-[15px]">
                    Sign in
                    <ArrowRight size={16} aria-hidden="true" />
                </Button>
            </form>
        </AuthLayout>
    );
}
