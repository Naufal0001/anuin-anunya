import { Form, Head, Link, useForm } from '@inertiajs/react';
import { useState } from 'react';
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
    last_login_at: string | null;
    permissions: Permission[];
    homeroom_classes_exists: boolean;
    primary_contact_exists: boolean;
};
type Options = {
    roles: Labels;
    types: Labels;
    actions: Labels;
    classes: { id: number; name: string; year: string; semester: string }[];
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
const selectStyle = 'h-9 w-full rounded-md border bg-background px-2 text-sm';
function options(labels: Labels) {
    return Object.entries(labels).map(([key, label]) => (
        <option key={key} value={key}>
            {label}
        </option>
    ));
}

function Editor({
    account,
    close,
    roles,
    types,
    actions,
    classes,
}: Options & { account: Account | null; close: () => void }) {
    const { data, setData, errors, post, put, processing } = useForm({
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
    const staff = data.role === 'guru_petugas';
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
                            ? 'Perubahan izin berlaku pada permintaan berikutnya. Perubahan email memerlukan verifikasi ulang.'
                            : 'Pengguna akan menerima tautan untuk membuat kata sandi.'}
                    </DialogDescription>
                </DialogHeader>
                <form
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
                            mengubah peran.
                        </p>
                    )}
                    {(['name', 'email', 'username'] as const).map((key) => (
                        <label key={key} className="grid gap-1">
                            {
                                {
                                    name: 'Nama lengkap',
                                    email: 'Email',
                                    username: 'Nama pengguna (opsional)',
                                }[key]
                            }
                            <Input
                                value={data[key]}
                                type={key === 'email' ? 'email' : 'text'}
                                required={key !== 'username'}
                                onChange={(e) => setData(key, e.target.value)}
                                aria-invalid={!!errors[key]}
                            />
                            {errors[key] && (
                                <span className="text-destructive">
                                    {errors[key]}
                                </span>
                            )}
                        </label>
                    ))}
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
                                    onChange={(e) =>
                                        setData({
                                            ...data,
                                            officer_type: e.target.value,
                                            permissions:
                                                e.target.value ===
                                                'student_council'
                                                    ? []
                                                    : data.permissions,
                                        })
                                    }
                                >
                                    <option value="">Pilih jenis</option>
                                    {options(types)}
                                </select>
                            </label>
                            {data.officer_type === 'student_council' ? (
                                <p>OSIS belum memiliki akses mandiri.</p>
                            ) : (
                                <div className="space-y-3">
                                    <p>
                                        Izin berlaku selama semester aktif.
                                        Tanpa izin, petugas tidak dapat membuka
                                        dashboard.
                                    </p>
                                    {!classes.length && (
                                        <p>Belum ada kelas untuk ditugaskan.</p>
                                    )}
                                    {classes.map((c) => (
                                        <fieldset
                                            className="grid gap-2 rounded-lg border p-3 sm:grid-cols-2"
                                            key={c.id}
                                        >
                                            <legend className="font-medium">
                                                {c.name} · {c.year}{' '}
                                                {c.semester === 'odd'
                                                    ? 'Ganjil'
                                                    : 'Genap'}
                                            </legend>
                                            {Object.entries(actions).map(
                                                ([action, label]) => {
                                                    const matches = (
                                                        p: Permission,
                                                    ) =>
                                                        p.class_id === c.id &&
                                                        p.action === action;
                                                    return (
                                                        <label
                                                            className="flex items-center gap-2"
                                                            key={action}
                                                        >
                                                            <input
                                                                type="checkbox"
                                                                checked={data.permissions.some(
                                                                    matches,
                                                                )}
                                                                onChange={(e) =>
                                                                    setData(
                                                                        'permissions',
                                                                        e.target
                                                                            .checked
                                                                            ? [
                                                                                  ...data.permissions,
                                                                                  {
                                                                                      class_id:
                                                                                          c.id,
                                                                                      action,
                                                                                  },
                                                                              ]
                                                                            : data.permissions.filter(
                                                                                  (
                                                                                      p,
                                                                                  ) =>
                                                                                      !matches(
                                                                                          p,
                                                                                      ),
                                                                              ),
                                                                    )
                                                                }
                                                            />
                                                            {label}
                                                        </label>
                                                    );
                                                },
                                            )}
                                        </fieldset>
                                    ))}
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
                    {Object.entries(errors)
                        .filter(
                            ([k]) => !['name', 'email', 'username'].includes(k),
                        )
                        .map(([k, v]) => (
                            <p
                                key={k}
                                role="alert"
                                className="text-destructive"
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
    const [selected, select] = useState<Account | null | undefined>(undefined);
    return (
        <main className="min-w-0 space-y-6 p-4 sm:p-8">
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
                className="grid gap-3 md:grid-cols-[2fr_1fr_1fr_auto]"
            >
                <Input
                    name="q"
                    aria-label="Cari akun"
                    placeholder="Nama, email, atau nama pengguna"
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
            <div className="overflow-x-auto rounded-xl border">
                <table className="w-full text-left text-sm whitespace-nowrap [&_td]:p-4 [&_th]:p-4">
                    <thead className="bg-muted">
                        <tr>
                            <th>Akun</th>
                            <th>Peran dan tugas</th>
                            <th>Status</th>
                            <th>Login terakhir (WIB)</th>
                            <th>Aksi</th>
                        </tr>
                    </thead>
                    <tbody>
                        {accounts.data.map((a) => (
                            <tr key={a.id} className="border-t">
                                <td className="font-medium">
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
                                <td>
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
                                <td>
                                    {a.last_login_at
                                        ? new Date(
                                              a.last_login_at,
                                          ).toLocaleString('id-ID', {
                                              timeZone: 'Asia/Jakarta',
                                          })
                                        : 'Belum masuk'}
                                </td>
                                <td>
                                    <Button
                                        variant="outline"
                                        onClick={() => select(a)}
                                    >
                                        Ubah
                                    </Button>
                                </td>
                            </tr>
                        ))}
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
