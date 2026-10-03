import { ArrowRight } from '@phosphor-icons/react';
import { useForm } from '@inertiajs/react';
import Button from '@/components/ui/Button';
import { Input } from '@/components/ui/FormField';
import AuthLayout from '@/layouts/AuthLayout';

export default function Register() {
    const { data, setData, post, processing, errors } = useForm({
        username: '',
        display_name: '',
        email: '',
        password: '',
        password_confirmation: '',
    });

    const submit = (event: React.FormEvent) => {
        event.preventDefault();
        post('/register');
    };

    return (
        <AuthLayout
            title="Create your account"
            subtitle="Just a username and password — that is all we need."
        >
            <form onSubmit={submit} className="space-y-5" noValidate>
                <div className="grid grid-cols-2 gap-4 sm:gap-5">
                    <Input
                        label="Username"
                        name="username"
                        autoComplete="username"
                        hint="Letters, numbers, dashes and underscores."
                        value={data.username}
                        onChange={(event) => setData('username', event.target.value)}
                        error={errors.username}
                        required
                    />
                    <Input
                        label="Display name (optional)"
                        name="display_name"
                        autoComplete="name"
                        value={data.display_name}
                        onChange={(event) => setData('display_name', event.target.value)}
                        error={errors.display_name}
                    />
                    <div className="col-span-2">
                        <Input
                            label="Email (optional)"
                            name="email"
                            type="email"
                            autoComplete="email"
                            hint="Only used so you can recover your password."
                            value={data.email}
                            onChange={(event) => setData('email', event.target.value)}
                            error={errors.email}
                        />
                    </div>
                    <Input
                        label="Password"
                        name="password"
                        type="password"
                        autoComplete="new-password"
                        hint="At least 8 characters."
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
                </div>

                <Button type="submit" loading={processing} block className="min-h-12 text-[15px]">
                    Create account
                    <ArrowRight size={16} aria-hidden="true" />
                </Button>
            </form>
        </AuthLayout>
    );
}
