import { ArrowRight } from '@phosphor-icons/react';
import { useForm } from '@inertiajs/react';
import Button from '@/components/ui/Button';
import { Input, Select } from '@/components/ui/FormField';
import AuthLayout from '@/layouts/AuthLayout';

interface SectionOption {
    id: number;
    grade_level: string;
    name: string;
}

export default function Register({
    sections,
    grades,
}: {
    sections: SectionOption[];
    grades: string[];
}) {
    const { data, setData, post, processing, errors } = useForm({
        username: '',
        display_name: '',
        email: '',
        id_number: '',
        grade_level: '',
        section: '',
        password: '',
        password_confirmation: '',
    });

    const availableSections = sections.filter((item) => item.grade_level === data.grade_level);
    const noSections = sections.length === 0;

    const setGrade = (value: string) => {
        // The section must belong to the grade, so reset it on change.
        setData({ ...data, grade_level: value, section: '' });
    };

    const submit = (event: React.FormEvent) => {
        event.preventDefault();
        post('/register');
    };

    return (
        <AuthLayout
            title="Create your account"
            subtitle="Register your student details. An admin must accept your account before you can sign in."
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

                <div className="border-t-2 border-dashed border-primary-dark/20 pt-5">
                    <p className="text-xs font-bold uppercase tracking-wide text-primary-dark">
                        Your class
                    </p>
                    <p className="mt-1 text-sm text-muted">
                        This is what your teacher will use to find your work.
                    </p>

                    {noSections ? (
                        <p className="mt-3 rounded-xl bg-accent/20 px-4 py-3 text-sm font-semibold text-[#8a6d00]">
                            No class sections are available yet. Ask your school administrator to add one
                            before registering.
                        </p>
                    ) : (
                        <div className="mt-4 grid grid-cols-1 gap-4 sm:grid-cols-3">
                            <Input
                                label="ID number"
                                name="id_number"
                                autoComplete="off"
                                hint="Your school ID."
                                value={data.id_number}
                                onChange={(event) => setData('id_number', event.target.value)}
                                error={errors.id_number}
                                required
                            />
                            <Select
                                label="Grade level"
                                name="grade_level"
                                value={data.grade_level}
                                onChange={(event) => setGrade(event.target.value)}
                                error={errors.grade_level}
                                required
                            >
                                <option value="">Select grade</option>
                                {grades.map((grade) => (
                                    <option key={grade} value={grade}>
                                        {grade}
                                    </option>
                                ))}
                            </Select>
                            <Select
                                label="Section"
                                name="section"
                                value={data.section}
                                onChange={(event) => setData('section', event.target.value)}
                                error={errors.section}
                                hint={data.grade_level && availableSections.length === 0 ? 'No section for this grade yet.' : undefined}
                                disabled={!data.grade_level}
                                required
                            >
                                <option value="">
                                    {data.grade_level ? 'Select section' : 'Pick a grade first'}
                                </option>
                                {availableSections.map((item) => (
                                    <option key={item.id} value={item.name}>
                                        {item.name}
                                    </option>
                                ))}
                            </Select>
                        </div>
                    )}
                </div>

                <Button type="submit" loading={processing} block className="min-h-12 text-[15px]">
                    Create account
                    <ArrowRight size={16} aria-hidden="true" />
                </Button>
            </form>
        </AuthLayout>
    );
}
