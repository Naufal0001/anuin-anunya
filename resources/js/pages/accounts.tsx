import { Form, Head, Link, useForm, usePage } from '@inertiajs/react';
import PasswordInput from '@/components/password-input';
import InputError from '@/components/input-error';
import { useEffect, useRef, useState } from 'react';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import {
    Dialog,
    DialogContent,
    DialogHeader,
    DialogTitle,
    DialogDescription,
} from '@/components/ui/dialog';

type Labels = Record<string, string>;
type Permission = { class_id: number; action: string };
type Account = {
    id: number;
    name: string;
    email: string;
    username: string | null;
    role: string | null;
    officer_type: string | null;
    is_active: boolean;
    two_factor_enabled: boolean;
    must_setup_two_factor: boolean;
    last_login_at: string | null;
    permissions: Permission[];
    homeroom_classes_exists: boolean;
    primary_contact_exists: boolean;
};
type Options = {
    roles: Labels;
    types: Labels;
    actions: Labels;
    templates: Record<string, string[]>;
    classes: {
        id: number;
        name: string;
        year: string;
        semester: string;
        in_period: number;
    }[];
};
type Props = Options & {
    accounts: {
        data: Account[];
        prev_page_url: string | null;
        next_page_url: string | null;
        total: number;
    };
    filters: Labels;
    notice?: string;
};
const identityLabels = {
    name: 'Nama lengkap',
    email: 'Email',
    username: 'Nama pengguna (opsional)',
};
const selectStyle = 'h-9 w-full rounded-md border bg-background px-2 text-sm';
function options(labels: Labels) {
    return Object.entries(labels).map(([key, label]) => (
        <option key={key} value={key}>
            {label}
        </option>
    ));
}

function AdminPassword({
    error,
    onChange,
}: {
    error?: string;
    onChange?: (value: string) => void;
}) {
    return (
        <label className="grid gap-2 border-t pt-4 text-sm">
            Kata sandi Anda sebagai admin
            <PasswordInput
                name="current_password"
                aria-invalid={!!error}
                required
                autoComplete="current-password"
                onChange={(e) => onChange?.(e.target.value)}
            />
            <InputError message={error} />
        </label>
    );
}

function AccountPasswordFields({
    minimum = 15,
    error,
    onChange,
}: {
    minimum?: number;
    error?: string;
    onChange?: (
        key: 'password' | 'password_confirmation',
        value: string,
    ) => void;
}) {
    return (
        <div className="grid gap-3 text-sm">
            <label className="grid gap-1">
                Kata sandi
                <PasswordInput
                    name="password"
                    aria-invalid={!!error}
                    required
                    autoComplete="new-password"
                    onChange={(e) => onChange?.('password', e.target.value)}
                />
                <InputError message={error} />
            </label>
            <label className="grid gap-1">
                Ulangi kata sandi
                <PasswordInput
                    name="password_confirmation"
                    required
                    autoComplete="new-password"
                    onChange={(e) =>
                        onChange?.('password_confirmation', e.target.value)
                    }
                />
            </label>
            <p className="text-muted-foreground">
                Minimal {minimum} karakter. Sampaikan kata sandi kepada pengguna
                secara pribadi.
            </p>
        </div>
    );
}

function Editor({
    account,
    close,
    roles,
    types,
    actions,
    templates,
    classes,
}: Options & { account: Account | null; close: () => void }) {
    const { data, setData, errors, post, put, processing } = useForm({
        current_password: '',
        password: '',
        password_confirmation: '',
        name: account?.name ?? '',
        email: account?.email ?? '',
        username: account?.username ?? '',
        role: account?.role ?? '',
        officer_type: account?.officer_type ?? '',
        is_active: account?.is_active ?? true,
        permissions:
            account?.permissions.map(({ class_id, action }) => ({
                class_id,
                action,
            })) ?? ([] as Permission[]),
    });
    const formRef = useRef<HTMLFormElement>(null);
    useEffect(() => {
        if (Object.keys(errors).length) {
            const field = formRef.current?.querySelector<HTMLElement>(
                '[aria-invalid="true"], [data-form-error]',
            );
            field?.focus({ preventScroll: true });
            field?.scrollIntoView({ block: 'center' });
        }
    }, [errors]);
    const staff = data.role === 'guru_petugas';
    const roleChanged = account && data.role !== account.role;
    const currentClasses = new Set(
        classes.filter((c) => c.in_period).map((c) => c.id),
    );
    const changes = classes.flatMap((c) => {
        const before =
            account?.permissions
                .filter((p) => p.class_id === c.id)
                .map((p) => p.action) ?? [];
        const after = data.permissions
            .filter((p) => p.class_id === c.id)
            .map((p) => p.action);
        const added = after.filter((a) => !before.includes(a));
        const removed = before.filter((a) => !after.includes(a));
        if (!added.length && !removed.length) return [];
        return [
            <li key={c.id}>
                <strong>
                    {c.name} · {c.year}{' '}
                    {c.semester === 'odd' ? 'Ganjil' : 'Genap'}
                </strong>
                {!!added.length && (
                    <p>
                        Izin baru untuk{' '}
                        {added.map((a) => actions[a]).join(', ')}
                    </p>
                )}
                {!!removed.length && (
                    <p>
                        Izin dicabut untuk{' '}
                        {removed.map((a) => actions[a]).join(', ')}
                    </p>
                )}
            </li>,
        ];
    });
    const template = templates[data.officer_type] ?? [];
    function changeType(type: string) {
        const ids = [...new Set(data.permissions.map((p) => p.class_id))];
        const defaults = templates[type] ?? [];
        if (
            ids.length &&
            !window.confirm(
                defaults.length
                    ? `Ganti izin di ${ids.length} kelas dengan template ${types[type]}? Penyesuaian manual akan diganti.`
                    : 'Hapus semua izin kelas untuk jenis petugas ini?',
            )
        )
            return;

        setData({
            ...data,
            officer_type: type,
            permissions: ids.flatMap((class_id) =>
                defaults.map((action) => ({ class_id, action })),
            ),
        });
    }

    function setClassActions(classId: number, selected: string[]) {
        setData('permissions', [
            ...data.permissions.filter((p) => p.class_id !== classId),
            ...selected.map((action) => ({ class_id: classId, action })),
        ]);
    }
    return (
        <Dialog
            open
            onOpenChange={(open) => {
                if (!open) close();
            }}
        >
            <DialogContent className="max-h-[90dvh] overflow-y-auto">
                <DialogHeader>
                    <DialogTitle>
                        {account ? 'Ubah akun' : 'Tambah akun'}
                    </DialogTitle>
                    <DialogDescription>
                        {account
                            ? 'Perubahan izin berlaku pada permintaan berikutnya.'
                            : 'Tetapkan kata sandi dan hak akses pengguna.'}
                    </DialogDescription>
                </DialogHeader>
                <form
                    ref={formRef}
                    className="grid gap-4 text-sm"
                    onSubmit={(e) => {
                        e.preventDefault();
                        if (account) {
                            if (
                                window.confirm(
                                    'Simpan perubahan akses untuk ' +
                                        account.name +
                                        '?',
                                )
                            )
                                put('/accounts/' + account.id, {
                                    onSuccess: close,
                                    preserveScroll: true,
                                });
                        } else post('/accounts', { onSuccess: close });
                    }}
                >
                    {(account?.homeroom_classes_exists ||
                        account?.primary_contact_exists) && (
                        <p role="alert" className="rounded-md bg-muted p-3">
                            Akun masih menjadi{' '}
                            {account.homeroom_classes_exists
                                ? 'wali kelas'
                                : 'kontak utama'}
                            . Ganti penanggung jawab sebelum menonaktifkan atau
                            mengubah peran atau tugas wali kelas.
                        </p>
                    )}
                    {(['name', 'email', 'username'] as const).map((key) => (
                        <label key={key} className="grid gap-1">
                            {identityLabels[key]}
                            <Input
                                value={data[key]}
                                type={key === 'email' ? 'email' : 'text'}
                                required={key !== 'username'}
                                onChange={(e) => setData(key, e.target.value)}
                                aria-label={identityLabels[key]}
                                aria-invalid={!!errors[key]}
                                aria-describedby={
                                    errors[key] ? key + '-error' : undefined
                                }
                            />
                            {errors[key] && (
                                <span
                                    id={key + '-error'}
                                    role="alert"
                                    className="text-destructive dark:text-red-400"
                                >
                                    {errors[key]}
                                </span>
                            )}
                        </label>
                    ))}
                    {!account && (
                        <AccountPasswordFields
                            error={errors.password}
                            onChange={(key, value) => setData(key, value)}
                        />
                    )}
                    <label>
                        Peran
                        <select
                            className={selectStyle}
                            required
                            value={data.role}
                            onChange={(e) =>
                                setData({
                                    ...data,
                                    role: e.target.value,
                                    officer_type: '',
                                    permissions: [],
                                })
                            }
                        >
                            <option value="">Pilih peran</option>
                            {options(roles)}
                        </select>
                    </label>
                    {staff && (
                        <>
                            <label>
                                Jenis petugas
                                <select
                                    required
                                    className={selectStyle}
                                    value={data.officer_type}
                                    onChange={(e) => changeType(e.target.value)}
                                >
                                    <option value="" disabled>
                                        Pilih jenis
                                    </option>
                                    {options(types)}
                                </select>
                            </label>
                            {!data.officer_type ? null : data.officer_type ===
                              'student_council' ? (
                                <p>OSIS belum memiliki akses mandiri.</p>
                            ) : (
                                <div className="space-y-3">
                                    <div className="rounded-md bg-muted p-3">
                                        <strong>
                                            Template {types[data.officer_type]}
                                        </strong>
                                        <p>
                                            {template
                                                .map(
                                                    (action) => actions[action],
                                                )
                                                .join(', ')}
                                        </p>
                                        <p className="mt-2">
                                            {template.length
                                                ? 'Pilih kelas untuk mengisi izin otomatis, lalu sesuaikan centang sesuai kebutuhan.'
                                                : 'Template kosong. Centang izin secara manual untuk setiap kelas.'}
                                        </p>
                                    </div>
                                    <p>
                                        Izin berlaku selama semester aktif.
                                        Tanpa izin, petugas tidak dapat membuka
                                        dashboard.
                                    </p>
                                    {!classes.length && (
                                        <p>Belum ada kelas untuk ditugaskan.</p>
                                    )}
                                    {classes.map((c) => {
                                        const selected = data.permissions
                                            .filter((p) => p.class_id === c.id)
                                            .map((p) => p.action);
                                        const isDefault =
                                            selected.length ===
                                                template.length &&
                                            template.every((action) =>
                                                selected.includes(action),
                                            );
                                        return (
                                            <fieldset
                                                className="grid gap-2 rounded-lg border p-3 sm:grid-cols-2"
                                                key={c.id}
                                            >
                                                <legend className="font-medium">
                                                    {c.name} · {c.year}{' '}
                                                    {c.semester === 'odd'
                                                        ? 'Ganjil'
                                                        : 'Genap'}
                                                    {!c.in_period &&
                                                        ' · Di luar periode aktif'}
                                                </legend>
                                                <div className="flex flex-wrap items-center gap-2 sm:col-span-2">
                                                    <Button
                                                        type="button"
                                                        size="sm"
                                                        variant="outline"
                                                        disabled={
                                                            isDefault ||
                                                            !template.length
                                                        }
                                                        onClick={() =>
                                                            setClassActions(
                                                                c.id,
                                                                template,
                                                            )
                                                        }
                                                    >
                                                        {selected.length
                                                            ? 'Pulihkan template'
                                                            : 'Pilih kelas'}
                                                    </Button>
                                                    {selected.length > 0 && (
                                                        <Button
                                                            type="button"
                                                            size="sm"
                                                            variant="ghost"
                                                            onClick={() =>
                                                                setClassActions(
                                                                    c.id,
                                                                    [],
                                                                )
                                                            }
                                                        >
                                                            Hapus izin kelas
                                                        </Button>
                                                    )}
                                                </div>
                                                {Object.entries(actions).map(
                                                    ([action, label]) => (
                                                        <label
                                                            className="flex items-center gap-2"
                                                            key={action}
                                                        >
                                                            <input
                                                                type="checkbox"
                                                                checked={selected.includes(
                                                                    action,
                                                                )}
                                                                onChange={(e) =>
                                                                    setClassActions(
                                                                        c.id,
                                                                        e.target
                                                                            .checked
                                                                            ? [
                                                                                  ...selected,
                                                                                  action,
                                                                              ]
                                                                            : selected.filter(
                                                                                  (
                                                                                      item,
                                                                                  ) =>
                                                                                      item !==
                                                                                      action,
                                                                              ),
                                                                    )
                                                                }
                                                            />
                                                            {label}
                                                        </label>
                                                    ),
                                                )}
                                            </fieldset>
                                        );
                                    })}
                                </div>
                            )}
                        </>
                    )}
                    <label className="flex items-center gap-2">
                        <input
                            type="checkbox"
                            checked={data.is_active}
                            onChange={(e) =>
                                setData('is_active', e.target.checked)
                            }
                        />
                        Akun aktif
                    </label>
                    {data.role && (
                        <section
                            aria-live="polite"
                            className="grid gap-2 rounded-md bg-muted p-3"
                        >
                            <strong>Dampak perubahan</strong>
                            <p>
                                {roleChanged &&
                                    (roles[account.role ?? ''] ??
                                        'Tanpa peran') + ' → '}
                                {roles[data.role]}
                                {data.officer_type &&
                                    ' · ' + types[data.officer_type]}
                                {' · '}
                                {data.is_active ? 'Aktif' : 'Nonaktif'}
                            </p>
                            {account &&
                                (roleChanged ||
                                    (account.is_active && !data.is_active)) && (
                                    <p>Sesi pengguna akan diakhiri.</p>
                                )}
                            {!data.is_active ? (
                                <p>Pengguna tidak dapat masuk.</p>
                            ) : staff &&
                              !data.permissions.some((p) =>
                                  currentClasses.has(p.class_id),
                              ) ? (
                                <p>
                                    Belum ada izin yang berlaku saat ini.
                                    Petugas tidak dapat membuka dashboard.
                                </p>
                            ) : data.role === 'admin' ? (
                                <p>
                                    Admin dapat mengelola akun dan izin. Akses
                                    admin memerlukan 2FA.
                                </p>
                            ) : data.role === 'orang_tua' ? (
                                <p>
                                    Wali hanya dapat membaca data anak yang
                                    terhubung.
                                </p>
                            ) : null}
                            {!!changes.length && (
                                <ul className="grid gap-2">{changes}</ul>
                            )}
                        </section>
                    )}
                    <AdminPassword
                        error={errors.current_password}
                        onChange={(value) => setData('current_password', value)}
                    />
                    {Object.entries(errors)
                        .filter(
                            ([k]) =>
                                ![
                                    'name',
                                    'email',
                                    'username',
                                    'current_password',
                                    'password',
                                ].includes(k),
                        )
                        .map(([k, v]) => (
                            <p
                                key={k}
                                data-form-error
                                tabIndex={-1}
                                role="alert"
                                className="text-destructive dark:text-red-400"
                            >
                                {v}
                            </p>
                        ))}
                    <Button disabled={processing}>Simpan akun</Button>
                </form>
            </DialogContent>
        </Dialog>
    );
}

export default function Accounts({
    accounts,
    filters,
    notice,
    ...config
}: Props) {
    const [twoFactorTarget, setTwoFactorTarget] = useState<Account | null>(
        null,
    );
    const [target, setTarget] = useState<Account | null>(null);
    const me = usePage().props.auth.user;
    const [selected, select] = useState<Account | null | undefined>(undefined);
    return (
        <main className="@container min-w-0 space-y-6 p-4 sm:p-8">
            <Head title="Akun dan izin" />
            <div className="flex flex-wrap items-center justify-between gap-3">
                <h1 className="text-2xl font-semibold">Akun dan izin</h1>
                <Button onClick={() => select(null)}>Tambah akun</Button>
            </div>
            {notice && (
                <p role="status" className="rounded-lg bg-muted p-3">
                    {notice}
                </p>
            )}
            <Form
                action="/accounts"
                method="get"
                className="grid gap-3 @sm:grid-cols-2 @3xl:grid-cols-[2fr_1fr_1fr_auto]"
            >
                <Input
                    name="q"
                    aria-label="Cari akun"
                    placeholder="Cari nama atau email"
                    title="Cari nama, email, atau nama pengguna"
                    defaultValue={filters.q}
                />
                <select
                    name="role"
                    aria-label="Peran"
                    defaultValue={filters.role}
                    className={selectStyle}
                >
                    <option value="">Semua peran</option>
                    {options(config.roles)}
                </select>
                <select
                    name="active"
                    aria-label="Status"
                    defaultValue={filters.active}
                    className={selectStyle}
                >
                    <option value="">Semua status</option>
                    <option value="1">Aktif</option>
                    <option value="0">Nonaktif</option>
                </select>
                <Button variant="outline">Cari</Button>
            </Form>
            <div className="@4xl:overflow-hidden @4xl:rounded-xl @4xl:border">
                <table className="block w-full text-left text-sm @4xl:table @4xl:[&_td]:p-3 [&_th]:p-3">
                    <thead className="sr-only bg-muted @4xl:not-sr-only">
                        <tr>
                            <th>Akun</th>
                            <th>Peran dan tugas</th>
                            <th>Status</th>
                            <th>2FA</th>
                            <th>Login terakhir (WIB)</th>
                            <th>Aksi</th>
                        </tr>
                    </thead>
                    <tbody className="grid gap-3 @2xl:grid-cols-2 @4xl:table-row-group">
                        {accounts.data.map((a) => (
                            <tr
                                key={a.id}
                                className="grid min-w-0 gap-2 rounded-xl border p-4 @4xl:table-row @4xl:border-x-0 @4xl:border-b-0"
                            >
                                <td className="font-medium [overflow-wrap:anywhere]">
                                    {a.name}
                                    <p className="text-muted-foreground">
                                        {a.email}
                                    </p>
                                </td>
                                <td>
                                    {config.roles[a.role ?? ''] ??
                                        'Belum ditetapkan'}
                                    {a.officer_type && (
                                        <p className="text-muted-foreground">
                                            {config.types[a.officer_type]} ·{' '}
                                            {
                                                new Set(
                                                    a.permissions.map(
                                                        (p) => p.class_id,
                                                    ),
                                                ).size
                                            }{' '}
                                            kelas
                                        </p>
                                    )}
                                </td>
                                <td className="flex justify-between gap-2 @4xl:table-cell">
                                    <span
                                        aria-hidden
                                        className="text-muted-foreground @4xl:hidden"
                                    >
                                        Status akun
                                    </span>
                                    <span
                                        className={
                                            a.is_active
                                                ? 'text-emerald-700 dark:text-emerald-400'
                                                : 'text-muted-foreground'
                                        }
                                    >
                                        {a.is_active ? 'Aktif' : 'Nonaktif'}
                                    </span>
                                </td>
                                <td className="flex justify-between gap-2 @4xl:table-cell">
                                    <span
                                        aria-hidden
                                        className="text-muted-foreground @4xl:hidden"
                                    >
                                        2FA
                                    </span>
                                    {a.two_factor_enabled
                                        ? 'Aktif'
                                        : a.role === 'admin'
                                          ? a.must_setup_two_factor
                                              ? 'Perlu aktivasi ulang'
                                              : 'Wajib diaktifkan'
                                          : 'Nonaktif'}
                                </td>
                                <td className="flex flex-wrap justify-between gap-2 @4xl:table-cell">
                                    <span
                                        aria-hidden
                                        className="text-muted-foreground @4xl:hidden"
                                    >
                                        Login terakhir (WIB)
                                    </span>
                                    {a.last_login_at
                                        ? new Date(
                                              a.last_login_at,
                                          ).toLocaleString('id-ID', {
                                              timeZone: 'Asia/Jakarta',
                                          })
                                        : 'Belum masuk'}
                                </td>
                                <td className="border-t pt-3 @4xl:border-0">
                                    <div className="flex flex-wrap gap-1">
                                        <Button
                                            variant="outline"
                                            onClick={() => select(a)}
                                        >
                                            Ubah
                                        </Button>
                                        {a.two_factor_enabled &&
                                            (a.role === 'guru_petugas' ||
                                                a.role === 'orang_tua') && (
                                                <Button
                                                    variant="ghost"
                                                    onClick={() =>
                                                        setTwoFactorTarget(a)
                                                    }
                                                >
                                                    Reset 2FA
                                                </Button>
                                            )}
                                        {me.id !== a.id && (
                                            <Button
                                                variant="ghost"
                                                onClick={() => setTarget(a)}
                                            >
                                                Reset kata sandi
                                            </Button>
                                        )}
                                    </div>
                                </td>
                            </tr>
                        ))}
                        {!accounts.data.length && (
                            <tr className="block @4xl:table-row">
                                <td
                                    colSpan={6}
                                    className="block py-6 text-center @4xl:table-cell"
                                >
                                    Tidak ada akun yang cocok.{' '}
                                    <Link
                                        className="underline"
                                        href="/accounts"
                                    >
                                        Hapus filter
                                    </Link>
                                </td>
                            </tr>
                        )}
                    </tbody>
                </table>
            </div>
            <nav className="flex gap-5 text-sm">
                <span>{accounts.total} akun</span>
                {accounts.prev_page_url && (
                    <Link href={accounts.prev_page_url}>Sebelumnya</Link>
                )}
                {accounts.next_page_url && (
                    <Link href={accounts.next_page_url}>Berikutnya</Link>
                )}
            </nav>
            {twoFactorTarget && (
                <Dialog
                    open
                    onOpenChange={(open) => {
                        if (!open) setTwoFactorTarget(null);
                    }}
                >
                    <DialogContent>
                        <DialogHeader>
                            <DialogTitle>Reset 2FA</DialogTitle>
                            <DialogDescription>
                                Pastikan identitas {twoFactorTarget.name} (
                                {twoFactorTarget.email}) sudah diverifikasi.
                                Reset akan mengakhiri sesi pengguna dan
                                membatalkan autentikator serta kode pemulihan
                                lama. Kata sandi tetap sama.
                            </DialogDescription>
                        </DialogHeader>
                        <Form
                            action={
                                '/accounts/' +
                                twoFactorTarget.id +
                                '/two-factor'
                            }
                            method="delete"
                            options={{ preserveScroll: true }}
                            onSuccess={() => setTwoFactorTarget(null)}
                            resetOnError
                            className="grid gap-5"
                        >
                            {({ processing, errors }) => (
                                <>
                                    <AdminPassword
                                        error={errors.current_password}
                                    />
                                    <div className="flex justify-end gap-2">
                                        <Button
                                            type="button"
                                            variant="outline"
                                            disabled={processing}
                                            onClick={() =>
                                                setTwoFactorTarget(null)
                                            }
                                        >
                                            Batal
                                        </Button>
                                        <Button
                                            type="submit"
                                            variant="destructive"
                                            disabled={processing}
                                        >
                                            Reset 2FA
                                        </Button>
                                    </div>
                                </>
                            )}
                        </Form>
                    </DialogContent>
                </Dialog>
            )}
            {target && (
                <Dialog
                    open
                    onOpenChange={(open) => {
                        if (!open) setTarget(null);
                    }}
                >
                    <DialogContent>
                        <DialogHeader>
                            <DialogTitle>Reset kata sandi</DialogTitle>
                            <DialogDescription>
                                Reset untuk {target.name} ({target.email}) akan
                                mengakhiri sesi aktif pengguna.
                            </DialogDescription>
                        </DialogHeader>
                        <Form
                            action={'/accounts/' + target.id + '/password'}
                            method="put"
                            options={{ preserveScroll: true }}
                            resetOnError
                            onSuccess={() => setTarget(null)}
                            className="grid gap-5"
                        >
                            {({ processing, errors }) => (
                                <>
                                    <AccountPasswordFields
                                        minimum={
                                            target.two_factor_enabled ? 12 : 15
                                        }
                                        error={errors.password}
                                    />
                                    <AdminPassword
                                        error={errors.current_password}
                                    />
                                    <Button disabled={processing}>
                                        Reset kata sandi
                                    </Button>
                                </>
                            )}
                        </Form>
                    </DialogContent>
                </Dialog>
            )}
            {selected !== undefined && (
                <Editor
                    account={selected}
                    close={() => select(undefined)}
                    {...config}
                />
            )}
        </main>
    );
}
