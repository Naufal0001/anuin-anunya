import { Head, Link, useForm } from '@inertiajs/react';
import PasswordInput from '@/components/password-input';
import { toast } from 'sonner';
import { Button } from '@/components/ui/button';

type Props = {
    types: Record<string, string>;
    actions: Record<string, string>;
    templates: Record<string, string[]>;
    defaults: Record<string, string[]>;
};

function TemplateEditor({
    type,
    types,
    actions,
    templates,
    defaults,
}: Props & { type: string }) {
    const {
        data,
        setData,
        put,
        errors,
        processing,
        isDirty,
        reset,
        transform,
    } = useForm({
        actions: templates[type],
    });
    return (
        <form
            className="rounded-xl border p-5"
            onSubmit={(event) => {
                event.preventDefault();
                const form = event.currentTarget;
                const currentPassword = new FormData(form).get(
                    'current_password',
                );
                transform((data) => ({
                    ...data,
                    current_password: currentPassword,
                }));
                put('/permission-templates/' + type, {
                    preserveScroll: true,
                    onFinish: () => {
                        transform((data) => data);
                        const field =
                            form.elements.namedItem('current_password');
                        if (field instanceof HTMLInputElement) field.value = '';
                    },
                    onSuccess: () => {
                        toast.success(`Template ${types[type]} disimpan.`);
                    },
                });
            }}
        >
            <fieldset disabled={processing}>
                <legend className="mb-4 w-full">
                    <span className="flex items-center justify-between gap-2">
                        <span className="font-semibold">{types[type]}</span>
                        <span className="rounded-full bg-muted px-3 py-1 text-xs">
                            {data.actions.length} izin
                        </span>
                    </span>
                </legend>
                <div className="grid gap-1 sm:grid-cols-2">
                    {Object.entries(actions).map(([key, label]) => (
                        <label
                            key={key}
                            className="flex cursor-pointer items-center gap-2 rounded-md py-2 text-sm hover:bg-muted"
                        >
                            <input
                                type="checkbox"
                                checked={data.actions.includes(key)}
                                onChange={(e) =>
                                    setData(
                                        'actions',
                                        e.target.checked
                                            ? [...data.actions, key]
                                            : data.actions.filter(
                                                  (action) => action !== key,
                                              ),
                                    )
                                }
                            />
                            {label}
                        </label>
                    ))}
                </div>
                {!data.actions.length && (
                    <p className="mt-2 text-sm">
                        Izin kelas perlu dipilih secara manual.
                    </p>
                )}
                {isDirty && (
                    <label className="mt-4 grid max-w-sm gap-2 text-sm">
                        Kata sandi Anda sebagai admin
                        <PasswordInput
                            required
                            autoComplete="current-password"
                            name="current_password"
                        />
                    </label>
                )}
                {Object.values(errors).map((message) => (
                    <p
                        key={message}
                        role="alert"
                        className="text-sm text-destructive"
                    >
                        {message}
                    </p>
                ))}
                <div className="mt-4 flex flex-wrap items-center gap-2 border-t pt-4">
                    <Button
                        type="button"
                        variant="outline"
                        size="sm"
                        onClick={() => setData('actions', defaults[type])}
                    >
                        Gunakan bawaan
                    </Button>
                    {isDirty && (
                        <Button
                            type="button"
                            size="sm"
                            variant="ghost"
                            onClick={() => reset()}
                        >
                            Batal
                        </Button>
                    )}
                    <Button
                        className="ml-auto"
                        size="sm"
                        disabled={!isDirty || processing}
                    >
                        {processing ? 'Menyimpan…' : 'Simpan template'}
                    </Button>
                </div>
            </fieldset>
        </form>
    );
}

export default function PermissionTemplates(props: Props) {
    return (
        <main className="mx-auto w-full max-w-6xl space-y-6 p-5 md:p-10">
            <Head title="Template izin petugas" />
            <Link className="text-sm underline" href="/dashboard">
                Kembali ke dashboard
            </Link>
            <h1 className="text-2xl font-semibold">Template izin petugas</h1>
            <p className="max-w-3xl text-sm text-muted-foreground">
                Simpan perubahan untuk setiap jenis petugas. Template dipakai
                saat memilih kelas, memulihkan template, atau mengganti jenis
                petugas di{' '}
                <Link className="underline" href="/accounts">
                    Akun dan izin
                </Link>
                . Izin yang sudah tersimpan di akun tetap sama.
            </p>
            <div className="grid gap-4 lg:grid-cols-2">
                {Object.keys(props.types)
                    .filter((type) => type !== 'student_council')
                    .map((type) => (
                        <TemplateEditor key={type} type={type} {...props} />
                    ))}
            </div>
            <p className="rounded-lg bg-muted p-4 text-sm">
                OSIS belum memiliki akses mandiri sehingga templatenya dikunci.
            </p>
        </main>
    );
}
